import { Form, Head, Link, usePoll } from '@inertiajs/react';
import { useEffect } from 'react';
import RefreshSubjectController from '@/actions/App/Http/Controllers/RefreshSubjectController';
import SubjectController from '@/actions/App/Http/Controllers/SubjectController';
import StatusBadge from '@/components/status-badge';
import SubjectIcon from '@/components/subject-icon';
import StoreLink from '@/components/store-link';
import AppLayout from '@/layouts/app-layout';
import { formatDateTime, formatNumber } from '@/lib/format';
import { home } from '@/routes';
import type { Ingestion, Subject } from '@/types';

function Counter({ label, value }: { label: string; value: number }) {
    return (
        <div className="rounded-xl border border-zinc-200 bg-white p-4 dark:border-zinc-800 dark:bg-zinc-900">
            <dt className="text-sm text-zinc-600 dark:text-zinc-400">
                {label}
            </dt>
            <dd className="mt-1 text-2xl font-semibold tabular-nums">
                {formatNumber(value)}
            </dd>
        </div>
    );
}

export default function ShowIngestion({
    subject,
    ingestion,
}: {
    subject: Subject;
    ingestion: Ingestion;
}) {
    const active =
        ingestion.status === 'queued' || ingestion.status === 'running';
    const { start, stop } = usePoll(
        1000,
        { only: ['ingestion'] },
        { autoStart: false },
    );

    useEffect(() => {
        if (active) {
            start();
        } else {
            stop();
        }

        return stop;
    }, [active, start, stop]);

    return (
        <AppLayout>
            <Head title={`Ingesting ${subject.name}`} />
            <Link
                href={home()}
                className="inline-flex min-h-11 items-center text-sm text-blue-700 hover:underline dark:text-blue-400"
            >
                ← All apps
            </Link>

            <header className="mt-2 flex items-start gap-4">
                <SubjectIcon subject={subject} size="lg" />
                <div className="min-w-0 flex-1">
                    <h1 className="text-xl font-semibold tracking-tight break-words md:text-2xl">
                        {subject.name}
                    </h1>
                    <p className="text-sm text-zinc-600 dark:text-zinc-400">
                        {subject.developer !== null && (
                            <>
                                <span className="break-words">
                                    {subject.developer}
                                </span>{' '}
                                ·{' '}
                            </>
                        )}
                        App Store, {subject.locale_name}
                    </p>
                    <StoreLink subject={subject} />
                </div>
            </header>

            <section className="mt-6 flex flex-col gap-4">
                <div className="flex flex-wrap items-center gap-3">
                    <StatusBadge status={ingestion.status} />
                    <p className="text-sm text-zinc-600 dark:text-zinc-400">
                        {active
                            ? 'Fetching reviews from Apple, page by page…'
                            : `Finished ${formatDateTime(ingestion.finished_at)}`}
                    </p>
                </div>

                {ingestion.status === 'failed' && ingestion.error !== null && (
                    <div
                        role="alert"
                        className="rounded-xl border border-red-200 bg-red-50 p-4 text-sm break-words text-red-800 dark:border-red-900 dark:bg-red-950 dark:text-red-200"
                    >
                        {ingestion.error}
                    </div>
                )}

                <dl className="grid grid-cols-2 gap-3 md:grid-cols-5">
                    <Counter
                        label="Pages fetched"
                        value={ingestion.pages_fetched}
                    />
                    <Counter
                        label="Reviews seen"
                        value={ingestion.reviews_seen}
                    />
                    <Counter label="New" value={ingestion.reviews_new} />
                    <Counter
                        label="Duplicates"
                        value={ingestion.reviews_duplicate}
                    />
                    <Counter
                        label="Updated"
                        value={ingestion.reviews_updated}
                    />
                </dl>

                <p className="text-sm text-zinc-600 dark:text-zinc-400">
                    Apple’s public feed shows only the ~500 most recent reviews
                    for each storefront.
                </p>

                {ingestion.status === 'succeeded' && (
                    <Link
                        href={SubjectController.show(subject.id)}
                        className="inline-flex min-h-11 w-full items-center justify-center rounded-lg bg-blue-600 px-5 font-medium text-white hover:bg-blue-700 focus-visible:ring-2 focus-visible:ring-blue-600/40 focus-visible:outline-none md:w-auto md:self-start"
                    >
                        View summary
                    </Link>
                )}

                {!active && (
                    <Form
                        {...RefreshSubjectController.form(subject.id)}
                        className="flex"
                    >
                        {({ processing }) => (
                            <button
                                type="submit"
                                disabled={processing}
                                className="inline-flex min-h-11 w-full items-center justify-center rounded-lg bg-blue-600 px-5 font-medium text-white hover:bg-blue-700 focus-visible:ring-2 focus-visible:ring-blue-600/40 focus-visible:outline-none disabled:opacity-60 md:w-auto"
                            >
                                {processing ? 'Starting…' : 'Refresh reviews'}
                            </button>
                        )}
                    </Form>
                )}
            </section>
        </AppLayout>
    );
}
