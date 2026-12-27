<?php

declare(strict_types=1);

namespace Drupal\leap_lego_simple_nav_lb\Hook;

use Drupal\block_content\BlockContentInterface;
use Drupal\Component\Utility\Html;
use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Extension\ModuleExtensionList;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Routing\RouteMatchInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\link\LinkItemInterface;

/**
 * Layout Builder hook implementations for the Simple Nav Lego.
 */
final class LeapLegoSimpleNavLbHooks {

  use StringTranslationTrait;

  /**
   * Constructs the LeapLegoSimpleNavLbHooks class.
   */
  public function __construct(
    private readonly ModuleExtensionList $moduleExtensionList,
  ) {}

  /**
   * Implements hook_help().
   */
  #[Hook('help')]
  public function help(string $route_name, RouteMatchInterface $route_match): string {
    if ($route_name !== 'help.page.leap_lego_simple_nav_lb') {
      return '';
    }

    $module_path = $this->moduleExtensionList->getPath('leap_lego_simple_nav_lb');
    $command = "drush recipe $module_path/recipes/leap_lego_simple_nav";

    $output = '<h3>' . $this->t('About') . '</h3>';
    $output .= '<p>' . $this->t('Provides the Layout Builder block type mapping and configuration recipe for the Simple Nav Lego.') . '</p>';
    $output .= '<h3>' . $this->t('Installation Instructions') . '</h3>';
    $output .= '<p>' . $this->t('To install the Simple Navigation block type and fields, run this Drush command from your project root:') . '</p>';
    $output .= '<pre><code>' . Html::escape($command) . '</code></pre>';
    return $output;
  }

  /**
   * Implements hook_theme().
   */
  #[Hook('theme')]
  public function theme(array $existing, string $type, string $theme, string $path): array {
    return [
      'block__block_content__type__simple_nav' => [
        'base hook' => 'block',
        'template' => 'block--lego-simple-nav',
      ],
    ];
  }

  /**
   * Maps simple nav block fields into nav-list and nav-link components.
   */
  #[Hook('preprocess_block')]
  public function preprocessBlock(array &$variables): void {
    $content = $variables['content'] ?? [];
    if (!isset($content['#block_content']) || !$content['#block_content'] instanceof BlockContentInterface) {
      return;
    }

    $block = $content['#block_content'];
    if ($block->bundle() !== 'simple_nav') {
      return;
    }

    $nav_title = $block->hasField('field_title')
      ? trim($block->get('field_title')->getString())
      : '';
    $variables['nav_title'] = $nav_title;

    $nav_body = NULL;
    if ($block->hasField('body') && !$block->get('body')->isEmpty()) {
      $body_field = $block->get('body');
      $nav_body = $content['body'] ?? [
        '#type' => 'processed_text',
        '#text' => (string) $body_field->value,
        '#format' => $body_field->format,
      ];
    }
    $variables['nav_body'] = $nav_body;

    $block_label = '';
    if (isset($variables['label']) && (is_string($variables['label']) || $variables['label'] instanceof \Stringable)) {
      $block_label = trim((string) $variables['label']);
    }

    $nav_label = $nav_title !== ''
      ? $nav_title
      : ($block_label !== '' ? $block_label : (string) $this->t('Navigation'));

    $cache = CacheableMetadata::createFromRenderArray($variables);
    $cache->addCacheableDependency($block);

    $items = [];
    if ($block->hasField('field_simple_nav_links')) {
      foreach ($block->get('field_simple_nav_links') as $link_item) {
        if (!$link_item instanceof LinkItemInterface || $link_item->isEmpty()) {
          continue;
        }
        $url = $link_item->getUrl();
        if ($url->isRouted()) {
          $access = $url->access(NULL, TRUE);
          $cache->addCacheableDependency($access);
          if (!$access->isAllowed()) {
            continue;
          }
        }
        $generated = $url->toString(TRUE);
        $cache->addCacheableDependency($generated);
        $url_string = $generated->getGeneratedUrl();
        if ($url_string === '') {
          continue;
        }
        $title = trim($link_item->get('title')->getString());
        $items[] = [
          '#type' => 'component',
          '#component' => 'leap_lego_simple_nav:nav-link',
          '#props' => [
            'title' => $title !== '' ? $title : $url_string,
            'url' => $url_string,
          ],
        ];
      }
    }

    $nav_list = [
      '#type' => 'component',
      '#component' => 'leap_lego_simple_nav:nav-list',
      '#props' => [
        'label' => $nav_label,
      ],
      '#slots' => $items !== [] ? ['items' => $items] : [],
    ];
    $cache->applyTo($nav_list);
    $cache->applyTo($variables);
    $variables['nav_list'] = $nav_list;
  }

}
