import { Head, Link } from '@inertiajs/react';
import type { ReactNode } from 'react';
import LensShell from '@/layouts/lens-shell';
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
        <>
            <Head title={title} />
            <section className="flex flex-col items-start gap-4">
                <p className="text-sm font-medium text-muted-foreground">
                    Error {status}
                </p>
                <h1 className="text-2xl font-semibold tracking-tight">
                    {title}
                </h1>
                <p
                    className="max-w-2xl break-words text-foreground/80"
                    data-testid="error-message"
                >
                    {message}
                </p>
                <Link
                    href={home()}
                    className="inline-flex min-h-11 items-center justify-center rounded-lg border border-border px-5 font-medium hover:bg-accent"
                >
                    Back to ReviewLens
                </Link>
            </section>
        </>
    );
}

Error.layout = (page: ReactNode) => <LensShell>{page}</LensShell>;
