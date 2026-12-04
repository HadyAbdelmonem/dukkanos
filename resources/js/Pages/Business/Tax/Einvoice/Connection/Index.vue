<script setup lang="ts">
import { useForm } from "@inertiajs/vue3";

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
    <div>
        <h1>{{ $t("einvoice.connection") }}</h1>
        <p>{{ $t("einvoice.subtitle") }}</p>

        <p v-if="props.connection?.environment === 'sandbox'">
            {{ $t("einvoice.sandbox_note") }}
        </p>
        <p v-else-if="props.connection?.environment === 'production'">
            {{ $t("einvoice.production_note") }}
        </p>

        <form @submit.prevent="save">
            <div>
                <label for="environment">{{ $t("einvoice.environment") }}</label>
                <select id="environment" v-model="form.environment">
                    <option value="sandbox">{{ $t("einvoice.environment_sandbox") }}</option>
                    <option value="production">{{ $t("einvoice.environment_production") }}</option>
                </select>
            </div>
            <div>
                <label for="client_id">{{ $t("einvoice.client_id") }}</label>
                <input id="client_id" v-model="form.client_id" type="text" autocomplete="off" />
            </div>
            <div>
                <label for="client_secret">{{ $t("einvoice.client_secret") }}</label>
                <input
                    id="client_secret"
                    v-model="form.client_secret"
                    type="password"
                    autocomplete="off"
                />
            </div>
            <div>
                <label for="seller_tin">{{ $t("einvoice.seller_tin") }}</label>
                <input
                    id="seller_tin"
                    v-model="form.seller_tin"
                    type="text"
                    inputmode="numeric"
                    maxlength="9"
                />
            </div>
            <div>
                <label for="branch_id">{{ $t("einvoice.branch_id") }}</label>
                <input id="branch_id" v-model="form.branch_id" type="text" />
            </div>
            <div>
                <label for="webhook_secret">{{ $t("einvoice.webhook_secret") }}</label>
                <input
                    id="webhook_secret"
                    v-model="form.webhook_secret"
                    type="password"
                    autocomplete="off"
                />
            </div>
            <button type="submit" :disabled="form.processing">
                {{ $t("einvoice.connected") }}
            </button>
        </form>

        <div v-if="props.connection">
            <p>{{ $t("einvoice.status") }}: {{ props.connection.status }}</p>
            <p v-if="props.connection.last_error">{{ props.connection.last_error }}</p>
            <button type="button" :disabled="disconnectForm.processing" @click="disconnect">
                {{ $t("einvoice.disconnected") }}
            </button>
        </div>
    </div>
</template>
