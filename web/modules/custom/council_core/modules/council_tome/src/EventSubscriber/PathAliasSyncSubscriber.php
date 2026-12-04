<?php

declare(strict_types=1);

namespace Drupal\council_tome\EventSubscriber;

use Drupal\council_tome\EntityPaths;
use Drupal\Core\File\FileSystemInterface;
use Drupal\path_alias\PathAliasInterface;
use Drupal\tome_sync\Event\ContentCrudEvent;
use Drupal\tome_sync\Event\TomeSyncEvents;
use Drupal\tome_sync\TomeSyncHelper;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Makes an alias import after the entity it points to.
 *
 * The alias's path refers to the entity by UUID (see PathAliasNormalizer),
 * which can only be turned back into an ID once the entity exists. Tome adds
 * that dependency itself only for paths like /node/1, not /taxonomy/term/1.
 */
final class PathAliasSyncSubscriber implements EventSubscriberInterface {

  use IndexDependenciesTrait;

  public function __construct(
    private readonly EntityPaths $entityPaths,
    protected FileSystemInterface $fileSystem,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function getSubscribedEvents(): array {
    return [TomeSyncEvents::EXPORT_CONTENT => 'addEntityDependency'];
  }

  /**
   * Adds the entity an exported alias points to to its index dependencies.
   */
  public function addEntityDependency(ContentCrudEvent $event): void {
    $alias = $event->getContent();
    if (!$alias instanceof PathAliasInterface) {
      return;
    }
    $match = $this->entityPaths->match($alias->getPath());
    if ($match) {
      $this->addIndexDependencies(TomeSyncHelper::getContentName($alias), [TomeSyncHelper::getContentName($match['entity'])]);
    }
  }

}
