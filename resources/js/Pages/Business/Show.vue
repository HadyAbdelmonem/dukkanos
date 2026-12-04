<script setup lang="ts">
import { router } from "@inertiajs/vue3";
import { ref } from "vue";
import AppLayout from "../../Layouts/AppLayout.vue";
import ConfirmDialog from "../../components/ui/ConfirmDialog.vue";
import EmptyState from "../../components/ui/EmptyState.vue";

// Business detail (F2.3): identity, settings summary, branches with
// their settings and archive actions behind confirmations.
interface BusinessSettings {
    currency: string;
    timezone: string;
    fiscal_year_start: string;
    negative_stock_allowed: boolean;
    return_policy: string;
    shortage_policy: string;
    rounding_mode: string;
    approval_threshold_amount: string | null;
}

interface BranchSetting {
    setting_key: string;
    setting_value: string | null;
}

interface BranchRow {
    id: number;
    name_ar: string;
    name_en: string;
    status: string;
    effective_timezone: string;
    settings: BranchSetting[];
}

interface BusinessRow {
    id: number;
    name: string;
    activity_preset: string;
    base_currency: string;
    timezone: string;
    status: string;
    is_sandbox: boolean;
}

const props = defineProps<{
    business: BusinessRow;
    settings: BusinessSettings | null;
    branches: BranchRow[];
}>();

const archiveBusiness = ref(false);
const archiveBranchId = ref<number | null>(null);

function confirmArchiveBusiness(): void {
    router.post(`/businesses/${props.business.id}/archive`, {}, { preserveScroll: true });
    archiveBusiness.value = false;
}

function confirmArchiveBranch(): void {
    if (archiveBranchId.value === null) {
        return;
    }
    router.post(
        `/businesses/${props.business.id}/branches/${archiveBranchId.value}/archive`,
        {},
        { preserveScroll: true },
    );
    archiveBranchId.value = null;
}

function seedDemo(): void {
    router.post(`/businesses/${props.business.id}/demo-data`, {}, { preserveScroll: true });
}
</script>

