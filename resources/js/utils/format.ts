// Locale-aware formatting (F1.4, Baseline §16 §3.5).
//
// Money travels as decimal strings and is only converted to a number here,
// for display. Timestamps are stored UTC and shown in the business timezone
// (Africa/Cairo by default). Switching locale never mutates stored values —
// these functions only format for display.

// E1.2 PROOF BREAK (typecheck) — deliberately wrong type annotation.
export const BUSINESS_TIMEZONE: number = "Africa/Cairo";

function bcp47(locale: string): string {
    return locale === "ar" ? "ar-EG" : "en-GB";
}

export function formatDateTime(
    value: string | Date,
    locale: string,
    timeZone: string = BUSINESS_TIMEZONE,
): string {
    return new Intl.DateTimeFormat(bcp47(locale), {
        dateStyle: "medium",
        timeStyle: "short",
        timeZone,
    }).format(new Date(value));
}

export function formatDate(
    value: string | Date,
    locale: string,
    timeZone: string = BUSINESS_TIMEZONE,
): string {
    return new Intl.DateTimeFormat(bcp47(locale), {
        dateStyle: "medium",
        timeZone,
    }).format(new Date(value));
}

export function formatNumber(value: number, locale: string): string {
    return new Intl.NumberFormat(bcp47(locale)).format(value);
}

export function formatMoney(amount: string, currency: string, locale: string): string {
    return new Intl.NumberFormat(bcp47(locale), {
        style: "currency",
        currency,
        minimumFractionDigits: 2,
        maximumFractionDigits: 2,
    }).format(Number(amount));
}
