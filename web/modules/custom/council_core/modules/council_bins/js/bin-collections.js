/**
 * @file
 * Finds streets and works out their next bin collections.
 *
 * No Drupal or DOM code, so tests can run it in Node:
 * tests/js/bin-collections.test.js.
 *
 * The data is /bin-collection-day/streets.json:
 * - timezone: the site's time zone, which "today" is worked out in.
 * - weekAStart: a Monday (Y-m-d) that starts an "A" week. Weeks alternate
 *   A, B, A, B from it, in both directions.
 * - gardenWaste: {firstMonth, lastMonth}, the garden waste season.
 * - dateChanges: {usual: moved}, both Y-m-d. Collections due on the usual
 *   date happen on the moved date instead, for example around bank holidays.
 * - streets: [{name, locality, day, week}], where day is 1 (Monday) to 5
 *   and week is the street's recycling week, "A" or "B".
 *
 * Each collection day takes food waste, and either recycling or general
 * waste, alternating. Garden waste goes with recycling, in season.
 */
((root, factory) => {
  if (typeof module === 'object' && module.exports) {
    module.exports = factory();
  } else {
    root.councilBinCollections = factory();
  }
})(typeof globalThis !== 'undefined' ? globalThis : this, () => {
  const DAY = 24 * 60 * 60 * 1000;

  /**
   * Simplifies text for matching: lower case, no accents or punctuation.
   *
   * @param {string} text
   *   The text.
   *
   * @return {string}
   *   The simplified text.
   */
  function normalise(text) {
    return String(text)
      .toLowerCase()
      .normalize('NFKD')
      .replace(/[\u0300-\u036f]/g, '')
      // St Mary's matches st marys.
      .replace(/['\u2019]/g, '')
      .replace(/[^a-z0-9]+/g, ' ')
      .trim();
  }

  /**
   * Finds the streets matching what someone typed.
   *
   * Matches part of the name, optionally followed by the town ("church lane
   * fernbridge"). Exact names come first, then by name and town.
   *
   * @param {Array<object>} streets
   *   The streets.
   * @param {string} query
   *   What was typed.
   *
   * @return {Array<object>}
   *   The matching streets.
   */
  function search(streets, query) {
    const wanted = normalise(query);
    if (!wanted) {
      return [];
    }
    const exact = (street) =>
      normalise(street.name) === wanted ||
      normalise(`${street.name} ${street.locality}`) === wanted;
    return streets
      .filter((street) =>
        normalise(`${street.name} ${street.locality}`).includes(wanted),
      )
      .sort(
        (a, b) =>
          exact(b) - exact(a) ||
          a.name.localeCompare(b.name) ||
          a.locality.localeCompare(b.locality),
      );
  }

  /**
   * Gets the date at a moment, in a time zone.
   *
   * @param {Date} date
   *   The moment.
   * @param {string} timezone
   *   An IANA time zone.
   *
   * @return {Date}
   *   Midnight UTC on the local date, for date arithmetic.
   */
  function localDate(date, timezone) {
    const parts = {};
    new Intl.DateTimeFormat('en-GB', {
      timeZone: timezone,
      year: 'numeric',
      month: 'numeric',
      day: 'numeric',
    })
      .formatToParts(date)
      .forEach((part) => {
        parts[part.type] = Number(part.value);
      });
    return new Date(Date.UTC(parts.year, parts.month - 1, parts.day));
  }

  /**
   * Gets the week letter, "A" or "B", of a date.
   *
   * @param {Date} date
   *   A date, as midnight UTC.
   * @param {string} weekAStart
   *   A Monday that starts an A week, as Y-m-d.
   *
   * @return {string}
   *   "A" or "B".
   */
  function weekOf(date, weekAStart) {
    const weeks = Math.floor(
      (date - new Date(`${weekAStart}T00:00:00Z`)) / (7 * DAY),
    );
    return ((weeks % 2) + 2) % 2 === 0 ? 'A' : 'B';
  }

  /**
   * Works out a street's next collections, from today.
   *
   * @param {object} street
   *   The street.
   * @param {object} data
   *   The rest of streets.json: timezone, weekAStart, gardenWaste and
   *   dateChanges.
   * @param {Date} now
   *   The moment to start from. Today's collection counts, whatever the
   *   time: bins may still be out.
   * @param {number} count
   *   How many collections.
   *
   * @return {Array<object>}
   *   Collections, soonest first: {date (Y-m-d), days (0 for today, 1 for
   *   tomorrow...), weekday (0 is Sunday), bins, movedFrom}. Bins are some of
   *   "recycling", "general", "garden" and "food", in that order. movedFrom is
   *   the usual date (Y-m-d) of a moved collection, otherwise null.
   */
  function collections(street, data, now, count = 4) {
    const today = localDate(now, data.timezone);
    const changes = data.dateChanges || {};
    const ymd = (date) => date.toISOString().slice(0, 10);
    const result = [];
    // Collection days are weekly. Start two weeks back, for collections
    // moved later, and go two weeks further, for any moved earlier.
    for (let days = -14; days < (count + 2) * 7; days++) {
      const usual = new Date(today.getTime() + days * DAY);
      if ((usual.getUTCDay() || 7) === street.day) {
        const moved = changes[ymd(usual)];
        const date = moved ? new Date(`${moved}T00:00:00Z`) : usual;
        if (date >= today) {
          // A moved collection keeps the bins of its usual day.
          const recycling = weekOf(usual, data.weekAStart) === street.week;
          const month = usual.getUTCMonth() + 1;
          const garden =
            recycling &&
            month >= data.gardenWaste.firstMonth &&
            month <= data.gardenWaste.lastMonth;
          result.push({
            date: ymd(date),
            days: Math.round((date - today) / DAY),
            weekday: date.getUTCDay(),
            bins: [
              recycling ? 'recycling' : 'general',
              ...(garden ? ['garden'] : []),
              'food',
            ],
            movedFrom: moved ? ymd(usual) : null,
          });
        }
      }
    }
    return result
      .sort((a, b) => a.date.localeCompare(b.date))
      .slice(0, count);
  }

  return { search, collections, normalise, weekOf };
});
