<script setup lang="ts">
import { trans } from "laravel-vue-i18n";
import { ref } from "vue";
import AppLayout from "../Layouts/AppLayout.vue";
import ConfirmDialog from "../components/ui/ConfirmDialog.vue";
import EmptyState from "../components/ui/EmptyState.vue";
import Skeleton from "../components/ui/Skeleton.vue";
import { useToast } from "../composables/useToast";

defineProps<{
    laravelVersion: string;
    phpVersion: string;
}>();

const { show } = useToast();
const confirmOpen = ref(false);

function demoToast(): void {
    show(trans("app.welcome.toast_message"), "info");
}

function demoConfirm(): void {
    confirmOpen.value = true;
}
</script>

<template>
    <AppLayout>
        <div class="flex flex-col gap-8">
            <section>
                <h1 class="text-3xl font-bold">{{ $t("app.welcome.title") }}</h1>
                <p class="mt-2 text-lg text-slate-600">{{ $t("app.welcome.subtitle") }}</p>
                <p class="mt-1 text-slate-600">{{ $t("app.welcome.description") }}</p>
            </section>

            <section>
                <h2 class="text-lg font-semibold">{{ $t("app.welcome.stack") }}</h2>
                <ul class="mt-2 list-disc ps-5 text-slate-700">
                    <li>Laravel {{ laravelVersion }}</li>
                    <li>PHP {{ phpVersion }}</li>
                </ul>
            </section>

            <section>
                <h2 class="text-lg font-semibold">{{ $t("app.welcome.states_title") }}</h2>
                <p class="mt-1 text-sm text-slate-600">
                    {{ $t("app.welcome.states_description") }}
                </p>
                <div class="mt-4 grid gap-4 md:grid-cols-2">
                    <div class="rounded-xl border border-slate-200 bg-white p-4">
                        <Skeleton :lines="3" />
                    </div>
                    <EmptyState
                        :title="$t('app.welcome.empty_title')"
                        :message="$t('app.welcome.empty_message')"
                    />
                </div>
                <div class="mt-4 flex gap-3">
                    <button
                        type="button"
                        class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800"
                        @click="demoToast"
                    >
                        {{ $t("app.welcome.demo_toast") }}
                    </button>
                    <button
                        type="button"
                        class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50"
                        @click="demoConfirm"
                    >
                        {{ $t("app.welcome.demo_confirm") }}
                    </button>
                </div>
            </section>
        </div>

        <ConfirmDialog
            :open="confirmOpen"
            :title="$t('app.welcome.confirm_title')"
            :message="$t('app.welcome.confirm_message')"
            @confirm="confirmOpen = false"
            @cancel="confirmOpen = false"
        />
    </AppLayout>
</template>
