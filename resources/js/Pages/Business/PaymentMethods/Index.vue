<script setup lang="ts">
import { useForm } from "@inertiajs/vue3";
import AppLayout from "../../../Layouts/AppLayout.vue";
import EmptyState from "../../../components/ui/EmptyState.vue";

// Payment methods list (F5.5). Wallet methods carry their
// manual-entry note (E5.2) — never a provider-verified claim.
interface MethodRow {
    id: number;
    code: string;
    name_ar: string;
    name_en: string;
    icon: string | null;
    color: string | null;
    is_active: boolean;
    allowed_transaction_types: string[] | null;
    default_account_id: number | null;
    requires_reference: boolean;
    requires_attachment: boolean;
    split_eligible: boolean;
    is_manual_entry: boolean;
    branch_ids: number[] | null;
    allowed_account_ids: number[];
}

const props = defineProps<{
    business: { id: number; name: string };
    methods: MethodRow[];
}>();

function setActive(method: MethodRow, isActive: boolean): void {
    useForm({ is_active: isActive }).post(
        `/businesses/${props.business.id}/payment-methods/${method.id}/active`,
    );
}
</script>

<template>
    <AppLayout>
        <div class="mx-auto flex max-w-3xl flex-col gap-6">
            <div class="rounded-xl border border-slate-200 bg-white px-4 py-3">
                <div class="flex items-center justify-between gap-4">
                    <div>
                        <h1 class="text-2xl font-bold">{{ $t("payment_methods.title") }}</h1>
                        <p class="mt-1 text-sm text-slate-500">{{ props.business.name }}</p>
                    </div>
                    <a
                        :href="`/businesses/${props.business.id}/payment-methods/create`"
                        class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-semibold text-white"
                    >
                        {{ $t("payment_methods.create_method") }}
                    </a>
                </div>
            </div>

            <EmptyState
                v-if="props.methods.length === 0"
                :title="$t('payment_methods.no_methods')"
                message=""
            />

            <ul v-else class="flex flex-col gap-3">
                <li
                    v-for="method in props.methods"
                    :key="method.id"
                    class="rounded-xl border border-slate-200 bg-white px-4 py-3"
                >
                    <div class="flex items-center justify-between gap-4">
                        <div>
                            <span class="text-base font-semibold text-slate-900">
                                {{ method.name_ar }} / {{ method.name_en }}
                            </span>
                            <span class="text-sm text-slate-500"> — {{ method.code }}</span>
                            <span v-if="!method.is_active" class="text-sm text-slate-400">
                                ({{ $t("app.inactive") }})
                            </span>
                        </div>
                        <div class="flex gap-2">
                            <a
                                :href="`/businesses/${props.business.id}/payment-methods/${method.id}/edit`"
                                class="rounded-lg border border-slate-300 px-3 py-1 text-sm font-semibold"
                            >
                                {{ $t("app.edit") }}
                            </a>
                            <button
                                v-if="method.is_active"
                                type="button"
                                class="rounded-lg border border-slate-300 px-3 py-1 text-sm font-semibold"
                                @click="setActive(method, false)"
                            >
                                {{ $t("app.deactivate") }}
                            </button>
                            <button
                                v-else
                                type="button"
                                class="rounded-lg border border-slate-300 px-3 py-1 text-sm font-semibold"
                                @click="setActive(method, true)"
                            >
                                {{ $t("app.activate") }}
                            </button>
                        </div>
                    </div>
                    <p v-if="method.is_manual_entry" class="mt-2 text-sm text-slate-500">
                        {{ $t("payment_methods.manual_entry_note") }}
                    </p>
                </li>
            </ul>
        </div>
    </AppLayout>
</template>
