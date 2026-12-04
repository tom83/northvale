<?php

declare(strict_types=1);

namespace Drupal\council_tome\Hook;

use Drupal\Core\DependencyInjection\ClassResolverInterface;
use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Entity\FieldableEntityInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Hook\Order\OrderAfter;
use Drupal\Core\Queue\QueueFactory;
use Drupal\Core\Queue\QueueWorkerManagerInterface;
use Drupal\layout_builder\InlineBlockEntityOperations;
use Drupal\layout_builder\Plugin\SectionStorage\OverridesSectionStorage;

/**
 * Hook implementations for Council Tome.
 */
final class CouncilTomeHooks {

  /**
   * Entity Reference Revisions' queue of composite entities to delete.
   */
  private const ORPHAN_QUEUE = 'entity_reference_revisions_orphan_purger';

  /**
   * Whether the orphan queue is being processed, to avoid re-entering it.
   */
  private bool $purging = FALSE;

  public function __construct(
    private readonly ClassResolverInterface $classResolver,
    private readonly QueueFactory $queueFactory,
    private readonly QueueWorkerManagerInterface $queueWorkerManager,
  ) {}

  /**
   * Implements hook_entity_delete().
   *
   * When an entity with a layout is deleted, Layout Builder keeps its inline
   * blocks and sets their usage records' layout entity to NULL, leaving cron
   * to delete them later. Until then, exporting one of those blocks with Tome
   * (any full "drush tome:export") crashes in Layout Builder's access check
   * with 'The "" entity type does not exist'. Delete them straight away, which
   * also removes their files from the Tome content export.
   *
   * Deleting a block (or any host) queues its paragraphs for Entity Reference
   * Revisions' orphan purger, which also waits for cron. Until then the
   * paragraphs stay in the export with a parent that no longer exists, so
   * the queue is processed straight away too.
   */
  #[Hook('entity_delete', order: new OrderAfter(modules: ['layout_builder']))]
  public function entityDelete(EntityInterface $entity): void {
    // Only entities with layout overrides own inline blocks. This also stops
    // the hook re-running for each block it deletes.
    if ($entity instanceof FieldableEntityInterface && $entity->hasField(OverridesSectionStorage::FIELD_NAME)) {
      /** @var \Drupal\layout_builder\InlineBlockEntityOperations $operations */
      $operations = $this->classResolver->getInstanceFromDefinition(InlineBlockEntityOperations::class);
      // Same clean-up Layout Builder's cron runs; the limit is per batch.
      $operations->removeUnused(1000);
    }
    $this->purgeOrphans();
  }

  /**
   * Runs Entity Reference Revisions' orphan purger queue, as cron would.
   *
   * The purger only deletes composites (paragraphs) that no revision of
   * their parent still uses.
   */
  private function purgeOrphans(): void {
    if ($this->purging || !$this->queueWorkerManager->hasDefinition(self::ORPHAN_QUEUE)) {
      return;
    }
    $queue = $this->queueFactory->get(self::ORPHAN_QUEUE);
    if (!$queue->numberOfItems()) {
      return;
    }
    $this->purging = TRUE;
    try {
      /** @var \Drupal\Core\Queue\QueueWorkerInterface $worker */
      $worker = $this->queueWorkerManager->createInstance(self::ORPHAN_QUEUE);
      while (is_object($item = $queue->claimItem())) {
        $worker->processItem($item->data);
        $queue->deleteItem($item);
      }
    }
    finally {
      $this->purging = FALSE;
    }
  }

}
