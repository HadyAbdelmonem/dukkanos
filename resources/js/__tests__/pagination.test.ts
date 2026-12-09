import { describe, expect, it } from "vitest";
import { paginationLabel } from "../Components/pagination";

describe("paginationLabel", () => {
    it("maps Laravel Previous/Next labels to the translations", () => {
        expect(paginationLabel("&laquo; Previous", "السابق", "التالي")).toBe("السابق");
        expect(paginationLabel("Next &raquo;", "السابق", "التالي")).toBe("التالي");
        expect(paginationLabel("&laquo; Previous", "Previous", "Next")).toBe("Previous");
        expect(paginationLabel("Next &raquo;", "Previous", "Next")).toBe("Next");
    });

    it("keeps page numbers and ellipsis unchanged", () => {
        expect(paginationLabel("1", "السابق", "التالي")).toBe("1");
        expect(paginationLabel("12", "السابق", "التالي")).toBe("12");
        expect(paginationLabel("...", "السابق", "التالي")).toBe("...");
    });
});
