import { readonly, reactive } from "vue";

export interface Toast {
    id: number;
    message: string;
    type: "success" | "error" | "info";
}

// One shared toast list for the whole app (F1.4). No Pinia yet — a module
// reactive store is enough for toasts and keeps the shell dependency-free.
const toasts = reactive<Toast[]>([]);
let nextId = 1;

export function useToast() {
    function show(message: string, type: Toast["type"] = "info", timeout = 4000): number {
        const id = nextId++;
        toasts.push({ id, message, type });
        window.setTimeout(() => dismiss(id), timeout);
        return id;
    }

    function dismiss(id: number): void {
        const index = toasts.findIndex((toast) => toast.id === id);
        if (index !== -1) {
            toasts.splice(index, 1);
        }
    }

    function clear(): void {
        toasts.splice(0, toasts.length);
    }

    return { toasts: readonly(toasts), show, dismiss, clear };
}
