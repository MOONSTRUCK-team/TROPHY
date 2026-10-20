'use strict';

const fs = require('node:fs');
const path = require('node:path');
const assert = require('node:assert/strict');

// Called only by the guarded runner. This file neither launches a server nor installs tools.
async function run({ browser, base, dir, fixture, fixturePath }) {
  let data = JSON.parse(fs.readFileSync(fixturePath, 'utf8'));
  const refresh = action => { fixture(action); data = JSON.parse(fs.readFileSync(fixturePath, 'utf8')); return data; };
  const errors = [];
  const contexts = [];
  const evidence = new Set();
  const widths = [390, 768, 1280];
  const contract = JSON.parse(fs.readFileSync(path.resolve(__dirname, '../../.planning/phases/03-mentor-onboarding-and-consent/03-UI-COVERAGE.json'), 'utf8'));
  const covered = (element, ...categories) => categories.forEach(category => evidence.add(`${element}:${category}`));
  const pageFor = async () => {
    const context = await browser.newContext({ viewport: { width: 1280, height: 1000 } });
    contexts.push(context);
    // All browser traffic must stay local, including font/script/image requests.
    await context.route('**/*', route => {
      const url = new URL(route.request().url());
      return url.origin === base || ['data:', 'blob:'].includes(url.protocol) ? route.continue() : route.abort();
    });
    const page = await context.newPage();
    page.setDefaultTimeout(12000);
    page.setDefaultNavigationTimeout(12000);
    page.on('pageerror', error => errors.push(error.message));
    return page;
  };
  const text = (page, value) => page.getByText(value, { exact: false }).first().waitFor();
  const button = (page, name) => page.getByRole('button', { name, exact: true });
  const native = async (page, name) => {
    await Promise.all([page.waitForNavigation(), button(page, name).click()]);
  };
  const wire = async (page, locator) => {
    const response = page.waitForResponse(response => response.request().method() === 'POST' && response.url().includes('/livewire'));
    await locator.click();
    assert.equal((await response).ok(), true, 'Livewire action failed');
    await page.waitForFunction(() => !Array.from(document.querySelectorAll('[wire\\:loading]'))
      .some(element => getComputedStyle(element).display !== 'none' && element.getClientRects().length));
  };
  const errorFocus = async (page, fieldId) => {
    await page.waitForFunction(() => document.activeElement?.classList.contains('form-errors'));
    const summary = page.locator('.form-errors');
    await summary.getByText('Please correct the following fields.', { exact: true }).waitFor();
    const link = summary.locator(`a[href="#${fieldId}"]`).first();
    await link.focus();
    await page.keyboard.press('Enter');
    assert.equal(await page.locator('#'+fieldId).evaluate(element => element === document.activeElement), true, `Error link focuses ${fieldId}`);
    assert.deepEqual(await summary.locator('a').evaluateAll(anchors => anchors.filter(anchor => !document.getElementById(anchor.hash.slice(1))).map(anchor => anchor.hash)), [], 'Every summary link has a real field destination');
  };
  const login = async (page, email, admin = false) => {
    await page.goto(base + (admin ? '/admin/login' : '/login'));
    await page.locator('input[type=email]').fill(email);
    await page.locator('input[type=password]').fill(data.password);
    await Promise.all([page.waitForURL(admin ? /\/admin$/ : /\/account\/mentor-profile$/), page.locator('button[type=submit]').click()]);
  };
  const snapshot = async (page, name, elements = []) => {
    for (const width of widths) {
      await page.setViewportSize({ width, height: 1000 });
      const overlay = page.locator('.fi-sidebar-close-overlay');
      if (await overlay.isVisible()) await overlay.evaluate(element => element.click());
      assert.equal(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1), true, `${name}: document overflow at ${width}`);
      assert.equal(await page.locator('main').count(), 1, `${name}: main landmark`);
      assert.equal(await page.locator('h1').count(), 1, `${name}: one page heading`);
      const smallTargets = await page.locator('.mentor-admin-content input:not([type=hidden]), .mentor-admin-content select, .mentor-admin-content textarea, .mentor-admin-content button').evaluateAll(nodes => nodes.filter(node => {
        const rect = node.getBoundingClientRect();
        return rect.width > 0 && rect.height > 0 && (rect.width < 44 || rect.height < 44);
      }).map(node => node.id || node.textContent.trim()));
      assert.deepEqual(smallTargets, [], `${name}: custom admin controls have 44px targets at ${width}`);
      const headings = await page.locator('.mentor-admin-content h2').evaluateAll(nodes => nodes.map(node => {
        const style = getComputedStyle(node); return [style.fontSize, style.fontWeight];
      }));
      assert.equal(headings.every(([size, weight]) => size === '24px' && weight === '600'), true, `${name}: custom admin heading roles`);
      for (const selector of elements) {
        const clipped = await page.locator(selector).evaluateAll(nodes => nodes.some(node => {
          const style = getComputedStyle(node);
          return ['hidden', 'clip'].includes(style.overflowY) && node.scrollHeight > node.clientHeight + 1;
        }));
        assert.equal(clipped, false, `${name}: clipped explanation/control at ${width}`);
      }
      const file = path.join(dir, `${name}-${width}.png`);
      await page.screenshot({ path: file, fullPage: true });
      fs.chmodSync(file, 0o600);
    }
    console.log(`PASS responsive state: ${name}`);
  };
  const profileState = email => refresh('inspect').profiles[email];
  const assertPrivate = async page => {
    const html = await page.content();
    assert.equal(html.includes('PRIVATE INTERNAL'), false, 'Internal note leaked to mentor');
    assert.equal(/name=["'](?:token|generation)["']/.test(html), false, 'Bearer rendered in form');
  };
  const requiredFields = async (page, suffix) => {
    for (const [key, value] of Object.entries({ full_name: `Željka 学生 ${suffix}`, organization: 'Research '.repeat(25), job_title: 'Mentor',
      biography: 'Unicode mentoring — iskustvo. '.repeat(85), contact_email: data.prefix + '-private@example.test', contact_phone: '+381 11 123456' })) {
      await page.locator('#' + key).fill(value);
    }
    for (const field of ['expertise_areas', 'industry_domains', 'support_types']) {
      for (const id of data.catalogs[field]) await page.locator(`#${field}-${id}`).check();
    }
  };
  const review = async (admin, name) => {
    await admin.goto(base + '/admin/mentor-reviews');
    const row = admin.locator('li').filter({ has: admin.locator('dd', { hasText: name }) }).filter({ has: button(admin, 'Review profile') });
    assert.equal(await row.count(), 1, 'Exactly one named review record');
    await wire(admin, row.getByRole('button', { name: 'Review profile', exact: true }));
    await text(admin, 'Profile version');
    return admin.locator('section[aria-labelledby="review-detail-heading"]');
  };

  try {
    const admin = await pageFor();
    await login(admin, data.administrator, true);
    for (const [route, message] of [['mentor-reviews', 'No profiles await review.'], ['mentor-invitations', 'No invitations yet.'], ['create-mentor', 'No activations yet.'], ['mentor-taxonomies', 'No categories yet.']]) {
      await admin.goto(base + '/admin/' + route);
      await text(admin, message);
      await snapshot(admin, 'empty-' + route);
    }
    covered('E2', 'empty', 'zero-one-many');
    covered('E3', 'empty');
    covered('E4', 'empty', 'zero-one-many');

    await admin.goto(base + '/admin/mentor-invitations');
    await admin.locator('#invitation-full-name').fill('One invited mentor');
    await admin.locator('#invitation-email').fill(data.prefix+'-one-invite@example.test');
    await wire(admin, button(admin, 'Send invitation'));
    await text(admin, 'Email submission is tracked separately.');
    assert.equal(await admin.locator('section[aria-labelledby="invitations-heading"] > ul > li').count(), 1);
    await snapshot(admin, 'one-invitation');
    await admin.goto(base + '/admin/create-mentor');
    await admin.locator('#create-mentor-name').fill('One created mentor');
    await admin.locator('#create-mentor-email').fill(data.prefix+'-one-activation@example.test');
    await wire(admin, button(admin, 'Create mentor and send activation'));
    await text(admin, 'The account is Invited');
    assert.equal(await admin.locator('section[aria-labelledby="activations-heading"] > article').count(), 1);
    await snapshot(admin, 'one-activation');

    refresh('draft');
    const mentor = await pageFor();
    await login(mentor, data.draft);
    assert.equal(await mentor.locator('#full_name').inputValue(), '');
    assert.equal(await mentor.locator('#public_display_consent').isChecked(), false);
    await text(mentor, 'Categories are being prepared. You can save your progress now.');
    assert.equal(await button(mentor, 'Save profile').count(), 1);
    assert.equal(await button(mentor, 'Submit').count(), 0);
    for (const heading of ['Professional details', 'Expertise and support', 'Private contact details', 'Public-display consent']) await mentor.getByRole('heading', { name: heading, exact: true }).waitFor();
    await text(mentor, 'Saving a complete profile with confirmed email and public-display consent sends it for review automatically.');
    await snapshot(mentor, 'empty-profile', ['.completion-notice', '.checkbox-row']);
    const missing = mentor.locator('.completion-notice a[href="#organization"]');
    await missing.click();
    assert.equal(await mentor.locator('#organization').evaluate(element => element === document.activeElement), true, 'Missing-field anchor must focus input');
    await mentor.locator('#full_name').fill('Partial mentor');
    await native(mentor, 'Save profile');
    await text(mentor, 'Your profile is incomplete.');
    assert.equal(await mentor.locator('#full_name').inputValue(), 'Partial mentor');
    await snapshot(mentor, 'partial-profile');
    covered('E1', 'empty', 'partial', 'zero-one-many');

    // Empty -> one -> many taxonomy records, through the actual administrator form.
    await admin.goto(base + '/admin/mentor-taxonomies');
    await admin.locator('form.account-form').evaluate(form => { form.noValidate = true; });
    await wire(admin, button(admin, 'Save category'));
    await admin.locator('#category-name-error').waitFor();
    assert.equal(await admin.locator('#category-name').getAttribute('aria-invalid'), 'true');
    await errorFocus(admin, 'category-name');
    // Repeating the same invalid action updates an existing summary, rather than mounting a new one.
    await admin.locator('form.account-form').evaluate(form => { form.noValidate = true; });
    await wire(admin, button(admin, 'Save category'));
    await errorFocus(admin, 'category-name');
    await admin.locator('#category-name').fill(data.prefix + ' Browser category');
    let release;
    const blocked = new Promise(resolve => { release = resolve; });
    let captured;
    const arrived = new Promise(resolve => { captured = resolve; });
    const delay = async route => { captured(); await blocked; await route.continue(); };
    const livewireRoute = /\/livewire(?:-[^/]+)?\//;
    await admin.route(livewireRoute, delay);
    const saving = button(admin, 'Save category').click();
    try {
      await arrived;
      await text(admin, 'Saving category…');
      assert.equal(await admin.locator('form.account-form button[type=submit]').isDisabled(), true, 'Duplicate taxonomy submission blocked');
      assert.equal(await admin.locator('form.account-form').getAttribute('aria-busy'), 'true');
      assert.equal(await admin.getByText('Category saved.', { exact: true }).count(), 0, 'No success before commit');
      await snapshot(admin, 'loading-taxonomy');
    } finally { release(); }
    await saving;
    await admin.unroute(livewireRoute, delay);
    await text(admin, 'Category saved.');
    assert.equal(await admin.locator('.form-errors').count(), 0, 'Successful action clears validation feedback');
    assert.equal(await button(admin, 'Save category').isEnabled(), true, 'Successful action remains available');
    const category = admin.locator('li').filter({ hasText: data.prefix + ' Browser category' });
    assert.equal(await category.count(), 1);
    await snapshot(admin, 'one-category');
    await wire(admin, category.getByRole('button', { name: 'Rename category', exact: true }));
    await admin.locator('#category-name').fill(data.prefix + ' Browser renamed');
    await wire(admin, button(admin, 'Save category'));
    const renamed = admin.locator('li').filter({ hasText: data.prefix + ' Browser renamed' });
    await wire(admin, renamed.getByRole('button', { name: 'Deactivate category', exact: true }));
    await text(admin, 'saved relationships remain');
    await wire(admin, renamed.getByRole('button', { name: 'Activate category', exact: true }));
    await text(admin, 'Category activated.');
    covered('E3', 'loading', 'error', 'partial', 'long-text');

    refresh('expand');
    await admin.reload();
    await snapshot(admin, 'many-long-categories');
    covered('E3', 'overflow');
    await mentor.reload();
    const names = await mentor.locator('#expertise_areas label span').allTextContents();
    assert.deepEqual(names, [...names].sort((a, b) => a.localeCompare(b)), 'Taxonomy label ordering');
    await requiredFields(mentor, 'review');
    await mentor.locator('#public_display_consent').check();
    await native(mentor, 'Save profile');
    await text(mentor, 'Pending review — your profile is private.');
    assert.equal(profileState(data.draft).status, 'pending');
    const savedName = await mentor.locator('#full_name').inputValue();
    await snapshot(mentor, 'pending-long-profile', ['.completion-notice', '.checkbox-row']);
    covered('E1', 'loading', 'populated', 'overflow', 'long-text');

    // Server validation (bypass maxlength/native constraints), non-secret preservation and focus.
    await mentor.locator('#biography').evaluate(element => { element.removeAttribute('maxlength'); element.value = 'x'.repeat(3001); });
    await mentor.locator('form').first().evaluate(form => { form.noValidate = true; });
    await native(mentor, 'Save profile');
    await mentor.locator('#biography-error').waitFor();
    assert.equal(await mentor.locator('#biography').inputValue(), 'x'.repeat(3001));
    assert.equal(await mentor.locator('#biography').getAttribute('aria-invalid'), 'true');
    assert.equal(await mentor.locator('.form-errors').evaluate(element => document.activeElement === element), true, 'Error summary must receive focus');
    assert.equal(await mentor.locator('.form-errors a[href="#biography"]').count(), 1, 'Summary links to invalid input');
    await snapshot(mentor, 'profile-validation');
    await mentor.reload();
    const stale = await mentor.context().newPage();
    await stale.goto(base + '/account/mentor-profile');
    await mentor.locator('#job_title').fill('Latest saved title');
    await native(mentor, 'Save profile');
    await stale.locator('#organization').fill('Unsaved reference organization');
    await native(stale, 'Save profile');
    await text(stale, 'Reload your profile before saving again');
    assert.equal(await stale.locator('.form-errors a[href="#profile"]').count(), 0, 'Global stale conflict is not a dead field link');
    assert.equal(await stale.locator('#organization').inputValue(), 'Unsaved reference organization');
    await stale.getByRole('link', { name: 'Reload profile', exact: true }).waitFor();
    await snapshot(stale, 'stale-profile');
    await stale.close();
    covered('E1', 'error');

    let detail = await review(admin, savedName);
    for (const label of ['Full name', 'Organization', 'Job title', 'Biography', 'Expertise areas', 'Industry / domain', 'Support offered', 'Contact email — Private', 'Phone (optional) — Private', 'Availability']) {
      assert.equal(await detail.locator('dt').filter({ hasText: label }).count(), 1, `Review snapshot ${label}`);
    }
    await text(admin, 'No decisions recorded.');
    await snapshot(admin, 'review-snapshot', ['.assistance-output']);
    await wire(admin, button(admin, 'Request changes'));
    await admin.locator('#review-mentor-message-error').waitFor();
    assert.equal(await admin.locator('#review-mentor-message').getAttribute('aria-invalid'), 'true');
    await errorFocus(admin, 'review-mentor-message');
    await admin.locator('#review-mentor-message').fill('Please clarify your mentoring goals. '+ 'Long explanation '.repeat(75));
    await admin.locator('#internal-review-note').fill('PRIVATE INTERNAL '+data.prefix);
    await wire(admin, button(admin, 'Request changes'));
    await mentor.reload();
    await text(mentor, 'Changes requested.');
    await text(mentor, 'Please clarify your mentoring goals.');
    await assertPrivate(mentor);
    await snapshot(mentor, 'changes-explanation');
    await native(mentor, 'Save profile');
    detail = await review(admin, savedName);
    await wire(admin, button(admin, 'Reject'));
    await text(admin, 'The mentor cannot resubmit until an administrator reopens review.');
    await wire(admin, button(admin, 'Confirm rejection'));
    await mentor.reload();
    await text(mentor, 'Your profile was rejected.');
    await native(mentor, 'Save profile');
    assert.equal(profileState(data.draft).status, 'rejected');
    await snapshot(mentor, 'rejected-profile');
    await review(admin, savedName);
    await wire(admin, button(admin, 'Reopen review'));
    await mentor.reload();
    await text(mentor, 'Review reopened.');
    await native(mentor, 'Save profile');
    await review(admin, savedName);
    // The mentor changes the captured version: stale administrator decisions require reload.
    await mentor.locator('#job_title').fill('Changed during administrator review');
    await native(mentor, 'Save profile');
    await wire(admin, button(admin, 'Approve'));
    await text(admin, 'Reload the profile and review the latest information before deciding.');
    assert.equal(await button(admin, 'Approve').isDisabled(), true);
    await snapshot(admin, 'stale-review');
    await wire(admin, button(admin, 'Reload profile'));
    await text(admin, 'Changed during administrator review');
    await wire(admin, button(admin, 'Approve'));
    await mentor.reload();
    await text(mentor, 'Approved. Public display is enabled');
    assert.equal(profileState(data.draft).status, 'approved');
    await snapshot(mentor, 'approved-profile');
    covered('E2', 'loading', 'error', 'populated', 'partial', 'overflow', 'long-text');

    const original = profileState(data.draft);
    await mentor.locator('#full_name').fill('');
    await mentor.locator('#biography').fill('Candidate that must not persist');
    await native(mentor, 'Save profile');
    await text(mentor, 'Your changes were not saved.');
    assert.equal(profileState(data.draft).full_name, original.full_name);
    assert.equal(profileState(data.draft).biography, original.biography);
    assert.equal(await mentor.locator('#full_name').inputValue(), '');
    await snapshot(mentor, 'approved-incomplete-rollback');
    await native(mentor, 'Withdraw public-display consent');
    await text(mentor, 'Public-display consent withdrawn.');
    assert.equal(profileState(data.draft).consent, false);
    await native(mentor, 'Give public-display consent');
    assert.equal(profileState(data.draft).consent, true);
    await review(admin, savedName);
    await admin.locator('#review-mentor-message').fill('Please contact the administrator. '+ 'Restriction explanation '.repeat(55));
    await wire(admin, button(admin, 'Hide profile'));
    await text(admin, 'The mentor will see your explanation.');
    await wire(admin, button(admin, 'Confirm hide'));
    await mentor.reload();
    await text(mentor, 'An administrator has hidden your profile. Reason:');
    await native(mentor, 'Withdraw public-display consent');
    await native(mentor, 'Give public-display consent');
    assert.equal(profileState(data.draft).hidden, true);
    await snapshot(mentor, 'hidden-explanation');
    await assertPrivate(mentor);
    await review(admin, savedName);
    await wire(admin, button(admin, 'Show profile'));
    assert.equal(profileState(data.draft).hidden, false);

    // New/existing credential landings and secret-free validation/replay screens.
    const fresh = await pageFor();
    const credential = async (page, suffix) => {
      await page.goto(base + data.links[suffix]);
      await assertPrivate(page);
      const response = await page.request.get(base + data.links[suffix]);
      assert.match(response.headers()['cache-control'] || '', /no-store/);
    };
    await credential(fresh, 'new');
    assert.equal(await fresh.locator('input[type=email]').count(), 0, 'Fixed recipient is not editable');
    await text(fresh, 'separate public-display consent');
    await snapshot(fresh, 'new-invitation');
    await fresh.locator('form').evaluate(form => { form.noValidate = true; });
    await fresh.locator('#invitation-password').fill('short');
    await fresh.locator('#invitation-password-confirmation').fill('different');
    await native(fresh, 'Create mentor account');
    await fresh.locator('.form-errors').waitFor();
    await errorFocus(fresh, 'invitation-password');
    assert.equal(await fresh.locator('#invitation-password').inputValue(), '');
    assert.equal(await fresh.locator('#invitation-password-confirmation').inputValue(), '');
    await snapshot(fresh, 'invitation-error');
    await fresh.locator('#invitation-password').fill(data.password);
    await fresh.locator('#invitation-password-confirmation').fill(data.password);
    await fresh.locator('#invitation-privacy').check();
    await native(fresh, 'Create mentor account');
    await text(fresh, 'Invitation accepted.');
    assert.equal(profileState(data.prefix+'-new@example.test').consent, false);
    await fresh.locator('#full_name').fill('Interrupted joining');
    await native(fresh, 'Save profile');
    await fresh.reload();
    assert.equal(await fresh.locator('#full_name').inputValue(), 'Interrupted joining');
    await snapshot(fresh, 'invited-partial-profile');

    const existing = await pageFor();
    await login(existing, data.draft);
    await existing.goto(base + data.links.existing);
    await text(existing, 'You are signed in with a different account');
    assert.equal(await existing.locator('input[type=password]').count(), 0);
    await snapshot(existing, 'wrong-identity-invitation');
    await native(existing, 'Sign out');
    assert.equal(new URL(existing.url()).search, '', 'Invitation continuation has no bearer query');
    await text(existing, 'Log in to accept invitation');
    assert.equal(await existing.locator('input[type=password]').count(), 0);
    await snapshot(existing, 'existing-invitation');
    await existing.getByRole('main').getByRole('link', { name: 'Log in', exact: true }).click();
    await existing.locator('#email').fill(data.existing);
    await existing.locator('#password').fill(data.password);
    await native(existing, 'Log in');
    await text(existing, 'Your password stays unchanged.');
    assert.equal(await existing.locator('input[type=password]').count(), 0);
    await native(existing, 'Accept invitation');
    await text(existing, 'Invitation accepted.');
    const wrong = await pageFor();
    await login(wrong, data.draft);
    // A different signed-in mentor must be able to sign out and continue the valid activation.
    await wrong.goto(base + data.links.activation);
    await text(wrong, 'Sign out');
    assert.equal(await wrong.locator('input[type=password]').count(), 0);
    await snapshot(wrong, 'wrong-identity');
    await native(wrong, 'Sign out');
    assert.equal(new URL(wrong.url()).search, '', 'Activation continuation has no bearer query');
    await text(wrong, 'Your mentor activation');
    // Continue from the logout redirect with its proof, without reopening the credential URL.
    const activation = wrong;
    await snapshot(activation, 'activation');
    await activation.locator('form.account-form').evaluate(form => { form.noValidate = true; });
    await activation.locator('#activation-password').fill('short');
    await activation.locator('#activation-password-confirmation').fill('different');
    await native(activation, 'Activate mentor account');
    await errorFocus(activation, 'activation-password');
    assert.equal(await activation.locator('#activation-password').inputValue(), '');
    assert.equal(await activation.locator('#activation-password-confirmation').inputValue(), '');
    await snapshot(activation, 'activation-validation');
    await activation.locator('#activation-password').fill(data.password);
    await activation.locator('#activation-password-confirmation').fill(data.password);
    await activation.locator('#activation-privacy').check();
    await native(activation, 'Activate mentor account');
    await text(activation, 'An administrator started your private profile.');
    assert.equal(await activation.locator('#organization').inputValue(), 'Supplied organization');
    assert.equal(await activation.locator('#mentor_checked').isChecked(), false);
    await requiredFields(activation, 'checked');
    await activation.locator('#public_display_consent').check();
    await native(activation, 'Save profile');
    assert.equal(profileState(data.prefix+'-activation@example.test').status, 'draft');
    await snapshot(activation, 'activation-unchecked');
    await activation.locator('#mentor_checked').check();
    await native(activation, 'Save profile');
    assert.equal(profileState(data.prefix+'-activation@example.test').checked, true);
    assert.equal(profileState(data.prefix+'-activation@example.test').status, 'approved');
    await snapshot(activation, 'activation-complete');
    for (const suffix of ['expired', 'cancelled', 'used', 'new', 'activation-expired', 'activation-cancelled', 'activation-used', 'activation']) {
      const terminal = await pageFor();
      const response = await terminal.goto(base + data.links[suffix]);
      assert.equal(response.status(), 410, `${suffix}: unavailable credential`);
      await terminal.getByRole('heading', { name: 'This link is unavailable', exact: true }).waitFor();
      await text(terminal, 'It may have expired, been replaced, been cancelled or already been used.');
      assert.equal(await terminal.locator('input[type=password], button[type=submit]').count(), 0);
      assert.equal((await terminal.content()).includes(data.prefix), false, 'Terminal credential discloses recipient');
      await snapshot(terminal, 'terminal-'+suffix);
    }
    covered('E5', 'empty', 'loading', 'error', 'partial', 'long-text');

    // Administrator issuance, duplicate errors and separately labelled lifecycle/transport.
    await admin.goto(base + '/admin/mentor-invitations');
    await admin.locator('#invitation-full-name').fill('Browser-issued mentor');
    await admin.locator('#invitation-email').fill(data.prefix+'-issued@example.test');
    await admin.locator('#invitation-note').fill('PRIVATE INTERNAL '+data.prefix);
    await wire(admin, button(admin, 'Send invitation'));
    await text(admin, 'Email submission is tracked separately.');
    await admin.locator('#invitation-full-name').fill('Duplicate');
    await admin.locator('#invitation-email').fill(data.prefix+'-issued@example.test');
    await wire(admin, button(admin, 'Send invitation'));
    await admin.locator('#invitation-email-error').waitFor();
    await errorFocus(admin, 'invitation-email');
    await text(admin, 'Use its explicit resend action');
    refresh('links');
    const row = admin.locator('#invitation-'+data.records.issued);
    assert.equal(await row.locator('dt').filter({ hasText: 'Lifecycle' }).count(), 1);
    assert.equal(await row.locator('dt').filter({ hasText: 'Email transport' }).count(), 1);
    await row.getByText('Awaiting acceptance', { exact: true }).waitFor();
    await row.getByText('Queued', { exact: true }).waitFor();
    admin.on('dialog', dialog => dialog.accept());
    const originalLink = data.links.issued;
    await wire(admin, row.getByRole('button', { name: 'Regenerate invitation link', exact: true }));
    refresh('links');
    assert.notEqual(data.links.issued, originalLink);
    const obsolete = await pageFor();
    assert.equal((await obsolete.goto(base+originalLink)).status(), 410);
    await wire(admin, row.getByRole('button', { name: 'Resend invitation', exact: true }));
    await wire(admin, row.getByRole('button', { name: 'Cancel invitation', exact: true }));
    await row.getByText('Cancelled', { exact: true }).waitFor();
    refresh('transport');
    await admin.reload();
    for (const status of ['Submitted to mail server', 'Failed', 'Cancelled (obsolete)']) await text(admin, status);
    await snapshot(admin, 'many-invitations-transport', ['.assistance-output']);
    await admin.goto(base + '/admin/create-mentor');
    assert.equal(await admin.locator('input[type=password], input[name*=consent]').count(), 0);
    await admin.locator('#create-mentor-name').fill('Minimal created mentor');
    await admin.locator('#create-mentor-email').fill(data.prefix+'-created@example.test');
    await admin.locator('#create-mentor-biography').evaluate(element => element.removeAttribute('maxlength'));
    await admin.locator('#create-mentor-biography').fill('x'.repeat(3001));
    await wire(admin, button(admin, 'Create mentor and send activation'));
    await admin.locator('#create-mentor-biography-error').waitFor();
    await errorFocus(admin, 'create-mentor-biography');
    await snapshot(admin, 'nested-create-validation');
    await admin.locator('#create-mentor-biography').fill('');
    await wire(admin, button(admin, 'Create mentor and send activation'));
    await text(admin, 'The account is Invited');
    const created = profileState(data.prefix+'-created@example.test');
    assert.equal(created.user_status, 'invited');
    assert.equal(created.consent, false);
    await snapshot(admin, 'many-activations-partial');
    covered('E4', 'loading', 'error', 'populated', 'partial', 'overflow', 'long-text');

    // Keyboard navigation, focus visibility, mobile Escape and long static consent text.
    const navigation = await pageFor();
    await navigation.goto(base + '/login');
    await navigation.keyboard.press('Tab');
    assert.equal(await navigation.evaluate(() => document.activeElement.textContent.trim()), 'Skip to content');
    assert.equal(await navigation.evaluate(() => { const style = getComputedStyle(document.activeElement); return style.outlineStyle !== 'none' && parseFloat(style.outlineWidth) > 0; }), true, 'Visible keyboard focus');
    await navigation.keyboard.press('Enter');
    for (const width of widths) {
      await navigation.setViewportSize({ width, height: 1000 });
      if (width < 800) {
        const toggle = button(navigation, 'Toggle navigation');
        await wire(navigation, toggle);
        assert.equal(await toggle.getAttribute('aria-expanded'), 'true');
        const closing = navigation.waitForResponse(response => response.request().method() === 'POST' && response.url().includes('/livewire'));
        await navigation.keyboard.press('Escape');
        await closing;
        await navigation.waitForFunction(() => document.querySelector('[aria-label="Toggle navigation"]').getAttribute('aria-expanded') === 'false');
        assert.equal(await toggle.getAttribute('aria-expanded'), 'false');
        assert.equal(await toggle.evaluate(element => element === document.activeElement), true);
      }
    }
    await snapshot(navigation, 'keyboard-navigation');
    covered('E6', 'loading', 'error', 'overflow', 'long-text');
    covered('E7', 'overflow', 'long-text');
    const publicPage = await pageFor();
    for (const route of ['/', '/mentors']) {
      await publicPage.goto(base+route);
      const html = await publicPage.content();
      for (const secret of [data.prefix+'-private@example.test', '+381 11 123456', 'PRIVATE INTERNAL', 'token_hash', 'credential_version']) assert.equal(html.includes(secret), false, 'Private field leaked publicly');
    }
    assert.deepEqual(errors, [], 'No uncaught JavaScript exceptions');
    const missingCoverage = contract.items || contract.resolutions || contract.considerations;
    const criteria = missingCoverage || Object.values(contract).find(value => Array.isArray(value) && value[0]?.requirement_id);
    assert.ok(criteria && criteria.length === 41, 'Expected all 41 authored UI criteria');
    const uncovered = criteria.filter(item => !evidence.has(`${item.requirement_id}:${item.category}`));
    assert.deepEqual(uncovered, [], 'Unexercised UI contract criteria');
    fs.writeFileSync(path.join(dir, 'coverage.json'), JSON.stringify({ viewportWidths: widths, criteria: [...evidence].sort(), checked: criteria.length,
      transport: 'Named UI fixtures only; real local SMTP proof belongs to 03-10', humanUat: 'Visual readability and assistive announcement quality require end-of-phase UAT.' }, null, 2), { mode: 0o600 });
    console.log('PASS full: 41 UI criteria exercised, three viewports, profile/review/invitation/activation/privacy/keyboard, zero uncaught JavaScript errors');
  } finally {
    for (const context of contexts) await context.close().catch(() => {});
  }
}

module.exports = { run };
