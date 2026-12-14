import { expect, it } from "vitest";
import { loadLocaleMessages, localeKey, type LocaleLoader } from "../utils/localeMessages";

// The first paint waits for the translations, so it must fetch one
// language only: an Arabic session used to download the English file
// too (83 KB of brotli) before the app could mount.
function loaders(calls: string[]): Record<string, LocaleLoader> {
    const make =
        (lang: string): LocaleLoader =>
        async () => {
            calls.push(lang);

            return { default: { [`${lang}.key`]: `${lang} value` } };
        };

    return {
        [localeKey("ar")]: make("ar"),
        [localeKey("en")]: make("en"),
    };
}

it.each([1, 2, 3])("loads only the requested language (%i)", async () => {
    const calls: string[] = [];

    const messages = await loadLocaleMessages("ar", loaders(calls));

    expect(calls).toEqual(["ar"]);
    expect(messages).toEqual({ "ar.key": "ar value" });
});

it.each([1, 2, 3])("does not touch English for an Arabic session (%i)", async () => {
    const calls: string[] = [];

    await loadLocaleMessages("ar", loaders(calls));

    expect(calls).not.toContain("en");
});

it("accepts a language written with the php_ prefix", async () => {
    const calls: string[] = [];

    const messages = await loadLocaleMessages("php_ar", loaders(calls));

    expect(calls).toEqual(["ar"]);
    expect(messages).toEqual({ "ar.key": "ar value" });
});

it("returns nothing for a language the build has no file for", async () => {
    const calls: string[] = [];

    const messages = await loadLocaleMessages("fr", loaders(calls));

    expect(messages).toEqual({});
    expect(calls).toEqual([]);
});
