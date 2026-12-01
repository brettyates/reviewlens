import type { Storefront, Subject } from './models';

export {};

declare module 'react' {
    interface InputHTMLAttributes<T> {
        passwordrules?: string;
    }
}

declare module '@inertiajs/core' {
    export interface InertiaConfig {
        sharedPageProps: {
            name: string;
            // Shared by HandleInertiaRequests; missing on a 404 for an unknown route,
            // which renders without the web middleware.
            storefronts?: Storefront[];
            // Optional prop: only present after a partial reload asking for it.
            history?: Subject[];
            [key: string]: unknown;
        };
    }
}
