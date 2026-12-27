<?php

declare(strict_types=1);

namespace Drupal\Tests\leap_lego_media\Unit;

use Drupal\leap_lego_media\YouTubeUrl;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * Tests strict YouTube URL parsing and safe fallback URL validation.
 */
#[Group('leap_lego_media')]
final class YouTubeUrlTest extends TestCase {

  /**
   * Extracts validated 11-character IDs from supported YouTube URL formats.
   */
  #[DataProvider('providerUrls')]
  public function testExtractId(string $url, ?string $expected): void {
    $this->assertSame($expected, YouTubeUrl::extractId($url));
  }

  /**
   * Provides YouTube and non-YouTube URL cases.
   */
  public static function providerUrls(): array {
    return [
      'watch standard' => ['https://www.youtube.com/watch?v=dQw4w9WgXcQ', 'dQw4w9WgXcQ'],
      'watch extra params' => ['https://youtube.com/watch?t=42&v=abc_DEF-123&list=PL123', 'abc_DEF-123'],
      'mobile watch' => ['https://m.youtube.com/watch?v=dQw4w9WgXcQ', 'dQw4w9WgXcQ'],
      'short youtu.be' => ['https://youtu.be/dQw4w9WgXcQ?t=10', 'dQw4w9WgXcQ'],
      'shorts' => ['https://www.youtube.com/shorts/dQw4w9WgXcQ', 'dQw4w9WgXcQ'],
      'embed' => ['https://www.youtube.com/embed/dQw4w9WgXcQ', 'dQw4w9WgXcQ'],
      'nocookie embed' => ['https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ', 'dQw4w9WgXcQ'],
      'too short id' => ['https://www.youtube.com/watch?v=short', NULL],
      'invalid chars in id' => ['https://www.youtube.com/watch?v=dQw4w9WgXc"', NULL],
      'xss injection' => ['https://www.youtube.com/embed/dQw4w9WgXcQ"><script>', NULL],
      'spoofed domain' => ['https://evil-youtube.com/watch?v=dQw4w9WgXcQ', NULL],
      'vimeo url' => ['https://vimeo.com/123456789', NULL],
      'javascript scheme' => ['javascript:alert(1)', NULL],
      'empty string' => ['', NULL],
    ];
  }

  /**
   * Allows only http and https URLs with a host for fallback links.
   */
  public function testSafeExternalUrl(): void {
    $this->assertSame('https://vimeo.com/123456789', YouTubeUrl::safeExternalUrl('https://vimeo.com/123456789'));
    $this->assertNull(YouTubeUrl::safeExternalUrl('javascript:alert(1)'));
    $this->assertNull(YouTubeUrl::safeExternalUrl('data:text/html,<script>alert(1)</script>'));
    $this->assertNull(YouTubeUrl::safeExternalUrl('/relative/path'));
  }

}
