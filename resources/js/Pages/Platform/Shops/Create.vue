<script setup lang="ts">
import { useForm } from "@inertiajs/vue3";
import { ref } from "vue";
import PlatformLayout from "../../../Layouts/PlatformLayout.vue";

// Create shop with owner account (Phase 17, F17.4): one form,
// one transaction. The idempotency key is fixed for this form
// instance, so a double submit or a retry creates one shop.
const props = defineProps<{
    activityPresets: string[];
    idempotencyKey: string;
}>();

const form = useForm({
    shop_name: "",
    activity_preset: props.activityPresets[0] ?? "general",
    subdomain: "",
    owner_name: "",
    owner_email: "",
    temporary_password: "",
    idempotency_key: props.idempotencyKey,
});

// Live slug availability (Phase 18, F18.1): the verdict comes
// from the server, not only client-side rules.
const slugCheck = ref<{ state: "idle" | "checking" | "ok" | "bad"; message: string }>({
    state: "idle",
    message: "",
});
let slugTimer: ReturnType<typeof setTimeout> | undefined;

function checkSlug(): void {
    clearTimeout(slugTimer);
    const slug = form.subdomain.trim().toLowerCase();

    if (slug === "") {
        slugCheck.value = { state: "idle", message: "" };
        return;
    }

    slugCheck.value = { state: "checking", message: "" };
    slugTimer = setTimeout(async () => {
        try {
            const response = await fetch(
                `/platform/shops/subdomain-available?subdomain=${encodeURIComponent(slug)}`,
                { headers: { Accept: "application/json" }, credentials: "same-origin" },
            );
            const data = (await response.json()) as { available: boolean; message: string };
            slugCheck.value = {
                state: data.available ? "ok" : "bad",
                message: data.message,
            };
        } catch {
            slugCheck.value = { state: "idle", message: "" };
        }
    }, 350);
}

function submit(): void {
    form.post("/platform/shops");
}
</script>

<template>
    <PlatformLayout>
        <div class="rounded-xl border border-slate-200 bg-white px-4 py-3">
            <h1 class="text-2xl font-bold">{{ $t("platform.create_shop") }}</h1>
            <p class="mt-0.5 text-sm text-slate-500">{{ $t("platform.create_shop_hint") }}</p>
        </div>

        <form
            class="flex flex-col gap-4 rounded-xl border border-slate-200 bg-white px-4 py-4"
            novalidate
            @submit.prevent="submit"
        >
            <div>
                <label for="shop_name" class="block text-sm font-medium text-slate-700">
                    {{ $t("platform.shop_name") }}
                </label>
                <input
                    id="shop_name"
                    v-model="form.shop_name"
                    type="text"
                    required
                    class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                />
                <p v-if="form.errors.shop_name" class="mt-1 text-sm text-red-600">
                    {{ form.errors.shop_name }}
                </p>
            </div>

            <div>
                <label for="activity_preset" class="block text-sm font-medium text-slate-700">
                    {{ $t("platform.activity_preset") }}
                </label>
                <select
                    id="activity_preset"
                    v-model="form.activity_preset"
                    class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                >
                    <option v-for="preset in props.activityPresets" :key="preset" :value="preset">
                        {{ $t(`platform.activity_${preset}`) }}
                    </option>
                </select>
                <p v-if="form.errors.activity_preset" class="mt-1 text-sm text-red-600">
                    {{ form.errors.activity_preset }}
                </p>
            </div>

            <div>
                <label for="subdomain" class="block text-sm font-medium text-slate-700">
                    {{ $t("platform.subdomain") }}
                </label>
                <input
                    id="subdomain"
                    v-model="form.subdomain"
                    type="text"
                    dir="ltr"
                    class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    @input="checkSlug"
                />
                <p class="mt-1 text-sm text-slate-500">{{ $t("platform.subdomain_hint") }}</p>
                <p v-if="slugCheck.state === 'checking'" class="mt-1 text-sm text-slate-500">
                    {{ $t("platform.subdomain_checking") }}
                </p>
                <p
                    v-else-if="slugCheck.message"
                    class="mt-1 text-sm"
                    :class="slugCheck.state === 'ok' ? 'text-emerald-700' : 'text-red-600'"
                >
                    {{ slugCheck.message }}
                </p>
                <p v-if="form.errors.subdomain" class="mt-1 text-sm text-red-600">
                    {{ form.errors.subdomain }}
                </p>
            </div>

            <div>
                <label for="owner_name" class="block text-sm font-medium text-slate-700">
                    {{ $t("platform.owner_name") }}
                </label>
                <input
                    id="owner_name"
                    v-model="form.owner_name"
                    type="text"
                    required
                    class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                />
                <p v-if="form.errors.owner_name" class="mt-1 text-sm text-red-600">
                    {{ form.errors.owner_name }}
                </p>
            </div>

            <div>
                <label for="owner_email" class="block text-sm font-medium text-slate-700">
                    {{ $t("platform.owner_email") }}
                </label>
                <input
                    id="owner_email"
                    v-model="form.owner_email"
                    type="email"
                    required
                    dir="ltr"
                    class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                />
                <p v-if="form.errors.owner_email" class="mt-1 text-sm text-red-600">
                    {{ form.errors.owner_email }}
                </p>
            </div>

            <div>
                <label for="temporary_password" class="block text-sm font-medium text-slate-700">
                    {{ $t("platform.temporary_password") }}
                </label>
                <input
                    id="temporary_password"
                    v-model="form.temporary_password"
                    type="text"
                    dir="ltr"
                    autocomplete="off"
                    class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                />
                <p class="mt-1 text-sm text-slate-500">
                    {{ $t("platform.temporary_password_hint") }}
                </p>
                <p v-if="form.errors.temporary_password" class="mt-1 text-sm text-red-600">
                    {{ form.errors.temporary_password }}
                </p>
            </div>

            <button
                type="submit"
                :disabled="form.processing"
                class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800 disabled:opacity-50"
            >
                {{ $t("platform.create") }}
            </button>
        </form>
    </PlatformLayout>
</template>
