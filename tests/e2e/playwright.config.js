const path = require('path');
const {defineConfig} = require('@playwright/test');

module.exports = defineConfig({
  testDir: path.join(__dirname, 'specs'),
  fullyParallel: true,
  workers: 2,
  retries: 0,
  forbidOnly: !!process.env.CI,
  reporter: [
    ['list'],
    [
      'html',
      {
        open: 'never',
        outputFolder: path.join(__dirname, 'artifacts', 'report'),
      },
    ],
  ],
  use: {
    // The installed Google Chrome, which GitHub's runners ship too.
    channel: 'chrome',
    baseURL: process.env.WP_BASE_URL || 'http://localhost:8889',
    trace: 'retain-on-failure',
    screenshot: 'only-on-failure',
  },
  globalSetup: path.join(__dirname, 'global-setup.js'),
  outputDir: path.join(__dirname, 'artifacts', 'test-results'),
});
