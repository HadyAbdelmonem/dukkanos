import { createApp, h, nextTick, type DefineComponent } from "vue";
import { createInertiaApp, router } from "@inertiajs/vue3";
import { resolvePageComponent } from "laravel-vite-plugin/inertia-helpers";
import { i18nVue, loadLanguageAsync } from "laravel-vue-i18n";
import "../css/app.css";
import { initMobileTables } from "./utils/mobileTables";
import { formatDate, formatDateTime } from "./utils/format";
import { scrollBehavior } from "./utils/scroll";
import { prefixShopPath } from "./utils/shopAddress";

const appName = import.meta.env.VITE_APP_NAME ?? "Dukkan";

// One date/time format for the whole app (owner's call, Dec 2026): every
// screen shows a timestamp day-first (12/12/2026، 1:32 م) instead
// of the raw ISO string the API carries. The active language comes from
// <html lang="...">, which the server renders from the session locale.
function activeLocale(): string {
    return (document.documentElement.lang || "ar").slice(0, 2);
}

function toDate(value: unknown): Date | null {
    if (value === null || value === undefined || value === "") {
        return null;
    }
    const date = value instanceof Date ? value : new Date(String(value));
    return Number.isNaN(date.getTime()) ? null : date;
}

function display(value: unknown, formatter: (date: Date, locale: string) => string): string {
    const date = toDate(value);
    if (date !== null) {
        // A plain YYYY-MM-DD is a calendar date, not an instant: never print
        // a clock time beside it (it would read as midnight UTC).
        if (typeof value === "string" && /^\d{4}-\d{2}-\d{2}$/.test(value)) {
            return formatDate(date, activeLocale());
        }
        return formatter(date, activeLocale());
    }
    return value === null || value === undefined || value === "" ? "—" : String(value);
}

// Phone layout for every data table (see utils/mobileTables.ts).
initMobileTables();

// Shop address (Phase 18): inside /s/<slug>, keep Inertia visits
// to /businesses/<id>/... under the same address. The server
// asserts slug == business on every such request (404 otherwise).
router.on("before", (event) => {
    const visit = event.detail.visit;
    const url = visit.url;
    const prefixed = prefixShopPath(window.location.pathname, url.pathname);

    if (prefixed !== url.pathname) {
        url.pathname = prefixed;
    }
});

// Inertia emits "error" for server validation, after updating the page.
// Scroll only to a visible validation summary, never to the training banner.
router.on("error", () => {
    void nextTick(() => {
        window.requestAnimationFrame(() => {
            const target = Array.from(document.querySelectorAll("[data-form-errors]")).find(
                (element) => element.getClientRects().length > 0,
            );
            target?.scrollIntoView({ behavior: scrollBehavior(), block: "center" });
        });
    });
});

// A deploy replaces hashed chunks. A tab that was already open still asks for
// the old names and gets a 404, which surfaces as a dead button. Vite reports
// that as vite:preloadError, so the page reloads once and picks up the new
// manifest instead of sitting there broken.
window.addEventListener("vite:preloadError", () => {
    // A short-lived cookie (not browser storage, per E1.9) stops a
    // reload loop when the fresh page still cannot load its chunks,
    // while letting a later deploy trigger one more reload.
    const key = "dukkanos_chunk_reload";
    const alreadyReloaded = document.cookie.split("; ").some((part) => part.startsWith(`${key}=`));
    if (!alreadyReloaded) {
        const secure = window.location.protocol === "https:" ? "; secure" : "";
        document.cookie = `${key}=1; path=/; max-age=60; samesite=lax${secure}`;
        window.location.reload();
    }
});

createInertiaApp({
    title: (title) => (title ? `${title} — ${appName}` : appName),
    resolve: (name) =>
        resolvePageComponent(
            `./Pages/${name}.vue`,
            import.meta.glob<DefineComponent>("./Pages/**/*.vue"),
        ),
    async setup({ el, App, props, plugin }) {
        const app = createApp({ render: () => h(App, props) });

        // $date / $datetime in every template: no per-page import, one format.
        app.config.globalProperties.$date = (value: unknown): string =>
            display(value, (date, locale) => formatDate(date, locale));
        app.config.globalProperties.$datetime = (value: unknown): string =>
            display(value, (date, locale) => formatDateTime(date, locale));

        const locale = activeLocale() === "en" ? "en" : "ar";
        const langs = import.meta.glob<{ default: Record<string, string> }>(
            "../../lang/php_*.json",
        );
        const resolve = (lang: string): Promise<{ default: Record<string, string> }> =>
            langs[`../../lang/${lang.startsWith("php_") ? lang : `php_${lang}`}.json`]?.() ??
            Promise.resolve({ default: {} });
        const fallback = resolve("en");
        const requested = locale === "en" ? fallback : resolve(locale);
        const [english, primary] = await Promise.all([fallback, requested]);
        const messages = { ...english.default, ...primary.default };
        app.use(plugin).use(i18nVue, {
            lang: locale,
            resolve: (lang: string) =>
                lang === locale || lang === `php_${locale}`
                    ? Promise.resolve({ default: messages })
                    : resolve(lang),
        });
        // The plugin loads asynchronously. Wait before mounting so slow
        // connections never paint raw translation keys on the login form.
        await loadLanguageAsync(locale);
        return app.mount(el);
    },
    progress: {
        color: "#0A1F44",
    },
});
