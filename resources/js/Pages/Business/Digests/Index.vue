<script setup lang="ts">
// Owner digest (F10.7): delivery history + recipient
// schedules. The history shows exactly what was sent
// (frozen payload snapshots); recipients are opt-in.
import { ref } from "vue";
import { Link, router, useForm } from "@inertiajs/vue3";
import AppLayout from "../../../Layouts/AppLayout.vue";

interface DeliveryItem {
    id: number;
    user: { id: number; name: string; email: string } | null;
    frequency: string;
    period_from: string;
    period_to: string;
    channel: string;
    status: string;
    sent_at: string | null;
    error: string | null;
    subject: string;
}

interface RecipientItem {
    id: number;
    user: { id: number; name: string; email: string } | null;
    frequency: string;
    weekday: number | null;
    time: string;
    enabled: boolean;
}

interface MemberItem {
    id: number;
    name: string;
    email: string;
    can_receive: boolean;
}

const props = defineProps<{
    business: { id: number; name: string };
    deliveries: DeliveryItem[];
    recipients: RecipientItem[];
    members: MemberItem[];
    pagination: { current_page: number; last_page: number; total: number; per_page: number };
}>();

const weekdays = [0, 1, 2, 3, 4, 5, 6];

const addForm = useForm<{
    user_id: number | "";
    frequency: string;
    weekday: number | "";
    time: string;
    enabled: boolean;
}>({
    user_id: "",
    frequency: "daily",
    weekday: "",
    time: "08:00",
    enabled: true,
});

const sendForm = useForm<{ frequency: string }>({ frequency: "daily" });
const sending = ref(false);

function submitAdd() {
    addForm.post(`/businesses/${props.business.id}/digests/recipients`, {
        preserveScroll: true,
        onSuccess: () => addForm.reset(),
    });
}

function toggleRecipient(recipient: RecipientItem) {
    router.patch(
        `/businesses/${props.business.id}/digests/recipients/${recipient.id}`,
        { enabled: !recipient.enabled },
        { preserveScroll: true },
    );
}

function deleteRecipient(recipient: RecipientItem) {
    router.delete(`/businesses/${props.business.id}/digests/recipients/${recipient.id}`, {
        preserveScroll: true,
    });
}

function sendNow() {
    sending.value = true;
    sendForm.post(`/businesses/${props.business.id}/digests/send-now`, {
        preserveScroll: true,
        onFinish: () => {
            sending.value = false;
        },
    });
}

function goToPage(page: number) {
    router.get(
        `/businesses/${props.business.id}/digests`,
        { page },
        { preserveState: true, preserveScroll: true },
    );
}
</script>

