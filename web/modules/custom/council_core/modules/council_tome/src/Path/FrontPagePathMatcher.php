<?php

declare(strict_types=1);

namespace Drupal\council_tome\Path;

use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Routing\RouteMatchInterface;
use Drupal\council_core\Path\FrontPageByAliasTrait;
use Drupal\path_alias\AliasManagerInterface;
use Drupal\tome_static\ResettablePathMatcher;

/**
 * Tome's resettable path matcher, recognising a front page set as an alias.
 *
 * Tome Static replaces the path matcher with ResettablePathMatcher, so it
 * can reset it between pages of a static export. This keeps that.
 *
 * @see \Drupal\council_core\Path\FrontPageByAliasTrait
 */
class FrontPagePathMatcher extends ResettablePathMatcher {

  use FrontPageByAliasTrait;

  public function __construct(ConfigFactoryInterface $config_factory, RouteMatchInterface $route_match, AliasManagerInterface $alias_manager) {
    parent::__construct($config_factory, $route_match);
    $this->aliasManager = $alias_manager;
  }

}
