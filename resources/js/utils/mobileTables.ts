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
// are skipped: they live inside a `hidden md:block` wrapper. A table
// can also opt out explicitly with data-mobile-cards="off" (or an
// ancestor with data-no-mobile-cards).

function isPhone(): boolean {
    return window.matchMedia("(max-width: 767px)").matches;
}

// A table that is hidden on phones (or sits inside a wrapper that is)
// already has a phone layout of its own — leave it alone. The whole
// ancestor chain is checked, including responsive hide classes.
export function isHiddenOnPhone(table: HTMLTableElement): boolean {
    if (table.dataset.mobileCards === "off" || table.closest("[data-no-mobile-cards]")) {
        return true;
    }
    let node: HTMLElement | null = table;
    while (node !== null) {
        if (
            node.classList.contains("hidden") ||
            node.classList.contains("max-md:hidden") ||
            node.classList.contains("max-sm:hidden")
        ) {
            return true;
        }
        node = node.parentElement;
    }
    return false;
}

// Column headings, expanded for header colspans so a heading spanning
// two columns labels both. Only this table's own head counts — a
// nested table's headings must not leak into the outer one.
export function readLabels(table: HTMLTableElement): string[] {
    const headRows = table.querySelectorAll(":scope > thead > tr");
    const headRow = headRows[headRows.length - 1];
    if (!headRow) {
        return [];
    }
    const labels: string[] = [];
    for (const cell of Array.from(headRow.children)) {
        const text = (cell.textContent ?? "").replace(/\s+/g, " ").trim();
        const span = Math.max(1, (cell as HTMLTableCellElement).colSpan || 1);
        for (let i = 0; i < span; i += 1) {
            labels.push(text);
        }
    }
    return labels;
}

function stampRow(row: HTMLTableRowElement, labels: string[]): void {
    let column = 0;
    for (const cell of Array.from(row.children) as HTMLTableCellElement[]) {
        const span = Math.max(1, cell.colSpan || 1);
        // A row-header <th> and a full-width colspan cell label
        // themselves; everything else takes its column heading. The
        // column counter advances by the span either way, so one
        // wide cell cannot shift every later label.
        const label =
            cell.tagName !== "TD" || cell.hasAttribute("colspan") ? "" : (labels[column] ?? "");
        if (cell.tagName === "TD" && cell.getAttribute("data-label") !== label) {
            cell.setAttribute("data-label", label);
        }
        column += span;
    }
}

export function stampTable(table: HTMLTableElement): void {
    const labels = readLabels(table);
    if (labels.length < 2) {
        return;
    }

    const rows = table.querySelectorAll<HTMLTableRowElement>(
        ":scope > tbody > tr, :scope > tfoot > tr",
    );
    if (rows.length === 0) {
        return;
    }

    table
        .querySelectorAll(":scope > thead > tr > th")
        .forEach((th) => th.setAttribute("scope", "col"));

    for (const row of Array.from(rows)) {
        stampRow(row, labels);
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

// Only tables that actually changed get restamped. A cart edit used
// to rescan every table on the page; now the observer collects the
// affected tables (a mutation inside a table, or a subtree that
// brings a table with it) and stamps just those.
const dirty = new Set<HTMLTableElement>();
let timer: number | null = null;

function flush(): void {
    timer = null;
    if (!isPhone()) {
        dirty.clear();
        return;
    }
    for (const table of dirty) {
        if (table.isConnected && !isHiddenOnPhone(table)) {
            stampTable(table);
        }
    }
    dirty.clear();
}

function schedule(tables?: Iterable<HTMLTableElement>): void {
    if (tables) {
        for (const table of tables) {
            dirty.add(table);
        }
    }
    if (timer !== null) {
        return;
    }
    timer = window.setTimeout(() => {
        if (dirty.size === 0) {
            timer = null;
            stampAll();
        } else {
            flush();
        }
    }, 150);
}

function affectedTables(mutations: MutationRecord[]): HTMLTableElement[] {
    const found = new Set<HTMLTableElement>();
    for (const mutation of mutations) {
        const target =
            mutation.target instanceof Element ? mutation.target : mutation.target.parentElement;
        const owner = target?.closest("table");
        if (owner) {
            found.add(owner as HTMLTableElement);
        }
        for (const node of Array.from(mutation.addedNodes)) {
            if (node instanceof HTMLTableElement) {
                found.add(node);
            } else if (node instanceof Element) {
                node.querySelectorAll("table").forEach((table) => found.add(table));
            }
        }
    }
    return Array.from(found);
}

export function initMobileTables(): void {
    if (typeof window === "undefined") {
        return;
    }

    const start = (): void => {
        stampAll();

        // childList for row changes, characterData so a heading whose
        // text arrives with the translations restamps its own table
        // (no fixed timers guessing when i18n lands). Writing
        // data-label attributes is not observed, so stamping cannot
        // re-trigger the observer.
        const observer = new MutationObserver((mutations) => {
            const tables = affectedTables(mutations);
            if (tables.length > 0) {
                schedule(tables);
            }
        });
        const phoneQuery = window.matchMedia("(max-width: 767px)");
        const syncObserver = (): void => {
            if (phoneQuery.matches) {
                observer.observe(document.body, {
                    childList: true,
                    characterData: true,
                    subtree: true,
                });
                schedule();
            } else {
                observer.disconnect();
            }
        };
        syncObserver();
        phoneQuery.addEventListener("change", syncObserver);
    };

    if (document.readyState === "loading") {
        document.addEventListener("DOMContentLoaded", start);
    } else {
        start();
    }

    // A new Inertia page is a fresh set of tables with no labels yet.
    router.on("finish", () => schedule());
}
