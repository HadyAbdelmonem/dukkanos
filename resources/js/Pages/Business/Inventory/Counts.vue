<script setup lang="ts">
import { Link } from "@inertiajs/vue3";
import AppLayout from "../../../Layouts/AppLayout.vue";

// Stock counts (F6.6): the list.
interface CountRow {
    id: number;
    count_number: string;
    status: string;
}

const props = defineProps<{
    business: { id: number; name: string };
    counts: { data: CountRow[] };
}>();
</script>

<template>
    <AppLayout>
        <div class="mx-auto flex max-w-3xl flex-col gap-6">
            <h1 class="text-2xl font-bold">{{ $t("stock.counts") }}</h1>

            <Link
                :href="`/businesses/${props.business.id}/inventory/counts/create`"
                class="self-start rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800"
            >
                {{ $t("app.create") }}
            </Link>

            <ul class="flex flex-col gap-3">
                <li
                    v-for="count in props.counts.data"
                    :key="count.id"
                    class="rounded-xl border border-slate-200 bg-white px-4 py-3"
                >
                    <Link
                        :href="`/businesses/${props.business.id}/inventory/counts/${count.id}`"
                        class="text-sm font-medium text-slate-900 hover:underline"
                    >
                        {{ count.count_number }} —
                        {{ $t(`stock.statuses.${count.status}`) }}
                    </Link>
                </li>
            </ul>
        </div>
    </AppLayout>
</template>
