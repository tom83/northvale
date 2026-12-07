<?php

declare(strict_types=1);

namespace Drupal\Tests\council_bins\Kernel;

use Drupal\Core\Cache\CacheableResponseInterface;
use Drupal\council_bins\Entity\BinStreet;
use Drupal\KernelTests\KernelTestBase;
use Drupal\Tests\user\Traits\UserCreationTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\HttpFoundation\Request;

/**
 * Tests the streets, their JSON and the lookup block.
 */
#[Group('council_bins')]
#[RunTestsInSeparateProcesses]
final class BinLookupTest extends KernelTestBase {

  use UserCreationTrait;

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'system',
    'user',
    'node',
    'field',
    'text',
    'filter',
    'taxonomy',
    'views',
    'path',
    'path_alias',
    'token',
    'pathauto',
    'council_core',
    'council_bins',
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('user');
    $this->installEntitySchema('bin_street');
    $this->installEntitySchema('path_alias');
    $this->installConfig(['system', 'council_bins']);
    $this->config('system.date')->set('timezone.default', 'Europe/London')->save();
    $this->setUpCurrentUser([], ['access content']);
  }

  /**
   * The JSON has the rules and the streets, sorted by name then town.
   */
  public function testStreetsJson(): void {
    $this->createStreet('Mill Road', 'Fernbridge', 5, 'A');
    $this->createStreet('Church Lane', 'Northvale', 2, 'B');
    $this->createStreet('Church Lane', 'Fernbridge', 4, 'A');

    $response = $this->container->get('http_kernel')->handle(Request::create('/bin-collection-day/streets.json'));
    $this->assertSame(200, $response->getStatusCode());
    $this->assertSame('application/json', $response->headers->get('Content-Type'));
    $this->assertSame([
      'timezone' => 'Europe/London',
      'weekAStart' => '2026-01-05',
      'gardenWaste' => ['firstMonth' => 3, 'lastMonth' => 11],
      'streets' => [
        ['name' => 'Church Lane', 'locality' => 'Fernbridge', 'day' => 4, 'week' => 'A'],
        ['name' => 'Church Lane', 'locality' => 'Northvale', 'day' => 2, 'week' => 'B'],
        ['name' => 'Mill Road', 'locality' => 'Fernbridge', 'day' => 5, 'week' => 'A'],
      ],
    ], json_decode((string) $response->getContent(), TRUE));
    // A new street shows up straight away.
    $this->assertInstanceOf(CacheableResponseInterface::class, $response);
    $this->assertContains('bin_street_list', $response->getCacheableMetadata()->getCacheTags());
  }

  /**
   * Streets must have a weekday and a week of A or B.
   */
  public function testValidation(): void {
    $this->assertCount(0, $this->street('Mill Road', 'Fernbridge', 5, 'A')->validate());

    $violations = $this->street('Mill Road', 'Fernbridge', 6, 'C')->validate();
    $this->assertEqualsCanonicalizing(
      ['collection_day.0.value', 'recycling_week.0.value'],
      array_map(static fn ($violation) => $violation->getPropertyPath(), iterator_to_array($violations)),
    );
  }

  /**
   * The block points at the JSON and has a message for no JavaScript.
   */
  public function testBlock(): void {
    $block = $this->container->get('plugin.manager.block')->createInstance('council_bin_lookup', [
      'no_script_message' => 'Call us on 01632 960001.',
    ]);
    $build = $block->build();
    $html = (string) $this->container->get('renderer')->renderInIsolation($build);

    $this->assertContains('council_bins/bin_lookup', $build['#attached']['library']);
    $this->assertStringContainsString('data-streets-url="/bin-collection-day/streets.json"', $html);
    $this->assertStringContainsString('Call us on 01632 960001.', $html);
    // The form needs JavaScript, so it starts hidden.
    $this->assertMatchesRegularExpression('@<form [^>]*data-bin-lookup-form hidden>@', $html);
    $this->assertMatchesRegularExpression('@<label for="([^"]+)">Street name</label>.*<input [^>]*id="\1"@s', $html);
  }

  /**
   * Makes a street without saving it.
   */
  private function street(string $name, string $locality, int $day, string $week): BinStreet {
    return BinStreet::create([
      'name' => $name,
      'locality' => $locality,
      'collection_day' => $day,
      'recycling_week' => $week,
    ]);
  }

  /**
   * Makes and saves a street.
   */
  private function createStreet(string $name, string $locality, int $day, string $week): void {
    $this->street($name, $locality, $day, $week)->save();
  }

}
