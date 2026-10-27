'use strict';
const fs = require('node:fs');
const path = require('node:path');
const assert = require('node:assert/strict');

exports.run = async ({ browser, base, assetBase, dir, fixture, fixturePath }) => {
  const read = () => JSON.parse(fs.readFileSync(fixturePath, 'utf8'));
  const f = read();
  const inspect = () => { fixture('inspect'); return read().inspection; };
  const errors = [];
  const contexts = [];
  let currentPage;
  async function actor(width) {
    const context = await browser.newContext({ viewport: { width, height: 960 } });
    contexts.push(context);
    await context.route('**/*', route => {
      const url = new URL(route.request().url());
      if ([base, assetBase].includes(url.origin)) return route.continue();
      if (url.hostname === 'ui-avatars.com') return route.fulfill({ contentType: 'image/svg+xml', body: '<svg xmlns="http://www.w3.org/2000/svg" width="40" height="40"><rect width="40" height="40" fill="#ddd"/></svg>' });
      errors.push('Forbidden external request: ' + url.hostname);
      return route.abort();
    });
    const page = await context.newPage();
    page.setDefaultTimeout(15000);
    page.setDefaultNavigationTimeout(15000);
    page.on('pageerror', e => errors.push(e.message));
    page.on('console', m => { if (m.type() === 'error') errors.push(m.text()); });
    currentPage = page;
    return page;
  }
  async function login(page, email, admin = false) {
    await page.goto(base + (admin ? '/admin/login' : '/login'));
    await page.locator('input[type=email]').fill(email);
    await page.locator('input[type=password]').fill(f.password);
    await page.getByRole('button', { name: admin ? 'Sign in' : 'Log in', exact: true }).click();
    await page.waitForURL(url => !url.pathname.endsWith('/login'));
  }
  async function reportJourney(page, width) {
    await page.goto(base + '/admin/reports');
    const groups = page.getByRole('navigation', { name: 'Report groups' });
    const labels = ['Users', 'Mentor onboarding', 'Requests', 'Opportunities', 'Admin activity'];
    async function download(label) {
      const pending = page.waitForEvent('download');
      await page.getByRole('button', { name: `Export ${label} CSV`, exact: true }).click();
      const result = await pending;
      assert.equal(await result.failure(), null);
      return fs.readFileSync(await result.path(), 'utf8');
    }
    const csvCell = value => {
      let text = String(value);
      if (/^[\p{Z}\p{C}]*[=+\-@＝＋－＠\t\r\n]/u.test(text)) text = "'" + text;
      return /[",\r\n\t ]/.test(text) ? '"' + text.replaceAll('"', '""') + '"' : text;
    };
    for (const label of labels) {
      const button = groups.getByRole('button', { name: label, exact: true });
      await button.focus();
      await page.keyboard.press('Enter');
      await page.locator('#report-heading').filter({ hasText: new RegExp('^' + label + '$') }).waitFor();
      assert.equal(await button.getAttribute('aria-current'), 'page');
      assert.deepEqual(await page.locator('th[scope=col]').allTextContents(), ['Section', 'Metric', 'Group', 'Value', 'Unit']);
      const region = page.getByRole('region', { name: `Scrollable ${label} report summary` });
      await region.focus();
      assert.equal(await region.evaluate(el => el === document.activeElement), true);
      const layout = await region.evaluate(el => ({ width: el.clientWidth, content: el.scrollWidth,
        table: el.querySelector('table').getBoundingClientRect().width,
        wrapping: getComputedStyle(el.querySelector('table')).overflowWrap }));
      assert.ok(layout.table >= 768, 'summary retains readable column widths');
      assert.equal(layout.wrapping, 'normal');
      if (width === 390) {
        assert.ok(layout.content > layout.width, 'mobile summary scrolls within its region');
        await page.keyboard.press('ArrowRight');
        await page.waitForFunction(() => document.querySelector('[aria-label^="Scrollable "][aria-label$="report summary"]').scrollLeft > 0);
        await region.evaluate(el => { el.scrollLeft = 0; });
      }
      const rows = await page.locator('tbody tr:has(td)').evaluateAll(rows => rows.map(row => Array.from(row.cells, cell => cell.dataset.csvValue ?? cell.textContent.trim())));
      assert.ok(rows.length > 0);
      const csv = await download(label);
      assert.ok(csv.startsWith('\uFEFFreport,from,to,date_basis,section,metric,group,value,unit,generated_at\r\n'));
      for (const row of rows) assert.ok(csv.includes(',' + row.map(csvCell).join(',') + ','), 'displayed row in CSV: ' + row.join('/'));
      for (const secret of [f.password, '-student-contact@example.test', 'private request', 'Private routine fixture note']) assert.equal(csv.includes(secret), false);
      if (label === 'Requests') {
        const known = rows.find(row => row[0] === 'Stored support choice' && row[2] === f.prefix + ' Alpha');
        assert.ok(known, 'owned support aggregate exists');
        assert.equal(known[3], '5');
      }
      await region.evaluate(el => el.scrollTo({ left: 0, behavior: 'instant' }));
      await shot(page, 'report-' + label.toLowerCase().replaceAll(' ', '-'), width);
    }
    await groups.getByRole('button', { name: 'Users', exact: true }).click();
    await page.locator('#report-heading').filter({ hasText: /^Users$/ }).waitFor();
    const original = await download('Users');
    await chooseDate(page, 'reports-from', '2098-01-01');
    assert.equal(await download('Users'), original, 'draft date leaves exported snapshot identical');
    await chooseDate(page, 'reports-to', '2098-01-01');
    await page.getByRole('button', { name: 'Search', exact: true }).click();
    await page.getByText('Applied range: 01.01.2098. to 01.01.2098.', { exact: false }).waitFor();
    await page.getByText('No records in this range.', { exact: false }).waitFor();
    const empty = await download('Users');
    assert.ok(empty.includes('users,2098-01-01,2098-01-01,'));
    const values = await page.locator('tbody tr:has(td)').evaluateAll(rows => rows.map(row => row.cells[3].textContent.trim()));
    assert.ok(values.every(value => value === '0'), 'empty registration cohort shows zero totals');
    await chooseDate(page, 'reports-to', '2097-01-01');
    await page.getByRole('button', { name: 'Search', exact: true }).click();
    await page.getByRole('button', { name: 'Export Users CSV', exact: true }).waitFor({ state: 'visible' });
    await page.waitForFunction(() => Array.from(document.querySelectorAll('button')).some(button => button.textContent.trim() === 'Export Users CSV' && button.disabled));
    await shot(page, 'report-invalid-range', width);
    assert.match(await page.locator('main').innerText(), /after|before|range/i);
    console.log(`PASS reports ${width}px: five keyboard-selected groups, CSV/display parity, known five-request aggregate, pending edits, empty cohort, invalid range blocks export`);
  }
  async function measureCoreLoads(page, width) {
    const samples = {};
    for (const journey of ['mentorSearch', 'mentorProfile', 'opportunities']) {
      const times = [];
      for (let sample = 0; sample < 4; sample++) {
        if (journey === 'mentorSearch') {
          await page.goto(base + '/mentors');
          await page.locator('#mentor-search').fill(f.prefix);
        }
        const started = performance.now();
        if (journey === 'mentorSearch') {
          await page.getByRole('button', { name: 'Search', exact: true }).click();
          await page.getByRole('heading', { name: f.names.mentor, exact: true }).waitFor();
        } else if (journey === 'mentorProfile') {
          await page.goto(base + '/mentors/' + f.profiles.mentor);
          await page.getByRole('heading', { name: f.names.mentor, exact: true }).waitFor();
        } else {
          await page.goto(base + '/opportunities');
          await page.getByRole('heading', { name: f.prefix + ' Upcoming 00', exact: true }).waitFor();
        }
        await page.evaluate(() => new Promise(resolve => requestAnimationFrame(() => requestAnimationFrame(resolve))));
        times.push(Math.round((performance.now() - started) * 10) / 10);
      }
      samples[journey] = { warmup: times[0], warm: times.slice(1) };
    }
    const evidence = { width, browser: browser.version(), node: process.version, samples };
    fs.writeFileSync(path.join(dir, `core-loads-${width}.json`), JSON.stringify(evidence, null, 2), { mode: 0o600 });
    console.log('MEASURE ' + JSON.stringify(evidence));
    for (const [journey, result] of Object.entries(samples)) for (const ms of result.warm) assert.ok(ms < 2000, `${journey}/${width}: ${ms} ms must be below 2000`);
  }
  async function shot(page, name, width) {
    currentPage = page;
    await page.locator('main').waitFor();
    const overlay = page.locator('.fi-sidebar-close-overlay');
    if (await overlay.isVisible()) { await overlay.click(); await overlay.waitFor({ state: 'hidden' }); }
    await page.evaluate(() => document.fonts.ready);
    assert.equal(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1), true, `${name}/${width} overflow`);
    const file = path.join(dir, `${name}-${width}.png`);
    await page.screenshot({ path: file, fullPage: true });
    fs.chmodSync(file, 0o600);
  }
  async function choose(page, id, value) {
    const trigger = page.locator('#' + id);
    await page.waitForFunction(id => Boolean(document.getElementById(id)?.closest('details')._x_dataStack), id);
    await trigger.focus();
    await page.keyboard.press('ArrowDown');
    await page.waitForFunction(id => document.getElementById(id + '-options').contains(document.activeElement), id);
    await page.keyboard.press('Escape');
    assert.equal(await trigger.evaluate(el => el === document.activeElement), true, 'dropdown Escape returns focus');
    await trigger.click();
    const option = page.locator('#' + id + '-options').getByRole('option', { name: value, exact: true });
    await option.waitFor({ state: 'visible' });
    await option.click();
    await page.waitForFunction(id => !document.getElementById(id).closest('details').open, id);
    assert.equal(await trigger.evaluate(el => el === document.activeElement), true, 'dropdown focus returns');
  }
  async function search(page, input, term) {
    await page.locator(input).fill(term);
    await page.getByRole('button', { name: 'Search', exact: true }).click();
    await page.waitForFunction(term => new URL(location.href).searchParams.get('search') === term, term);
  }
  async function chooseDate(page, id, value) {
    const before = page.url();
    const [year, month] = value.split('-');
    await page.locator('#' + id).click();
    const calendar = page.locator('#' + id + '-calendar');
    await page.waitForFunction(id => document.getElementById(id + '-calendar').contains(document.activeElement) && Boolean(document.activeElement?.dataset.date), id);
    assert.deepEqual(await calendar.locator('.date-picker-weekdays span').allTextContents(), ['Mo', 'Tu', 'We', 'Th', 'Fr', 'Sa', 'Su'], 'Monday-first calendar');
    await calendar.getByRole('spinbutton', { name: 'Year', exact: true }).fill(year);
    await calendar.getByRole('spinbutton', { name: 'Year', exact: true }).press('Enter');
    await page.waitForFunction(id => document.getElementById(id + '-calendar').contains(document.activeElement) && Boolean(document.activeElement?.dataset.date), id);
    await chooseMonth(page, id, Number(month) - 1);
    await calendar.locator(`[data-date="${value}"]`).click();
    if (new URL(before).pathname === '/opportunities') assert.equal(page.url(), before, 'public date selection remains pending until Search');
    assert.equal(await page.locator('#' + id + '-value').innerText(), value.split('-').reverse().join('.') + '.', 'numeric Serbian picker display');
    if (['opportunity-from', 'opportunity-to'].includes(id)) assert.equal(await page.locator(`input[type=hidden][name="${id.endsWith('from') ? 'from' : 'to'}"]`).inputValue(), value);
  }
  function monthName(index) {
    return ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'][index];
  }
  async function chooseMonth(page, id, month) {
    await page.locator('#' + id + '-month').click();
    await page.locator('#' + id + '-month-options').getByRole('option', { name: monthName(month), exact: true }).click();
    await page.waitForFunction(({ id, month }) => document.getElementById(id + '-month-selection')?.textContent === month, { id, month: monthName(month) });
  }
  async function dateKeyboard(page) {
    const trigger = page.locator('#opportunity-from');
    await trigger.click();
    const calendar = page.locator('#opportunity-from-calendar');
    await page.waitForFunction(() => Boolean(document.activeElement?.dataset.date));
    await shot(page, 'guest-calendar', page.viewportSize().width);
    const first = await page.locator(':focus').getAttribute('data-date');
    assert.ok(first, 'opening focuses a calendar day');
    assert.equal(await page.locator('#opportunity-from-month-selection').innerText(), monthName(Number(first.split('-')[1]) - 1), 'month selector matches opened calendar');
    await page.keyboard.press('ArrowRight');
    await page.waitForFunction(first => Date.parse(document.activeElement?.dataset.date) - Date.parse(first) === 86400000, first);
    await page.keyboard.press('ArrowDown');
    await page.waitForFunction(first => Date.parse(document.activeElement?.dataset.date) - Date.parse(first) === 8 * 86400000, first);
    const moved = await page.locator(':focus').getAttribute('data-date');
    assert.equal(await page.locator('#opportunity-from-month-selection').innerText(), monthName(Number(moved.split('-')[1]) - 1), 'month selector follows keyboard navigation');
    assert.equal((Date.parse(moved) - Date.parse(first)) / 86400000, 8, 'arrows move by day and week');
    await page.keyboard.press('Enter');
    assert.equal(await page.locator('input[type=hidden][name=from]').inputValue(), moved);
    await trigger.click();
    await page.keyboard.press('Escape');
    assert.equal(await trigger.evaluate(el => el === document.activeElement), true, 'calendar Escape returns focus');
    await trigger.click();
    await page.getByRole('heading', { name: 'Opportunities', exact: true }).click();
    assert.equal(await calendar.isVisible(), false, 'outside click closes calendar');
    await trigger.click();
    await calendar.getByRole('button', { name: 'Clear date', exact: true }).click();
    assert.equal(await page.locator('input[type=hidden][name=from]').inputValue(), '');
    assert.equal(await page.locator('#opportunity-from-value').innerText(), 'DD.MM.YYYY.', 'empty date format hint');
    assert.equal(await trigger.evaluate(el => el === document.activeElement), true, 'Clear returns focus');
    const values = await page.locator('#opportunity-filters').evaluate(form => new FormData(form).getAll('from'));
    assert.deepEqual(values, [''], 'one successful value per date field');
  }
  async function compactCalendar(page, width) {
    const trigger = page.locator('#opportunity-from');
    const calendar = page.locator('#opportunity-from-calendar');
    const month = page.locator('#opportunity-from-month');
    const monthText = page.locator('#opportunity-from-month-selection');
    const menu = page.locator('#opportunity-from-month-options');
    const year = calendar.getByLabel('Year', { exact: true });
    await page.evaluate(() => {
      window.calendarMonthChanges = [];
      document.getElementById('opportunity-from').closest('.date-picker').addEventListener('dropdown-change', event => window.calendarMonthChanges.push(event.detail));
    });
    await trigger.click();
    const heights = [];
    for (const [targetYear, targetMonth, cells] of [[2021, 1, 28], [2026, 3, 35], [2026, 7, 42]]) {
      await year.fill(String(targetYear));
      await year.press('Tab');
      await chooseMonth(page, 'opportunity-from', targetMonth);
      await page.waitForFunction(cells => document.querySelectorAll('#opportunity-from-calendar .date-picker-cell').length === cells, cells);
      assert.equal(await calendar.locator('.date-picker-cell').count(), cells, 'only required calendar weeks render');
      const geometry = await calendar.evaluate(el => {
        const rect = selector => el.querySelector(selector).getBoundingClientRect();
        const month = rect('.date-picker-month summary');
        const year = rect('input[aria-label=Year]');
        return { monthHeight: month.height, yearHeight: year.height, aligned: Math.abs(month.top - year.top),
          clearGap: rect('.date-picker-clear').top - rect('.date-picker-days').bottom, height: el.getBoundingClientRect().height };
      });
      assert.equal(geometry.monthHeight, 36);
      assert.equal(geometry.yearHeight, 36);
      assert.ok(geometry.aligned <= 1, 'compact month/year controls align');
      assert.ok(Math.abs(geometry.clearGap) <= 1, 'Clear directly follows the final week');
      heights.push(geometry.height);
    }
    assert.ok(Math.abs(heights[1] - heights[0] - 44) <= 1 && Math.abs(heights[2] - heights[1] - 44) <= 1, 'four/five/six weeks grow by one day row');
    await calendar.getByRole('button', { name: 'Next month', exact: true }).click();
    await page.waitForFunction(() => document.getElementById('opportunity-from-month-selection').textContent === 'September');
    await calendar.getByRole('button', { name: 'Previous month', exact: true }).click();
    await page.waitForFunction(() => document.getElementById('opportunity-from-month-selection').textContent === 'August');
    await year.fill('2027');
    await year.press('Tab');
    assert.equal(await monthText.innerText(), 'August', 'year change retains synchronized month');
    await year.fill('2026');
    await year.press('Tab');
    await chooseMonth(page, 'opportunity-from', 0);
    await calendar.locator('[data-date="2026-01-31"]').focus();
    await page.keyboard.press('ArrowRight');
    await page.waitForFunction(() => document.activeElement?.dataset.date === '2026-02-01');
    assert.equal(await monthText.innerText(), 'February', 'keyboard crossing synchronizes shared month');
    const changes = await page.evaluate(() => window.calendarMonthChanges);
    assert.ok(changes.length >= 4 && changes.every(change => change.id === 'opportunity-from-month' && typeof change.value === 'number' && change.value >= 0 && change.value <= 11), 'public month change payload stays numeric');
    await month.click();
    const optionGeometry = await menu.getByRole('option', { name: 'February', exact: true }).boundingBox();
    assert.equal(optionGeometry.height, 36, 'month options use compact shared styling');
    await shot(page, 'guest-calendar-month-menu', width);
    await page.keyboard.press('ArrowDown');
    await page.keyboard.press('Escape');
    assert.equal(await menu.isVisible(), false, 'first Escape closes month menu');
    assert.equal(await calendar.isVisible(), true, 'first Escape preserves calendar');
    assert.equal(await month.evaluate(el => el === document.activeElement), true);
    await page.keyboard.press('Escape');
    assert.equal(await calendar.isVisible(), false, 'second Escape closes calendar');
    assert.equal(await trigger.evaluate(el => el === document.activeElement), true);
    await trigger.click();
    await month.click();
    await page.getByRole('heading', { name: 'Opportunities', exact: true }).click();
    assert.equal(await calendar.isVisible(), false, 'outside dismisses calendar with nested menu');
    await trigger.click();
    assert.equal(await menu.isVisible(), false, 'reopening calendar leaves month menu closed');
    await calendar.getByRole('button', { name: 'Clear date', exact: true }).click();
  }
  async function opportunityFilterGeometry(page, width) {
    await page.locator('#opportunity-from').waitFor({ state: 'visible' });
    const fields = await page.locator('.opportunity-filter-groups').evaluate(grid =>
      ['category', 'from', 'to'].map(name => {
        const control = grid.querySelector('#opportunity-' + name);
        const label = grid.querySelector('#opportunity-' + name + '-label');
        const root = control.closest('.multi-select-field, .date-picker');
        const rect = control.getBoundingClientRect();
        const labelRect = label.getBoundingClientRect();
        const fieldRect = root.getBoundingClientRect();
        return { top: rect.top, bottom: rect.bottom, left: rect.left, right: rect.right, height: rect.height,
          gap: rect.top - labelRect.bottom, fieldLeft: fieldRect.left, fieldRight: fieldRect.right,
          labelFont: getComputedStyle(label).fontSize, labelLineHeight: getComputedStyle(label).lineHeight };
      }));
    const spread = key => Math.max(...fields.map(field => field[key])) - Math.min(...fields.map(field => field[key]));
    assert.ok(spread('height') <= 1, `${width}px equal filter control heights`);
    assert.ok(spread('gap') <= 1, `${width}px equal label-to-control gaps`);
    assert.equal(new Set(fields.map(field => field.labelFont)).size, 1, 'equal label font size');
    assert.equal(new Set(fields.map(field => field.labelLineHeight)).size, 1, 'equal label line height');
    for (const field of fields) {
      assert.ok(Math.abs(field.left - field.fieldLeft) <= 1 && Math.abs(field.right - field.fieldRight) <= 1, `${width}px filter fills its track`);
      assert.ok(field.left >= 0 && field.right <= width + 1, `${width}px filter does not overflow`);
    }
    for (const edge of width > 800 ? ['top', 'bottom'] : ['left', 'right']) {
      assert.ok(spread(edge) <= 1, `${width}px aligned filter ${edge} edges`);
    }
  }
  async function opportunityDateFocus(page, width) {
    const category = page.locator('#opportunity-category');
    await category.focus();
    await page.keyboard.press('Shift+Tab');
    await page.keyboard.press('Tab');
    assert.equal(await category.evaluate(el => el.matches(':focus-visible')), true, 'Category keyboard focus remains visible');
    const categoryRing = await category.evaluate(el => ({ width: getComputedStyle(el).outlineWidth, offset: getComputedStyle(el).outlineOffset }));
    assert.deepEqual(categoryRing, { width: '3px', offset: '3px' }, 'shared Category focus stays unchanged');
    const ring = locator => locator.evaluate(el => {
      const css = getComputedStyle(el);
      return { visible: el.matches(':focus-visible'), thickness: parseFloat(css.outlineWidth), offset: parseFloat(css.outlineOffset),
        color: css.outlineColor, brand: getComputedStyle(document.documentElement).getPropertyValue('--brand-dark').trim(), radius: parseFloat(css.borderRadius) };
    });
    const checkRing = async locator => {
      const focus = await ring(locator);
      assert.equal(focus.visible, true, `${width}px date control keyboard focus visible`);
      assert.ok(focus.thickness >= 2 && focus.thickness + Math.max(0, focus.offset) <= 4, 'compact visible date ring');
      const brandColor = await page.evaluate(brand => { const el = document.createElement('span'); el.style.color = brand; document.body.append(el); const color = getComputedStyle(el).color; el.remove(); return color; }, focus.brand);
      assert.equal(focus.color, brandColor, 'date focus uses brand-dark');
      assert.ok(focus.radius >= 4 && focus.radius <= 8, 'date focus follows control shape');
    };
    for (const id of ['opportunity-from', 'opportunity-to']) {
      const trigger = page.locator('#' + id);
      await trigger.scrollIntoViewIfNeeded();
      const before = await trigger.boundingBox();
      await page.keyboard.press('Tab');
      assert.equal(await trigger.evaluate(el => el === document.activeElement), true, 'Tab reaches each date trigger');
      await checkRing(trigger);
      const after = await trigger.boundingBox();
      assert.equal(after.width, before.width);
      assert.equal(after.height, before.height);
      await page.keyboard.press('Enter');
      await page.waitForFunction(id => Boolean(document.activeElement?.dataset.date) && document.getElementById(id + '-calendar').contains(document.activeElement), id);
      await checkRing(page.locator(':focus'));
      const calendar = page.locator('#' + id + '-calendar');
      for (const control of [page.locator('#' + id + '-month'), calendar.getByLabel('Year', { exact: true })]) {
        await control.focus();
        await checkRing(control);
      }
      await page.keyboard.press('Escape');
      assert.equal(await trigger.evaluate(el => el === document.activeElement), true, 'Escape returns date trigger focus');
      await checkRing(trigger);
      assert.equal(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1), true, 'compact ring causes no overflow');
    }
  }
  async function opportunityLanding(page, count) {
    await page.waitForFunction(count => document.querySelector('.mentor-results [role=status]')?.textContent.trim() === count + ' opportunities found.', count);
    assert.equal(new URL(page.url()).hash, '#opportunity-results');
    assert.equal(await page.locator('#opportunity-results').count(), 1, 'unique opportunity fragment');
    await page.waitForLoadState('load');
    const landing = await page.locator('#opportunity-results').evaluate(target => {
      const form = document.getElementById('opportunity-filters');
      const formRect = form.getBoundingClientRect();
      return { beforeForm: target.nextElementSibling === form, section: target.matches('section.mentor-results'),
        top: target.getBoundingClientRect().top, formTop: formRect.top, formBottom: formRect.bottom, viewport: innerHeight };
    });
    if (count <= 3) {
      assert.equal(landing.beforeForm, true, 'short result target immediately precedes filters');
      assert.equal(landing.section, false);
      assert.ok(landing.formTop >= 0 && landing.formBottom <= landing.viewport, 'short result filters stay in viewport');
    } else {
      assert.equal(landing.section, true, 'larger result target belongs to results');
      assert.ok(landing.top >= 0 && landing.top <= 128, 'larger results land near viewport top');
    }
  }
  function publicDate(value) {
    const parts = Object.fromEntries(new Intl.DateTimeFormat('en-GB', { timeZone: 'Europe/Belgrade',
      day: '2-digit', month: '2-digit', year: 'numeric', hour: '2-digit', minute: '2-digit', hourCycle: 'h23' }).formatToParts(new Date(value)).map(part => [part.type, part.value]));
    return `${parts.day}.${parts.month}.${parts.year}.`;
  }
  async function confirmation(page, title) {
    await page.getByRole('heading', { name: title, exact: true }).waitFor();
    await page.waitForFunction(() => document.activeElement?.id === 'opportunity-confirm-heading');
  }
  async function archive(page, reason) {
    await page.getByRole('button', { name: 'Archive', exact: true }).click();
    await confirmation(page, 'Confirm archive');
    await page.getByRole('button', { name: 'Confirm Archive', exact: true }).click();
    await page.locator('#opportunity-reason-error').filter({ hasText: /required/ }).waitFor();
    await page.locator('#opportunity-reason').fill(reason);
    await page.getByRole('button', { name: 'Confirm Archive', exact: true }).click();
    await page.getByRole('status').filter({ hasText: 'Archived. Public access is removed;' }).waitFor();
  }
  async function cardStyle(card, hover = false) {
    if (hover) await card.hover();
    await card.evaluate(el => Promise.all(el.parentElement.getAnimations().map(animation => animation.finished.catch(() => {}))));
    return card.evaluate(el => {
      const css = getComputedStyle(el);
      const row = getComputedStyle(el.parentElement);
      return { padding: [css.paddingTop, css.paddingRight, css.paddingBottom, css.paddingLeft],
        heading: getComputedStyle(el.querySelector('h3')).fontSize,
        fact: getComputedStyle(el.querySelector('dd')).fontSize,
        label: getComputedStyle(el.querySelector('dt')).fontSize,
        border: row.borderTopWidth, radius: row.borderRadius,
        borderColor: row.borderTopColor, shadow: row.boxShadow };
    });
  }
  async function compareMentorCard(page, card, reference) {
    assert.equal(await card.locator('a,button,input,select,textarea').count(), 0, 'whole card contains no nested control');
    await page.mouse.move(0, 0);
    assert.deepEqual(await cardStyle(card), reference.normal, 'canonical Mentor card geometry/type/border');
    assert.deepEqual(await cardStyle(card, true), reference.hover, 'canonical Mentor card hover shadow/border');
  }
  async function activityStability(page, first, second) {
    // Existing cards remain visible while the preceding Search is in flight.
    // Observe detail-only mutations after that explicitly requested work settles.
    await page.waitForFunction(() => {
      const form = document.getElementById('activity-search').closest('form');
      return !form.querySelector('button[type=submit]').disabled
        && form.getAttribute('aria-busy') === 'false'
        && form.closest('.activity-workspace').getAttribute('aria-busy') === 'false';
    });
    await first.scrollIntoViewIfNeeded();
    await page.mouse.move(0, 0);
    await page.evaluate(() => {
      const input = document.getElementById('activity-search');
      const form = input.closest('form');
      const root = form.closest('.activity-workspace');
      const search = form.querySelector('button[type=submit]');
      const rect = input.getBoundingClientRect();
      const probe = window.activityProbe = { input, form, root, search, value: input.value,
        rect: { x: rect.x, y: rect.y, width: rect.width, height: rect.height }, scroll: scrollY, mutations: [] };
      probe.observer = new MutationObserver(records => {
        for (const record of records) {
          if (record.attributeName === 'disabled' && (record.target.hasAttribute('disabled') || record.oldValue !== null)) probe.mutations.push('disabled');
          if (record.attributeName === 'aria-busy' && ((record.target.getAttribute('aria-busy') ?? 'false') !== 'false' || (record.oldValue !== null && record.oldValue !== 'false'))) probe.mutations.push('busy');
        }
      });
      for (const target of [search, form, root]) probe.observer.observe(target, { attributes: true, attributeOldValue: true, attributeFilter: ['disabled', 'aria-busy'] });
    });
    const delay = async route => {
      const request = route.request();
      if (request.method() === 'POST') {
        const body = request.postDataJSON();
        if (body?.components?.some(component => component.calls?.some(call => ['selectEvent', 'applyFilters'].includes(call.method)))) {
          await new Promise(resolve => setTimeout(resolve, 350));
        }
      }
      await route.continue();
    };
    await page.route('**/livewire*/**', delay);
    const stable = async () => {
      const actual = await page.evaluate(() => {
        const probe = window.activityProbe;
        const rect = probe.input.getBoundingClientRect();
        return { sameInput: document.getElementById('activity-search') === probe.input,
          sameForm: probe.input.closest('form') === probe.form, sameRoot: probe.form.closest('.activity-workspace') === probe.root,
          value: probe.input.value, expectedValue: probe.value, scroll: scrollY, expectedScroll: probe.scroll,
          rect: { x: rect.x, y: rect.y, width: rect.width, height: rect.height }, expectedRect: probe.rect, mutations: probe.mutations };
      });
      assert.equal(actual.sameInput && actual.sameForm && actual.sameRoot, true, 'Activity toggle preserves actual filter DOM nodes');
      assert.equal(actual.value, actual.expectedValue, 'Activity toggle preserves search text');
      assert.ok(Math.abs(actual.scroll - actual.expectedScroll) <= 2, 'Activity toggle does not scroll beyond browser pixel rounding');
      assert.deepEqual({ ...actual.rect, y: actual.rect.y + actual.scroll },
        { ...actual.expectedRect, y: actual.expectedRect.y + actual.expectedScroll }, 'Activity toggle does not move filters in the document');
      assert.deepEqual(actual.mutations, [], 'detail requests never transiently disable Search or mark filters busy');
    };
    const expanded = async (card, value) => page.waitForFunction(({ id, value }) => document.getElementById(id)?.getAttribute('aria-expanded') === value, { id: await card.getAttribute('id'), value: String(value) });
    try {
      await first.click({ trial: true });
      await page.evaluate(() => {
        const probe = window.activityProbe;
        const rect = probe.input.getBoundingClientRect();
        probe.scroll = scrollY;
        probe.rect = { x: rect.x, y: rect.y, width: rect.width, height: rect.height };
      });
      await first.click();
      await expanded(first, true);
      await page.getByText('Internal reason (administrators only)', { exact: true }).waitFor();
      await page.getByText('Private deletion ' + page.viewportSize().width, { exact: true }).waitFor();
      await stable();
      await page.keyboard.press('Enter');
      await expanded(first, false);
      assert.ok(await first.evaluate(el => parseFloat(getComputedStyle(el.parentElement).outlineWidth) >= 2), 'Activity keyboard focus uses the shared Mentor ring');
      await stable();
      await page.keyboard.press('Space');
      await expanded(first, true);
      await stable();
      await second.evaluate(el => el.focus({ preventScroll: true }));
      await page.keyboard.press('Enter');
      await expanded(second, true);
      await expanded(first, false);
      await stable();
      await page.keyboard.press('Space');
      await expanded(second, false);
      await stable();
      assert.equal(await page.getByRole('button', { name: 'Close event details', exact: true }).count(), 0, 'card itself closes Activity detail');
      const fields = await page.locator('#activity-search').evaluate(() => ({
        from: document.querySelector('#activity-from-native').value, to: document.querySelector('#activity-to-native').value,
        action: document.getElementById('activity-action-selection').textContent,
      }));
      await page.evaluate(() => { window.activityProbe.mutations = []; });
      await page.locator('#activity-search').fill('No matching activity ' + Date.now());
      await page.getByRole('button', { name: 'Search', exact: true }).click();
      await page.waitForFunction(() => window.activityProbe.mutations.includes('disabled') && window.activityProbe.mutations.includes('busy'));
      await page.waitForFunction(() => document.querySelectorAll('.activity-cards > li').length === 0);
      await page.getByRole('status').filter({ hasText: 'No activity found.' }).waitFor();
      assert.deepEqual(await page.locator('#activity-search').evaluate(() => ({
        from: document.querySelector('#activity-from-native').value, to: document.querySelector('#activity-to-native').value,
        action: document.getElementById('activity-action-selection').textContent,
      })), fields, 'Search refreshes island while retaining date/dropdown filters');
    } finally {
      await page.unroute('**/livewire*/**', delay);
      await page.evaluate(() => window.activityProbe?.observer.disconnect());
    }
  }
  try {
    for (const width of [390, 768, 1280]) {
      const guest = await actor(width);
      await measureCoreLoads(guest, width);
      await guest.goto(base + '/opportunities');
      await guest.getByRole('heading', { name: 'Opportunities', exact: true }).waitFor();
      await opportunityFilterGeometry(guest, width);
      await opportunityDateFocus(guest, width);
      await dateKeyboard(guest);
      await compactCalendar(guest, width);
      const titles = await guest.locator('.opportunity-card h2, .opportunity-card h3').allTextContents();
      assert.deepEqual(titles.filter(title => title.startsWith(f.prefix)), Array.from({ length: 12 }, (_, i) => `${f.prefix} Upcoming ${String(i).padStart(2, '0')}`), 'stable upcoming date/id order');
      assert.equal((await guest.locator('main').innerText()).includes(f.prefix + ' Past'), false);
      const firstDate = publicDate(inspect().opportunities.find(row => row.id === f.opportunities['Upcoming 00']).occurs_at);
      assert.ok((await guest.locator('.opportunity-card .opportunity-date').first().innerText()).includes(firstDate), 'numeric card date in Belgrade time');
      await shot(guest, 'guest-default', width);
      await guest.locator('nav.pagination').getByRole('link', { name: width === 390 ? 'Next' : 'Go to page 2', exact: true }).click();
      assert.equal(new URL(guest.url()).searchParams.get('page'), '2');
      await opportunityLanding(guest, 15);
      await choose(guest, 'opportunity-category', 'Event');
      assert.equal(new URL(guest.url()).searchParams.get('category'), null, 'draft filter unapplied');
      await guest.getByRole('button', { name: 'Search', exact: true }).click();
      assert.equal(new URL(guest.url()).searchParams.has('page'), false, 'Search resets page');
      assert.equal(await guest.locator('.opportunity-card').count(), 5);
      await opportunityLanding(guest, 5);
      const date = new Intl.DateTimeFormat('en-CA', { timeZone: 'Europe/Belgrade', year: 'numeric', month: '2-digit', day: '2-digit' }).format(new Date(inspect().opportunities.find(row => row.id === f.opportunities['Upcoming 01']).occurs_at));
      await chooseDate(guest, 'opportunity-from', date);
      await chooseDate(guest, 'opportunity-to', date);
      await guest.getByRole('button', { name: 'Search', exact: true }).click();
      assert.equal(new URL(guest.url()).searchParams.get('from'), date);
      assert.equal(new URL(guest.url()).searchParams.get('to'), date);
      assert.deepEqual(await guest.locator('.opportunity-card h3').allTextContents(), [f.prefix + ' Upcoming 01'], 'inclusive category/date intersection');
      await opportunityLanding(guest, 1);
      await choose(guest, 'opportunity-category', 'All categories');
      await guest.getByRole('button', { name: 'Search', exact: true }).click();
      await opportunityLanding(guest, 2);
      const endDate = new Intl.DateTimeFormat('en-CA', { timeZone: 'Europe/Belgrade', year: 'numeric', month: '2-digit', day: '2-digit' }).format(new Date(inspect().opportunities.find(row => row.id === f.opportunities['Upcoming 07']).occurs_at));
      await choose(guest, 'opportunity-category', 'Event');
      await chooseDate(guest, 'opportunity-to', endDate);
      await guest.getByRole('button', { name: 'Search', exact: true }).click();
      await opportunityLanding(guest, 3);
      await chooseDate(guest, 'opportunity-from', '2098-01-01');
      await chooseDate(guest, 'opportunity-to', '2098-01-02');
      await guest.getByRole('button', { name: 'Search', exact: true }).click();
      await guest.getByRole('heading', { name: 'No opportunities match your search.', exact: true }).waitFor();
      await opportunityLanding(guest, 0);
      await guest.locator('#opportunity-from').click();
      await guest.locator('#opportunity-from-calendar').getByRole('button', { name: 'Clear date', exact: true }).click();
      await guest.getByRole('button', { name: 'Search', exact: true }).click();
      assert.equal(new URL(guest.url()).searchParams.get('from'), '', 'cleared value submits empty');
      await guest.getByRole('link', { name: 'Clear filters', exact: true }).click();
      await guest.locator('#opportunity-past').check();
      await guest.getByRole('button', { name: 'Search', exact: true }).click();
      await guest.locator('nav.pagination').getByRole('link', { name: width === 390 ? 'Next' : 'Go to page 2', exact: true }).click();
      await guest.getByRole('heading', { name: f.prefix + ' Past', exact: true }).waitFor();
      await shot(guest, 'guest-past', width);
      await guest.goto(base + '/opportunities/' + f.opportunities.Past);
      await guest.getByRole('heading', { name: f.prefix + ' Past', exact: true }).waitFor();
      assert.match(await guest.locator('main').innerText(), /<script>plain text<\/script>/);
      assert.ok((await guest.locator('main').innerText()).includes(publicDate(inspect().opportunities.find(row => row.id === f.opportunities.Past).occurs_at)), 'numeric detail date in Belgrade time');
      const external = guest.getByRole('link', { name: 'Visit opportunity website', exact: false });
      assert.equal(await external.getAttribute('href'), 'https://example.test/opportunity');
      assert.equal(await external.getAttribute('target'), '_blank');
      assert.equal(await external.getAttribute('rel'), 'noopener noreferrer');
      assert.equal((await guest.locator('body').innerText()).includes('Private routine fixture note'), false);
      await shot(guest, 'guest-detail', width);
      // HTTP probes avoid treating expected denial responses as uncaught console errors.
      assert.equal((await guest.request.get(base + '/opportunities/' + f.opportunities.Private)).status(), 404);
      await guest.goto(base + '/');
      await guest.getByRole('heading', { name: 'Upcoming opportunities', exact: true }).waitFor();
      assert.equal(await guest.locator('.opportunity-card').count(), 3, 'production projection, samples disabled');
      assert.equal((await guest.locator('main').innerText()).includes('Ideas into Impact'), false);
      await guest.goto(base + '/opportunities');
      const card = guest.locator('a.opportunity-card').first();
      const href = await card.getAttribute('href');
      await card.focus();
      await guest.keyboard.press('Enter');
      await guest.waitForURL(href);

      const admin = await actor(width);
      await login(admin, f.administrator, true);
      await reportJourney(admin, width);
      const mentorUrl = await admin.getByRole('link', { name: 'Mentors', exact: true }).getAttribute('href');
      await admin.goto(mentorUrl + '?tab=all');
      const mentorCard = admin.locator('.mentor-clickable-card > .mentor-workspace-card-link').first();
      await mentorCard.waitFor();
      await admin.mouse.move(0, 0);
      const mentorReference = { normal: await cardStyle(mentorCard), hover: await cardStyle(mentorCard, true) };
      await admin.goto(base + '/admin/opportunities');
      for (const label of ['Mentors', 'Users', 'Opportunities', 'Mentorship requests', 'Categories', 'Activity history']) assert.ok(await admin.getByRole('link', { name: label, exact: true }).count(), label + ' navigation');
      const title = `${f.prefix} Browser ${width}`;
      const newButton = admin.getByRole('button', { name: 'New opportunity', exact: true });
      await newButton.click();
      const editor = admin.locator('dialog.admin-editor-dialog');
      await editor.waitFor({ state: 'visible' });
      await admin.keyboard.press('Escape');
      await editor.waitFor({ state: 'hidden' });
      assert.equal(inspect().opportunities.some(row => row.title === title), false, 'cancel creates no record');
      await newButton.click();
      await editor.waitFor({ state: 'visible' });
      await admin.waitForFunction(() => document.activeElement?.id === 'opportunity-editor-heading');
      assert.equal(await admin.locator('#opportunity-editor-heading').evaluate(el => getComputedStyle(el).outlineStyle), 'none', 'programmatic heading has no purple box');
      for (const [id, value] of Object.entries({ 'opportunity-title': title, 'opportunity-description': 'Full browser opportunity <script>text only</script> Željka 学生', 'opportunity-source': 'Consortium', 'opportunity-link': 'https://example.test/funding', 'opportunity-note': 'Private optional note ' + width })) await admin.locator('#' + id).fill(value);
      await choose(admin, 'opportunity-category', 'Funding');
      await admin.getByRole('button', { name: 'Create and publish', exact: true }).click();
      await admin.locator('#opportunity-date[aria-invalid=true]').waitFor();
      assert.equal(await editor.isVisible(), true, 'validation stays in modal');
      await chooseDate(admin, 'opportunity-date', '2099-06-10');
      assert.equal(await editor.locator('input[type="datetime-local"]').count(), 0, 'date-only editor');
      await shot(admin, 'create-opportunity-modal', width);
      await admin.getByRole('button', { name: 'Create and publish', exact: true }).click();
      await editor.waitFor({ state: 'hidden' });
      await admin.getByRole('status').filter({ hasText: 'Opportunity created and published.' }).waitFor();
      let record = inspect().opportunities.find(row => row.title === title);
      assert.equal(record.status, 'published');
      assert.ok(record.published_at);
      assert.equal((await guest.request.get(base + '/opportunities/' + record.id)).status(), 200, 'new opportunity immediately public');
      const recordCard = admin.locator('#opportunity-card-' + record.id);
      assert.equal(await recordCard.locator('a,button,input').count(), 0, 'card has no nested interactive controls');
      assert.match(await recordCard.innerText(), /10\.06\.2099\./);
      assert.doesNotMatch(await recordCard.innerText(), /\d{2}:\d{2}/, 'opportunity card has no hours');
      await recordCard.focus();
      await admin.keyboard.press('Tab');
      await admin.keyboard.press('Shift+Tab');
      assert.notEqual(await recordCard.evaluate(el => getComputedStyle(el).outlineStyle), 'none', 'keyboard card focus remains visible');
      await admin.keyboard.press('Enter');
      await editor.waitFor({ state: 'visible' });
      const edited = title + ' updated';
      await admin.locator('#opportunity-title').fill(edited);
      await admin.locator('#opportunity-note').fill('Private optional edit note ' + width);
      await admin.getByRole('button', { name: 'Save published changes', exact: true }).click();
      await editor.waitFor({ state: 'hidden' });
      await guest.goto(base + '/opportunities/' + record.id);
      await guest.getByRole('heading', { name: edited, exact: true }).waitFor();
      assert.equal(inspect().opportunities.find(row => row.id === record.id).published_at, record.published_at);
      await recordCard.click();
      await editor.waitFor({ state: 'visible' });
      await archive(admin, 'Private published archive ' + width);
      assert.equal((await guest.request.get(base + '/opportunities/' + record.id)).status(), 404);
      await shot(admin, 'archive-confirmed', width);
      await admin.getByRole('button', { name: 'Restore to Published', exact: true }).click();
      await admin.getByRole('button', { name: 'Confirm Restore', exact: true }).click();
      await admin.getByRole('button', { name: 'Save published changes', exact: true }).waitFor();
      assert.equal((await guest.request.get(base + '/opportunities/' + record.id)).status(), 200);
      await admin.getByRole('button', { name: 'Delete permanently', exact: true }).click();
      await confirmation(admin, 'Confirm permanent deletion');
      assert.equal(inspect().opportunities.find(row => row.id === record.id).status, 'published', 'deletion needs no preceding archive');
      await admin.locator('#opportunity-reason').fill('Private deletion ' + width);
      await admin.locator('#opportunity-confirmation').fill('wrong title');
      await admin.getByRole('button', { name: 'Confirm permanent deletion', exact: true }).click();
      await admin.locator('#opportunity-confirmation-error').filter({ hasText: /exact/ }).waitFor();
      await admin.locator('#opportunity-confirmation').fill(edited);
      await admin.getByRole('button', { name: 'Confirm permanent deletion', exact: true }).click();
      await editor.waitFor({ state: 'hidden' });
      await admin.getByRole('status').filter({ hasText: 'Opportunity permanently deleted.' }).waitFor();
      assert.equal(inspect().opportunities.some(row => row.id === record.id), false);
      await shot(admin, 'deleted-history', width);

      const second = await actor(width);
      await login(second, f.mentor);
      await second.goto(base + '/account/mentor-profile');
      const before = inspect();
      await admin.goto(base + '/admin/users');
      await search(admin, '#user-search', f.prefix);
      const body = await admin.locator('main').innerText();
      for (const role of ['Administrator', 'Student', 'Startup', 'Mentor']) assert.ok(body.includes(role));
      assert.match(body, /Profile completeness/);
      const staticUser = admin.locator('.mentor-static-card').first();
      assert.equal(await staticUser.locator('button,a,input').count(), 0, 'self/non-actionable user stays static');
      await compareMentorCard(admin, admin.locator('#user-action-' + f.users.mentor), mentorReference);
      await choose(admin, 'user-role', 'Mentor');
      await admin.getByRole('button', { name: 'Search', exact: true }).click();
      await admin.waitForFunction(() => new URL(location.href).searchParams.get('role') === 'mentor');
      await admin.locator('#user-action-' + f.users.mentor).click();
      await admin.waitForFunction(() => document.activeElement?.id === 'user-confirm-heading');
      const privateReason = 'Private moderation reason ' + width;
      await admin.locator('#user-reason').fill(privateReason);
      await shot(admin, 'user-confirmation', width);
      await admin.getByRole('button', { name: 'Confirm deactivation', exact: true }).click();
      await admin.getByRole('button', { name: 'Restore access for ' + f.names.mentor, exact: true }).waitFor();
      await second.goto(base + '/account/mentor-profile');
      assert.equal(new URL(second.url()).pathname, '/login', 'second database session revoked');
      await second.locator('input[type=email]').fill(f.mentor);
      await second.locator('input[type=password]').fill(f.password);
      await second.getByRole('button', { name: 'Log in', exact: true }).click();
      await second.getByText('The email or password is incorrect.', { exact: true }).waitFor();
      assert.equal((await second.locator('body').innerText()).includes(privateReason), false);
      await second.goto(base + '/forgot-password');
      assert.match(await second.locator('body').innerText(), /Contact/);
      assert.equal((await guest.request.get(base + '/mentors/' + f.profiles.mentor)).status(), 404);
      await admin.locator('#user-action-' + f.users.mentor).click();
      await admin.getByRole('button', { name: 'Confirm restoration', exact: true }).click();
      await admin.getByRole('button', { name: 'Deactivate ' + f.names.mentor, exact: true }).waitFor();
      const after = inspect();
      assert.deepEqual(after.mentor, before.mentor, 'moderation preserves approval/consent/hiding/profile');
      assert.deepEqual(after.requests, before.requests, 'moderation preserves requests');
      await login(second, f.mentor);
      await second.goto(base + '/account/mentor-profile');
      assert.equal(new URL(second.url()).pathname, '/account/mentor-profile');
      for (const route of ['/admin/users', '/admin/opportunities', '/admin/mentor-taxonomies', '/admin/mentorship-requests', '/admin/activity-history', '/admin/reports']) {
        assert.equal((await second.request.get(base + route)).status(), 403);
        assert.equal(new URL((await guest.request.get(base + route)).url()).pathname, '/admin/login');
      }
      const operator = await actor(width);
      await login(operator, f['guard-admin'], true);
      fixture('stale-admin');
      for (const route of ['/admin/users', '/admin/opportunities', '/admin/mentor-taxonomies', '/admin/mentorship-requests', '/admin/activity-history', '/admin/reports']) {
        const response = await operator.request.get(base + route);
        assert.ok(['/login', '/admin/login'].includes(new URL(response.url()).pathname), 'stale operator denied ' + route);
        assert.equal((await response.text()).includes(f.prefix + ' private request'), false);
      }
      await login(operator, f['guard-admin'], true);
      fixture('inactive-admin');
      const inactive = await operator.request.get(base + '/account/settings');
      assert.equal(inactive.status(), 403);
      assert.match(await inactive.text(), /Your account is not available.*Contact/s);
      for (const route of ['/admin/users', '/admin/opportunities', '/admin/mentor-taxonomies', '/admin/mentorship-requests', '/admin/activity-history', '/admin/reports']) {
        assert.equal(new URL((await operator.request.get(base + route)).url()).pathname, '/admin/login');
      }
      fixture('active-admin');

      await admin.goto(base + '/admin/mentorship-requests');
      await search(admin, '#request-search', f.prefix);
      const requestBefore = inspect();
      for (const status of ['pending', 'accepted', 'declined', 'cancelled', 'expired']) {
        await choose(admin, 'request-status', status[0].toUpperCase() + status.slice(1));
        await admin.getByRole('button', { name: 'Search', exact: true }).click();
        const link = admin.getByRole('link', { name: 'View request #' + f.requests[status], exact: true });
        await link.waitFor();
        await compareMentorCard(admin, link, mentorReference);
        await link.click();
        await admin.getByRole('heading', { name: 'Original message', exact: true }).waitFor();
        const detail = await admin.locator('main').innerText();
        assert.match(detail, /Read-only oversight/);
        assert.match(detail, /<script>plain text<\/script>/);
        for (const secret of ['-mentor-contact@example.test', '-student-contact@example.test', 'Accept request', 'Decline request', 'Cancel request', 'Mentor contact details']) assert.equal(detail.includes(secret), false, 'read-only privacy ' + secret);
        await admin.getByRole('heading', { name: 'Timeline', exact: true }).waitFor();
        if (status === 'pending') await shot(admin, 'request-read-only', width);
        await admin.getByRole('link', { name: 'Back to mentorship requests', exact: true }).click();
      }
      assert.deepEqual(inspect().requests, requestBefore.requests, 'overdue reads never expire or mutate');
      assert.deepEqual(inspect().mail, requestBefore.mail, 'reads never reserve mail');
      await admin.goto(base + '/admin/mentor-taxonomies');
      const category = f.prefix + ' Alpha';
      await admin.getByRole('button', { name: 'Deactivate category ' + category, exact: true }).last().click();
      await admin.getByRole('status').filter({ hasText: 'Category deactivated.' }).waitFor();
      assert.equal(inspect().support_attached, true, 'retirement preserves support pivot');
      assert.deepEqual(inspect().requests, requestBefore.requests);
      await shot(admin, 'categories-retired', width);
      await admin.getByRole('button', { name: 'Activate category ' + category, exact: true }).click();
      await admin.getByRole('status').filter({ hasText: 'Category activated.' }).waitFor();
      await admin.goto(base + '/admin/activity-history');
      await search(admin, '#activity-search', edited);
      await admin.getByText('Deleted opportunity: ' + edited, { exact: true }).first().waitFor();
      await shot(admin, 'activity-deleted', width);
      const today = new Intl.DateTimeFormat('en-CA', { timeZone: 'Europe/Belgrade', year: 'numeric', month: '2-digit', day: '2-digit' }).format(new Date());
      await chooseDate(admin, 'activity-from', today);
      await chooseDate(admin, 'activity-to', today);
      await admin.getByRole('button', { name: 'Search', exact: true }).click();
      assert.equal(await admin.locator('input[type="date"]:visible').count(), 0, 'history uses shared enhanced calendars');
      assert.match(await admin.locator('.activity-cards time').first().innerText(), /\d{2}:\d{2}:\d{2} [+-]\d{2}:\d{2}/, 'exact audit time retained');
      const deletion = admin.getByRole('button', { name: 'Activity Opportunity deleted — Deleted opportunity: ' + edited, exact: true });
      const updated = admin.getByRole('button', { name: 'Activity Opportunity updated — Deleted opportunity: ' + edited, exact: true });
      await compareMentorCard(admin, deletion, mentorReference);
      await activityStability(admin, deletion, updated);
      await search(admin, '#activity-search', edited);
      await updated.click();
      await admin.getByText('Optional internal note (administrators only)', { exact: true }).waitFor();
      await shot(admin, 'activity-private-detail', width);
      console.log(`PASS ${width}px: guest/search/past/detail/home; modal/direct-publish/edit/archive/restore/direct-delete; Users/revocation/restore; Categories; read-only requests; retained activity; keyboard/focus/overflow/privacy`);
      for (const context of contexts.splice(0)) await context.close();
    }
    const fallbackContext = await browser.newContext({ javaScriptEnabled: false, viewport: { width: 390, height: 960 } });
    contexts.push(fallbackContext);
    await fallbackContext.route('**/*', route => [base, assetBase].includes(new URL(route.request().url()).origin) ? route.continue() : route.abort());
    const fallback = await fallbackContext.newPage();
    await fallback.goto(base + '/opportunities');
    const nativeFrom = fallback.locator('#opportunity-from-native');
    assert.equal(await nativeFrom.isVisible(), true, 'native no-JavaScript fallback visible');
    assert.equal(await nativeFrom.isEnabled(), true);
    assert.equal(await fallback.locator('#opportunity-from').isVisible(), false, 'enhanced control absent without JavaScript');
    assert.equal(await fallback.locator('input[type=hidden][name=from]').isDisabled(), true);
    await nativeFrom.fill('2098-01-01');
    await fallback.getByRole('button', { name: 'Search', exact: true }).click();
    assert.deepEqual(new URL(fallback.url()).searchParams.getAll('from'), ['2098-01-01'], 'fallback submits one ISO value');
    await fallback.getByRole('heading', { name: 'No opportunities match your search.', exact: true }).waitFor();
    await opportunityLanding(fallback, 0);
    const fallbackDate = new Intl.DateTimeFormat('en-CA', { timeZone: 'Europe/Belgrade', year: 'numeric', month: '2-digit', day: '2-digit' }).format(new Date(inspect().opportunities.find(row => row.id === f.opportunities['Upcoming 01']).occurs_at));
    await nativeFrom.fill(fallbackDate);
    await fallback.locator('#opportunity-to-native').fill(fallbackDate);
    await fallback.getByRole('button', { name: 'Search', exact: true }).click();
    await opportunityLanding(fallback, 2);
    await nativeFrom.fill('');
    await fallback.locator('#opportunity-to-native').fill('');
    await fallback.getByRole('button', { name: 'Search', exact: true }).click();
    await opportunityLanding(fallback, 15);
    assert.deepEqual(errors, [], 'console/page/external request errors');
    console.log('PASS full: eight requirements and current UAT refinements at 390/768/1280; no external requests/mail; no browser errors');
  } catch (error) {
    if (errors.length) console.error('Browser errors: '+errors.join('\n'));
    for (const [index, context] of contexts.entries()) {
      for (const page of context.pages()) fs.writeFileSync(path.join(dir, `failure-${index}.html`), await page.content().catch(() => ''), { mode: 0o600 });
    }
    if (currentPage && !currentPage.isClosed()) {
      const file = path.join(dir, 'failure.png');
      await currentPage.screenshot({ path: file, fullPage: true }).catch(() => {});
      if (fs.existsSync(file)) fs.chmodSync(file, 0o600);
    }
    throw error;
  } finally { for (const context of contexts) await context.close(); }
};
