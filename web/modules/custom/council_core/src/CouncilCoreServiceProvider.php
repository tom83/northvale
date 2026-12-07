<?php

declare(strict_types=1);

namespace Drupal\council_core;

use Drupal\Core\DependencyInjection\ContainerBuilder;
use Drupal\Core\DependencyInjection\ServiceProviderBase;
use Drupal\council_core\Path\FrontPagePathMatcher;
use Symfony\Component\DependencyInjection\Reference;

/**
 * Swaps in a path matcher that understands a front page set by alias.
 *
 * @see \Drupal\council_core\Path\FrontPagePathMatcher
 */
final class CouncilCoreServiceProvider extends ServiceProviderBase {

  /**
   * {@inheritdoc}
   */
  public function alter(ContainerBuilder $container): void {
    if ($container->hasDefinition('path.matcher') && $container->hasDefinition('path_alias.manager')) {
      $container->getDefinition('path.matcher')
        ->setClass(FrontPagePathMatcher::class)
        ->addArgument(new Reference('path_alias.manager'));
    }
  }

}
