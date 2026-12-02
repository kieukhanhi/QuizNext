import { defineConfig } from '@playwright/test';

export default defineConfig({
    testDir: './tests/Browser',
    use: { baseURL: 'http://127.0.0.1:8000', browserName: 'chromium' },
    webServer: {
        command: 'php artisan serve --host=127.0.0.1 --port=8000',
        url: 'http://127.0.0.1:8000/up',
        reuseExistingServer: false,
        timeout: 30_000,
        env: {
            APP_ENV: 'local', APP_DEBUG: 'false',
            SESSION_DRIVER: 'file', CACHE_STORE: 'file', QUEUE_CONNECTION: 'sync',
            MAIL_MAILER: 'array', DB_CONNECTION: 'sqlite', DB_DATABASE: process.env.CI === 'true' && process.env.QUIZNEXT_BROWSER_DB ? process.env.QUIZNEXT_BROWSER_DB : ':memory:', DB_URL: '',
        },
    },
});
