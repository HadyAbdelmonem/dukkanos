import { defineConfig } from "vitest/config";
import vue from "@vitejs/plugin-vue";

// DukkanOS frontend tests (F1.2). Vue SFC tests live in
// resources/js/__tests__/ so Vitest shares the Vue plugin with Vite.
export default defineConfig({
    plugins: [vue()],
    test: {
        environment: "jsdom",
        include: ["resources/js/__tests__/**/*.test.ts"],
    },
});
