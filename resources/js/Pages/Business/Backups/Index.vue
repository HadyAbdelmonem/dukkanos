<script setup lang="ts">
import { Link, useForm } from "@inertiajs/vue3";
import { trans } from "laravel-vue-i18n";
import AppLayout from "../../../Layouts/AppLayout.vue";
import EmptyState from "../../../components/ui/EmptyState.vue";
import FieldError from "../../../Components/FieldError.vue";

// The backup management center (F12.11): history, "Backup now",
// pause/resume, manual download, and the restore workflow.
// F12.12 adds the Google Drive card (gated — disabled until
// Google's written approval is recorded).
interface BackupPoint {
    id: number;
    intended_at: string;
    finished_at: string | null;
    status: string;
    retention_class: string;
    size_bytes: number | null;
    checksum: string | null;
    drive_file_id: string | null;
    drive_copied_at: string | null;
    failure_reason: string | null;
}

interface BackupRestore {
    id: number;
    backup_point_id: number;
    status: string;
    failure_reason: string | null;
    created_at: string | null;
}

interface DriveState {
    configEnabled: boolean;
    approvalRecorded: boolean;
    approvalRef: string | null;
    connected: boolean;
    folderName: string | null;
    quota: { limit: number | null; used: number } | null;
    lastCopiedAt: string | null;
    gateReason: string;
    canConnect: boolean;
    isOwner: boolean;
}

const props = defineProps<{
    business: { id: number; name: string };
    destination: string;
    enabled: boolean;
    pausedAt: string | null;
    retention: { hourly: number; daily: number; monthly: number };
    drive: DriveState;
    latestAt: string | null;
    gapMinutes: number | null;
    consecutiveFailures: number;
    locked: boolean;
    canManage: boolean;
    points: BackupPoint[];
    restores: BackupRestore[];
}>();

const runForm = useForm({});
const pauseForm = useForm({});
const resumeForm = useForm({});
const approvalForm = useForm({ approval_ref: props.drive.approvalRef ?? "" });
const disconnectForm = useForm({});
const testForm = useForm({});

function runBackup(): void {
    runForm.post(`/businesses/${props.business.id}/backups`);
}

function pause(): void {
    if (!confirm(trans("backups.pause_warning"))) {
        return;
    }

    pauseForm.post(`/businesses/${props.business.id}/backups/pause`);
}

function resume(): void {
    resumeForm.post(`/businesses/${props.business.id}/backups/resume`);
}

function recordApproval(): void {
    approvalForm.post(`/businesses/${props.business.id}/backups/drive/approval`);
}

function disconnectDrive(): void {
    if (!confirm(trans("backups.drive_disconnect"))) {
        return;
    }

    disconnectForm.post(`/businesses/${props.business.id}/backups/drive/disconnect`);
}

// Arabic status badges (Settings/rest Batch C): known statuses
// translate via backups.status_*; an unknown future status falls
// back to its raw value rather than a missing-key string.
const knownStatuses = [
    "pending",
    "running",
    "succeeded",
    "failed",
    "missed",
    "verifying",
    "restoring",
    "rolled_back",
];

function statusLabel(status: string): string {
    return knownStatuses.includes(status) ? trans(`backups.status_${status}`) : status;
}

function statusClass(status: string): string {
    const base = "rounded-full px-2 py-0.5 text-xs font-medium ";
    if (status === "succeeded") {
        return base + "bg-green-100 text-green-800";
    }
    if (status === "failed" || status === "missed" || status === "rolled_back") {
        return base + "bg-red-100 text-red-800";
    }
    return base + "bg-amber-100 text-amber-800";
}

function testDrive(): void {
    testForm.post(`/businesses/${props.business.id}/backups/drive/test`);
}
</script>

