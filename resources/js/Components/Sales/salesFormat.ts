// Shared display formatting for the sales pages (Phase B2). Money and
// dates go through utils/format.ts; the active locale is the one the
// server rendered on <html lang> (see app.ts). Amounts stay decimal
// strings until this display step.
import { formatDate, formatDateTime, money as formatMoneyValue } from "../../utils/format";

export function salesLocale(): string {
    return document.documentElement.lang === "en" ? "en" : "ar";
}

export function money(
    amount: string | number | null | undefined,
    currency?: string | null,
): string {
    // One money format app-wide (utils/format.ts): two decimals.
    // No currency prop on the list pages: clean 2-decimal number
    // instead of the raw 1234.0000 decimal string.
    return formatMoneyValue(amount, currency ?? null, salesLocale());
}

export function dateOnly(value: string | null | undefined): string {
    if (!value) {
        return "—";
    }
    const parsed = new Date(value);
    return Number.isNaN(parsed.getTime()) ? value : formatDate(parsed, salesLocale());
}

export function dateTime(value: string | null | undefined): string {
    if (!value) {
        return "—";
    }
    const parsed = new Date(value);
    return Number.isNaN(parsed.getTime()) ? value : formatDateTime(parsed, salesLocale());
}

export function quantity(value: string | number | null | undefined): string {
    if (value === null || value === undefined || value === "") {
        return "—";
    }
    // Western digits in both languages (see utils/format.ts bcp47).
    return new Intl.NumberFormat(salesLocale() === "ar" ? "ar-EG-u-nu-latn" : "en-GB", {
        maximumFractionDigits: 3,
    }).format(Number(value));
}
