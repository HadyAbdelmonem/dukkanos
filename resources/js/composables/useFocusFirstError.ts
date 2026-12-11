// Focus the first field with a server validation error (fix prompt v3,
// item 1). Create forms carry `novalidate`, so the browser never shows its
// own English tooltip — the server FormRequest errors render in Arabic next
// to each field, and the first invalid field gets focus via the post
// `onError` callback.
export function useFocusFirstError() {
    function focusFirstError(errors: Record<string, string>): void {
        for (const key of Object.keys(errors)) {
            // Nested keys (e.g. addresses.0.city) have no element of their
            // own; fall back to the top-level field, then to a name match.
            const candidates: (HTMLElement | null)[] = [
                document.getElementById(key),
                document.getElementById(key.split(".")[0]),
                // Dots are literal inside a quoted attribute value.
                document.querySelector<HTMLElement>(`[name="${key}"]`),
            ];
            const element = candidates.find(
                (candidate): candidate is HTMLElement => candidate !== null,
            );
            if (element) {
                element.focus();
                return;
            }
        }
    }

    return { focusFirstError };
}
