<?php

declare(strict_types=1);

namespace Drupal\leap_lego_sibling_nav\Plugin\Block;

use Drupal\Core\Block\Attribute\Block;
use Drupal\Core\Block\BlockBase;
use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Entity\EntityFieldManagerInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Extension\ModuleHandlerInterface;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Plugin\ContainerFactoryPluginInterface;
use Drupal\Core\Routing\RouteMatchInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\leap_lego_sibling_nav\SiblingNavHelper;
use Drupal\node\NodeInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Displays sibling or child navigation links using leap_lego_simple_nav.
 */
#[Block(
  id: 'leap_lego_sibling_nav',
  admin_label: new TranslatableMarkup('Sibling Navigation'),
  category: new TranslatableMarkup('Leap Legos'),
)]
final class SiblingNavBlock extends BlockBase implements ContainerFactoryPluginInterface {

  /**
   * Constructs a SiblingNavBlock plugin.
   */
  public function __construct(
    array $configuration,
    string $plugin_id,
    mixed $plugin_definition,
    protected EntityTypeManagerInterface $entityTypeManager,
    protected EntityFieldManagerInterface $entityFieldManager,
    protected RouteMatchInterface $routeMatch,
    protected ModuleHandlerInterface $moduleHandler,
  ) {
    parent::__construct($configuration, $plugin_id, $plugin_definition);
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition): self {
    return new self(
      $configuration,
      $plugin_id,
      $plugin_definition,
      $container->get('entity_type.manager'),
      $container->get('entity_field.manager'),
      $container->get('current_route_match'),
      $container->get('module_handler'),
    );
  }

  /**
   * {@inheritdoc}
   */
  public function defaultConfiguration(): array {
    return [
      'mode' => 'siblings',
      'parent_nid' => NULL,
      'nav_label' => 'Section navigation',
    ] + parent::defaultConfiguration();
  }

