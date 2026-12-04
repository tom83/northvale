<?php

declare(strict_types=1);

namespace Drupal\council_core;

use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\node\NodeInterface;

/**
 * Reads and moves the dates of events.
 *
 * Events keep their dates in a multi-value Smart Date field: one item per
 * occurrence, each with a start and end timestamp and a duration in minutes.
 */
final class EventDates {

  /**
   * The field that holds an event's occurrences.
   */
  public const FIELD = 'field_event_date';

  public function __construct(
    private readonly TimeInterface $time,
    private readonly ConfigFactoryInterface $configFactory,
  ) {}

  /**
   * Gets an event's occurrences, earliest first.
   *
   * @return list<array{start: \DateTimeImmutable, end: \DateTimeImmutable}>
   *   The occurrences, in the site's time zone.
   */
  public function occurrences(NodeInterface $event): array {
    $timezone = $this->timezone();
    $occurrences = [];
    foreach ($event->get(self::FIELD)->getValue() as $item) {
      $start = (new \DateTimeImmutable('@' . $item['value']))->setTimezone($timezone);
      $end = (new \DateTimeImmutable('@' . ($item['end_value'] ?? $item['value'])))->setTimezone($timezone);
      $occurrences[] = ['start' => $start, 'end' => $end];
    }
    usort($occurrences, static fn (array $a, array $b): int => $a['start'] <=> $b['start']);
    return $occurrences;
  }

  /**
   * Gets the next occurrence that hasn't ended, including one happening now.
   *
   * @return array{start: \DateTimeImmutable, end: \DateTimeImmutable}|null
   *   The occurrence, or NULL if every occurrence has ended.
   */
  public function next(NodeInterface $event): ?array {
    $now = $this->time->getCurrentTime();
    foreach ($this->occurrences($event) as $occurrence) {
      if ($occurrence['end']->getTimestamp() > $now) {
        return $occurrence;
      }
    }
    return NULL;
  }

  /**
   * Whether every occurrence of an event has ended.
   *
   * An event with no dates hasn't ended: it may not be scheduled yet.
   */
  public function hasEnded(NodeInterface $event): bool {
    return $this->occurrences($event) !== [] && $this->next($event) === NULL;
  }

  /**
   * Moves an ended event forward, in steps of whole weeks, until it's upcoming.
   *
   * Every occurrence moves by the same number of steps, so the event keeps
   * its weekdays and times, also across a clock change. Moving several
   * events in steps of the same length keeps their order and spacing. The
   * event is not saved.
   *
   * @param \Drupal\node\NodeInterface $event
   *   The event.
   * @param int $step_weeks
   *   The length of a step, in weeks.
   *
   * @return int
   *   How many weeks the event moved: 0 if it hasn't ended.
   */
  public function moveForward(NodeInterface $event, int $step_weeks = 4): int {
    if ($step_weeks < 1) {
      throw new \InvalidArgumentException('Events move forward by at least one week at a time.');
    }
    if (!$this->hasEnded($event)) {
      return 0;
    }
    $occurrences = $this->occurrences($event);
    $last_end = end($occurrences)['end'];
    $now = $this->time->getCurrentTime();
    // The fewest steps after which the last occurrence ends in the future.
    $step_seconds = $step_weeks * 7 * 86400;
    $steps = intdiv($now - $last_end->getTimestamp(), $step_seconds) + 1;
    $weeks = $steps * $step_weeks;
    // A clock change can leave the end an hour short of now.
    if ($last_end->modify("+$weeks weeks")->getTimestamp() <= $now) {
      $weeks += $step_weeks;
    }

    $timezone = $this->timezone();
    $items = $event->get(self::FIELD)->getValue();
    foreach ($items as &$item) {
      foreach (['value', 'end_value'] as $property) {
        if (isset($item[$property])) {
          $item[$property] = (new \DateTimeImmutable('@' . $item[$property]))
            ->setTimezone($timezone)
            ->modify("+$weeks weeks")
            ->getTimestamp();
        }
      }
    }
    $event->set(self::FIELD, $items);
    return $weeks;
  }

  /**
   * Gets the site's time zone, which Smart Date uses for an empty one.
   */
  private function timezone(): \DateTimeZone {
    $name = $this->configFactory->get('system.date')->get('timezone.default');
    return new \DateTimeZone(is_string($name) && $name !== '' ? $name : 'UTC');
  }

}
