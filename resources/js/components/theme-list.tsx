import { useState } from 'react';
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
            <span className="text-zinc-300 dark:text-zinc-700">
                {'★'.repeat(5 - rating)}
            </span>
        </span>
    );
}

function ReviewItem({ review }: { review: SummaryReview }) {
    return (
        <li className="rounded-lg border border-zinc-200 p-3 text-sm dark:border-zinc-800">
            <div className="flex flex-wrap items-center gap-x-2 gap-y-1">
                <Stars rating={review.rating} />
                <span className="text-xs text-zinc-500">
                    {formatDate(review.published_at)}
                    {review.version !== null && ` · v${review.version}`}
                </span>
            </div>
            {review.title !== null && review.title !== '' && (
                <p className="mt-1 font-medium break-words">{review.title}</p>
            )}
            <p className="mt-1 break-words whitespace-pre-line text-zinc-700 dark:text-zinc-300">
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
            className="rounded-xl border border-zinc-200 bg-white dark:border-zinc-800 dark:bg-zinc-900"
        >
            <button
                type="button"
                aria-expanded={open}
                aria-controls={panelId}
                onClick={() => setOpen(!open)}
                className="flex min-h-11 w-full items-start gap-3 rounded-xl p-3 text-left hover:bg-zinc-50 focus-visible:ring-2 focus-visible:ring-blue-600/40 focus-visible:outline-none dark:hover:bg-zinc-800/50"
            >
                <span className="min-w-0 flex-1">
                    <span className="block font-medium break-words">
                        {theme.label}
                    </span>
                    <span className="mt-0.5 block text-sm break-words text-zinc-600 dark:text-zinc-400">
                        {theme.summary}
                    </span>
                </span>
                <span
                    className="shrink-0 rounded-full bg-zinc-100 px-2 py-0.5 text-sm font-medium tabular-nums dark:bg-zinc-800"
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
                            className="mt-2 inline-flex min-h-11 items-center text-sm text-blue-700 hover:underline dark:text-blue-400"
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
                        : 'text-red-700 dark:text-red-400',
                )}
            >
                {title}
            </h3>
            {themes.length === 0 ? (
                <p className="mt-2 text-sm text-zinc-600 dark:text-zinc-400">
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

            {active && (
                <p
                    role="status"
                    className="mt-2 text-sm text-zinc-600 dark:text-zinc-400"
                >
                    Extracting themes with Claude…
                    {summary.themes.length > 0 &&
                        ' Showing the previous themes until then.'}
                </p>
            )}

            {summary.themes_status === 'failed' && (
                <div
                    role="alert"
                    className="mt-2 rounded-xl border border-red-200 bg-red-50 p-3 text-sm break-words text-red-800 dark:border-red-900 dark:bg-red-950 dark:text-red-200"
                >
                    Theme extraction failed
                    {summary.themes_error !== null &&
                        `: ${summary.themes_error}`}
                    {summary.themes.length > 0 &&
                        ' The themes below are from an earlier run.'}
                </div>
            )}

            {summary.themes.length === 0 ? (
                !active &&
                summary.themes_status !== 'failed' && (
                    <p className="mt-2 text-sm text-zinc-600 dark:text-zinc-400">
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