<template>
    <AppLayout>
        <div class="mx-auto flex w-full max-w-6xl flex-col gap-6">
            <div class="rounded-xl border border-slate-200 bg-white px-4 py-3">
                <h1 class="text-2xl font-bold">{{ $t("backups.title") }}</h1>
            </div>

            <div class="rounded-xl border border-slate-200 bg-white px-4 py-3 text-sm">
                <p class="text-slate-600">{{ $t("backups.destination") }}: {{ destination }}</p>
                <p v-if="locked" class="mt-1 text-slate-600">{{ $t("backups.locked") }}</p>
                <p v-if="!enabled" class="mt-1 text-slate-600">{{ $t("backups.paused") }}</p>
                <p v-if="latestAt" class="mt-1 text-slate-600">
                    {{ $t("backups.latest") }}: {{ $datetime(latestAt) }}
                </p>
                <p v-if="gapMinutes !== null" class="mt-1 text-slate-600">
                    {{ $t("backups.gap_minutes") }}: {{ gapMinutes }}
                </p>
                <p class="mt-1 text-slate-600">
                    {{ $t("backups.consecutive_failures") }}: {{ consecutiveFailures }}
                </p>
                <p class="mt-1 text-slate-600">
                    {{ $t("backups.retention") }}:
                    {{ $t("backups.retention_hourly", { count: String(retention.hourly) }) }}،
                    {{ $t("backups.retention_daily", { count: String(retention.daily) }) }}،
                    {{ $t("backups.retention_monthly", { count: String(retention.monthly) }) }}
                </p>
            </div>

            <div v-if="canManage" class="flex flex-wrap gap-2">
                <button
                    type="button"
                    :disabled="runForm.processing"
                    class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800 disabled:opacity-50"
                    @click="runBackup"
                >
                    {{ $t("backups.backup_now") }}
                </button>
                <button
                    v-if="enabled"
                    type="button"
                    :disabled="pauseForm.processing"
                    class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50 disabled:opacity-50"
                    @click="pause"
                >
                    {{ $t("backups.pause") }}
                </button>
                <button
                    v-else
                    type="button"
                    :disabled="resumeForm.processing"
                    class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50 disabled:opacity-50"
                    @click="resume"
                >
                    {{ $t("backups.resume") }}
                </button>
            </div>

            <section
                class="flex flex-col gap-3 rounded-xl border border-slate-200 bg-white px-4 py-3"
            >
                <h2 class="text-base font-semibold">{{ $t("backups.drive") }}</h2>
                <p class="text-sm text-slate-600">{{ $t(drive.gateReason) }}</p>
                <p
                    v-if="!drive.configEnabled && !drive.approvalRecorded"
                    class="text-sm text-slate-600"
                >
                    {{ $t("backups.drive_disabled") }}
                </p>
                <p v-if="drive.approvalRecorded" class="text-sm text-slate-600">
                    {{ $t("backups.drive_approval_label") }}: {{ drive.approvalRef }}
                </p>
                <p v-if="drive.connected" class="text-sm text-slate-600">
                    {{ $t("backups.drive_folder") }}: {{ drive.folderName }}
                </p>
                <p v-if="drive.quota !== null" class="text-sm text-slate-600">
                    {{ $t("backups.drive_quota") }}:
                    {{
                        $t("backups.drive_quota_used", {
                            used: String(drive.quota.used),
                            limit: String(drive.quota.limit ?? "—"),
                        })
                    }}
                </p>
                <p v-if="drive.lastCopiedAt" class="text-sm text-slate-600">
                    {{ $t("backups.drive_last_copy") }}: {{ drive.lastCopiedAt }}
                </p>
                <p v-else-if="drive.connected" class="text-sm text-slate-600">
                    {{ $t("backups.drive_never_copied") }}
                </p>

                <div v-if="canManage && drive.isOwner" class="flex flex-col gap-3">
                    <form
                        v-if="drive.configEnabled && !drive.approvalRecorded"
                        class="flex flex-col gap-4"
                        @submit.prevent="recordApproval"
                    >
                        <div>
                            <label
                                for="approval_ref"
                                class="block text-sm font-medium text-slate-700"
                            >
                                {{ $t("backups.drive_approval_label") }}
                            </label>
                            <input
                                id="approval_ref"
                                v-model="approvalForm.approval_ref"
                                type="text"
                                class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                            />
                            <FieldError :message="approvalForm.errors.approval_ref" />
                            <p class="mt-1 text-sm text-slate-500">
                                {{ $t("backups.drive_approval_hint") }}
                            </p>
                        </div>
                        <button
                            type="submit"
                            :disabled="approvalForm.processing"
                            class="self-start rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800 disabled:opacity-50"
                        >
                            {{ $t("backups.drive_approval_recorded") }}
                        </button>
                    </form>
                    <div class="flex flex-wrap gap-2">
                        <a
                            v-if="drive.canConnect && !drive.connected"
                            :href="`/businesses/${business.id}/backups/drive/connect`"
                            class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50"
                        >
                            {{ $t("backups.drive_connect") }}
                        </a>
                        <button
                            v-if="drive.connected"
                            type="button"
                            :disabled="testForm.processing"
                            class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50 disabled:opacity-50"
                            @click="testDrive"
                        >
                            {{ $t("backups.drive_test") }}
                        </button>
                        <button
                            v-if="drive.connected"
                            type="button"
                            :disabled="disconnectForm.processing"
                            class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50 disabled:opacity-50"
                            @click="disconnectDrive"
                        >
                            {{ $t("backups.drive_disconnect") }}
                        </button>
                    </div>
                </div>
            </section>

            <h2 class="text-base font-semibold">{{ $t("backups.title") }}</h2>
            <EmptyState v-if="points.length === 0" :title="$t('backups.no_points')" />
            <div v-else class="overflow-x-auto rounded-xl border border-slate-200 bg-white">
                <table class="w-full text-sm">
                    <thead>
                        <tr class="border-b border-slate-200 bg-slate-50 text-start">
                            <th class="px-4 py-2 text-start font-medium text-slate-500">
                                {{ $t("backups.intended_at") }}
                            </th>
                            <th class="px-4 py-2 text-start font-medium text-slate-500">
                                {{ $t("backups.status") }}
                            </th>
                            <th class="px-4 py-2 text-start font-medium text-slate-500">
                                {{ $t("backups.size") }}
                            </th>
                            <th class="px-4 py-2 text-start font-medium text-slate-500">
                                {{ $t("backups.checksum") }}
                            </th>
                            <th class="px-4 py-2 text-start font-medium text-slate-500">
                                {{ $t("backups.drive") }}
                            </th>
                            <th class="px-4 py-2 text-start font-medium text-slate-500">
                                {{ $t("backups.failure_reason") }}
                            </th>
                            <th class="px-4 py-2 text-start font-medium text-slate-500"></th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="point in points"
                            :key="point.id"
                            class="border-b border-slate-100 last:border-0"
                        >
                            <td class="px-4 py-2 whitespace-nowrap text-slate-500">
                                {{ $datetime(point.intended_at) }}
                            </td>
                            <td class="px-4 py-2">
                                <span :class="statusClass(point.status)">{{
                                    statusLabel(point.status)
                                }}</span>
                            </td>
                            <td class="px-4 py-2">{{ point.size_bytes ?? "—" }}</td>
                            <td class="px-4 py-2">
                                {{ point.checksum ? point.checksum.slice(0, 12) : "—" }}
                            </td>
                            <td class="px-4 py-2">
                                {{ point.drive_file_id ? $t("backups.drive_copied") : "—" }}
                            </td>
                            <td class="px-4 py-2">{{ point.failure_reason ?? "—" }}</td>
                            <td class="px-4 py-2">
                                <div class="flex items-center gap-2">
                                    <a
                                        v-if="point.status === 'succeeded'"
                                        :href="`/businesses/${business.id}/backups/${point.id}/download`"
                                        class="rounded-lg border border-slate-300 px-3 py-1.5 text-sm font-medium text-slate-700 hover:bg-slate-50"
                                    >
                                        {{ $t("backups.download") }}
                                    </a>
                                    <Link
                                        v-if="point.status === 'succeeded' && canManage"
                                        :href="`/businesses/${business.id}/backups/${point.id}/restore`"
                                        class="rounded-lg border border-slate-300 px-3 py-1.5 text-sm font-medium text-slate-700 hover:bg-slate-50"
                                    >
                                        {{ $t("backups.restore") }}
                                    </Link>
                                </div>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <h2 class="text-base font-semibold">{{ $t("backups.restores") }}</h2>
            <EmptyState v-if="restores.length === 0" :title="$t('backups.no_restores')" />
            <ul v-else class="flex flex-col gap-3">
                <li
                    v-for="restore in restores"
                    :key="restore.id"
                    class="rounded-xl border border-slate-200 bg-white px-4 py-3 text-sm"
                >
                    {{ $datetime(restore.created_at) }} —
                    <span :class="statusClass(restore.status)">{{
                        statusLabel(restore.status)
                    }}</span>
                    <span v-if="restore.failure_reason">({{ restore.failure_reason }})</span>
                </li>
            </ul>
        </div>
    </AppLayout>
</template>
