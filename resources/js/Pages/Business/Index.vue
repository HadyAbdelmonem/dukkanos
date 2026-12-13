<script setup lang="ts">
import { router, usePage } from "@inertiajs/vue3";
import { computed, ref } from "vue";
import AppLayout from "../../Layouts/AppLayout.vue";
import ConfirmDialog from "../../components/ui/ConfirmDialog.vue";
import EmptyState from "../../components/ui/EmptyState.vue";

// Business list (F2.3): the owner's businesses, with archive behind a
// confirmation dialog. Business creation is platform-owner only
// (Phase 17, F17.9): shop users see no create/setup entry, and the
// endpoints refuse them with 403 regardless.
interface BusinessRow {
    id: number;
    name: string;
    activity_preset: string;
    base_currency: string;
    timezone: string;
    status: string;
    is_sandbox: boolean;
    subdomain: string | null;
    shop_address: string | null;
}

const props = defineProps<{
    businesses: BusinessRow[];
}>();

const page = usePage<{
    auth?: { user?: { is_platform_owner?: boolean } | null };
    [key: string]: unknown;
}>();
const isPlatformOwner = computed(() => page.props.auth?.user?.is_platform_owner === true);

const archiveId = ref<number | null>(null);

function askArchive(id: number): void {
    archiveId.value = id;
}

function unarchive(id: number): void {
    router.post(`/businesses/${id}/unarchive`, {}, { preserveScroll: true });
}

function confirmArchive(): void {
    if (archiveId.value === null) {
        return;
    }
    router.post(`/businesses/${archiveId.value}/archive`, {}, { preserveScroll: true });
    archiveId.value = null;
}
</script>

<template>
    <AppLayout>
        <div class="mx-auto flex w-full max-w-3xl flex-col gap-6">
            <div
                class="flex items-center justify-between rounded-xl border border-slate-200 bg-white px-4 py-3"
            >
                <h1 class="text-2xl font-bold">{{ $t("business.my_businesses") }}</h1>
                <div v-if="isPlatformOwner" class="flex items-center gap-2">
                    <a
                        href="/platform"
                        class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50"
                    >
                        {{ $t("platform.console") }}
                    </a>
                    <a
                        href="/businesses/create"
                        class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800"
                    >
                        {{ $t("business.create_business") }}
                    </a>
                </div>
            </div>

            <EmptyState
                v-if="props.businesses.length === 0"
                :title="$t('business.no_businesses')"
                :message="$t('business.no_businesses_hint')"
            >
                <template v-if="isPlatformOwner" #action>
                    <a
                        href="/setup"
                        class="inline-block rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800"
                    >
                        {{ $t("setup.title") }}
                    </a>
                </template>
            </EmptyState>

            <ul v-else class="flex flex-col gap-3">
                <li
                    v-for="business in props.businesses"
                    :key="business.id"
                    class="flex items-center justify-between gap-4 rounded-xl border border-slate-200 bg-white px-4 py-3"
                >
                    <div>
                        <a
                            :href="business.shop_address ?? `/businesses/${business.id}`"
                            class="text-base font-semibold text-slate-900 hover:underline"
                        >
                            {{ business.name }}
                        </a>
                        <span
                            v-if="business.is_sandbox"
                            class="ms-2 rounded-full bg-amber-100 px-2 py-0.5 text-xs font-semibold text-amber-800"
                        >
                            {{ $t("onboarding.sandbox_badge") }}
                        </span>
                        <p class="mt-0.5 text-sm text-slate-500">
                            {{ $t(`business.activity_${business.activity_preset}`) }} ·
                            {{ business.base_currency }} · {{ business.timezone }} ·
                            {{ $t(`business.status_${business.status}`) }}
                        </p>
                        <p v-if="business.shop_address" class="mt-0.5 text-sm text-slate-500">
                            {{ $t("platform.shop_address") }}:
                            <span dir="ltr">{{ business.shop_address }}</span>
                        </p>
                    </div>
                    <div class="flex shrink-0 items-center gap-2">
                        <a
                            :href="`/businesses/${business.id}/edit`"
                            class="rounded-lg border border-slate-300 px-3 py-1.5 text-sm font-medium text-slate-700 hover:bg-slate-50"
                        >
                            {{ $t("business.edit") }}
                        </a>
                        <button
                            v-if="business.status === 'active'"
                            type="button"
                            class="rounded-lg border border-red-300 px-3 py-1.5 text-sm font-medium text-red-700 hover:bg-red-50"
                            @click="askArchive(business.id)"
                        >
                            {{ $t("business.archive") }}
                        </button>
                        <button
                            v-else-if="business.status === 'archived'"
                            type="button"
                            class="rounded-lg border border-emerald-300 px-3 py-1.5 text-sm font-medium text-emerald-700 hover:bg-emerald-50"
                            @click="unarchive(business.id)"
                        >
                            {{ $t("business.unarchive") }}
                        </button>
                    </div>
                </li>
            </ul>
        </div>

        <ConfirmDialog
            :open="archiveId !== null"
            :title="$t('business.archive')"
            :message="$t('business.archive_confirm')"
            :confirm-label="$t('business.archive')"
            @confirm="confirmArchive"
            @cancel="archiveId = null"
        />
    </AppLayout>
</template>
