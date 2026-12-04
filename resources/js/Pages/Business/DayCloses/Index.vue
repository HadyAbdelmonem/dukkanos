<script setup lang="ts">
// Day close history (F9.8): one row per closed day, the date
// picker that creates or refreshes a close, and the link to
// the per-account summary.
import { useForm } from "@inertiajs/vue3";
import AppLayout from "../../../Layouts/AppLayout.vue";
import EmptyState from "../../../components/ui/EmptyState.vue";

interface CloseRow {
    id: number;
    date: string;
    status: string;
    locked_by: string | null;
    locked_at: string | null;
    note: string | null;
    accounts_count: number;
}

const props = defineProps<{
    business: { id: number; name: string };
    today: string;
    canLock: boolean;
    closes: CloseRow[];
}>();

const createForm = useForm({
    date: props.today,
});

const createClose = (): void => {
    createForm.post(`/businesses/${props.business.id}/day-closes`);
};
</script>

<template>
    <AppLayout :title="$t('day_close.title')">
        <h1 class="text-xl font-bold">{{ $t("day_close.title") }}</h1>
        <p class="text-sm text-slate-500">{{ props.business.name }}</p>

        <form v-if="props.canLock" class="mt-4 flex items-end gap-2" @submit.prevent="createClose">
            <label class="text-sm">
                {{ $t("day_close.date") }}
                <input
                    v-model="createForm.date"
                    type="date"
                    class="mt-1 block rounded border px-2 py-1"
                />
            </label>
            <button
                type="submit"
                class="rounded bg-sky-700 px-3 py-1.5 text-sm text-white"
                :disabled="createForm.processing"
            >
                {{ $t("day_close.create_close") }}
            </button>
        </form>

        <div v-if="props.closes.length === 0" class="mt-6">
            <EmptyState :title="$t('day_close.no_closes')" />
        </div>

        <table v-else class="mt-6 w-full border-collapse text-sm">
            <thead>
                <tr class="text-start">
                    <th class="border px-2 py-1">{{ $t("day_close.date") }}</th>
                    <th class="border px-2 py-1">{{ $t("day_close.status") }}</th>
                    <th class="border px-2 py-1">{{ $t("day_close.accounts") }}</th>
                    <th class="border px-2 py-1">{{ $t("day_close.locked_by") }}</th>
                    <th class="border px-2 py-1">{{ $t("day_close.locked_at") }}</th>
                    <th class="border px-2 py-1">{{ $t("day_close.note") }}</th>
                </tr>
            </thead>
            <tbody>
                <tr v-for="close in props.closes" :key="close.id">
                    <td class="border px-2 py-1">
                        <a
                            :href="`/businesses/${props.business.id}/day-closes/${close.id}`"
                            class="text-sky-700 underline"
                        >
                            {{ close.date }}
                        </a>
                    </td>
                    <td class="border px-2 py-1">
                        <span
                            v-if="close.status === 'locked'"
                            class="rounded bg-red-100 px-2 py-0.5 text-red-800"
                        >
                            {{ $t("day_close.locked") }}
                        </span>
                        <span v-else class="rounded bg-slate-100 px-2 py-0.5 text-slate-700">
                            {{ $t("day_close.open") }}
                        </span>
                    </td>
                    <td class="border px-2 py-1">{{ close.accounts_count }}</td>
                    <td class="border px-2 py-1">{{ close.locked_by ?? "—" }}</td>
                    <td class="border px-2 py-1">{{ close.locked_at ?? "—" }}</td>
                    <td class="border px-2 py-1">{{ close.note ?? "—" }}</td>
                </tr>
            </tbody>
        </table>
    </AppLayout>
</template>
