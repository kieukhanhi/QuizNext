import { test, expect } from '@playwright/test';

test('real isolated login, employee create and logout', async ({ page }) => {
    const password = process.env.QUIZNEXT_BROWSER_PASSWORD;
    test.skip(!password || process.env.CI !== 'true', 'Requires disposable CI-only identity fixture');
    await page.goto('/login');
    await page.getByLabel('Tên đăng nhập').fill('browser-admin');
    await page.getByLabel('Mật khẩu', { exact: true }).fill(password!);
    await page.getByRole('button', { name: 'Đăng nhập', exact: true }).click();
    await expect(page).toHaveURL(/\/workspace$/);
    await page.getByRole('navigation', { name: 'Menu nghiệp vụ' }).getByRole('link', { name: 'Danh sách nhân viên' }).click();
    await page.getByRole('button', { name: 'Thêm nhân viên' }).click();
    await page.getByLabel('Mã nhân viên *').fill('BROWSER-SYN-001');
    await page.getByLabel('Họ và tên *').fill('Synthetic Browser Employee');
    await page.getByRole('button', { name: 'Lưu', exact: true }).click();
    await expect(page.getByText('Synthetic Browser Employee', { exact: true })).toBeVisible();
    await page.reload();
    await expect(page.getByText('Synthetic Browser Employee', { exact: true })).toBeVisible();
    await page.getByRole('button', { name: 'Đăng xuất' }).click();
    await expect(page).toHaveURL(/\/login$/);
    await page.goto('/admin/employees');
    await expect(page).toHaveURL(/\/login$/);
});
