import { Link } from '@inertiajs/react';
import IngestionController from '@/actions/App/Http/Controllers/IngestionController';
import SubjectIcon from '@/components/subject-icon';
import { formatDateTime, formatNumber } from '@/lib/format';
import type { Subject } from '@/types';

function SubjectLink({
    subject,
    className,
    children,
}: {
    subject: Subject;
    className?: string;
    children: React.ReactNode;
}) {
    if (subject.latest_ingestion_id === null) {
        return <span className={className}>{children}</span>;
    }

    return (
        <Link
            href={IngestionController.show(subject.latest_ingestion_id)}
            className={className}
        >
            {children}
        </Link>
    );
}

export default function SavedSubjects({ subjects }: { subjects: Subject[] }) {
    if (subjects.length === 0) {
        return (
            <p className="rounded-xl border border-dashed border-zinc-300 p-6 text-center text-sm text-zinc-600 dark:border-zinc-700 dark:text-zinc-400">
                No saved apps yet. Paste an App Store link above to start.
            </p>
        );
    }

    return (
        <>
            <ul
                className="flex flex-col gap-3 md:hidden"
                data-testid="saved-cards"
            >
                {subjects.map((subject) => (
                    <li key={subject.id}>
                        <SubjectLink
                            subject={subject}
                            className="flex min-h-11 items-center gap-3 rounded-xl border border-zinc-200 bg-white p-3 dark:border-zinc-800 dark:bg-zinc-900"
                        >
                            <SubjectIcon subject={subject} />
                            <div className="min-w-0 flex-1">
                                <p className="font-medium break-words">
                                    {subject.name}
                                </p>
                                <p className="text-sm text-zinc-600 dark:text-zinc-400">
                                    {subject.locale_name} ·{' '}
                                    {formatNumber(subject.review_count)} reviews
                                </p>
                                <p className="text-xs text-zinc-500 dark:text-zinc-500">
                                    Last ingested{' '}
                                    {formatDateTime(subject.last_ingested_at)}
                                </p>
                            </div>
                        </SubjectLink>
                    </li>
                ))}
            </ul>
            <table
                className="hidden w-full table-fixed border-collapse text-left text-sm md:table"
                data-testid="saved-table"
            >
                <thead className="text-zinc-600 dark:text-zinc-400">
                    <tr className="border-b border-zinc-200 dark:border-zinc-800">
                        <th className="w-1/2 py-2 pr-4 font-medium">App</th>
                        <th className="py-2 pr-4 font-medium">Storefront</th>
                        <th className="py-2 pr-4 text-right font-medium">
                            Reviews
                        </th>
                        <th className="py-2 font-medium">Last ingested</th>
                    </tr>
                </thead>
                <tbody>
                    {subjects.map((subject) => (
                        <tr
                            key={subject.id}
                            className="border-b border-zinc-100 dark:border-zinc-900"
                        >
                            <td className="py-2 pr-4">
                                <SubjectLink
                                    subject={subject}
                                    className="flex min-h-11 items-center gap-3 hover:underline"
                                >
                                    <SubjectIcon subject={subject} />
                                    <span className="min-w-0 font-medium break-words">
                                        {subject.name}
                                    </span>
                                </SubjectLink>
                            </td>
                            <td className="py-2 pr-4">{subject.locale_name}</td>
                            <td className="py-2 pr-4 text-right tabular-nums">
                                {formatNumber(subject.review_count)}
                            </td>
                            <td className="py-2">
                                {formatDateTime(subject.last_ingested_at)}
                            </td>
                        </tr>
                    ))}
                </tbody>
            </table>
        </>
    );
}
