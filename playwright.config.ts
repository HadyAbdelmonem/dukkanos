import { defineConfig } from "@playwright/test";

export default defineConfig({
    testDir: "tests/e2e",
    timeout: 30_000,
    retries: 0,
    workers: 1,
    use: {
        baseURL: process.env.E2E_BASE_URL ?? "http://127.0.0.1:8000",
    },
    webServer: {
        command: "php artisan serve --port=8000",
        url: "http://127.0.0.1:8000/health",
        reuseExistingServer: !process.env.CI,
        timeout: 120_000,
        env: {
            DB_CONNECTION: "sqlite",
            DB_DATABASE: "database/database.sqlite",
        },
    },
});
