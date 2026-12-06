<script setup lang="ts">
import AppLayout from "../../../Layouts/AppLayout.vue";
import EmptyState from "../../../components/ui/EmptyState.vue";

// Payments list (F5.6): type, party, total,
// allocated, unapplied credit, status.
interface PaymentRow {
    id: number;
    document_number: string;
    payment_type: string;
    party_type: string | null;
    party_id: number | null;
    total_amount: string;
    currency: string;
    status: string;
    has_duplicate_reference: boolean;
    unapplied_amount: string;
}

const props = defineProps<{
    business: { id: number; name: string };
    payments: {
        data: PaymentRow[];
        current_page: number;
        prev_page_url: string | null;
        next_page_url: string | null;
    };
}>();
</script>

<template>
    <AppLayout>
        <div class="mx-auto flex max-w-3xl flex-col gap-6">
            <div class="rounded-xl border border-slate-200 bg-white px-4 py-3">
                <div class="flex items-center justify-between gap-4">
                    <div>
                        <h1 class="text-2xl font-bold">{{ $t("payments.title") }}</h1>
                        <p class="mt-1 text-sm text-slate-500">{{ props.business.name }}</p>
                    </div>
                    <a
                        :href="`/businesses/${props.business.id}/payments/create`"
                        class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-semibold text-white"
                    >
                        {{ $t("payments.create_payment") }}
                    </a>
                </div>
            </div>

            <EmptyState
                v-if="props.payments.data.length === 0"
                :title="$t('payments.no_payments')"
                message=""
            />

            <ul v-else class="flex flex-col gap-3">
                <li
                    v-for="payment in props.payments.data"
                    :key="payment.id"
                    class="rounded-xl border border-slate-200 bg-white px-4 py-3"
                >
                    <div class="flex items-center justify-between gap-4">
                        <a
                            :href="`/businesses/${props.business.id}/payments/${payment.id}`"
                            class="text-base font-semibold text-slate-900"
                        >
                            {{ payment.document_number }}
                        </a>
                        <span class="text-sm text-slate-500">
                            {{ payment.total_amount }} {{ payment.currency }}
                        </span>
                    </div>
                    <p class="mt-1 text-sm text-slate-500">
                        {{ $t(`payments.${payment.payment_type}`) }}
                        ·
                        {{ $t("payments.unapplied_amount") }}: {{ payment.unapplied_amount }}
                        ·
                        {{ $t(`payments.${payment.status}`) }}
                    </p>
                    <p v-if="payment.has_duplicate_reference" class="mt-1 text-sm text-amber-600">
                        {{ $t("payments.duplicate_reference_warning") }}
                    </p>
                </li>
            </ul>

            <div class="flex items-center justify-between gap-4">
                <a
                    v-if="props.payments.prev_page_url"
                    :href="props.payments.prev_page_url"
                    class="rounded-lg border border-slate-300 px-3 py-1 text-sm font-semibold"
                >
                    {{ $t("app.previous") }}
                </a>
                <span v-else />
                <a
                    v-if="props.payments.next_page_url"
                    :href="props.payments.next_page_url"
                    class="rounded-lg border border-slate-300 px-3 py-1 text-sm font-semibold"
                >
                    {{ $t("app.next") }}
                </a>
            </div>
        </div>
    </AppLayout>
</template>
