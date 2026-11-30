export function formatDateTime(iso: string | null): string {
    if (iso === null) {
        return 'Never';
    }

    return new Date(iso).toLocaleString(undefined, {
        dateStyle: 'medium',
        timeStyle: 'short',
    });
}

export function formatNumber(value: number): string {
    return value.toLocaleString();
}
