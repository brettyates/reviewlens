import { HistoryIcon } from 'lucide-react';
import { useMemo } from 'react';
import type { ClipboardEvent, FormEvent } from 'react';
import {
    isCompleteLink,
    needsStorefront,
    readAppStoreInput,
} from '@/lib/app-store-input';
import type { Storefront } from '@/types';

/** Used when the page has no shared storefront list (a 404 for an unknown route). */
const FALLBACK_STOREFRONTS: Storefront[] = [
    { code: 'us', name: 'United States' },
];

/**
 * The search bar: a link or app ID, Go level on its right, the storefront select only
 * when the input names no storefront, and History centred underneath.
 *
 * Once a link is submitted and the bar has docked, Go stays disabled and History
 * hidden until the input holds a different link or ID.
 */
export default function LensSearch({
    storefronts,
    url,
    country,
    processing,
    docked,
    lastSubmitted,
    errors,
    onUrlChange,
    onCountryChange,
    onSubmit,
    onOpenHistory,
}: {
    storefronts: Storefront[] | undefined;
    url: string;
    country: string;
    processing: boolean;
    docked: boolean;
    lastSubmitted: string | null;
    errors: { url?: string; country?: string };
    onUrlChange: (url: string) => void;
    onCountryChange: (country: string) => void;
    onSubmit: (url: string, country: string) => void;
    onOpenHistory: () => void;
}) {
    const list =
        storefronts !== undefined && storefronts.length > 0
            ? storefronts
            : FALLBACK_STOREFRONTS;
    const codes = useMemo(() => new Set(list.map((s) => s.code)), [list]);
    const showCountry = needsStorefront(readAppStoreInput(url, codes));
    const sameAsSubmitted = (value: string) =>
        docked && lastSubmitted !== null && value.trim() === lastSubmitted;
    const locked = sameAsSubmitted(url);

    const submit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        onSubmit(url, showCountry ? country : '');
    };

    // A pasted full link already names its storefront, so it starts at once. A bare ID
    // or a link without a storefront waits for the select and Go.
    const paste = (event: ClipboardEvent<HTMLInputElement>) => {
        const pasted = event.clipboardData.getData('text').trim();

        if (
            processing ||
            sameAsSubmitted(pasted) ||
            !isCompleteLink(readAppStoreInput(pasted, codes))
        ) {
            return;
        }

        event.preventDefault();
        onUrlChange(pasted);
        onSubmit(pasted, '');
    };

    const errorIds = [
        errors.url !== undefined ? 'url-error' : null,
        errors.country !== undefined ? 'country-error' : null,
    ].filter((id) => id !== null);

    return (
        <form
            role="search"
            onSubmit={submit}
            className="flex flex-col gap-3"
            data-testid="lens-search"
        >
            <label htmlFor="url" className="sr-only">
                App Store link or app ID
            </label>
            <div className="flex items-start gap-2">
                <input
                    id="url"
                    name="url"
                    type="text"
                    inputMode="url"
                    autoComplete="off"
                    autoCapitalize="off"
                    spellCheck={false}
                    required
                    value={url}
                    onChange={(event) => onUrlChange(event.target.value)}
                    onPaste={paste}
                    placeholder="Paste an App Store link or app ID"
                    aria-invalid={errors.url !== undefined ? true : undefined}
                    aria-describedby={
                        errorIds.length > 0 ? errorIds.join(' ') : undefined
                    }
                    className="min-h-11 min-w-0 flex-1 rounded-lg border border-border bg-card px-3 text-base text-foreground shadow-sm outline-none placeholder:text-muted-foreground focus:border-ring focus:ring-2 focus:ring-ring/30"
                />
                <button
                    type="submit"
                    disabled={processing || locked}
                    aria-busy={processing || undefined}
                    className="inline-flex min-h-11 min-w-11 shrink-0 cursor-pointer items-center justify-center rounded-lg bg-primary px-4 font-semibold text-primary-foreground shadow-sm hover:bg-primary/90 focus-visible:ring-2 focus-visible:ring-ring/50 focus-visible:ring-offset-2 focus-visible:ring-offset-background focus-visible:outline-none disabled:cursor-not-allowed disabled:opacity-60"
                >
                    Go
                </button>
            </div>
            {errors.url !== undefined && (
                <p
                    id="url-error"
                    className="text-sm break-words text-destructive"
                >
                    {errors.url}
                </p>
            )}
            {showCountry && (
                <div className="flex flex-col gap-1.5 sm:w-72">
                    <label htmlFor="country" className="text-sm font-medium">
                        Storefront
                    </label>
                    <select
                        id="country"
                        name="country"
                        value={country}
                        onChange={(event) =>
                            onCountryChange(event.target.value)
                        }
                        aria-invalid={
                            errors.country !== undefined ? true : undefined
                        }
                        className="min-h-11 w-full rounded-lg border border-border bg-card px-3 text-base text-foreground shadow-sm outline-none focus:border-ring focus:ring-2 focus:ring-ring/30"
                    >
                        {list.map((storefront) => (
                            <option
                                key={storefront.code}
                                value={storefront.code}
                            >
                                {storefront.name}
                            </option>
                        ))}
                    </select>
                    {errors.country !== undefined && (
                        <p
                            id="country-error"
                            className="text-sm break-words text-destructive"
                        >
                            {errors.country}
                        </p>
                    )}
                </div>
            )}
            {!locked && (
                <button
                    type="button"
                    onClick={onOpenHistory}
                    className="inline-flex min-h-11 cursor-pointer items-center gap-2 self-center rounded-lg px-4 text-sm font-medium text-muted-foreground hover:bg-accent hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring/50 focus-visible:outline-none"
                >
                    <HistoryIcon className="size-4" aria-hidden="true" />
                    History
                </button>
            )}
        </form>
    );
}
