'use strict';
const fs = require('node:fs');
const path = require('node:path');
const assert = require('node:assert/strict');

exports.run = async ({ browser, base, dir, fixture, fixturePath }) => {
  const data = () => JSON.parse(fs.readFileSync(fixturePath, 'utf8'));
  const f = data();
  const errors = [];
  const contexts = [];
  async function actor() {
    const context = await browser.newContext({ viewport: { width: 1280, height: 900 } });
    contexts.push(context);
    await context.route('**/*', route => {
      const url = route.request().url();
      if (url.startsWith(base + '/') || /^(data|blob):/.test(url)) return route.continue();
      // Replace optional hosted fonts/avatar locally; never send fixture identities externally.
      if (new URL(url).hostname === 'fonts.bunny.net') return route.fulfill({ status: 200, contentType: 'text/css', body: '' });
      if (new URL(url).hostname === 'ui-avatars.com') return route.fulfill({ status: 200, contentType: 'image/svg+xml', body: '<svg xmlns="http://www.w3.org/2000/svg" width="40" height="40"><rect width="40" height="40" fill="#ddd"/></svg>' });
      errors.push('Unexpected external resource host: ' + new URL(url).hostname);
      return route.abort();
    });
    const page = await context.newPage();
    page.setDefaultTimeout(10000);
    page.on('pageerror', error => errors.push(error.message));
    page.on('console', message => { if (message.type() === 'error') errors.push(message.text()); });
    return page;
  }
  async function login(page, email, admin = false, navigate = true) {
    if (navigate) await page.goto(base + (admin ? '/admin/login' : '/login'));
    await page.locator('input[type=email]').fill(email);
    await page.locator('input[type=password]').fill(f.password);
    await page.getByRole('button', { name: admin ? 'Sign in' : 'Log in', exact: true }).click();
    await page.waitForURL(url => !/\/(login)$/.test(url.pathname));
  }
  async function screenshot(page, name, mobile = false) {
    if (mobile) await page.setViewportSize({ width: 390, height: 844 });
    await page.locator('main').waitFor();
    const overlay = page.locator('.fi-sidebar-close-overlay');
    if (await overlay.isVisible()) {
      await overlay.evaluate(element => element.click());
      await overlay.waitFor({ state: 'hidden' });
    }
    assert.equal(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1), true, name + ' document overflow');
    const dialog = page.locator('dialog[open]');
    if (await dialog.count()) {
      assert.equal(await dialog.evaluate(el => { const r = el.getBoundingClientRect(); return r.left >= 0 && r.right <= innerWidth + 1 && el.scrollWidth <= el.clientWidth + 1; }), true, name + ' dialog overflow');
    }
    const output = path.join(dir, name + '.png');
    await page.screenshot({ path: output, fullPage: true });
    fs.chmodSync(output, 0o600);
  }
  async function focusContained(page) {
    for (let i = 0; i < 12; i++) {
      await page.keyboard.press(i < 6 ? 'Tab' : 'Shift+Tab');
      assert.equal(await page.evaluate(() => document.querySelector('dialog[open]').contains(document.activeElement)), true, 'modal focus containment');
    }
  }
  async function submit(page, message) {
    await page.goto(base + '/mentors/' + f.profiles.mentor);
    const trigger = page.getByRole('button', { name: 'Request mentorship', exact: true });
    await trigger.click();
    await page.locator('dialog[open]').waitFor();
    await page.waitForFunction(() => document.activeElement?.id === 'request-support');
    await focusContained(page);
    await page.keyboard.press('Escape');
    await page.waitForFunction(() => !document.querySelector('dialog[open]') && document.activeElement?.textContent === 'Request mentorship');
    await trigger.click();
    await page.locator('#request-support').selectOption(String(f.catalogs.support_types[0]));
    await page.locator('#request-message').fill(message);
    await screenshot(page, 'request-modal-desktop');
    await screenshot(page, 'request-modal-mobile', true);
    await page.getByRole('button', { name: 'Send request', exact: true }).click();
    await page.getByRole('status').filter({ hasText: 'Request sent.' }).waitFor();
    assert.match(new URL(page.url()).pathname, /^\/mentors\/\d+\/requests$/);
    await screenshot(page, 'request-success-mobile');
    await page.locator('dialog[open]').getByRole('link', { name: 'My requests', exact: true }).click();
    await page.getByRole('heading', { name: 'My requests', exact: true }).waitFor();
    fixture('inspect');
    return data().requests.at(-1).id;
  }
  try {
    const admin = await actor();
    // Filament uses a different accessible email label from public authentication.
    await admin.goto(base + '/admin/login');
    await admin.locator('input[type=email]').fill(f.administrator);
    await admin.locator('input[type=password]').fill(f.password);
    await Promise.all([admin.waitForURL(base + '/admin'), admin.getByRole('button', { name: 'Sign in', exact: true }).click()]);
    await admin.goto(base + '/admin/mentor-reviews');
    await admin.getByRole('heading', { name: 'Waiting for review', exact: true }).waitFor();
    assert.equal(await admin.getByRole('heading', { name: f.names.pending, exact: true }).count(), 1);
    await screenshot(admin, 'admin-waiting-desktop');
    await admin.getByRole('link', { name: 'All mentors', exact: true }).click();
    await admin.locator('#mentor-filter-approval').selectOption('approved');
    await admin.locator('#mentor-filter-consent').selectOption('missing');
    await admin.getByRole('button', { name: 'Apply filters', exact: true }).click();
    await admin.getByRole('heading', { name: f.names['no-consent'], exact: true }).waitFor();
    assert.equal(await admin.getByRole('heading', { name: f.names.mentor, exact: true }).count(), 0);
    await screenshot(admin, 'admin-filtered-mobile', true);
    await admin.getByRole('link', { name: 'Review profile', exact: true }).click();
    await admin.getByRole('heading', { name: 'Review ' + f.names['no-consent'], exact: true }).waitFor();
    assert.match(new URL(admin.url()).pathname, /\/mentor-review\/\d+$/);
    await screenshot(admin, 'admin-full-review-mobile');
    await admin.getByRole('link', { name: 'Back to mentors', exact: true }).click();
    assert.equal(await admin.locator('#mentor-filter-approval').inputValue(), 'approved');
    assert.equal(await admin.locator('#mentor-filter-consent').inputValue(), 'missing');

    const requester = await actor();
    await requester.goto(base + '/mentors?search=' + encodeURIComponent(f.prefix));
    await requester.getByRole('heading', { name: f.names.mentor, exact: true }).waitFor();
    assert.equal((await requester.locator('body').innerText()).includes(f.prefix + '-mentor-contact@example.test'), false);
    await requester.locator('input[name="expertise[]"][value="' + f.catalogs.expertise_areas[0] + '"]').check();
    await requester.locator('input[name="expertise[]"][value="' + f.catalogs.expertise_areas[1] + '"]').check();
    assert.equal(await requester.getByRole('heading', { name: f.names.other, exact: true }).count(), 1, 'draft filter does not apply');
    await requester.getByRole('button', { name: 'Search', exact: true }).click();
    assert.equal(await requester.getByRole('heading', { name: f.names.other, exact: true }).count(), 0, 'expertise AND');
    await screenshot(requester, 'discovery-desktop');
    await screenshot(requester, 'discovery-mobile', true);
    await requester.getByRole('link', { name: 'Clear filters', exact: true }).click();
    assert.equal(new URL(requester.url()).search, '');
    await requester.locator('#mentor-search').fill(f.prefix);
    await requester.getByRole('button', { name: 'Search', exact: true }).click();
    await requester.locator('a[href="' + base + '/mentors/' + f.profiles.mentor + '"]').first().click();
    assert.equal((await requester.locator('body').innerText()).includes(f.prefix + '-mentor-contact@example.test'), false);
    await requester.getByRole('link', { name: 'Log in to request mentorship', exact: true }).click();
    assert.equal(new URL(requester.url()).searchParams.get('mentor'), String(f.profiles.mentor));
    await login(requester, f.student, false, false);
    await requester.waitForURL(base + '/mentors/' + f.profiles.mentor);
    const accepted = await submit(requester, 'I would like prototype advice. Željka 学生 <script>text only</script>');

    const mentor = await actor();
    await login(mentor, f.mentor);
    await mentor.goto(base + '/mentorship-requests/incoming');
    await mentor.locator('#incoming-' + accepted).getByRole('link', { name: 'Review request' }).click();
    await mentor.locator('dialog[open]').waitFor();
    assert.equal(await mentor.getByRole('heading', { name: 'Requester contact details' }).count(), 0);
    await focusContained(mentor);
    await mentor.keyboard.press('Escape');
    await mentor.waitForFunction(id => document.querySelector('#incoming-' + id + ' a') === document.activeElement, accepted);
    await mentor.locator('#incoming-' + accepted + ' a').click();
    await screenshot(mentor, 'incoming-desktop');
    await screenshot(mentor, 'incoming-mobile', true);
    await mentor.getByRole('button', { name: 'Accept request', exact: true }).click();
    await mentor.getByRole('heading', { name: 'Requester contact details' }).waitFor();
    await requester.goto(base + '/mentorship-requests/' + accepted);
    await requester.getByRole('heading', { name: 'Mentor contact details' }).waitFor();
    fixture('change-contact');
    await requester.reload();
    await requester.getByRole('link', { name: f.prefix + '-updated-contact@example.test', exact: true }).waitFor();
    await screenshot(requester, 'accepted-contact-mobile');

    const declined = await submit(requester, 'Second request for another project');
    await mentor.goto(base + '/mentorship-requests/incoming?request=' + declined);
    await mentor.locator('#decline-note').fill('Please try a specialist <script>text only</script> 学生');
    await mentor.getByRole('button', { name: 'Decline request', exact: true }).click();
    await mentor.locator('dialog[open]').getByText('Status: Declined', { exact: true }).waitFor();
    await requester.goto(base + '/mentorship-requests/' + declined);
    await requester.getByText('Please try a specialist <script>text only</script> 学生', { exact: true }).waitFor();
    await screenshot(requester, 'declined-mobile');
    const expired = await submit(requester, 'Third unanswered project');
    fixture('expire');
    await requester.goto(base + '/mentorship-requests/' + expired);
    await requester.getByText('This unanswered request has expired.', { exact: true }).waitFor();
    await requester.getByRole('link', { name: 'Explore mentors', exact: true }).waitFor();
    await screenshot(requester, 'expired-mobile');
    assert.deepEqual(errors, [], 'browser console/page errors');
    console.log('PASS full: admin review/back, explicit expertise search, login continuation, native dialogs/focus, accepted current contacts, decline and expiry; desktop/390px layouts');
  } finally {
    for (const context of contexts) await context.close();
  }
};
