import type { Subject } from '@/types';

export default function SubjectIcon({
    subject,
    size = 'md',
}: {
    subject: Subject;
    size?: 'md' | 'lg';
}) {
    const dimensions = size === 'lg' ? 'size-16' : 'size-11';

    if (subject.icon_url === null) {
        return (
            <div
                aria-hidden="true"
                className={`${dimensions} flex shrink-0 items-center justify-center rounded-xl bg-zinc-200 text-lg font-semibold text-zinc-600 dark:bg-zinc-800 dark:text-zinc-300`}
            >
                {subject.name.charAt(0).toUpperCase()}
            </div>
        );
    }

    return (
        <img
            src={subject.icon_url}
            alt=""
            loading="lazy"
            className={`${dimensions} shrink-0 rounded-xl border border-zinc-200 object-cover dark:border-zinc-800`}
        />
    );
}
