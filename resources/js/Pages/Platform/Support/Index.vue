<script setup lang="ts">
import { ref } from "vue";
import { router } from "@inertiajs/vue3";

interface Row {
    id: number;
    shop: string | null;
    reporter: string | null;
    reporter_email: string | null;
    title: string;
    description: string;
    page: string | null;
    severity: string;
    status: string;
    answer: string | null;
    answered_at: string | null;
    created_at: string | null;
}

const props = defineProps<{
    reports: { data: Row[]; links: { url: string | null; label: string; active: boolean }[] };
    filters: { search: string; status: string };
    statuses: string[];
}>();

const labels: Record<string, string> = {
    open: "مفتوح",
    answered: "تم الرد",
    closed: "مغلق",
    in_progress: "قيد المعالجة",
    resolved: "تم الحل",
};

function statusLabel(value: string): string {
    return labels[value] ?? value;
}

const severities: Record<string, string> = {
    low: "منخفضة",
    normal: "عادية",
    high: "عالية",
    critical: "حرجة",
};

function severityLabel(value: string): string {
    return severities[value] ?? value;
}

const search = ref(props.filters.search);
const status = ref(props.filters.status);
const open = ref<number | null>(null);
const answer = ref("");
const answerStatus = ref("answered");

function filter(): void {
    router.get("/platform/support", { search: search.value, status: status.value }, { preserveState: true });
}

function openReport(row: Row): void {
    open.value = open.value === row.id ? null : row.id;
    answer.value = row.answer ?? "";
    answerStatus.value = row.status === "open" ? "answered" : row.status;
}

function submit(row: Row): void {
    router.post(`/platform/support/${row.id}/answer`, { answer: answer.value, status: answerStatus.value }, { preserveScroll: true });
}
</script>

<template>
    <div class="mx-auto max-w-6xl p-6" dir="rtl">
        <h1 class="mb-4 text-xl font-semibold">بلاغات الدعم</h1>

        <div class="mb-4 flex flex-wrap items-center gap-2">
            <input
                v-model="search"
                type="search"
                placeholder="ابحث بالمحل أو المرسل أو العنوان"
                class="rounded-lg border border-slate-300 px-3 py-2 text-sm"
            />
            <select v-model="status" class="rounded-lg border border-slate-300 px-3 py-2 text-sm">
                <option value="">كل الحالات</option>
                <option v-for="s in statuses" :key="s" :value="s">{{ statusLabel(s) }}</option>
            </select>
            <button type="button" class="rounded-lg bg-slate-900 px-4 py-2 text-sm text-white" @click="filter">تصفية</button>
        </div>

        <table class="w-full text-right text-sm">
            <thead class="bg-slate-100">
                <tr>
                    <th class="p-2">المحل</th>
                    <th class="p-2">المرسل</th>
                    <th class="p-2">العنوان</th>
                    <th class="p-2">الخطورة</th>
                    <th class="p-2">الحالة</th>
                    <th class="p-2">التاريخ</th>
                    <th class="p-2"></th>
                </tr>
            </thead>
            <tbody>
                <template v-for="row in reports.data" :key="row.id">
                    <tr class="border-b border-slate-200">
                        <td class="p-2">{{ row.shop }}</td>
                        <td class="p-2">{{ row.reporter }}<div class="text-xs text-slate-500">{{ row.reporter_email }}</div></td>
                        <td class="p-2">{{ row.title }}</td>
                        <td class="p-2">{{ severityLabel(row.severity) }}</td>
                        <td class="p-2">{{ statusLabel(row.status) }}</td>
                        <td class="p-2">{{ row.created_at?.slice(0, 16).replace("T", " ") }}</td>
                        <td class="p-2">
                            <button type="button" class="text-slate-700 underline" @click="openReport(row)">
                                {{ open === row.id ? "إغلاق" : "فتح" }}
                            </button>
                        </td>
                    </tr>
                    <tr v-if="open === row.id" class="border-b border-slate-200 bg-slate-50">
                        <td colspan="7" class="p-3">
                            <p class="mb-2 whitespace-pre-line text-slate-700">{{ row.description }}</p>
                            <p class="mb-2 text-xs text-slate-500">الصفحة: {{ row.page || "—" }}</p>
                            <textarea v-model="answer" rows="4" class="mb-2 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm" placeholder="الرد على المحل"></textarea>
                            <div class="flex items-center gap-2">
                                <select v-model="answerStatus" class="rounded-lg border border-slate-300 px-3 py-2 text-sm">
                                    <option value="open">مفتوح</option>
                                    <option value="answered">تم الرد</option>
                                    <option value="closed">مغلق</option>
                                </select>
                                <button type="button" class="rounded-lg bg-slate-900 px-4 py-2 text-sm text-white" @click="submit(row)">حفظ الرد</button>
                            </div>
                        </td>
                    </tr>
                </template>
            </tbody>
        </table>

        <p v-if="reports.data.length === 0" class="mt-4 text-sm text-slate-600">لا توجد بلاغات.</p>
    </div>
</template>
