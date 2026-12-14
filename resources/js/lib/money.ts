import { usePage } from '@inertiajs/vue3';

export function useMoney() {
    const currency = (usePage().props.currency as string) || 'EUR';
    const fmt = new Intl.NumberFormat(undefined, {
        style: 'currency',
        currency,
    });

    return (cents: number) => fmt.format(cents / 100);
}

export function formatDate(iso: string | null): string {
    if (!iso) {
        return '';
    }

    return new Date(iso).toLocaleDateString(undefined, {
        day: '2-digit',
        month: 'short',
        year: 'numeric',
    });
}
