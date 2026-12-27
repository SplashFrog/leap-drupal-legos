<?php

declare(strict_types=1);

namespace Drupal\leap_lego_tabs_lb\Hook;

use Drupal\block_content\BlockContentInterface;
use Drupal\Component\Utility\Html;
use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Extension\ModuleExtensionList;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Routing\RouteMatchInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\paragraphs\ParagraphInterface;

/**
 * Layout Builder hook implementations for the Tabs Lego.
 */
final class LeapLegoTabsLbHooks {

  use StringTranslationTrait;

  /**
   * Constructs the LeapLegoTabsLbHooks class.
   */
  public function __construct(
    private readonly ModuleExtensionList $moduleExtensionList,
  ) {}

  /**
   * Implements hook_help().
   */
  #[Hook('help')]
  public function help(string $route_name, RouteMatchInterface $route_match): string {
    if ($route_name !== 'help.page.leap_lego_tabs_lb') {
      return '';
    }

    $module_path = $this->moduleExtensionList->getPath('leap_lego_tabs_lb');
    $command = "drush recipe $module_path/recipes/leap_lego_tabs";

    $output = '<h3>' . $this->t('About') . '</h3>';
    $output .= '<p>' . $this->t('Provides the Layout Builder block type mapping and configuration recipe for the Tabs Lego.') . '</p>';
    $output .= '<h3>' . $this->t('Installation Instructions') . '</h3>';
    $output .= '<p>' . $this->t('To install the Tabs block type and Paragraph fields, run this Drush command from your project root:') . '</p>';
    $output .= '<pre><code>' . Html::escape($command) . '</code></pre>';
    return $output;
  }

  /**
   * Implements hook_theme().
   */
  #[Hook('theme')]
  public function theme(array $existing, string $type, string $theme, string $path): array {
    return [
      'block__block_content__type__tabs' => [
        'base hook' => 'block',
        'template' => 'block--lego-tabs',
      ],
    ];
  }

  /**
   * Maps tabs block content and paragraphs into tabs components.
   */
  #[Hook('preprocess_block')]
  public function preprocessBlock(array &$variables): void {
    $content = $variables['content'] ?? [];
    if (!isset($content['#block_content']) || !$content['#block_content'] instanceof BlockContentInterface) {
      return;
    }

    $block = $content['#block_content'];
    if ($block->bundle() !== 'tabs') {
      return;
    }

    $variables['tabs_title'] = $block->hasField('field_title')
      ? $block->get('field_title')->getString()
      : '';
    $variables['tabs_body'] = $block->hasField('body') && !$block->get('body')->isEmpty()
      ? ($content['body'] ?? NULL)
      : NULL;

    $block_label = '';
    if (isset($variables['label']) && (is_string($variables['label']) || $variables['label'] instanceof \Stringable)) {
      $block_label = trim((string) $variables['label']);
    }

    $has_heading = $block_label !== '' || $variables['tabs_title'] !== '';
    $heading_level = $has_heading ? 'h3' : 'h2';
    $tabs_label = $variables['tabs_title'] !== ''
      ? $variables['tabs_title']
      : ($block_label !== '' ? $block_label : (string) $this->t('Tabs'));

    $items = [];
    $cache = CacheableMetadata::createFromRenderArray($variables);
    $cache->addCacheableDependency($block);

    if ($block->hasField('field_tabs')) {
      foreach ($block->get('field_tabs')->referencedEntities() as $paragraph) {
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
          '#component' => 'leap_lego_tabs:tab-item',
          '#props' => $item_props,
        ];
        CacheableMetadata::createFromObject($paragraph)->applyTo($item_build);
        $items[] = $item_build;
      }
    }

    $tabs = [
      '#type' => 'component',
      '#component' => 'leap_lego_tabs:tabs',
      '#props' => [
        'label' => $tabs_label,
      ],
      '#slots' => $items !== [] ? ['items' => $items] : [],
    ];
    $cache->applyTo($tabs);
    $cache->applyTo($variables);
    $variables['tabs'] = $tabs;
  }

}
