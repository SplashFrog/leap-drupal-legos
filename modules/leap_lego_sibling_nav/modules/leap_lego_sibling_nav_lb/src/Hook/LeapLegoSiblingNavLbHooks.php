<?php

declare(strict_types=1);

namespace Drupal\leap_lego_sibling_nav_lb\Hook;

use Drupal\block_content\BlockContentInterface;
use Drupal\Component\Utility\Html;
use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Extension\ModuleExtensionList;
use Drupal\Core\Extension\ModuleHandlerInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Routing\RouteMatchInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\Utility\Token;
use Drupal\leap_lego_sibling_nav\SiblingNavHelper;
use Drupal\node\NodeInterface;
use Drupal\views\ViewExecutable;
use Drupal\views\Views;

/**
 * Layout Builder hook implementations for the Sibling Nav Lego.
 */
final class LeapLegoSiblingNavLbHooks {

  use StringTranslationTrait;

  /**
   * Constructs the LeapLegoSiblingNavLbHooks class.
   */
  public function __construct(
    private readonly ModuleExtensionList $moduleExtensionList,
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly RouteMatchInterface $routeMatch,
    private readonly ModuleHandlerInterface $moduleHandler,
    private readonly Token $token,
  ) {}

  /**
   * Implements hook_help().
   */
  #[Hook('help')]
  public function help(string $route_name, RouteMatchInterface $route_match): string {
    if ($route_name !== 'help.page.leap_lego_sibling_nav_lb') {
      return '';
    }

    $module_path = $this->moduleExtensionList->getPath('leap_lego_sibling_nav_lb');
    $command = "drush recipe $module_path/recipes/leap_lego_sibling_nav";

    $output = '<h3>' . $this->t('About') . '</h3>';
    $output .= '<p>' . $this->t('Provides the Layout Builder block type mapping, View hooks, and configuration recipe for the Sibling Nav Lego.') . '</p>';
    $output .= '<h3>' . $this->t('Installation Instructions') . '</h3>';
    $output .= '<p>' . $this->t('Apply the Smart Paths (leap_smartpaths) recipe first: it provides the page list used by the Parent Page field. Then, to install the Sibling Navigation block type and View, run this Drush command from your project root:') . '</p>';
    $output .= '<pre><code>' . Html::escape($command) . '</code></pre>';
    return $output;
  }

  /**
   * Implements hook_theme().
   */
  #[Hook('theme')]
  public function theme(array $existing, string $type, string $theme, string $path): array {
    return [
      'block__block_content__type__sibling_nav' => [
        'base hook' => 'block',
        'template' => 'block--lego-sibling-nav',
      ],
    ];
  }

  /**
   * Injects and validates the parent node ID for the sibling_nav View.
   */
  #[Hook('views_pre_view')]
  public function viewsPreView(ViewExecutable $view, string $display_id, array &$args): void {
    if ($view->id() !== 'sibling_nav') {
      return;
    }

    $parent_id = NULL;
    if ($display_id === 'lego_auto_nav') {
      $current_node = $this->routeMatch->getParameter('node');
      if ($current_node instanceof NodeInterface
        && $current_node->hasField('field_parent_content')
        && !$current_node->get('field_parent_content')->isEmpty()) {
        $parent_id = $current_node->get('field_parent_content')->target_id;
      }
    }
    elseif ($display_id === 'lego_sibling_nav') {
      $parent_id = $args[0] ?? NULL;
    }

    $is_valid = FALSE;
    if ($parent_id) {
      $parent_page = $this->entityTypeManager->getStorage('node')->load($parent_id);
      if ($parent_page instanceof NodeInterface) {
        $is_valid = SiblingNavHelper::isParentPublished($parent_page)
          && $parent_page->access('view');
      }
    }

    $args[0] = $is_valid ? (string) $parent_id : '0';
  }

  /**
   * Maps sibling_nav block content and its View into nav-list components.
   */
  #[Hook('preprocess_block')]
  public function preprocessBlock(array &$variables): void {
    $content = $variables['content'] ?? [];
    if (!isset($content['#block_content']) || !$content['#block_content'] instanceof BlockContentInterface) {
      return;
    }

    $block = $content['#block_content'];
    if ($block->bundle() !== 'sibling_nav') {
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

    $cache = CacheableMetadata::createFromRenderArray($variables);
    $cache->addCacheableDependency($block);
    $cache->addCacheContexts(['route', 'url.path', 'user.node_grants:view', 'user.permissions']);
    $cache->addCacheTags(['node_list']);

    if (!$this->moduleHandler->moduleExists('leap_lego_simple_nav')) {
      $cache->applyTo($variables);
      return;
    }

    $block_label = '';
    if (isset($variables['label']) && (is_string($variables['label']) || $variables['label'] instanceof \Stringable)) {
      $block_label = trim((string) $variables['label']);
    }
    $nav_label = $nav_title !== ''
      ? $nav_title
      : ($block_label !== '' ? $block_label : (string) $this->t('Section navigation'));

    $items = $this->resolveViewItems($block, $cache);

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

  /**
   * Executes the block's configured View and builds nav-link items.
   */
  private function resolveViewItems(BlockContentInterface $block, CacheableMetadata $cache): array {
    $view_id = 'sibling_nav';
    $display_id = 'lego_sibling_nav';
    $raw_arguments = '';

    if ($block->hasField('field_sibling_nav') && !$block->get('field_sibling_nav')->isEmpty()) {
      $item = $block->get('field_sibling_nav')->first();
      if ($item !== NULL) {
        $view_id = (string) ($item->get('target_id')->getValue() ?? 'sibling_nav');
        $display_id = (string) ($item->get('display_id')->getValue() ?? 'lego_sibling_nav');
        $raw_arguments = (string) ($item->get('arguments')->getValue() ?? '');
      }
    }

    $args = [];
    if ($raw_arguments !== '') {
      $replaced = trim($this->token->replace($raw_arguments, ['block_content' => $block], ['clear' => TRUE]));
      if ($replaced !== '') {
        $args = array_values(array_filter(explode('/', $replaced), static fn(string $v): bool => $v !== ''));
      }
    }

    if ($display_id === 'lego_sibling_nav' && $args === []
      && $block->hasField('field_parent_content')
      && !$block->get('field_parent_content')->isEmpty()) {
      $args = [(string) $block->get('field_parent_content')->target_id];
    }

    $view = Views::getView($view_id);
    if ($view === NULL || !$view->setDisplay($display_id)) {
      return [];
    }

    $view->preExecute($args);
    $view->execute();
    $cache->addCacheTags($view->getCacheTags());

    $items = [];
    foreach ($view->result as $row) {
      $entity = $row->_entity;
      if (!$entity instanceof NodeInterface) {
        continue;
      }
      $cache->addCacheableDependency($entity);
      $access = $entity->access('view', NULL, TRUE);
      $cache->addCacheableDependency($access);
      if (!$access->isAllowed() || !SiblingNavHelper::isParentPublished($entity)) {
        continue;
      }

      $generated = $entity->toUrl()->toString(TRUE);
      $cache->addCacheableDependency($generated);
      $items[] = [
        '#type' => 'component',
        '#component' => 'leap_lego_simple_nav:nav-link',
        '#props' => [
          'title' => (string) $entity->label(),
          'url' => $generated->getGeneratedUrl(),
        ],
      ];
    }

    return $items;
  }

}
