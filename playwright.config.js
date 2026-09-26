import { defineConfig } from '@playwright/test'

const port = process.env.MARCAI_PORT || '8081'

export default defineConfig({
    testDir: './tests/Browser',
    timeout: 45000,
    expect: { timeout: 8000 },
    fullyParallel: false,
    workers: 1,
    retries: 0,
    reporter: [['list']],
    use: {
        baseURL: `http://localhost:${port}`,
        channel: 'chrome',
        headless: true,
        screenshot: 'only-on-failure',
        trace: 'retain-on-failure',
        actionTimeout: 10000,
    },
})
