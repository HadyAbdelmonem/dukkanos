// DukkanOS Prettier config (F1.2). Double quotes, semicolons, 4-space indent,
// print width 100 — matching the style the Laravel skeleton ships with.
// The Tailwind plugin sorts classes in markup; it does not change behaviour.
export default {
    semi: true,
    singleQuote: false,
    trailingComma: "all",
    printWidth: 100,
    tabWidth: 4,
    plugins: ["prettier-plugin-tailwindcss"],
};
