<?php

declare(strict_types=1);

namespace Drupal\council_core\Path;

use Drupal\path_alias\AliasManagerInterface;

/**
 * Lets a path matcher recognise a front page set as an alias, like "/home".
 *
 * Northvale's front page is set by alias, because node IDs can change when
 * the site is rebuilt from Tome's export. Drupal routes "/" to an alias
 * fine, but core's path matcher compares the current system path
 * ("/node/12") with the setting ("/home"), so isFrontPage() was false on
 * the home page: the "is_front" template variable, the url.path.is_front
 * cache context and the theme's home page heading were all wrong.
 *
 * A trait, because Tome Static replaces the path matcher with a subclass of
 * its own; council_tome uses this with that.
 *
 * @see \Drupal\council_core\Path\FrontPagePathMatcher
 * @see \Drupal\council_tome\Path\FrontPagePathMatcher
 */
trait FrontPageByAliasTrait {

  /**
   * The alias manager.
   */
  protected AliasManagerInterface $aliasManager;

  /**
   * The front page's system path, once looked up.
   */
  protected ?string $frontPageSystemPath = NULL;

  /**
   * Gets the front page's system path, even if it is set as an alias.
   *
   * @return string
   *   The path, such as "/node/12".
   */
  protected function getFrontPagePath() {
    if ($this->frontPageSystemPath === NULL) {
      $front = (string) parent::getFrontPagePath();
      $this->frontPageSystemPath = $front === '' ? '' : $this->aliasManager->getPathByAlias($front);
    }
    return $this->frontPageSystemPath;
  }

}
