import { Form, Head, usePoll } from '@inertiajs/react';
import { useEffect } from 'react';
import type { ReactNode } from 'react';
import RefreshSubjectController from '@/actions/App/Http/Controllers/RefreshSubjectController';
import ChatPanel from '@/components/chat-panel';
import CoverageCard from '@/components/coverage-card';
import RatingDistributionChart from '@/components/rating-distribution-chart';
import RatingTrendChart from '@/components/rating-trend-chart';
import ReadinessBadge from '@/components/readiness-badge';
import SubjectIcon from '@/components/subject-icon';
import ThemeList from '@/components/theme-list';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs';
import StoreLink from '@/components/store-link';
import LensShell from '@/layouts/lens-shell';
import type { Conversation, Ingestion, Subject, Summary } from '@/types';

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

export default function ShowSubject({
    subject,
    ingestion,
    summary,
    conversation,
    questionMaxChars,
}: {
    subject: Subject;
    ingestion: Ingestion | null;
    summary: Summary;
    conversation: Conversation | null;
    questionMaxChars: number;
}) {
    const ingesting =
        ingestion !== null &&
        (ingestion.status === 'queued' || ingestion.status === 'running');
    const extracting =
        summary.themes_status === 'pending' ||
        summary.themes_status === 'running';
    // Progress polls every second while reviews are pulled (a page lands every few
    // seconds), then every two while the summary is generated.
    const only = { only: ['subject', 'ingestion', 'summary'] };
    const fastPoll = usePoll(1000, only, { autoStart: false });
    const slowPoll = usePoll(2000, only, { autoStart: false });
    const { start: startFast, stop: stopFast } = fastPoll;
    const { start: startSlow, stop: stopSlow } = slowPoll;

    useEffect(() => {
        if (ingesting) {
            stopSlow();
            startFast();
        } else if (extracting) {
            stopFast();
            startSlow();
        } else {
            stopFast();
            stopSlow();
        }

        return () => {
            stopFast();
            stopSlow();
        };
    }, [ingesting, extracting, startFast, stopFast, startSlow, stopSlow]);

    // While an answer is pending, poll only the conversation.
    const answering = conversation?.pending ?? false;
    const chatPoll = usePoll(
        1500,
        { only: ['conversation'] },
        { autoStart: false },
    );
    const startChat = chatPoll.start;
    const stopChat = chatPoll.stop;

    useEffect(() => {
        if (answering) {
            startChat();
        } else {
            stopChat();
        }

        return stopChat;
    }, [answering, startChat, stopChat]);

    return (
        <>
            <Head title={subject.name} />

            <header className="flex flex-col gap-3 md:flex-row md:items-start md:justify-between">
                <div className="flex min-w-0 items-start gap-4">
                    <SubjectIcon subject={subject} size="lg" />
                    <div className="min-w-0 flex-1">
                        <h1 className="text-xl font-semibold tracking-tight break-words md:text-2xl">
                            {subject.name}
                        </h1>
                        <p className="text-sm text-muted-foreground">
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
                        <div>
                            <ReadinessBadge readiness={summary.readiness} />
                        </div>
                    </div>
                </div>
                <div className="flex shrink-0 flex-col gap-2 md:items-end">
                    {/* While reviews are pulled, the progress above the page stands in
                        for the refresh button. */}
                    {!ingesting && (
                        <Form
                            {...RefreshSubjectController.form(subject.id)}
                            className="flex"
                        >
                            {({ processing }) => (
                                <button
                                    type="submit"
                                    disabled={processing}
                                    className="inline-flex min-h-11 w-full items-center justify-center rounded-lg bg-primary px-5 font-medium text-primary-foreground hover:bg-primary/90 focus-visible:ring-2 focus-visible:ring-ring/50 focus-visible:outline-none disabled:opacity-60 md:w-auto"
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
                defaultValue={conversation === null ? 'summary' : 'chat'}
                className="mt-6 gap-4 lg:grid lg:grid-cols-[minmax(0,1fr)_26rem] lg:items-start"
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
                    className="min-w-0 data-[state=inactive]:hidden lg:sticky lg:top-6 lg:max-h-[calc(100dvh-3rem)] lg:overflow-y-auto lg:data-[state=inactive]:block"
                >
                    <ChatPanel
                        subject={subject}
                        conversation={conversation}
                        questionMaxChars={questionMaxChars}
                        ingesting={ingesting}
                    />
                </TabsContent>
            </Tabs>
        </>
    );
}

ShowSubject.layout = (page: ReactNode) => <LensShell>{page}</LensShell>;
