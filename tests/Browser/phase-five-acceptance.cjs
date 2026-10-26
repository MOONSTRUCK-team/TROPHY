'use strict';
// The runner owns the smoke navigation; the full journey is expanded in Task 2.
exports.run = async ({ browser, base }) => {
  const context = await browser.newContext();
  try {
    const page = await context.newPage();
    const response = await page.goto(base + '/opportunities');
    require('node:assert/strict').equal(response.status(), 200);
    await page.getByRole('heading', { name: 'Opportunities', exact: true }).waitFor();
  } finally { await context.close(); }
};
