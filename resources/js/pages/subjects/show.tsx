import { Form, Head, Link, usePoll } from '@inertiajs/react';
import { useEffect } from 'react';
import IngestionController from '@/actions/App/Http/Controllers/IngestionController';
import RefreshSubjectController from '@/actions/App/Http/Controllers/RefreshSubjectController';
import CoverageCard from '@/components/coverage-card';
import RatingDistributionChart from '@/components/rating-distribution-chart';
import RatingTrendChart from '@/components/rating-trend-chart';
import ReadinessBadge from '@/components/readiness-badge';
import SubjectIcon from '@/components/subject-icon';
import ThemeList from '@/components/theme-list';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs';
import AppLayout from '@/layouts/app-layout';
import { home } from '@/routes';
import type { Ingestion, Subject, Summary } from '@/types';

function SummaryPanel({
    subject,
    summary,
}: {
    subject: Subject;
    summary: Summary;
}) {
    return (
        <div className="flex min-w-0 flex-col gap-4" data-testid="summary">
            <CoverageCard subject={subject} coverage={summary.coverage} />
            <div className="grid min-w-0 gap-4 md:grid-cols-2 lg:grid-cols-1 xl:grid-cols-2">
                <RatingDistributionChart distribution={summary.distribution} />
                <RatingTrendChart trend={summary.trend} />
            </div>
            <ThemeList summary={summary} />
        </div>
    );
}

function ChatPlaceholder() {
    return (
        <div
            data-testid="chat-placeholder"
            className="rounded-xl border border-dashed border-zinc-300 p-6 text-sm text-zinc-600 dark:border-zinc-700 dark:text-zinc-400"
        >
            <h2 className="font-semibold text-zinc-900 dark:text-zinc-100">
                Ask about these reviews
            </h2>
            <p className="mt-2">
                Questions arrive in the next phase: you’ll be able to ask about
                these reviews only, with answers that cite them.
            </p>
        </div>
    );
}

export default function ShowSubject({
    subject,
    ingestion,
    summary,
}: {
    subject: Subject;
    ingestion: Ingestion | null;
    summary: Summary;
}) {
    const ingesting =
        ingestion !== null &&
        (ingestion.status === 'queued' || ingestion.status === 'running');
    const extracting =
        summary.themes_status === 'pending' ||
        summary.themes_status === 'running';
    const { start, stop } = usePoll(
        2000,
        { only: ['subject', 'ingestion', 'summary'] },
        { autoStart: false },
    );

    useEffect(() => {
        if (ingesting || extracting) {
            start();
        } else {
            stop();
        }

        return stop;
    }, [ingesting, extracting, start, stop]);

    return (
        <AppLayout wide>
            <Head title={subject.name} />
            <Link
                href={home()}
                className="inline-flex min-h-11 items-center text-sm text-blue-700 hover:underline dark:text-blue-400"
            >
                ← All apps
            </Link>

            <header className="mt-2 flex flex-col gap-3 md:flex-row md:items-start md:justify-between">
                <div className="flex min-w-0 items-start gap-4">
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
                        <div className="mt-2">
                            <ReadinessBadge readiness={summary.readiness} />
                        </div>
                    </div>
                </div>
                <div className="flex shrink-0 flex-col gap-2 md:items-end">
                    {ingesting && ingestion !== null ? (
                        <Link
                            href={IngestionController.show(ingestion.id)}
                            className="inline-flex min-h-11 items-center justify-center rounded-lg border border-zinc-300 px-5 font-medium hover:bg-zinc-100 dark:border-zinc-700 dark:hover:bg-zinc-800"
                        >
                            View ingestion progress
                        </Link>
                    ) : (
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
                                    {processing
                                        ? 'Starting…'
                                        : 'Refresh reviews'}
                                </button>
                            )}
                        </Form>
                    )}
                </div>
            </header>

            {/* Below lg: Summary and Chat tabs under a sticky tab bar. At lg and up both
                panes show side by side, so the tab bar hides and both contents stay mounted. */}
            <Tabs
                defaultValue="summary"
                className="mt-6 gap-4 lg:grid lg:grid-cols-[minmax(0,1fr)_22rem] lg:items-start"
            >
                <TabsList className="sticky top-0 z-10 grid h-11! w-full grid-cols-2 lg:hidden">
                    <TabsTrigger value="summary" className="min-h-10">
                        Summary
                    </TabsTrigger>
                    <TabsTrigger value="chat" className="min-h-10">
                        Chat
                    </TabsTrigger>
                </TabsList>
                <TabsContent
                    value="summary"
                    forceMount
                    className="min-w-0 data-[state=inactive]:hidden lg:data-[state=inactive]:block"
                >
                    <SummaryPanel subject={subject} summary={summary} />
                </TabsContent>
                <TabsContent
                    value="chat"
                    forceMount
                    className="min-w-0 data-[state=inactive]:hidden lg:sticky lg:top-6 lg:data-[state=inactive]:block"
                >
                    <ChatPlaceholder />
                </TabsContent>
            </Tabs>
        </AppLayout>
    );
}
