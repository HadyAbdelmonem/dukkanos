import { computed, ref } from "vue";

// Theme preference (visual redesign, Dec 2026).
//
// Stored in a first-party cookie rather than browser storage: the server
// renders <html> from it in app.blade.php, so the correct theme is on
// the page before the first paint (no white flash when the user opens
// the app at night) and it survives navigation, reloads and new tabs.
// A cookie also keeps the E1.9 rule intact — nothing authoritative is
// kept in browser storage, only the user's display preference.
export type Theme = "light" | "dark";

const COOKIE = "dukkanos_theme";
const ONE_YEAR = 60 * 60 * 24 * 365;

function readCookie(): Theme | null {
    if (typeof document === "undefined") {
        return null;
    }
    const match = document.cookie.split("; ").find((part) => part.startsWith(`${COOKIE}=`));
    if (!match) {
        return null;
    }
    const value = decodeURIComponent(match.slice(COOKIE.length + 1));
    return value === "dark" || value === "light" ? value : null;
}

function systemTheme(): Theme {
    if (typeof window === "undefined" || typeof window.matchMedia !== "function") {
        return "light";
    }
    return window.matchMedia("(prefers-color-scheme: dark)").matches ? "dark" : "light";
}

// The server already put the class on <html>; mirror it into the ref so
// the toggle starts in the right position without a re-paint.
function initialTheme(): Theme {
    if (typeof document !== "undefined" && document.documentElement.classList.contains("dark")) {
        return "dark";
    }
    return readCookie() ?? systemTheme();
}

const theme = ref<Theme>(initialTheme());

function applyTheme(next: Theme): void {
    if (typeof document === "undefined") {
        return;
    }
    const root = document.documentElement;
    root.classList.toggle("dark", next === "dark");
    root.dataset.theme = next;

    // The mobile browser chrome follows the theme too (Android Chrome
    // paints the address bar with this colour).
    const meta = document.querySelector('meta[name="theme-color"]');
    if (meta) {
        meta.setAttribute("content", next === "dark" ? "#0a1119" : "#f2f5f9");
    }
}

// Cross-tab sync: another tab flipping the theme repaints this one
// without a reload. BroadcastChannel where available; a focus /
// visibility re-read of the cookie covers the rest.
const channel =
    typeof window !== "undefined" && "BroadcastChannel" in window
        ? new BroadcastChannel("dukkanos-theme")
        : null;

if (typeof window !== "undefined") {
    channel?.addEventListener("message", (event: MessageEvent) => {
        if (event.data === "dark" || event.data === "light") {
            theme.value = event.data;
            applyTheme(event.data);
        }
    });
    const reread = (): void => {
        const stored = readCookie();
        if (stored !== null && stored !== theme.value) {
            theme.value = stored;
            applyTheme(stored);
        }
    };
    window.addEventListener("focus", reread);
    document.addEventListener("visibilitychange", () => {
        if (!document.hidden) {
            reread();
        }
    });
}

export function useTheme() {
    const isDark = computed(() => theme.value === "dark");

    function setTheme(next: Theme): void {
        theme.value = next;
        const secure = window.location.protocol === "https:" ? "; secure" : "";
        document.cookie = `${COOKIE}=${next}; path=/; max-age=${ONE_YEAR}; samesite=lax${secure}`;
        applyTheme(next);
        channel?.postMessage(next);
    }

    function toggleTheme(): void {
        setTheme(theme.value === "dark" ? "light" : "dark");
    }

    return { theme, isDark, setTheme, toggleTheme };
}
