import { CheckIcon, LoaderCircleIcon } from 'lucide-react';
import type { ReactNode } from 'react';
import { formatNumber } from '@/lib/format';
import { cn } from '@/lib/utils';
import type { Ingestion } from '@/types';

type StageState = 'waiting' | 'active' | 'done';

export function Indeterminate({ label }: { label: string }) {
    return (
        <div
            role="progressbar"
            aria-label={label}
            className="relative h-1.5 w-full overflow-hidden rounded-full bg-muted"
        >
            <div className="absolute inset-y-0 left-0 w-2/5 animate-indeterminate rounded-full bg-primary motion-reduce:w-full motion-reduce:animate-none motion-reduce:opacity-40" />
        </div>
    );
}

function Stage({
    label,
    state,
    testId,
    children,
}: {
    label: string;
    state: StageState;
    testId: string;
    children?: ReactNode;
}) {
    return (
        <li
            data-testid={testId}
            data-state={state}
            className="flex min-w-0 flex-col gap-2"
        >
            <div className="flex items-center gap-2 text-sm">
                <span
                    aria-hidden="true"
                    className={cn(
                        'flex size-5 shrink-0 items-center justify-center rounded-full',
                        state === 'done' && 'bg-success text-white',
                        state === 'waiting' && 'border border-border',
                    )}
                >
                    {state === 'done' && <CheckIcon className="size-3.5" />}
                    {state === 'active' && (
                        <LoaderCircleIcon className="size-5 animate-spin text-primary motion-reduce:animate-none" />
                    )}
                </span>
                <span
                    className={cn(
                        'min-w-0 break-words',
                        state === 'active' && 'font-medium',
                        state === 'waiting' && 'text-muted-foreground',
                    )}
                >
                    {label}
                    <span className="sr-only">
                        {state === 'done'
                            ? ' (done)'
                            : state === 'active'
                              ? ' (in progress)'
                              : ' (waiting)'}
                    </span>
                </span>
            </div>
            {state === 'active' && children}
        </li>
    );
}

type ProgressState = {
    lookingUp: boolean;
    ingestion: Ingestion | null;
};

/**
 * Whether the app is being looked up or its reviews pulled: the card overlays the page,
 * which blurs behind it. Theme generation is not part of it; the page is usable then,
 * and ThemeList shows that progress under its heading.
 */
export function isProgressActive({
    lookingUp,
    ingestion,
}: ProgressState): boolean {
    return (
        lookingUp ||
        ingestion?.status === 'queued' ||
        ingestion?.status === 'running'
    );
}

/** Whether the card has anything to show (work under way, or a failed ingestion). */
export function isProgressVisible(state: ProgressState): boolean {
    return isProgressActive(state) || state.ingestion?.status === 'failed';
}

/**
 * What ReviewLens is doing right now, in a card overlaid just below the docked bar:
 * looking the app up (while the submit is in flight) and pulling reviews (pages fetched
 * out of the provider's cap). Hidden once the reviews are in.
 */
export default function AnalysisProgress({
    lookingUp,
    ingestion,
}: ProgressState) {
    const ingesting =
        ingestion !== null &&
        (ingestion.status === 'queued' || ingestion.status === 'running');
    const failed = ingestion?.status === 'failed';

    if (!lookingUp && !ingesting && !failed) {
        return null;
    }

    const pulling: StageState = lookingUp
        ? 'waiting'
        : ingesting
          ? 'active'
          : 'done';
    const percent =
        ingestion !== null && ingestion.max_pages > 0
            ? Math.min(
                  100,
                  Math.round(
                      (ingestion.pages_fetched / ingestion.max_pages) * 100,
                  ),
              )
            : 0;

    return (
        <section
            role="status"
            aria-live="polite"
            aria-label="Analysis progress"
            data-testid="analysis-progress"
            className="rounded-xl border border-border bg-card p-4 shadow-lg"
        >
            {failed && !lookingUp ? (
                <div
                    role="alert"
                    className="rounded-lg border border-destructive/30 bg-destructive-soft p-3 text-sm break-words text-destructive"
                >
                    Pulling reviews failed
                    {ingestion !== null &&
                        ingestion.error !== null &&
                        `: ${ingestion.error}`}
                </div>
            ) : (
                <ol className="flex flex-col gap-3">
                    <Stage
                        label="Looking up the app"
                        state={lookingUp ? 'active' : 'done'}
                        testId="stage-lookup"
                    >
                        <Indeterminate label="Looking up the app" />
                    </Stage>
                    <Stage
                        label="Pulling reviews"
                        state={pulling}
                        testId="stage-reviews"
                    >
                        <div
                            role="progressbar"
                            aria-label="Pulling reviews"
                            aria-valuemin={0}
                            aria-valuemax={100}
                            aria-valuenow={percent}
                            className="h-1.5 w-full overflow-hidden rounded-full bg-muted"
                        >
                            <div
                                className="h-full rounded-full bg-primary transition-[width] duration-500 motion-reduce:transition-none"
                                style={{ width: `${percent}%` }}
                            />
                        </div>
                        <p className="text-xs text-muted-foreground tabular-nums">
                            {formatNumber(ingestion?.reviews_seen ?? 0)} reviews
                            so far
                        </p>
                    </Stage>
                </ol>
            )}
        </section>
    );
}
