// Sends the static site's forms through the real form endpoint, run by
// Cloudflare's own tool (wrangler pages dev), and checks the error and
// confirmation pages with axe, as people would see them.
//
// Build the site first (ddev build-static), then: ddev a11y axe
import { after, before, describe, test } from 'node:test';
import assert from 'node:assert/strict';
import { spawn } from 'node:child_process';
import { createServer } from 'node:net';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';
import { chromium } from 'playwright';
import { AxeBuilder } from '@axe-core/playwright';

const here = dirname(fileURLToPath(import.meta.url));
const root = join(here, '..', '..');
const TAGS = ['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa'];
const FORM = '/form/report-a-pothole/';

/** Finds a free port. */
function freePort() {
  return new Promise((resolve, reject) => {
    const server = createServer();
    server.on('error', reject);
    server.listen(0, '127.0.0.1', () => {
      const { port } = server.address();
      server.close(() => resolve(port));
    });
  });
}

/** Starts wrangler pages dev on html/ with functions/, and waits for it. */
async function startWrangler() {
  const port = await freePort();
  const inspector = await freePort();
  const child = spawn(
    join(here, 'node_modules', '.bin', 'wrangler'),
    ['pages', 'dev', '--ip', '127.0.0.1', '--port', String(port), '--inspector-port', String(inspector)],
    { cwd: root, env: { ...process.env, WRANGLER_SEND_METRICS: 'false', CI: 'true' }, stdio: ['ignore', 'pipe', 'pipe'] },
  );
  let output = '';
  child.stdout.on('data', (chunk) => { output += chunk; });
  child.stderr.on('data', (chunk) => { output += chunk; });
  const url = `http://127.0.0.1:${port}`;
  for (let i = 0; i < 120; i += 1) {
    if (child.exitCode !== null) {
      throw new Error(`wrangler stopped:\n${output}`);
    }
    try {
      if ((await fetch(`${url}${FORM}`)).ok) {
        return { url, stop: () => child.kill() };
      }
    }
    catch {
      // Not listening yet.
    }
    await new Promise((resolve) => setTimeout(resolve, 500));
  }
  child.kill();
  throw new Error(`wrangler didn't start:\n${output}`);
}

let site;
let browser;

before(async () => {
  site = await startWrangler();
  browser = await chromium.launch();
});

after(async () => {
  await browser?.close();
  site?.stop();
});

/** Runs axe and fails on any WCAG 2.2 A or AA violation. */
async function assertAccessible(page) {
  const { violations } = await new AxeBuilder({ page }).withTags(TAGS).analyze();
  assert.deepEqual(violations.map((v) => `${v.id}: ${v.nodes.map((n) => n.target.join(' ')).join(', ')}`), []);
}

/** Opens the pothole form in a new browser context. */
async function openForm(options = {}) {
  const context = await browser.newContext(options);
  const page = await context.newPage();
  const errors = [];
  page.on('pageerror', (error) => errors.push(String(error)));
  await page.goto(site.url + FORM);
  return { context, page, errors };
}

describe('Report a pothole', () => {
  test('with no answers, it comes back with every error', async () => {
    const { context, page, errors } = await openForm();
    try {
      await page.getByRole('button', { name: 'Send report' }).click();
      await page.waitForLoadState();
      assert.match(await page.title(), /^Error: Report a pothole/);
      const summary = page.locator('.error-summary');
      assert.equal(await summary.getByRole('heading').textContent(), 'There is a problem');
      assert.deepEqual(await summary.getByRole('link').allTextContents(), [
        'Enter the street or place name',
        'Describe where the pothole is',
        'Select how big the pothole is',
      ]);
      // Each field is described by its error.
      const street = page.getByRole('textbox', { name: 'Street or place name' });
      assert.match(await street.getAttribute('aria-describedby'), /edit-location--error/);
      assert.equal(await street.getAttribute('aria-invalid'), 'true');
      // The summary's links go to their fields.
      await summary.getByRole('link', { name: 'Select how big the pothole is' }).click();
      assert.equal(await page.evaluate(() => document.activeElement?.id), 'edit-size-small');
      await assertAccessible(page);
      assert.deepEqual(errors, []);
    }
    finally {
      await context.close();
    }
  });

  test('answers are kept when some are wrong', async () => {
    const { context, page } = await openForm();
    try {
      await page.getByLabel('Street or place name').fill('Mill Road');
      await page.getByLabel('Where exactly is the pothole?').fill('Outside number 12 <b>');
      await page.getByLabel('Bigger than a dinner plate').check();
      await page.getByLabel('Email address (optional)').fill('pat@');
      await page.getByRole('button', { name: 'Send report' }).click();
      await page.waitForLoadState();
      assert.deepEqual(await page.locator('.error-summary').getByRole('link').allTextContents(), [
        'Enter an email address in the correct format, like name@example.com',
      ]);
      assert.equal(await page.getByLabel('Street or place name').inputValue(), 'Mill Road');
      assert.equal(await page.getByLabel('Where exactly is the pothole?').inputValue(), 'Outside number 12 <b>');
      assert.ok(await page.getByLabel('Bigger than a dinner plate').isChecked());
      assert.equal(await page.getByLabel('Email address (optional)').inputValue(), 'pat@');
      await assertAccessible(page);
    }
    finally {
      await context.close();
    }
  });

  test('complete answers go to the confirmation page', async () => {
    const { context, page } = await openForm();
    try {
      await page.getByLabel('Street or place name').fill('Mill Road');
      await page.getByLabel('Where exactly is the pothole?').fill('Outside number 12');
      await page.getByLabel("I'm not sure").check();
      await page.getByRole('button', { name: 'Send report' }).click();
      await page.waitForURL(/\/form\/report-a-pothole\/confirmation\/$/);
      assert.equal(await page.getByRole('heading', { level: 1 }).textContent(), 'Report checked');
      assert.ok(await page.getByText('it has not been stored or sent anywhere').isVisible());
      await assertAccessible(page);
    }
    finally {
      await context.close();
    }
  });

  test('works without JavaScript', async () => {
    const { context, page } = await openForm({ javaScriptEnabled: false });
    try {
      await page.getByRole('button', { name: 'Send report' }).click();
      await page.waitForLoadState();
      assert.equal(await page.locator('.error-summary li').count(), 3);
      await page.getByLabel('Street or place name').fill('Mill Road');
      await page.getByLabel('Where exactly is the pothole?').fill('Outside number 12');
      await page.getByLabel('Smaller than a dinner plate').check();
      await page.getByRole('button', { name: 'Send report' }).click();
      await page.waitForURL(/\/confirmation\/$/);
    }
    finally {
      await context.close();
    }
  });

  test('the endpoint only takes POST, and only for published forms', async () => {
    assert.equal((await fetch(`${site.url}/api/forms/report_a_pothole`)).status, 405);
    const unknown = await fetch(`${site.url}/api/forms/contact`, { method: 'POST', body: new URLSearchParams({ name: 'x' }) });
    assert.equal(unknown.status, 404);
  });
});
