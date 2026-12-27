<?php

declare(strict_types=1);

namespace Drupal\leap_lego_accordions_lb\Hook;

use Drupal\block_content\BlockContentInterface;
use Drupal\Component\Utility\Html;
use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Extension\ModuleExtensionList;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Routing\RouteMatchInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\paragraphs\ParagraphInterface;

/**
 * Layout Builder hook implementations for the Accordions Lego.
 */
final class LeapLegoAccordionsLbHooks {

  use StringTranslationTrait;

  /**
   * Constructs the LeapLegoAccordionsLbHooks class.
   */
  public function __construct(
    private readonly ModuleExtensionList $moduleExtensionList,
  ) {}

  /**
   * Implements hook_help().
   */
  #[Hook('help')]
  public function help(string $route_name, RouteMatchInterface $route_match): string {
    if ($route_name !== 'help.page.leap_lego_accordions_lb') {
      return '';
    }

    $module_path = $this->moduleExtensionList->getPath('leap_lego_accordions_lb');
    $command = "drush recipe $module_path/recipes/leap_lego_accordions";

    $output = '<h3>' . $this->t('About') . '</h3>';
    $output .= '<p>' . $this->t('Provides the Layout Builder block type mapping and configuration recipe for the Accordions Lego.') . '</p>';
    $output .= '<h3>' . $this->t('Installation Instructions') . '</h3>';
    $output .= '<p>' . $this->t('To install the Accordions block type and Paragraph fields, run this Drush command from your project root:') . '</p>';
    $output .= '<pre><code>' . Html::escape($command) . '</code></pre>';
    return $output;
  }

  /**
   * Implements hook_theme().
   */
  #[Hook('theme')]
  public function theme(array $existing, string $type, string $theme, string $path): array {
    return [
      'block__block_content__type__accordions' => [
        'base hook' => 'block',
        'template' => 'block--lego-accordions',
      ],
    ];
  }

  /**
   * Maps accordions block content and paragraphs into accordion components.
   */
  #[Hook('preprocess_block')]
  public function preprocessBlock(array &$variables): void {
    $content = $variables['content'] ?? [];
    if (!isset($content['#block_content']) || !$content['#block_content'] instanceof BlockContentInterface) {
      return;
    }

    $block = $content['#block_content'];
    if ($block->bundle() !== 'accordions') {
      return;
    }

    $variables['accordion_title'] = $block->hasField('field_title')
      ? $block->get('field_title')->getString()
      : '';
    $variables['accordion_body'] = $block->hasField('body') && !$block->get('body')->isEmpty()
      ? ($content['body'] ?? NULL)
      : NULL;

    // Rows sit one level below the block's heading, or directly under the page
    // title when the block has none.
    $has_heading = !empty($variables['label']) || $variables['accordion_title'] !== '';
    $heading_level = $has_heading ? 'h3' : 'h2';

    $items = [];
    $cache = CacheableMetadata::createFromRenderArray($variables);
    $cache->addCacheableDependency($block);

    if ($block->hasField('field_accordions')) {
      foreach ($block->get('field_accordions')->referencedEntities() as $paragraph) {
        if (!$paragraph instanceof ParagraphInterface) {
          continue;
        }
        // Skip items the viewer may not see while still bubbling access cache.
        $access = $paragraph->access('view', NULL, TRUE);
        $cache->addCacheableDependency($access);
        if (!$access->isAllowed()) {
          continue;
        }

        $item_props = [
          'title' => $paragraph->get('field_title')->getString(),
          'heading_level' => $heading_level,
          'open' => FALSE,
        ];
        $body_field = $paragraph->get('field_body');
        if (!$body_field->isEmpty()) {
          $item_props['body'] = [
            '#type' => 'processed_text',
            '#text' => (string) $body_field->value,
            '#format' => $body_field->format,
          ];
        }

        $item_build = [
          '#type' => 'component',
          '#component' => 'leap_lego_accordions:accordion-item',
          '#props' => $item_props,
        ];
        CacheableMetadata::createFromObject($paragraph)->applyTo($item_build);
        $items[] = $item_build;
      }
    }

    $accordion = [
      '#type' => 'component',
      '#component' => 'leap_lego_accordions:accordion',
      '#props' => [
        // 2.x accordions always kept one row open at a time.
        'single' => TRUE,
      ],
      '#slots' => $items !== [] ? ['items' => $items] : [],
    ];
    $cache->applyTo($accordion);
    $cache->applyTo($variables);
    $variables['accordion'] = $accordion;
  }

}
