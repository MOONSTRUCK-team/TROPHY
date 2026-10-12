const fs = require('node:fs');
const assert = require('node:assert/strict');
const { spawn, execFileSync } = require('node:child_process');
const { chromium } = require(process.env.PLAYWRIGHT_MODULE || '/private/tmp/trophy-browser/node_modules/playwright');
const fixturePath = process.env.TROPHY_BROWSER_FIXTURE || '/private/tmp/trophy-phase2-browser.json';
const fixture = JSON.parse(fs.readFileSync(fixturePath, 'utf8'));
const base = process.env.TROPHY_BROWSER_URL || 'http://127.0.0.1:8002';
const php = process.env.TROPHY_PHP || '/opt/homebrew/opt/php@8.4/bin/php';
const env = { ...process.env, APP_ENV: 'testing', DB_DATABASE: 'trophy_testing', APP_URL: base, MAIL_MAILER: 'capture', BCRYPT_ROUNDS: '4' };
const email = fixture.prefix + '-email@example.test';
const captureDir = 'storage/app/private/mail-capture';
const worker = () => execFileSync(php, ['artisan', 'queue:work', 'database', '--queue=account-mail', '--stop-when-empty', '--sleep=0', '--tries=3'], { env, timeout: 90000, stdio: 'pipe' });
const statusFixture = status => execFileSync(php, ['tests/Support/browser-fixture.php', status, fixturePath], { env, stdio: 'pipe' });
const link = kind => {
  const messages = fs.readdirSync(captureDir).filter(name => name.endsWith('.eml')).sort().reverse();
  for (const name of messages) {
    const mime = fs.readFileSync(captureDir + '/' + name, 'utf8').replace(/=\r?\n/g, '').replace(/=([0-9A-F]{2})/g, (_, hex) => String.fromCharCode(parseInt(hex, 16)));
    if (!mime.includes(email) || !mime.includes(kind === 'verify' ? 'Confirm your TROPHY email' : 'Reset your TROPHY password')) continue;
    const match = mime.match(kind === 'verify' ? /https?:\/\/[^\s]+\/email\/verify\/[^\s]+/ : /https?:\/\/[^\s]+\/reset-password\/[^\s]+/);
    if (match) return match[0];
  }
  throw new Error('Expected local SMTP credential message was not captured');
};
(async () => {
  const sink = spawn(process.execPath, ['scripts/smtp-capture.cjs'], { stdio: ['ignore', 'pipe', 'pipe'] });
  let browser;
  try {
    await new Promise((resolve, reject) => {
      const timeout = setTimeout(() => reject(new Error('Local SMTP capture did not start')), 10000);
      sink.stdout.on('data', output => { if (String(output).includes('Local SMTP capture')) { clearTimeout(timeout); resolve(); } });
      sink.on('exit', () => { clearTimeout(timeout); reject(new Error('Local SMTP capture exited')); });
    });
    browser = await chromium.launch({ executablePath: process.env.CHROMIUM_PATH || '/Users/veljko/Library/Caches/ms-playwright/chromium_headless_shell-1243/chrome-headless-shell-mac-arm64/chrome-headless-shell' });
    const page = await browser.newPage();
    const errors = [];
    page.on('pageerror', error => errors.push(error.message));
    const check = async name => {
      for (const width of [390, 768, 1280]) {
        await page.setViewportSize({ width, height: 1000 });
        assert.equal(await page.evaluate(() => document.documentElement.scrollWidth > innerWidth), false, `${name}: horizontal overflow`);
        await page.screenshot({ path: `/private/tmp/trophy-email-${name}-${width}.png`, fullPage: true });
      }
    };
    await page.goto(base + '/register?role=student');
    await page.locator('#email').fill(email);
    await page.locator('#password').fill(fixture.password);
    await page.locator('#password_confirmation').fill(fixture.password);
    await page.locator('[name=privacy]').check();
    await page.getByRole('button', { name: 'Create account' }).click();
    await page.waitForURL('**/account/profile');
    await page.locator('#full_name').fill('Email journey student');
    await page.getByRole('button', { name: 'Save profile' }).click();
    await page.getByRole('link', { name: 'Confirm your email', exact: true }).click();
    await page.getByRole('status').filter({ hasText: 'queued for sending' }).waitFor();
    await check('queued');
    statusFixture('failed');
    await page.reload();
    await page.getByRole('status').filter({ hasText: 'could not queue or submit' }).waitFor();
    await check('failed');
    statusFixture('cancelled');
    await page.reload();
    await page.getByRole('status').filter({ hasText: 'obsolete' }).waitFor();
    await check('obsolete');
    await page.getByRole('button', { name: 'Resend confirmation' }).focus();
    await page.keyboard.press('Enter');
    await page.getByRole('status').filter({ hasText: 'queued for sending' }).waitFor();
    worker();
    await page.reload();
    await page.getByRole('status').filter({ hasText: 'submitted to the mail server' }).waitFor();
    await check('submitted');
    await page.goto(link('verify'));
    await page.getByRole('status').filter({ hasText: 'Your email is confirmed.' }).first().waitFor();
    await check('confirmed');
    await page.goto(base + '/forgot-password');
    await page.locator('form.account-form').evaluate(form => form.noValidate = true);
    await page.locator('#email').fill('invalid');
    await page.getByRole('button', { name: 'Request reset email' }).click();
    await page.locator('[role=alert]').waitFor();
    assert.equal(await page.locator('#email').getAttribute('aria-invalid'), 'true');
    await check('recovery-error');
    await page.locator('#email').fill(email);
    await page.getByRole('button', { name: 'Request reset email' }).click();
    await page.getByRole('status').filter({ hasText: 'If an active account exists' }).waitFor();
    await page.getByText('If no email arrives, try again or contact the administrator.', { exact: true }).waitFor();
    await check('recovery-request');
    worker();
    const resetLink = link('reset');
    await page.goto(resetLink);
    await page.getByText('This private link can be used once, within 60 minutes of being created. Your other sessions will end.').waitFor();
    await check('reset');
    await page.locator('#password').fill('Email-browser-reset-123');
    await page.locator('#password_confirmation').fill('Email-browser-reset-123');
    await page.getByRole('button', { name: 'Set new password' }).click();
    await page.waitForURL('**/login');
    await page.goto(resetLink);
    await page.getByText('This recovery link is invalid or expired.', { exact: false }).waitFor();
    await page.goto(base + '/login');
    await page.keyboard.press('Tab');
    assert.equal(await page.evaluate(() => document.activeElement.textContent), 'Skip to content');
    assert.deepEqual(errors, []);
    console.log('PASS email acceptance: local SMTP verification/recovery, retry/status/errors, 390/768/1280, keyboard and no JavaScript errors');
  } finally {
    if (browser) await browser.close();
    sink.kill('SIGTERM');
    // Captures are credential-bearing private fixtures: delete only this run's messages.
    if (fs.existsSync(captureDir)) for (const name of fs.readdirSync(captureDir)) {
      if (name.endsWith('.eml') && fs.readFileSync(captureDir + '/' + name, 'utf8').includes(fixture.prefix)) fs.unlinkSync(captureDir + '/' + name);
    }
  }
})().catch(error => { console.error(String(error.stack).replace(/https?:\/\/[^\s]+/g, '[private URL]')); process.exitCode = 1; });
