import type { IngestionStatus } from '@/types';
import { cn } from '@/lib/utils';

const styles: Record<IngestionStatus, string> = {
    queued: 'bg-zinc-100 text-zinc-700 dark:bg-zinc-800 dark:text-zinc-200',
    running: 'bg-blue-100 text-blue-800 dark:bg-blue-950 dark:text-blue-200',
    succeeded:
        'bg-emerald-100 text-emerald-800 dark:bg-emerald-950 dark:text-emerald-200',
    failed: 'bg-red-100 text-red-800 dark:bg-red-950 dark:text-red-200',
};

const labels: Record<IngestionStatus, string> = {
    queued: 'Queued',
    running: 'Running',
    succeeded: 'Done',
    failed: 'Failed',
};

export default function StatusBadge({ status }: { status: IngestionStatus }) {
    return (
        <span
            data-testid="ingestion-status"
            className={cn(
                'inline-flex items-center rounded-full px-3 py-1 text-sm font-medium',
                styles[status],
            )}
        >
            {labels[status]}
        </span>
    );
}
