import { Link } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { home } from '@/routes';

export default function AppLayout({ children }: { children: ReactNode }) {
    return (
        <div className="min-h-dvh bg-zinc-50 text-zinc-900 dark:bg-zinc-950 dark:text-zinc-100">
            <header className="border-b border-zinc-200 bg-white dark:border-zinc-800 dark:bg-zinc-900">
                <div className="mx-auto flex max-w-5xl items-center px-4 py-3 md:px-6">
                    <Link
                        href={home()}
                        className="inline-flex min-h-11 items-center text-lg font-semibold tracking-tight"
                    >
                        ReviewLens
                    </Link>
                </div>
            </header>
            <main className="mx-auto w-full max-w-5xl px-4 py-6 md:px-6 md:py-10">
                {children}
            </main>
        </div>
    );
}
