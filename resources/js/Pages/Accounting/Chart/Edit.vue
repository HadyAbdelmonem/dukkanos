<script setup lang="ts">
import { useForm } from "@inertiajs/vue3";
import AppLayout from "../../../Layouts/AppLayout.vue";

// Edit a chart account (F4.1): names and parent
// only — the code and the type are immutable.
const props = defineProps<{
    business: { id: number; name: string };
    account: {
        id: number;
        parent_id: number | null;
        code: string;
        name_ar: string;
        name_en: string | null;
        account_type: string;
        normal_balance: string;
        is_system: boolean;
        is_active: boolean;
    };
    accounts: { id: number; code: string; name_ar: string; account_type: string }[];
}>();

const form = useForm({
    name_ar: props.account.name_ar,
    name_en: props.account.name_en ?? "",
    parent_id: props.account.parent_id === null ? "" : String(props.account.parent_id),
});

function submit(): void {
    form.transform((data) => ({
        ...data,
        parent_id: data.parent_id === "" ? null : Number(data.parent_id),
    })).patch(`/businesses/${props.business.id}/accounting/chart/${props.account.id}`, {
        preserveScroll: true,
    });
}
</script>

<template>
    <AppLayout>
        <div class="mx-auto flex w-full max-w-3xl flex-col gap-6">
            <div class="rounded-xl border border-slate-200 bg-white px-4 py-3">
                <h1 class="text-2xl font-bold">
                    {{ props.account.code }} — {{ props.account.name_ar }}
                </h1>
            </div>

            <form
                class="flex flex-col gap-4 rounded-xl border border-slate-200 bg-white px-4 py-3"
                @submit.prevent="submit"
            >
                <div>
                    <label for="name_ar" class="block text-sm font-medium text-slate-700">
                        {{ $t("accounting.chart_name") }}
                    </label>
                    <input
                        id="name_ar"
                        v-model="form.name_ar"
                        type="text"
                        required
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    />
                    <div v-if="form.errors.name_ar" class="mt-1 text-sm text-red-600">
                        {{ form.errors.name_ar }}
                    </div>
                </div>
                <div>
                    <label for="name_en" class="block text-sm font-medium text-slate-700">
                        {{ $t("accounting.chart_name_en") }}
                    </label>
                    <input
                        id="name_en"
                        v-model="form.name_en"
                        type="text"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    />
                    <div v-if="form.errors.name_en" class="mt-1 text-sm text-red-600">
                        {{ form.errors.name_en }}
                    </div>
                </div>
                <div>
                    <label for="parent_id" class="block text-sm font-medium text-slate-700">
                        {{ $t("accounting.chart_account") }}
                    </label>
                    <select
                        id="parent_id"
                        v-model="form.parent_id"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    >
                        <option value="">{{ $t("accounting.chart_no_parent") }}</option>
                        <option
                            v-for="option in props.accounts"
                            :key="option.id"
                            :value="option.id"
                        >
                            {{ option.code }} — {{ option.name_ar }}
                        </option>
                    </select>
                    <div v-if="form.errors.parent_id" class="mt-1 text-sm text-red-600">
                        {{ form.errors.parent_id }}
                    </div>
                </div>
                <button
                    type="submit"
                    :disabled="form.processing"
                    class="self-start rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800 disabled:opacity-50"
                >
                    {{ $t("app.actions.save") }}
                </button>
            </form>
        </div>
    </AppLayout>
</template>
