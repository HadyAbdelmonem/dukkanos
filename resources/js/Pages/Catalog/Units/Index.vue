<script setup lang="ts">
import { router, useForm } from "@inertiajs/vue3";
import { ref } from "vue";
import AppLayout from "../../../Layouts/AppLayout.vue";
import ConfirmDialog from "../../../components/ui/ConfirmDialog.vue";
import EmptyState from "../../../components/ui/EmptyState.vue";

// Units of measure (F3.2).
interface UnitRow {
    id: number;
    name_ar: string;
    name_en: string | null;
    symbol: string;
    precision: number;
    product_units_count: number;
}

interface Paginator {
    data: UnitRow[];
    current_page: number;
    last_page: number;
    prev_page_url: string | null;
    next_page_url: string | null;
    total: number;
}

const props = defineProps<{
    business: { id: number; name: string };
    units: Paginator;
    filters: { q: string | null };
}>();

const form = useForm({ name_ar: "", name_en: "", symbol: "", precision: 0 });
const deleteId = ref<number | null>(null);

function submit(): void {
    form.post(`/businesses/${props.business.id}/units`, {
        preserveScroll: true,
        onSuccess: () => form.reset(),
    });
}

function confirmDelete(): void {
    if (deleteId.value === null) {
        return;
    }
    router.delete(`/businesses/${props.business.id}/units/${deleteId.value}`, {
        preserveScroll: true,
    });
    deleteId.value = null;
}
</script>

<template>
    <AppLayout :title="$t('units.title')">
        <div class="mx-auto flex w-full max-w-5xl flex-col gap-6">
            <div class="rounded-xl border border-slate-200 bg-white px-4 py-3">
                <h1 class="text-2xl font-bold">{{ $t("units.title") }}</h1>
            </div>

            <form
                class="flex flex-col gap-4 rounded-xl border border-slate-200 bg-white px-4 py-3"
                novalidate
                @submit.prevent="submit"
            >
                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <div>
                        <label for="name_ar" class="block text-sm font-medium text-slate-700">
                            {{ $t("units.name_ar") }}
                        </label>
                        <input
                            id="name_ar"
                            v-model="form.name_ar"
                            type="text"
                            required
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        />
                        <p v-if="form.errors.name_ar" class="mt-1 text-sm text-red-600">
                            {{ form.errors.name_ar }}
                        </p>
                    </div>
                    <div>
                        <label for="name_en" class="block text-sm font-medium text-slate-700">
                            {{ $t("units.name_en") }}
                        </label>
                        <input
                            id="name_en"
                            v-model="form.name_en"
                            type="text"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        />
                        <p v-if="form.errors.name_en" class="mt-1 text-sm text-red-600">
                            {{ form.errors.name_en }}
                        </p>
                    </div>
                    <div>
                        <label for="symbol" class="block text-sm font-medium text-slate-700">
                            {{ $t("units.symbol") }}
                        </label>
                        <input
                            id="symbol"
                            v-model="form.symbol"
                            type="text"
                            required
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        />
                        <p v-if="form.errors.symbol" class="mt-1 text-sm text-red-600">
                            {{ form.errors.symbol }}
                        </p>
                    </div>
                    <div>
                        <label for="precision" class="block text-sm font-medium text-slate-700">
                            {{ $t("units.precision") }}
                        </label>
                        <input
                            id="precision"
                            v-model.number="form.precision"
                            type="number"
                            min="0"
                            max="3"
                            required
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        />
                        <p v-if="form.errors.precision" class="mt-1 text-sm text-red-600">
                            {{ form.errors.precision }}
                        </p>
                    </div>
                </div>
                <button
                    type="submit"
                    :disabled="form.processing"
                    class="self-start rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800 disabled:opacity-50"
                >
                    {{ $t("units.create") }}
                </button>
            </form>

            <form
                method="get"
                class="flex items-end gap-3 rounded-xl border border-slate-200 bg-white px-4 py-3"
            >
                <div class="w-full">
                    <label for="q" class="block text-sm font-medium text-slate-700">
                        {{ $t("app.actions.search") }}
                    </label>
                    <input
                        id="q"
                        name="q"
                        type="search"
                        :value="props.filters.q ?? ''"
                        :placeholder="$t('units.search')"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    />
                </div>
                <button
                    type="submit"
                    class="shrink-0 rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800"
                >
                    {{ $t("app.actions.search") }}
                </button>
            </form>

            <EmptyState v-if="units.data.length === 0" :title="$t('units.empty_units')" />

            <div v-else class="overflow-x-auto rounded-xl border border-slate-200 bg-white">
                <table class="w-full text-sm">
                    <thead>
                        <tr class="border-b border-slate-200 bg-slate-50 text-start">
                            <th class="px-4 py-2 text-start font-medium text-slate-500">
                                {{ $t("units.name_ar") }}
                            </th>
                            <th class="px-4 py-2 text-start font-medium text-slate-500">
                                {{ $t("units.symbol") }}
                            </th>
                            <th class="px-4 py-2 text-start font-medium text-slate-500">
                                {{ $t("units.precision") }}
                            </th>
                            <th class="px-4 py-2 text-start font-medium text-slate-500">
                                {{ $t("units.products_using") }}
                            </th>
                            <th class="px-4 py-2 text-start font-medium text-slate-500"></th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="unit in units.data"
                            :key="unit.id"
                            class="border-t border-slate-200"
                        >
                            <td class="px-4 py-2 font-medium">{{ unit.name_ar }}</td>
                            <td class="px-4 py-2">{{ unit.symbol }}</td>
                            <td class="px-4 py-2">{{ unit.precision }}</td>
                            <td class="px-4 py-2">{{ unit.product_units_count }}</td>
                            <td class="px-4 py-2">
                                <div class="flex items-center gap-2">
                                    <a
                                        :href="`/businesses/${business.id}/units/${unit.id}/edit`"
                                        class="rounded-lg border border-slate-300 px-3 py-1.5 text-sm font-medium text-slate-700 hover:bg-slate-50"
                                    >
                                        {{ $t("app.edit") }}
                                    </a>
                                    <button
                                        v-if="unit.product_units_count === 0"
                                        type="button"
                                        class="rounded-lg border border-red-300 px-3 py-1.5 text-sm font-medium text-red-700 hover:bg-red-50"
                                        @click="deleteId = unit.id"
                                    >
                                        {{ $t("units.delete") }}
                                    </button>
                                </div>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <div v-if="units.last_page > 1" class="flex items-center gap-3 text-sm">
                <a
                    v-if="units.prev_page_url"
                    :href="units.prev_page_url"
                    class="rounded-lg border border-slate-300 px-3 py-1.5 font-medium text-slate-700 hover:bg-slate-50"
                >
                    {{ $t("app.previous") }}
                </a>
                <span>{{ units.current_page }} / {{ units.last_page }}</span>
                <a
                    v-if="units.next_page_url"
                    :href="units.next_page_url"
                    class="rounded-lg border border-slate-300 px-3 py-1.5 font-medium text-slate-700 hover:bg-slate-50"
                >
                    {{ $t("app.next") }}
                </a>
            </div>
        </div>

        <ConfirmDialog
            :open="deleteId !== null"
            :title="$t('units.delete')"
            :message="$t('units.confirm_delete')"
            @cancel="deleteId = null"
            @confirm="confirmDelete"
        />
    </AppLayout>
</template>
