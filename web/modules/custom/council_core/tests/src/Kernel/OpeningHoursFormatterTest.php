<?php

declare(strict_types=1);

namespace Drupal\Tests\council_core\Kernel;

use Drupal\Component\Datetime\TimeInterface;
use Drupal\council_core\Plugin\Field\FieldFormatter\OpeningHoursFormatter;
use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\KernelTests\KernelTestBase;
use Drupal\node\Entity\Node;
use Drupal\node\Entity\NodeType;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the opening hours formatter.
 */
#[Group('council_core')]
#[RunTestsInSeparateProcesses]
final class OpeningHoursFormatterTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'system',
    'user',
    'node',
    'field',
    'text',
    'office_hours',
    'taxonomy',
    'views',
    'path',
    'path_alias',
    'token',
    'pathauto',
    'council_core',
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('user');
    $this->installEntitySchema('node');
    $this->installConfig(['system']);
    $this->config('system.date')->set('timezone.default', 'Europe/London')->save();
    date_default_timezone_set('Europe/London');

    // Friday 4 December 2026, 9pm.
    $time = $this->createMock(TimeInterface::class);
    $time->method('getRequestTime')->willReturn(strtotime('2026-12-04 21:00'));
    $time->method('getCurrentTime')->willReturn(strtotime('2026-12-04 21:00'));
    $this->container->set('datetime.time', $time);

    NodeType::create(['type' => 'location', 'name' => 'Location'])->save();
    FieldStorageConfig::create([
      'field_name' => 'field_opening_hours',
      'entity_type' => 'node',
      'type' => 'office_hours',
      'cardinality' => -1,
      'settings' => ['exceptions' => TRUE, 'cardinality_per_day' => 2],
    ])->save();
    FieldConfig::create([
      'field_name' => 'field_opening_hours',
      'entity_type' => 'node',
      'bundle' => 'location',
      'label' => 'Opening hours',
    ])->save();
  }

  /**
   * Days with the same hours share a row, from Monday.
   */
  public function testWeeklyHours(): void {
    $html = $this->renderHours([
      ...$this->days([1, 2, 4, 5], 900, 1730),
      ...$this->days([3], 900, 1230),
      ...$this->days([3], 1330, 1730),
      ...$this->days([6, 0], 1000, 1200),
    ]);

    $this->assertSame([
      ['Monday and Tuesday', '9am to 5:30pm'],
      ['Wednesday', '9am to 12:30pm, 1:30pm to 5:30pm'],
      ['Thursday and Friday', '9am to 5:30pm'],
      ['Saturday and Sunday', '10am to midday'],
    ], $this->rows($html, 'opening-hours__week'));
    $this->assertStringContainsString('data-opening-hours-status hidden', $html);
  }

  /**
   * Three or more days in a row say "to"; closed days say so.
   */
  public function testClosedDays(): void {
    $html = $this->renderHours($this->days([1, 2, 3, 4, 5], 0, 2400));
    $this->assertSame([
      ['Monday to Friday', 'Open 24 hours'],
      ['Saturday and Sunday', 'Closed'],
    ], $this->rows($html, 'opening-hours__week'));
  }

  /**
   * Changes are listed from today for the configured number of days.
   */
  public function testChanges(): void {
    $html = $this->renderHours([
      ...$this->days([1, 2, 3, 4, 5], 900, 1700),
      // Yesterday: no longer shown.
      $this->date('2026-12-03', NULL, NULL),
      $this->date('2026-12-24', 900, 1300, 'Closes early'),
      $this->date('2026-12-25', NULL, NULL),
      // More than 60 days ahead.
      $this->date('2027-03-01', NULL, NULL),
    ]);

    $this->assertSame([
      ['Thursday 24 December', '9am to 1pm (Closes early)'],
      ['Friday 25 December', 'Closed'],
    ], $this->rows($html, 'opening-hours__exceptions'));

    // The browser gets the same hours, in minutes, by Date.getDay().
    preg_match('@<script type="application/json" data-opening-hours-schedule>(.+?)</script>@', $html, $matches);
    $schedule = json_decode($matches[1], TRUE);
    $this->assertSame('Europe/London', $schedule['timezone']);
    $this->assertSame([[540, 1020]], $schedule['week'][1]);
    $this->assertSame([], $schedule['week'][0]);
    $this->assertSame(['2026-12-24' => [[540, 780]], '2026-12-25' => []], $schedule['exceptions']);
  }

  /**
   * No hours, no output.
   */
  public function testEmpty(): void {
    $this->assertSame('', $this->renderHours([]));
  }

  /**
   * Times are formatted the GOV.UK way.
   */
  public function testFormatTime(): void {
    $this->assertSame('9am', OpeningHoursFormatter::formatTime(540));
    $this->assertSame('5:30pm', OpeningHoursFormatter::formatTime(1050));
    $this->assertSame('midday', OpeningHoursFormatter::formatTime(720));
    $this->assertSame('midnight', OpeningHoursFormatter::formatTime(1440));
    $this->assertSame('12:15am', OpeningHoursFormatter::formatTime(15));
  }

  /**
   * Renders a location's opening hours with the formatter.
   *
   * @param list<array<string, mixed>> $items
   *   The office_hours items.
   */
  private function renderHours(array $items): string {
    $node = Node::create(['type' => 'location', 'title' => 'Library', 'field_opening_hours' => $items]);
    $build = $node->get('field_opening_hours')->view([
      'type' => 'council_opening_hours',
      'label' => 'hidden',
      'settings' => ['exception_days' => 60],
    ]);
    return (string) $this->container->get('renderer')->renderInIsolation($build);
  }

  /**
   * Makes the same opening period for several weekdays.
   *
   * @param list<int> $days
   *   Weekdays, 0 (Sunday) to 6.
   * @param int $start
   *   Opening time, such as 930 for 9:30.
   * @param int $end
   *   Closing time.
   *
   * @return list<array<string, mixed>>
   *   office_hours items.
   */
  private function days(array $days, int $start, int $end): array {
    return array_map(static fn (int $day): array => [
      'day' => $day,
      'starthours' => $start,
      'endhours' => $end,
      'comment' => '',
    ], $days);
  }

  /**
   * Makes an exception date, closed if the times are NULL.
   *
   * @return array<string, mixed>
   *   An office_hours item.
   */
  private function date(string $date, ?int $start, ?int $end, string $comment = ''): array {
    return [
      'day' => strtotime($date),
      'day_delta' => 0,
      'starthours' => $start,
      'endhours' => $end,
      'comment' => $comment,
    ];
  }

  /**
   * Reads a table's rows as [heading, cell] text.
   *
   * @return list<array{0: string, 1: string}>
   *   The rows.
   */
  private function rows(string $html, string $class): array {
    $this->assertSame(1, preg_match('@<table class="' . $class . '">(.+?)</table>@s', $html, $table));
    preg_match_all('@<th scope="row">(.+?)</th>\s*<td>(.+?)</td>@s', $table[1], $matches, PREG_SET_ORDER);
    return array_map(static fn (array $m): array => [trim(strip_tags($m[1])), trim($m[2])], $matches);
  }

}
