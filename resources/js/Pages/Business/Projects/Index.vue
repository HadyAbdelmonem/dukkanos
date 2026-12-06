<script setup lang="ts">
import { Link } from "@inertiajs/vue3";
import AppLayout from "../../../Layouts/AppLayout.vue";

interface ProjectRow {
    id: number;
    code: string;
    name: string;
    customer_name: string;
    site_address: string | null;
    start_date: string | null;
    expected_end_date: string | null;
    status: string;
}

const props = defineProps<{
    business: { id: number; name: string };
    projects: ProjectRow[];
}>();
</script>

<template>
    <AppLayout>
        <div class="mx-auto flex w-full max-w-5xl flex-col gap-6">
            <div
                class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-slate-200 bg-white px-4 py-3"
            >
                <h1 class="text-2xl font-bold">{{ $t("projects.title") }}</h1>
                <Link
                    :href="`/businesses/${props.business.id}/projects/create`"
                    class="rounded bg-slate-900 px-3 py-2 text-sm text-white"
                >
                    {{ $t("projects.create") }}
                </Link>
            </div>

            <div class="rounded-xl border border-slate-200 bg-white px-4 py-4">
                <p v-if="props.projects.length === 0" class="text-sm text-slate-500">
                    {{ $t("projects.no_projects") }}
                </p>
                <table v-else class="w-full text-sm">
                    <thead>
                        <tr class="bg-slate-50 text-start">
                            <th class="px-4 py-2 text-start font-medium text-slate-500">
                                {{ $t("projects.code") }}
                            </th>
                            <th class="px-4 py-2 text-start font-medium text-slate-500">
                                {{ $t("projects.name") }}
                            </th>
                            <th class="px-4 py-2 text-start font-medium text-slate-500">
                                {{ $t("projects.customer") }}
                            </th>
                            <th class="px-4 py-2 text-start font-medium text-slate-500">
                                {{ $t("projects.site_address") }}
                            </th>
                            <th class="px-4 py-2 text-start font-medium text-slate-500">
                                {{ $t("projects.start_date") }}
                            </th>
                            <th class="px-4 py-2 text-start font-medium text-slate-500">
                                {{ $t("projects.status") }}
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="project in props.projects"
                            :key="project.id"
                            class="border-t border-slate-200"
                        >
                            <td class="px-4 py-2">
                                <Link
                                    :href="`/businesses/${props.business.id}/projects/${project.id}`"
                                    class="font-semibold text-sky-700"
                                >
                                    {{ project.code }}
                                </Link>
                            </td>
                            <td class="px-4 py-2">{{ project.name }}</td>
                            <td class="px-4 py-2">{{ project.customer_name }}</td>
                            <td class="px-4 py-2">{{ project.site_address ?? "—" }}</td>
                            <td class="px-4 py-2">{{ project.start_date ?? "—" }}</td>
                            <td class="px-4 py-2">{{ $t(`projects.status_${project.status}`) }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </AppLayout>
</template>
