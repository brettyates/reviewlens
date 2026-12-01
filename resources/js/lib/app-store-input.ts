/**
 * What the search bar holds, read the way `AppStoreUrl` (PHP) reads it. Display logic
 * only (whether to show the storefront select, whether a paste can submit at once):
 * the server stays the authority on what is valid.
 */
export type AppStoreInput =
    | { kind: 'empty' }
    | { kind: 'other' }
    | { kind: 'id'; appId: string; storefront: null }
    | { kind: 'link'; appId: string | null; storefront: string | null };

const HOSTS = ['apps.apple.com', 'itunes.apple.com'];
const BARE_ID = /^(?:id)?(\d{1,15})$/i;

export function readAppStoreInput(
    input: string,
    storefronts: ReadonlySet<string>,
): AppStoreInput {
    const value = input.trim();

    if (value === '') {
        return { kind: 'empty' };
    }

    const bare = BARE_ID.exec(value);

    if (bare !== null) {
        const appId = (bare[1] ?? '').replace(/^0+/, '');

        return appId === ''
            ? { kind: 'other' }
            : { kind: 'id', appId, storefront: null };
    }

    let url: URL;

    try {
        url = new URL(value.includes('://') ? value : `https://${value}`);
    } catch {
        return { kind: 'other' };
    }

    if (
        !['http:', 'https:'].includes(url.protocol) ||
        !HOSTS.includes(url.hostname.toLowerCase())
    ) {
        return { kind: 'other' };
    }

    const segments = url.pathname.split('/').filter((s) => s !== '');
    const first = (segments[0] ?? '').toLowerCase();
    const idSegment = segments.findLast((s) => /^id\d{1,15}$/.test(s));
    const appId = idSegment?.slice(2).replace(/^0+/, '') ?? '';

    return {
        kind: 'link',
        appId: appId === '' ? null : appId,
        storefront:
            /^[a-z]{2}$/.test(first) && storefronts.has(first) ? first : null,
    };
}

/** A bare ID, or a link without a storefront: the storefront select is needed. */
export function needsStorefront(input: AppStoreInput): boolean {
    return (
        input.kind === 'id' ||
        (input.kind === 'link' && input.storefront === null)
    );
}

/** A full link naming its storefront: a paste can submit without waiting for Go. */
export function isCompleteLink(input: AppStoreInput): boolean {
    return (
        input.kind === 'link' &&
        input.appId !== null &&
        input.storefront !== null
    );
}
