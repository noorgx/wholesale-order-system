<script setup lang="ts">
import { Badge } from '@/components/ui/badge';
import type { OrderStatus } from '@/types/wholesale';

const props = defineProps<{ status: OrderStatus }>();

const styles: Record<OrderStatus, string> = {
    pending_approval:
        'bg-amber-100 text-amber-900 dark:bg-amber-900/40 dark:text-amber-200',
    confirmed: 'bg-sky-100 text-sky-900 dark:bg-sky-900/40 dark:text-sky-200',
    picking:
        'bg-indigo-100 text-indigo-900 dark:bg-indigo-900/40 dark:text-indigo-200',
    shipped:
        'bg-emerald-100 text-emerald-900 dark:bg-emerald-900/40 dark:text-emerald-200',
    completed:
        'bg-emerald-100 text-emerald-900 dark:bg-emerald-900/40 dark:text-emerald-200',
    cancelled: 'bg-muted text-muted-foreground',
};

const label = (s: string) =>
    s.charAt(0).toUpperCase() + s.slice(1).replace('_', ' ');
</script>

<template>
    <Badge variant="secondary" :class="styles[props.status]">
        {{ label(props.status) }}
    </Badge>
</template>
