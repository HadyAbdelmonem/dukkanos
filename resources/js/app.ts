import { createApp, h, nextTick, type DefineComponent } from "vue";
import { createInertiaApp, router } from "@inertiajs/vue3";
import { resolvePageComponent } from "laravel-vite-plugin/inertia-helpers";
import { i18nVue } from "laravel-vue-i18n";
import "../css/app.css";
import { initMobileTables } from "./utils/mobileTables";
import { formatDate, formatDateTime } from "./utils/format";

const appName = import.meta.env.VITE_APP_NAME ?? "Dukkan";

// One date/time format for the whole app (owner's call, Dec 2026): every
// screen shows a timestamp the Arabic way (12 ديسمبر 2026، 1:32 م) instead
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

// A refused save must never look like a dead button (owner's rule, Dec 2026):
// the block that says why is marked data-form-errors, so one listener scrolls
// the reason into view wherever the user was standing when the server said no.
// The plain role="alert" fallback skips decorative banners such as the training
// notice, which is the first alert on many pages.
router.on("invalid", () => {
    void nextTick(() => {
        window.setTimeout(() => {
            const target =
                document.querySelector("[data-form-errors]") ??
                document.querySelector('[role="alert"]');
            target?.scrollIntoView({ behavior: "smooth", block: "center" });
        }, 60);
    });
});

// A deploy replaces hashed chunks. A tab that was already open still asks for
// the old names and gets a 404, which surfaces as a dead button. Vite reports
// that as vite:preloadError, so the page reloads once and picks up the new
// manifest instead of sitting there broken.
window.addEventListener("vite:preloadError", () => {
    const key = "dukkan:chunk-reload";
    if (window.sessionStorage.getItem(key) === null) {
        window.sessionStorage.setItem(key, String(Date.now()));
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
    setup({ el, App, props, plugin }) {
        const app = createApp({ render: () => h(App, props) });

        // $date / $datetime in every template: no per-page import, one format.
        app.config.globalProperties.$date = (value: unknown): string =>
            display(value, (date, locale) => formatDate(date, locale));
        app.config.globalProperties.$datetime = (value: unknown): string =>
            display(value, (date, locale) => formatDateTime(date, locale));

        return (
            app.use(plugin)
                // i18n (F1.4): translations come from the PHP lang/ files, converted
                // to JSON by the laravel-vue-i18n Vite plugin. The active language
                // is read from <html lang="...">, which the server renders from
                // the session locale; Arabic falls back to English for missing keys.
                .use(i18nVue, {
                    // The Vite plugin converts the PHP lang/ files to
                    // lang/php_{locale}.json (gitignored, regenerated on
                    // dev/build). Keys are dot-notation: $t('app.name').
                    resolve: async (lang: string) => {
                        const langs = import.meta.glob("../../lang/php_*.json");
                        return (await langs[`../../lang/php_${lang}.json`]()) as {
                            default: Record<string, string>;
                        };
                    },
                })
                .mount(el)
        );
    },
    progress: {
        color: "#0A1F44",
    },
});
