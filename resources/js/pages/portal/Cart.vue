<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { Trash2 } from '@lucide/vue';
import { ref } from 'vue';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { Textarea } from '@/components/ui/textarea';
import { unitFor, useCart } from '@/composables/useCart';
import { useMoney } from '@/lib/money';
import { cart as cartRoute, catalog } from '@/routes/portal';
import { store } from '@/routes/portal/orders';

defineOptions({
    layout: { breadcrumbs: [{ title: 'Cart', href: cartRoute() }] },
});

const money = useMoney();
const cart = useCart();
const po = ref('');
const notes = ref('');
const processing = ref(false);
const errors = ref<Record<string, string>>({});

function submit() {
    processing.value = true;
    router.post(
        store().url,
        {
            lines: cart.lines.value.map((l) => ({ sku: l.sku, qty: l.qty })),
            po_number: po.value || null,
            notes: notes.value || null,
        },
        {
            headers: { 'Idempotency-Key': cart.idempotencyKey.value },
            onSuccess: () => cart.clear(),
            onError: (e) => (errors.value = e),
            onFinish: () => (processing.value = false),
        },
    );
}
</script>

<template>
    <Head title="Cart" />
    <div class="grid gap-6 p-4 lg:grid-cols-[1fr_340px]">
        <div class="flex flex-col gap-4">
            <Heading
                title="Cart"
                description="Prices are checked again and stock is reserved when you place the order."
            />
            <InputError :message="errors.lines" />
            <div
                v-if="cart.lines.value.length === 0"
                class="rounded-lg border p-10 text-center text-muted-foreground"
            >
                Your cart is empty.
                <Link :href="catalog()" class="underline"
                    >Browse the catalog</Link
                >.
            </div>
            <div v-else class="rounded-lg border">
                <Table>
                    <TableHeader>
                        <TableRow>
                            <TableHead>Product</TableHead>
                            <TableHead class="w-28 text-right">Qty</TableHead>
                            <TableHead class="text-right">Unit</TableHead>
                            <TableHead class="text-right">Net</TableHead>
                            <TableHead class="w-10" />
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        <TableRow v-for="l in cart.lines.value" :key="l.sku">
                            <TableCell>
                                <div class="font-medium">{{ l.name }}</div>
                                <div
                                    class="font-mono text-xs text-muted-foreground"
                                >
                                    {{ l.sku }}
                                </div>
                            </TableCell>
                            <TableCell>
                                <Input
                                    :model-value="l.qty"
                                    type="number"
                                    min="1"
                                    class="text-right"
                                    :aria-label="`Quantity for ${l.sku}`"
                                    @update:model-value="
                                        (v) => cart.setQty(l.sku, Number(v))
                                    "
                                />
                            </TableCell>
                            <TableCell class="text-right tabular-nums">
                                {{ money(unitFor(l, l.qty)) }}
                                <div
                                    v-if="unitFor(l, l.qty) < l.price_cents"
                                    class="text-xs text-emerald-700 dark:text-emerald-400"
                                >
                                    volume price
                                </div>
                            </TableCell>
                            <TableCell
                                class="text-right font-medium tabular-nums"
                            >
                                {{ money(unitFor(l, l.qty) * l.qty) }}
                            </TableCell>
                            <TableCell>
                                <Button
                                    variant="ghost"
                                    size="icon"
                                    :aria-label="`Remove ${l.sku}`"
                                    @click="cart.remove(l.sku)"
                                >
                                    <Trash2 class="size-4" />
                                </Button>
                            </TableCell>
                        </TableRow>
                    </TableBody>
                </Table>
            </div>
        </div>

        <Card class="h-fit">
            <CardHeader><CardTitle>Summary</CardTitle></CardHeader>
            <CardContent class="flex flex-col gap-4">
                <div class="flex justify-between text-sm">
                    <span>Net</span>
                    <span class="font-medium tabular-nums">{{
                        money(cart.netCents.value)
                    }}</span>
                </div>
                <p class="text-xs text-muted-foreground">
                    Tax is added per line. Orders above your credit limit wait
                    for approval; the stock is held meanwhile.
                </p>
                <div class="grid gap-2">
                    <Label for="po">Your PO number</Label>
                    <Input id="po" v-model="po" maxlength="64" />
                </div>
                <div class="grid gap-2">
                    <Label for="notes">Notes</Label>
                    <Textarea
                        id="notes"
                        v-model="notes"
                        rows="3"
                        maxlength="2000"
                    />
                </div>
                <Button
                    :disabled="processing || cart.lines.value.length === 0"
                    @click="submit"
                    >Place order</Button
                >
            </CardContent>
        </Card>
    </div>
</template>
