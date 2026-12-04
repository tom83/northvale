<?php

declare(strict_types=1);

namespace Drupal\council_tome\Normalizer;

use Drupal\Core\TypedData\Type\UriInterface;
use Drupal\tome_sync\Normalizer\UriNormalizer as TomeUriNormalizer;

/**
 * Tome's URI normalizer, limited to URI values.
 *
 * Tome declares its supported type with $supportedInterfaceOrClass, which
 * Drupal 11's serializer no longer reads; it uses getSupportedTypes(). So
 * Tome's class inherits PrimitiveDataNormalizer's "every primitive" and
 * handles all strings. That breaks properties stored serialized, such as
 * Paragraphs' behavior_settings:
 * - Import: it claims the value, so core never re-serializes it, and the
 *   array is saved as the string "Array".
 * - Export: it calls strpos() on the unserialized value, which fails for a
 *   non-empty array.
 *
 * Swapped in by \Drupal\council_tome\CouncilTomeServiceProvider.
 */
final class UriNormalizer extends TomeUriNormalizer {

  /**
   * {@inheritdoc}
   */
  public function getSupportedTypes(?string $format): array {
    return [UriInterface::class => TRUE];
  }

}
