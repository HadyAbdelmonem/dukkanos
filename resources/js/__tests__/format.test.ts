import { describe, expect, it } from "vitest";
import { formatDate, formatDateTime, formatMoney, formatNumber } from "../utils/format";

describe("format", () => {
    it("formats dates and numbers per locale", () => {
        const instant = "2026-12-01T10:30:00Z";

        expect(formatDate(instant, "en")).toContain("2026");
        expect(formatDate(instant, "ar")).not.toBe(formatDate(instant, "en"));
        expect(formatNumber(1234567, "en")).toBe("1,234,567");
        expect(formatNumber(1234567, "ar")).not.toBe("1,234,567");
    });

    it("formats EGP money from a decimal string in both locales", () => {
        const en = formatMoney("1250.50", "EGP", "en");
        expect(en).toContain("1,250.50");

        const ar = formatMoney("1250.50", "EGP", "ar");
        expect(ar).not.toBe(en);
    });

    it("shows the same instant in Africa/Cairo time", () => {
        // 10:30 UTC is 12:30 in Cairo (EET, UTC+2 in December).
        expect(formatDateTime("2026-12-01T10:30:00Z", "en")).toContain("12:30");
    });
});
