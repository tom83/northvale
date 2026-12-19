// Runs axe-core on every page of the static site, plus the states that only
// appear after someone uses a page (bin lookup results, an open accordion,
// the phone layout). Fails on any WCAG 2.2 A or AA violation.
//
// Build the site first (ddev build-static), then: ddev a11y axe
import { after, before, describe, test } from 'node:test';
import assert from 'node:assert/strict';
import { readdir } from 'node:fs/promises';
import { dirname, join, relative, sep } from 'node:path';
import { fileURLToPath } from 'node:url';
import { chromium } from 'playwright';
import { AxeBuilder } from '@axe-core/playwright';
import { serve } from './serve.mjs';

const here = dirname(fileURLToPath(import.meta.url));
const site = process.env.SITE_DIR ?? join(here, '..', '..', 'html');

const TAGS = ['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa'];

/** Every page in the export, as a path such as "/news/". */
async function pages() {
  const entries = await readdir(site, { recursive: true });
  return entries
    .filter((entry) => entry === 'index.html' || entry.endsWith(`${sep}index.html`))
    .map((entry) => `/${relative('.', dirname(entry)).split(sep).join('/')}/`.replace(/^\/\.?\/$/, '/'))
    .filter((path) => !path.startsWith('/sites/') && !path.startsWith('/core/'))
    .sort();
}

/** Describes violations so a failure says what to fix and where. */
function report(violations) {
  return violations.map((v) => [
    `${v.id} (${v.impact}): ${v.help}`,
    `  ${v.helpUrl}`,
    ...v.nodes.slice(0, 5).map((node) => `  - ${node.target.join(' ')}`),
  ].join('\n')).join('\n');
}

let server;
let browser;

async function check(path, options = {}) {
  const context = await browser.newContext(options.context ?? {});
  const page = await context.newPage();
  const errors = [];
  page.on('pageerror', (error) => errors.push(String(error)));
  try {
    const response = await page.goto(server.url + path);
    const status = options.status ?? 200;
    assert.equal(response.status(), status, `${path} returned ${response.status()}`);
    await options.before?.(page);
    const { violations } = await new AxeBuilder({ page }).withTags(TAGS).analyze();
    assert.deepEqual(errors, [], `JavaScript errors on ${path}`);
    assert.equal(violations.length, 0, `${path}\n${report(violations)}`);
  }
  finally {
    await context.close();
  }
}

before(async () => {
  server = await serve(site);
  browser = await chromium.launch();
});

after(async () => {
  await browser?.close();
  await server?.close();
});

describe('every page', async () => {
  const paths = await pages();
  test('the export has pages', () => {
    assert.ok(paths.length > 10, `Found ${paths.length} pages in ${site}. Build the static site first.`);
  });
  for (const path of paths) {
    test(path, () => check(path));
  }
});

describe('pages in use', () => {
  test('bin lookup with results, including a moved collection', () => check('/bins-and-recycling/', {
    before: async (page) => {
      // Christmas week, so the results include a "Changed" note.
      await page.clock.setFixedTime(new Date('2026-12-20T10:00:00Z'));
      await page.reload();
      await page.getByLabel('Street name').fill('mill road');
      await page.getByRole('button', { name: 'Find collection days' }).click();
      await page.locator('.bin-lookup__moved').first().waitFor();
    },
  }));

  test('bin lookup with no matching street', () => check('/bins-and-recycling/', {
    before: async (page) => {
      await page.getByLabel('Street name').fill('nowhere street');
      await page.getByRole('button', { name: 'Find collection days' }).click();
      await page.locator('[data-bin-lookup-results]').getByText(/./).first().waitFor();
    },
  }));

  test('accordion open', () => check('/bins-and-recycling/', {
    before: async (page) => {
      for (const summary of await page.locator('.accordion__item > summary').all()) {
        await summary.click();
      }
    },
  }));

  test('search from the header, with results', () => check('/news/', {
    before: async (page) => {
      await page.getByRole('search').getByLabel('Search this site').fill('recycling');
      await page.getByRole('button', { name: 'Search', exact: true }).click();
      await page.locator('.search-result').first().waitFor();
      assert.match(page.url(), /\/search\/?\?q=recycling$/);
    },
  }));

  test('search with more results shown', () => check('/search/?q=council', {
    before: async (page) => {
      const results = page.locator('.search-result');
      await results.first().waitFor();
      await page.getByRole('button', { name: 'Show more results' }).click();
      await results.nth(10).waitFor();
      await assert.doesNotReject(page.locator('.search-result:nth-child(11) a:focus').waitFor());
    },
  }));

  test('search with no results', () => check('/search/?q=zzqxv', {
    before: async (page) => {
      await page.locator('[data-search-status]').getByText('No results').waitFor();
    },
  }));

  // The host serves 404.html for any missing page, at any depth.
  test('a missing page', () => check('/services/no-such-service/', {
    status: 404,
    before: async (page) => {
      assert.equal(await page.getByRole('heading', { level: 1 }).textContent(), 'Page not found');
      // Its styles load from this depth too.
      assert.notEqual(await page.locator('.site-header__brand').evaluate((el) => getComputedStyle(el).backgroundColor), 'rgba(0, 0, 0, 0)');
    },
  }));

  for (const path of ['/', '/events/family-fun-swim/', '/locations/northvale-central-library/']) {
    test(`phone width: ${path}`, () => check(path, { context: { viewport: { width: 375, height: 800 } } }));
  }
});

// axe runs in the page, so it can't check a page without JavaScript. This
// checks the way round search that such a page offers; axe checks the A to Z
// page itself with the rest.
describe('without JavaScript', () => {
  test('the search page links to the A to Z', async () => {
    const context = await browser.newContext({ javaScriptEnabled: false });
    try {
      const page = await context.newPage();
      await page.goto(`${server.url}/search/?q=recycling`);
      await page.locator('[data-search-no-js]').getByRole('link', { name: 'A to Z' }).click();
      await page.waitForURL(/\/a-to-z\/?$/);
      assert.ok(await page.getByRole('link', { name: 'Visit a recycling centre' }).isVisible());
    }
    finally {
      await context.close();
    }
  });
});
