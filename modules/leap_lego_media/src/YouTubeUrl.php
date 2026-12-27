<?php

declare(strict_types=1);

namespace Drupal\leap_lego_media;

/**
 * Parses YouTube URLs strictly and validates fallback external URLs.
 */
final class YouTubeUrl {

  private const array ALLOWED_HOSTS = [
    'youtube.com',
    'www.youtube.com',
    'm.youtube.com',
    'youtube-nocookie.com',
    'www.youtube-nocookie.com',
    'youtu.be',
    'www.youtu.be',
  ];

  /**
   * Extracts a validated 11-character YouTube video ID from a URL.
   */
  public static function extractId(string $url): ?string {
    $parts = parse_url(trim($url));
    if (!is_array($parts)) {
      return NULL;
    }

    $scheme = strtolower((string) ($parts['scheme'] ?? ''));
    $host = strtolower((string) ($parts['host'] ?? ''));
    if (!in_array($scheme, ['http', 'https'], TRUE) || !in_array($host, self::ALLOWED_HOSTS, TRUE)) {
      return NULL;
    }

    $path = trim((string) ($parts['path'] ?? ''), '/');
    $segments = $path === '' ? [] : explode('/', $path);
    $candidate = '';

    if ($host === 'youtu.be' || $host === 'www.youtu.be') {
      if (count($segments) === 1) {
        $candidate = $segments[0];
      }
    }
    elseif ($segments === ['watch']) {
      parse_str((string) ($parts['query'] ?? ''), $query);
      if (isset($query['v']) && is_string($query['v'])) {
        $candidate = $query['v'];
      }
    }
    elseif (count($segments) === 2 && in_array($segments[0], ['shorts', 'embed'], TRUE)) {
      $candidate = $segments[1];
    }

    return preg_match('/^[A-Za-z0-9_-]{11}$/', $candidate) === 1 ? $candidate : NULL;
  }

  /**
   * Returns the trimmed URL when it uses http or https with a host.
   */
  public static function safeExternalUrl(string $url): ?string {
    $trimmed = trim($url);
    $parts = parse_url($trimmed);
    if (!is_array($parts)) {
      return NULL;
    }

    $scheme = strtolower((string) ($parts['scheme'] ?? ''));
    $host = (string) ($parts['host'] ?? '');
    if (!in_array($scheme, ['http', 'https'], TRUE) || $host === '') {
      return NULL;
    }

    return $trimmed;
  }

}
