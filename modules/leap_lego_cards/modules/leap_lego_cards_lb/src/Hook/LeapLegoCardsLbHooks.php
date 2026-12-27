<?php

declare(strict_types=1);

namespace Drupal\leap_lego_cards_lb\Hook;

use Drupal\block_content\BlockContentInterface;
use Drupal\Component\Utility\Html;
use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Extension\ModuleExtensionList;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Render\Element;
use Drupal\Core\Routing\RouteMatchInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\link\LinkItemInterface;

/**
 * Layout Builder hook implementations for the Cards Lego.
 */
final class LeapLegoCardsLbHooks {

  use StringTranslationTrait;

  /**
   * Constructs the LeapLegoCardsLbHooks class.
   */
  public function __construct(
    private readonly ModuleExtensionList $moduleExtensionList,
  ) {}

  /**
   * Implements hook_help().
   */
  #[Hook('help')]
  public function help(string $route_name, RouteMatchInterface $route_match): string {
    if ($route_name !== 'help.page.leap_lego_cards_lb') {
      return '';
    }

    $module_path = $this->moduleExtensionList->getPath('leap_lego_cards_lb');
    $command = "drush recipe $module_path/recipes/leap_lego_cards";

    $output = '<h3>' . $this->t('About') . '</h3>';
    $output .= '<p>' . $this->t('Provides the Layout Builder block type mapping and configuration recipe for the Cards Lego.') . '</p>';
    $output .= '<h3>' . $this->t('Installation Instructions') . '</h3>';
    $output .= '<p>' . $this->t('To install the Cards block type and fields, run this Drush command from your project root:') . '</p>';
    $output .= '<pre><code>' . Html::escape($command) . '</code></pre>';
    return $output;
  }

  /**
   * Implements hook_theme().
   */
  #[Hook('theme')]
  public function theme(array $existing, string $type, string $theme, string $path): array {
    return [
      'block__block_content__type__cards' => [
        'base hook' => 'block',
        'template' => 'block--lego-cards',
      ],
    ];
  }

  /**
   * Maps cards block content fields into the leap_lego_cards:card component.
   */
  #[Hook('preprocess_block')]
  public function preprocessBlock(array &$variables): void {
    $content = $variables['content'] ?? [];
    if (!isset($content['#block_content']) || !$content['#block_content'] instanceof BlockContentInterface) {
      return;
    }

    $block = $content['#block_content'];
    if ($block->bundle() !== 'cards') {
      return;
    }

    $cache = CacheableMetadata::createFromRenderArray($variables);
    $cache->addCacheableDependency($block);

    $block_label = '';
    if (isset($variables['label']) && (is_string($variables['label']) || $variables['label'] instanceof \Stringable)) {
      $block_label = trim((string) $variables['label']);
    }

    $props = [
      'title' => $block->hasField('field_title') ? $block->get('field_title')->getString() : '',
      'heading_level' => $block_label !== '' ? 'h3' : 'h2',
      'link_whole_card' => $block->hasField('field_card_link_wrap') && (bool) $block->get('field_card_link_wrap')->value,
    ];

    if ($block->hasField('body') && !$block->get('body')->isEmpty()) {
      $body_field = $block->get('body');
      $props['body'] = [
        '#type' => 'processed_text',
        '#text' => (string) $body_field->value,
        '#format' => $body_field->format,
      ];
    }

    if ($block->hasField('field_link') && !$block->get('field_link')->isEmpty()) {
      $link_item = $block->get('field_link')->first();
      if ($link_item instanceof LinkItemInterface) {
        $url = $link_item->getUrl();
        $allowed = TRUE;
        if ($url->isRouted()) {
          $access = $url->access(NULL, TRUE);
          $cache->addCacheableDependency($access);
          $allowed = $access->isAllowed();
        }
        if ($allowed) {
          $generated = $url->toString(TRUE);
          $cache->addCacheableDependency($generated);
          $url_string = $generated->getGeneratedUrl();
          if ($url_string !== '') {
            $props['url'] = $url_string;
            $link_title = $link_item->get('title')->getString();
            if ($link_title !== '') {
              $props['link_text'] = $link_title;
            }
          }
        }
      }
    }

    // The block's display settings choose the media view mode.
    $slots = [];
    if (isset($content['field_media'])) {
      $cache->addCacheableDependency(CacheableMetadata::createFromRenderArray($content['field_media']));
      if (Element::children($content['field_media']) !== []) {
        $slots['media'] = $content['field_media'];
      }
    }

    $card = [
      '#type' => 'component',
      '#component' => 'leap_lego_cards:card',
      '#props' => $props,
      '#slots' => $slots,
    ];
    $cache->applyTo($card);
    $cache->applyTo($variables);
    $variables['card'] = $card;
  }

}
