<?php

declare(strict_types=1);

namespace Drupal\Tests\leap_lego_video_carousel\Unit;

use Drupal\leap_lego_video_carousel\Duration;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests parsing and formatting of video durations.
 */
#[Group('leap_lego_video_carousel')]
final class DurationTest extends UnitTestCase {

  /**
   * Valid strings parse to the expected number of seconds.
   */
  #[DataProvider('validProvider')]
  public function testFromStringValid(string $input, int $seconds): void {
    $this->assertSame($seconds, Duration::fromString($input)?->seconds());
  }

  /**
   * Provides valid duration strings and their seconds.
   */
  public static function validProvider(): array {
    return [
      ['0:01', 1],
      ['33:52', 2032],
      ['1:00:00', 3600],
      ['99:59:59', 359999],
    ];
  }

  /**
   * Invalid strings parse to NULL.
   */
  #[DataProvider('invalidProvider')]
  public function testFromStringInvalid(string $input): void {
    $this->assertNull(Duration::fromString($input));
  }

  /**
   * Provides strings that are not valid durations.
   */
  public static function invalidProvider(): array {
    return [[''], ['0:00'], ['1:60'], ['abc'], ['1:2:3:4'], ['100:00:00']];
  }

  /**
   * Durations format as a player shows them and as ISO 8601.
   */
  public function testFormats(): void {
    $this->assertSame('1:00:00', Duration::fromSeconds(3600)->canonical());
    $this->assertSame('33:52', Duration::fromSeconds(2032)->canonical());
    $this->assertSame('PT1H1M1S', Duration::fromSeconds(3661)->iso8601());
    $this->assertSame('PT1M', Duration::fromSeconds(60)->iso8601());
  }

  /**
   * Seconds outside the supported range are clamped.
   */
  public function testFromSecondsClamps(): void {
    $this->assertSame(1, Duration::fromSeconds(0)->seconds());
    $this->assertSame(359999, Duration::fromSeconds(999999)->seconds());
  }

  /**
   * The spoken form lists each non-zero part, separated by commas.
   */
  public function testSpoken(): void {
    $duration = Duration::fromSeconds(3661);
    $duration->setStringTranslation($this->getStringTranslationStub());
    $this->assertSame('1 hour, 1 minute, 1 second', $duration->spoken());

    $duration = Duration::fromSeconds(125);
    $duration->setStringTranslation($this->getStringTranslationStub());
    $this->assertSame('2 minutes, 5 seconds', $duration->spoken());
  }

}
