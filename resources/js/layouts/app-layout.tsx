import { Link } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { cn } from '@/lib/utils';
import { home, usage } from '@/routes';

export default function AppLayout({
    children,
    wide = false,
}: {
    children: ReactNode;
    wide?: boolean;
}) {
    const width = wide ? 'max-w-7xl' : 'max-w-5xl';

    return (
        <div className="min-h-dvh bg-zinc-50 text-zinc-900 dark:bg-zinc-950 dark:text-zinc-100">
            <header className="border-b border-zinc-200 bg-white dark:border-zinc-800 dark:bg-zinc-900">
                <div
                    className={cn(
                        'mx-auto flex items-center px-4 py-3 md:px-6',
                        width,
                    )}
                >
                    <Link
                        href={home()}
                        className="inline-flex min-h-11 items-center text-lg font-semibold tracking-tight"
                    >
                        ReviewLens
                    </Link>
                </div>
            </header>
            <main
                className={cn(
                    'mx-auto w-full px-4 py-6 md:px-6 md:py-10',
                    width,
                )}
            >
                {children}
            </main>
            <footer
                className={cn(
                    'mx-auto w-full px-4 pb-8 text-sm text-zinc-500 md:px-6',
                    width,
                )}
            >
                <p className="max-w-2xl" data-testid="site-note">
                    Reviews come from Apple’s public App Store feed and are
                    fetched and analysed only when you ask. They’re not used to
                    train AI models. App Store is a trademark of Apple Inc.
                </p>
                <Link
                    href={usage()}
                    className="inline-flex min-h-11 items-center hover:underline"
                >
                    AI usage and costs
                </Link>
            </footer>
        </div>
    );
}
