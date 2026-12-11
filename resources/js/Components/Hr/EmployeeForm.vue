<script setup lang="ts">
import { computed } from "vue";
import { useForm } from "@inertiajs/vue3";
import FieldError from "../FieldError.vue";

// One form for create and edit (HR, Dec 2026): same fields, same
// validation, so the two screens can never drift apart.
interface EmployeePayload {
    id?: number;
    name: string;
    phone: string | null;
    national_id: string | null;
    address: string | null;
    job_title: string | null;
    hire_date: string | null;
    end_date: string | null;
    salary: string;
    insurance_amount: string | null;
    leave_days_per_year: number | null;
    status: string;
    termination_reason: string | null;
    gratuity_eligible: boolean;
    notes: string | null;
}

const props = defineProps<{
    business: { id: number; name: string };
    employee?: EmployeePayload;
}>();

const isEdit = computed(() => props.employee?.id !== undefined);

const form = useForm({
    name: props.employee?.name ?? "",
    phone: props.employee?.phone ?? "",
    national_id: props.employee?.national_id ?? "",
    address: props.employee?.address ?? "",
    job_title: props.employee?.job_title ?? "",
    hire_date: props.employee?.hire_date ?? new Date().toISOString().slice(0, 10),
    end_date: props.employee?.end_date ?? "",
    salary: props.employee?.salary ? String(Number(props.employee.salary)) : "0",
    insurance_amount: props.employee?.insurance_amount
        ? String(Number(props.employee.insurance_amount))
        : "",
    leave_days_per_year: props.employee?.leave_days_per_year ?? "",
    status: props.employee?.status ?? "active",
    termination_reason: props.employee?.termination_reason ?? "",
    gratuity_eligible: props.employee?.gratuity_eligible ?? false,
    notes: props.employee?.notes ?? "",
});

function submit(): void {
    if (isEdit.value && props.employee) {
        form.put(`/businesses/${props.business.id}/hr/employees/${props.employee.id}`, {
            preserveScroll: true,
        });
        return;
    }

    form.post(`/businesses/${props.business.id}/hr/employees`);
}

const inputClass = "mt-1 w-full rounded-lg border px-3 py-2 text-sm";
</script>

