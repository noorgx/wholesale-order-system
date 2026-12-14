<script setup lang="ts">
import { Head, router, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import Heading from '@/components/Heading.vue';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { destroy, index, store } from '@/routes/portal/tokens';

const props = defineProps<{
    tokens: {
        id: number;
        name: string;
        abilities: string[];
        last_used_at: string | null;
        created_at: string;
    }[];
    abilities: string[];
}>();

defineOptions({
    layout: { breadcrumbs: [{ title: 'API tokens', href: index() }] },
});

const page = usePage();
const newToken = computed(
    () =>
        (page.flash as Record<string, unknown> | undefined)?.newToken as
            | string
            | undefined,
);
const name = ref('');
const chosen = ref<string[]>([...props.abilities]);

function toggle(a: string, on: boolean | 'indeterminate') {
    chosen.value =
        on === true
            ? [...new Set([...chosen.value, a])]
            : chosen.value.filter((x) => x !== a);
}

function create() {
    router.post(
        store().url,
        { name: name.value, abilities: chosen.value },
        { preserveScroll: true, onSuccess: () => (name.value = '') },
    );
}
</script>

<template>
    <Head title="API tokens" />
    <div class="space-y-6">
        <Heading
            variant="small"
            title="API tokens"
            description="Connect your ERP to the REST API (docs at /docs/api). A token acts as you."
        />

        <Alert v-if="newToken">
            <AlertTitle>Copy this token now</AlertTitle>
            <AlertDescription>
                <code class="break-all">{{ newToken }}</code>
                It is not shown again.
            </AlertDescription>
        </Alert>

        <div class="grid gap-3">
            <Label for="token-name">Name</Label>
            <Input
                id="token-name"
                v-model="name"
                placeholder="ERP integration"
                maxlength="64"
            />
            <div class="flex flex-wrap gap-4">
                <label
                    v-for="a in props.abilities"
                    :key="a"
                    class="flex items-center gap-2 text-sm"
                >
                    <Checkbox
                        :model-value="chosen.includes(a)"
                        @update:model-value="(v) => toggle(a, v)"
                    />{{ a }}
                </label>
            </div>
            <Button
                class="w-fit"
                :disabled="!name || chosen.length === 0"
                @click="create"
                >Create token</Button
            >
        </div>

        <ul class="divide-y rounded-lg border">
            <li
                v-for="t in props.tokens"
                :key="t.id"
                class="flex items-center justify-between gap-4 p-3 text-sm"
            >
                <div>
                    <div class="font-medium">{{ t.name }}</div>
                    <div class="text-xs text-muted-foreground">
                        {{ t.abilities.join(', ') }} · created
                        {{ t.created_at }} ·
                        {{
                            t.last_used_at
                                ? 'used ' + t.last_used_at
                                : 'never used'
                        }}
                    </div>
                </div>
                <Button
                    variant="outline"
                    size="sm"
                    @click="
                        router.delete(destroy(t.id).url, {
                            preserveScroll: true,
                        })
                    "
                    >Revoke</Button
                >
            </li>
            <li
                v-if="props.tokens.length === 0"
                class="p-3 text-sm text-muted-foreground"
            >
                No tokens yet.
            </li>
        </ul>
    </div>
</template>
