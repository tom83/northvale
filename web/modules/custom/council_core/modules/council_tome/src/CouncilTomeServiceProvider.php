<?php

declare(strict_types=1);

namespace Drupal\council_tome;

use Drupal\Core\DependencyInjection\ContainerBuilder;
use Drupal\Core\DependencyInjection\ServiceProviderBase;
use Drupal\council_tome\Normalizer\PathAliasNormalizer;
use Drupal\council_tome\Normalizer\UriNormalizer;
use Symfony\Component\DependencyInjection\Reference;

/**
 * Swaps in fixed versions of two of Tome's normalizers.
 *
 * @see \Drupal\council_tome\Normalizer\UriNormalizer
 * @see \Drupal\council_tome\Normalizer\PathAliasNormalizer
 */
final class CouncilTomeServiceProvider extends ServiceProviderBase {

  /**
   * {@inheritdoc}
   */
  public function alter(ContainerBuilder $container): void {
    if ($container->hasDefinition('serializer.normalizer.uri_tome_sync')) {
      $container->getDefinition('serializer.normalizer.uri_tome_sync')->setClass(UriNormalizer::class);
    }
    if ($container->hasDefinition('serializer.normalizer.path_alias_tome_sync')) {
      $container->getDefinition('serializer.normalizer.path_alias_tome_sync')
        ->setClass(PathAliasNormalizer::class)
        ->addArgument(new Reference(EntityPaths::class));
    }
  }

}
