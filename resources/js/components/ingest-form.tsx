import { Form } from '@inertiajs/react';
import IngestionController from '@/actions/App/Http/Controllers/IngestionController';
import type { Storefront } from '@/types';

const fieldClass =
    'min-h-11 w-full rounded-lg border border-zinc-300 bg-white px-3 text-base text-zinc-900 shadow-sm outline-none focus:border-blue-600 focus:ring-2 focus:ring-blue-600/30 dark:border-zinc-700 dark:bg-zinc-900 dark:text-zinc-100';

export default function IngestForm({
    storefronts,
}: {
    storefronts: Storefront[];
}) {
    return (
        <Form
            {...IngestionController.store.form()}
            className="flex flex-col gap-4"
        >
            {({ errors, processing }) => (
                <>
                    <div className="flex flex-col gap-4 md:flex-row md:items-start">
                        <div className="flex min-w-0 flex-1 flex-col gap-1.5">
                            <label
                                htmlFor="url"
                                className="text-sm font-medium"
                            >
                                App Store link
                            </label>
                            <input
                                id="url"
                                name="url"
                                type="url"
                                inputMode="url"
                                autoComplete="off"
                                required
                                placeholder="https://apps.apple.com/us/app/…/id123456789"
                                aria-invalid={errors.url ? true : undefined}
                                aria-describedby={
                                    errors.url ? 'url-error' : undefined
                                }
                                className={fieldClass}
                            />
                            {errors.url && (
                                <p
                                    id="url-error"
                                    className="text-sm break-words text-red-700 dark:text-red-400"
                                >
                                    {errors.url}
                                </p>
                            )}
                        </div>
                        <div className="flex flex-col gap-1.5 md:w-56">
                            <label
                                htmlFor="country"
                                className="text-sm font-medium"
                            >
                                Storefront
                            </label>
                            <select
                                id="country"
                                name="country"
                                defaultValue=""
                                aria-invalid={errors.country ? true : undefined}
                                className={fieldClass}
                            >
                                <option value="">From URL (else US)</option>
                                {storefronts.map((storefront) => (
                                    <option
                                        key={storefront.code}
                                        value={storefront.code}
                                    >
                                        {storefront.name}
                                    </option>
                                ))}
                            </select>
                            {errors.country && (
                                <p className="text-sm break-words text-red-700 dark:text-red-400">
                                    {errors.country}
                                </p>
                            )}
                        </div>
                    </div>
                    <button
                        type="submit"
                        disabled={processing}
                        className="inline-flex min-h-11 items-center justify-center rounded-lg bg-blue-600 px-5 font-medium text-white hover:bg-blue-700 focus-visible:ring-2 focus-visible:ring-blue-600/40 focus-visible:outline-none disabled:opacity-60 md:self-start"
                    >
                        {processing ? 'Checking the app…' : 'Ingest reviews'}
                    </button>
                </>
            )}
        </Form>
    );
}
