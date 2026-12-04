<?php

declare(strict_types=1);

namespace Drupal\council_demo\Plugin\migrate\process;

use Drupal\migrate\Attribute\MigrateProcess;
use Drupal\migrate\MigrateException;
use Drupal\migrate\MigrateExecutableInterface;
use Drupal\migrate\Row;

/**
 * Turns a start and end relative to today into a Smart Date value.
 *
 * Smart Date needs the duration as well as both timestamps, and doesn't
 * work it out on save.
 *
 * @code
 * field_event_date:
 *   plugin: council_relative_smart_date
 *   source:
 *     - start
 *     - end
 * @endcode
 *
 * With start "+12 days 18:30" and end "+12 days 20:00", that's a 90-minute
 * event twelve days from the import. The end must not be before the start.
 */
#[MigrateProcess('council_relative_smart_date', handle_multiples: TRUE)]
final class RelativeSmartDate extends RelativeDate {

  /**
   * {@inheritdoc}
   *
   * @return array{value: int, end_value: int, duration: int, timezone: string}
   *   The Smart Date field item.
   */
  public function transform($value, MigrateExecutableInterface $migrate_executable, Row $row, $destination_property): array {
    if (!is_array($value) || count($value) !== 2) {
      throw new MigrateException('council_relative_smart_date needs a start and an end.');
    }
    [$start, $end] = array_map($this->toDate(...), array_values($value));
    if ($end < $start) {
      throw new MigrateException(sprintf('The event ends ("%s") before it starts ("%s").', $value[1], $value[0]));
    }
    return [
      'value' => $start->getTimestamp(),
      'end_value' => $end->getTimestamp(),
      'duration' => intdiv($end->getTimestamp() - $start->getTimestamp(), 60),
      // Empty: shown in the site's time zone.
      'timezone' => '',
    ];
  }

}
