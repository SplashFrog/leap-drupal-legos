<?php

declare(strict_types=1);

namespace Drupal\leap_lego_simple_nav\Twig;

use Drupal\Component\Utility\UrlHelper;
use Symfony\Component\HttpFoundation\RequestStack;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

/**
 * Twig helpers for current-page detection and safe link URLs in simple nav.
 */
final class LeapLegoSimpleNavTwigExtension extends AbstractExtension {

  /**
   * Constructs the LeapLegoSimpleNavTwigExtension class.
   */
  public function __construct(
    private readonly RequestStack $requestStack,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function getFunctions(): array {
    return [
      new TwigFunction('leap_is_current_url', [$this, 'isCurrentUrl']),
      new TwigFunction('leap_safe_nav_url', [$this, 'safeNavUrl']),
    ];
  }

  /**
   * Returns TRUE when a relative link URL matches the current request path.
   */
  public function isCurrentUrl(string $url): bool {
    $trimmed = trim($url);
    if ($trimmed === '' || preg_match('#^(https?:)?//#i', $trimmed) === 1) {
      return FALSE;
    }

    $request = $this->requestStack->getCurrentRequest();
    if ($request === NULL) {
      return FALSE;
    }

    $parts = parse_url($trimmed);
    if (!is_array($parts)) {
      return FALSE;
    }

    $item_path = (string) ($parts['path'] ?? '/');
    $base_path = $request->getBasePath();
    if ($base_path !== '' && str_starts_with($item_path, $base_path . '/')) {
      $item_path = substr($item_path, strlen($base_path));
    }

    $current_path = $request->getPathInfo();
    if (rtrim($item_path, '/') !== rtrim($current_path, '/')) {
      return FALSE;
    }

    if (isset($parts['query']) && $parts['query'] !== '') {
      parse_str($parts['query'], $item_query);
      $current_query = $request->query->all();
      return array_intersect_key($current_query, $item_query) == $item_query;
    }

    return TRUE;
  }

  /**
   * Returns the URL, or an empty string when its scheme isn't safe to link.
   */
  public function safeNavUrl(string $url): string {
    $trimmed = trim($url);
    return UrlHelper::stripDangerousProtocols($trimmed) === $trimmed ? $trimmed : '';
  }

}
