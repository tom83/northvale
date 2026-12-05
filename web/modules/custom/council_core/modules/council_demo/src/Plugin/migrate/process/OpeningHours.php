<?php

declare(strict_types=1);

namespace Drupal\council_demo\Plugin\migrate\process;

use Drupal\migrate\Attribute\MigrateProcess;
use Drupal\migrate\MigrateException;
use Drupal\migrate\MigrateExecutableInterface;
use Drupal\migrate\ProcessPluginBase;
use Drupal\migrate\Row;

/**
 * Turns opening hours written as text into office_hours field items.
 *
 * Takes two values, either of which can be empty:
 * - The weekly hours: "Mon-Fri 9:00-17:00; Sat 10:00-13:00". Days can be a
 *   range or a list ("Mon,Wed"), and a day can have several periods
 *   ("9:00-12:30,13:30-17:00"). Days not mentioned are closed.
 * - Dates with different hours: "25 December: closed; 24 December:
 *   9:00-13:00; tuesday +1 week: 13:00-18:00 (Opens late)". A fixed date
 *   is the next one from today, so "25 December" is always the coming
 *   Christmas. Others, such as "tuesday +1 week", are relative to today.
 *   Text in brackets is a comment.
 *
 * @code
 * field_opening_hours:
 *   plugin: council_opening_hours
 *   source:
 *     - hours
 *     - hours_changes
 * @endcode
 */
#[MigrateProcess('council_opening_hours', handle_multiples: TRUE)]
final class OpeningHours extends ProcessPluginBase {

  private const DAYS = ['sun' => 0, 'mon' => 1, 'tue' => 2, 'wed' => 3, 'thu' => 4, 'fri' => 5, 'sat' => 6];

  /**
   * {@inheritdoc}
   *
   * @return list<array<string, mixed>>
   *   office_hours items.
   */
  public function transform($value, MigrateExecutableInterface $migrate_executable, Row $row, $destination_property): array {
    if (!is_array($value) || count($value) !== 2) {
      throw new MigrateException('council_opening_hours needs the weekly hours and the changes, either of which can be empty.');
    }
    [$weekly, $changes] = array_map(static fn ($text): string => trim((string) $text), array_values($value));
    return [...$this->weekly($weekly), ...$this->changes($changes)];
  }

  /**
   * Parses the weekly hours.
   *
   * @return list<array<string, mixed>>
   *   office_hours items, days 0 (Sunday) to 6.
   */
  private function weekly(string $text): array {
    $items = [];
    foreach ($this->entries($text) as $entry) {
      if (!preg_match('/^(\S+)\s+(.+)$/', $entry, $matches)) {
        throw new MigrateException(sprintf('Can\'t read the opening hours "%s".', $entry));
      }
      foreach ($this->days($matches[1]) as $day) {
        foreach ($this->periods($matches[2]) as $delta => [$start, $end]) {
          $items[] = ['day' => $day, 'day_delta' => $delta, 'starthours' => $start, 'endhours' => $end, 'comment' => ''];
        }
      }
    }
    return $items;
  }

  /**
   * Parses the dates with different hours.
   *
   * @return list<array<string, mixed>>
   *   office_hours exception items: day is the date's timestamp at midnight.
   */
  private function changes(string $text): array {
    $items = [];
    $today = new \DateTimeImmutable('today');
    foreach ($this->entries($text) as $entry) {
      if (!preg_match('/^(.+?):\s+(.+?)(?:\s*\((.+)\))?$/', $entry, $matches)) {
        throw new MigrateException(sprintf('Can\'t read the change to opening hours "%s".', $entry));
      }
      [, $date_text, $hours] = $matches;
      $comment = $matches[3] ?? '';
      try {
        $date = $today->modify($date_text);
      }
      catch (\Exception) {
        $date = FALSE;
      }
      if (!$date) {
        throw new MigrateException(sprintf('Can\'t read the date "%s".', $date_text));
      }
      $date = $date->setTime(0, 0);
      if ($date < $today && !preg_match('/^[+-]/', $date_text)) {
        $date = $date->modify('+1 year');
      }
      $periods = strtolower($hours) === 'closed' ? [[NULL, NULL]] : $this->periods($hours);
      foreach ($periods as $delta => [$start, $end]) {
        $items[] = [
          'day' => $date->getTimestamp(),
          // office_hours keeps a date's first item even without times: that
          // is how it records "closed".
          'day_delta' => $delta,
          'starthours' => $start,
          'endhours' => $end,
          'comment' => $delta === 0 ? $comment : '',
        ];
      }
    }
    return $items;
  }

  /**
   * Splits text into entries on semicolons.
   *
   * @return list<string>
   *   The non-empty entries.
   */
  private function entries(string $text): array {
    return array_values(array_filter(array_map('trim', explode(';', $text))));
  }

  /**
   * Parses days such as "Mon-Fri" or "Mon,Wed".
   *
   * @return list<int>
   *   Weekdays, 0 (Sunday) to 6.
   */
  private function days(string $text): array {
    $days = [];
    foreach (explode(',', strtolower($text)) as $part) {
      $range = explode('-', $part);
      foreach ($range as $name) {
        if (!isset(self::DAYS[$name])) {
          throw new MigrateException(sprintf('Unknown day "%s".', $name));
        }
      }
      if (count($range) === 1) {
        $days[] = self::DAYS[$range[0]];
        continue;
      }
      // Ranges run forward through the week, so Sat-Sun works.
      $day = self::DAYS[$range[0]];
      $days[] = $day;
      while ($day !== self::DAYS[$range[1]]) {
        $day = ($day + 1) % 7;
        $days[] = $day;
      }
    }
    return $days;
  }

  /**
   * Parses periods such as "9:00-12:30,13:30-17:00".
   *
   * @return list<array{0: int, 1: int}>
   *   Start and end of each period, as office_hours stores them (930 is
   *   9:30).
   */
  private function periods(string $text): array {
    $periods = [];
    foreach (explode(',', $text) as $period) {
      if (!preg_match('/^(\d{1,2}):(\d{2})-(\d{1,2}):(\d{2})$/', trim($period), $m)) {
        throw new MigrateException(sprintf('Can\'t read the opening times "%s".', $period));
      }
      $periods[] = [(int) $m[1] * 100 + (int) $m[2], (int) $m[3] * 100 + (int) $m[4]];
    }
    return $periods;
  }

}
