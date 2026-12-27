<?php

declare(strict_types=1);

namespace Drupal\leap_lego_video_carousel\Hook;

use Drupal\block_content\BlockContentInterface;
use Drupal\Component\Utility\Html;
use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Extension\ModuleExtensionList;
use Drupal\Core\Extension\ModuleHandlerInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Render\Markup;
use Drupal\Core\Render\RendererInterface;
use Drupal\Core\Routing\RouteMatchInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\leap_lego_video_carousel\VideoMetadata;
use Drupal\media\MediaInterface;

/**
 * Layout Builder hook implementations for the Video Carousel Lego.
 */
final class LeapLegoVideoCarouselHooks {

  use StringTranslationTrait;

  /**
   * Constructs the LeapLegoVideoCarouselHooks class.
   */
  public function __construct(
    private readonly ModuleExtensionList $moduleExtensionList,
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly ModuleHandlerInterface $moduleHandler,
    private readonly RendererInterface $renderer,
  ) {}

  /**
   * Implements hook_help().
   */
  #[Hook('help')]
  public function help(string $route_name, RouteMatchInterface $route_match): string {
    if ($route_name !== 'help.page.leap_lego_video_carousel') {
      return '';
    }

    $module_path = $this->moduleExtensionList->getPath('leap_lego_video_carousel');
    $command = "drush recipe $module_path/recipes/leap_lego_video_carousel";

    $output = '<h3>' . $this->t('About') . '</h3>';
    $output .= '<p>' . $this->t('Provides the Layout Builder Video Carousel block type, mapped to the shared Carousel component.') . '</p>';
    $output .= '<h3>' . $this->t('Installation Instructions') . '</h3>';
    $output .= '<p>' . $this->t('To install the Video Carousel block type and fields, run this Drush command from your project root:') . '</p>';
    $output .= '<pre><code>' . Html::escape($command) . '</code></pre>';
    return $output;
  }

  /**
   * Implements hook_theme().
   */
  #[Hook('theme')]
  public function theme(array $existing, string $type, string $theme, string $path): array {
    return [
      'block__block_content__type__video_carousel' => [
        'base hook' => 'block',
        'template' => 'block--lego-video-carousel',
      ],
      'leap_video_duration' => [
        'variables' => ['display' => NULL, 'spoken' => NULL, 'iso' => NULL],
        'template' => 'leap-video-duration',
      ],
      'media__remote_video__carousel' => [
        'base hook' => 'media',
        'template' => 'media--remote-video--carousel',
      ],
      'media__remote_video__carousel_detailed' => [
        'base hook' => 'media',
        'template' => 'media--remote-video--carousel-detailed',
      ],
      'media__video__carousel' => [
        'base hook' => 'media',
        'template' => 'media--video--carousel',
      ],
      'media__video__carousel_detailed' => [
        'base hook' => 'media',
        'template' => 'media--video--carousel-detailed',
      ],
    ];
  }

  /**
   * Supplies the detailed card's computed title and provider text.
   */
  #[Hook('preprocess_media')]
  public function preprocessMedia(array &$variables): void {
    if (($variables['view_mode'] ?? '') !== 'carousel_detailed') {
      return;
    }
    $media = $variables['media'] ?? NULL;
    if (!$media instanceof MediaInterface) {
      return;
    }
    $variables['video_title'] = VideoMetadata::title($media);
    $variables['video_provider'] = VideoMetadata::providerName($media);
  }

  /**
   * Sets accessible name and caption on remote video GLightbox poster links.
   */
  #[Hook('preprocess_glightbox_media_remote_video_formatter')]
  public function preprocessGlightboxRemoteVideo(array &$variables): void {
    $this->namePosterLink($variables);
  }

  /**
   * Sets accessible name and caption on local video GLightbox poster links.
   */
  #[Hook('preprocess_glightbox_media_file_video_formatter')]
  public function preprocessGlightboxFileVideo(array &$variables): void {
    $this->namePosterLink($variables);
  }

