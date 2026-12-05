<script setup lang="ts">
import { useForm } from "@inertiajs/vue3";
import AppLayout from "../../../../../Layouts/AppLayout.vue";

interface Connection {
    environment: string;
    seller_tin: string;
    branch_id: string;
    status: string;
    last_health_at: string | null;
    last_error: string | null;
}

const props = defineProps<{
    business: { id: number; name: string };
    connection: Connection | null;
}>();

const form = useForm({
    environment: props.connection?.environment ?? "sandbox",
    client_id: "",
    client_secret: "",
    seller_tin: props.connection?.seller_tin ?? "",
    branch_id: props.connection?.branch_id ?? "",
    webhook_secret: "",
});

const disconnectForm = useForm({});

function save() {
    form.post(`/businesses/${props.business.id}/einvoice-connection`);
}

function disconnect() {
    disconnectForm.delete(`/businesses/${props.business.id}/einvoice-connection`);
}
</script>

<template>
    <AppLayout>
        <div class="mx-auto flex max-w-3xl flex-col gap-6">
            <div>
                <h1 class="text-2xl font-bold">{{ $t("einvoice.connection") }}</h1>
                <p class="mt-1 text-sm text-slate-500">{{ $t("einvoice.subtitle") }}</p>
            </div>

            <p
                v-if="props.connection?.environment === 'sandbox'"
                class="rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800"
            >
                {{ $t("einvoice.sandbox_note") }}
            </p>
            <p
                v-else-if="props.connection?.environment === 'production'"
                class="rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800"
            >
                {{ $t("einvoice.production_note") }}
            </p>

            <form
                class="flex flex-col gap-4 rounded-xl border border-slate-200 bg-white px-4 py-3"
                @submit.prevent="save"
            >
                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <div>
                        <label for="environment" class="block text-sm font-medium text-slate-700">
                            {{ $t("einvoice.environment") }}
                        </label>
                        <select
                            id="environment"
                            v-model="form.environment"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        >
                            <option value="sandbox">
                                {{ $t("einvoice.environment_sandbox") }}
                            </option>
                            <option value="production">
                                {{ $t("einvoice.environment_production") }}
                            </option>
                        </select>
                    </div>
                    <div>
                        <label for="client_id" class="block text-sm font-medium text-slate-700">
                            {{ $t("einvoice.client_id") }}
                        </label>
                        <input
                            id="client_id"
                            v-model="form.client_id"
                            type="text"
                            autocomplete="off"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        />
                    </div>
                    <div>
                        <label for="client_secret" class="block text-sm font-medium text-slate-700">
                            {{ $t("einvoice.client_secret") }}
                        </label>
                        <input
                            id="client_secret"
                            v-model="form.client_secret"
                            type="password"
                            autocomplete="off"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        />
                    </div>
                    <div>
                        <label for="seller_tin" class="block text-sm font-medium text-slate-700">
                            {{ $t("einvoice.seller_tin") }}
                        </label>
                        <input
                            id="seller_tin"
                            v-model="form.seller_tin"
                            type="text"
                            inputmode="numeric"
                            maxlength="9"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        />
                    </div>
                    <div>
                        <label for="branch_id" class="block text-sm font-medium text-slate-700">
                            {{ $t("einvoice.branch_id") }}
                        </label>
                        <input
                            id="branch_id"
                            v-model="form.branch_id"
                            type="text"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        />
                    </div>
                    <div>
                        <label
                            for="webhook_secret"
                            class="block text-sm font-medium text-slate-700"
                        >
                            {{ $t("einvoice.webhook_secret") }}
                        </label>
                        <input
                            id="webhook_secret"
                            v-model="form.webhook_secret"
                            type="password"
                            autocomplete="off"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        />
                    </div>
                </div>
                <button
                    type="submit"
                    :disabled="form.processing"
                    class="self-start rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800 disabled:opacity-50"
                >
                    {{ $t("einvoice.connected") }}
                </button>
            </form>

            <div
                v-if="props.connection"
                class="flex flex-col gap-3 rounded-xl border border-slate-200 bg-white px-4 py-3"
            >
                <p class="text-sm text-slate-600">
                    {{ $t("einvoice.status") }}: {{ props.connection.status }}
                </p>
                <p v-if="props.connection.last_error" class="text-sm text-red-600">
                    {{ props.connection.last_error }}
                </p>
                <button
                    type="button"
                    :disabled="disconnectForm.processing"
                    class="self-start rounded-lg border border-red-300 px-4 py-2 text-sm font-medium text-red-700 hover:bg-red-50 disabled:opacity-50"
                    @click="disconnect"
                >
                    {{ $t("einvoice.disconnected") }}
                </button>
            </div>
        </div>
    </AppLayout>
</template>
