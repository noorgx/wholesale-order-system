<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { Download } from '@lucide/vue';
import { ref } from 'vue';
import Heading from '@/components/Heading.vue';
import OrderStatusBadge from '@/components/OrderStatusBadge.vue';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { formatDate, useMoney } from '@/lib/money';
import { pdf } from '@/routes/portal/invoices';
import { cancel, index } from '@/routes/portal/orders';
import type { Order, OrderStatus } from '@/types/wholesale';

const props = defineProps<{
    order: Order;
    history: { status: OrderStatus; reason: string | null; at: string }[];
    canCancel: boolean;
}>();

defineOptions({
    layout: { breadcrumbs: [{ title: 'Orders', href: index() }] },
});

const money = useMoney();
const reason = ref('');

function doCancel() {
    router.post(
        cancel(props.order.id).url,
        {
            reason: reason.value || 'Cancelled by buyer',
            version: props.order.version,
        },
        { preserveScroll: true },
    );
}
</script>

<template>
    <Head :title="props.order.number" />
    <div class="grid gap-6 p-4 lg:grid-cols-[1fr_320px]">
        <div class="flex flex-col gap-4">
            <div class="flex items-center gap-3">
                <Heading
                    :title="props.order.number"
                    :description="`Placed ${formatDate(props.order.placed_at)}${props.order.po_number ? ' · PO ' + props.order.po_number : ''}`"
                />
                <OrderStatusBadge :status="props.order.status" />
            </div>
            <div class="rounded-lg border">
                <Table>
                    <TableHeader>
                        <TableRow>
                            <TableHead>SKU</TableHead>
                            <TableHead>Item</TableHead>
                            <TableHead class="text-right">Qty</TableHead>
                            <TableHead class="text-right">Unit</TableHead>
                            <TableHead class="text-right">Net</TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        <TableRow v-for="l in props.order.lines" :key="l.sku">
                            <TableCell class="font-mono text-xs">{{
                                l.sku
                            }}</TableCell>
                            <TableCell>{{ l.name }}</TableCell>
                            <TableCell class="text-right tabular-nums">{{
                                l.qty
                            }}</TableCell>
                            <TableCell class="text-right tabular-nums">{{
                                money(l.unit_cents)
                            }}</TableCell>
                            <TableCell class="text-right tabular-nums">{{
                                money(l.net_cents)
                            }}</TableCell>
                        </TableRow>
                    </TableBody>
                </Table>
            </div>
            <div class="ml-auto grid w-64 gap-1 text-sm">
                <div class="flex justify-between">
                    <span>Net</span
                    ><span class="tabular-nums">{{
                        money(props.order.subtotal_cents)
                    }}</span>
                </div>
                <div
                    v-if="props.order.discount_cents"
                    class="flex justify-between text-muted-foreground"
                >
                    <span>Incl. discount</span
                    ><span class="tabular-nums">{{
                        money(props.order.discount_cents)
                    }}</span>
                </div>
                <div class="flex justify-between">
                    <span>Tax</span
                    ><span class="tabular-nums">{{
                        money(props.order.tax_cents)
                    }}</span>
                </div>
                <div class="flex justify-between border-t pt-1 font-semibold">
                    <span>Total</span
                    ><span class="tabular-nums">{{
                        money(props.order.total_cents)
                    }}</span>
                </div>
            </div>
        </div>

        <div class="flex flex-col gap-4">
            <Card v-if="props.order.invoice">
                <CardHeader
                    ><CardTitle
                        >Invoice {{ props.order.invoice.number }}</CardTitle
                    ></CardHeader
                >
                <CardContent class="flex flex-col gap-3 text-sm">
                    <div>
                        Due {{ formatDate(props.order.invoice.due_on) }} ·
                        {{ props.order.invoice.status }}
                    </div>
                    <Button variant="outline" as-child>
                        <a :href="pdf(props.order.invoice.number).url"
                            ><Download class="size-4" /> Download PDF</a
                        >
                    </Button>
                </CardContent>
            </Card>
            <Card>
                <CardHeader><CardTitle>Timeline</CardTitle></CardHeader>
                <CardContent>
                    <ol class="relative ml-2 border-l text-sm">
                        <li
                            v-for="(h, i) in props.history"
                            :key="i"
                            class="mb-4 ml-4"
                        >
                            <div
                                class="absolute -left-1.5 mt-1 size-3 rounded-full border bg-background"
                            />
                            <OrderStatusBadge :status="h.status" />
                            <div class="mt-1 text-xs text-muted-foreground">
                                {{ new Date(h.at).toLocaleString() }}
                                <template v-if="h.reason">
                                    · {{ h.reason }}</template
                                >
                            </div>
                        </li>
                    </ol>
                </CardContent>
            </Card>
            <Card v-if="props.canCancel">
                <CardHeader><CardTitle>Cancel order</CardTitle></CardHeader>
                <CardContent class="flex flex-col gap-2">
                    <Input
                        v-model="reason"
                        placeholder="Reason"
                        maxlength="255"
                    />
                    <Button variant="destructive" @click="doCancel"
                        >Cancel and release stock</Button
                    >
                </CardContent>
            </Card>
        </div>
    </div>
</template>