  /**
   * Chooses the media view mode for a video_carousel block view mode.
   */
  public static function mediaViewMode(string $block_view_mode): string {
    return $block_view_mode === 'detailed' ? 'carousel_detailed' : 'carousel';
  }

  /**
   * Maps video_carousel block content and media into carousel components.
   */
  #[Hook('preprocess_block')]
  public function preprocessBlock(array &$variables): void {
    $content = $variables['content'] ?? [];
    if (!isset($content['#block_content']) || !$content['#block_content'] instanceof BlockContentInterface) {
      return;
    }

    $block = $content['#block_content'];
    if ($block->bundle() !== 'video_carousel') {
      return;
    }
    // A site upgrading from 2.x has no carousel module until its database
    // updates run. Show nothing until then, rather than crash the page.
    if (!$this->moduleHandler->moduleExists('leap_lego_carousel')) {
      return;
    }

    $variables['carousel_title'] = $block->hasField('field_title')
      ? $block->get('field_title')->getString()
      : '';
    $variables['carousel_body'] = $block->hasField('body') && !$block->get('body')->isEmpty()
      ? ($content['body'] ?? NULL)
      : NULL;

    $block_label = '';
    if (isset($variables['label']) && (is_string($variables['label']) || $variables['label'] instanceof \Stringable)) {
      $block_label = trim((string) $variables['label']);
    }

    $carousel_label = $variables['carousel_title'] !== ''
      ? $variables['carousel_title']
      : ($block_label !== '' ? $block_label : (string) $this->t('Video carousel'));

    $gallery_id = 'carousel-' . $block->id();
    $slides = [];
    $cache = CacheableMetadata::createFromRenderArray($variables);
    $cache->addCacheableDependency($block);

    if ($block->hasField('field_videos')) {
      $view_builder = $this->entityTypeManager->getViewBuilder('media');
      $media_view_mode = self::mediaViewMode((string) ($content['#view_mode'] ?? ''));

      foreach ($block->get('field_videos')->referencedEntities() as $media_entity) {
        if (!$media_entity instanceof MediaInterface) {
          continue;
        }
        $access = $media_entity->access('view', NULL, TRUE);
        $cache->addCacheableDependency($access);
        if (!$access->isAllowed()) {
          continue;
        }

        $media_build = $view_builder->view($media_entity, $media_view_mode);
        $html = (string) $this->renderer->render($media_build);
        if (trim($html) === '') {
          continue;
        }

        $slide_build = [
          '#type' => 'component',
          '#component' => 'leap_lego_carousel:carousel-slide',
          '#slots' => [
            'content' => [
              '#markup' => Markup::create(VideoMetadata::scopeGallery($html, $gallery_id)),
            ],
          ],
        ];
        CacheableMetadata::createFromObject($media_entity)->applyTo($slide_build);
        $slides[] = $slide_build;
      }
    }

    $carousel = [
      '#type' => 'component',
      '#component' => 'leap_lego_carousel:carousel',
      '#props' => [
        'label' => $carousel_label,
      ],
      '#slots' => $slides !== [] ? ['slides' => $slides] : [],
    ];
    $cache->applyTo($carousel);
    $cache->applyTo($variables);
    $variables['carousel'] = $carousel;
  }

  /**
   * Sets the accessible name and lightbox caption on a GLightbox poster link.
   */
  private function namePosterLink(array &$variables): void {
    $media = $variables['entity'] ?? NULL;
    if (!$media instanceof MediaInterface) {
      return;
    }
    $title = VideoMetadata::title($media);
    if ($title === '') {
      return;
    }
    unset($variables['attributes']['title'], $variables['attributes']['data-glightbox']);
    $attributes = VideoMetadata::linkAttributes(
      $title,
      VideoMetadata::summary($media),
      VideoMetadata::duration($media),
    );
    foreach ($attributes as $name => $value) {
      $variables['attributes'][$name] = $value;
    }
  }

}
