import { expect, test } from "@playwright/test";

test("home page renders in Arabic RTL", async ({ page }) => {
    await page.goto("/");

    await expect(page.locator("html")).toHaveAttribute("lang", "ar");
    await expect(page.locator("html")).toHaveAttribute("dir", "rtl");
    await expect(page.locator("h1")).toBeVisible();
});

test("login page renders its form", async ({ page }) => {
    await page.goto("/login");

    await expect(page.locator('input[type="email"]')).toBeVisible();
    await expect(page.locator('input[type="password"]')).toBeVisible();
});

test("health endpoint answers", async ({ request }) => {
    const response = await request.get("/health");

    expect(response.status()).toBe(200);
});
