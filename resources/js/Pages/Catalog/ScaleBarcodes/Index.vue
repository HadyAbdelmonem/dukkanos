<script setup lang="ts">
import { useForm } from "@inertiajs/vue3";
import AppLayout from "../../../Layouts/AppLayout.vue";

// Scale barcode settings (F3.10): the layout of a
// 13-digit scale barcode (prefix, item code, value,
// check digit) plus a test-parse box that runs the
// same parser the POS will call.
const props = defineProps<{
    business: { id: number; name: string };
    config: {
        prefixes: string[];
        item_code_length: number;
        item_code_position: number;
        value_field: string;
        value_decimals: number;
        check_digit: boolean;
    };
    parsed?: {
        product_id: number;
        product_name: string;
        item_code: string;
        value_field: string;
        value: string;
        quantity: string | null;
        line_total: string | null;
    } | null;
    parseError?: string | null;
}>();

const form = useForm({
    prefixes: props.config.prefixes.join(","),
    item_code_length: props.config.item_code_length,
    item_code_position: props.config.item_code_position,
    value_field: props.config.value_field,
    value_decimals: props.config.value_decimals,
    check_digit: props.config.check_digit,
});

const parseForm = useForm({
    barcode: "",
});

function submitSettings(): void {
    form.transform((data) => ({
        ...data,
        prefixes: data.prefixes
            .split(",")
            .map((prefix) => prefix.trim())
            .filter((prefix) => prefix !== ""),
    })).patch(`/businesses/${props.business.id}/catalog/scale-barcodes`, { preserveScroll: true });
}

function submitParse(): void {
    parseForm.post(`/businesses/${props.business.id}/catalog/scale-barcodes/parse`, {
        preserveScroll: true,
    });
}
</script>

<template>
    <AppLayout>
        <h1>{{ $t("catalog.scale_barcodes") }}</h1>

        <form @submit.prevent="submitSettings">
            <label>
                {{ $t("catalog.scale_prefixes") }}
                <input v-model="form.prefixes" type="text" />
            </label>
            <label>
                {{ $t("catalog.scale_item_code_length") }}
                <input v-model.number="form.item_code_length" type="number" min="1" max="8" />
            </label>
            <label>
                {{ $t("catalog.scale_item_code_position") }}
                <input v-model.number="form.item_code_position" type="number" min="0" max="8" />
            </label>
            <label>
                {{ $t("catalog.scale_value_field") }}
                <select v-model="form.value_field">
                    <option value="weight">{{ $t("catalog.scale_value_weight") }}</option>
                    <option value="price">{{ $t("catalog.scale_value_price") }}</option>
                </select>
            </label>
            <label>
                {{ $t("catalog.scale_value_decimals") }}
                <input v-model.number="form.value_decimals" type="number" min="0" max="4" />
            </label>
            <label>
                <input v-model="form.check_digit" type="checkbox" />
                {{ $t("catalog.scale_check_digit") }}
            </label>
            <button type="submit" :disabled="form.processing">
                {{ $t("app.actions.save") }}
            </button>
        </form>

        <h2>{{ $t("catalog.scale_test_parse") }}</h2>
        <form @submit.prevent="submitParse">
            <label>
                <input v-model="parseForm.barcode" type="text" />
            </label>
            <button type="submit" :disabled="parseForm.processing">
                {{ $t("catalog.scale_test_parse") }}
            </button>
        </form>
        <p v-if="props.parsed">{{ props.parsed.product_name }} — {{ props.parsed.value }}</p>
        <p v-if="props.parseError">{{ props.parseError }}</p>
    </AppLayout>
</template>
