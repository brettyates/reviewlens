import { useState } from 'react';
import { Indeterminate } from '@/components/analysis-progress';
import { formatDate, formatNumber } from '@/lib/format';
import { cn } from '@/lib/utils';
import type { Summary, SummaryReview, Theme } from '@/types';

const PAGE = 10;

export function Stars({ rating }: { rating: number }) {
    return (
        <span
            aria-label={`${rating} out of 5 stars`}
            className="text-amber-500"
        >
            {'★'.repeat(rating)}
            <span className="text-foreground/20">{'★'.repeat(5 - rating)}</span>
        </span>
    );
}

function ReviewItem({ review }: { review: SummaryReview }) {
    return (
        <li className="rounded-lg border border-border p-3 text-sm">
            <div className="flex flex-wrap items-center gap-x-2 gap-y-1">
                <Stars rating={review.rating} />
                <span className="text-xs text-muted-foreground">
                    {formatDate(review.published_at)}
                    {review.version !== null && ` · v${review.version}`}
                </span>
            </div>
            {review.title !== null && review.title !== '' && (
                <p className="mt-1 font-medium break-words">{review.title}</p>
            )}
            <p className="mt-1 break-words whitespace-pre-line text-foreground/80">
                {review.body}
            </p>
        </li>
    );
}

function ThemeItem({
    theme,
    reviews,
}: {
    theme: Theme;
    reviews: Summary['reviews'];
}) {
    const [open, setOpen] = useState(false);
    const [shown, setShown] = useState(PAGE);
    const items = theme.review_ids
        .map((id) => reviews[String(id)])
        .filter((review): review is SummaryReview => review !== undefined);
    const panelId = `theme-${theme.id}-reviews`;

    return (
        <li
            data-testid="theme"
            className="rounded-xl border border-border bg-card"
        >
            <button
                type="button"
                aria-expanded={open}
                aria-controls={panelId}
                onClick={() => setOpen(!open)}
                className="flex min-h-11 w-full items-start gap-3 rounded-xl p-3 text-left hover:bg-accent focus-visible:ring-2 focus-visible:ring-ring/50 focus-visible:outline-none"
            >
                <span className="min-w-0 flex-1">
                    <span className="block font-medium break-words">
                        {theme.label}
                    </span>
                    <span className="mt-0.5 block text-sm break-words text-muted-foreground">
                        {theme.summary}
                    </span>
                </span>
                <span
                    className="shrink-0 rounded-full bg-muted px-2 py-0.5 text-sm font-medium tabular-nums"
                    aria-label={`${theme.review_count} reviews`}
                >
                    {formatNumber(theme.review_count)}
                </span>
            </button>
            {open && (
                <div id={panelId} className="px-3 pb-3">
                    <ul
                        className="flex flex-col gap-2"
                        data-testid="theme-reviews"
                    >
                        {items.slice(0, shown).map((review) => (
                            <ReviewItem key={review.id} review={review} />
                        ))}
                    </ul>
                    {items.length > shown && (
                        <button
                            type="button"
                            onClick={() => setShown(shown + PAGE)}
                            className="mt-2 inline-flex min-h-11 items-center text-sm text-link hover:underline"
                        >
                            Show more ({formatNumber(items.length - shown)}{' '}
                            left)
                        </button>
                    )}
                </div>
            )}
        </li>
    );
}

function ThemeGroup({
    title,
    themes,
    reviews,
    tone,
}: {
    title: string;
    themes: Theme[];
    reviews: Summary['reviews'];
    tone: 'praise' | 'pain_point';
}) {
    return (
        <div className="min-w-0">
            <h3
                className={cn(
                    'text-sm font-semibold',
                    tone === 'praise'
                        ? 'text-emerald-700 dark:text-emerald-400'
                        : 'text-destructive',
                )}
            >
                {title}
            </h3>
            {themes.length === 0 ? (
                <p className="mt-2 text-sm text-muted-foreground">
                    None stood out.
                </p>
            ) : (
                <ul className="mt-2 flex flex-col gap-2">
                    {themes.map((theme) => (
                        <ThemeItem
                            key={theme.id}
                            theme={theme}
                            reviews={reviews}
                        />
                    ))}
                </ul>
            )}
        </div>
    );
}

/** Placeholder theme cards while the summary is generated; still with reduced motion. */
function ThemeSkeletons() {
    return (
        <div
            aria-hidden="true"
            className="mt-3 grid gap-4 md:grid-cols-2 lg:grid-cols-1 xl:grid-cols-2"
        >
            {[0, 1].map((group) => (
                <div key={group} className="flex min-w-0 flex-col gap-2">
                    <div className="h-4 w-24 animate-pulse rounded bg-muted motion-reduce:animate-none" />
                    {[0, 1, 2].map((card) => (
                        <div
                            key={card}
                            data-testid="theme-skeleton"
                            className="flex flex-col gap-2 rounded-xl border border-border bg-card p-3"
                        >
                            <div className="h-4 w-2/3 animate-pulse rounded bg-muted motion-reduce:animate-none" />
                            <div className="h-3 w-full animate-pulse rounded bg-muted motion-reduce:animate-none" />
                        </div>
                    ))}
                </div>
            ))}
        </div>
    );
}

export default function ThemeList({ summary }: { summary: Summary }) {
    const active =
        summary.themes_status === 'pending' ||
        summary.themes_status === 'running';
    const praise = summary.themes.filter((theme) => theme.kind === 'praise');
    const pain = summary.themes.filter((theme) => theme.kind === 'pain_point');

    return (
        <section aria-labelledby="themes-heading" className="min-w-0">
            <h2 id="themes-heading" className="font-semibold">
                Themes
            </h2>

            {/* Themes generate after the reviews are in, while the rest of the page is
                already usable: the progress shows here, not in the overlay card. */}
            {active && (
                <div
                    role="status"
                    aria-live="polite"
                    data-testid="themes-progress"
                    className="mt-2 flex flex-col gap-2"
                >
                    <p className="text-sm text-muted-foreground">
                        Generating themes…
                        {summary.themes.length > 0 &&
                            ' Showing the previous themes until then.'}
                    </p>
                    <Indeterminate label="Generating themes" />
                </div>
            )}

            {summary.themes_status === 'failed' && (
                <div
                    role="alert"
                    className="mt-2 rounded-xl border border-destructive/30 bg-destructive-soft p-3 text-sm break-words text-destructive"
                >
                    Theme extraction failed
                    {summary.themes_error !== null &&
                        `: ${summary.themes_error}`}
                    {summary.themes.length > 0 &&
                        ' The themes below are from an earlier run.'}
                </div>
            )}

            {summary.themes.length === 0 && active ? (
                <ThemeSkeletons />
            ) : summary.themes.length === 0 ? (
                !active &&
                summary.themes_status !== 'failed' && (
                    <p className="mt-2 text-sm text-muted-foreground">
                        No themes yet.
                    </p>
                )
            ) : (
                <div className="mt-3 grid gap-4 md:grid-cols-2 lg:grid-cols-1 xl:grid-cols-2">
                    <ThemeGroup
                        title="Praise"
                        themes={praise}
                        reviews={summary.reviews}
                        tone="praise"
                    />
                    <ThemeGroup
                        title="Pain points"
                        themes={pain}
                        reviews={summary.reviews}
                        tone="pain_point"
                    />
                </div>
            )}
        </section>
    );
}
