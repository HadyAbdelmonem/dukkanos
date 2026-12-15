<script setup lang="ts">
// The reusable Related Records panel
// (F5.10, E5.18/E5.19): the record itself
// plus its links, each permission-checked
// by its resolver. A link with no URL is
// shown with an explicit status — never
// with amounts it must not reveal.
interface LinkedRecordLink {
    type: string;
    id: number | string;
    label: string;
    number: string | null;
    status: string;
    url: string | null;
    amount: string | null;
}

interface LinkedRecordNode extends LinkedRecordLink {
    links: LinkedRecordLink[];
}

const props = defineProps<{
    records: LinkedRecordNode;
}>();
</script>

<template>
    <div class="rounded border p-4">
        <h2 class="text-lg font-bold">{{ $t("linked_records.title") }}</h2>
        <p class="mt-1 text-sm text-slate-500">
            {{ props.records.label }}
            <span v-if="props.records.number">({{ props.records.number }})</span>
            — {{ $t(`linked_records.status_${props.records.status}`) }}
        </p>

        <p v-if="props.records.links.length === 0" class="mt-3 text-sm text-slate-500">
            {{ $t("linked_records.no_links") }}
        </p>
        <ul v-else class="mt-3 flex flex-col gap-2">
            <li
                v-for="link in props.records.links"
                :key="`${link.type}-${link.id}`"
                class="text-sm"
            >
                <a v-if="link.url" :href="link.url" class="font-semibold text-cyan-700">
                    {{ link.label }}
                    <span v-if="link.number">({{ link.number }})</span>
                </a>
                <span v-if="link.url" class="text-slate-500">
                    — {{ $t(`linked_records.status_${link.status}`) }}
                </span>
                <span v-else class="font-semibold text-slate-500">
                    {{ link.label }}
                    <span v-if="link.number">({{ link.number }})</span>
                    — {{ $t(`linked_records.status_${link.status}`) }}
                </span>
                <span v-if="link.amount" class="text-slate-500"> — {{ link.amount }}</span>
            </li>
        </ul>
    </div>
</template>
