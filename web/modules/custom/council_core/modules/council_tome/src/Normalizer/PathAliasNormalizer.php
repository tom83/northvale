<?php

declare(strict_types=1);

namespace Drupal\council_tome\Normalizer;

use Drupal\council_tome\EntityPaths;
use Drupal\Core\Entity\EntityFieldManagerInterface;
use Drupal\Core\Entity\EntityRepositoryInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Entity\EntityTypeRepositoryInterface;
use Drupal\path_alias\PathAliasInterface;
use Drupal\tome_sync\Normalizer\PathAliasNormalizer as TomePathAliasNormalizer;

/**
 * Tome's path alias normalizer, for every entity type's paths.
 *
 * Tome exports an alias's system path with the entity's UUID instead of its
 * ID, which changes on a rebuild. But it only recognises paths that start
 * with the entity type ID: /node/1, not /taxonomy/term/1. Term aliases were
 * exported with the term's ID, and after a rebuild pointed at a missing or
 * different term. This converts the paths Tome leaves alone.
 *
 * Swapped in by \Drupal\council_tome\CouncilTomeServiceProvider.
 */
final class PathAliasNormalizer extends TomePathAliasNormalizer {

  public function __construct(
    EntityTypeManagerInterface $entity_type_manager,
    EntityTypeRepositoryInterface $entity_type_repository,
    EntityFieldManagerInterface $entity_field_manager,
    EntityRepositoryInterface $entity_repository,
    private readonly EntityPaths $entityPaths,
  ) {
    parent::__construct($entity_type_manager, $entity_type_repository, $entity_field_manager, $entity_repository);
  }

  /**
   * {@inheritdoc}
   *
   * @return array<string, mixed>
   *   The normalized alias.
   */
  public function normalize($object, $format = NULL, array $context = []): array {
    $attributes = parent::normalize($object, $format, $context);
    if (is_string($attributes['path'][0]['value'] ?? NULL)) {
      $attributes['path'][0]['value'] = $this->entityPaths->toUuidPath($attributes['path'][0]['value']);
    }
    return $attributes;
  }

  /**
   * {@inheritdoc}
   */
  public function denormalize($data, $class, $format = NULL, array $context = []): mixed {
    $entity = parent::denormalize($data, $class, $format, $context);
    if ($entity instanceof PathAliasInterface && $entity->getPath() !== '') {
      $entity->setPath($this->entityPaths->toIdPath($entity->getPath()));
    }
    return $entity;
  }

}
