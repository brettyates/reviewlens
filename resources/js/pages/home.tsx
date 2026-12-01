import { Head } from '@inertiajs/react';
import IngestForm from '@/components/ingest-form';
import SavedSubjects from '@/components/saved-subjects';
import AppLayout from '@/layouts/app-layout';
import type { Storefront, Subject } from '@/types';

export default function Home({
    storefronts,
    subjects,
}: {
    storefronts: Storefront[];
    subjects: Subject[];
}) {
    return (
        <AppLayout>
            <Head title="Ingest App Store reviews" />
            <section className="flex flex-col gap-6">
                <div className="flex flex-col gap-2">
                    <h1 className="text-2xl font-semibold tracking-tight md:text-3xl">
                        Analyse an app’s App Store reviews
                    </h1>
                    <p className="max-w-2xl text-zinc-600 dark:text-zinc-400">
                        Paste an app’s App Store link. ReviewLens fetches the
                        most recent reviews from one storefront (Apple’s public
                        feed shows about 500).
                    </p>
                </div>
                <div className="rounded-2xl border border-zinc-200 bg-white p-4 shadow-sm md:p-6 dark:border-zinc-800 dark:bg-zinc-900">
                    <IngestForm storefronts={storefronts} />
                    <p
                        className="mt-4 text-sm text-zinc-500"
                        data-testid="home-note"
                    >
                        Reviews are public Apple content, fetched only when you
                        ask and never used to train AI models.
                    </p>
                </div>
            </section>
            <section className="mt-10 flex flex-col gap-4">
                <h2 className="text-lg font-semibold">Saved apps</h2>
                <SavedSubjects subjects={subjects} />
            </section>
        </AppLayout>
    );
}
