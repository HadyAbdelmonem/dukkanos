<script setup lang="ts">
import { router, useForm } from "@inertiajs/vue3";
import { ref } from "vue";
import { trans } from "laravel-vue-i18n";
import AppLayout from "../../../Layouts/AppLayout.vue";
import EmptyState from "../../../components/ui/EmptyState.vue";
import Pagination from "../../../Components/Pagination.vue";

// The support center (F12.14): the in-app bug report, the
// reports queue, the pilot checklist and the runbook.
interface SupportReport {
    id: number;
    title: string;
    description: string;
    page: string | null;
    request_id: string | null;
    severity: string;
    status: string;
    reporter: string | null;
    created_at: string | null;
    resolved_at: string | null;
}

interface ChecklistItem {
    id: string;
    source: string;
    done: boolean;
    evidence: string | null;
    attested_at: string | null;
    attested_by: string | null;
}

const props = defineProps<{
    business: { id: number; name: string };
    canManage: boolean;
    isOwner: boolean;
    reports: {
        data: SupportReport[];
        links: { url: string | null; label: string; active: boolean }[];
    };
    filters: { search: string; status: string };
    statuses: string[];
    checklist: {
        items: ChecklistItem[];
        done: number;
        total: number;
        signed: boolean;
    };
    contacts: {
        support_contact_name: string | null;
        support_contact_phone: string | null;
        accountant_reviewer: string | null;
    };
}>();

const reportForm = useForm({
    title: "",
    description: "",
    page: "",
    severity: "normal",
});

const contactsForm = useForm({
    support_contact_name: props.contacts.support_contact_name ?? "",
    support_contact_phone: props.contacts.support_contact_phone ?? "",
    accountant_reviewer: props.contacts.accountant_reviewer ?? "",
});

const statusForm = useForm({ status: "" });
const attestForm = useForm({ item: "" });

function submitReport(): void {
    reportForm.post(`/businesses/${props.business.id}/support/reports`, {
        onSuccess: () => reportForm.reset(),
    });
}

function changeStatus(report: SupportReport, status: string): void {
    statusForm.status = status;
    statusForm.post(`/businesses/${props.business.id}/support/reports/${report.id}`);
}

function saveContacts(): void {
    contactsForm.post(`/businesses/${props.business.id}/support/contacts`);
}

const queueSearch = ref(props.filters.search);
const queueStatus = ref(props.filters.status);

function applyQueueFilter(): void {
    router.get(
        `/businesses/${props.business.id}/support`,
        { search: queueSearch.value || undefined, status: queueStatus.value || undefined },
        { preserveState: true, preserveScroll: true },
    );
}

function attest(item: ChecklistItem): void {
    attestForm.item = item.id;
    attestForm.post(`/businesses/${props.business.id}/support/checklist/attest`);
}
</script>

