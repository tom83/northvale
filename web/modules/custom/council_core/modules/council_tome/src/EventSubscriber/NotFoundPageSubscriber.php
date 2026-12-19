<?php

declare(strict_types=1);

namespace Drupal\council_tome\EventSubscriber;

use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\path_alias\AliasManagerInterface;
use Drupal\tome_static\Event\CollectPathsEvent;
use Drupal\tome_static\Event\ModifyDestinationEvent;
use Drupal\tome_static\Event\TomeStaticEvents;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Exports the site's "Page not found" page as /404.html.
 *
 * Static hosts such as Cloudflare Pages serve /404.html, with status 404,
 * for a missing page. Tome only saves pages that load, so this exports the
 * page that Drupal shows for missing pages (system.site page.404), which
 * loads by itself, and saves it there.
 */
final class NotFoundPageSubscriber implements EventSubscriberInterface {

  public function __construct(
    private readonly ConfigFactoryInterface $configFactory,
    private readonly AliasManagerInterface $aliasManager,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function getSubscribedEvents(): array {
    return [
      TomeStaticEvents::COLLECT_PATHS => 'collectPaths',
      TomeStaticEvents::MODIFY_DESTINATION => 'modifyDestination',
    ];
  }

  /**
   * Adds the "Page not found" page to the export.
   */
  public function collectPaths(CollectPathsEvent $event): void {
    $path = $this->notFoundPath();
    if ($path !== NULL) {
      $event->addPath($this->aliasManager->getAliasByPath($path));
    }
  }

  /**
   * Saves the "Page not found" page as /404.html.
   */
  public function modifyDestination(ModifyDestinationEvent $event): void {
    $path = $this->notFoundPath();
    if ($path === NULL) {
      return;
    }
    $destination = rtrim((string) preg_replace('/[?#].*/', '', $event->getDestination()), '/');
    if (in_array($destination, [$path, $this->aliasManager->getAliasByPath($path)], TRUE)) {
      $event->setDestination('/404.html');
    }
  }

  /**
   * Returns the path Drupal shows for missing pages, if one is set.
   */
  private function notFoundPath(): ?string {
    $path = (string) $this->configFactory->get('system.site')->get('page.404');
    return $path === '' ? NULL : '/' . ltrim($path, '/');
  }

}
