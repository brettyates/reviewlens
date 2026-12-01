import { cn } from '@/lib/utils';

/**
 * The ReviewLens app icon, light or dark with the theme (the `.dark` class, so it
 * follows the toggle). Shown only in the brand above the start-view input (the favicons are separate files
 * in public/, which follow the OS). To change the art, replace
 * public/brand/icon-light@2x.png and public/brand/icon-dark@2x.png.
 */
export default function AppIcon({ className }: { className?: string }) {
    const shared = cn('size-7 shrink-0 rounded-md', className);

    return (
        <>
            <img
                src="/brand/icon-light@2x.png"
                alt=""
                width={28}
                height={28}
                data-testid="app-icon"
                data-variant="light"
                className={cn(shared, 'dark:hidden')}
            />
            <img
                src="/brand/icon-dark@2x.png"
                alt=""
                width={28}
                height={28}
                data-testid="app-icon"
                data-variant="dark"
                className={cn(shared, 'hidden dark:block')}
            />
        </>
    );
}
