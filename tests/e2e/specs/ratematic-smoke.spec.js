const { test, expect } = require('@playwright/test');

test.describe('Ratematic Smoke & RTL Checks', () => {
  test('homepage loads without PHP fatal errors', async ({ page }) => {
    const response = await page.goto('/');
    expect(response.status()).toBeLessThan(500);
    const bodyText = await page.textContent('body');
    expect(bodyText).not.toContain('Fatal error');
    expect(bodyText).not.toContain('Parse error');
  });
});
