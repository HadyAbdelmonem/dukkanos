// Laravel's paginator labels arrive as "&laquo; Previous" /
// "Next &raquo;" / page numbers / "...". Rendering them as text
// garbles in RTL (raw entities, English, bidi reordering), so
// every list page maps them through here: Previous/Next become
// the translated app.previous / app.next, numbers stay as-is.
export function paginationLabel(label: string, previous: string, next: string): string {
    if (label.includes("Previous")) {
        return previous;
    }
    if (label.includes("Next")) {
        return next;
    }
    return label
        .replaceAll("&laquo;", "")
        .replaceAll("&raquo;", "")
        .replaceAll("«", "")
        .replaceAll("»", "")
        .trim();
}
