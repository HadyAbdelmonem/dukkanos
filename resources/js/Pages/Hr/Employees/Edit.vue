<script setup lang="ts">
import AppLayout from "../../../Layouts/AppLayout.vue";
import EmployeeForm from "../../../Components/Hr/EmployeeForm.vue";

defineProps<{
    business: { id: number; name: string };
    employee: {
        id: number;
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
        leave_days_per_month: number | null;
        termination_reason: string | null;
        gratuity_eligible: boolean;
        status: string;
        notes: string | null;
    };
}>();
</script>

<template>
    <AppLayout>
        <div class="mx-auto flex w-full max-w-3xl flex-col gap-4">
            <div
                class="border-line flex flex-wrap items-center justify-between gap-3 border-b pb-3"
            >
                <h1 class="text-ink text-xl font-bold sm:text-2xl">
                    {{ $t("hr.edit_employee") }} — {{ employee.name }}
                </h1>
                <a
                    :href="`/businesses/${business.id}/hr/employees/${employee.id}`"
                    class="btn-ghost"
                >
                    {{ $t("app.actions.back") }}
                </a>
            </div>

            <EmployeeForm :business="business" :employee="employee" />
        </div>
    </AppLayout>
</template>
