<script setup lang="ts">
import { useForm } from "@inertiajs/vue3";
import { trans } from "laravel-vue-i18n";
import AppLayout from "../../../Layouts/AppLayout.vue";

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
    reports: SupportReport[];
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

function attest(item: ChecklistItem): void {
    attestForm.item = item.id;
    attestForm.post(`/businesses/${props.business.id}/support/checklist/attest`);
}
</script>

<template>
    <AppLayout>
        <h1>{{ $t("support.title") }}</h1>
        <p>{{ $t("support.subtitle") }}</p>

        <h2>{{ $t("support.report_form_title") }}</h2>
        <form @submit.prevent="submitReport">
            <div>
                <label>{{ $t("support.report_title_label") }}</label>
                <input v-model="reportForm.title" type="text" required />
            </div>
            <div>
                <label>{{ $t("support.report_description_label") }}</label>
                <textarea v-model="reportForm.description" required></textarea>
            </div>
            <div>
                <label>{{ $t("support.report_page_label") }}</label>
                <input v-model="reportForm.page" type="text" />
                <p>{{ $t("support.report_page_hint") }}</p>
            </div>
            <div>
                <label>{{ $t("support.report_severity_label") }}</label>
                <select v-model="reportForm.severity">
                    <option value="low">{{ $t("support.severity_low") }}</option>
                    <option value="normal">{{ $t("support.severity_normal") }}</option>
                    <option value="high">{{ $t("support.severity_high") }}</option>
                    <option value="critical">{{ $t("support.severity_critical") }}</option>
                </select>
            </div>
            <button type="submit">{{ $t("support.report_submit") }}</button>
        </form>

        <div v-if="canManage">
            <h2>{{ $t("support.queue_title") }}</h2>
            <p v-if="reports.length === 0">{{ $t("support.queue_empty") }}</p>
            <ul v-else>
                <li v-for="report in reports" :key="report.id">
                    <strong>{{ report.title }}</strong>
                    <span>{{ $t(`support.severity_${report.severity}`) }}</span>
                    <span>{{ $t(`support.status_${report.status}`) }}</span>
                    <p>{{ report.description }}</p>
                    <p v-if="report.page">{{ $t("support.queue_page") }}: {{ report.page }}</p>
                    <p v-if="report.request_id">
                        {{ $t("support.queue_request_id") }}: {{ report.request_id }}
                    </p>
                    <p v-if="report.reporter">
                        {{ $t("support.queue_reporter") }}: {{ report.reporter }}
                    </p>
                    <p v-if="report.created_at">
                        {{ $t("support.queue_created") }}: {{ report.created_at }}
                    </p>
                    <div>
                        <label>{{ $t("support.queue_status_label") }}</label>
                        <button type="button" @click="changeStatus(report, 'in_progress')">
                            {{ $t("support.status_in_progress") }}
                        </button>
                        <button type="button" @click="changeStatus(report, 'resolved')">
                            {{ $t("support.status_resolved") }}
                        </button>
                        <button type="button" @click="changeStatus(report, 'closed')">
                            {{ $t("support.status_closed") }}
                        </button>
                    </div>
                </li>
            </ul>
        </div>

        <h2>{{ $t("support.checklist_title") }}</h2>
        <p>
            {{
                trans("support.checklist_progress", {
                    done: String(checklist.done),
                    total: String(checklist.total),
                })
            }}
        </p>
        <p v-if="checklist.signed">{{ $t("support.checklist_ready") }}</p>
        <p v-else>{{ $t("support.checklist_not_ready") }}</p>
        <ul>
            <li v-for="item in checklist.items" :key="item.id">
                <strong>{{ $t(`support.checklist_${item.id}`) }}</strong>
                <span>{{ $t(`support.checklist_${item.id}_desc`) }}</span>
                <span>{{
                    item.source === "live"
                        ? $t("support.checklist_live")
                        : $t("support.checklist_attestation")
                }}</span>
                <span v-if="item.done">✓</span>
                <span v-else>○</span>
                <span v-if="item.evidence">{{ item.evidence }}</span>
                <span v-if="item.attested_by">{{ item.attested_by }}</span>
                <button
                    v-if="item.source === 'attestation' && isOwner"
                    type="button"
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

        <div v-if="isOwner">
            <h2>{{ $t("support.contacts_title") }}</h2>
            <form @submit.prevent="saveContacts">
                <div>
                    <label>{{ $t("support.contacts_name_label") }}</label>
                    <input v-model="contactsForm.support_contact_name" type="text" />
                </div>
                <div>
                    <label>{{ $t("support.contacts_phone_label") }}</label>
                    <input v-model="contactsForm.support_contact_phone" type="text" />
                </div>
                <div>
                    <label>{{ $t("support.contacts_reviewer_label") }}</label>
                    <input v-model="contactsForm.accountant_reviewer" type="text" />
                </div>
                <button type="submit">{{ $t("support.contacts_save") }}</button>
            </form>
        </div>

        <h2>{{ $t("support.runbook_title") }}</h2>
        <ul>
            <li>
                <strong>{{ $t("support.runbook_incident_title") }}</strong>
                <p>{{ $t("support.runbook_incident_desc") }}</p>
            </li>
            <li>
                <strong>{{ $t("support.runbook_backup_title") }}</strong>
                <p>{{ $t("support.runbook_backup_desc") }}</p>
            </li>
            <li>
                <strong>{{ $t("support.runbook_rollback_title") }}</strong>
                <p>{{ $t("support.runbook_rollback_desc") }}</p>
            </li>
            <li>
                <strong>{{ $t("support.runbook_discrepancy_title") }}</strong>
                <p>{{ $t("support.runbook_discrepancy_desc") }}</p>
            </li>
            <li>
                <strong>{{ $t("support.runbook_escalation_title") }}</strong>
                <p>{{ $t("support.runbook_escalation_desc") }}</p>
            </li>
        </ul>
    </AppLayout>
</template>