<template>
    <form class="flex flex-col gap-4" @submit.prevent="submit">
        <div class="border-line bg-surface rounded-xl border px-4 py-4">
            <h2 class="card-title">{{ $t("hr.personal_data") }}</h2>

            <div class="mt-3 grid gap-3 sm:grid-cols-2">
                <label class="text-ink-soft text-sm font-medium">
                    {{ $t("hr.name") }}
                    <input v-model="form.name" type="text" required :class="inputClass" />
                    <FieldError :message="form.errors.name" />
                </label>
                <label class="text-ink-soft text-sm font-medium">
                    {{ $t("hr.phone") }}
                    <input v-model="form.phone" type="tel" inputmode="tel" :class="inputClass" />
                    <FieldError :message="form.errors.phone" />
                </label>
                <label class="text-ink-soft text-sm font-medium">
                    {{ $t("hr.national_id") }}
                    <input
                        v-model="form.national_id"
                        type="text"
                        inputmode="numeric"
                        :class="inputClass"
                    />
                    <FieldError :message="form.errors.national_id" />
                </label>
                <label class="text-ink-soft text-sm font-medium">
                    {{ $t("hr.address") }}
                    <input v-model="form.address" type="text" :class="inputClass" />
                    <FieldError :message="form.errors.address" />
                </label>
            </div>
        </div>

        <div class="border-line bg-surface rounded-xl border px-4 py-4">
            <h2 class="card-title">{{ $t("hr.salary") }}</h2>

            <div class="mt-3 grid gap-3 sm:grid-cols-2">
                <label class="text-ink-soft text-sm font-medium">
                    {{ $t("hr.job_title") }}
                    <input v-model="form.job_title" type="text" :class="inputClass" />
                    <FieldError :message="form.errors.job_title" />
                </label>
                <label class="text-ink-soft text-sm font-medium">
                    {{ $t("hr.hire_date") }}
                    <input v-model="form.hire_date" type="date" :class="inputClass" />
                    <FieldError :message="form.errors.hire_date" />
                </label>
                <label class="text-ink-soft text-sm font-medium">
                    {{ $t("hr.salary") }}
                    <input
                        v-model="form.salary"
                        type="number"
                        min="0"
                        step="0.01"
                        inputmode="decimal"
                        :class="inputClass"
                    />
                    <span class="text-ink-muted mt-1 block text-xs font-normal">
                        {{ $t("hr.salary_hint") }}
                    </span>
                    <FieldError :message="form.errors.salary" />
                </label>
                <label class="text-ink-soft text-sm font-medium">
                    {{ $t("hr.insurance_amount") }}
                    <input
                        v-model="form.insurance_amount"
                        type="number"
                        min="0"
                        step="0.01"
                        inputmode="decimal"
                        :class="inputClass"
                    />
                    <span class="text-ink-muted mt-1 block text-xs font-normal">
                        {{ $t("hr.insurance_amount_hint") }}
                    </span>
                    <FieldError :message="form.errors.insurance_amount" />
                </label>
                <label class="text-ink-soft text-sm font-medium">
                    {{ $t("hr.leave_days_per_year") }}
                    <input
                        v-model="form.leave_days_per_year"
                        type="number"
                        min="0"
                        max="365"
                        step="1"
                        inputmode="numeric"
                        :class="inputClass"
                    />
                    <span class="text-ink-muted mt-1 block text-xs font-normal">
                        {{ $t("hr.leave_days_hint") }}
                    </span>
                    <FieldError :message="form.errors.leave_days_per_year" />
                </label>
                <label class="text-ink-soft text-sm font-medium">
                    {{ $t("hr.status") }}
                    <select v-model="form.status" :class="inputClass">
                        <option value="active">{{ $t("hr.active") }}</option>
                        <option value="inactive">{{ $t("hr.inactive") }}</option>
                    </select>
                    <FieldError :message="form.errors.status" />
                </label>
            </div>

            <div class="border-line mt-4 grid gap-3 border-t pt-3 sm:grid-cols-2">
                <label class="text-ink-soft text-sm font-medium">
                    {{ $t("hr.end_date") }}
                    <input v-model="form.end_date" type="date" :class="inputClass" />
                    <FieldError :message="form.errors.end_date" />
                </label>
                <label class="text-ink-soft text-sm font-medium">
                    {{ $t("hr.termination_reason") }}
                    <input v-model="form.termination_reason" type="text" :class="inputClass" />
                    <FieldError :message="form.errors.termination_reason" />
                </label>
                <label class="text-ink-soft flex items-start gap-2 text-sm font-medium sm:col-span-2">
                    <input v-model="form.gratuity_eligible" type="checkbox" class="mt-1" />
                    <span>
                        {{ $t("hr.gratuity_eligible") }}
                        <span class="text-ink-muted mt-1 block text-xs font-normal">
                            {{ $t("hr.gratuity_hint") }}
                        </span>
                    </span>
                </label>
            </div>

            <label class="text-ink-soft mt-3 block text-sm font-medium">
                {{ $t("hr.notes") }}
                <textarea v-model="form.notes" rows="3" :class="inputClass" />
                <FieldError :message="form.errors.notes" />
            </label>
        </div>

        <div class="flex flex-wrap gap-2">
            <button type="submit" class="btn-primary" :disabled="form.processing">
                {{ $t("hr.save") }}
            </button>
            <a :href="`/businesses/${business.id}/hr/employees`" class="btn-ghost">
                {{ $t("app.actions.cancel") }}
            </a>
        </div>
    </form>
</template>
