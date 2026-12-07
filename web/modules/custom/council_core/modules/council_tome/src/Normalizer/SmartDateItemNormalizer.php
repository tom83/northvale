<?php

declare(strict_types=1);

namespace Drupal\council_tome\Normalizer;

use Drupal\serialization\Normalizer\TimestampItemNormalizer;
use Symfony\Component\Serializer\Exception\UnexpectedValueException;

/**
 * Imports Smart Date fields with their end date, duration and time zone.
 *
 * Smart Date 4.3's own item normalizer exports fine: every timestamp property
 * becomes an ISO date. But its import hands the whole item to its SmartDate
 * data normalizer, which returns one value where the item expects several,
 * so after a rebuild every event's start was 1 and its end was empty, and
 * the events listings were empty. This keeps the export as it is and reads
 * it back whole.
 */
final class SmartDateItemNormalizer extends TimestampItemNormalizer {

  /**
   * The Smart Date field item class. Smart Date is optional for this module.
   */
  private const SMART_DATE_ITEM = 'Drupal\smart_date\Plugin\Field\FieldType\SmartDateItem';

  /**
   * Exports the item, with its dates as ISO dates.
   *
   * @param mixed $object
   *   The field item.
   * @param string|null $format
   *   The format.
   * @param array<string, mixed> $context
   *   The context.
   *
   * @return array<string, mixed>
   *   The exported item.
   */
  public function normalize($object, $format = NULL, array $context = []): array {
    $data = parent::normalize($object, $format, $context);
    // The dates are always RFC 3339. Leaving the format out keeps existing
    // exports unchanged.
    unset($data['format']);
    return $data;
  }

  /**
   * Builds the item's values from its export.
   *
   * The dates are parsed here rather than through the serializer: Smart
   * Date's data normalizer also claims core's timestamps, and returns a whole
   * item for each.
   *
   * @param mixed $data
   *   The exported item.
   * @param array<string, mixed> $context
   *   The context.
   *
   * @return array<string, mixed>
   *   The item's values.
   */
  protected function constructValue($data, $context): array {
    unset($data['format']);
    foreach (['value', 'end_value'] as $property) {
      if (!isset($data[$property]) || is_int($data[$property])) {
        continue;
      }
      $value = (string) $data[$property];
      if (ctype_digit($value)) {
        $data[$property] = (int) $value;
        continue;
      }
      $date = \DateTimeImmutable::createFromFormat(\DateTimeInterface::RFC3339, $value);
      if ($date === FALSE) {
        throw new UnexpectedValueException(sprintf('"%s" is not a date in the format %s.', $value, \DateTimeInterface::RFC3339));
      }
      $data[$property] = $date->getTimestamp();
    }
    return $data;
  }

  /**
   * {@inheritdoc}
   */
  public function getSupportedTypes(?string $format): array {
    return [self::SMART_DATE_ITEM => TRUE];
  }

}
