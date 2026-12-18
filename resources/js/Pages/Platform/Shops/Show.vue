<script setup lang="ts">
import { router, useForm } from "@inertiajs/vue3";
import { trans } from "laravel-vue-i18n";
import PlatformLayout from "../../../Layouts/PlatformLayout.vue";

// Shop detail (Phase 17, F17.3–F17.5): metadata, members, last
// activity, suspend/activate. The one-time credentials block
// appears only right after creation (pulled from the session).
interface Shop {
    id: number;
    name: string;
    subdomain: string | null;
    shop_address: string | null;
    status: string;
    activity_preset: string;
    is_sandbox: boolean;
    owner_name: string | null;
    owner_email: string | null;
    member_count: number;
    created_at: string | null;
    suspended_at: string | null;
    suspended_reason: string | null;
    last_activity_at: string | null;
}

interface Member {
    id: number;
    user_id: number;
    name: string | null;
    email: string | null;
    status: string;
    roles: { name: string; template: string }[];
    joined_at: string | null;
    last_activity_at: string | null;
}

interface ActivityRow {
    id: number;
    action: string;
    action_label: string;
    actor_name: string | null;
    actor_email: string | null;
    business_name: string | null;
    auditable_type: string | null;
    auditable_id: number | null;
    changed_fields: string[];
    created_at: string | null;
}

interface SetupStep {
    key: string;
    done: boolean;
    detail: string | null;
    href: string | null;
}

interface ShopPlan {
    plan_id: number | null;
    name: string | null;
    max_branches: number | null;
    max_employees: number | null;
    monthly_price: string | null;
    employees_used: number;
    branches_used: number;
}

interface PlanOption {
    id: number;
    name: string;
    max_branches: number | null;
    max_employees: number | null;
    monthly_price: string | null;
    is_active: boolean;
}

interface PendingInvitation {
    id: number;
    name: string | null;
    email: string;
    role_name: string | null;
    role_template: string | null;
    state: string;
    expires_at: string;
    invited_by: string | null;
    mail_status: string | null;
}

const props = defineProps<{
    shop: Shop;
    plan: ShopPlan;
    planOptions: PlanOption[];
    members: Member[];
    setupSteps: SetupStep[];
    pendingInvitations: PendingInvitation[];
    activity: ActivityRow[];
    slugRedirects: { old_slug: string; expires_at: string }[];
    credentials: {
        shop_name: string;
        subdomain: string | null;
        owner_name: string;
        owner_email: string;
        temporary_password: string | null;
    } | null;
}>();

const suspendForm = useForm({ reason: "" });
const planForm = useForm({ plan_id: props.plan.plan_id ?? "" });

function savePlan(): void {
    planForm.post(`/platform/shops/${props.shop.id}/plan`, { preserveScroll: true });
}

// "باقة الفروع · 15 موظف · 900.00 شهريًا" — numbers only, the words
// come from the translation files.
function planOptionLabel(option: PlanOption): string {
    const parts: string[] = [option.name];
    parts.push(
        option.max_employees === null
            ? trans("plans.unlimited")
            : `${trans("plans.max_employees")}: ${option.max_employees}`,
    );
    if (option.monthly_price !== null) {
        parts.push(`${option.monthly_price} ${trans("plans.per_month")}`);
    }
    return parts.join(" · ");
}
const renameForm = useForm({ subdomain: props.shop.subdomain ?? "" });

function renameSubdomain(): void {
    renameForm.post(`/platform/shops/${props.shop.id}/subdomain`, { preserveScroll: true });
}

function suspend(): void {
    suspendForm.post(`/platform/shops/${props.shop.id}/suspend`, { preserveScroll: true });
}

function activate(): void {
    router.post(`/platform/shops/${props.shop.id}/activate`, {}, { preserveScroll: true });
}
</script>

