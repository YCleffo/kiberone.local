import { defineConfig, devices } from '@playwright/test'

const baseURL = process.env.E2E_BASE_URL || 'http://localhost:5180'
const webServerCommand = process.env.E2E_WEB_SERVER_COMMAND

export default defineConfig({
    testDir: './e2e',
    globalSetup: './e2e/global-setup.js',
    globalTeardown: './e2e/global-teardown.js',
    timeout: 90000,
    expect: {
        timeout: 10000
    },
    fullyParallel: false,
    forbidOnly: Boolean(process.env.CI),
    retries: process.env.CI ? 1 : 0,
    workers: process.env.E2E_WORKERS ? Number(process.env.E2E_WORKERS) : 1,
    reporter: [['list']],
    use: {
        baseURL,
        trace: 'retain-on-failure',
        screenshot: 'only-on-failure',
        video: 'off',
        actionTimeout: 15000,
        navigationTimeout: 30000
    },
    projects: [
        {
            name: 'chromium',
            use: {
                ...devices['Desktop Chrome'],
                viewport: { width: 1440, height: 900 },
                launchOptions: {
                    args: ['--disable-extensions']
                }
            }
        }
    ],
    ...(webServerCommand
        ? {
              webServer: {
                  command: webServerCommand,
                  url: baseURL,
                  reuseExistingServer: !process.env.CI,
                  timeout: 120000
              }
          }
        : {})
})
