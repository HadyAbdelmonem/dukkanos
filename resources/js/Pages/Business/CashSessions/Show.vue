<script setup lang="ts">
import { computed } from "vue";
import { useForm } from "@inertiajs/vue3";
import AppLayout from "../../../Layouts/AppLayout.vue";

// Cash session detail (F9.2): the float, the window's movements
// broken out by type, the expected vs counted closing and the
// variance, the review, and the handover history. The expected
// amount is null while a blind session is still open — the server
// withholds it, it is not merely hidden here.
interface UserRow {
    id: number;
    name: string;
}

interface SessionRow {
    id: number;
    session_number: string;
    status: string;
    float_amount: string;
    opening_balance: string;
    counted_closing: string | null;
    expected_closing: string | null;
    variance: string | null;
    close_mode: string | null;
    opened_at: string;
    closed_at: string | null;
    reviewed_at: string | null;
    review_reason: string | null;
    opening_note: string | null;
    variance_reason: string | null;
    opener: UserRow | null;
    holder: UserRow | null;
    closer: UserRow | null;
    reviewer: UserRow | null;
    handovers: HandoverRow[];
}

interface HandoverRow {
    id: number;
    status: string;
    outgoing_count: string;
    incoming_count: string | null;
    submitted_at: string;
    confirmed_at: string | null;
    outgoing_user: UserRow | null;
    incoming_user: UserRow | null;
}

interface MovementRow {
    id: number;
    movement_number: string;
    direction: string;
    movement_type: string;
    signed_amount: string;
    transaction_at: string;
}

interface Summary {
    inflows: string;
    outflows: string;
    drops: string;
    payouts: string;
    receipts: string;
    count: number;
}

const props = defineProps<{
    business: { id: number; name: string };
    account: { id: number; name_ar: string; name_en: string; currency: string; type: string };
    session: SessionRow;
    summary: Summary;
    movements: MovementRow[];
    expectedClosing: string | null;
    denominations: string[];
    members: { id: number; name: string }[];
    canManage: boolean;
    canReview: boolean;
}>();

function printReport(): void {
    window.print();
}

const isOpen = computed(() => props.session.status === "open");
const isPending = computed(() => props.session.status === "pending_review");
const pendingHandover = computed(
    () => props.session.handovers.find((h) => h.status === "pending") ?? null,
);

const reviewForm = useForm({ decision: "approve", reason: "" });
const handoverForm = useForm({ incoming_user_id: "", outgoing_count: "" });
const confirmForm = useForm({ incoming_count: "" });

const base = `/businesses/${props.business.id}/cash-accounts/${props.account.id}/sessions/${props.session.id}`;

function submitReview() {
    reviewForm.post(`${base}/review`);
}

function submitHandover() {
    handoverForm.post(`${base}/handover`);
}

function confirmHandover(handoverId: number) {
    confirmForm.post(`${base}/handovers/${handoverId}/confirm`);
}
</script>

