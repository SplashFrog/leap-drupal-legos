<?php

declare(strict_types=1);

namespace Drupal\leap_lego_image_carousel\Hook;

use Drupal\block_content\BlockContentInterface;
use Drupal\Component\Utility\Html;
use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Extension\ModuleExtensionList;
use Drupal\Core\Extension\ModuleHandlerInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Routing\RouteMatchInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\link\LinkItemInterface;
use Drupal\media\MediaInterface;
use Drupal\paragraphs\ParagraphInterface;

/**
 * Layout Builder hook implementations for the Image Carousel Lego.
 */
final class LeapLegoImageCarouselHooks {

  use StringTranslationTrait;

  /**
   * Constructs the LeapLegoImageCarouselHooks class.
   */
  public function __construct(
    private readonly ModuleExtensionList $moduleExtensionList,
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly ModuleHandlerInterface $moduleHandler,
  ) {}

  /**
   * Implements hook_help().
   */
  #[Hook('help')]
  public function help(string $route_name, RouteMatchInterface $route_match): string {
    if ($route_name !== 'help.page.leap_lego_image_carousel') {
      return '';
    }

    $module_path = $this->moduleExtensionList->getPath('leap_lego_image_carousel');
    $command = "drush recipe $module_path/recipes/leap_lego_image_carousel";

    $output = '<h3>' . $this->t('About') . '</h3>';
    $output .= '<p>' . $this->t('Provides the Layout Builder Image Carousel block type, mapped to the shared Carousel component.') . '</p>';
    $output .= '<h3>' . $this->t('Installation Instructions') . '</h3>';
    $output .= '<p>' . $this->t('To install the Image Carousel block type and Paragraph fields, run this Drush command from your project root:') . '</p>';
    $output .= '<pre><code>' . Html::escape($command) . '</code></pre>';
    return $output;
  }

  /**
   * Implements hook_theme().
   */
  #[Hook('theme')]
  public function theme(array $existing, string $type, string $theme, string $path): array {
    return [
      'block__block_content__type__image_carousel' => [
        'base hook' => 'block',
        'template' => 'block--lego-image-carousel',
      ],
    ];
  }

  /**
   * Maps image_carousel block content and paragraphs into carousel components.
   */
  #[Hook('preprocess_block')]
  public function preprocessBlock(array &$variables): void {
    $content = $variables['content'] ?? [];
    if (!isset($content['#block_content']) || !$content['#block_content'] instanceof BlockContentInterface) {
      return;
    }

    $block = $content['#block_content'];
    if ($block->bundle() !== 'image_carousel') {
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

    $has_heading = $block_label !== '' || $variables['carousel_title'] !== '';
    $heading_tag = $has_heading ? 'h3' : 'h2';
    $carousel_label = $variables['carousel_title'] !== ''
      ? $variables['carousel_title']
      : ($block_label !== '' ? $block_label : (string) $this->t('Image carousel'));

    $slides = [];
    $cache = CacheableMetadata::createFromRenderArray($variables);
    $cache->addCacheableDependency($block);

    if ($block->hasField('field_carousel_images')) {
      $view_builder = $this->entityTypeManager->getViewBuilder('media');
      foreach ($block->get('field_carousel_images')->referencedEntities() as $paragraph) {
        if (!$paragraph instanceof ParagraphInterface) {
          continue;
        }
        $access = $paragraph->access('view', NULL, TRUE);
        $cache->addCacheableDependency($access);
        if (!$access->isAllowed()) {
          continue;
        }

        $slide_content = [];
        $slide_cache = CacheableMetadata::createFromObject($paragraph);

        if ($paragraph->hasField('field_image') && !$paragraph->get('field_image')->isEmpty()) {
          $media_entity = $paragraph->get('field_image')->entity;
          if ($media_entity instanceof MediaInterface) {
            $media_access = $media_entity->access('view', NULL, TRUE);
            $cache->addCacheableDependency($media_access);
            $slide_cache->addCacheableDependency($media_access);
            if ($media_access->isAllowed()) {
              $slide_content['media'] = $view_builder->view($media_entity, 'carousel');
            }
          }
        }

        $title = $paragraph->hasField('field_title') ? trim($paragraph->get('field_title')->getString()) : '';
        $link_item = ($paragraph->hasField('field_link') && !$paragraph->get('field_link')->isEmpty())
          ? $paragraph->get('field_link')->first()
          : NULL;

        if ($title !== '' || $link_item instanceof LinkItemInterface) {
          $caption = [
            '#type' => 'container',
            '#attributes' => ['class' => ['leap-carousel__caption']],
          ];
          if ($title !== '') {
            $caption['title'] = [
              '#type' => 'html_tag',
              '#tag' => $heading_tag,
              'text' => ['#plain_text' => $title],
              '#attributes' => ['class' => ['leap-carousel__caption-title']],
            ];
          }
          if ($link_item instanceof LinkItemInterface) {
            $link_title = trim((string) $link_item->title);
            $caption['link'] = [
              '#type' => 'link',
              '#title' => $link_title !== '' ? $link_title : $this->t('Learn More'),
              '#url' => $link_item->getUrl(),
              '#attributes' => ['class' => ['leap-carousel__caption-link']],
            ];
          }
          $slide_content['caption'] = $caption;
        }

        $slide_build = [
          '#type' => 'component',
          '#component' => 'leap_lego_carousel:carousel-slide',
          '#slots' => $slide_content !== [] ? ['content' => $slide_content] : [],
        ];
        $slide_cache->applyTo($slide_build);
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

}