  /**
   * {@inheritdoc}
   */
  public function blockForm($form, FormStateInterface $form_state): array {
    $form = parent::blockForm($form, $form_state);

    $form['mode'] = [
      '#type' => 'radios',
      '#title' => $this->t('Pages to list'),
      '#options' => [
        'siblings' => $this->t('Siblings of the current page'),
        'children' => $this->t('Children of a specific page'),
      ],
      '#default_value' => $this->configuration['mode'] ?? 'siblings',
      '#required' => TRUE,
    ];

    $parent_node = NULL;
    $parent_nid = $this->configuration['parent_nid'] ?? NULL;
    if (is_int($parent_nid) && $parent_nid > 0) {
      $loaded = $this->entityTypeManager->getStorage('node')->load($parent_nid);
      if ($loaded instanceof NodeInterface) {
        $parent_node = $loaded;
      }
    }

    $form['parent_nid'] = [
      '#type' => 'entity_autocomplete',
      '#title' => $this->t('Parent page'),
      '#description' => $this->t('Required when listing children of a specific page.'),
      '#target_type' => 'node',
      '#default_value' => $parent_node,
      '#states' => [
        'visible' => [
          ':input[name="settings[mode]"]' => ['value' => 'children'],
        ],
      ],
    ];

    $form['nav_label'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Accessible navigation label'),
      '#description' => $this->t('Names the navigation landmark for screen readers.'),
      '#default_value' => $this->configuration['nav_label'] ?? 'Section navigation',
      '#required' => TRUE,
    ];

    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function blockSubmit($form, FormStateInterface $form_state): void {
    parent::blockSubmit($form, $form_state);
    $mode = (string) $form_state->getValue('mode');
    $this->configuration['mode'] = in_array($mode, ['siblings', 'children'], TRUE) ? $mode : 'siblings';
    $raw_nid = $form_state->getValue('parent_nid');
    $nid = is_numeric($raw_nid) ? (int) $raw_nid : 0;
    $this->configuration['parent_nid'] = $nid > 0 ? $nid : NULL;
    $label = trim((string) $form_state->getValue('nav_label'));
    $this->configuration['nav_label'] = $label !== '' ? $label : 'Section navigation';
  }

  /**
   * {@inheritdoc}
   */
  public function build(): array {
    $cache = new CacheableMetadata();
    $cache->addCacheContexts(['route', 'url.path', 'user.node_grants:view', 'user.permissions']);
    $cache->addCacheTags(['node_list']);

    if (!$this->moduleHandler->moduleExists('leap_lego_simple_nav')) {
      $build = [];
      $cache->applyTo($build);
      return $build;
    }

    $parent_id = $this->resolveParentId($cache);
    $items = $parent_id !== NULL ? $this->buildChildLinks($parent_id, $cache) : [];

    if ($items === []) {
      $build = [];
      if ($this->isEditorPreview()) {
        $build['preview_note'] = [
          '#type' => 'html_tag',
          '#tag' => 'p',
          '#attributes' => ['class' => ['leap-sibling-nav__preview-note']],
          'text' => [
            '#plain_text' => (string) $this->t('Sibling navigation shows links here when this page has a published parent or a published parent page is selected.'),
          ],
        ];
      }
      $cache->applyTo($build);
      return $build;
    }

    $nav_label = trim((string) ($this->configuration['nav_label'] ?? ''));
    if ($nav_label === '') {
      $nav_label = (string) $this->t('Section navigation');
    }

    $build = [
      '#type' => 'component',
      '#component' => 'leap_lego_simple_nav:nav-list',
      '#props' => [
        'label' => $nav_label,
      ],
      '#slots' => [
        'items' => $items,
      ],
    ];
    $cache->applyTo($build);
    return $build;
  }

  /**
   * Determines the parent node ID for the configured mode.
   */
  private function resolveParentId(CacheableMetadata $cache): ?int {
    $mode = (string) ($this->configuration['mode'] ?? 'siblings');
    if ($mode === 'children') {
      $parent_nid = $this->configuration['parent_nid'] ?? NULL;
      return is_int($parent_nid) && $parent_nid > 0 ? $parent_nid : NULL;
    }

    $current_node = $this->routeMatch->getParameter('node');
    if (!$current_node instanceof NodeInterface) {
      return NULL;
    }
    $cache->addCacheableDependency($current_node);

    if (!$current_node->hasField('field_parent_content') || $current_node->get('field_parent_content')->isEmpty()) {
      return NULL;
    }

    $target_id = (int) $current_node->get('field_parent_content')->target_id;
    return $target_id > 0 ? $target_id : NULL;
  }

  /**
   * Builds nav-link components for all visible published children of a parent.
   */
  private function buildChildLinks(int $parent_id, CacheableMetadata $cache): array {
    $node_storage = $this->entityTypeManager->getStorage('node');
    $parent = $node_storage->load($parent_id);
    if (!$parent instanceof NodeInterface) {
      return [];
    }

    $cache->addCacheableDependency($parent);
    if (!SiblingNavHelper::isParentPublished($parent)) {
      return [];
    }

    $parent_access = $parent->access('view', NULL, TRUE);
    $cache->addCacheableDependency($parent_access);
    if (!$parent_access->isAllowed()) {
      return [];
    }

    $field_storages = $this->entityFieldManager->getFieldStorageDefinitions('node');
    if (!isset($field_storages['field_parent_content'])) {
      return [];
    }

    $nids = $node_storage->getQuery()
      ->accessCheck(TRUE)
      ->condition('status', 1)
      ->condition('field_parent_content', $parent->id())
      ->sort('title', 'ASC')
      ->execute();

    if ($nids === []) {
      return [];
    }

    $items = [];
    foreach ($node_storage->loadMultiple($nids) as $child) {
      $cache->addCacheableDependency($child);
      $access = $child->access('view', NULL, TRUE);
      $cache->addCacheableDependency($access);
      if (!$access->isAllowed() || !SiblingNavHelper::isParentPublished($child)) {
        continue;
      }

      $generated = $child->toUrl()->toString(TRUE);
      $cache->addCacheableDependency($generated);
      $items[] = [
        '#type' => 'component',
        '#component' => 'leap_lego_simple_nav:nav-link',
        '#props' => [
          'title' => (string) $child->label(),
          'url' => $generated->getGeneratedUrl(),
        ],
      ];
    }

    return $items;
  }

  /**
   * Checks whether this block is rendering inside Canvas or Layout Builder.
   */
  private function isEditorPreview(): bool {
    if ($this->inPreview) {
      return TRUE;
    }
    $route_name = (string) $this->routeMatch->getRouteName();
    return str_starts_with($route_name, 'canvas.api.layout.')
      || str_starts_with($route_name, 'layout_builder.');
  }

}
