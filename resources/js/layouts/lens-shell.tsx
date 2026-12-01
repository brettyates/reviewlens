import { Link, router, usePage } from '@inertiajs/react';
import { ArrowLeftIcon } from 'lucide-react';
import { useEffect, useState } from 'react';
import type { ReactNode } from 'react';
import IngestionController from '@/actions/App/Http/Controllers/IngestionController';
import SubjectController from '@/actions/App/Http/Controllers/SubjectController';
import AnalysisProgress, {
    isProgressActive,
    isProgressVisible,
} from '@/components/analysis-progress';
import AppIcon from '@/components/app-icon';
import HistoryDialog from '@/components/history-dialog';
import LensSearch from '@/components/lens-search';
import ThemeToggle from '@/components/theme-toggle';
import { cn } from '@/lib/utils';
import { home, usage } from '@/routes';
import type { Ingestion, Subject } from '@/types';

/**
 * The persistent shell of every page (attached as `Page.layout`, so it stays mounted
 * across visits): the theme toggle (top right), the brand (above the input on the
 * start view only), the search bar, the analysis progress (a card overlaid just below
 * the docked bar, with the page behind it blurred) and the footer.
 *
 * The bar sits in the vertical centre on the home page until a lookup starts, then
 * docks at the top; every other page shows it docked. The move is a padding
 * transition, off with reduced motion. Docked, a back arrow at the content's left edge
 * returns to the centred start view, and any visit to that view clears the input.
 */
