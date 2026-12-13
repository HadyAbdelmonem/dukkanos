// Keyboard maths for the customer/item comboboxes, shared by the
// sales, quotation and purchasing forms: arrows move the active
// option (wrapping), Home/End jump, anything else leaves it alone.
export function nextActiveIndex(current: number, count: number, key: string): number {
    if (count <= 0) {
        return -1;
    }
    switch (key) {
        case "ArrowDown":
            return current < 0 ? 0 : (current + 1) % count;
        case "ArrowUp":
            return current < 0 ? count - 1 : (current - 1 + count) % count;
        case "Home":
            return 0;
        case "End":
            return count - 1;
        default:
            return current;
    }
}

export function isComboboxNavKey(key: string): boolean {
    return key === "ArrowDown" || key === "ArrowUp" || key === "Home" || key === "End";
}
