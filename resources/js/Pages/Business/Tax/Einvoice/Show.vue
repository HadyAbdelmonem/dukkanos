<script setup lang="ts">
import { Link, useForm, usePage } from "@inertiajs/vue3";
import { computed, onMounted, ref } from "vue";
import { trans } from "laravel-vue-i18n";
import QRCode from "qrcode";
import PrintButton from "../../../../Components/PrintButton.vue";
import AppLayout from "../../../../Layouts/AppLayout.vue";

interface Submission {
    id: number;
    document_type: string;
    document_id: number;
    document_url: string;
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
const page = usePage<{ permissions?: string[] }>();
const canManage = computed(
    () => page.props.permissions === undefined || page.props.permissions.includes("tax.manage"),
);

const cancelForm = useForm({});
const submitForm = useForm({});

function poll() {
    pollForm.post(
        `/businesses/${props.business.id}/einvoice-submissions/${props.submission.id}/poll`,
    );
}

function cancel() {
    if (!confirm(trans("einvoice.cancel_confirm"))) {
        return;
    }
    cancelForm.post(
        `/businesses/${props.business.id}/einvoice-submissions/${props.submission.id}/cancel`,
    );
}

function statusBadgeClass(status: string): string {
    if (status === "cleared") {
        return "bg-emerald-100 text-emerald-800";
    }
    if (status === "rejected" || status === "cancelled") {
        return "bg-red-100 text-red-800";
    }
    if (status === "submitted") {
        return "bg-amber-100 text-amber-800";
    }
    return "bg-slate-200 text-slate-700";
}

const qrCanvas = ref<HTMLCanvasElement | null>(null);

onMounted(() => {
    if (qrCanvas.value && props.submission.qr_code) {
        QRCode.toCanvas(qrCanvas.value, props.submission.qr_code, {
            width: 180,
            margin: 1,
        }).catch(() => {
            // The QR text below stays available.
        });
    }
});

function submitAgain() {
    submitForm.post(
        `/businesses/${props.business.id}/einvoice-submissions/${props.submission.document_type}/${props.submission.document_id}/submit`,
    );
}
</script>

<template>
    <AppLayout>
        <div class="mx-auto flex max-w-3xl flex-col gap-6">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <h1 class="text-2xl font-bold">{{ $t("einvoice.title") }}</h1>
                    <p class="mt-1 text-sm text-slate-500">
                        {{ $t("einvoice.source_document") }}:
                        <a
                            :href="props.submission.document_url"
                            class="font-medium text-cyan-700 hover:underline"
                        >
                            {{ $t(`einvoice.document_${props.submission.document_type}`) }} #{{
                                props.submission.document_id
                            }}
                        </a>
                        — {{ $t(`einvoice.channel_${props.submission.channel}`) }}
                    </p>
                </div>
                <PrintButton />
            </div>

            <dl class="rounded-xl border border-slate-200 bg-white px-4 py-3 text-sm">
                <div
                    class="flex items-center justify-between gap-4 border-b border-slate-100 py-2 first:pt-0 last:border-0 last:pb-0"
                >
                    <dt class="font-medium text-slate-500">{{ $t("einvoice.status") }}</dt>
                    <dd>
                        <span
                            class="rounded-full px-2.5 py-0.5 text-xs font-medium"
                            :class="statusBadgeClass(props.submission.status)"
                        >
                            {{ $t(`einvoice.status_${props.submission.status}`) }}
                        </span>
                    </dd>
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
                    <dd>
                        <canvas
                            v-if="props.submission.qr_code"
                            ref="qrCanvas"
                            class="rounded-lg border border-slate-200 bg-white p-1"
                        ></canvas>
                        <span v-else>—</span>
                        <details v-if="props.submission.qr_code" class="mt-1">
                            <summary class="cursor-pointer text-xs text-slate-500">
                                {{ $t("einvoice.qr_code") }}
                            </summary>
                            <span class="text-xs break-all text-slate-500">
                                {{ props.submission.qr_code }}
                            </span>
                        </details>
                    </dd>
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
                    <dd>{{ $datetime(props.submission.submitted_at ?? "—") }}</dd>
                </div>
                <div
                    class="flex items-center justify-between gap-4 border-b border-slate-100 py-2 first:pt-0 last:border-0 last:pb-0"
                >
                    <dt class="font-medium text-slate-500">{{ $t("einvoice.cleared_at") }}</dt>
                    <dd>{{ $datetime(props.submission.cleared_at ?? "—") }}</dd>
                </div>
            </dl>

            <div class="flex flex-wrap gap-2">
                <button
                    v-if="canManage && props.submission.status === 'submitted'"
                    type="button"
                    :disabled="pollForm.processing"
                    class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50 disabled:opacity-50"
                    @click="poll"
                >
                    {{ $t("einvoice.poll") }}
                </button>
                <button
                    v-if="canManage && props.submission.status === 'submitted'"
                    type="button"
                    :disabled="cancelForm.processing"
                    class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50 disabled:opacity-50"
                    @click="cancel"
                >
                    {{ $t("einvoice.cancel") }}
                </button>
                <button
                    v-if="canManage && props.submission.status === 'rejected'"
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

            <details class="rounded-xl border border-slate-200 bg-white px-4 py-3">
                <summary class="cursor-pointer text-base font-semibold">
                    {{ $t("einvoice.payload_details") }}
                </summary>
                <pre
                    class="mt-3 overflow-x-auto rounded-lg bg-slate-50 p-4 font-mono text-xs text-slate-700"
                    >{{ JSON.stringify(props.submission.payload, null, 2) }}</pre>
            </details>
        </div>
    </AppLayout>
</template>
