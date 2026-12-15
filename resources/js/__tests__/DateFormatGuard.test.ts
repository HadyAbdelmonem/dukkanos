import { readdirSync, readFileSync } from "node:fs";
import { join } from "node:path";
import { describe, expect, it } from "vitest";

// Owner's call: every date on screen is dd/mm/yyyy. Native date/month
// inputs render the browser locale (mm/dd/yyyy), so pages must use
// DateField/MonthField/DateTimeField — the hidden native pickers live
// inside those components only. Month names are out too.
const root = join(process.cwd(), "resources/js");
const allowed = new Set(["Components/DateField.vue", "Components/MonthField.vue"]);

function vueFiles(dir: string): string[] {
    return readdirSync(dir, { withFileTypes: true }).flatMap((entry) => {
        const path = join(dir, entry.name);
        if (entry.isDirectory()) return vueFiles(path);
        return entry.name.endsWith(".vue") ? [path] : [];
    });
}

describe("date format guard", () => {
    it("has no native date inputs or month-name formats outside the date components", () => {
        const offenders: string[] = [];
        for (const file of vueFiles(root)) {
            const relative = file.slice(root.length + 1);
            if (allowed.has(relative)) continue;
            const source = readFileSync(file, "utf8");
            if (/type="(date|datetime-local|month)"/.test(source)) {
                offenders.push(`${relative}: native date input`);
            }
            if (/month:\s*"(long|short)"/.test(source)) {
                offenders.push(`${relative}: month-name format`);
            }
        }
        expect(offenders).toEqual([]);
    });
});
