/**
 * The light/dark theme. The `.dark` class on <html> drives every colour (app.css);
 * the inline script in app.blade.php sets it before first paint from the stored choice,
 * else the OS. Storage is wrapped: private modes and blocked storage just don't persist.
 */
export type Theme = 'light' | 'dark';

export const THEME_KEY = 'reviewlens-theme';

export function storedTheme(): Theme | null {
    try {
        const value = window.localStorage.getItem(THEME_KEY);

        return value === 'light' || value === 'dark' ? value : null;
    } catch {
        return null;
    }
}

export function currentTheme(): Theme {
    return document.documentElement.classList.contains('dark')
        ? 'dark'
        : 'light';
}

export function applyTheme(theme: Theme, persist: boolean): void {
    document.documentElement.classList.toggle('dark', theme === 'dark');

    if (persist) {
        try {
            window.localStorage.setItem(THEME_KEY, theme);
        } catch {
            // Not persisted; the choice still holds for this page view.
        }
    }
}
