/**
 * @file
 * Tests js/opening-hours-status.js. Run with: node --test
 */
const test = require('node:test');
const assert = require('node:assert/strict');
const { status, formatTime } = require('../../js/opening-hours-status.js');

// Monday to Friday 9am to 5pm, Saturday 10am to 1pm, closed Sunday; times
// in minutes since midnight.
const schedule = {
  timezone: 'Europe/London',
  week: {
    0: [],
    1: [[540, 1020]],
    2: [[540, 1020]],
    3: [[540, 1020]],
    4: [[540, 1020]],
    5: [[540, 1020]],
    6: [[600, 780]],
  },
  exceptions: {},
};

test('open during opening hours', () => {
  // Wednesday 2 December 2026, 11:00 GMT.
  assert.deepEqual(status(schedule, new Date('2026-12-02T11:00:00Z')), {
    open: true,
    closes: 1020,
  });
});

test('closed at closing time, opening the next morning', () => {
  assert.deepEqual(status(schedule, new Date('2026-12-02T17:00:00Z')), {
    open: false,
    opens: { days: 1, weekday: 4, key: '2026-12-03', minutes: 540 },
  });
});

test('closed early in the morning, opening later today', () => {
  assert.deepEqual(
    status(schedule, new Date('2026-12-02T07:30:00Z')).opens,
    { days: 0, weekday: 3, key: '2026-12-02', minutes: 540 },
  );
});

test('closed on Sunday, opening on Monday', () => {
  // Saturday 5 December, 2pm: Saturday's hours are over, Sunday is closed.
  assert.deepEqual(
    status(schedule, new Date('2026-12-05T14:00:00Z')).opens,
    { days: 2, weekday: 1, key: '2026-12-07', minutes: 540 },
  );
});

test('uses the site time zone, not the visitor\'s', () => {
  // 08:30 UTC on 1 July is 09:30 BST, so open in London.
  assert.equal(status(schedule, new Date('2026-07-01T08:30:00Z')).open, true);
  // 16:30 UTC is 17:30 BST, so closed.
  assert.equal(status(schedule, new Date('2026-07-01T16:30:00Z')).open, false);
});

test('dates with different hours replace the weekly hours', () => {
  const christmas = {
    ...schedule,
    exceptions: { '2026-12-24': [[540, 780]], '2026-12-25': [] },
  };
  // Christmas Eve (Thursday) 2pm: closed early.
  assert.deepEqual(
    status(christmas, new Date('2026-12-24T14:00:00Z')).opens,
    { days: 2, weekday: 6, key: '2026-12-26', minutes: 600 },
  );
  // Christmas Day (Friday) 10am: closed all day.
  assert.equal(status(christmas, new Date('2026-12-25T10:00:00Z')).open, false);
});

test('lunch closures', () => {
  const lunch = { ...schedule, week: { ...schedule.week, 3: [[540, 750], [810, 1020]] } };
  // Wednesday 12:45: closed for lunch, back at 1:30pm.
  assert.deepEqual(status(lunch, new Date('2026-12-02T12:45:00Z')).opens, {
    days: 0,
    weekday: 3,
    key: '2026-12-02',
    minutes: 810,
  });
});

test('no hours at all gives no status', () => {
  assert.equal(status({ timezone: 'Europe/London', week: {}, exceptions: {} }, new Date()), null);
});

test('closed for the next two weeks', () => {
  const exceptions = {};
  for (let day = 1; day <= 31; day++) {
    exceptions[`2026-12-${String(day).padStart(2, '0')}`] = [];
  }
  assert.deepEqual(status({ ...schedule, exceptions }, new Date('2026-12-02T11:00:00Z')), {
    open: false,
    opens: null,
  });
});

test('times are formatted the GOV.UK way', () => {
  assert.equal(formatTime(540), '9am');
  assert.equal(formatTime(1050), '5:30pm');
  assert.equal(formatTime(720), 'midday');
  assert.equal(formatTime(0), 'midnight');
  assert.equal(formatTime(1440), 'midnight');
  assert.equal(formatTime(765), '12:45pm');
  assert.equal(formatTime(45), '12:45am');
});
