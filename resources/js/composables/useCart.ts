import { useStorage } from '@vueuse/core';
import { computed } from 'vue';
import type { CatalogItem } from '@/types/wholesale';

export type CartLine = {
    sku: string;
    name: string;
    unit: string;
    price_cents: number;
    breaks: CatalogItem['volume_breaks'];
    qty: number;
};

const lines = useStorage<CartLine[]>('wholesale.cart', []);
// One key per cart content: a double submit or a retry after a timeout places one order.
const idempotencyKey = useStorage<string>(
    'wholesale.cart.key',
    crypto.randomUUID(),
);

/** Unit price for a quantity: best volume break reached, else the tier price. The server has the final say. */
export function unitFor(
    line: Pick<CartLine, 'price_cents' | 'breaks'>,
    qty: number,
): number {
    return line.breaks
        .filter((b) => qty >= b.min_qty)
        .reduce((best, b) => Math.min(best, b.unit_cents), line.price_cents);
}

export function useCart() {
    const renewKey = () => (idempotencyKey.value = crypto.randomUUID());

    function add(item: CatalogItem, qty: number) {
        const existing = lines.value.find((l) => l.sku === item.sku);

        if (existing) {
            existing.qty += qty;
        } else {
            lines.value.push({
                sku: item.sku,
                name: item.name,
                unit: item.unit,
                price_cents: item.price_cents,
                breaks: item.volume_breaks,
                qty,
            });
        }

        renewKey();
    }

    function setQty(sku: string, qty: number) {
        const line = lines.value.find((l) => l.sku === sku);

        if (line) {
            line.qty = Math.max(1, Math.floor(qty) || 1);
            renewKey();
        }
    }

    function remove(sku: string) {
        lines.value = lines.value.filter((l) => l.sku !== sku);
        renewKey();
    }

    function clear() {
        lines.value = [];
        renewKey();
    }

    const count = computed(() => lines.value.reduce((n, l) => n + l.qty, 0));
    const netCents = computed(() =>
        lines.value.reduce((sum, l) => sum + unitFor(l, l.qty) * l.qty, 0),
    );

    return {
        lines,
        idempotencyKey,
        add,
        setQty,
        remove,
        clear,
        count,
        netCents,
    };
}
