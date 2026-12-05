<script setup lang="ts">
import { Link, useForm } from "@inertiajs/vue3";
import AppLayout from "../../../../Layouts/AppLayout.vue";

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
    <AppLayout>
        <div class="mx-auto flex max-w-3xl flex-col gap-6">
            <div>
                <h1 class="text-2xl font-bold">{{ $t("einvoice.title") }}</h1>
                <p class="mt-1 text-sm text-slate-500">
                    {{ $t(`einvoice.document_${props.submission.document_type}`) }} #{{
                        props.submission.document_id
                    }}
                    — {{ $t(`einvoice.channel_${props.submission.channel}`) }}
                </p>
            </div>

            <dl class="rounded-xl border border-slate-200 bg-white px-4 py-3 text-sm">
                <div
                    class="flex items-center justify-between gap-4 border-b border-slate-100 py-2 first:pt-0 last:border-0 last:pb-0"
                >
                    <dt class="font-medium text-slate-500">{{ $t("einvoice.status") }}</dt>
                    <dd>{{ props.submission.status }}</dd>
                </div>
                <div
                    class="flex items-center justify-between gap-4 border-b border-slate-100 py-2 first:pt-0 last:border-0 last:pb-0"
                >
                    <dt class="font-medium text-slate-500">{{ $t("einvoice.submission_uuid") }}</dt>
                    <dd>{{ props.submission.submission_uuid ?? "—" }}</dd>
                </div>
                <div
                    class="flex items-center justify-between gap-4 border-b border-slate-100 py-2 first:pt-0 last:border-0 last:pb-0"
                >
                    <dt class="font-medium text-slate-500">{{ $t("einvoice.document_uuid") }}</dt>
                    <dd>{{ props.submission.document_uuid ?? "—" }}</dd>
                </div>
                <div
                    class="flex items-center justify-between gap-4 border-b border-slate-100 py-2 first:pt-0 last:border-0 last:pb-0"
                >
                    <dt class="font-medium text-slate-500">{{ $t("einvoice.qr_code") }}</dt>
                    <dd>{{ props.submission.qr_code ?? "—" }}</dd>
                </div>
                <div
                    class="flex items-center justify-between gap-4 border-b border-slate-100 py-2 first:pt-0 last:border-0 last:pb-0"
                >
                    <dt class="font-medium text-slate-500">{{ $t("einvoice.attempts") }}</dt>
                    <dd>{{ props.submission.attempts }}</dd>
                </div>
                <div
                    class="flex items-center justify-between gap-4 border-b border-slate-100 py-2 first:pt-0 last:border-0 last:pb-0"
                >
                    <dt class="font-medium text-slate-500">{{ $t("einvoice.last_error") }}</dt>
                    <dd>{{ props.submission.last_error ?? "—" }}</dd>
                </div>
                <div
                    class="flex items-center justify-between gap-4 border-b border-slate-100 py-2 first:pt-0 last:border-0 last:pb-0"
                >
                    <dt class="font-medium text-slate-500">{{ $t("einvoice.submitted_at") }}</dt>
                    <dd>{{ props.submission.submitted_at ?? "—" }}</dd>
                </div>
                <div
                    class="flex items-center justify-between gap-4 border-b border-slate-100 py-2 first:pt-0 last:border-0 last:pb-0"
                >
                    <dt class="font-medium text-slate-500">{{ $t("einvoice.cleared_at") }}</dt>
                    <dd>{{ props.submission.cleared_at ?? "—" }}</dd>
                </div>
            </dl>

            <div class="flex flex-wrap gap-2">
                <button
                    v-if="props.submission.status === 'submitted'"
                    type="button"
                    :disabled="pollForm.processing"
                    class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50 disabled:opacity-50"
                    @click="poll"
                >
                    {{ $t("einvoice.poll") }}
                </button>
                <button
                    v-if="props.submission.status === 'submitted'"
                    type="button"
                    :disabled="cancelForm.processing"
                    class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50 disabled:opacity-50"
                    @click="cancel"
                >
                    {{ $t("einvoice.cancel") }}
                </button>
                <button
                    v-if="props.submission.status === 'rejected'"
                    type="button"
                    :disabled="submitForm.processing"
                    class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800 disabled:opacity-50"
                    @click="submitAgain"
                >
                    {{ $t("einvoice.submit") }}
                </button>
                <Link
                    :href="`/businesses/${props.business.id}/einvoice-submissions`"
                    class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50"
                >
                    {{ $t("einvoice.submissions") }}
                </Link>
            </div>

            <section
                class="flex flex-col gap-3 rounded-xl border border-slate-200 bg-white px-4 py-3"
            >
                <h2 class="text-base font-semibold">{{ $t("einvoice.payload") }}</h2>
                <pre
                    class="overflow-x-auto rounded-lg bg-slate-50 p-4 font-mono text-xs text-slate-700"
                    >{{ JSON.stringify(props.submission.payload, null, 2) }}</pre>
            </section>
        </div>
    </AppLayout>
</template>