<template>
    <AppLayout>
        <div class="mx-auto flex w-full max-w-5xl flex-col gap-6">
            <div
                class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-slate-200 bg-white px-4 py-3"
            >
                <h1 class="text-2xl font-bold">{{ $t("digest.title") }}</h1>
                <div class="flex items-center gap-2">
                    <select
                        v-model="sendForm.frequency"
                        class="rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    >
                        <option value="daily">{{ $t("digest.daily") }}</option>
                        <option value="weekly">{{ $t("digest.weekly") }}</option>
                    </select>
                    <button
                        type="button"
                        class="rounded-lg bg-slate-900 px-3 py-2 text-sm font-medium text-white hover:bg-slate-800 disabled:opacity-50"
                        :disabled="sending"
                        @click="sendNow"
                    >
                        {{ $t("digest.send_now") }}
                    </button>
                </div>
            </div>
            <p v-if="sendForm.errors.frequency" class="mt-2 text-sm text-red-600">
                {{ sendForm.errors.frequency }}
            </p>

            <section class="rounded-xl border border-slate-200 bg-white px-4 py-4">
                <h2 class="text-base font-semibold">{{ $t("digest.history") }}</h2>
                <p v-if="deliveries.length === 0" class="mt-2 text-sm text-slate-500">
                    {{ $t("digest.no_deliveries") }}
                </p>
                <table v-else class="mt-2 w-full text-sm">
                    <thead>
                        <tr class="bg-slate-50 text-start">
                            <th class="px-4 py-2 text-start font-medium text-slate-500">
                                {{ $t("digest.period") }}
                            </th>
                            <th class="px-4 py-2 text-start font-medium text-slate-500">
                                {{ $t("digest.recipient") }}
                            </th>
                            <th class="px-4 py-2 text-start font-medium text-slate-500">
                                {{ $t("digest.frequency") }}
                            </th>
                            <th class="px-4 py-2 text-start font-medium text-slate-500">
                                {{ $t("digest.status") }}
                            </th>
                            <th class="px-4 py-2 text-start font-medium text-slate-500">
                                {{ $t("digest.sent_at") }}
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="delivery in deliveries"
                            :key="delivery.id"
                            class="border-t border-slate-200"
                        >
                            <td class="px-4 py-2">
                                <Link
                                    :href="`/businesses/${business.id}/digests/${delivery.id}`"
                                    class="text-sky-700 underline"
                                >
                                    {{ $date(delivery.period_from) }} —
                                    {{ $date(delivery.period_to) }}
                                </Link>
                            </td>
                            <td class="px-4 py-2">{{ delivery.user?.name ?? "—" }}</td>
                            <td class="px-4 py-2">{{ $t(`digest.${delivery.frequency}`) }}</td>
                            <td class="px-4 py-2">{{ $t(`digest.${delivery.status}`) }}</td>
                            <td class="px-4 py-2">{{ $datetime(delivery.sent_at ?? "—") }}</td>
                        </tr>
                    </tbody>
                </table>
                <div v-if="pagination.last_page > 1" class="mt-3 flex items-center gap-3 text-sm">
                    <button
                        type="button"
                        class="rounded-lg border border-slate-300 px-2 py-1 text-sm font-medium text-slate-700 hover:bg-slate-50 disabled:opacity-50"
                        :disabled="pagination.current_page <= 1"
                        @click="goToPage(pagination.current_page - 1)"
                    >
                        ‹
                    </button>
                    <span>{{ pagination.current_page }} / {{ pagination.last_page }}</span>
                    <button
                        type="button"
                        class="rounded-lg border border-slate-300 px-2 py-1 text-sm font-medium text-slate-700 hover:bg-slate-50 disabled:opacity-50"
                        :disabled="pagination.current_page >= pagination.last_page"
                        @click="goToPage(pagination.current_page + 1)"
                    >
                        ›
                    </button>
                </div>
            </section>

            <section class="rounded-xl border border-slate-200 bg-white px-4 py-4">
                <h2 class="text-base font-semibold">{{ $t("digest.recipients") }}</h2>
                <p v-if="recipients.length === 0" class="mt-2 text-sm text-slate-500">
                    {{ $t("digest.no_recipients") }}
                </p>
                <table v-else class="mt-2 w-full text-sm">
                    <thead>
                        <tr class="bg-slate-50 text-start">
                            <th class="px-4 py-2 text-start font-medium text-slate-500">
                                {{ $t("digest.recipient") }}
                            </th>
                            <th class="px-4 py-2 text-start font-medium text-slate-500">
                                {{ $t("digest.frequency") }}
                            </th>
                            <th class="px-4 py-2 text-start font-medium text-slate-500">
                                {{ $t("digest.weekday") }}
                            </th>
                            <th class="px-4 py-2 text-start font-medium text-slate-500">
                                {{ $t("digest.time") }}
                            </th>
                            <th class="px-4 py-2 text-start font-medium text-slate-500">
                                {{ $t("digest.enabled") }}
                            </th>
                            <th class="px-4 py-2 text-start font-medium text-slate-500"></th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="recipient in recipients"
                            :key="recipient.id"
                            class="border-t border-slate-200"
                        >
                            <td class="px-4 py-2">{{ recipient.user?.name ?? "—" }}</td>
                            <td class="px-4 py-2">{{ $t(`digest.${recipient.frequency}`) }}</td>
                            <td class="px-4 py-2">
                                {{
                                    recipient.weekday === null
                                        ? "—"
                                        : $t(`digest.weekdays.${recipient.weekday}`)
                                }}
                            </td>
                            <td class="px-4 py-2">{{ recipient.time }}</td>
                            <td class="px-4 py-2">
                                <button
                                    type="button"
                                    class="text-sky-700 underline"
                                    @click="toggleRecipient(recipient)"
                                >
                                    {{ recipient.enabled ? "✓" : "✗" }}
                                </button>
                            </td>
                            <td class="px-4 py-2">
                                <button
                                    type="button"
                                    class="text-red-600 underline"
                                    @click="deleteRecipient(recipient)"
                                >
                                    {{ $t("digest.delete_recipient") }}
                                </button>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </section>

            <form
                class="flex flex-wrap items-end gap-3 rounded-xl border border-slate-200 bg-white px-4 py-4 text-sm"
                @submit.prevent="submitAdd"
            >
                <label class="flex flex-col gap-1">
                    <span>{{ $t("digest.recipient") }}</span>
                    <select
                        v-model="addForm.user_id"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    >
                        <option value="" disabled>—</option>
                        <option
                            v-for="member in members"
                            :key="member.id"
                            :value="member.id"
                            :disabled="!member.can_receive"
                        >
                            {{ member.name }} ({{ member.email }})
                        </option>
                    </select>
                    <span v-if="addForm.errors.user_id" class="text-red-600">{{
                        addForm.errors.user_id
                    }}</span>
                </label>
                <label class="flex flex-col gap-1">
                    <span>{{ $t("digest.frequency") }}</span>
                    <select
                        v-model="addForm.frequency"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    >
                        <option value="daily">{{ $t("digest.daily") }}</option>
                        <option value="weekly">{{ $t("digest.weekly") }}</option>
                    </select>
                    <span v-if="addForm.errors.frequency" class="text-red-600">{{
                        addForm.errors.frequency
                    }}</span>
                </label>
                <label v-if="addForm.frequency === 'weekly'" class="flex flex-col gap-1">
                    <span>{{ $t("digest.weekday") }}</span>
                    <select
                        v-model="addForm.weekday"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    >
                        <option value="" disabled>—</option>
                        <option v-for="day in weekdays" :key="day" :value="day">
                            {{ $t(`digest.weekdays.${day}`) }}
                        </option>
                    </select>
                    <span v-if="addForm.errors.weekday" class="text-red-600">{{
                        addForm.errors.weekday
                    }}</span>
                </label>
                <label class="flex flex-col gap-1">
                    <span>{{ $t("digest.time") }}</span>
                    <input
                        v-model="addForm.time"
                        type="time"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    />
                    <span v-if="addForm.errors.time" class="text-red-600">{{
                        addForm.errors.time
                    }}</span>
                </label>
                <button
                    type="submit"
                    class="rounded-lg bg-slate-900 px-3 py-2 text-sm font-medium text-white hover:bg-slate-800 disabled:opacity-50"
                    :disabled="addForm.processing"
                >
                    {{ $t("digest.add_recipient") }}
                </button>
            </form>
        </div>
    </AppLayout>
</template>
