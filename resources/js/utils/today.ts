import { usePage } from "@inertiajs/vue3";

/**
 * The shop's today (18 Dec 2026): the server sends it in the branch
 * timezone, so a form never opens on yesterday's date because the
 * browser or the server clock is on UTC. Falls back to the browser's
 * own local date when the prop is missing (signed-out screens).
 */
export function businessToday(): string {
    let props: { today?: unknown } = {};

    try {
        props = usePage().props as { today?: unknown };
    } catch {
        // Called outside a page context: fall back to the browser clock.
    }

    if (typeof props.today === "string" && /^\d{4}-\d{2}-\d{2}$/.test(props.today)) {
        return props.today;
    }

    const now = new Date();
    const pad = (value: number): string => String(value).padStart(2, "0");

    return `${now.getFullYear()}-${pad(now.getMonth() + 1)}-${pad(now.getDate())}`;
}
