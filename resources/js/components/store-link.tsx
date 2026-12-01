import type { Subject } from '@/types';

/**
 * Credits Apple and links to the subject's own App Store page, opened in a new tab.
 */
export default function StoreLink({ subject }: { subject: Subject }) {
    return (
        <a
            href={subject.store_url}
            target="_blank"
            rel="noopener noreferrer"
            className="inline-flex min-h-11 items-center text-sm text-link hover:underline"
            data-testid="store-link"
        >
            View on the App Store
            <span aria-hidden="true">&nbsp;↗</span>
            <span className="sr-only"> (opens in a new tab)</span>
        </a>
    );
}
