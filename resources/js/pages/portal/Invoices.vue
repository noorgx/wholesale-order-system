<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import Heading from '@/components/Heading.vue';
import { Badge } from '@/components/ui/badge';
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
import { index, pdf } from '@/routes/portal/invoices';
import { show } from '@/routes/portal/orders';
import type { CursorPage, Invoice } from '@/types/wholesale';

const props = defineProps<{
    invoices: CursorPage<Invoice>;
    orders: Record<string, { id: string; number: string }>;
}>();

defineOptions({
    layout: { breadcrumbs: [{ title: 'Invoices', href: index() }] },
});

const money = useMoney();
</script>

<template>
    <Head title="Invoices" />
    <div class="flex flex-col gap-4 p-4">
        <Heading title="Invoices" description="Issued when an order ships." />
        <div class="rounded-lg border">
            <Table>
                <TableHeader>
                    <TableRow>
                        <TableHead>Invoice</TableHead>
                        <TableHead>Order</TableHead>
                        <TableHead>Issued</TableHead>
                        <TableHead>Due</TableHead>
                        <TableHead>Status</TableHead>
                        <TableHead class="text-right">Total</TableHead>
                        <TableHead />
                    </TableRow>
                </TableHeader>
                <TableBody>
                    <TableRow v-for="i in props.invoices.data" :key="i.number">
                        <TableCell class="font-mono text-sm">{{
                            i.number
                        }}</TableCell>
                        <TableCell>
                            <Link
                                v-if="props.orders[i.number]"
                                :href="show(props.orders[i.number].id)"
                                class="font-mono text-sm hover:underline"
                                >{{ props.orders[i.number].number }}</Link
                            >
                        </TableCell>
                        <TableCell>{{ formatDate(i.issued_on) }}</TableCell>
                        <TableCell>{{ formatDate(i.due_on) }}</TableCell>
                        <TableCell>
                            <Badge v-if="i.overdue" variant="destructive"
                                >Overdue</Badge
                            >
                            <Badge
                                v-else
                                :variant="
                                    i.status === 'paid'
                                        ? 'secondary'
                                        : 'outline'
                                "
                                >{{ i.status }}</Badge
                            >
                        </TableCell>
                        <TableCell class="text-right tabular-nums">{{
                            money(i.total_cents)
                        }}</TableCell>
                        <TableCell class="text-right">
                            <Button variant="ghost" size="sm" as-child>
                                <a :href="pdf(i.number).url">PDF</a>
                            </Button>
                        </TableCell>
                    </TableRow>
                    <TableRow v-if="props.invoices.data.length === 0">
                        <TableCell
                            colspan="7"
                            class="py-10 text-center text-muted-foreground"
                            >No invoices yet.</TableCell
                        >
                    </TableRow>
                </TableBody>
            </Table>
        </div>
        <div class="flex justify-end gap-2">
            <Button
                v-if="props.invoices.links.next"
                variant="outline"
                size="sm"
                as-child
                ><Link :href="props.invoices.links.next">Next</Link></Button
            >
        </div>
    </div>
</template>
