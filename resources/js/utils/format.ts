// Locale-aware formatting (F1.4, Baseline §16 §3.5).
//
// Money travels as decimal strings and is only converted to a number here,
// for display. Timestamps are stored UTC and shown in the business timezone
// (Africa/Cairo by default). Switching locale never mutates stored values —
// these functions only format for display.

export const BUSINESS_TIMEZONE = "Africa/Cairo";

// One numeral system app-wide (owner's call, Dec 2026): Western digits
// (0-9) with "." as the decimal separator, in both languages. Arabic
// formatting still drives the currency placement, grouping and month
// names, but `-u-nu-latn` forces the Latin numbering system, so money,
// quantities, dates and times no longer render ٤٨٫٧٨ next to a plain
// 148 in the same row.
function bcp47(locale: string): string {
    return locale === "ar" ? "ar-EG-u-nu-latn" : "en-GB";
}

// One date shape everywhere (owner's call): dd/mm/yyyy with Western
// digits in both languages, day first. The locale still drives the
// clock's AM/PM wording in formatDateTime.
export function formatDateTime(
    value: string | Date,
    locale: string,
    timeZone: string = BUSINESS_TIMEZONE,
): string {
    const date = new Date(value);
    const time = new Intl.DateTimeFormat(bcp47(locale), {
        hour: "numeric",
        minute: "2-digit",
        timeZone,
    }).format(date);

    return `${formatDate(date, locale, timeZone)}${locale === "ar" ? "،" : ","} ${time}`;
}

export function formatDate(
    value: string | Date,
    locale: string,
    timeZone: string = BUSINESS_TIMEZONE,
): string {
    const parts = new Intl.DateTimeFormat("en-GB", {
        day: "2-digit",
        month: "2-digit",
        year: "numeric",
        timeZone,
    }).formatToParts(new Date(value));
    const part = (type: string): string => parts.find((item) => item.type === type)?.value ?? "";
    void locale;

    return `${part("day")}/${part("month")}/${part("year")}`;
}

// Calendar dates are not instants. Keep the day first with Western digits
// and do not let the viewer's timezone move a statement date.
export function formatCalendarDate(value: string | null | undefined): string {
    if (!value) return "";
    const parts = /^(\d{4})-(\d{2})-(\d{2})$/.exec(value);
    return parts ? `${parts[3]}/${parts[2]}/${parts[1]}` : value;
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

/**
 * The one money format for the whole app (fix-v2 item 5): exactly
 * two decimals, half-up via Intl, for EGP and every other currency.
 * Storage stays DECIMAL(18,4) — this is display only, so a stored
 * "45.0000" renders "45.00", never "45.0000".
 *
 * `currency` defaults to EGP; pass null for a clean two-decimal
 * number without a currency symbol (list pages with no currency
 * prop). Null/undefined/empty/invalid values render a dash.
 * `locale` defaults to the locale the server rendered on
 * <html lang>.
 */
export function money(
    value: string | number | null | undefined,
    currency: string | null | undefined = "EGP",
    locale?: string,
): string {
    if (value === null || value === undefined || value === "" || Number.isNaN(Number(value))) {
        return "—";
    }

    const resolvedLocale =
        locale ??
        (typeof document !== "undefined" && document.documentElement.lang === "en" ? "en" : "ar");

    if (currency) {
        return formatMoney(String(value), currency, resolvedLocale);
    }

    return new Intl.NumberFormat(bcp47(resolvedLocale), {
        minimumFractionDigits: 2,
        maximumFractionDigits: 2,
    }).format(Number(value));
}

/**
 * A stored decimal ("6000.0000") as the plain number an input shows
 * ("6000"). Money is two decimals on screen everywhere; an input is
 * the raw value the owner edits, so it carries no trailing zeros.
 */
export function trimMoney(value: string | number | null | undefined): string {
    if (value === null || value === undefined || value === "") {
        return "";
    }

    const number = Number(value);

    return Number.isNaN(number) ? "" : String(number);
}
