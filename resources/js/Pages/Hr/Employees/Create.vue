<script setup lang="ts">
import AppLayout from "../../../Layouts/AppLayout.vue";
import EmployeeForm from "../../../Components/Hr/EmployeeForm.vue";

defineProps<{ business: { id: number; name: string } }>();
</script>

<template>
    <AppLayout>
        <div class="mx-auto flex w-full max-w-3xl flex-col gap-4">
            <div
                class="border-line flex flex-wrap items-center justify-between gap-3 border-b pb-3"
            >
                <h1 class="text-ink text-xl font-bold sm:text-2xl">{{ $t("hr.new_employee") }}</h1>
                <a :href="`/businesses/${business.id}/hr/employees`" class="btn-ghost">
                    {{ $t("app.actions.back") }}
                </a>
            </div>

            <EmployeeForm :business="business" />
        </div>
    </AppLayout>
</template>
