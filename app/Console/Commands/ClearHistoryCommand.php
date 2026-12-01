<?php

namespace App\Console\Commands;

use App\Enums\IngestionStatus;
use App\Enums\MessageStatus;
use App\Enums\ThemesStatus;
use App\Models\AiCall;
use App\Models\Conversation;
use App\Models\Ingestion;
use App\Models\Message;
use App\Models\Review;
use App\Models\Subject;
use App\Models\Theme;
use App\Reviews\SubjectRefreshLimit;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Clears the History modal: the saved apps (subjects) and everything that hangs off them.
 * In one transaction it nulls the ai_calls links (the cost log and the daily spend cap keep
 * every call), then deletes the subjects; the foreign keys cascade to their ingestions,
 * reviews, themes, conversations and messages.
 */
#[Signature('reviewlens:clear-history
    {--subject= : Clear one app only: its provider subject ID (every storefront) or its database ID}
    {--force : Skip the confirmation, and clear even while an ingestion, theme extraction or answer is queued or running}')]
#[Description('Delete saved apps with their reviews, ingestions, themes and conversations; keeps the ai_calls cost log')]
class ClearHistoryCommand extends Command
{
    public function handle(): int
    {
        $ids = $this->subjectIds();

        if ($ids === null) {
            $this->error("No saved app matches --subject={$this->option('subject')}.");

            return self::FAILURE;
        }

        if ($ids === []) {
            $this->info('No saved apps; nothing to clear.');

            return self::SUCCESS;
        }

        $active = $this->activeWork($ids);

        if (array_sum($active) > 0) {
            $summary = $this->describe($active);

            if (! $this->option('force')) {
                $this->error("Work is still queued or running: {$summary}. Wait for it to finish, or pass --force.");

                return self::FAILURE;
            }

            $this->warn("Clearing anyway (--force) with work still queued or running: {$summary}. Those jobs will fail when they next touch the deleted rows, and an AI call in flight may not be logged.");
        }

        if ($this->option('subject') !== null) {
            foreach (Subject::query()->whereIn('id', $ids)->orderBy('id')->get() as $subject) {
                $this->line("  #{$subject->id} {$subject->name} ({$subject->provider} {$subject->external_id}, {$subject->locale})");
            }
        }

        $counts = $this->counts($ids);
        $this->line('This deletes '.$this->describe($counts).'. The ai_calls cost log is kept.');

        if (! $this->option('force') && ! $this->confirm('Delete them?')) {
            $this->line('Nothing deleted.'.($this->input->isInteractive() ? '' : ' Pass --force to run without a prompt.'));

            return self::FAILURE;
        }

        $deleted = DB::transaction(function () use ($ids): array {
            Subject::query()->whereIn('id', $ids)->lockForUpdate()->get(['id']);
            $counts = $this->counts($ids);
            // Unlink the cost log first: left to the nullOnDelete keys, Postgres nulls
            // ai_calls.subject_id after the cascade has removed the row's conversation and
            // re-checks conversation_id, which fails. Then the cascades remove the rest.
            $this->linkedAiCalls($ids)->update([
                'subject_id' => null,
                'ingestion_id' => null,
                'conversation_id' => null,
                'message_id' => null,
            ]);
            Subject::query()->whereIn('id', $ids)->delete();

            return $counts;
        });

        foreach ($ids as $id) {
            SubjectRefreshLimit::clear($id);
        }

        $this->info('Deleted '.$this->describe($deleted).'.');

        return self::SUCCESS;
    }

    /**
     * Every subject, or the ones --subject names; null when --subject matches nothing.
     *
     * @return list<int>|null
     */
    private function subjectIds(): ?array
    {
        $option = $this->option('subject');

        if ($option === null) {
            return array_values(array_map(intval(...), Subject::query()->orderBy('id')->pluck('id')->all()));
        }

        $value = trim((string) $option);
        // A provider ID wins: App Store IDs are 9+ digits, far from any database ID.
        $ids = Subject::query()->where('external_id', $value)->orderBy('id')->pluck('id')->all();

        if ($ids === [] && ctype_digit($value)) {
            $ids = Subject::query()->whereKey((int) $value)->pluck('id')->all();
        }

        return $ids === [] ? null : array_values(array_map(intval(...), $ids));
    }

    /**
     * @param  list<int>  $ids
     * @return array<string, int>
     */
    private function activeWork(array $ids): array
    {
        return [
            'ingestions' => Ingestion::query()->whereIn('subject_id', $ids)
                ->whereIn('status', [IngestionStatus::Queued, IngestionStatus::Running])->count(),
            'theme extractions' => Ingestion::query()->whereIn('subject_id', $ids)
                ->whereIn('themes_status', [ThemesStatus::Pending, ThemesStatus::Running])->count(),
            'answers' => Message::query()->whereIn('conversation_id', $this->conversations($ids)->select('id'))
                ->where('status', MessageStatus::Pending)->count(),
        ];
    }

    /**
     * @param  list<int>  $ids
     * @return array<string, int>
     */
    private function counts(array $ids): array
    {
        return [
            'apps' => count($ids),
            'reviews' => Review::query()->whereIn('subject_id', $ids)->count(),
            'ingestions' => Ingestion::query()->whereIn('subject_id', $ids)->count(),
            'themes' => Theme::query()->whereIn('subject_id', $ids)->count(),
            'conversations' => $this->conversations($ids)->count(),
            'messages' => Message::query()->whereIn('conversation_id', $this->conversations($ids)->select('id'))->count(),
            'ai_calls unlinked (kept)' => $this->linkedAiCalls($ids)->count(),
        ];
    }

    /**
     * The ai_calls rows that point at any of these subjects or their dependent rows.
     *
     * @param  list<int>  $ids
     * @return Builder<AiCall>
     */
    private function linkedAiCalls(array $ids): Builder
    {
        return AiCall::query()->where(fn (Builder $q) => $q
            ->whereIn('subject_id', $ids)
            ->orWhereIn('ingestion_id', Ingestion::query()->whereIn('subject_id', $ids)->select('id'))
            ->orWhereIn('conversation_id', $this->conversations($ids)->select('id'))
            ->orWhereIn('message_id', Message::query()->whereIn('conversation_id', $this->conversations($ids)->select('id'))->select('id')));
    }

    /**
     * @param  list<int>  $ids
     * @return Builder<Conversation>
     */
    private function conversations(array $ids): Builder
    {
        return Conversation::query()->whereIn('subject_id', $ids);
    }

    /**
     * @param  array<string, int>  $counts
     */
    private function describe(array $counts): string
    {
        return collect($counts)->map(fn (int $n, string $label) => "{$n} {$label}")->implode(', ');
    }
}
