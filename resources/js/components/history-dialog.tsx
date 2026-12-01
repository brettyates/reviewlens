import { XIcon } from 'lucide-react';
import SubjectIcon from '@/components/subject-icon';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { formatDateTime, formatNumber } from '@/lib/format';
import type { Subject } from '@/types';

/**
 * A modal, centred on screen: saved apps, newest first (site-wide, up to 50). Picking one opens its saved workbench:
 * no re-ingest, so no Apple requests or AI cost.
 */
export default function HistoryDialog({
    open,
    onOpenChange,
    history,
    onPick,
}: {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    history: Subject[] | undefined;
    onPick: (subject: Subject) => void;
}) {
    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent
                data-testid="history-dialog"
                className="max-h-[85dvh] gap-0 overflow-y-auto bg-card"
            >
                <DialogHeader className="flex-row items-start gap-3 pr-2">
                    <div className="min-w-0 flex-1">
                        <DialogTitle className="text-base">History</DialogTitle>
                        <DialogDescription>
                            Saved apps. Opening one shows its saved reviews; use
                            Refresh reviews there to fetch new ones.
                        </DialogDescription>
                    </div>
                    <DialogClose
                        className="-mt-2 inline-flex size-11 shrink-0 items-center justify-center rounded-lg hover:bg-accent focus-visible:ring-2 focus-visible:ring-ring/50 focus-visible:outline-none"
                        aria-label="Close history"
                    >
                        <XIcon className="size-5" />
                    </DialogClose>
                </DialogHeader>
                <div className="px-4 pb-4">
                    {history === undefined ? (
                        <p
                            role="status"
                            className="text-sm text-muted-foreground"
                        >
                            Loading saved apps…
                        </p>
                    ) : history.length === 0 ? (
                        <p className="rounded-xl border border-dashed border-border p-6 text-center text-sm text-muted-foreground">
                            No saved apps yet. Paste an App Store link or app ID
                            to start.
                        </p>
                    ) : (
                        <ul
                            className="flex flex-col gap-2"
                            data-testid="history-list"
                        >
                            {history.map((subject) => (
                                <li key={subject.id}>
                                    <button
                                        type="button"
                                        onClick={() => onPick(subject)}
                                        data-testid="history-item"
                                        className="flex min-h-11 w-full items-center gap-3 rounded-xl border border-border bg-card p-3 text-left hover:bg-accent focus-visible:ring-2 focus-visible:ring-ring/50 focus-visible:outline-none"
                                    >
                                        <SubjectIcon subject={subject} />
                                        <span className="min-w-0 flex-1">
                                            <span className="block font-medium break-words">
                                                {subject.name}
                                            </span>
                                            <span className="block text-sm text-muted-foreground">
                                                {subject.locale_name} ·{' '}
                                                {formatNumber(
                                                    subject.review_count,
                                                )}{' '}
                                                reviews
                                            </span>
                                            <span className="block text-xs text-muted-foreground">
                                                Last ingested{' '}
                                                {formatDateTime(
                                                    subject.last_ingested_at,
                                                )}
                                            </span>
                                        </span>
                                    </button>
                                </li>
                            ))}
                        </ul>
                    )}
                </div>
            </DialogContent>
        </Dialog>
    );
}
