/**
 * @file
 * Tests js/bin-collections.js. Run with: node --test
 */
const test = require('node:test');
const assert = require('node:assert/strict');
const {
  search,
  collections,
  normalise,
  weekOf,
} = require('../../js/bin-collections.js');

const streets = [
  { name: 'Church Lane', locality: 'Northvale', day: 2, week: 'A' },
  { name: 'Church Lane', locality: 'Fernbridge', day: 4, week: 'B' },
  { name: 'Church Lane Mews', locality: 'Northvale', day: 2, week: 'A' },
  { name: "St Mary's Road", locality: 'Ashby Cross', day: 1, week: 'B' },
  { name: 'Mill Road', locality: 'Fernbridge', day: 5, week: 'A' },
];

// Monday 4 January 2027 starts an A week.
const data = {
  timezone: 'Europe/London',
  weekAStart: '2027-01-04',
  gardenWaste: { firstMonth: 3, lastMonth: 11 },
};

const names = (matches) => matches.map((s) => `${s.name}, ${s.locality}`);

test('search matches part of a name, ignoring case and punctuation', () => {
  assert.deepEqual(names(search(streets, 'mill')), ['Mill Road, Fernbridge']);
  assert.deepEqual(names(search(streets, 'st marys')), [
    "St Mary's Road, Ashby Cross",
  ]);
  assert.deepEqual(names(search(streets, '  MILL   road ')), [
    'Mill Road, Fernbridge',
  ]);
});

test('search lists exact names first', () => {
  assert.deepEqual(names(search(streets, 'church lane')), [
    'Church Lane, Fernbridge',
    'Church Lane, Northvale',
    'Church Lane Mews, Northvale',
  ]);
});

test('search can include the town', () => {
  assert.deepEqual(names(search(streets, 'Church Lane, Fernbridge')), [
    'Church Lane, Fernbridge',
  ]);
});

test('search finds nothing for nothing', () => {
  assert.deepEqual(search(streets, '  '), []);
  assert.deepEqual(search(streets, 'Acacia Avenue'), []);
});

test('normalise removes accents', () => {
  assert.equal(normalise('Café Row'), 'cafe row');
});

test('weeks alternate from the A week, in both directions', () => {
  const day = (date) => new Date(`${date}T00:00:00Z`);
  assert.equal(weekOf(day('2027-01-04'), data.weekAStart), 'A');
  assert.equal(weekOf(day('2027-01-10'), data.weekAStart), 'A');
  assert.equal(weekOf(day('2027-01-11'), data.weekAStart), 'B');
  assert.equal(weekOf(day('2027-01-18'), data.weekAStart), 'A');
  assert.equal(weekOf(day('2027-01-03'), data.weekAStart), 'B');
  assert.equal(weekOf(day('2026-12-28'), data.weekAStart), 'B');
  assert.equal(weekOf(day('2026-12-21'), data.weekAStart), 'A');
});

test('collections alternate recycling and general waste, with food weekly', () => {
  // Monday 4 January 2027: Church Lane, Northvale is Tuesdays, A weeks.
  const result = collections(streets[0], data, new Date('2027-01-04T10:00:00Z'));
  assert.deepEqual(result, [
    { date: '2027-01-05', days: 1, weekday: 2, bins: ['recycling', 'food'] },
    { date: '2027-01-12', days: 8, weekday: 2, bins: ['general', 'food'] },
    { date: '2027-01-19', days: 15, weekday: 2, bins: ['recycling', 'food'] },
    { date: '2027-01-26', days: 22, weekday: 2, bins: ['general', 'food'] },
  ]);
});

test('garden waste goes with recycling, in season', () => {
  // Friday 19 March 2027 is in an A week (the 11th from 4 January), so it's
  // Mill Road's recycling day.
  const result = collections(streets[4], data, new Date('2027-03-18T12:00:00Z'), 3);
  assert.deepEqual(
    result.map((c) => [c.date, c.bins]),
    [
      ['2027-03-19', ['recycling', 'garden', 'food']],
      ['2027-03-26', ['general', 'food']],
      ['2027-04-02', ['recycling', 'garden', 'food']],
    ],
  );
  // Not in February.
  const winter = collections(streets[4], data, new Date('2027-02-15T12:00:00Z'), 2);
  assert.ok(winter.every((c) => !c.bins.includes('garden')));
});

test("today's collection counts, whatever the time", () => {
  // Tuesday 5 January 2027, 11pm.
  const result = collections(streets[0], data, new Date('2027-01-05T23:00:00Z'), 1);
  assert.deepEqual(result[0].days, 0);
});

test('today is in the site time zone, not the visitor\'s', () => {
  // 23:30 UTC on Monday 5 July 2027 is already Tuesday in London (BST).
  const result = collections(streets[0], data, new Date('2027-07-05T23:30:00Z'), 1);
  assert.equal(result[0].date, '2027-07-06');
  assert.equal(result[0].days, 0);
});
