const { defineConfig } = require('@playwright/test');

module.exports = defineConfig({
  testDir: './specs',
  timeout: 60000,
  use: {
    baseURL: process.env.WP_BASE_URL || 'http://127.0.0.1:9400',
    headless: true,
  },
  reporter: [['list'], ['html', { open: 'never' }]],
});
