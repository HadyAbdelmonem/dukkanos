import js from "@eslint/js";
import globals from "globals";
import tseslint from "typescript-eslint";
import pluginVue from "eslint-plugin-vue";
import eslintConfigPrettier from "eslint-config-prettier";

// DukkanOS ESLint flat config (F1.2). Prettier owns formatting:
// eslint-config-prettier (last) disables every ESLint rule that would
// conflict with it. Vue + TypeScript, Vite 8.
export default tseslint.config(
    {
        ignores: ["public/build/**", "node_modules/**", "vendor/**", "storage/**"],
    },
    js.configs.recommended,
    ...tseslint.configs.recommended,
    ...pluginVue.configs["flat/recommended"],
    eslintConfigPrettier,
    {
        languageOptions: {
            globals: {
                ...globals.browser,
                ...globals.node,
            },
        },
    },
    {
        files: ["resources/js/**/*.{ts,vue}"],
        languageOptions: {
            parserOptions: {
                parser: tseslint.parser,
                ecmaVersion: "latest",
                sourceType: "module",
            },
        },
        rules: {
            // Single-word page names (e.g. Welcome) are fine in this app.
            "vue/multi-word-component-names": "off",
            "@typescript-eslint/no-unused-vars": [
                "error",
                { argsIgnorePattern: "^_", varsIgnorePattern: "^_" },
            ],
        },
    },
);
