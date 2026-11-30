<?php

namespace App\Console\Commands;

use App\Ai\ThemeExtractor;
use App\Enums\AiPurpose;
use App\Enums\IngestionStatus;
use App\Models\AiCall;
use App\Models\Ingestion;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * The live check: one real theme extraction, then the tokens and cost from its ai_calls row.
 * It calls the Anthropic API and spends money, so it asks first.
 */
#[Signature('reviewlens:extract-themes {ingestion : The ID of a succeeded ingestion} {--yes : Skip the cost confirmation}')]
#[Description('Extract themes for one ingestion now (live Claude call) and print its tokens and cost')]
class ExtractThemesCommand extends Command
{
    public function handle(ThemeExtractor $extractor): int
    {
        $ingestion = Ingestion::with('subject')->find($this->argument('ingestion'));

        if ($ingestion === null || $ingestion->status !== IngestionStatus::Succeeded) {
            $this->error('Give the ID of a succeeded ingestion.');

            return self::FAILURE;
        }

        if (blank(config('ai.api_key'))) {
            $this->error('ANTHROPIC_API_KEY is not set.');

            return self::FAILURE;
        }

        $reviews = $ingestion->subject->reviews()->count();
        $this->line("{$ingestion->subject->name} ({$ingestion->subject->locale}): {$reviews} reviews, model ".config('ai.models.themes').'.');

        if (! $this->option('yes') && ! $this->confirm('This calls the Anthropic API and costs roughly $0.30–0.40 for 500 reviews. Continue?')) {
            return self::FAILURE;
        }

        $before = AiCall::max('id') ?? 0;
        $status = $extractor->extract($ingestion);
        $ingestion->refresh();

        $this->line("Themes status: {$status->value}".($ingestion->themes_error !== null ? " ({$ingestion->themes_error})" : ''));

        $call = AiCall::query()
            ->where('id', '>', $before)
            ->where('ingestion_id', $ingestion->id)
            ->where('purpose', AiPurpose::Themes)
            ->latest('id')
            ->first();

        if ($call === null) {
            $this->warn('No Claude call was made.');

            return $status->isDone() ? self::SUCCESS : self::FAILURE;
        }

        $this->table(['Field', 'Value'], [
            ['ai_calls.id', $call->id],
            ['status', $call->status->value],
            ['model / model_used', $call->model.' / '.($call->model_used ?? '-')],
            ['prompt_version', $call->prompt_version],
            ['input_tokens', $call->input_tokens],
            ['cache_creation_input_tokens', $call->cache_creation_input_tokens],
            ['cache_read_input_tokens', $call->cache_read_input_tokens],
            ['output_tokens', $call->output_tokens],
            ['cost_usd', $call->cost_usd ?? 'n/a (no configured rate)'],
            ['latency_ms', $call->latency_ms],
            ['anthropic_request_id', $call->anthropic_request_id ?? '-'],
        ]);

        foreach ($ingestion->subject->themes()->get() as $theme) {
            $this->line("  [{$theme->kind->value}] {$theme->label} ({$theme->review_count})");
        }

        return $status->isDone() ? self::SUCCESS : self::FAILURE;
    }
}
