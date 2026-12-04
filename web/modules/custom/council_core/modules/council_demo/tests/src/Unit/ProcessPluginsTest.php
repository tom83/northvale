<?php

declare(strict_types=1);

namespace Drupal\Tests\council_demo\Unit;

use Drupal\council_demo\Plugin\migrate\process\FormattedText;
use Drupal\council_demo\Plugin\migrate\process\RelativeDate;
use Drupal\council_demo\Plugin\migrate\process\RelativeSmartDate;
use Drupal\migrate\MigrateException;
use Drupal\migrate\MigrateExecutableInterface;
use Drupal\migrate\Row;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests the demo content's migrate process plugins.
 */
#[Group('council_demo')]
final class ProcessPluginsTest extends UnitTestCase {

  /**
   * The time zone set before the test, put back afterwards.
   */
  private string $timezone;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->timezone = date_default_timezone_get();
    // Drupal sets PHP's time zone to the site's on every request.
    date_default_timezone_set('Europe/London');
  }

  /**
   * {@inheritdoc}
   */
  protected function tearDown(): void {
    date_default_timezone_set($this->timezone);
    parent::tearDown();
  }

  /**
   * Relative dates resolve against the start of today.
   */
  public function testRelativeDate(): void {
    $today = new \DateTimeImmutable('today');

    $this->assertSame(
      $today->modify('-3 days')->format('Y-m-d'),
      $this->transform(new RelativeDate(['format' => 'Y-m-d'], 'council_relative_date', []), '-3 days 09:15'),
    );
    // Timestamps by default.
    $this->assertSame(
      (string) $today->modify('+2 days')->setTime(18, 30)->getTimestamp(),
      $this->transform(new RelativeDate([], 'council_relative_date', []), '+2 days 18:30'),
    );
    $this->assertNull($this->transform(new RelativeDate([], 'council_relative_date', []), ''));
  }

  /**
   * Values PHP can't read fail the row instead of giving a wrong date.
   */
  #[DataProvider('providerInvalidRelativeDate')]
  public function testInvalidRelativeDate(mixed $value, string $message): void {
    $this->expectException(MigrateException::class);
    $this->expectExceptionMessage($message);
    $this->transform(new RelativeDate([], 'council_relative_date', []), $value);
  }

  /**
   * Data provider for testInvalidRelativeDate().
   *
   * @return array<string, array{mixed, string}>
   *   Values and the start of the expected message.
   */
  public static function providerInvalidRelativeDate(): array {
    return [
      'nonsense' => ['next blue moon', 'Can\'t read the relative date "next blue moon".'],
      'not a string' => [[1, 2], 'A relative date must be a string, got array.'],
    ];
  }

  /**
   * Smart Date values get both timestamps and the duration.
   */
  public function testRelativeSmartDate(): void {
    $start = (new \DateTimeImmutable('today'))->modify('saturday +1 week')->setTime(10, 0);

    $value = $this->transform(new RelativeSmartDate([], 'council_relative_smart_date', []), [
      'saturday +1 week 10:00',
      'saturday +1 week 11:30',
    ]);

    $this->assertSame([
      'value' => $start->getTimestamp(),
      'end_value' => $start->getTimestamp() + 90 * 60,
      'duration' => 90,
      'timezone' => '',
    ], $value);
  }

  /**
   * An event can't end before it starts.
   */
  public function testRelativeSmartDateEndBeforeStart(): void {
    $this->expectException(MigrateException::class);
    $this->expectExceptionMessage('The event ends ("+1 day 09:00") before it starts ("+1 day 10:00").');
    $this->transform(new RelativeSmartDate([], 'council_relative_smart_date', []), ['+1 day 10:00', '+1 day 09:00']);
  }

  /**
   * Smart Date values need exactly a start and an end.
   */
  public function testRelativeSmartDateNeedsTwoValues(): void {
    $this->expectException(MigrateException::class);
    $this->expectExceptionMessage('council_relative_smart_date needs a start and an end.');
    $this->transform(new RelativeSmartDate([], 'council_relative_smart_date', []), '+1 day 10:00');
  }

  /**
   * Text gets a format, basic HTML unless configured.
   */
  public function testFormattedText(): void {
    $this->assertSame(
      ['value' => '<p>Rinse it.</p>', 'format' => 'basic_html'],
      $this->transform(new FormattedText([], 'council_formatted_text', []), ' <p>Rinse it.</p> '),
    );
    $this->assertSame(
      ['value' => 'Plain', 'format' => 'plain_text'],
      $this->transform(new FormattedText(['format' => 'plain_text'], 'council_formatted_text', []), 'Plain'),
    );
    $this->assertNull($this->transform(new FormattedText([], 'council_formatted_text', []), ''));
  }

  /**
   * Runs a process plugin on a value.
   */
  private function transform(RelativeDate|FormattedText $plugin, mixed $value): mixed {
    return $plugin->transform($value, $this->createMock(MigrateExecutableInterface::class), new Row(), 'field');
  }

}
