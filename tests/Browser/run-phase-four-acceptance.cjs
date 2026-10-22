'use strict';

// No package installation: only explicit or resolvable installed runtimes are used.
const fs = require('node:fs');
const os = require('node:os');
const path = require('node:path');
const net = require('node:net');
const { spawn, execFileSync } = require('node:child_process');
const { run } = require('./phase-four-acceptance.cjs');
const root = path.resolve(__dirname, '../..');
const redact = value => String(value).replace(/https?:\/\/[^\s"'<>]+/g, '[private URL]')
  .replace(/(?:token|password|signature)\s*[=:]\s*[^\s&,]+/gi, '[private credential]');

function runtime() {
  const candidates = process.env.PLAYWRIGHT_MODULE ? [process.env.PLAYWRIGHT_MODULE] : ['playwright', 'playwright-core'];
  let modulePath;
  for (const candidate of candidates) {
    try { modulePath = require.resolve(candidate, { paths: [root, process.cwd()] }); break; } catch {}
  }
  if (!modulePath) throw new Error('Installed Playwright module missing. Set PLAYWRIGHT_MODULE to an installed playwright/playwright-core package path; this runner never installs packages.');
  const { chromium } = require(modulePath);
  if (!chromium) throw new Error('PLAYWRIGHT_MODULE does not export chromium.');
  const executablePath = process.env.CHROMIUM_PATH || chromium.executablePath();
  try { fs.accessSync(executablePath, fs.constants.X_OK); } catch {
    throw new Error('Installed Chromium executable missing. Set CHROMIUM_PATH to an existing executable; this runner never downloads browsers.');
  }
  return { chromium, executablePath };
}

async function freePort() {
  const socket = net.createServer();
  await new Promise((resolve, reject) => { socket.once('error', reject); socket.listen(0, '127.0.0.1', resolve); });
  const port = socket.address().port;
  await new Promise(resolve => socket.close(resolve));
  return port;
}

async function stop(child) {
  if (!child || child.exitCode !== null || child.signalCode !== null) return;
  child.kill('SIGTERM');
  await Promise.race([new Promise(resolve => child.once('exit', resolve)), new Promise(resolve => setTimeout(resolve, 1500))]);
  if (child.exitCode === null && child.signalCode === null) child.kill('SIGKILL');
}

async function main() {
  if (process.argv.length !== 3 || !['--smoke', '--full'].includes(process.argv[2])) {
    throw new Error('Usage: node tests/Browser/run-phase-four-acceptance.cjs --smoke|--full');
  }
  const mode = process.argv[2];
  const { chromium, executablePath } = runtime();
  const dir = fs.mkdtempSync(path.join(os.tmpdir(), 'trophy-phase4-'));
  fs.chmodSync(dir, 0o700);
  const fixturePath = path.join(dir, 'fixture.json');
  const routerPath = path.join(dir, 'router.php');
  fs.writeFileSync(routerPath, `<?php
if (getenv('APP_ENV') !== 'testing' || getenv('DB_DATABASE') !== 'trophy_testing') { http_response_code(500); exit; }
$root = getenv('TROPHY_BROWSER_ROOT');
$uri = urldecode(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) ?? '/');
if ($uri !== '/' && is_file($root.'/public'.$uri)) { return false; }
define('LARAVEL_START', microtime(true));
require $root.'/vendor/autoload.php';
$app = require $root.'/bootstrap/app.php';
$app->make(\\Illuminate\\Contracts\\Http\\Kernel::class)->bootstrap();
$app->make(\\Illuminate\\Foundation\\Vite::class)->useHotFile(getenv('TROPHY_BROWSER_HOT_FILE'));
$app->handleRequest(\\Illuminate\\Http\\Request::capture());
if ($app->bound('session') && $app->make('session')->isStarted()) {
    $file = getenv('TROPHY_BROWSER_SESSIONS');
    $ids = is_file($file) ? json_decode(file_get_contents($file), true) : [];
    $ids[] = $app->make('session')->getId();
    file_put_contents($file, json_encode(array_values(array_unique($ids))));
    chmod($file, 0600);
}
if ($app->bound('session') && $app->make('session')->isStarted()) {
    $file = getenv('TROPHY_BROWSER_SESSIONS');
    $ids = is_file($file) ? json_decode(file_get_contents($file), true) : [];
    $ids[] = $app->make('session')->getId();
    file_put_contents($file, json_encode(array_values(array_unique($ids))));
    chmod($file, 0600);
}
`, { mode: 0o600 });
  const php = process.env.TROPHY_PHP || 'php';
  const port = await freePort();
  const base = `http://127.0.0.1:${port}`;
  const env = { ...process.env, APP_ENV: 'testing', DB_CONNECTION: 'pgsql', DB_DATABASE: 'trophy_testing', DB_URL: '',
    TROPHY_BROWSER_ROOT: root, TROPHY_BROWSER_SESSIONS: path.join(dir, 'sessions.json'), TROPHY_BROWSER_HOT_FILE: path.join(dir, 'unused-vite-hot'),
    APP_URL: base, APP_DEBUG: 'false', APP_CONFIG_CACHE: path.join(dir, 'no-config-cache.php'),
    MAIL_MAILER: 'array', QUEUE_CONNECTION: 'database', CACHE_STORE: 'array', SESSION_DRIVER: 'database',
    SESSION_COOKIE: `trophy_browser_${port}`, SESSION_SECURE_COOKIE: 'false', BCRYPT_ROUNDS: '4', LOG_CHANNEL: 'stderr' };
  const fixture = action => {
    try { return execFileSync(php, ['tests/Support/mentorship-browser-fixture.php', action, fixturePath],
      { cwd: root, env, timeout: 20000, maxBuffer: 1024 * 1024, stdio: ['ignore', 'pipe', 'pipe'] }).toString(); }
    catch (error) { throw new Error(`Fixture ${action} failed: ${redact(error.stderr || error.message)}`); }
  };
  let server;
  let browser;
  let cleanupError;
  let rejectDeadline;
  const interrupted = new Promise((resolve, reject) => { rejectDeadline = reject; });
  const deadline = setTimeout(() => rejectDeadline(new Error('Bounded browser deadline exceeded')), mode === '--smoke' ? 45000 : 500000);
  const onSignal = () => rejectDeadline(new Error('Browser run interrupted'));
  process.once('SIGINT', onSignal);
  process.once('SIGTERM', onSignal);
  try {
    await Promise.race([interrupted, (async () => {
    fixture('create'); // Verifies the actual connected database before the server starts.
    server = spawn(php, ['-S', `127.0.0.1:${port}`, '-t', path.join(root, 'public'), routerPath],
      { cwd: path.join(root, 'public'), env, stdio: ['ignore', 'ignore', 'pipe'] });
    let serverError = '';
    server.stderr.on('data', chunk => { serverError = (serverError + redact(chunk)).slice(-2000); });
    server.on('error', error => { serverError = redact(error.stack || error.message); });
    const readyUntil = Date.now() + 10000;
    let ready = false;
    while (Date.now() < readyUntil) {
      if (server.exitCode !== null) throw new Error(`Isolated PHP server exited: ${serverError}`);
      try { const response = await fetch(base + '/up', { signal: AbortSignal.timeout(1000) }); if (response.ok) { ready = true; break; } } catch {}
      await new Promise(resolve => setTimeout(resolve, 100));
    }
    if (!ready) throw new Error(`Isolated PHP health check timed out: ${serverError}`);
    browser = await chromium.launch({ executablePath, timeout: 15000 });
    const context = await browser.newContext();
    const page = await context.newPage();
    page.setDefaultTimeout(10000);
    const loginResponse = await page.goto(base + '/login', { timeout: 10000 });
    if (!loginResponse.ok()) throw new Error(`Isolated login returned HTTP ${loginResponse.status()}: ${serverError}`);
    await page.getByRole('button', { name: 'Log in', exact: true }).waitFor();
    await context.close();
    console.log('PASS smoke: installed runtime, guarded trophy_testing fixture, isolated health/login');
    if (mode === '--full') await run({ browser, base, dir, fixture, fixturePath });
    })()]);
  } finally {
    if (browser) await browser.close().catch(error => { cleanupError = error; });
    await stop(server);
    if (fs.existsSync(fixturePath)) {
      try { fixture('cleanup'); } catch (error) { cleanupError = error; }
    }
    clearTimeout(deadline);
    process.removeListener('SIGINT', onSignal);
    process.removeListener('SIGTERM', onSignal);
    // Screenshots stay private for UAT; credentials and fixture are removed on success.
    console.log(`Private run artifacts: ${dir}`);
    if (cleanupError) throw cleanupError;
  }
  console.log(`PASS ${mode.slice(2)}: server stopped and run-owned database rows cleaned`);
}

main().catch(error => { console.error(`FAIL: ${redact(error.stack || error.message)}`); process.exitCode = 1; });
