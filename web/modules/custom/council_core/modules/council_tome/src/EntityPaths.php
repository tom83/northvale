<?php

declare(strict_types=1);

namespace Drupal\council_tome;

use Drupal\Component\Uuid\Uuid;
use Drupal\Core\Entity\ContentEntityTypeInterface;
use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Entity\EntityRepositoryInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;

/**
 * Swaps the entity ID in a system path, such as an alias's, for its UUID.
 *
 * IDs change when the site is rebuilt from the Tome export; UUIDs don't.
 * Tome does this itself only where the path starts with the entity type ID
 * (/node/1, /media/1). This uses each entity type's canonical link template,
 * so it also handles /taxonomy/term/1.
 */
final class EntityPaths {

  /**
   * Canonical path prefixes, such as "/taxonomy/term/", by entity type ID.
   *
   * @var array<string, string>|null
   */
  private ?array $prefixes = NULL;

  public function __construct(
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly EntityRepositoryInterface $entityRepository,
  ) {}

  /**
   * Gets the entity a system path belongs to, by ID or UUID.
   *
   * @param string $path
   *   A system path, such as "/taxonomy/term/1" or "/node/1/edit".
   *
   * @return array{entity: \Drupal\Core\Entity\EntityInterface, prefix: string, rest: string}|null
   *   The entity, the path before its ID and the path after it; or NULL if
   *   the path isn't an existing entity's.
   */
  public function match(string $path): ?array {
    foreach ($this->prefixes() as $entity_type_id => $prefix) {
      if (!preg_match('@^' . preg_quote($prefix, '@') . '([^/]+)(/.*)?$@', $path, $matches)) {
        continue;
      }
      $key = $matches[1];
      $entity = match (TRUE) {
        ctype_digit($key) => $this->entityTypeManager->getStorage($entity_type_id)->load($key),
        Uuid::isValid($key) => $this->entityRepository->loadEntityByUuid($entity_type_id, $key),
        default => NULL,
      };
      if ($entity instanceof EntityInterface) {
        return ['entity' => $entity, 'prefix' => $prefix, 'rest' => $matches[2] ?? ''];
      }
    }
    return NULL;
  }

  /**
   * Replaces the entity ID in a system path with the entity's UUID.
   *
   * Paths that aren't an existing entity's are returned unchanged.
   */
  public function toUuidPath(string $path): string {
    $match = $this->match($path);
    return $match ? $match['prefix'] . $match['entity']->uuid() . $match['rest'] : $path;
  }

  /**
   * Replaces the entity UUID in a system path with the entity's ID.
   *
   * Paths that aren't an existing entity's are returned unchanged.
   */
  public function toIdPath(string $path): string {
    $match = $this->match($path);
    return $match ? $match['prefix'] . $match['entity']->id() . $match['rest'] : $path;
  }

  /**
   * Gets the canonical path prefix of every content entity type that has one.
   *
   * @return array<string, string>
   *   Prefixes such as "/taxonomy/term/", by entity type ID.
   */
  private function prefixes(): array {
    if ($this->prefixes === NULL) {
      $this->prefixes = [];
      foreach ($this->entityTypeManager->getDefinitions() as $id => $definition) {
        $template = $definition instanceof ContentEntityTypeInterface ? $definition->getLinkTemplate('canonical') : FALSE;
        // Only templates that end in the entity's own parameter, such as
        // /taxonomy/term/{taxonomy_term}.
        if (is_string($template) && str_ends_with($template, '/{' . $id . '}') && substr_count($template, '{') === 1) {
          $this->prefixes[$id] = substr($template, 0, -strlen('{' . $id . '}'));
        }
      }
    }
    return $this->prefixes;
  }

}
