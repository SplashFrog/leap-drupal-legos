<?php

declare(strict_types=1);

namespace Drupal\leap_lego_media\Twig;

use Drupal\leap_lego_media\YouTubeUrl;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

/**
 * Exposes strict YouTube and URL helpers to leap_lego_media templates.
 */
final class LeapLegoMediaTwigExtension extends AbstractExtension {

  /**
   * {@inheritdoc}
   */
  public function getFunctions(): array {
    return [
      new TwigFunction('leap_youtube_id', [YouTubeUrl::class, 'extractId']),
      new TwigFunction('leap_safe_external_url', [YouTubeUrl::class, 'safeExternalUrl']),
    ];
  }

}
