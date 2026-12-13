<script setup lang="ts">
import { router, useForm } from "@inertiajs/vue3";
import { ref } from "vue";
import SalesFormErrors from "../../../Components/Sales/SalesFormErrors.vue";
import AppLayout from "../../../Layouts/AppLayout.vue";
import ConfirmDialog from "../../../components/ui/ConfirmDialog.vue";
import EmptyState from "../../../components/ui/EmptyState.vue";

// Price lists (F3.3).
interface PriceListRow {
    id: number;
    name: string;
    status: string;
    prices_count: number;
}

interface Paginator {
    data: PriceListRow[];
    current_page: number;
    last_page: number;
    prev_page_url: string | null;
    next_page_url: string | null;
    total: number;
}

const props = defineProps<{
    business: { id: number; name: string };
    priceLists: Paginator;
}>();

const form = useForm({ name: "" });
const archiveId = ref<number | null>(null);
const archiveError = ref<string | null>(null);

function submit(): void {
    form.post(`/businesses/${props.business.id}/price-lists`, {
        preserveScroll: true,
        onSuccess: () => form.reset(),
    });
}

function confirmArchive(): void {
    if (archiveId.value === null) {
        return;
    }
    archiveError.value = null;
    router.post(
        `/businesses/${props.business.id}/price-lists/${archiveId.value}/archive`,
        {},
        {
            preserveScroll: true,
            // Archiving the default list can be refused (fix-v2
            // item 4) — show the server's reason, not silence.
            onError: (errors) => {
                archiveError.value = errors.price_list ?? null;
            },
        },
    );
    archiveId.value = null;
}
const restoreForm = useForm({ status: "active" });

function restore(id: number): void {
    if (restoreForm.processing) return;
    restoreForm.put(`/businesses/${props.business.id}/price-lists/${id}`, { preserveScroll: true });
}
</script>

<template>
    <AppLayout :title="$t('pricing.title')">
        <div class="mx-auto flex w-full max-w-5xl flex-col gap-6">
            <SalesFormErrors :errors="restoreForm.errors" />
            <div class="rounded-xl border border-slate-200 bg-white px-4 py-3">
                <h1 class="text-2xl font-bold">{{ $t("pricing.title") }}</h1>
            </div>

            <form
                class="flex flex-col gap-4 rounded-xl border border-slate-200 bg-white px-4 py-3"
                novalidate
                @submit.prevent="submit"
            >
                <div>
                    <label for="name" class="block text-sm font-medium text-slate-700">
                        {{ $t("pricing.name") }}
                    </label>
                    <input
                        id="name"
                        v-model="form.name"
                        type="text"
                        required
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    />
                    <p v-if="form.errors.name" class="mt-1 text-sm text-red-600">
                        {{ form.errors.name }}
                    </p>
                </div>
                <button
                    type="submit"
                    :disabled="form.processing"
                    class="self-start rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800 disabled:opacity-50"
                >
                    {{ $t("pricing.create") }}
                </button>
            </form>

            <p
                v-if="archiveError"
                role="alert"
                class="rounded-xl border border-red-300 bg-red-50 px-4 py-3 text-sm font-medium text-red-700"
            >
                {{ archiveError }}
            </p>

            <EmptyState
                v-if="priceLists.data.length === 0"
                :title="$t('pricing.empty_price_lists')"
            />

            <div v-else class="overflow-x-auto rounded-xl border border-slate-200 bg-white">
                <table class="w-full text-sm">
                    <thead>
                        <tr class="border-b border-slate-200 bg-slate-50 text-start">
                            <th class="px-4 py-2 text-start font-medium text-slate-500">
                                {{ $t("pricing.name") }}
                            </th>
                            <th class="px-4 py-2 text-start font-medium text-slate-500">
                                {{ $t("pricing.status") }}
                            </th>
                            <th class="px-4 py-2 text-start font-medium text-slate-500">
                                {{ $t("pricing.prices_count") }}
                            </th>
                            <th class="px-4 py-2 text-start font-medium text-slate-500"></th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="list in priceLists.data"
                            :key="list.id"
                            class="border-t border-slate-200"
                        >
                            <td class="px-4 py-2 font-medium">{{ list.name }}</td>
                            <td class="px-4 py-2">
                                <span
                                    :class="
                                        list.status === 'active'
                                            ? 'rounded-full bg-emerald-100 px-2 py-0.5 text-xs font-medium text-emerald-800'
                                            : 'rounded-full bg-slate-100 px-2 py-0.5 text-xs font-medium text-slate-700'
                                    "
                                >
                                    {{
                                        list.status === "active"
                                            ? $t("catalog.active")
                                            : $t("catalog.archived")
                                    }}
                                </span>
                            </td>
                            <td class="px-4 py-2">{{ list.prices_count }}</td>
                            <td class="px-4 py-2">
                                <div class="flex items-center gap-2">
                                    <a
                                        :href="`/businesses/${business.id}/price-lists/${list.id}/edit`"
                                        class="rounded-lg border border-slate-300 px-3 py-1.5 text-sm font-medium text-slate-700 hover:bg-slate-50"
                                    >
                                        {{ $t("app.edit") }}
                                    </a>
                                    <button
                                        v-if="list.status === 'active'"
                                        type="button"
                                        class="rounded-lg border border-red-300 px-3 py-1.5 text-sm font-medium text-red-700 hover:bg-red-50"
                                        @click="archiveId = list.id"
                                    >
                                        {{ $t("pricing.archive") }}
                                    </button>
                                    <button
                                        v-else
                                        type="button"
                                        :disabled="restoreForm.processing"
                                        class="rounded-lg border border-slate-300 px-3 py-1.5 text-sm font-medium"
                                        @click="restore(list.id)"
                                    >
                                        {{ $t("catalog.reactivate") }}
                                    </button>
                                </div>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <div v-if="priceLists.last_page > 1" class="flex items-center gap-3 text-sm">
                <a
                    v-if="priceLists.prev_page_url"
                    :href="priceLists.prev_page_url"
                    class="rounded-lg border border-slate-300 px-3 py-1.5 font-medium text-slate-700 hover:bg-slate-50"
                >
                    {{ $t("app.previous") }}
                </a>
                <span>{{ priceLists.current_page }} / {{ priceLists.last_page }}</span>
                <a
                    v-if="priceLists.next_page_url"
                    :href="priceLists.next_page_url"
                    class="rounded-lg border border-slate-300 px-3 py-1.5 font-medium text-slate-700 hover:bg-slate-50"
                >
                    {{ $t("app.next") }}
                </a>
            </div>
        </div>

        <ConfirmDialog
            :open="archiveId !== null"
            :title="$t('pricing.archive')"
            :message="$t('pricing.archive_confirm')"
            @cancel="archiveId = null"
            @confirm="confirmArchive"
        />
    </AppLayout>
</template>
