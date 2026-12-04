<?php

declare(strict_types=1);

namespace Drupal\council_demo\Plugin\migrate\process;

use Drupal\migrate\Attribute\MigrateProcess;
use Drupal\migrate\MigrateException;
use Drupal\migrate\MigrateExecutableInterface;
use Drupal\migrate\ProcessPluginBase;
use Drupal\migrate\Row;

/**
 * Turns a date relative to today, such as "-3 days 09:00", into a date.
 *
 * Demo content stays current: news is always recent and events are always
 * coming up, whenever the import runs. Dates are in the site's time zone.
 *
 * Available configuration keys:
 * - format: (optional) A PHP date format. Defaults to "U" (a timestamp). Use
 *   "Y-m-d" for date-only fields.
 *
 * @code
 * field_date:
 *   plugin: council_relative_date
 *   source: published
 *   format: Y-m-d
 * @endcode
 *
 * Empty values give NULL.
 */
#[MigrateProcess('council_relative_date')]
class RelativeDate extends ProcessPluginBase {

  /**
   * {@inheritdoc}
   */
  public function transform($value, MigrateExecutableInterface $migrate_executable, Row $row, $destination_property): mixed {
    if ($value === NULL || $value === '') {
      return NULL;
    }
    return $this->toDate($value)->format($this->configuration['format'] ?? 'U');
  }

  /**
   * Resolves a relative date string against the start of today.
   *
   * @param mixed $value
   *   The relative date, such as "-3 days" or "+12 days 18:30".
   *
   * @throws \Drupal\migrate\MigrateException
   *   If the value isn't a date PHP can read.
   */
  protected function toDate(mixed $value): \DateTimeImmutable {
    if (!is_string($value)) {
      throw new MigrateException(sprintf('A relative date must be a string, got %s.', get_debug_type($value)));
    }
    try {
      // PHP 8.3 warns and returns FALSE; 8.4 throws.
      $date = @(new \DateTimeImmutable('today'))->modify($value);
    }
    catch (\Exception) {
      $date = FALSE;
    }
    if ($date === FALSE) {
      throw new MigrateException(sprintf('Can\'t read the relative date "%s".', $value));
    }
    return $date;
  }

}
