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
        <div class="mx-auto flex w-full max-w-3xl flex-col gap-6">
            <div class="rounded-xl border border-slate-200 bg-white px-4 py-3">
                <h1 class="text-2xl font-bold">{{ $t("catalog.scale_barcodes") }}</h1>
            </div>

            <form
                class="flex flex-col gap-4 rounded-xl border border-slate-200 bg-white px-4 py-3"
                @submit.prevent="submitSettings"
            >
                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <div>
                        <label for="prefixes" class="block text-sm font-medium text-slate-700">
                            {{ $t("catalog.scale_prefixes") }}
                        </label>
                        <input
                            id="prefixes"
                            v-model="form.prefixes"
                            type="text"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        />
                    </div>
                    <div>
                        <label
                            for="item_code_length"
                            class="block text-sm font-medium text-slate-700"
                        >
                            {{ $t("catalog.scale_item_code_length") }}
                        </label>
                        <input
                            id="item_code_length"
                            v-model.number="form.item_code_length"
                            type="number"
                            min="1"
                            max="8"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        />
                    </div>
                    <div>
                        <label
                            for="item_code_position"
                            class="block text-sm font-medium text-slate-700"
                        >
                            {{ $t("catalog.scale_item_code_position") }}
                        </label>
                        <input
                            id="item_code_position"
                            v-model.number="form.item_code_position"
                            type="number"
                            min="0"
                            max="8"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        />
                    </div>
                    <div>
                        <label for="value_field" class="block text-sm font-medium text-slate-700">
                            {{ $t("catalog.scale_value_field") }}
                        </label>
                        <select
                            id="value_field"
                            v-model="form.value_field"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        >
                            <option value="weight">
                                {{ $t("catalog.scale_value_weight") }}
                            </option>
                            <option value="price">{{ $t("catalog.scale_value_price") }}</option>
                        </select>
                    </div>
                    <div>
                        <label
                            for="value_decimals"
                            class="block text-sm font-medium text-slate-700"
                        >
                            {{ $t("catalog.scale_value_decimals") }}
                        </label>
                        <input
                            id="value_decimals"
                            v-model.number="form.value_decimals"
                            type="number"
                            min="0"
                            max="4"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        />
                    </div>
                </div>
                <label class="flex items-center gap-2 text-sm font-medium text-slate-700">
                    <input
                        v-model="form.check_digit"
                        type="checkbox"
                        class="h-4 w-4 rounded border-slate-300"
                    />
                    {{ $t("catalog.scale_check_digit") }}
                </label>
                <p v-if="form.errors.prefixes" class="text-sm text-red-600">
                    {{ form.errors.prefixes }}
                </p>
                <p v-if="form.errors.item_code_length" class="text-sm text-red-600">
                    {{ form.errors.item_code_length }}
                </p>
                <p v-if="form.errors.item_code_position" class="text-sm text-red-600">
                    {{ form.errors.item_code_position }}
                </p>
                <p v-if="form.errors.value_field" class="text-sm text-red-600">
                    {{ form.errors.value_field }}
                </p>
                <p v-if="form.errors.value_decimals" class="text-sm text-red-600">
                    {{ form.errors.value_decimals }}
                </p>
                <p v-if="form.errors.check_digit" class="text-sm text-red-600">
                    {{ form.errors.check_digit }}
                </p>
                <button
                    type="submit"
                    :disabled="form.processing"
                    class="self-start rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800 disabled:opacity-50"
                >
                    {{ $t("app.actions.save") }}
                </button>
            </form>

            <h2 class="text-base font-semibold">{{ $t("catalog.scale_test_parse") }}</h2>
            <form
                class="flex flex-col gap-4 rounded-xl border border-slate-200 bg-white px-4 py-3"
                @submit.prevent="submitParse"
            >
                <div>
                    <label for="parse_barcode" class="block text-sm font-medium text-slate-700">
                        {{ $t("catalog.barcode") }}
                    </label>
                    <input
                        id="parse_barcode"
                        v-model="parseForm.barcode"
                        type="text"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    />
                </div>
                <p v-if="parseForm.errors.barcode" class="text-sm text-red-600">
                    {{ parseForm.errors.barcode }}
                </p>
                <button
                    type="submit"
                    :disabled="parseForm.processing"
                    class="self-start rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800 disabled:opacity-50"
                >
                    {{ $t("catalog.scale_test_parse") }}
                </button>
            </form>
            <p
                v-if="props.parsed"
                class="rounded-xl border border-slate-200 bg-white px-4 py-3 text-sm"
            >
                {{ props.parsed.product_name }} — {{ $t("catalog.scale_item_code") }}:
                {{ props.parsed.item_code }} — {{ $t("catalog.scale_value") }}:
                {{ props.parsed.value }}
                <span v-if="props.parsed.quantity !== null">
                    — {{ $t("catalog.scale_quantity") }}: {{ props.parsed.quantity }}
                </span>
                <span v-if="props.parsed.line_total !== null">
                    — {{ $t("catalog.scale_line_total") }}: {{ props.parsed.line_total }}
                </span>
            </p>
            <p v-if="props.parseError" class="text-sm text-red-600">{{ props.parseError }}</p>
        </div>
    </AppLayout>
</template>
