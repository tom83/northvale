<?php

declare(strict_types=1);

namespace Drupal\council_tome\EventSubscriber;

use Drupal\tome_sync\ContentIndexerTrait;

/**
 * Adds dependencies to Tome's content index, content/meta/index.json.
 *
 * Tome imports content in dependency order, and only collects dependencies
 * from entity reference fields. Use this to add the ones it misses.
 *
 * Classes using it need a protected $fileSystem property
 * (\Drupal\Core\File\FileSystemInterface), as Tome's trait does.
 */
trait IndexDependenciesTrait {

  // Tome's own index reader/writer. It's marked @internal, so this couples to
  // Tome's index format; the Tome version is pinned in composer.lock.
  use ContentIndexerTrait;

  /**
   * Adds dependencies to an item in the index.
   *
   * @param string $name
   *   The content name of the item, from TomeSyncHelper::getContentName().
   * @param list<string> $dependencies
   *   The content names it depends on.
   */
  protected function addIndexDependencies(string $name, array $dependencies): void {
    $handle = $this->acquireContentIndexLock();
    $index = json_decode((string) stream_get_contents($handle), TRUE) ?: [];
    $index[$name] = array_values(array_unique(array_merge($index[$name] ?? [], $dependencies)));
    ftruncate($handle, 0);
    rewind($handle);
    fwrite($handle, (string) json_encode($index, JSON_PRETTY_PRINT));
    flock($handle, LOCK_UN);
    fclose($handle);
  }

}
