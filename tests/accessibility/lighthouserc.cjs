// Lighthouse CI on a sample of the static site: one page of each kind.
// Accessibility must score 100; the other scores are warnings, because
// performance varies from run to run on shared CI machines.
//
// Build the site first (ddev build-static), then: ddev a11y lighthouse
const path = require('node:path');

const pages = [
  '/',
  '/bins-and-recycling/',
  '/services/',
  '/services/check-your-bin-collection-day/',
  '/events/',
  '/events/family-fun-swim/',
  '/news/',
  '/news/2026/food-waste-collections-start-across-northvale/',
  '/guides/guide-recycling-home/',
  '/locations/northvale-central-library/',
  '/search/',
  '/a-to-z/',
  '/form/report-a-pothole/',
];

module.exports = {
  ci: {
    collect: {
      staticDistDir: process.env.SITE_DIR ?? path.join(__dirname, '..', '..', 'html'),
      url: pages.map((page) => `http://localhost${page}`),
      numberOfRuns: 1,
      chromePath: process.env.CHROME_PATH,
      settings: {
        chromeFlags: '--headless=new --no-sandbox',
      },
    },
    assert: {
      assertions: {
        'categories:accessibility': ['error', { minScore: 1 }],
        'categories:best-practices': ['warn', { minScore: 0.95 }],
        'categories:seo': ['warn', { minScore: 0.95 }],
        'categories:performance': ['warn', { minScore: 0.9 }],
      },
    },
    upload: {
      target: 'filesystem',
      outputDir: path.join(__dirname, 'lighthouse-reports'),
    },
  },
};
