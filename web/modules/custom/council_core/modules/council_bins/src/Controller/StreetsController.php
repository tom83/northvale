<?php

declare(strict_types=1);

namespace Drupal\council_bins\Controller;

use Drupal\Core\Cache\CacheableJsonResponse;
use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\DependencyInjection\AutowireTrait;
use Drupal\Core\DependencyInjection\ContainerInjectionInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\council_bins\Entity\BinStreet;

/**
 * Serves the streets and collection rules as JSON, for the lookup block.
 *
 * On the static site this is a file, /bin-collection-day/streets.json, and
 * the browser works out the next collections from it.
 */
final class StreetsController implements ContainerInjectionInterface {

  use AutowireTrait;

  public function __construct(
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly ConfigFactoryInterface $configFactory,
  ) {}

  /**
   * Returns the streets, sorted by name, and the collection rules.
   */
  public function __invoke(): CacheableJsonResponse {
    $storage = $this->entityTypeManager->getStorage('bin_street');
    $ids = $storage->getQuery()
      ->accessCheck(FALSE)
      ->sort('name')
      ->sort('locality')
      ->execute();
    $streets = [];
    foreach ($storage->loadMultiple($ids) as $street) {
      assert($street instanceof BinStreet);
      $streets[] = $street->toLookup();
    }

    $settings = $this->configFactory->get('council_bins.settings');
    $date = $this->configFactory->get('system.date');
    $response = new CacheableJsonResponse([
      // "Today" is worked out in the site's time zone.
      'timezone' => $date->get('timezone.default') ?: 'UTC',
      'weekAStart' => $settings->get('week_a_start'),
      'gardenWaste' => [
        'firstMonth' => (int) $settings->get('garden_waste.first_month'),
        'lastMonth' => (int) $settings->get('garden_waste.last_month'),
      ],
      // Usual date => moved date. An object, even when there are none.
      'dateChanges' => (object) array_column($settings->get('date_changes') ?? [], 'moved_to', 'usual'),
      'streets' => $streets,
    ]);
    $response->addCacheableDependency(
      (new CacheableMetadata())
        ->addCacheTags(['bin_street_list'])
        ->addCacheableDependency($settings)
        ->addCacheableDependency($date),
    );
    return $response;
  }

}
