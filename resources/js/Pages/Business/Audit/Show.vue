<script setup lang="ts">
import AppLayout from "../../../Layouts/AppLayout.vue";
import AttributionBlock, { type AttributionEntry } from "../../../Components/AttributionBlock.vue";
import EmptyState from "../../../components/ui/EmptyState.vue";

// Audit event detail (F2.6). Read-only. Every value renders with
// text interpolation only — never v-html — so a change value
// containing markup is shown as literal text.
interface DiffRow {
    field: string;
    field_label: string;
    old: string;
    new: string;
    changed: boolean;
}

interface AuditLog {
    id: number;
    action: string;
    action_label: string;
    actor: { id: number; name: string; email: string } | null;
    entity_type: string | null;
    entity_label: string | null;
    entity_id: number | null;
    created_at: string;
    ip_address: string | null;
    user_agent: string | null;
    diff: DiffRow[];
}

const props = defineProps<{
    business: { id: number; name: string };
    log: AuditLog;
    timezone: string;
    documentAttribution?: AttributionEntry[];
    documentTimeline?: {
        id: number;
        action_label: string;
        actor: { id: number; name: string; email: string } | null;
        created_at: string;
    }[];
}>();
</script>

<template>
    <AppLayout>
        <div class="mx-auto flex w-full max-w-3xl flex-col gap-6">
            <div
                class="flex items-center justify-between rounded-xl border border-slate-200 bg-white px-4 py-3"
            >
                <h1 class="text-2xl font-bold">{{ $t("audit.detail_title") }}</h1>
                <a
                    :href="`/businesses/${props.business.id}/audit`"
                    class="shrink-0 rounded-lg border border-slate-300 px-3 py-1.5 text-sm font-medium text-slate-700 hover:bg-slate-50"
                >
                    {{ $t("audit.back") }}
                </a>
            </div>

            <div class="rounded-xl border border-slate-200 bg-white px-4 py-3">
                <dl class="grid grid-cols-2 gap-4 text-sm">
                    <div>
                        <dt class="font-medium text-slate-500">{{ $t("audit.action") }}</dt>
                        <dd class="mt-1 font-semibold">{{ props.log.action_label }}</dd>
                        <dd class="mt-1 text-xs text-slate-400">{{ props.log.action }}</dd>
                    </div>
                    <div>
                        <dt class="font-medium text-slate-500">{{ $t("audit.date") }}</dt>
                        <dd class="mt-1">
                            {{ $datetime(props.log.created_at) }} ({{ props.timezone }})
                        </dd>
                    </div>
                    <div>
                        <dt class="font-medium text-slate-500">{{ $t("audit.actor") }}</dt>
                        <dd class="mt-1">
                            {{
                                props.log.actor
                                    ? `${props.log.actor.name} (${props.log.actor.email})`
                                    : $t("audit.system")
                            }}
                        </dd>
                    </div>
                    <div>
                        <dt class="font-medium text-slate-500">{{ $t("audit.entity") }}</dt>
                        <dd class="mt-1">
                            <template v-if="props.log.entity_type">
                                {{ props.log.entity_label }} #{{ props.log.entity_id }}
                            </template>
                            <template v-else>—</template>
                        </dd>
                    </div>
                    <div>
                        <dt class="font-medium text-slate-500">{{ $t("audit.ip_address") }}</dt>
                        <dd class="mt-1">{{ props.log.ip_address ?? "—" }}</dd>
                    </div>
                    <div>
                        <dt class="font-medium text-slate-500">{{ $t("audit.user_agent") }}</dt>
                        <dd class="mt-1 break-words">{{ props.log.user_agent ?? "—" }}</dd>
                    </div>
                </dl>
            </div>

            <AttributionBlock :entries="props.documentAttribution ?? []" />

            <div
                v-if="props.documentTimeline && props.documentTimeline.length"
                class="rounded-xl border border-slate-200 bg-white px-4 py-3"
            >
                <h2 class="mb-2 text-sm font-bold text-slate-700">
                    {{ $t("audit.document_timeline") }}
                </h2>
                <ol class="flex flex-col gap-1 text-sm">
                    <li v-for="entry in props.documentTimeline" :key="entry.id">
                        <span class="font-medium">{{ entry.action_label }}</span>
                        · {{ entry.actor ? entry.actor.name : $t("audit.system") }} ·
                        {{ $datetime(entry.created_at) }}
                    </li>
                </ol>
            </div>

            <EmptyState v-if="props.log.diff.length === 0" :title="$t('audit.no_changes')" />

            <div v-else class="overflow-hidden rounded-xl border border-slate-200 bg-white">
                <table class="w-full text-sm">
                    <thead>
                        <tr class="border-b border-slate-200 bg-slate-50 text-start">
                            <th class="px-4 py-2 text-start font-medium text-slate-500">
                                {{ $t("audit.field") }}
                            </th>
                            <th class="px-4 py-2 text-start font-medium text-slate-500">
                                {{ $t("audit.old_value") }}
                            </th>
                            <th class="px-4 py-2 text-start font-medium text-slate-500">
                                {{ $t("audit.new_value") }}
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="row in props.log.diff"
                            :key="row.field"
                            class="border-b border-slate-100 last:border-0"
                            :class="row.changed ? 'bg-amber-50' : ''"
                        >
                            <td class="px-4 py-2 font-medium">{{ row.field_label }}</td>
                            <td class="px-4 py-2 text-slate-500">{{ row.old }}</td>
                            <td class="px-4 py-2">{{ row.new }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </AppLayout>
</template>
