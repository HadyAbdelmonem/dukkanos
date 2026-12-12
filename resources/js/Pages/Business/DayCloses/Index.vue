<script setup lang="ts">
// Day close history (F9.8): one row per closed day, the date
// picker that creates or refreshes a close, and the link to
// the per-account summary.
import { useForm } from "@inertiajs/vue3";
import AppLayout from "../../../Layouts/AppLayout.vue";
import EmptyState from "../../../components/ui/EmptyState.vue";
import FieldError from "../../../Components/FieldError.vue";
import Pagination from "../../../Components/Pagination.vue";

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
    filters?: { status?: string; date_from?: string; date_to?: string };
    closes: {
        data: CloseRow[];
        links: { url: string | null; label: string; active: boolean }[];
    };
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
        <div class="mx-auto flex w-full max-w-5xl flex-col gap-6">
            <div class="rounded-xl border border-slate-200 bg-white px-4 py-3">
                <h1 class="text-2xl font-bold">{{ $t("day_close.title") }}</h1>
                <p class="mt-1 text-sm text-slate-500">{{ props.business.name }}</p>
            </div>

            <form
                v-if="props.canLock"
                class="flex flex-wrap items-end gap-3 rounded-xl border border-slate-200 bg-white px-4 py-3"
                @submit.prevent="createClose"
            >
                <label class="block text-sm font-medium text-slate-700">
                    {{ $t("day_close.date") }}
                    <input
                        v-model="createForm.date"
                        type="date"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    />
                </label>
                <button
                    type="submit"
                    class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800 disabled:opacity-50"
                    :disabled="createForm.processing"
                >
                    {{ $t("day_close.create_close") }}
                </button>
                <FieldError :message="createForm.errors.date" class="w-full" />
            </form>

            <form
                method="get"
                class="flex flex-wrap items-end gap-3 rounded-xl border border-slate-200 bg-white px-4 py-4"
            >
                <label class="flex flex-col gap-1 text-sm">
                    {{ $t("day_close.status") }}
                    <select
                        name="status"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    >
                        <option value="">{{ $t("app.all") }}</option>
                        <option value="open" :selected="props.filters?.status === 'open'">
                            {{ $t("day_close.open") }}
                        </option>
                        <option value="locked" :selected="props.filters?.status === 'locked'">
                            {{ $t("day_close.locked") }}
                        </option>
                    </select>
                </label>
                <label class="flex flex-col gap-1 text-sm">
                    {{ $t("day_close.date_from") }}
                    <input
                        type="date"
                        name="date_from"
                        :value="props.filters?.date_from ?? ''"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    />
                </label>
                <label class="flex flex-col gap-1 text-sm">
                    {{ $t("day_close.date_to") }}
                    <input
                        type="date"
                        name="date_to"
                        :value="props.filters?.date_to ?? ''"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    />
                </label>
                <button
                    type="submit"
                    class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800"
                >
                    {{ $t("app.filter") }}
                </button>
                <a
                    :href="`/businesses/${props.business.id}/day-closes`"
                    class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50"
                >
                    {{ $t("day_close.clear_filters") }}
                </a>
            </form>

            <EmptyState v-if="props.closes.data.length === 0" :title="$t('day_close.no_closes')" />

            <div v-else class="overflow-x-auto rounded-xl border border-slate-200 bg-white">
                <table class="w-full text-sm">
                    <thead>
                        <tr class="bg-slate-50 text-start">
                            <th class="px-4 py-2 text-start font-medium text-slate-500">
                                {{ $t("day_close.date") }}
                            </th>
                            <th class="px-4 py-2 text-start font-medium text-slate-500">
                                {{ $t("day_close.status") }}
                            </th>
                            <th class="px-4 py-2 text-start font-medium text-slate-500">
                                {{ $t("day_close.accounts") }}
                            </th>
                            <th class="px-4 py-2 text-start font-medium text-slate-500">
                                {{ $t("day_close.locked_by") }}
                            </th>
                            <th class="px-4 py-2 text-start font-medium text-slate-500">
                                {{ $t("day_close.locked_at") }}
                            </th>
                            <th class="px-4 py-2 text-start font-medium text-slate-500">
                                {{ $t("day_close.note") }}
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="close in props.closes.data"
                            :key="close.id"
                            class="border-t border-slate-200"
                        >
                            <td class="px-4 py-2">
                                <a
                                    :href="`/businesses/${props.business.id}/day-closes/${close.id}`"
                                    class="font-medium text-cyan-700 underline"
                                >
                                    {{ close.date }}
                                </a>
                            </td>
                            <td class="px-4 py-2">
                                <span
                                    v-if="close.status === 'locked'"
                                    class="rounded-full bg-red-100 px-2 py-0.5 text-xs font-medium text-red-800"
                                >
                                    {{ $t("day_close.locked") }}
                                </span>
                                <span
                                    v-else
                                    class="rounded-full bg-slate-100 px-2 py-0.5 text-xs font-medium text-slate-700"
                                >
                                    {{ $t("day_close.open") }}
                                </span>
                            </td>
                            <td class="px-4 py-2">{{ close.accounts_count }}</td>
                            <td class="px-4 py-2">{{ close.locked_by ?? "—" }}</td>
                            <td class="px-4 py-2">{{ $datetime(close.locked_at ?? "—") }}</td>
                            <td class="px-4 py-2">{{ close.note ?? "—" }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <Pagination :links="props.closes.links" />
        </div>
    </AppLayout>
</template>
