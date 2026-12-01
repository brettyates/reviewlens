import { Head, Link } from '@inertiajs/react';
import AppLayout from '@/layouts/app-layout';
import { home } from '@/routes';

const titles: Record<number, string> = {
    403: 'Request blocked',
    404: 'Page not found',
    419: 'Page expired',
    429: 'Slow down a little',
};

export default function Error({
    status,
    message,
}: {
    status: number;
    message: string;
}) {
    const title = titles[status] ?? 'Something went wrong';

    return (
        <AppLayout>
            <Head title={title} />
            <section className="flex flex-col items-start gap-4">
                <p className="text-sm font-medium text-zinc-500">
                    Error {status}
                </p>
                <h1 className="text-2xl font-semibold tracking-tight">
                    {title}
                </h1>
                <p
                    className="max-w-2xl break-words text-zinc-700 dark:text-zinc-300"
                    data-testid="error-message"
                >
                    {message}
                </p>
                <Link
                    href={home()}
                    className="inline-flex min-h-11 items-center justify-center rounded-lg border border-zinc-300 px-5 font-medium hover:bg-zinc-100 dark:border-zinc-700 dark:hover:bg-zinc-800"
                >
                    Back to ReviewLens
                </Link>
            </section>
        </AppLayout>
    );
}
