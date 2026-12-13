// One place decides smooth vs instant scrolling, honouring the OS
// reduced-motion setting (the CSS rule cannot reach scrollIntoView).
export function scrollBehavior(): ScrollBehavior {
    return typeof window !== "undefined" &&
        typeof window.matchMedia === "function" &&
        window.matchMedia("(prefers-reduced-motion: reduce)").matches
        ? "auto"
        : "smooth";
}
