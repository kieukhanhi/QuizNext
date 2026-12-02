import { test, expect } from '@playwright/test';

test('core preview renders and calls the JSON endpoint', async ({ page }) => {
    await page.goto('/');
    await expect(page.getByRole('heading', { name: 'Laravel Core Framework' })).toBeVisible();
    await page.getByRole('button', { name: 'Kiểm tra kết nối' }).click();
    await expect(page.getByRole('status')).toHaveText('Kết nối nền tảng thành công');
});
