import { router } from "@inertiajs/vue3";

// Mobile tables → labelled cards (visual redesign, Dec 2026).
//
// The app has ~100 data tables written for a desk screen. On a 390px
// phone an 8-column table is either a sideways scroll or an unreadable
// sliver, and the owner asked for neither: no screen may scroll
// sideways, and no column may be cut off. Rebuilding every table by
// hand would touch every page and risk each one; instead each table
// gets its column headings copied onto its cells as `data-label`, and
// one CSS rule (see app.css, "mobile cards") lays the rows out as
// stacked cards with the heading beside each value. The markup, the
// Vue bindings and the page logic are untouched — only attributes are
// added, so nothing can break.
//
// Tables that already have a hand-built phone version (the invoice,
// quotation and purchase line tables render as `line-card` articles)
// are skipped: they live inside a `hidden md:block` wrapper.

type LabelledTable = HTMLTableElement & { __labels?: string[] };

function isPhone(): boolean {
    return window.matchMedia("(max-width: 767px)").matches;
}

// A table that is hidden on phones (or sits inside a wrapper that is)
// already has a phone layout of its own — leave it alone.
function isHiddenOnPhone(table: HTMLTableElement): boolean {
    let node: HTMLElement | null = table;
    for (let depth = 0; node !== null && depth < 4; depth += 1) {
        if (node.classList.contains("hidden")) {
            return true;
        }
        node = node.parentElement;
    }
    return false;
}

function readLabels(table: LabelledTable): string[] {
    // Labels are re-read on every pass, not cached: the i18n bundle
    // arrives after the first render, so a cached label could keep a
    // raw translation key ("hr.name") on a card forever.
    const headers = Array.from(table.querySelectorAll("thead th"));
    const labels = headers.map((th) => (th.textContent ?? "").replace(/\s+/g, " ").trim());
    table.__labels = labels;
    return labels;
}

function stampTable(table: LabelledTable): void {
    const labels = readLabels(table);
    if (labels.length < 2) {
        return;
    }

    const rows = table.querySelectorAll("tbody tr");
    if (rows.length === 0) {
        return;
    }

    for (const row of Array.from(rows)) {
        const cells = Array.from(row.children).filter(
            (cell): cell is HTMLTableCellElement => cell.tagName === "TD",
        );
        cells.forEach((cell, index) => {
            const label = cell.hasAttribute("colspan") ? "" : (labels[index] ?? "");
            if (cell.getAttribute("data-label") !== label) {
                cell.setAttribute("data-label", label);
            }
        });
    }

    table.setAttribute("data-mobile-cards", "");
}

function stampAll(): void {
    if (!isPhone()) {
        return;
    }
    const tables = document.querySelectorAll<HTMLTableElement>("table");
    for (const table of Array.from(tables)) {
        if (isHiddenOnPhone(table)) {
            continue;
        }
        stampTable(table);
    }
}

let timer: number | null = null;

function schedule(): void {
    if (timer !== null) {
        return;
    }
    timer = window.setTimeout(() => {
        timer = null;
        stampAll();
    }, 150);
}

export function initMobileTables(): void {
    if (typeof window === "undefined") {
        return;
    }

    const start = (): void => {
        stampAll();

        // Pages re-render on their own (POS cart, invoice lines, filters).
        // Only child changes are observed, so writing the labels back
        // cannot re-trigger the observer.
        const observer = new MutationObserver(schedule);
        observer.observe(document.body, { childList: true, subtree: true });

        window.addEventListener("resize", schedule);

        // The translations arrive after the first paint; restamp once
        // they are in so no card keeps a raw key as its label.
        window.setTimeout(schedule, 400);
        window.setTimeout(schedule, 1200);
    };

    if (document.readyState === "loading") {
        document.addEventListener("DOMContentLoaded", start);
    } else {
        start();
    }

    // A new Inertia page is a fresh set of tables with no labels yet.
    router.on("finish", schedule);
}
