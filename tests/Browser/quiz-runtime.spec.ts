import {test,expect} from '@playwright/test';

test('employee saves, reloads and submits a real synthetic attempt', async ({page})=>{
    const password=process.env.QUIZNEXT_BROWSER_PASSWORD;
    test.skip(!password||process.env.CI!=='true','Requires isolated CI fixture');
    await page.goto('/login');
    await page.getByLabel('Tên đăng nhập').fill('browser-quiz');
    await page.getByLabel('Mật khẩu',{exact:true}).fill(password!);
    await page.getByRole('button',{name:'Đăng nhập',exact:true}).click();
    await expect(page).toHaveURL(/\/workspace$/);
    await page.getByRole('navigation',{name:'Menu nghiệp vụ'}).getByRole('link',{name:'Bài thi của tôi'}).click();
    await page.getByRole('button',{name:'Bắt đầu / tiếp tục'}).click();
    await expect(page.getByText('Synthetic runtime question',{exact:true})).toBeVisible();
    const option=page.getByRole('radio',{name:'Synthetic option A'});
    await option.check();
    await expect(page.getByText('Đã lưu trên server.',{exact:true})).toBeVisible();
    await page.reload();
    await expect(option).toBeChecked();
    await page.getByRole('button',{name:'Nộp bài',exact:true}).click();
    await page.getByRole('button',{name:'Xác nhận nộp'}).click();
    await expect(page.getByText('Lượt thi đã kết thúc')).toBeVisible();
    await expect(page.getByText('Điểm chưa được phát hành.')).toBeVisible();
    await page.reload();
    await expect(page.getByText('Lượt thi đã kết thúc')).toBeVisible();
});