export default function LensShell({ children }: { children: ReactNode }) {
    const page = usePage();
    const { component } = page;
    const props = page.props;
    const [url, setUrl] = useState('');
    // The link or ID last submitted (or picked from History), to tell a new one apart.
    const [lastSubmitted, setLastSubmitted] = useState<string | null>(null);
    const [country, setCountry] = useState('us');
    const [processing, setProcessing] = useState(false);
    const [opening, setOpening] = useState(false);
    const [historyOpen, setHistoryOpen] = useState(false);

    const docked = component !== 'home' || processing || opening;
    const onSubject = component === 'subjects/show';
    const width = onSubject ? 'max-w-7xl' : 'max-w-5xl';
    const ingestion = onSubject ? (props.ingestion as Ingestion | null) : null;
    // A 404 for an unknown route renders without the web middleware: no shared errors.
    const errors = (props.errors ?? {}) as { url?: string; country?: string };

    const progress = {
        lookingUp: processing,
        ingestion,
    };
    // Work under way: the card overlays the page below the bar and the page blurs.
    // A failed ingestion's card sits in the page flow instead, so it never covers the
    // workbench (and its Refresh reviews) for good.
    const showProgress = isProgressActive(progress);
    const showFailure = !showProgress && isProgressVisible(progress);

    // Going back to the start view (back arrow, brand link, "Back to ReviewLens", or
    // the browser's back button) clears the input. A failed submit lands on the start
    // view too, but as a POST redirect, so it keeps what was typed.
    useEffect(() => {
        const clear = () => {
            setUrl('');
            setLastSubmitted(null);
        };
        const offStart = router.on('start', (event) => {
            const { visit } = event.detail;

            if (
                visit.method === 'get' &&
                visit.url.pathname === home().url &&
                visit.only.length === 0
            ) {
                clear();
            }
        });
        const offNavigate = router.on('navigate', (event) => {
            if (
                event.detail.type === 'history' &&
                event.detail.page.component === 'home'
            ) {
                clear();
            }
        });

        return () => {
            offStart();
            offNavigate();
        };
    }, []);

    const submit = (value: string, storefront: string) => {
        setLastSubmitted(value.trim());
        router.post(
            IngestionController.store.url(),
            { url: value, country: storefront },
            {
                onStart: () => setProcessing(true),
                onFinish: () => setProcessing(false),
                // A rejected link can be fixed and sent again as it is.
                onError: () => setLastSubmitted(null),
            },
        );
    };

    const openHistory = () => {
        setHistoryOpen(true);

        // An error page's URL may not answer a GET (a failed POST), so load the list
        // from the home page instead; the shell, and so the open sheet, persists.
        if (component === 'error') {
            router.visit(home(), {
                onSuccess: () => router.reload({ only: ['history'] }),
            });
        } else {
            router.reload({ only: ['history'] });
        }
    };

    const pick = (subject: Subject) => {
        setUrl(subject.store_url);
        setLastSubmitted(subject.store_url);
        setHistoryOpen(false);
        router.visit(SubjectController.show(subject.id), {
            onStart: () => setOpening(true),
            onFinish: () => setOpening(false),
        });
    };

    return (
        <div className="relative flex min-h-dvh flex-col bg-background text-foreground">
            {/* Top right, level with the docked input (both 2.75rem tall, 1rem down). */}
            <ThemeToggle className="absolute top-4 right-4 z-40 inline-flex size-11 cursor-pointer items-center justify-center rounded-lg text-muted-foreground hover:bg-accent hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring/50 focus-visible:outline-none md:right-6" />
            <div
                data-docked={docked}
                data-testid="lens-bar"
                className={cn(
                    'relative z-30 mx-auto w-full px-4 transition-[padding-top] duration-500 ease-out motion-reduce:transition-none motion-reduce:duration-0 md:px-6',
                    width,
                    // Undocked, the input row's centre sits on the viewport's centre.
                    docked ? 'pt-4' : 'pt-[calc(50dvh-1.375rem)]',
                )}
            >
                {/* Same width and padding as <main>, so the back arrow sits flush with the
                    content's left edge while the bar stays centred (from md up). The
                    right column keeps the docked bar clear of the theme toggle. */}
                <div
                    className={cn(
                        'relative grid gap-x-2',
                        docked
                            ? 'grid-cols-[2.75rem_minmax(0,1fr)_2.75rem] md:grid-cols-[2.75rem_minmax(0,42rem)_2.75rem] md:justify-between'
                            : 'grid-cols-[minmax(0,42rem)] justify-center',
                    )}
                >
                    {docked && (
                        <div className="flex h-11 items-center">
                            <Link
                                href={home()}
                                aria-label="Back to the start"
                                data-testid="back-home"
                                className="inline-flex size-11 cursor-pointer items-center justify-start rounded-lg text-muted-foreground hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring/50 focus-visible:outline-none"
                            >
                                <ArrowLeftIcon
                                    className="size-6"
                                    aria-hidden="true"
                                />
                            </Link>
                        </div>
                    )}
                    <div className="relative min-w-0">
                        {/* The brand, centred above the input on the start view. Positioned
                            out of flow so the input stays on the viewport's centre; it fades
                            out as the bar docks (just hides with reduced motion). */}
                        <div
                            data-testid="brand"
                            aria-hidden={docked || undefined}
                            className={cn(
                                'absolute inset-x-0 bottom-full mb-6 flex items-center justify-center gap-3 text-2xl font-semibold tracking-tight text-foreground transition-[opacity,visibility] duration-300 ease-out motion-reduce:transition-none motion-reduce:duration-0',
                                docked
                                    ? 'invisible opacity-0'
                                    : 'visible opacity-100',
                            )}
                        >
                            <AppIcon className="size-10 rounded-lg" />
                            ReviewLens
                        </div>
                        <LensSearch
                            storefronts={props.storefronts}
                            url={url}
                            country={country}
                            processing={processing}
                            docked={docked && component !== 'error'}
                            lastSubmitted={lastSubmitted}
                            errors={errors}
                            onUrlChange={setUrl}
                            onCountryChange={setCountry}
                            onSubmit={submit}
                            onOpenHistory={openHistory}
                        />
                        {showFailure && (
                            <div className="mt-3">
                                <AnalysisProgress {...progress} />
                            </div>
                        )}
                    </div>
                    {docked && <div aria-hidden="true" />}

                    {/* Overlaid just below the bar, centred, so it never shifts the page. */}
                    {showProgress && (
                        <div
                            data-testid="progress-dock"
                            className="pointer-events-none absolute inset-x-0 top-full mt-3 flex justify-center"
                        >
                            <div className="pointer-events-auto w-full max-w-md">
                                <AnalysisProgress {...progress} />
                            </div>
                        </div>
                    )}
                </div>
            </div>

            <main
                data-blurred={showProgress}
                className={cn(
                    'mx-auto w-full flex-1 px-4 py-6 md:px-6 md:py-8',
                    width,
                    // While the card shows, the page behind it blurs slightly; the bar, back
                    // arrow and theme toggle stay sharp. Instant with reduced motion.
                    'transition-[filter] duration-300 ease-out motion-reduce:transition-none motion-reduce:duration-0',
                    showProgress && 'blur-[2px]',
                )}
            >
                {children}
            </main>

            <footer
                className={cn(
                    'mx-auto flex w-full flex-col items-center gap-1 px-4 pt-6 pb-8 text-center text-sm text-muted-foreground md:px-6',
                    width,
                    'transition-[filter] duration-300 ease-out motion-reduce:transition-none motion-reduce:duration-0',
                    showProgress && 'blur-[2px]',
                )}
            >
                <Link
                    href={usage()}
                    className="inline-flex min-h-11 items-center text-link hover:underline"
                >
                    Admin: AI usage and costs
                </Link>
                <p className="mx-auto max-w-2xl" data-testid="site-note">
                    Reviews come from Apple’s public App Store feed and are
                    fetched and analysed only when you ask. They’re not used to
                    train AI models. App Store is a trademark of Apple Inc.
                </p>
            </footer>

            <HistoryDialog
                open={historyOpen}
                onOpenChange={setHistoryOpen}
                history={props.history}
                onPick={pick}
            />
        </div>
    );
}
