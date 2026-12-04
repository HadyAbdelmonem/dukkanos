<script setup lang="ts">
import { Link, useForm } from "@inertiajs/vue3";

interface Submission {
    id: number;
    document_type: string;
    document_id: number;
    channel: string;
    status: string;
    submission_uuid: string | null;
    document_uuid: string | null;
    qr_code: string | null;
    attempts: number;
    last_error: string | null;
    submitted_at: string | null;
    cleared_at: string | null;
}

interface Connection {
    environment: string;
    seller_tin: string;
    branch_id: string;
    status: string;
    last_error: string | null;
}

const props = defineProps<{
    business: { id: number; name: string };
    submissions: Submission[];
    connection: Connection | null;
    counts: { submitted: number; cleared: number; rejected: number };
}>();

const retryForm = useForm({});
const pollForm = useForm({});
const cancelForm = useForm({});

function retry() {
    retryForm.post(`/businesses/${props.business.id}/einvoice-submissions/retry`);
}

function poll(id: number) {
    pollForm.post(`/businesses/${props.business.id}/einvoice-submissions/${id}/poll`);
}

function cancel(id: number) {
    cancelForm.post(`/businesses/${props.business.id}/einvoice-submissions/${id}/cancel`);
}
</script>

<template>
    <div>
        <h1>{{ $t("einvoice.title") }}</h1>
        <p>{{ $t("einvoice.subtitle") }}</p>

        <p v-if="props.connection?.environment === 'sandbox'">
            {{ $t("einvoice.sandbox_note") }}
        </p>
        <p v-else-if="props.connection?.environment === 'production'">
            {{ $t("einvoice.production_note") }}
        </p>
        <p v-else>
            {{ $t("einvoice.sandbox_note") }}
        </p>

        <div>
            <span
                >{{ $t("einvoice.submissions") }}: {{ props.counts.submitted }} /
                {{ props.counts.cleared }} / {{ props.counts.rejected }}</span
            >
            <Link :href="`/businesses/${props.business.id}/einvoice-connection`">
                {{ $t("einvoice.connection") }}
            </Link>
            <button type="button" :disabled="retryForm.processing" @click="retry">
                {{ $t("einvoice.retry") }}
            </button>
        </div>

        <table>
            <thead>
                <tr>
                    <th>{{ $t("einvoice.document_type") }}</th>
                    <th>{{ $t("einvoice.channel") }}</th>
                    <th>{{ $t("einvoice.status") }}</th>
                    <th>{{ $t("einvoice.submission_uuid") }}</th>
                    <th>{{ $t("einvoice.attempts") }}</th>
                    <th>{{ $t("einvoice.last_error") }}</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                <tr v-for="submission in props.submissions" :key="submission.id">
                    <td>
                        {{ $t(`einvoice.document_${submission.document_type}`) }} #{{
                            submission.document_id
                        }}
                    </td>
                    <td>{{ $t(`einvoice.channel_${submission.channel}`) }}</td>
                    <td>{{ submission.status }}</td>
                    <td>{{ submission.submission_uuid ?? "—" }}</td>
                    <td>{{ submission.attempts }}</td>
                    <td>{{ submission.last_error ?? "—" }}</td>
                    <td>
                        <Link
                            :href="`/businesses/${props.business.id}/einvoice-submissions/${submission.id}`"
                        >
                            {{ $t("einvoice.payload") }}
                        </Link>
                        <button
                            v-if="submission.status === 'submitted'"
                            type="button"
                            :disabled="pollForm.processing"
                            @click="poll(submission.id)"
                        >
                            {{ $t("einvoice.poll") }}
                        </button>
                        <button
                            v-if="submission.status === 'submitted'"
                            type="button"
                            :disabled="cancelForm.processing"
                            @click="cancel(submission.id)"
                        >
                            {{ $t("einvoice.cancel") }}
                        </button>
                    </td>
                </tr>
            </tbody>
        </table>
    </div>
</template>
