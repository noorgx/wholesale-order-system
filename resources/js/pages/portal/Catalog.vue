<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { Search, ShoppingCart } from '@lucide/vue';
import { useDebounceFn } from '@vueuse/core';
import { reactive, ref } from 'vue';
import { toast } from 'vue-sonner';
import Heading from '@/components/Heading.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { useCart } from '@/composables/useCart';
import { useMoney } from '@/lib/money';
import { cart as cartRoute, catalog } from '@/routes/portal';
import type { CatalogItem, CursorPage } from '@/types/wholesale';

const props = defineProps<{
    products: CursorPage<CatalogItem>;
    categories: string[];
    filters: { q: string; category: string };
    tier: { name: string; discount_bps: number };
}>();

defineOptions({
    layout: { breadcrumbs: [{ title: 'Catalog', href: catalog() }] },
});

const money = useMoney();
const cart = useCart();
const form = reactive({ q: props.filters.q, category: props.filters.category });
const qty = ref<Record<string, number>>({});

const search = useDebounceFn(() => {
    router.get(
        catalog().url,
        { q: form.q || undefined, category: form.category || undefined },
        { preserveState: true, replace: true },
    );
}, 250);

function add(item: CatalogItem) {
    const n = Math.max(1, Math.floor(qty.value[item.sku] || 1));
    cart.add(item, n);
    qty.value[item.sku] = 1;
    toast.success(`${n} x ${item.sku} added to cart`);
}
</script>

<template>
    <Head title="Catalog" />
    <div class="flex flex-col gap-4 p-4">
        <div class="flex flex-wrap items-end justify-between gap-3">
            <Heading
                title="Catalog"
                :description="`Your prices: ${props.tier.name} tier. Volume prices apply automatically.`"
            />
            <Button as-child variant="outline">
                <Link :href="cartRoute()">
                    <ShoppingCart class="size-4" /> Cart ({{
                        cart.count.value
                    }})
                </Link>
            </Button>
        </div>

        <div class="flex flex-wrap gap-2">
            <div class="relative w-full max-w-sm">
                <Search
                    class="absolute top-2.5 left-2.5 size-4 text-muted-foreground"
                />
                <Input
                    v-model="form.q"
                    class="pl-8"
                    placeholder="Search SKU or name"
                    @update:model-value="search"
                />
            </div>
            <select
                v-model="form.category"
                class="h-9 rounded-md border border-input bg-transparent px-3 text-sm shadow-xs"
                aria-label="Category"
                @change="search"
            >
                <option value="">All categories</option>
                <option v-for="c in props.categories" :key="c" :value="c">
                    {{ c }}
                </option>
            </select>
        </div>

        <div class="rounded-lg border">
            <Table>
                <TableHeader>
                    <TableRow>
                        <TableHead class="w-32">SKU</TableHead>
                        <TableHead>Product</TableHead>
                        <TableHead class="text-right">List</TableHead>
                        <TableHead class="text-right">Your price</TableHead>
                        <TableHead class="text-right">In stock</TableHead>
                        <TableHead class="w-48 text-right">Add</TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    <TableRow v-for="p in props.products.data" :key="p.sku">
                        <TableCell class="font-mono text-xs">{{
                            p.sku
                        }}</TableCell>
                        <TableCell>
                            <div class="font-medium">{{ p.name }}</div>
                            <div class="text-xs text-muted-foreground">
                                {{ p.category }}
                                <template
                                    v-for="b in p.volume_breaks"
                                    :key="b.min_qty"
                                >
                                    · {{ b.min_qty }}+ {{ money(b.unit_cents) }}
                                </template>
                            </div>
                        </TableCell>
                        <TableCell
                            class="text-right text-muted-foreground tabular-nums"
                        >
                            <span
                                :class="{
                                    'line-through':
                                        p.price_cents < p.list_price_cents,
                                }"
                                >{{ money(p.list_price_cents) }}</span
                            >
                        </TableCell>
                        <TableCell class="text-right font-medium tabular-nums">
                            {{ money(p.price_cents) }}
                        </TableCell>
                        <TableCell class="text-right tabular-nums">
                            <Badge v-if="p.available === 0" variant="outline"
                                >Out of stock</Badge
                            >
                            <span v-else>{{
                                p.available.toLocaleString()
                            }}</span>
                        </TableCell>
                        <TableCell>
                            <div class="flex justify-end gap-2">
                                <Input
                                    v-model.number="qty[p.sku]"
                                    type="number"
                                    min="1"
                                    :max="p.available"
                                    placeholder="1"
                                    class="w-20 text-right"
                                    :aria-label="`Quantity for ${p.sku}`"
                                />
                                <Button
                                    size="sm"
                                    :disabled="p.available === 0"
                                    @click="add(p)"
                                    >Add</Button
                                >
                            </div>
                        </TableCell>
                    </TableRow>
                    <TableRow v-if="props.products.data.length === 0">
                        <TableCell
                            colspan="6"
                            class="py-10 text-center text-muted-foreground"
                            >No products match.</TableCell
                        >
                    </TableRow>
                </TableBody>
            </Table>
        </div>

        <div class="flex justify-end gap-2">
            <Button
                v-if="props.products.links.prev"
                variant="outline"
                size="sm"
                as-child
            >
                <Link :href="props.products.links.prev" preserve-scroll
                    >Previous</Link
                >
            </Button>
            <Button
                v-if="props.products.links.next"
                variant="outline"
                size="sm"
                as-child
            >
                <Link :href="props.products.links.next" preserve-scroll
                    >Next</Link
                >
            </Button>
        </div>
    </div>
</template>
