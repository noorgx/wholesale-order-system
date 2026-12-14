<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import Heading from '@/components/Heading.vue';
import OrderStatusBadge from '@/components/OrderStatusBadge.vue';
import { Button } from '@/components/ui/button';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { formatDate, useMoney } from '@/lib/money';
import { index, show } from '@/routes/portal/orders';
import type { CursorPage, Order } from '@/types/wholesale';

const props = defineProps<{ orders: CursorPage<Order> }>();

defineOptions({
    layout: { breadcrumbs: [{ title: 'Orders', href: index() }] },
});

const money = useMoney();
</script>

<template>
    <Head title="Orders" />
    <div class="flex flex-col gap-4 p-4">
        <Heading
            title="Orders"
            description="Your company's orders, newest first."
        />
        <div class="rounded-lg border">
            <Table>
                <TableHeader>
                    <TableRow>
                        <TableHead>Order</TableHead>
                        <TableHead>Placed</TableHead>
                        <TableHead>PO</TableHead>
                        <TableHead>Status</TableHead>
                        <TableHead class="text-right">Total</TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    <TableRow v-for="o in props.orders.data" :key="o.id">
                        <TableCell>
                            <Link
                                :href="show(o.id)"
                                class="font-mono text-sm underline-offset-4 hover:underline"
                                >{{ o.number }}</Link
                            >
                        </TableCell>
                        <TableCell>{{ formatDate(o.placed_at) }}</TableCell>
                        <TableCell class="text-muted-foreground">{{
                            o.po_number
                        }}</TableCell>
                        <TableCell
                            ><OrderStatusBadge :status="o.status"
                        /></TableCell>
                        <TableCell class="text-right tabular-nums">{{
                            money(o.total_cents)
                        }}</TableCell>
                    </TableRow>
                    <TableRow v-if="props.orders.data.length === 0">
                        <TableCell
                            colspan="5"
                            class="py-10 text-center text-muted-foreground"
                            >No orders yet.</TableCell
                        >
                    </TableRow>
                </TableBody>
            </Table>
        </div>
        <div class="flex justify-end gap-2">
            <Button
                v-if="props.orders.links.prev"
                variant="outline"
                size="sm"
                as-child
                ><Link :href="props.orders.links.prev">Previous</Link></Button
            >
            <Button
                v-if="props.orders.links.next"
                variant="outline"
                size="sm"
                as-child
                ><Link :href="props.orders.links.next">Next</Link></Button
            >
        </div>
    </div>
</template>