<template>
    <AppLayout>
        <div class="mx-auto flex max-w-3xl flex-col gap-8">
            <div class="flex items-start justify-between gap-4">
                <div>
                    <h1 class="text-2xl font-bold">{{ props.business.name }}</h1>
                    <p class="mt-1 text-sm text-slate-500">
                        {{ $t(`business.activity_${props.business.activity_preset}`) }} ·
                        {{ props.business.base_currency }} · {{ props.business.timezone }} ·
                        {{
                            props.business.status === "active"
                                ? $t("business.status_active")
                                : $t("business.status_archived")
                        }}
                    </p>
                </div>
                <div class="flex shrink-0 gap-2">
                    <a
                        :href="`/businesses/${props.business.id}/setup`"
                        class="rounded-lg border border-slate-300 px-3 py-1.5 text-sm font-medium text-slate-700 hover:bg-slate-50"
                    >
                        {{ $t("onboarding.setup_title") }}
                    </a>
                    <a
                        :href="`/businesses/${props.business.id}/privacy`"
                        class="rounded-lg border border-slate-300 px-3 py-1.5 text-sm font-medium text-slate-700 hover:bg-slate-50"
                    >
                        {{ $t("privacy.title") }}
                    </a>
                    <button
                        v-if="props.business.is_sandbox"
                        type="button"
                        class="rounded-lg border border-amber-300 bg-amber-50 px-3 py-1.5 text-sm font-medium text-amber-800 hover:bg-amber-100"
                        @click="seedDemo"
                    >
                        {{ $t("onboarding.seed_demo") }}
                    </button>
                    <a
                        :href="`/businesses/${props.business.id}/members`"
                        class="rounded-lg border border-slate-300 px-3 py-1.5 text-sm font-medium text-slate-700 hover:bg-slate-50"
                    >
                        {{ $t("members.members") }}
                    </a>
                    <a
                        :href="`/businesses/${props.business.id}/roles`"
                        class="rounded-lg border border-slate-300 px-3 py-1.5 text-sm font-medium text-slate-700 hover:bg-slate-50"
                    >
                        {{ $t("roles.roles") }}
                    </a>
                    <a
                        :href="`/businesses/${props.business.id}/audit`"
                        class="rounded-lg border border-slate-300 px-3 py-1.5 text-sm font-medium text-slate-700 hover:bg-slate-50"
                    >
                        {{ $t("audit.title") }}
                    </a>
                    <a
                        :href="`/businesses/${props.business.id}/attachments`"
                        class="rounded-lg border border-slate-300 px-3 py-1.5 text-sm font-medium text-slate-700 hover:bg-slate-50"
                    >
                        {{ $t("attachments.title") }}
                    </a>
                    <a
                        :href="`/businesses/${props.business.id}/cash-accounts`"
                        class="rounded-lg border border-slate-300 px-3 py-1.5 text-sm font-medium text-slate-700 hover:bg-slate-50"
                    >
                        {{ $t("cash_accounts.title") }}
                    </a>
                    <a
                        :href="`/businesses/${props.business.id}/approval-rules`"
                        class="rounded-lg border border-slate-300 px-3 py-1.5 text-sm font-medium text-slate-700 hover:bg-slate-50"
                    >
                        {{ $t("approval.title") }}
                    </a>
                    <a
                        :href="`/businesses/${props.business.id}/products`"
                        class="rounded-lg border border-slate-300 px-3 py-1.5 text-sm font-medium text-slate-700 hover:bg-slate-50"
                    >
                        {{ $t("catalog.products") }}
                    </a>
                    <a
                        :href="`/businesses/${props.business.id}/categories`"
                        class="rounded-lg border border-slate-300 px-3 py-1.5 text-sm font-medium text-slate-700 hover:bg-slate-50"
                    >
                        {{ $t("catalog.categories") }}
                    </a>
                    <a
                        :href="`/businesses/${props.business.id}/brands`"
                        class="rounded-lg border border-slate-300 px-3 py-1.5 text-sm font-medium text-slate-700 hover:bg-slate-50"
                    >
                        {{ $t("catalog.brands") }}
                    </a>
                    <a
                        :href="`/businesses/${props.business.id}/units`"
                        class="rounded-lg border border-slate-300 px-3 py-1.5 text-sm font-medium text-slate-700 hover:bg-slate-50"
                    >
                        {{ $t("units.title") }}
                    </a>
                    <a
                        :href="`/businesses/${props.business.id}/price-lists`"
                        class="rounded-lg border border-slate-300 px-3 py-1.5 text-sm font-medium text-slate-700 hover:bg-slate-50"
                    >
                        {{ $t("pricing.title") }}
                    </a>
                    <a
                        :href="`/businesses/${props.business.id}/bulk-prices`"
                        class="rounded-lg border border-slate-300 px-3 py-1.5 text-sm font-medium text-slate-700 hover:bg-slate-50"
                    >
                        {{ $t("pricing.bulk_title") }}
                    </a>
                    <a
                        :href="`/businesses/${props.business.id}/search`"
                        class="rounded-lg border border-slate-300 px-3 py-1.5 text-sm font-medium text-slate-700 hover:bg-slate-50"
                    >
                        {{ $t("search.title") }}
                    </a>
                    <a
                        :href="`/businesses/${props.business.id}/edit`"
                        class="rounded-lg border border-slate-300 px-3 py-1.5 text-sm font-medium text-slate-700 hover:bg-slate-50"
                    >
                        {{ $t("business.edit") }}
                    </a>
                    <button
                        v-if="props.business.status === 'active'"
                        type="button"
                        class="rounded-lg border border-red-300 px-3 py-1.5 text-sm font-medium text-red-700 hover:bg-red-50"
                        @click="archiveBusiness = true"
                    >
                        {{ $t("business.archive") }}
                    </button>
                </div>
            </div>

            <section>
                <div class="flex items-center justify-between">
                    <h2 class="text-xl font-bold">{{ $t("business.settings") }}</h2>
                    <a
                        :href="`/businesses/${props.business.id}/settings/edit`"
                        class="rounded-lg border border-slate-300 px-3 py-1.5 text-sm font-medium text-slate-700 hover:bg-slate-50"
                    >
                        {{ $t("business.edit_settings") }}
                    </a>
                </div>
                <dl
                    v-if="props.settings"
                    class="mt-4 grid grid-cols-2 gap-x-6 gap-y-3 rounded-xl border border-slate-200 bg-white px-4 py-3 text-sm"
                >
                    <div>
                        <dt class="text-slate-500">{{ $t("business.currency") }}</dt>
                        <dd class="font-medium">{{ props.settings.currency }}</dd>
                    </div>
                    <div>
                        <dt class="text-slate-500">{{ $t("business.timezone") }}</dt>
                        <dd class="font-medium">{{ props.settings.timezone }}</dd>
                    </div>
                    <div>
                        <dt class="text-slate-500">{{ $t("business.fiscal_year_start") }}</dt>
                        <dd class="font-medium">{{ props.settings.fiscal_year_start }}</dd>
                    </div>
                    <div>
                        <dt class="text-slate-500">{{ $t("business.negative_stock_allowed") }}</dt>
                        <dd class="font-medium">
                            {{ props.settings.negative_stock_allowed ? "✓" : "—" }}
                        </dd>
                    </div>
                    <div>
                        <dt class="text-slate-500">{{ $t("business.return_policy") }}</dt>
                        <dd class="font-medium">
                            {{ $t(`business.return_${props.settings.return_policy}`) }}
                        </dd>
                    </div>
                    <div>
                        <dt class="text-slate-500">{{ $t("business.shortage_policy") }}</dt>
                        <dd class="font-medium">
                            {{ $t(`business.shortage_${props.settings.shortage_policy}`) }}
                        </dd>
                    </div>
                    <div>
                        <dt class="text-slate-500">{{ $t("business.rounding_mode") }}</dt>
                        <dd class="font-medium">
                            {{ $t(`business.rounding_${props.settings.rounding_mode}`) }}
                        </dd>
                    </div>
                    <div>
                        <dt class="text-slate-500">
                            {{ $t("business.approval_threshold_amount") }}
                        </dt>
                        <dd class="font-medium">
                            {{ props.settings.approval_threshold_amount ?? $t("business.not_set") }}
                        </dd>
                    </div>
                </dl>
            </section>

            <section>
                <div class="flex items-center justify-between">
                    <h2 class="text-xl font-bold">{{ $t("business.branches") }}</h2>
                    <a
                        :href="`/businesses/${props.business.id}/branches/create`"
                        class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800"
                    >
                        {{ $t("business.create_branch") }}
                    </a>
                </div>

                <EmptyState
                    v-if="props.branches.length === 0"
                    :title="$t('business.no_branches')"
                    message=""
                    class="mt-4"
                />

                <ul v-else class="mt-4 flex flex-col gap-3">
                    <li
                        v-for="branch in props.branches"
                        :key="branch.id"
                        class="rounded-xl border border-slate-200 bg-white px-4 py-3"
                    >
                        <div class="flex items-center justify-between gap-4">
                            <div>
                                <a
                                    :href="`/businesses/${props.business.id}/branches/${branch.id}`"
                                    class="text-base font-semibold text-slate-900 hover:underline"
                                >
                                    {{ branch.name_ar }} · {{ branch.name_en }}
                                </a>
                                <p class="mt-0.5 text-sm text-slate-500">
                                    {{ branch.effective_timezone }} ·
                                    {{
                                        branch.status === "active"
                                            ? $t("business.status_active")
                                            : $t("business.status_archived")
                                    }}
                                </p>
                            </div>
                            <div class="flex shrink-0 items-center gap-2">
                                <a
                                    :href="`/businesses/${props.business.id}/branches/${branch.id}/edit`"
                                    class="rounded-lg border border-slate-300 px-3 py-1.5 text-sm font-medium text-slate-700 hover:bg-slate-50"
                                >
                                    {{ $t("business.edit") }}
                                </a>
                                <button
                                    v-if="branch.status === 'active'"
                                    type="button"
                                    class="rounded-lg border border-red-300 px-3 py-1.5 text-sm font-medium text-red-700 hover:bg-red-50"
                                    @click="archiveBranchId = branch.id"
                                >
                                    {{ $t("business.archive") }}
                                </button>
                            </div>
                        </div>
                        <p v-if="branch.settings.length > 0" class="mt-2 text-sm text-slate-600">
                            <span
                                v-for="setting in branch.settings"
                                :key="setting.setting_key"
                                class="me-3"
                            >
                                {{ setting.setting_key }}: {{ setting.setting_value ?? "—" }}
                            </span>
                        </p>
                    </li>
                </ul>
            </section>

            <a href="/businesses" class="text-sm font-medium text-slate-700 hover:underline">
                {{ $t("business.back_to_businesses") }}
            </a>
        </div>

        <ConfirmDialog
            :open="archiveBusiness"
            :title="$t('business.archive')"
            :message="$t('business.archive_confirm')"
            :confirm-label="$t('business.archive')"
            @confirm="confirmArchiveBusiness"
            @cancel="archiveBusiness = false"
        />
        <ConfirmDialog
            :open="archiveBranchId !== null"
            :title="$t('business.archive')"
            :message="$t('business.archive_branch_confirm')"
            :confirm-label="$t('business.archive')"
            @confirm="confirmArchiveBranch"
            @cancel="archiveBranchId = null"
        />
    </AppLayout>
</template>
