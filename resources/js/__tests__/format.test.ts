import { describe, expect, it } from "vitest";
import { formatDate, formatDateTime, formatMoney, formatNumber, money } from "../utils/format";

describe("format", () => {
    it("formats dates and numbers per locale", () => {
        const instant = "2026-12-01T10:30:00Z";

        // One date shape everywhere: dd/mm/yyyy in both languages.
        expect(formatDate(instant, "en")).toBe("01/12/2026");
        expect(formatDate(instant, "ar")).toBe("01/12/2026");
        expect(formatNumber(1234567, "en")).toBe("1,234,567");
        // Owner's instruction (Dec 2026): every number is written with
        // Western digits in both languages, so the Arabic locale keeps
        // its date format but its figures match the English ones.
        expect(formatNumber(1234567, "ar")).toBe("1,234,567");
    });

    it("formats EGP money from a decimal string in both locales", () => {
        const en = formatMoney("1250.50", "EGP", "en");
        expect(en).toContain("1,250.50");

        const ar = formatMoney("1250.50", "EGP", "ar");
        expect(ar).toContain("1,250.50");
    });

    it("money() renders two decimals for EGP, never four", () => {
        expect(money("45.0000", "EGP", "en")).toContain("45.00");
        expect(money("45.0000", "EGP", "en")).not.toContain("45.0000");
        expect(money("102.6000", "EGP", "en")).toContain("102.60");
        expect(money(1250.5, "EGP", "en")).toContain("1,250.50");
        // No currency: clean two-decimal number (list pages).
        expect(money("45.0000", null, "en")).toBe("45.00");
        expect(money(null, "EGP", "en")).toBe("—");
        expect(money(undefined, "EGP", "en")).toBe("—");
        expect(money("", "EGP", "en")).toBe("—");
    });

    it("shows the same instant in Africa/Cairo time", () => {
        // 10:30 UTC is 12:30 in Cairo (EET, UTC+2 in December).
        expect(formatDateTime("2026-12-01T10:30:00Z", "en")).toContain("12:30");
    });
});
