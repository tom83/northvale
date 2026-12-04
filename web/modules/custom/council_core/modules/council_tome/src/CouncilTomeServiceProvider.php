<?php

declare(strict_types=1);

namespace Drupal\council_tome;

use Drupal\Core\DependencyInjection\ContainerBuilder;
use Drupal\Core\DependencyInjection\ServiceProviderBase;
use Drupal\council_tome\Normalizer\UriNormalizer;

/**
 * Replaces Tome's URI normalizer with one limited to URI values.
 *
 * @see \Drupal\council_tome\Normalizer\UriNormalizer
 */
final class CouncilTomeServiceProvider extends ServiceProviderBase {

  /**
   * {@inheritdoc}
   */
  public function alter(ContainerBuilder $container): void {
    if ($container->hasDefinition('serializer.normalizer.uri_tome_sync')) {
      $container->getDefinition('serializer.normalizer.uri_tome_sync')->setClass(UriNormalizer::class);
    }
  }

}
