<?php

declare(strict_types=1);

namespace Drupal\council_demo\Drush\Commands;

use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\council_core\EventDates;
use Drupal\council_demo\DemoLandingPages;
use Drush\Attributes as CLI;
use Drush\Commands\AutowireTrait;
use Drush\Commands\DrushCommands;

/**
 * Drush commands for the demo content.
 */
final class CouncilDemoCommands extends DrushCommands {

  use AutowireTrait;

  public function __construct(
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly EventDates $eventDates,
    private readonly DemoLandingPages $landingPages,
  ) {
    parent::__construct();
  }

  /**
   * Moves events that have ended forward, so the demo has upcoming events.
   *
   * Each event moves in steps of whole weeks, keeping its weekday and time.
   * The demo events are spread over three weeks: with the default 4-week
   * step they stay in the same order and spacing.
   *
   * @param array<string, mixed> $options
   *   The command options.
   */
  #[CLI\Command(name: 'council:refresh-demo-dates')]
  #[CLI\Option(name: 'step', description: 'Move events in steps of this many weeks.')]
  #[CLI\Option(name: 'dry-run', description: 'List the events that would move without saving them.')]
  #[CLI\Usage(name: 'drush council:refresh-demo-dates', description: 'Move ended events forward.')]
  public function refreshDemoDates(array $options = ['step' => '4', 'dry-run' => FALSE]): void {
    $storage = $this->entityTypeManager->getStorage('node');
    $ids = $storage->getQuery()
      ->accessCheck(FALSE)
      ->condition('type', 'event')
      ->sort('nid')
      ->execute();

    $moved = 0;
    foreach ($storage->loadMultiple($ids) as $event) {
      $weeks = $this->eventDates->moveForward($event, (int) $options['step']);
      if ($weeks === 0) {
        continue;
      }
      $next = $this->eventDates->next($event);
      $this->logger()?->notice(dt('@title: moved @weeks weeks, to @date.', [
        '@title' => $event->label(),
        '@weeks' => $weeks,
        '@date' => $next ? $next['start']->format('D j M Y H:i') : '?',
      ]));
      if (!$options['dry-run']) {
        $event->setNewRevision();
        $event->setRevisionLogMessage(sprintf('Demo dates moved forward %d weeks.', $weeks));
        $event->save();
      }
      $moved++;
    }
    $this->logger()?->success(dt('@count events @verb.', [
      '@count' => $moved,
      '@verb' => $options['dry-run'] ? 'would move' : 'moved',
    ]));
  }

  /**
   * Builds the demo landing pages, including the homepage.
   *
   * The pages use the imported demo content, so import that first.
   *
   * @param array<string, mixed> $options
   *   The command options.
   */
  #[CLI\Command(name: 'council:demo-pages')]
  #[CLI\Option(name: 'replace', description: 'Delete and rebuild pages that exist already.')]
  #[CLI\Usage(name: 'drush migrate:import --tag=council_demo && drush council:demo-pages', description: 'Import the demo content, then build the landing pages.')]
  public function demoPages(array $options = ['replace' => FALSE]): void {
    foreach ($this->landingPages->build((bool) $options['replace']) as $title => $result) {
      $this->logger()?->notice(dt('@title: @result.', ['@title' => $title, '@result' => $result]));
    }
  }

}