<template>
    <AppLayout>
        <div class="mx-auto flex w-full max-w-3xl flex-col gap-6">
            <div class="rounded-xl border border-slate-200 bg-white px-4 py-3">
                <h1 class="text-2xl font-bold">{{ $t("support.title") }}</h1>
                <p class="mt-1 text-sm text-slate-500">{{ $t("support.subtitle") }}</p>
            </div>

            <form
                class="flex flex-col gap-4 rounded-xl border border-slate-200 bg-white px-4 py-3"
                novalidate
                @submit.prevent="submitReport"
            >
                <h2 class="text-base font-semibold">{{ $t("support.report_form_title") }}</h2>
                <div
                    v-if="reportForm.hasErrors"
                    role="alert"
                    class="rounded-lg border border-red-300 bg-red-50 px-4 py-3 text-sm text-red-700"
                >
                    <p class="font-semibold">{{ $t("support.errors_title") }}</p>
                    <ul class="mt-1 list-inside list-disc">
                        <li
                            v-for="(message, index) in Object.values(reportForm.errors)"
                            :key="index"
                        >
                            {{ message }}
                        </li>
                    </ul>
                </div>
                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <div>
                        <label for="report_title" class="block text-sm font-medium text-slate-700">
                            {{ $t("support.report_title_label") }}
                        </label>
                        <input
                            id="report_title"
                            v-model="reportForm.title"
                            type="text"
                            required
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        />
                        <p v-if="reportForm.errors.title" class="mt-1 text-sm text-red-600">
                            {{ reportForm.errors.title }}
                        </p>
                    </div>
                    <div>
                        <label for="report_page" class="block text-sm font-medium text-slate-700">
                            {{ $t("support.report_page_label") }}
                        </label>
                        <input
                            id="report_page"
                            v-model="reportForm.page"
                            type="text"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        />
                        <p v-if="reportForm.errors.page" class="mt-1 text-sm text-red-600">
                            {{ reportForm.errors.page }}
                        </p>
                        <p class="mt-1 text-sm text-slate-500">
                            {{ $t("support.report_page_hint") }}
                        </p>
                    </div>
                    <div>
                        <label
                            for="report_severity"
                            class="block text-sm font-medium text-slate-700"
                        >
                            {{ $t("support.report_severity_label") }}
                        </label>
                        <select
                            id="report_severity"
                            v-model="reportForm.severity"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        >
                            <option value="low">{{ $t("support.severity_low") }}</option>
                            <option value="normal">{{ $t("support.severity_normal") }}</option>
                            <option value="high">{{ $t("support.severity_high") }}</option>
                            <option value="critical">{{ $t("support.severity_critical") }}</option>
                        </select>
                        <p v-if="reportForm.errors.severity" class="mt-1 text-sm text-red-600">
                            {{ reportForm.errors.severity }}
                        </p>
                    </div>
                </div>
                <div>
                    <label
                        for="report_description"
                        class="block text-sm font-medium text-slate-700"
                    >
                        {{ $t("support.report_description_label") }}
                    </label>
                    <textarea
                        id="report_description"
                        v-model="reportForm.description"
                        required
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    ></textarea>
                    <p v-if="reportForm.errors.description" class="mt-1 text-sm text-red-600">
                        {{ reportForm.errors.description }}
                    </p>
                </div>
                <div class="flex flex-wrap items-center gap-2 self-start">
                    <button
                        type="submit"
                        class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800"
                    >
                        {{ $t("support.report_submit") }}
                    </button>
                    <a
                        href="tel:01099010805"
                        class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-100"
                    >
                        اتصل بالدعم
                    </a>
                    <a
                        href="https://wa.me/201099010805?text=%D8%A7%D9%84%D8%B3%D9%84%D8%A7%D9%85%20%D8%B9%D9%84%D9%8A%D9%83%D9%85%D8%8C%20%D9%85%D8%AD%D8%AA%D8%A7%D8%AC%20%D9%85%D8%B3%D8%A7%D8%B9%D8%AF%D8%A9%20%D9%81%D9%8A%20%D8%AF%D9%83%D8%A7%D9%86"
                        target="_blank"
                        rel="noopener"
                        class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-100"
                    >
                        واتساب
                    </a>
                </div>
            </form>

            <section v-if="canManage" class="flex flex-col gap-3">
                <h2 class="text-base font-semibold">{{ $t("support.queue_title") }}</h2>
                <form
                    class="flex flex-wrap items-end gap-3 rounded-xl border border-slate-200 bg-white px-4 py-3"
                    @submit.prevent="applyQueueFilter"
                >
                    <div class="min-w-48 flex-1">
                        <label for="queue_search" class="block text-sm font-medium text-slate-700">
                            {{ $t("support.queue_search") }}
                        </label>
                        <input
                            id="queue_search"
                            v-model="queueSearch"
                            type="search"
                            :placeholder="$t('support.queue_search_placeholder')"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        />
                    </div>
                    <div>
                        <label for="queue_status" class="block text-sm font-medium text-slate-700">
                            {{ $t("support.queue_status_filter") }}
                        </label>
                        <select
                            id="queue_status"
                            v-model="queueStatus"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        >
                            <option value="">{{ $t("support.queue_all_statuses") }}</option>
                            <option v-for="status in props.statuses" :key="status" :value="status">
                                {{ $t(`support.status_${status}`) }}
                            </option>
                        </select>
                    </div>
                    <button
                        type="submit"
                        class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800"
                    >
                        {{ $t("support.queue_filter") }}
                    </button>
                    <a
                        :href="`/businesses/${props.business.id}/support`"
                        class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50"
                    >
                        {{ $t("support.queue_clear") }}
                    </a>
                </form>
                <p v-if="statusForm.errors.status" class="text-sm text-red-600">
                    {{ statusForm.errors.status }}
                </p>
                <EmptyState
                    v-if="reports.data.length === 0"
                    :title="
                        props.filters.search || props.filters.status
                            ? $t('support.queue_no_results')
                            : $t('support.queue_empty')
                    "
                    message=""
                />
                <ul v-else class="flex flex-col gap-3">
                    <li
                        v-for="report in reports.data"
                        :key="report.id"
                        class="flex flex-col gap-2 rounded-xl border border-slate-200 bg-white px-4 py-3"
                    >
                        <div class="flex flex-wrap items-center gap-2">
                            <strong class="text-base font-semibold">{{ report.title }}</strong>
                            <span class="text-sm text-slate-500">
                                {{ $t(`support.severity_${report.severity}`) }}
                            </span>
                            <span class="text-sm text-slate-500">
                                {{ $t(`support.status_${report.status}`) }}
                            </span>
                        </div>
                        <p class="text-sm text-slate-600">{{ report.description }}</p>
                        <div v-if="report.answer" class="rounded-lg border border-emerald-200 bg-emerald-50 px-3 py-2 text-sm text-emerald-900">
                            <strong class="block font-semibold">رد الدعم</strong>
                            <span class="whitespace-pre-line">{{ report.answer }}</span>
                        </div>
                        <p v-if="report.page" class="text-sm text-slate-500">
                            {{ $t("support.queue_page") }}: {{ report.page }}
                        </p>
                        <p v-if="report.request_id" class="text-sm text-slate-500">
                            {{ $t("support.queue_request_id") }}: {{ report.request_id }}
                        </p>
                        <p v-if="report.reporter" class="text-sm text-slate-500">
                            {{ $t("support.queue_reporter") }}: {{ report.reporter }}
                        </p>
                        <p v-if="report.created_at" class="text-sm text-slate-500">
                            {{ $t("support.queue_created") }}: {{ $datetime(report.created_at) }}
                        </p>
                        <div class="flex flex-wrap items-center gap-2">
                            <label class="text-sm font-medium text-slate-700">
                                {{ $t("support.queue_status_label") }}
                            </label>
                            <button
                                type="button"
                                class="rounded-lg border border-slate-300 px-3 py-1.5 text-sm font-medium text-slate-700 hover:bg-slate-50"
                                @click="changeStatus(report, 'in_progress')"
                            >
                                {{ $t("support.status_in_progress") }}
                            </button>
                            <button
                                type="button"
                                class="rounded-lg border border-slate-300 px-3 py-1.5 text-sm font-medium text-slate-700 hover:bg-slate-50"
                                @click="changeStatus(report, 'resolved')"
                            >
                                {{ $t("support.status_resolved") }}
                            </button>
                            <button
                                type="button"
                                class="rounded-lg border border-slate-300 px-3 py-1.5 text-sm font-medium text-slate-700 hover:bg-slate-50"
                                @click="changeStatus(report, 'closed')"
                            >
                                {{ $t("support.status_closed") }}
                            </button>
                        </div>
                    </li>
                </ul>
                <Pagination :links="reports.links" />
            </section>

            <section
                class="flex flex-col gap-3 rounded-xl border border-slate-200 bg-white px-4 py-3"
            >
                <h2 class="text-base font-semibold">{{ $t("support.checklist_title") }}</h2>
                <p v-if="attestForm.errors.item" class="text-sm text-red-600">
                    {{ attestForm.errors.item }}
                </p>
                <p class="text-sm text-slate-600">
                    {{
                        trans("support.checklist_progress", {
                            done: String(checklist.done),
                            total: String(checklist.total),
                        })
                    }}
                </p>
                <p v-if="checklist.signed" class="text-sm text-slate-600">
                    {{ $t("support.checklist_ready") }}
                </p>
                <p v-else class="text-sm text-slate-600">
                    {{ $t("support.checklist_not_ready") }}
                </p>
                <ul class="flex flex-col gap-3">
                    <li
                        v-for="item in checklist.items"
                        :key="item.id"
                        class="flex flex-col gap-1 border-t border-slate-100 pt-3 first:border-0 first:pt-0"
                    >
                        <div class="flex flex-wrap items-center gap-2">
                            <strong class="text-sm font-semibold">
                                {{ $t(`support.checklist_${item.id}`) }}
                            </strong>
                            <span v-if="item.done" class="text-sm text-slate-500">✓</span>
                            <span v-else class="text-sm text-slate-500">○</span>
                            <span class="text-sm text-slate-500">
                                {{
                                    item.source === "live"
                                        ? $t("support.checklist_live")
                                        : $t("support.checklist_attestation")
                                }}
                            </span>
                        </div>
                        <span class="text-sm text-slate-600">
                            {{ $t(`support.checklist_${item.id}_desc`) }}
                        </span>
                        <span v-if="item.evidence" class="text-sm text-slate-500">
                            {{ item.evidence }}
                        </span>
                        <span v-if="item.attested_by" class="text-sm text-slate-500">
                            {{ item.attested_by }}
                        </span>
                        <button
                            v-if="item.source === 'attestation' && isOwner"
                            type="button"
                            class="self-start rounded-lg border border-slate-300 px-3 py-1.5 text-sm font-medium text-slate-700 hover:bg-slate-50"
                            @click="attest(item)"
                        >
                            {{
                                item.done
                                    ? $t("support.checklist_unattest")
                                    : $t("support.checklist_attest")
                            }}
                        </button>
                    </li>
                </ul>
            </section>

            <section
                v-if="isOwner"
                class="flex flex-col gap-4 rounded-xl border border-slate-200 bg-white px-4 py-3"
            >
                <h2 class="text-base font-semibold">{{ $t("support.contacts_title") }}</h2>
                <div
                    v-if="contactsForm.hasErrors"
                    role="alert"
                    class="rounded-lg border border-red-300 bg-red-50 px-4 py-3 text-sm text-red-700"
                >
                    <p class="font-semibold">{{ $t("support.errors_title") }}</p>
                    <ul class="mt-1 list-inside list-disc">
                        <li
                            v-for="(message, index) in Object.values(contactsForm.errors)"
                            :key="index"
                        >
                            {{ message }}
                        </li>
                    </ul>
                </div>
                <form class="flex flex-col gap-4" @submit.prevent="saveContacts">
                    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <div>
                            <label
                                for="support_contact_name"
                                class="block text-sm font-medium text-slate-700"
                            >
                                {{ $t("support.contacts_name_label") }}
                            </label>
                            <input
                                id="support_contact_name"
                                v-model="contactsForm.support_contact_name"
                                type="text"
                                class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                            />
                            <p
                                v-if="contactsForm.errors.support_contact_name"
                                class="mt-1 text-sm text-red-600"
                            >
                                {{ contactsForm.errors.support_contact_name }}
                            </p>
                        </div>
                        <div>
                            <label
                                for="support_contact_phone"
                                class="block text-sm font-medium text-slate-700"
                            >
                                {{ $t("support.contacts_phone_label") }}
                            </label>
                            <input
                                id="support_contact_phone"
                                v-model="contactsForm.support_contact_phone"
                                type="text"
                                class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                            />
                            <p
                                v-if="contactsForm.errors.support_contact_phone"
                                class="mt-1 text-sm text-red-600"
                            >
                                {{ contactsForm.errors.support_contact_phone }}
                            </p>
                        </div>
                        <div>
                            <label
                                for="accountant_reviewer"
                                class="block text-sm font-medium text-slate-700"
                            >
                                {{ $t("support.contacts_reviewer_label") }}
                            </label>
                            <input
                                id="accountant_reviewer"
                                v-model="contactsForm.accountant_reviewer"
                                type="text"
                                class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                            />
                            <p
                                v-if="contactsForm.errors.accountant_reviewer"
                                class="mt-1 text-sm text-red-600"
                            >
                                {{ contactsForm.errors.accountant_reviewer }}
                            </p>
                        </div>
                    </div>
                    <button
                        type="submit"
                        class="self-start rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800"
                    >
                        {{ $t("support.contacts_save") }}
                    </button>
                </form>
            </section>

            <section
                class="flex flex-col gap-3 rounded-xl border border-slate-200 bg-white px-4 py-3"
            >
                <h2 class="text-base font-semibold">{{ $t("support.runbook_title") }}</h2>
                <ul class="flex flex-col gap-3">
                    <li
                        class="flex flex-col gap-1 border-t border-slate-100 pt-3 first:border-0 first:pt-0"
                    >
                        <strong class="text-sm font-semibold">
                            {{ $t("support.runbook_incident_title") }}
                        </strong>
                        <p class="text-sm text-slate-600">
                            {{ $t("support.runbook_incident_desc") }}
                        </p>
                    </li>
                    <li
                        class="flex flex-col gap-1 border-t border-slate-100 pt-3 first:border-0 first:pt-0"
                    >
                        <strong class="text-sm font-semibold">
                            {{ $t("support.runbook_backup_title") }}
                        </strong>
                        <p class="text-sm text-slate-600">
                            {{ $t("support.runbook_backup_desc") }}
                        </p>
                    </li>
                    <li
                        class="flex flex-col gap-1 border-t border-slate-100 pt-3 first:border-0 first:pt-0"
                    >
                        <strong class="text-sm font-semibold">
                            {{ $t("support.runbook_rollback_title") }}
                        </strong>
                        <p class="text-sm text-slate-600">
                            {{ $t("support.runbook_rollback_desc") }}
                        </p>
                    </li>
                    <li
                        class="flex flex-col gap-1 border-t border-slate-100 pt-3 first:border-0 first:pt-0"
                    >
                        <strong class="text-sm font-semibold">
                            {{ $t("support.runbook_discrepancy_title") }}
                        </strong>
                        <p class="text-sm text-slate-600">
                            {{ $t("support.runbook_discrepancy_desc") }}
                        </p>
                    </li>
                    <li
                        class="flex flex-col gap-1 border-t border-slate-100 pt-3 first:border-0 first:pt-0"
                    >
                        <strong class="text-sm font-semibold">
                            {{ $t("support.runbook_escalation_title") }}
                        </strong>
                        <p class="text-sm text-slate-600">
                            {{ $t("support.runbook_escalation_desc") }}
                        </p>
                    </li>
                </ul>
            </section>
        </div>
    </AppLayout>
</template>
