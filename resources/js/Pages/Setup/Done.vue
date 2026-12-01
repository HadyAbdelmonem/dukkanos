<script setup lang="ts">
import AppLayout from "../../Layouts/AppLayout.vue";

// Wizard summary (F2.8): what the wizard created, read back from
// the database.
const props = defineProps<{
    business: { id: number; name: string; activity_preset: string };
    settings: {
        currency: string;
        timezone: string;
        fiscal_year_start: string;
        first_warehouse_name: string | null;
        first_cashbox_name: string | null;
    };
    branch: { name_ar: string; name_en: string };
}>();
</script>

<template>
    <AppLayout>
        <div class="mx-auto flex max-w-xl flex-col gap-6">
            <div>
                <h1 class="text-2xl font-bold">{{ $t("setup.done_title") }}</h1>
                <p class="mt-1 text-sm text-slate-500">{{ $t("setup.done_hint") }}</p>
            </div>

            <div class="rounded-xl border border-slate-200 bg-white px-4 py-3">
                <dl class="flex flex-col gap-2 text-sm">
                    <div class="flex justify-between gap-4">
                        <dt class="text-slate-500">{{ $t("setup.name") }}</dt>
                        <dd class="font-medium">{{ props.business.name }}</dd>
                    </div>
                    <div class="flex justify-between gap-4">
                        <dt class="text-slate-500">{{ $t("setup.activity_preset") }}</dt>
                        <dd class="font-medium">
                            {{ $t(`setup.activity_presets.${props.business.activity_preset}`) }}
                        </dd>
                    </div>
                    <div class="flex justify-between gap-4">
                        <dt class="text-slate-500">{{ $t("setup.currency") }}</dt>
                        <dd class="font-medium">{{ props.settings.currency }}</dd>
                    </div>
                    <div class="flex justify-between gap-4">
                        <dt class="text-slate-500">{{ $t("setup.timezone") }}</dt>
                        <dd class="font-medium">{{ props.settings.timezone }}</dd>
                    </div>
                    <div class="flex justify-between gap-4">
                        <dt class="text-slate-500">{{ $t("setup.fiscal_year_start") }}</dt>
                        <dd class="font-medium">{{ props.settings.fiscal_year_start }}</dd>
                    </div>
                    <div class="flex justify-between gap-4">
                        <dt class="text-slate-500">{{ $t("setup.branch") }}</dt>
                        <dd class="font-medium">
                            {{ props.branch.name_ar }} ({{ props.branch.name_en }})
                        </dd>
                    </div>
                    <div class="flex justify-between gap-4">
                        <dt class="text-slate-500">{{ $t("setup.warehouse") }}</dt>
                        <dd class="font-medium">
                            {{ props.settings.first_warehouse_name ?? "—" }}
                        </dd>
                    </div>
                    <div class="flex justify-between gap-4">
                        <dt class="text-slate-500">{{ $t("setup.cashbox") }}</dt>
                        <dd class="font-medium">
                            {{ props.settings.first_cashbox_name ?? "—" }}
                        </dd>
                    </div>
                </dl>
            </div>

            <div>
                <a
                    :href="`/businesses/${props.business.id}`"
                    class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800"
                >
                    {{ $t("setup.go_to_business") }}
                </a>
            </div>
        </div>
    </AppLayout>
</template>
