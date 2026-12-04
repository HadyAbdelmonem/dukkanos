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
    payload: Record<string, unknown> | null;
    attempts: number;
    last_error: string | null;
    submitted_at: string | null;
    cleared_at: string | null;
}

const props = defineProps<{
    business: { id: number; name: string };
    submission: Submission;
}>();

const pollForm = useForm({});
const cancelForm = useForm({});
const submitForm = useForm({});

function poll() {
    pollForm.post(
        `/businesses/${props.business.id}/einvoice-submissions/${props.submission.id}/poll`,
    );
}

function cancel() {
    cancelForm.post(
        `/businesses/${props.business.id}/einvoice-submissions/${props.submission.id}/cancel`,
    );
}

function submitAgain() {
    submitForm.post(
        `/businesses/${props.business.id}/einvoice-submissions/${props.submission.document_type}/${props.submission.document_id}/submit`,
    );
}
</script>

<template>
    <div>
        <h1>{{ $t("einvoice.title") }}</h1>
        <p>
            {{ $t(`einvoice.document_${props.submission.document_type}`) }} #{{
                props.submission.document_id
            }}
            — {{ $t(`einvoice.channel_${props.submission.channel}`) }}
        </p>

        <dl>
            <dt>{{ $t("einvoice.status") }}</dt>
            <dd>{{ props.submission.status }}</dd>
            <dt>{{ $t("einvoice.submission_uuid") }}</dt>
            <dd>{{ props.submission.submission_uuid ?? "—" }}</dd>
            <dt>{{ $t("einvoice.document_uuid") }}</dt>
            <dd>{{ props.submission.document_uuid ?? "—" }}</dd>
            <dt>{{ $t("einvoice.qr_code") }}</dt>
            <dd>{{ props.submission.qr_code ?? "—" }}</dd>
            <dt>{{ $t("einvoice.attempts") }}</dt>
            <dd>{{ props.submission.attempts }}</dd>
            <dt>{{ $t("einvoice.last_error") }}</dt>
            <dd>{{ props.submission.last_error ?? "—" }}</dd>
            <dt>{{ $t("einvoice.submitted_at") }}</dt>
            <dd>{{ props.submission.submitted_at ?? "—" }}</dd>
            <dt>{{ $t("einvoice.cleared_at") }}</dt>
            <dd>{{ props.submission.cleared_at ?? "—" }}</dd>
        </dl>

        <div>
            <button
                v-if="props.submission.status === 'submitted'"
                type="button"
                :disabled="pollForm.processing"
                @click="poll"
            >
                {{ $t("einvoice.poll") }}
            </button>
            <button
                v-if="props.submission.status === 'submitted'"
                type="button"
                :disabled="cancelForm.processing"
                @click="cancel"
            >
                {{ $t("einvoice.cancel") }}
            </button>
            <button
                v-if="props.submission.status === 'rejected'"
                type="button"
                :disabled="submitForm.processing"
                @click="submitAgain"
            >
                {{ $t("einvoice.submit") }}
            </button>
            <Link :href="`/businesses/${props.business.id}/einvoice-submissions`">
                {{ $t("einvoice.submissions") }}
            </Link>
        </div>

        <h2>{{ $t("einvoice.payload") }}</h2>
        <pre>{{ JSON.stringify(props.submission.payload, null, 2) }}</pre>
    </div>
</template>