<template>
    <AppLayout>
        <div class="mx-auto flex max-w-3xl flex-col gap-6">
            <div class="flex items-center justify-between gap-4">
                <div>
                    <h1 class="text-2xl font-bold">{{ props.session.session_number }}</h1>
                    <p class="mt-1 text-sm text-slate-500">
                        {{ props.account.name_ar }} · {{ props.account.currency }}
                    </p>
                </div>
                <div class="flex items-center gap-2">
                    <button
                        type="button"
                        class="no-print rounded-lg border border-slate-300 px-4 py-2 text-sm font-semibold"
                        @click="printReport"
                    >
                        {{ $t("cash_sessions.print_report") }}
                    </button>
                    <span
                        class="rounded-full bg-slate-100 px-2 py-0.5 text-xs font-medium text-slate-700"
                    >
                        {{ $t(`cash_sessions.${props.session.status}`) }}
                    </span>
                </div>
            </div>

            <div class="rounded-xl border border-slate-200 bg-white p-4 shadow-sm">
                <dl class="grid grid-cols-3 gap-3 text-sm">
                    <div>
                        <dt class="text-xs text-slate-500">
                            {{ $t("cash_sessions.float_amount") }}
                        </dt>
                        <dd class="font-medium">{{ props.session.float_amount }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-slate-500">
                            {{ $t("cash_sessions.opening_balance") }}
                        </dt>
                        <dd class="font-medium">{{ props.session.opening_balance }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-slate-500">
                            {{ $t("cash_sessions.expected_closing") }}
                        </dt>
                        <dd class="font-medium">{{ props.expectedClosing ?? "—" }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-slate-500">
                            {{ $t("cash_sessions.counted_closing") }}
                        </dt>
                        <dd class="font-medium">{{ props.session.counted_closing ?? "—" }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-slate-500">{{ $t("cash_sessions.variance") }}</dt>
                        <dd class="font-medium">{{ props.session.variance ?? "—" }}</dd>
                    </div>
                </dl>
                <p class="mt-3 text-xs text-slate-500">
                    {{ $t("cash_sessions.opened_by") }}: {{ props.session.opener?.name ?? "—" }} ·
                    {{ $t("cash_sessions.holder") }}: {{ props.session.holder?.name ?? "—" }}
                </p>
                <p v-if="props.session.review_reason" class="mt-1 text-xs text-slate-500">
                    {{ $t("cash_sessions.review_reason") }}: {{ props.session.review_reason }}
                </p>
                <p v-if="props.session.opening_note" class="mt-1 text-xs text-slate-500">
                    {{ $t("cash_sessions.opening_note") }}: {{ props.session.opening_note }}
                </p>
                <p v-if="props.session.variance_reason" class="mt-1 text-xs text-slate-500">
                    {{ $t("cash_sessions.variance_reason") }}: {{ props.session.variance_reason }}
                </p>
            </div>

            <div class="rounded-xl border border-slate-200 bg-white p-4 shadow-sm">
                <h2 class="font-semibold">{{ $t("cash_sessions.movements") }}</h2>
                <dl class="mt-3 grid grid-cols-4 gap-3 text-sm">
                    <div>
                        <dt class="text-xs text-slate-500">{{ $t("cash_sessions.receipts") }}</dt>
                        <dd class="font-medium">{{ props.summary.receipts }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-slate-500">{{ $t("cash_sessions.drops") }}</dt>
                        <dd class="font-medium">{{ props.summary.drops }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-slate-500">{{ $t("cash_sessions.payouts") }}</dt>
                        <dd class="font-medium">{{ props.summary.payouts }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-slate-500">{{ $t("cash_sessions.outflows") }}</dt>
                        <dd class="font-medium">{{ props.summary.outflows }}</dd>
                    </div>
                </dl>
                <p v-if="props.movements.length === 0" class="mt-3 text-sm text-slate-500">
                    {{ $t("cash_sessions.no_movements") }}
                </p>
                <ul v-else class="mt-3 flex flex-col divide-y divide-slate-100 text-sm">
                    <li
                        v-for="movement in props.movements"
                        :key="movement.id"
                        class="flex items-center justify-between py-2"
                    >
                        <span>{{ movement.movement_number }} · {{ movement.movement_type }}</span>
                        <span class="font-medium">{{ movement.signed_amount }}</span>
                    </li>
                </ul>
            </div>

            <div v-if="isOpen && props.canManage" class="flex gap-2">
                <a
                    :href="`${base}/close`"
                    class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white"
                >
                    {{ $t("cash_sessions.close_session") }}
                </a>
            </div>

            <form
                v-if="isPending && props.canReview"
                class="flex flex-col gap-3 rounded-xl border border-slate-200 bg-white p-4 shadow-sm"
                @submit.prevent="submitReview"
            >
                <h2 class="font-semibold">{{ $t("cash_sessions.review") }}</h2>
                <div class="flex gap-4 text-sm">
                    <label class="flex items-center gap-1">
                        <input v-model="reviewForm.decision" type="radio" value="approve" />
                        {{ $t("cash_sessions.approve") }}
                    </label>
                    <label class="flex items-center gap-1">
                        <input v-model="reviewForm.decision" type="radio" value="reject" />
                        {{ $t("cash_sessions.reject") }}
                    </label>
                </div>
                <div>
                    <label for="review_reason" class="block text-sm font-medium text-slate-700">
                        {{ $t("cash_sessions.reason") }}
                    </label>
                    <input
                        id="review_reason"
                        v-model="reviewForm.reason"
                        type="text"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    />
                    <p v-if="reviewForm.errors.reason" class="mt-1 text-xs text-red-600">
                        {{ reviewForm.errors.reason }}
                    </p>
                </div>
                <button
                    type="submit"
                    :disabled="reviewForm.processing"
                    class="w-fit rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white disabled:opacity-50"
                >
                    {{ $t("cash_sessions.review") }}
                </button>
            </form>

            <div class="rounded-xl border border-slate-200 bg-white p-4 shadow-sm">
                <h2 class="font-semibold">{{ $t("cash_sessions.handover") }}</h2>
                <ul class="mt-3 flex flex-col divide-y divide-slate-100 text-sm">
                    <li v-for="handover in props.session.handovers" :key="handover.id" class="py-2">
                        <div class="flex items-center justify-between">
                            <span>
                                {{ handover.outgoing_user?.name ?? "—" }} →
                                {{ handover.incoming_user?.name ?? "—" }}
                            </span>
                            <span
                                class="rounded-full bg-slate-100 px-2 py-0.5 text-xs font-medium text-slate-700"
                            >
                                {{
                                    $t(
                                        `cash_sessions.${handover.status === "pending" ? "handover_pending" : "handover_confirmed"}`,
                                    )
                                }}
                            </span>
                        </div>
                        <p class="mt-1 text-xs text-slate-500">
                            {{ $t("cash_sessions.outgoing_count") }}:
                            {{ handover.outgoing_count }} ·
                            {{ $t("cash_sessions.incoming_count") }}:
                            {{ handover.incoming_count ?? "—" }}
                        </p>
                        <form
                            v-if="handover.status === 'pending' && props.canManage"
                            class="mt-2 flex flex-wrap items-end gap-2"
                            novalidate
                            @submit.prevent="confirmHandover(handover.id)"
                        >
                            <div class="min-w-44 flex-1">
                                <label class="block text-xs font-medium text-slate-700">
                                    {{ $t("cash_sessions.incoming_count") }}
                                </label>
                                <input
                                    v-model="confirmForm.incoming_count"
                                    type="number"
                                    step="0.0001"
                                    min="0"
                                    required
                                    class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                                />
                            </div>
                            <button
                                type="submit"
                                :disabled="confirmForm.processing"
                                class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white disabled:opacity-50"
                            >
                                {{ $t("cash_sessions.confirm_handover") }}
                            </button>
                        </form>
                    </li>
                </ul>
                <form
                    v-if="isOpen && !pendingHandover && props.canManage"
                    class="mt-3 flex flex-wrap items-end gap-2"
                    novalidate
                    @submit.prevent="submitHandover"
                >
                    <div class="min-w-44 flex-1">
                        <label
                            for="incoming_user_id"
                            class="block text-xs font-medium text-slate-700"
                        >
                            {{ $t("cash_sessions.handover") }}
                        </label>
                        <select
                            id="incoming_user_id"
                            v-model="handoverForm.incoming_user_id"
                            required
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        >
                            <option value="" disabled>—</option>
                            <option
                                v-for="member in props.members"
                                :key="member.id"
                                :value="member.id"
                            >
                                {{ member.name }}
                            </option>
                        </select>
                    </div>
                    <div class="min-w-44 flex-1">
                        <label
                            for="outgoing_count"
                            class="block text-xs font-medium text-slate-700"
                        >
                            {{ $t("cash_sessions.outgoing_count") }}
                        </label>
                        <input
                            id="outgoing_count"
                            v-model="handoverForm.outgoing_count"
                            type="number"
                            step="0.0001"
                            min="0"
                            required
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        />
                    </div>
                    <button
                        type="submit"
                        :disabled="handoverForm.processing"
                        class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white disabled:opacity-50"
                    >
                        {{ $t("cash_sessions.submit_handover") }}
                    </button>
                </form>
            </div>
        </div>
    </AppLayout>
</template>
