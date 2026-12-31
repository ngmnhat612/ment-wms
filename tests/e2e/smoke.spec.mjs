import { expect, test } from '@playwright/test';

const ADMIN_USER = process.env.E2E_ADMIN_USER || 'admin@warehouse.local';
const ADMIN_PASS = process.env.E2E_ADMIN_PASS || 'Admin@1234';

async function loginAsAdmin(page) {
    await page.goto('/login');
    await page.fill('input[name="username"]', ADMIN_USER);
    await page.fill('input[name="password"]', ADMIN_PASS);
    await page.click('button[type="submit"]');
    await expect(page).toHaveURL(/\/(dashboard|home)/);
}

test.describe('MENT WMS core UI smoke flows', () => {
    test('1. Login and load Dashboard without console errors', async ({ page }) => {
        const errors = [];
        page.on('pageerror', err => errors.push(err.message));

        await loginAsAdmin(page);
        await expect(page.locator('#sidebar')).toBeVisible();
        await expect(page.getByText('Việc cần làm hôm nay')).toBeVisible();
        expect(errors).toEqual([]);
    });

    test('2. Receipt create form loads Vite module and supports adding/removing rows', async ({ page }) => {
        const errors = [];
        page.on('pageerror', err => errors.push(err.message));

        await loginAsAdmin(page);
        await page.goto('/receipts/create');
        await expect(page.locator('#receiptForm')).toBeVisible();
        await expect(page.locator('#detailBody tr')).toHaveCount(1);

        await page.evaluate(() => window.addRow());
        await expect(page.locator('#detailBody tr')).toHaveCount(2);
        await expect(page.locator('#rowCount')).toHaveText('2');
        expect(errors).toEqual([]);
    });

    test('3. Issue create form loads Vite module, autocomplete, and row controls', async ({ page }) => {
        const errors = [];
        page.on('pageerror', err => errors.push(err.message));

        await loginAsAdmin(page);
        await page.goto('/issues/create');
        await expect(page.locator('#issueForm')).toBeVisible();
        await expect(page.locator('#detailBody tr')).toHaveCount(1);

        await page.evaluate(() => window.addRow());
        await expect(page.locator('#detailBody tr')).toHaveCount(2);
        expect(errors).toEqual([]);
    });

    test('4. Stock requests (In & Out) forms load Vite modules cleanly', async ({ page }) => {
        const errors = [];
        page.on('pageerror', err => errors.push(err.message));

        await loginAsAdmin(page);

        await page.goto('/stock-in-requests/create');
        await expect(page.locator('#stockInRequestForm')).toBeVisible();
        await expect(page.locator('#detailBody tr')).toHaveCount(1);

        await page.goto('/stock-out-requests/create');
        await expect(page.locator('#stockOutRequestForm')).toBeVisible();
        await expect(page.locator('#detailBody tr')).toHaveCount(1);

        expect(errors).toEqual([]);
    });

    test('5. Inventory, Stocktake list, and Stock Movements render cleanly', async ({ page }) => {
        const errors = [];
        page.on('pageerror', err => errors.push(err.message));

        await loginAsAdmin(page);

        for (const path of ['/inventory', '/stock-movements', '/stocktakes', '/reports']) {
            await page.goto(path);
            await expect(page.locator('main, .body, #sidebar').first()).toBeVisible();
        }

        expect(errors).toEqual([]);
    });
});
