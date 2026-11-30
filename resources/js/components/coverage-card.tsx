import { formatDate, formatDateTime, formatNumber } from '@/lib/format';
import type { Coverage, Subject } from '@/types';

function Stat({ label, value }: { label: string; value: string }) {
    return (
        <div className="min-w-0">
            <dt className="text-xs text-zinc-600 dark:text-zinc-400">
                {label}
            </dt>
            <dd className="mt-0.5 font-semibold break-words tabular-nums">
                {value}
            </dd>
        </div>
    );
}

export default function CoverageCard({
    subject,
    coverage,
}: {
    subject: Subject;
    coverage: Coverage;
}) {
    const range =
        coverage.first_review_at === null
            ? '–'
            : `${formatDate(coverage.first_review_at)} – ${formatDate(coverage.last_review_at)}`;

    return (
        <section
            aria-labelledby="coverage-heading"
            data-testid="coverage"
            className="rounded-xl border border-zinc-200 bg-white p-4 dark:border-zinc-800 dark:bg-zinc-900"
        >
            <h2 id="coverage-heading" className="font-semibold">
                Coverage
            </h2>
            <dl className="mt-3 grid grid-cols-2 gap-x-4 gap-y-3 md:grid-cols-3">
                <Stat
                    label="Reviews ingested"
                    value={formatNumber(coverage.review_count)}
                />
                <Stat label="Storefront" value={subject.locale_name} />
                <Stat
                    label="Pages fetched"
                    value={
                        coverage.pages_fetched === null
                            ? '–'
                            : formatNumber(coverage.pages_fetched)
                    }
                />
                <div className="col-span-2 min-w-0">
                    <Stat label="Date range" value={range} />
                </div>
                <Stat
                    label="Duplicates skipped"
                    value={
                        coverage.reviews_duplicate === null
                            ? '–'
                            : formatNumber(coverage.reviews_duplicate)
                    }
                />
            </dl>
            <p className="mt-3 text-sm text-zinc-600 dark:text-zinc-400">
                Apple’s public feed exposes the ~500 most recent reviews
                {coverage.rating_count !== null &&
                    `; this app has ${formatNumber(coverage.rating_count)} ratings in total, including star-only ratings without text`}
                .
            </p>
            {coverage.ingested_at !== null && (
                <p className="mt-1 text-xs text-zinc-500">
                    Last ingested {formatDateTime(coverage.ingested_at)}
                </p>
            )}
        </section>
    );
}
