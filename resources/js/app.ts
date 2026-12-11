import { createApp, h, type DefineComponent } from "vue";
import { createInertiaApp } from "@inertiajs/vue3";
import { resolvePageComponent } from "laravel-vite-plugin/inertia-helpers";
import { i18nVue } from "laravel-vue-i18n";
import "../css/app.css";
import { initMobileTables } from "./utils/mobileTables";

const appName = import.meta.env.VITE_APP_NAME ?? "DukkanOS";

// Phone layout for every data table (see utils/mobileTables.ts).
initMobileTables();

createInertiaApp({
    title: (title) => (title ? `${title} — ${appName}` : appName),
    resolve: (name) =>
        resolvePageComponent(
            `./Pages/${name}.vue`,
            import.meta.glob<DefineComponent>("./Pages/**/*.vue"),
        ),
    setup({ el, App, props, plugin }) {
        return (
            createApp({ render: () => h(App, props) })
                .use(plugin)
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
