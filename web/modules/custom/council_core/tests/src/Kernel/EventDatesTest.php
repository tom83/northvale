<?php

declare(strict_types=1);

namespace Drupal\Tests\council_core\Kernel;

use Drupal\Component\Datetime\TimeInterface;
use Drupal\council_core\EventDates;
use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\KernelTests\KernelTestBase;
use Drupal\node\Entity\Node;
use Drupal\node\Entity\NodeType;
use Drupal\node\NodeInterface;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests reading and moving event dates.
 */
#[Group('council_core')]
#[RunTestsInSeparateProcesses]
final class EventDatesTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'system',
    'user',
    'node',
    'field',
    'text',
    'options',
    'datetime',
    'smart_date',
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

    NodeType::create(['type' => 'event', 'name' => 'Event'])->save();
    FieldStorageConfig::create([
      'field_name' => EventDates::FIELD,
      'entity_type' => 'node',
      'type' => 'smartdate',
      'cardinality' => -1,
    ])->save();
    FieldConfig::create([
      'field_name' => EventDates::FIELD,
      'entity_type' => 'node',
      'bundle' => 'event',
      'label' => 'Date',
    ])->save();
  }

  /**
   * Occurrences come back in order, and the next one hasn't ended.
   */
  public function testNextOccurrence(): void {
    $event = $this->createEvent([
      ['2026-12-20 10:00', '2026-12-20 12:00'],
      ['2026-12-06 10:00', '2026-12-06 12:00'],
      ['2026-12-13 10:00', '2026-12-13 12:00'],
    ]);

    $dates = $this->eventDates('2026-12-13 11:00');
    $starts = array_map(static fn (array $o): string => $o['start']->format('j'), $dates->occurrences($event));
    $this->assertSame(['6', '13', '20'], $starts);
    // The one happening now counts.
    $this->assertSame('2026-12-13 10:00', $dates->next($event)['start']->format('Y-m-d H:i'));
    $this->assertFalse($dates->hasEnded($event));

    $this->assertTrue($this->eventDates('2026-12-20 12:00')->hasEnded($event));
    $this->assertNull($this->eventDates('2026-12-21 00:00')->next($event));
  }

  /**
   * An event without dates hasn't ended, and doesn't move.
   */
  public function testEventWithoutDates(): void {
    $event = $this->createEvent([]);
    $dates = $this->eventDates('2026-12-04 12:00');
    $this->assertFalse($dates->hasEnded($event));
    $this->assertSame(0, $dates->moveForward($event));
  }

  /**
   * An upcoming event stays where it is.
   */
  public function testUpcomingEventDoesNotMove(): void {
    $event = $this->createEvent([['2026-12-12 10:00', '2026-12-12 13:00']]);
    $this->assertSame(0, $this->eventDates('2026-12-04 12:00')->moveForward($event));
    $this->assertSame([['2026-12-12 10:00', '2026-12-12 13:00']], $this->dates($event));
  }

  /**
   * An ended event moves in whole steps, keeping its weekday and time.
   */
  public function testEndedEventMovesForward(): void {
    // Saturday 7 March, before the clocks go forward on 29 March 2026.
    $event = $this->createEvent([['2026-03-07 10:00', '2026-03-07 13:00']]);

    // Ten weeks later (16 May) it has ended: three 4-week steps move it to
    // Saturday 30 May, still at 10:00 local time (now BST).
    $weeks = $this->eventDates('2026-05-16 09:00')->moveForward($event);

    $this->assertSame(12, $weeks);
    $this->assertSame([['2026-05-30 10:00', '2026-05-30 13:00']], $this->dates($event));
  }

  /**
   * Every occurrence moves by the same amount.
   */
  public function testOccurrencesMoveTogether(): void {
    $event = $this->createEvent([
      ['2026-11-03 18:30', '2026-11-03 20:00'],
      ['2026-11-10 18:30', '2026-11-10 20:00'],
    ]);

    // The last occurrence ended 3 weeks ago: one 4-week step is enough.
    $this->assertSame(4, $this->eventDates('2026-12-01 12:00')->moveForward($event));
    $this->assertSame([
      ['2026-12-01 18:30', '2026-12-01 20:00'],
      ['2026-12-08 18:30', '2026-12-08 20:00'],
    ], $this->dates($event));
  }

  /**
   * An event moves until it ends after now, not at now.
   */
  public function testEventEndingExactlyOneStepAgo(): void {
    // Ended 4 weeks ago, less a minute: one step ends it a minute from now.
    $event = $this->createEvent([['2026-11-06 10:00', '2026-11-06 12:00']]);
    $this->assertSame(4, $this->eventDates('2026-12-04 11:59')->moveForward($event));
    $this->assertSame([['2026-12-04 10:00', '2026-12-04 12:00']], $this->dates($event));

    // Ended exactly 4 weeks ago: one step would end it now, so it takes two.
    $event = $this->createEvent([['2026-11-06 10:00', '2026-11-06 12:00']]);
    $this->assertSame(8, $this->eventDates('2026-12-04 12:00')->moveForward($event));
  }

  /**
   * Moving across a clock change takes the lost hour into account.
   */
  public function testMoveAcrossClockChange(): void {
    // 12 weeks after 7 March in seconds is 14:00 BST on 30 May, but 12 weeks
    // in local time is 13:00 BST, when the event has ended. So it takes a
    // fourth step, to 27 June.
    $event = $this->createEvent([['2026-03-07 10:00', '2026-03-07 13:00']]);
    $this->assertSame(16, $this->eventDates('2026-05-30 13:30')->moveForward($event));
    $this->assertSame([['2026-06-27 10:00', '2026-06-27 13:00']], $this->dates($event));
  }

  /**
   * Steps must be at least a week.
   */
  public function testStepMustBePositive(): void {
    $event = $this->createEvent([['2026-11-06 10:00', '2026-11-06 12:00']]);
    $this->expectException(\InvalidArgumentException::class);
    $this->eventDates('2026-12-04 12:00')->moveForward($event, 0);
  }

  /**
   * Creates an event, with dates in the site's time zone.
   *
   * @param list<array{0: string, 1: string}> $occurrences
   *   Start and end of each occurrence, as "Y-m-d H:i".
   */
  private function createEvent(array $occurrences): NodeInterface {
    $items = [];
    foreach ($occurrences as [$start, $end]) {
      $items[] = [
        'value' => $this->timestamp($start),
        'end_value' => $this->timestamp($end),
        'duration' => intdiv($this->timestamp($end) - $this->timestamp($start), 60),
        'timezone' => '',
      ];
    }
    $event = Node::create(['type' => 'event', 'title' => 'Repair café', EventDates::FIELD => $items]);
    $event->save();
    return $event;
  }

  /**
   * Gets an event's dates as "Y-m-d H:i" in the site's time zone.
   *
   * @return list<array{0: string, 1: string}>
   *   Start and end of each occurrence.
   */
  private function dates(NodeInterface $event): array {
    $london = new \DateTimeZone('Europe/London');
    return array_map(static fn (array $item): array => [
      (new \DateTimeImmutable('@' . $item['value']))->setTimezone($london)->format('Y-m-d H:i'),
      (new \DateTimeImmutable('@' . $item['end_value']))->setTimezone($london)->format('Y-m-d H:i'),
    ], $event->get(EventDates::FIELD)->getValue());
  }

  /**
   * Gets the service as it would run at the given London time.
   */
  private function eventDates(string $now): EventDates {
    $time = $this->createMock(TimeInterface::class);
    $time->method('getCurrentTime')->willReturn($this->timestamp($now));
    return new EventDates($time, $this->container->get('config.factory'));
  }

  /**
   * Converts a London time to a timestamp.
   */
  private function timestamp(string $time): int {
    return (new \DateTimeImmutable($time, new \DateTimeZone('Europe/London')))->getTimestamp();
  }

}
