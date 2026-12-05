/**
 * @file
 * Works out whether a place is open, from its opening hours.
 *
 * No Drupal or DOM code, so tests can run it in Node:
 * tests/js/opening-hours-status.test.js.
 *
 * A schedule is the JSON the opening hours formatter prints:
 * - timezone: the site's time zone, such as "Europe/London".
 * - week: opening periods by weekday (0 is Sunday), each [start, end] in
 *   minutes since midnight.
 * - exceptions: periods by date ("2026-12-25"), replacing that weekday's.
 *   An empty list means closed.
 */
((root, factory) => {
  if (typeof module === 'object' && module.exports) {
    module.exports = factory();
  } else {
    root.councilOpeningHours = factory();
  }
})(typeof globalThis !== 'undefined' ? globalThis : this, () => {
  // How far ahead to look for the next opening.
  const SEARCH_DAYS = 14;

  /**
   * Gets the date and time at a moment, in a time zone.
   *
   * @param {Date} date
   *   The moment.
   * @param {string} timezone
   *   An IANA time zone.
   *
   * @return {{year: number, month: number, day: number, minutes: number}}
   *   The local date, and minutes since local midnight.
   */
  function localTime(date, timezone) {
    const parts = {};
    new Intl.DateTimeFormat('en-GB', {
      timeZone: timezone,
      year: 'numeric',
      month: 'numeric',
      day: 'numeric',
      hour: 'numeric',
      minute: 'numeric',
      hourCycle: 'h23',
    })
      .formatToParts(date)
      .forEach((part) => {
        parts[part.type] = Number(part.value);
      });
    return {
      year: parts.year,
      month: parts.month,
      day: parts.day,
      minutes: parts.hour * 60 + parts.minute,
    };
  }

  /**
   * Gets the opening periods of the day a number of days from a date.
   *
   * Dates are handled as UTC calendar days, so clock changes don't matter.
   *
   * @return {{key: string, weekday: number, periods: Array<Array<number>>}}
   *   The date as Y-m-d, its weekday (0 is Sunday) and its periods.
   */
  function day(schedule, local, offset) {
    const date = new Date(
      Date.UTC(local.year, local.month - 1, local.day + offset),
    );
    const key = date.toISOString().slice(0, 10);
    const weekday = date.getUTCDay();
    const exceptions = schedule.exceptions || {};
    const periods = Object.prototype.hasOwnProperty.call(exceptions, key)
      ? exceptions[key]
      : (schedule.week || {})[weekday] || [];
    return { key, weekday, periods };
  }

  /**
   * Works out whether a place is open at a moment.
   *
   * @param {object} schedule
   *   The schedule, as described above.
   * @param {Date} now
   *   The moment.
   *
   * @return {object|null}
   *   One of:
   *   - {open: true, closes: minutes}
   *   - {open: false, opens: {days, weekday, key, minutes}}, where days is
   *     0 for later today, 1 for tomorrow and so on.
   *   - {open: false, opens: null} if it doesn't open in the next two weeks.
   *   NULL if the schedule has no hours at all.
   */
  function status(schedule, now) {
    const hasHours =
      Object.values(schedule.week || {}).some((periods) => periods.length) ||
      Object.values(schedule.exceptions || {}).some(
        (periods) => periods.length,
      );
    if (!hasHours) {
      return null;
    }
    const local = localTime(now, schedule.timezone);
    const today = day(schedule, local, 0);
    const current = today.periods.find(
      ([start, end]) => start <= local.minutes && local.minutes < end,
    );
    if (current) {
      return { open: true, closes: current[1] };
    }
    for (let offset = 0; offset <= SEARCH_DAYS; offset++) {
      const next = day(schedule, local, offset);
      const period = next.periods.find(
        ([start]) => offset > 0 || start > local.minutes,
      );
      if (period) {
        return {
          open: false,
          opens: {
            days: offset,
            weekday: next.weekday,
            key: next.key,
            minutes: period[0],
          },
        };
      }
    }
    return { open: false, opens: null };
  }

  /**
   * Formats a time the GOV.UK way: 9am, 5:30pm, midday, midnight.
   *
   * Matches OpeningHoursFormatter::formatTime().
   *
   * @param {number} minutes
   *   Minutes since midnight, 0 to 1440.
   *
   * @return {string}
   *   The time.
   */
  function formatTime(minutes) {
    const time = minutes % 1440;
    if (time === 0) {
      return 'midnight';
    }
    if (time === 720) {
      return 'midday';
    }
    const hour = Math.floor(time / 60);
    const minute = time % 60;
    const suffix = hour < 12 ? 'am' : 'pm';
    const shown = hour % 12 || 12;
    return minute
      ? `${shown}:${String(minute).padStart(2, '0')}${suffix}`
      : `${shown}${suffix}`;
  }

  return { status, formatTime, localTime };
});
