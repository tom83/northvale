<?php

declare(strict_types=1);

namespace Drupal\council_demo\Plugin\migrate\process;

use Drupal\migrate\Attribute\MigrateProcess;
use Drupal\migrate\MigrateExecutableInterface;
use Drupal\migrate\ProcessPluginBase;
use Drupal\migrate\Row;

/**
 * Gives a string a text format, for formatted text fields.
 *
 * Works on each value of a multi-value field, after explode for example.
 *
 * Available configuration keys:
 * - format: (optional) The text format ID. Defaults to "basic_html".
 *
 * @code
 * field_steps:
 *   - plugin: skip_on_empty
 *     method: process
 *     source: steps
 *   - plugin: explode
 *     delimiter: '|'
 *   - plugin: council_formatted_text
 * @endcode
 */
#[MigrateProcess('council_formatted_text')]
final class FormattedText extends ProcessPluginBase {

  /**
   * {@inheritdoc}
   *
   * @return array{value: string, format: string}|null
   *   The text field item, or NULL for an empty value.
   */
  public function transform($value, MigrateExecutableInterface $migrate_executable, Row $row, $destination_property): ?array {
    if ($value === NULL || $value === '') {
      return NULL;
    }
    return [
      'value' => trim((string) $value),
      'format' => $this->configuration['format'] ?? 'basic_html',
    ];
  }

}