<template>
    <PlatformLayout>
        <div
            v-if="credentials"
            class="rounded-xl border border-amber-300 bg-amber-50 px-4 py-4"
            data-credentials
        >
            <h2 class="font-bold text-amber-900">{{ $t("platform.credentials_title") }}</h2>
            <p class="mt-1 text-sm text-amber-800">{{ $t("platform.credentials_hint") }}</p>
            <dl class="mt-3 grid grid-cols-1 gap-2 text-sm sm:grid-cols-2">
                <div>
                    <dt class="text-amber-700">{{ $t("platform.shop_name") }}</dt>
                    <dd class="font-semibold">{{ credentials.shop_name }}</dd>
                </div>
                <div>
                    <dt class="text-amber-700">{{ $t("platform.subdomain") }}</dt>
                    <dd class="font-semibold" dir="ltr">{{ credentials.subdomain ?? "—" }}</dd>
                </div>
                <div>
                    <dt class="text-amber-700">{{ $t("platform.owner_name") }}</dt>
                    <dd class="font-semibold">{{ credentials.owner_name }}</dd>
                </div>
                <div>
                    <dt class="text-amber-700">{{ $t("platform.owner_email") }}</dt>
                    <dd class="font-semibold" dir="ltr">{{ credentials.owner_email }}</dd>
                </div>
                <div>
                    <dt class="text-amber-700">{{ $t("platform.credentials_password") }}</dt>
                    <dd class="font-mono font-semibold" dir="ltr">
                        {{ credentials.temporary_password ?? "—" }}
                    </dd>
                </div>
            </dl>
        </div>

        <div
            class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-slate-200 bg-white px-4 py-3"
        >
            <div>
                <h1 class="text-2xl font-bold">
                    {{ shop.name }}
                    <span
                        v-if="shop.is_sandbox"
                        class="ms-2 rounded-full bg-amber-100 px-2 py-0.5 text-xs font-semibold text-amber-800"
                    >
                        {{ $t("platform.sandbox") }}
                    </span>
                </h1>
                <p class="mt-0.5 text-sm text-slate-500">
                    <span dir="ltr">{{ shop.shop_address ?? shop.subdomain ?? "—" }}</span>
                    · {{ $t(`platform.activity_${shop.activity_preset}`) }} ·
                    {{ $t(`platform.status_${shop.status}`) }}
                </p>
            </div>
            <button
                v-if="shop.status === 'suspended'"
                type="button"
                class="rounded-lg bg-emerald-700 px-4 py-2 text-sm font-medium text-white hover:bg-emerald-800"
                @click="activate"
            >
                {{ $t("platform.activate_shop") }}
            </button>
        </div>

        <div
            class="grid grid-cols-1 gap-3 rounded-xl border border-slate-200 bg-white px-4 py-4 text-sm sm:grid-cols-3"
        >
            <div>
                <span class="block text-slate-500">{{ $t("platform.owner") }}</span>
                <span class="font-semibold">{{ shop.owner_name ?? "—" }}</span>
                <span class="block text-slate-500" dir="ltr">{{ shop.owner_email ?? "" }}</span>
            </div>
            <div>
                <span class="block text-slate-500">{{ $t("platform.created_at") }}</span>
                <span class="font-semibold">{{ $datetime(shop.created_at) }}</span>
            </div>
            <div>
                <span class="block text-slate-500">{{ $t("platform.last_activity") }}</span>
                <span class="font-semibold">{{ $datetime(shop.last_activity_at) }}</span>
            </div>
            <div v-if="shop.status === 'suspended'">
                <span class="block text-slate-500">{{ $t("platform.suspended_at") }}</span>
                <span class="font-semibold">{{ $datetime(shop.suspended_at) }}</span>
            </div>
            <div v-if="shop.status === 'suspended'">
                <span class="block text-slate-500">{{
                    $t("platform.suspended_reason_label")
                }}</span>
                <span class="font-semibold">{{ shop.suspended_reason ?? "—" }}</span>
            </div>
        </div>

        <form
            class="flex flex-col gap-3 rounded-xl border border-slate-200 bg-white px-4 py-4"
            novalidate
            data-shop-plan
            @submit.prevent="savePlan"
        >
            <h2 class="font-bold text-slate-800">{{ $t("plans.shop_plan") }}</h2>
            <p class="text-sm text-slate-600" data-plan-usage>
                <span v-if="plan.name" class="font-semibold">{{ plan.name }}</span>
                <span v-else class="font-semibold">{{ $t("plans.no_plan") }}</span>
                <span v-if="plan.max_employees !== null">
                    ·
                    {{
                        $t("plans.employees_used", {
                            used: plan.employees_used,
                            limit: plan.max_employees,
                        })
                    }}
                </span>
                <span v-else>
                    · {{ $t("plans.employees_unlimited", { used: plan.employees_used }) }}
                </span>
                <span v-if="plan.max_branches !== null">
                    ·
                    {{
                        $t("plans.branches_used", {
                            used: plan.branches_used,
                            limit: plan.max_branches,
                        })
                    }}
                </span>
                <span v-if="plan.monthly_price">
                    · {{ plan.monthly_price }} {{ $t("plans.per_month") }}
                </span>
            </p>
            <div class="flex flex-wrap items-end gap-3">
                <div class="min-w-64 flex-1">
                    <label for="plan_id" class="block text-sm font-medium text-slate-700">
                        {{ $t("plans.plan") }}
                    </label>
                    <select
                        id="plan_id"
                        v-model="planForm.plan_id"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    >
                        <option value="">{{ $t("plans.no_plan") }}</option>
                        <option v-for="option in planOptions" :key="option.id" :value="option.id">
                            {{ planOptionLabel(option) }}
                        </option>
                    </select>
                    <p v-if="planForm.errors.plan_id" class="mt-1 text-sm text-red-600">
                        {{ planForm.errors.plan_id }}
                    </p>
                </div>
                <button
                    type="submit"
                    :disabled="planForm.processing"
                    class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800 disabled:opacity-50"
                >
                    {{ $t("plans.save") }}
                </button>
            </div>
            <p class="text-sm text-slate-500">{{ $t("plans.shop_plan_hint") }}</p>
        </form>

        <form
            class="flex flex-col gap-3 rounded-xl border border-slate-200 bg-white px-4 py-4"
            novalidate
            @submit.prevent="renameSubdomain"
        >
            <h2 class="font-bold text-slate-800">{{ $t("platform.rename_subdomain") }}</h2>
            <p class="text-sm text-slate-500">
                {{ $t("platform.shop_address") }}:
                <span class="font-semibold" dir="ltr">{{ shop.shop_address ?? "—" }}</span>
            </p>
            <p
                v-for="redirect in slugRedirects"
                :key="redirect.old_slug"
                class="text-sm text-slate-500"
            >
                {{
                    $t("platform.slug_redirect_until", {
                        slug: `/s/${redirect.old_slug}`,
                        date: $datetime(redirect.expires_at),
                    })
                }}
            </p>
            <div>
                <label for="new_subdomain" class="block text-sm font-medium text-slate-700">
                    {{ $t("platform.subdomain") }}
                </label>
                <input
                    id="new_subdomain"
                    v-model="renameForm.subdomain"
                    type="text"
                    required
                    dir="ltr"
                    class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                />
                <p class="mt-1 text-sm text-slate-500">
                    {{ $t("platform.rename_subdomain_hint") }}
                </p>
                <p v-if="renameForm.errors.subdomain" class="mt-1 text-sm text-red-600">
                    {{ renameForm.errors.subdomain }}
                </p>
            </div>
            <button
                type="submit"
                :disabled="renameForm.processing"
                class="self-start rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800 disabled:opacity-50"
            >
                {{ $t("platform.rename_subdomain") }}
            </button>
        </form>

        <form
            v-if="shop.status === 'active'"
            class="flex flex-col gap-3 rounded-xl border border-red-200 bg-white px-4 py-4"
            novalidate
            @submit.prevent="suspend"
        >
            <h2 class="font-bold text-red-800">{{ $t("platform.suspend_shop") }}</h2>
            <div>
                <label for="reason" class="block text-sm font-medium text-slate-700">
                    {{ $t("platform.suspend_reason") }}
                </label>
                <input
                    id="reason"
                    v-model="suspendForm.reason"
                    type="text"
                    required
                    class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                />
                <p class="mt-1 text-sm text-slate-500">{{ $t("platform.suspend_reason_hint") }}</p>
                <p v-if="suspendForm.errors.reason" class="mt-1 text-sm text-red-600">
                    {{ suspendForm.errors.reason }}
                </p>
            </div>
            <button
                type="submit"
                :disabled="suspendForm.processing"
                class="self-start rounded-lg bg-red-700 px-4 py-2 text-sm font-medium text-white hover:bg-red-800 disabled:opacity-50"
            >
                {{ $t("platform.suspend_shop") }}
            </button>
        </form>

        <div class="rounded-xl border border-slate-200 bg-white px-4 py-4">
            <h2 class="font-bold">{{ $t("platform.setup_checklist") }}</h2>
            <p class="mt-1 text-sm text-slate-500">{{ $t("platform.setup_checklist_hint") }}</p>
            <ul class="mt-3 flex flex-col gap-2 text-sm">
                <li
                    v-for="step in setupSteps"
                    :key="step.key"
                    class="flex flex-wrap items-center justify-between gap-3"
                >
                    <span>
                        <span
                            class="ms-0 me-2 inline-block rounded-full px-2 py-0.5 text-xs font-semibold"
                            :class="
                                step.done
                                    ? 'bg-emerald-100 text-emerald-800'
                                    : 'bg-amber-100 text-amber-800'
                            "
                        >
                            {{
                                step.done ? $t("platform.setup_done") : $t("platform.setup_pending")
                            }}
                        </span>
                        {{ $t(`platform.setup_step_${step.key}`) }}
                        <span v-if="step.detail" class="text-slate-500">· {{ step.detail }}</span>
                    </span>
                    <a
                        v-if="step.href"
                        :href="step.href"
                        class="font-medium text-slate-700 underline"
                        dir="ltr"
                    >
                        {{ step.href }}
                    </a>
                </li>
            </ul>

            <h3 class="mt-5 font-bold">{{ $t("platform.pending_invitations") }}</h3>
            <p v-if="pendingInvitations.length === 0" class="mt-1 text-sm text-slate-500">
                {{ $t("platform.no_pending_invitations") }}
            </p>
            <ul v-else class="mt-2 flex flex-col gap-2 text-sm">
                <li
                    v-for="invitation in pendingInvitations"
                    :key="invitation.id"
                    class="flex flex-wrap items-center justify-between gap-3"
                >
                    <span>
                        <span class="font-semibold">{{ invitation.name ?? invitation.email }}</span>
                        <span class="text-slate-500" dir="ltr">· {{ invitation.email }} ·</span>
                        {{ invitation.role_name ?? "" }}
                        <span class="block text-xs text-slate-500">
                            {{ $t(`members.invitation_state_${invitation.state}`) }} ·
                            {{ $t(`members.mail_status_${invitation.mail_status ?? "none"}`) }} ·
                            {{ $t("platform.invitation_expires_at") }}:
                            {{ $datetime(invitation.expires_at) }}
                        </span>
                    </span>
                </li>
            </ul>
        </div>

        <div class="overflow-x-auto rounded-xl border border-slate-200 bg-white">
            <h2 class="border-b border-slate-200 px-4 py-3 font-bold">
                {{ $t("platform.members") }}
            </h2>
            <table class="w-full text-sm">
                <thead>
                    <tr class="border-b border-slate-200 text-slate-500">
                        <th class="px-4 py-3 text-start font-medium">{{ $t("platform.name") }}</th>
                        <th class="px-4 py-3 text-start font-medium">{{ $t("platform.email") }}</th>
                        <th class="px-4 py-3 text-start font-medium">{{ $t("platform.roles") }}</th>
                        <th class="px-4 py-3 text-start font-medium">
                            {{ $t("platform.status") }}
                        </th>
                        <th class="px-4 py-3 text-start font-medium">
                            {{ $t("platform.joined_at") }}
                        </th>
                        <th class="px-4 py-3 text-start font-medium">
                            {{ $t("platform.last_activity") }}
                        </th>
                    </tr>
                </thead>
                <tbody>
                    <tr
                        v-for="member in members"
                        :key="member.id"
                        class="border-b border-slate-100 last:border-0"
                    >
                        <td class="px-4 py-3 font-semibold">{{ member.name ?? "—" }}</td>
                        <td class="px-4 py-3" dir="ltr">{{ member.email ?? "—" }}</td>
                        <td class="px-4 py-3">
                            {{ member.roles.map((role) => role.name).join("، ") || "—" }}
                        </td>
                        <td class="px-4 py-3">
                            {{ $t(`platform.member_status_${member.status}`) }}
                        </td>
                        <td class="px-4 py-3">{{ $datetime(member.joined_at) }}</td>
                        <td class="px-4 py-3">{{ $datetime(member.last_activity_at) }}</td>
                    </tr>
                </tbody>
            </table>
        </div>

        <div class="overflow-x-auto rounded-xl border border-slate-200 bg-white">
            <h2 class="border-b border-slate-200 px-4 py-3 font-bold">
                {{ $t("platform.recent_activity") }}
            </h2>
            <p v-if="activity.length === 0" class="px-4 py-6 text-sm text-slate-500">
                {{ $t("platform.no_activity") }}
            </p>
            <table v-else class="w-full text-sm">
                <thead>
                    <tr class="border-b border-slate-200 text-slate-500">
                        <th class="px-4 py-3 text-start font-medium">
                            {{ $t("platform.created_at") }}
                        </th>
                        <th class="px-4 py-3 text-start font-medium">
                            {{ $t("platform.action") }}
                        </th>
                        <th class="px-4 py-3 text-start font-medium">{{ $t("platform.actor") }}</th>
                        <th class="px-4 py-3 text-start font-medium">
                            {{ $t("platform.target") }}
                        </th>
                    </tr>
                </thead>
                <tbody>
                    <tr
                        v-for="row in activity"
                        :key="row.id"
                        class="border-b border-slate-100 last:border-0"
                    >
                        <td class="px-4 py-3">{{ $datetime(row.created_at) }}</td>
                        <td class="px-4 py-3">{{ row.action_label }}</td>
                        <td class="px-4 py-3">{{ row.actor_name ?? "—" }}</td>
                        <td class="px-4 py-3">
                            {{ row.auditable_type ?? "—" }}
                            <span v-if="row.auditable_id">#{{ row.auditable_id }}</span>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    </PlatformLayout>
</template>
