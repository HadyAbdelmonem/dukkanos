<script setup lang="ts">
// «إرسال واتساب» (18 Dec 2026): hands the document's own PDF to the phone's
// share sheet, or, on a desktop, downloads it and opens WhatsApp with the
// message ready. Nothing is uploaded and nothing is sent for him — he
// presses send himself.
import { ref } from "vue";

const props = withDefaults(
    defineProps<{
        businessId: number;
        type: string;
        id: number;
        partyType?: string | null;
        partyId?: number | null;
    }>(),
    { partyType: null, partyId: null },
);

const busy = ref(false);
const error = ref<string | null>(null);
const asking = ref(false);
const phone = ref("");
const hint = ref<string | null>(null);
const shared = ref(false);

function shareUrl(): string {
    const query = new URLSearchParams();

    if (props.partyType) {
        query.set("party_type", props.partyType);
    }

    if (props.partyId) {
        query.set("party_id", String(props.partyId));
    }

    return `/businesses/${props.businessId}/documents/${props.type}/${props.id}/whatsapp?${query.toString()}`;
}

async function start(): Promise<void> {
    if (busy.value) {
        return;
    }

    busy.value = true;
    error.value = null;
    hint.value = null;
    shared.value = false;

    try {
        const response = await fetch(shareUrl(), { headers: { Accept: "application/json" } });

        if (!response.ok) {
            throw new Error(String(response.status));
        }

        const data = await response.json();

        if (!data.phone) {
            asking.value = true;
            return;
        }

        await send(data);
    } catch {
        error.value = "تعذّر تجهيز الملف — جرّب تاني.";
    } finally {
        busy.value = false;
    }
}

async function savePhone(): Promise<void> {
    error.value = null;

    try {
        const response = await fetch(
            `/businesses/${props.businessId}/documents/${props.type}/${props.id}/phone`,
            {
                method: "POST",
                headers: {
                    Accept: "application/json",
                    "Content-Type": "application/json",
                    "X-CSRF-TOKEN":
                        (document.querySelector('meta[name="csrf-token"]') as HTMLMetaElement | null)?.content ?? "",
                },
                body: JSON.stringify({
                    phone: phone.value,
                    party_type: props.partyType,
                    party_id: props.partyId,
                }),
            },
        );

        if (!response.ok) {
            throw new Error(String(response.status));
        }

        asking.value = false;
        await start();
    } catch {
        error.value = "الرقم ما اتحفظش — جرّب تاني.";
    }
}

async function send(data: {
    phone: string;
    message: string;
    pdfUrl: string;
    filename: string;
}): Promise<void> {
    const pdf = await fetch(data.pdfUrl, { credentials: "same-origin" });

    if (!pdf.ok) {
        throw new Error(String(pdf.status));
    }

    const blob = await pdf.blob();
    const file = new File([blob], data.filename, { type: "application/pdf" });
    const nav = navigator as Navigator & {
        canShare?: (data: { files: File[] }) => boolean;
        share?: (data: { files: File[]; text: string }) => Promise<void>;
    };

    if (nav.canShare && nav.canShare({ files: [file] }) && nav.share) {
        await nav.share({ files: [file], text: data.message });
        shared.value = true;

        return;
    }

    const url = URL.createObjectURL(blob);
    const link = document.createElement("a");
    link.href = url;
    link.download = data.filename;
    document.body.appendChild(link);
    link.click();
    link.remove();
    URL.revokeObjectURL(url);

    window.open(`https://wa.me/${data.phone}?text=${encodeURIComponent(data.message)}`, "_blank", "noopener");

    hint.value = "نزّلنا الملف — افتح واتساب، أرفق الملف، واضغط إرسال بنفسك.";
}
</script>

<template>
    <div class="flex flex-col gap-1 print:hidden">
        <button
            type="button"
            class="w-fit rounded-lg border border-emerald-300 px-4 py-2 text-sm font-medium text-emerald-800 hover:bg-emerald-50 disabled:opacity-50"
            :disabled="busy"
            @click="start"
        >
            {{ $t("app.send_whatsapp") }}
        </button>

        <div v-if="asking" class="flex flex-col gap-1">
            <label class="text-xs text-slate-600" for="wa_phone">
                {{ $t("app.whatsapp_phone_prompt") }}
            </label>
            <div class="flex gap-1">
                <input
                    id="wa_phone"
                    v-model="phone"
                    type="tel"
                    dir="ltr"
                    class="w-40 rounded-lg border border-slate-300 px-2 py-1 text-sm"
                />
                <button
                    type="button"
                    class="rounded-lg bg-emerald-700 px-3 py-1 text-sm font-medium text-white"
                    @click="savePhone"
                >
                    {{ $t("app.save") }}
                </button>
            </div>
        </div>

        <p v-if="hint" class="text-xs text-slate-600">{{ hint }}</p>
        <p v-if="shared" class="text-xs text-slate-600">{{ $t("app.whatsapp_share_hint") }}</p>
        <p v-if="error" class="text-xs text-red-700">{{ error }}</p>
    </div>
</template>
