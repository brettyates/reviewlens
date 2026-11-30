import { cn } from '@/lib/utils';
import type { Readiness } from '@/types';

export default function ReadinessBadge({
    readiness,
}: {
    readiness: Readiness;
}) {
    return (
        <p
            data-testid="readiness-badge"
            data-ready={readiness.ready}
            role="status"
            className={cn(
                'inline-flex max-w-full items-start gap-2 rounded-lg px-3 py-2 text-sm font-medium break-words',
                readiness.ready
                    ? 'bg-emerald-100 text-emerald-800 dark:bg-emerald-950 dark:text-emerald-200'
                    : 'bg-amber-100 text-amber-900 dark:bg-amber-950 dark:text-amber-200',
            )}
        >
            <span aria-hidden="true">{readiness.ready ? '✓' : '!'}</span>
            <span className="min-w-0">{readiness.message}</span>
        </p>
    );
}
