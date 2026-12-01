import { XIcon } from 'lucide-react';
import { Stars } from '@/components/theme-list';
import {
    Sheet,
    SheetClose,
    SheetContent,
    SheetDescription,
    SheetHeader,
    SheetTitle,
} from '@/components/ui/sheet';
import { useMediaQuery } from '@/hooks/use-media-query';
import { formatDate } from '@/lib/format';
import type { SummaryReview } from '@/types';

/**
 * The cited review's full text: a side sheet on desktop, a bottom sheet on mobile.
 */
export default function ReviewSheet({
    review,
    onClose,
}: {
    review: SummaryReview | null;
    onClose: () => void;
}) {
    const desktop = useMediaQuery('(min-width: 1024px)');

    return (
        <Sheet
            open={review !== null}
            onOpenChange={(open) => !open && onClose()}
        >
            <SheetContent
                side={desktop ? 'right' : 'bottom'}
                showCloseButton={false}
                data-testid="review-sheet"
                className="max-h-[85dvh] gap-0 overflow-y-auto bg-card pb-[max(1rem,env(safe-area-inset-bottom))] lg:max-h-none"
            >
                {review !== null && (
                    <>
                        <SheetHeader className="flex-row items-start gap-3 pr-2">
                            <div className="min-w-0 flex-1">
                                <SheetTitle className="text-base break-words">
                                    Review R{review.id}
                                    {review.title !== null &&
                                        review.title !== '' &&
                                        `: ${review.title}`}
                                </SheetTitle>
                                <SheetDescription className="mt-1 flex flex-wrap items-center gap-x-2">
                                    <Stars rating={review.rating} />
                                    <span>
                                        {formatDate(review.published_at)}
                                        {review.version !== null &&
                                            ` · v${review.version}`}
                                    </span>
                                </SheetDescription>
                            </div>
                            <SheetClose
                                className="-mt-2 inline-flex size-11 shrink-0 items-center justify-center rounded-lg hover:bg-accent focus-visible:ring-2 focus-visible:ring-ring/50 focus-visible:outline-none"
                                aria-label="Close review"
                            >
                                <XIcon className="size-5" />
                            </SheetClose>
                        </SheetHeader>
                        <p className="px-4 pb-4 text-sm break-words whitespace-pre-line text-foreground/80">
                            {review.body}
                        </p>
                    </>
                )}
            </SheetContent>
        </Sheet>
    );
}
