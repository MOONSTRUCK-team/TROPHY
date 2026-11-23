'use strict';

// No package installation: only explicit or resolvable installed runtimes are used.
const fs = require('node:fs');
const os = require('node:os');
const path = require('node:path');
const net = require('node:net');
const { spawn, execFileSync } = require('node:child_process');
const { run } = require(process.argv[2] === '--forms' ? './form-controls-acceptance.cjs' : './phase-five-acceptance.cjs');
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
  if (process.argv.length !== 3 || !['--smoke', '--full', '--forms'].includes(process.argv[2])) {
    throw new Error('Usage: node tests/Browser/run-phase-five-acceptance.cjs --smoke|--full|--forms');
  }
  const mode = process.argv[2];
  const { chromium, executablePath } = runtime();
  const dir = fs.mkdtempSync(path.join(os.tmpdir(), 'trophy-phase5-'));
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
$request = \\Illuminate\\Http\\Request::capture();
$app->instance('request', $request);
$app->make(\\Illuminate\\Contracts\\Http\\Kernel::class)->bootstrap();
$app->make(\\Illuminate\\Foundation\\Vite::class)->useHotFile(getenv('TROPHY_BROWSER_HOT_FILE'));
$app->make('config')->set('homepage.samples_enabled', false);
$app->handleRequest($request);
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
    MAIL_MAILER: 'array', QUEUE_CONNECTION: 'database', CACHE_STORE: 'array', SESSION_DRIVER: 'database', SESSION_CONNECTION: 'pgsql', SESSION_TABLE: 'sessions',
    SESSION_COOKIE: `trophy_browser_${port}`, SESSION_SECURE_COOKIE: 'false', BCRYPT_ROUNDS: '4', LOG_CHANNEL: 'stderr' };
  const fixture = action => {
    try {
      const output = execFileSync(php, ['tests/Support/phase-five-browser-fixture.php', action, fixturePath],
        { cwd: root, env, timeout: 20000, maxBuffer: 1024 * 1024, stdio: ['ignore', 'pipe', 'pipe'] }).toString();
      if (!output.includes(`Fixture ${action} completed on trophy_testing.`)) throw new Error('Fixture completion acknowledgement missing');
      return output;
    }
    catch (error) { throw new Error(`Fixture ${action} failed: ${redact(error.stderr || error.message)}`); }
  };
  let server;
  let assets;
  let browser;
  let cleanupError;
  let rejectDeadline;
  let cancelled = false;
  const checkCancelled = () => { if (cancelled) throw new Error('Browser run cancelled'); };
  const interrupted = new Promise((resolve, reject) => { rejectDeadline = reject; });
  const deadline = setTimeout(() => { cancelled = true; rejectDeadline(new Error('Bounded browser deadline exceeded')); }, mode === '--smoke' ? 45000 : 500000);
  const onSignal = () => { cancelled = true; rejectDeadline(new Error('Browser run interrupted')); };
  process.once('SIGINT', onSignal);
  process.once('SIGTERM', onSignal);
  try {
    await Promise.race([interrupted, (async () => {
    fixture('create'); // Verifies the actual connected database before the server starts.
    // Use installed Vite for source assets without an early production build.
    const assetPort = await freePort();
    checkCancelled();
    const assetConfig = path.join(dir, 'vite.config.mjs');
    fs.writeFileSync(assetConfig, `import { defineConfig } from ${JSON.stringify(require.resolve('vite'))};
import laravel from ${JSON.stringify(require.resolve('laravel-vite-plugin'))};
import tailwindcss from ${JSON.stringify(require.resolve('@tailwindcss/vite'))};
export default defineConfig({ root: ${JSON.stringify(root)}, cacheDir: ${JSON.stringify(path.join(dir, 'vite-cache'))},
plugins: [laravel({ input: ['resources/css/app.css', 'resources/js/app.js', 'resources/css/filament/admin/theme.css'], hotFile: ${JSON.stringify(env.TROPHY_BROWSER_HOT_FILE)} }), tailwindcss()],
server: { host: '127.0.0.1', port: ${assetPort}, strictPort: true, cors: { origin: ${JSON.stringify(base)} }, watch: { ignored: ['**/storage/framework/views/**'] } } });`, { mode: 0o600 });
    assets = spawn(process.execPath, [path.join(path.dirname(require.resolve('vite/package.json')), 'bin/vite.js'), '--config', assetConfig],
      { cwd: root, env, stdio: ['ignore', 'ignore', 'pipe'] });
    let assetError = '';
    assets.stderr.on('data', chunk => { assetError = (assetError + redact(chunk)).slice(-2000); });
    assets.on('error', error => { assetError = redact(error.message); });
    const assetUntil = Date.now() + 20000;
    while (!fs.existsSync(env.TROPHY_BROWSER_HOT_FILE)) {
      checkCancelled();
      if (Date.now() > assetUntil || assets.exitCode !== null) throw new Error(`Installed Vite failed: ${assetError}`);
      await new Promise(resolve => setTimeout(resolve, 100));
    }
    checkCancelled();
    server = spawn(php, ['-S', `127.0.0.1:${port}`, '-t', path.join(root, 'public'), routerPath],
      { cwd: path.join(root, 'public'), env, stdio: ['ignore', 'ignore', 'pipe'] });
    let serverError = '';
    server.stderr.on('data', chunk => { serverError = (serverError + redact(chunk)).slice(0, 6000); });
    server.on('error', error => { serverError = redact(error.stack || error.message); });
    const readyUntil = Date.now() + 10000;
    let ready = false;
    while (Date.now() < readyUntil) {
      checkCancelled();
      if (server.exitCode !== null) throw new Error(`Isolated PHP server exited: ${serverError}`);
      try { const response = await fetch(base + '/up', { signal: AbortSignal.timeout(1000) }); if (response.ok) { ready = true; break; } } catch {}
      await new Promise(resolve => setTimeout(resolve, 100));
    }
    if (!ready) throw new Error(`Isolated PHP health check timed out: ${serverError}`);
    checkCancelled();
    browser = await chromium.launch({ executablePath, timeout: 15000 });
    if (cancelled) { await browser.close(); checkCancelled(); }
    const context = await browser.newContext();
    const assetBase = `http://127.0.0.1:${assetPort}`;
    await context.route('**/*', route => [base, assetBase].includes(new URL(route.request().url()).origin) ? route.continue() : route.abort());
    const page = await context.newPage();
    page.setDefaultTimeout(10000);
    const loginResponse = await page.goto(base + '/login', { timeout: 10000 });
    if (!loginResponse.ok()) throw new Error(`Isolated login returned HTTP ${loginResponse.status()}: ${serverError}`);
    try {
      await page.getByRole('button', { name: 'Log in', exact: true }).waitFor();
    } catch (error) {
      await page.screenshot({ path: path.join(dir, 'login-failure.png'), fullPage: true });
      throw new Error('Login control unavailable; see private login-failure.png. ' + serverError);
    }
    await context.close();
    console.log('PASS smoke: installed runtime, guarded trophy_testing fixture, isolated health/login');
    if (mode !== '--smoke') await run({ browser, base, assetBase, dir, fixture, fixturePath });
    })()]);
  } finally {
    if (browser) await browser.close().catch(error => { cleanupError = error; });
    await stop(server);
    await stop(assets);
    if (fs.existsSync(fixturePath)) {
      try { fixture('cleanup'); } catch (error) { cleanupError = error; }
    }
    clearTimeout(deadline);
    process.removeListener('SIGINT', onSignal);
    process.removeListener('SIGTERM', onSignal);
    // Screenshots stay private for UAT; credentials and fixture are removed on success.
    console.log(`Private run artifacts: ${dir}`);
    if (cleanupError) throw cleanupError;
    for (const file of ['router.php', 'vite.config.mjs', 'unused-vite-hot', 'no-config-cache.php']) {
      fs.rmSync(path.join(dir, file), { force: true });
    }
  }
  console.log(`PASS ${mode.slice(2)}: server stopped and run-owned database rows cleaned`);
}

main().catch(error => { console.error(`FAIL: ${redact(error.stack || error.message)}`); process.exitCode = 1; });
