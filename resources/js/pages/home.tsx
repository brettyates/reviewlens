import { Head } from '@inertiajs/react';
import type { ReactNode } from 'react';
import LensShell from '@/layouts/lens-shell';

/**
 * The first view: only the search bar (in the shell), centred.
 */
export default function Home() {
    return (
        <>
            <Head title="Analyse App Store reviews" />
            <h1 className="sr-only">Analyse an app’s App Store reviews</h1>
            <p className="mx-auto max-w-xl text-center text-sm text-muted-foreground">
                ReviewLens fetches an app’s most recent reviews from one App
                Store storefront (Apple’s public feed shows about 500),
                summarises them and answers questions about them.
            </p>
        </>
    );
}

Home.layout = (page: ReactNode) => <LensShell>{page}</LensShell>;
