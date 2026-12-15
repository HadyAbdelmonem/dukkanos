<script setup lang="ts">
// Projects list (Batch C): server search + status/customer
// filters + pagination, Arabic status badges, empty states,
// create button gated by the backend permission.
import { ref } from "vue";
import { Link } from "@inertiajs/vue3";
import AppLayout from "../../../Layouts/AppLayout.vue";
import Pagination from "../../../Components/Pagination.vue";
import SearchSelect from "../../../Components/SearchSelect.vue";
import SalesStatusBadge from "../../../Components/Sales/SalesStatusBadge.vue";

interface ProjectRow {
    id: number;
    code: string;
    name: string;
    customer_id: number;
    customer_name: string;
    site_address: string | null;
    start_date: string | null;
    expected_end_date: string | null;
    status: string;
}

const props = defineProps<{
    business: { id: number; name: string };
    projects: {
        data: ProjectRow[];
        links: { url: string | null; label: string; active: boolean }[];
        total: number;
    };
    filters: { search: string | null; status: string | null; customer_id: number | null };
    customers: { id: number; name: string }[];
    can_create: boolean;
}>();

const statuses = ["active", "on_hold", "completed", "cancelled"];
const customerId = ref<number | string>(props.filters.customer_id ?? "");
const hasFilters =
    (props.filters.search ?? "") !== "" ||
    props.filters.status !== null ||
    props.filters.customer_id !== null;
</script>

<template>
    <AppLayout>
        <div class="mx-auto flex w-full max-w-5xl flex-col gap-6">
            <div
                class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-slate-200 bg-white px-4 py-3"
            >
                <h1 class="text-2xl font-bold">{{ $t("projects.title") }}</h1>
                <Link
                    v-if="props.can_create"
                    :href="`/businesses/${props.business.id}/projects/create`"
                    class="rounded bg-slate-900 px-3 py-2 text-sm text-white"
                >
                    {{ $t("projects.create") }}
                </Link>
            </div>

            <form
                method="get"
                class="flex flex-wrap items-end gap-3 rounded-xl border border-slate-200 bg-white px-4 py-4"
            >
                <label class="flex min-w-52 flex-1 flex-col gap-1 text-sm">
                    {{ $t("app.actions.search") }}
                    <input
                        type="search"
                        name="search"
                        :value="props.filters.search ?? ''"
                        :placeholder="$t('projects.search_placeholder')"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    />
                </label>
                <label class="flex flex-col gap-1 text-sm">
                    {{ $t("projects.status") }}
                    <select
                        name="status"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    >
                        <option value="">{{ $t("projects.all_statuses") }}</option>
                        <option
                            v-for="status in statuses"
                            :key="status"
                            :value="status"
                            :selected="props.filters.status === status"
                        >
                            {{ $t(`projects.status_${status}`) }}
                        </option>
                    </select>
                </label>
                <div class="flex min-w-52 flex-col gap-1 text-sm">
                    <span>{{ $t("projects.customer") }}</span>
                    <SearchSelect
                        v-model="customerId"
                        :options="props.customers.map((c) => ({ id: c.id, label: c.name }))"
                    />
                    <input type="hidden" name="customer_id" :value="customerId" />
                </div>
                <button
                    type="submit"
                    class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800"
                >
                    {{ $t("projects.filter") }}
                </button>
                <a
                    :href="`/businesses/${props.business.id}/projects`"
                    class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50"
                >
                    {{ $t("projects.clear_filters") }}
                </a>
            </form>

            <div class="rounded-xl border border-slate-200 bg-white px-4 py-4">
                <p v-if="props.projects.data.length === 0" class="text-sm text-slate-500">
                    {{
                        hasFilters
                            ? $t("projects.no_matching_projects")
                            : $t("projects.no_projects")
                    }}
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
                            v-for="project in props.projects.data"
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
                            <td class="px-4 py-2">{{ $date(project.start_date ?? "—") }}</td>
                            <td class="px-4 py-2">
                                <SalesStatusBadge
                                    :status="project.status"
                                    :label="$t(`projects.status_${project.status}`)"
                                />
                            </td>
                        </tr>
                    </tbody>
                </table>
                <div class="mt-4">
                    <Pagination :links="props.projects.links" />
                </div>
            </div>
        </div>
    </AppLayout>
</template>
