// Locale-aware display name for records that carry name_ar/name_en
// (products, cash accounts, payment methods, branches...). English UI
// shows the English name when the server sent one; Arabic UI — and
// any record without an English name — shows the Arabic name, never
// a blank.
export interface LocalizedNameLike {
    name?: string | null;
    name_ar?: string | null;
    name_en?: string | null;
}

export function activeLocale(): string {
    return typeof document !== "undefined" && document.documentElement.lang === "en" ? "en" : "ar";
}

export function localizedName(
    record: LocalizedNameLike | null | undefined,
    locale: string = activeLocale(),
): string {
    if (!record) {
        return "";
    }
    if (locale === "en" && record.name_en) {
        return record.name_en;
    }
    return record.name_ar ?? record.name ?? record.name_en ?? "";
}
