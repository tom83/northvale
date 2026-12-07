<?php

declare(strict_types=1);

namespace Drupal\council_core\Path;

use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Path\PathMatcher;
use Drupal\Core\Routing\RouteMatchInterface;
use Drupal\path_alias\AliasManagerInterface;

/**
 * Core's path matcher, recognising a front page set as an alias.
 *
 * @see \Drupal\council_core\Path\FrontPageByAliasTrait
 */
class FrontPagePathMatcher extends PathMatcher {

  use FrontPageByAliasTrait;

  public function __construct(ConfigFactoryInterface $config_factory, RouteMatchInterface $route_match, AliasManagerInterface $alias_manager) {
    parent::__construct($config_factory, $route_match);
    $this->aliasManager = $alias_manager;
  }

}
