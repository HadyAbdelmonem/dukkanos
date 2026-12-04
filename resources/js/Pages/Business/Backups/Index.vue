<script setup lang="ts">
import { Link, useForm } from "@inertiajs/vue3";
import { trans } from "laravel-vue-i18n";
import AppLayout from "../../../Layouts/AppLayout.vue";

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

function testDrive(): void {
    testForm.post(`/businesses/${props.business.id}/backups/drive/test`);
}
</script>

<template>
    <AppLayout>
        <h1>{{ $t("backups.title") }}</h1>
        <p>{{ $t("backups.destination") }}: {{ destination }}</p>
        <p v-if="locked">{{ $t("backups.locked") }}</p>
        <p v-if="!enabled">{{ $t("backups.paused") }}</p>
        <p v-if="latestAt">{{ $t("backups.latest") }}: {{ latestAt }}</p>
        <p v-if="gapMinutes !== null">{{ $t("backups.gap_minutes") }}: {{ gapMinutes }}</p>
        <p>{{ $t("backups.consecutive_failures") }}: {{ consecutiveFailures }}</p>
        <p>
            {{ $t("backups.retention") }}:
            {{ $t("backups.retention_hourly", { count: String(retention.hourly) }) }}،
            {{ $t("backups.retention_daily", { count: String(retention.daily) }) }}،
            {{ $t("backups.retention_monthly", { count: String(retention.monthly) }) }}
        </p>

        <div v-if="canManage">
            <button type="button" :disabled="runForm.processing" @click="runBackup">
                {{ $t("backups.backup_now") }}
            </button>
            <button v-if="enabled" type="button" :disabled="pauseForm.processing" @click="pause">
                {{ $t("backups.pause") }}
            </button>
            <button v-else type="button" :disabled="resumeForm.processing" @click="resume">
                {{ $t("backups.resume") }}
            </button>
        </div>

        <h2>{{ $t("backups.drive") }}</h2>
        <p>{{ $t(drive.gateReason) }}</p>
        <p v-if="!drive.configEnabled && !drive.approvalRecorded">
            {{ $t("backups.drive_disabled") }}
        </p>
        <p v-if="drive.approvalRecorded">
            {{ $t("backups.drive_approval_label") }}: {{ drive.approvalRef }}
        </p>
        <p v-if="drive.connected">{{ $t("backups.drive_folder") }}: {{ drive.folderName }}</p>
        <p v-if="drive.quota !== null">
            {{ $t("backups.drive_quota") }}:
            {{
                $t("backups.drive_quota_used", {
                    used: String(drive.quota.used),
                    limit: String(drive.quota.limit ?? "—"),
                })
            }}
        </p>
        <p v-if="drive.lastCopiedAt">
            {{ $t("backups.drive_last_copy") }}: {{ drive.lastCopiedAt }}
        </p>
        <p v-else-if="drive.connected">{{ $t("backups.drive_never_copied") }}</p>

        <div v-if="canManage && drive.isOwner">
            <form
                v-if="drive.configEnabled && !drive.approvalRecorded"
                @submit.prevent="recordApproval"
            >
                <label>
                    {{ $t("backups.drive_approval_label") }}
                    <input v-model="approvalForm.approval_ref" type="text" />
                </label>
                <p>{{ $t("backups.drive_approval_hint") }}</p>
                <button type="submit" :disabled="approvalForm.processing">
                    {{ $t("backups.drive_approval_recorded") }}
                </button>
            </form>
            <a
                v-if="drive.canConnect && !drive.connected"
                :href="`/businesses/${business.id}/backups/drive/connect`"
            >
                {{ $t("backups.drive_connect") }}
            </a>
            <button
                v-if="drive.connected"
                type="button"
                :disabled="testForm.processing"
                @click="testDrive"
            >
                {{ $t("backups.drive_test") }}
            </button>
            <button
                v-if="drive.connected"
                type="button"
                :disabled="disconnectForm.processing"
                @click="disconnectDrive"
            >
                {{ $t("backups.drive_disconnect") }}
            </button>
        </div>

        <h2>{{ $t("backups.title") }}</h2>
        <table>
            <thead>
                <tr>
                    <th>{{ $t("backups.intended_at") }}</th>
                    <th>{{ $t("backups.status") }}</th>
                    <th>{{ $t("backups.size") }}</th>
                    <th>{{ $t("backups.checksum") }}</th>
                    <th>{{ $t("backups.drive") }}</th>
                    <th>{{ $t("backups.failure_reason") }}</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                <tr v-for="point in points" :key="point.id">
                    <td>{{ point.intended_at }}</td>
                    <td>{{ point.status }}</td>
                    <td>{{ point.size_bytes ?? "—" }}</td>
                    <td>{{ point.checksum ? point.checksum.slice(0, 12) : "—" }}</td>
                    <td>{{ point.drive_file_id ? $t("backups.drive_copied") : "—" }}</td>
                    <td>{{ point.failure_reason ?? "—" }}</td>
                    <td>
                        <a
                            v-if="point.status === 'succeeded'"
                            :href="`/businesses/${business.id}/backups/${point.id}/download`"
                        >
                            {{ $t("backups.download") }}
                        </a>
                        <Link
                            v-if="point.status === 'succeeded' && canManage"
                            :href="`/businesses/${business.id}/backups/${point.id}/restore`"
                        >
                            {{ $t("backups.restore") }}
                        </Link>
                    </td>
                </tr>
            </tbody>
        </table>

        <h2>{{ $t("backups.restores") }}</h2>
        <ul>
            <li v-for="restore in restores" :key="restore.id">
                {{ restore.created_at }} — {{ restore.status }}
                <span v-if="restore.failure_reason">({{ restore.failure_reason }})</span>
            </li>
        </ul>
    </AppLayout>
</template>
