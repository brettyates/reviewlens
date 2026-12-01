import { MoonIcon, SunIcon } from 'lucide-react';
import { useEffect, useState } from 'react';
import { applyTheme, currentTheme, storedTheme } from '@/lib/theme';
import type { Theme } from '@/lib/theme';

/**
 * Switches between the light and dark theme and remembers the choice. Until one is
 * made, the theme follows the OS, live.
 */
export default function ThemeToggle({ className }: { className?: string }) {
    const [theme, setTheme] = useState<Theme>(() =>
        typeof document === 'undefined' ? 'light' : currentTheme(),
    );

    useEffect(() => {
        const media = window.matchMedia('(prefers-color-scheme: dark)');
        const follow = () => {
            if (storedTheme() === null) {
                const next: Theme = media.matches ? 'dark' : 'light';
                applyTheme(next, false);
                setTheme(next);
            }
        };
        media.addEventListener('change', follow);

        return () => media.removeEventListener('change', follow);
    }, []);

    const next: Theme = theme === 'dark' ? 'light' : 'dark';

    return (
        <button
            type="button"
            onClick={() => {
                applyTheme(next, true);
                setTheme(next);
            }}
            aria-label={`Switch to ${next} theme`}
            title={`Switch to ${next} theme`}
            data-testid="theme-toggle"
            data-theme={theme}
            className={className}
        >
            {theme === 'dark' ? (
                <SunIcon className="size-5" aria-hidden="true" />
            ) : (
                <MoonIcon className="size-5" aria-hidden="true" />
            )}
        </button>
    );
}
