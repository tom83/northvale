<?php

declare(strict_types=1);

namespace Drupal\council_core;

use Drupal\Core\Field\FieldItemListInterface;

/**
 * Reads opening hours from an office_hours field.
 *
 * The office_hours module stores one item per opening period:
 * - day: 0 (Sunday) to 6 (Saturday) for the weekly hours. Dates that differ,
 *   such as bank holidays, are "exceptions": day is that date's timestamp at
 *   midnight in the site's time zone.
 * - starthours, endhours: times as hours * 100 + minutes, so 930 is 9:30.
 *   An end of 0 or 2400 is midnight at the end of the day.
 * - comment: optional text, such as "Bookings only".
 * A day with no items, or only items without times, is closed.
 */
final class OpeningHours {

  /**
   * The smallest day value office_hours uses for an exception date.
   *
   * @see \Drupal\office_hours\OfficeHoursDateHelper::EXCEPTION_DAY_MIN
   */
  private const EXCEPTION_DAY_MIN = 100000001;

  /**
   * Weekdays from Monday, as office_hours numbers them.
   */
  public const WEEK = [1, 2, 3, 4, 5, 6, 0];

  /**
   * Opening periods by weekday, in minutes since midnight.
   *
   * @var array<int, list<array{0: int, 1: int}>>
   */
  public readonly array $week;

  /**
   * Opening periods of exception dates, by Y-m-d date. Empty when closed.
   *
   * @var array<string, list<array{0: int, 1: int}>>
   */
  public readonly array $exceptions;

  /**
   * Comments by weekday or Y-m-d date.
   *
   * @var array<int|string, list<string>>
   */
  public readonly array $comments;

  /**
   * Reads opening hours from field items.
   *
   * @param \Drupal\Core\Field\FieldItemListInterface<\Drupal\Core\Field\FieldItemInterface> $items
   *   An office_hours field.
   * @param \DateTimeZone $timezone
   *   The site's time zone, which exception dates are stored in.
   */
  public function __construct(FieldItemListInterface $items, \DateTimeZone $timezone) {
    $week = array_fill_keys(self::WEEK, []);
    $exceptions = [];
    $comments = [];
    foreach ($items->getValue() as $item) {
      if (!isset($item['day']) || !is_numeric($item['day'])) {
        continue;
      }
      $day = (int) $item['day'];
      if ($day >= self::EXCEPTION_DAY_MIN) {
        $key = (new \DateTimeImmutable('@' . $day))->setTimezone($timezone)->format('Y-m-d');
        $exceptions[$key] ??= [];
      }
      elseif (isset($week[$day])) {
        $key = $day;
      }
      else {
        // Seasons aren't used on this site.
        continue;
      }
      $period = $this->period($item['starthours'] ?? NULL, $item['endhours'] ?? NULL);
      if ($period) {
        if (is_string($key)) {
          $exceptions[$key][] = $period;
        }
        else {
          $week[$key][] = $period;
        }
      }
      if (trim((string) ($item['comment'] ?? '')) !== '') {
        $comments[$key][] = trim((string) $item['comment']);
      }
    }
    foreach ($week as &$periods) {
      sort($periods);
    }
    foreach ($exceptions as &$periods) {
      sort($periods);
    }
    ksort($exceptions);
    $this->week = $week;
    $this->exceptions = $exceptions;
    $this->comments = $comments;
  }

  /**
   * Whether any opening hours are set, weekly or for a date.
   */
  public function isEmpty(): bool {
    return array_filter($this->week) === [] && $this->exceptions === [] && $this->comments === [];
  }

  /**
   * Converts office_hours times to minutes since midnight.
   *
   * @return array{0: int, 1: int}|null
   *   Start and end, or NULL if the item has no valid times.
   */
  private function period(mixed $start, mixed $end): ?array {
    if (!is_numeric($start) || !is_numeric($end)) {
      return NULL;
    }
    $minutes = static fn (int $time): int => intdiv($time, 100) * 60 + $time % 100;
    [$start, $end] = [$minutes((int) $start), $minutes((int) $end)];
    if ($end === 0) {
      $end = 24 * 60;
    }
    return $start < $end ? [$start, $end] : NULL;
  }

}
