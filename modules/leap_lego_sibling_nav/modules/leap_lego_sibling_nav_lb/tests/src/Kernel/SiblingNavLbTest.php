<?php

declare(strict_types=1);

namespace Drupal\Tests\leap_lego_sibling_nav_lb\Kernel;

use Drupal\block_content\Entity\BlockContent;
use Drupal\block_content\Entity\BlockContentType;
use Drupal\Core\Block\BlockManagerInterface;
use Drupal\Core\Render\BubbleableMetadata;
use Drupal\Core\Render\RenderContext;
use Drupal\Core\Render\RendererInterface;
use Drupal\Component\Serialization\Yaml;
use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\KernelTests\KernelTestBase;
use Drupal\leap_lego_sibling_nav_lb\Hook\LeapLegoSiblingNavLbHooks;
use Drupal\node\Entity\Node;
use Drupal\node\Entity\NodeType;
use Drupal\Tests\user\Traits\UserCreationTrait;
use Drupal\views\Entity\View;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Route;

/**
 * Tests the Sibling Nav Layout Builder block mapping, View hook, and parity.
 */
#[Group('leap_lego_sibling_nav_lb')]
#[RunTestsInSeparateProcesses]
final class SiblingNavLbTest extends KernelTestBase {

  use UserCreationTrait;

  /**
   * {@inheritdoc}
   */
  protected bool $usesSuperUserAccessPolicy = FALSE;

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'system',
    'user',
    'field',
    'filter',
    'text',
    'node',
    'block',
    'block_content',
    'path',
    'path_alias',
    'token',
    'pathauto',
    'views',
    'viewfield',
    'tagify',
    'leap_smartpaths',
    'leap_lego_simple_nav',
    'leap_lego_sibling_nav',
    'leap_lego_sibling_nav_lb',
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('user');
    $this->installEntitySchema('node');
    $this->installEntitySchema('block_content');
    $this->installEntitySchema('path_alias');
    $this->installSchema('node', ['node_access']);
    $this->installConfig(['system', 'field', 'filter', 'node', 'pathauto', 'leap_smartpaths']);

    NodeType::create(['type' => 'page', 'name' => 'Page'])->save();
    FieldStorageConfig::create([
      'field_name' => 'field_parent_content',
      'entity_type' => 'node',
      'type' => 'entity_reference',
      'settings' => ['target_type' => 'node'],
    ])->save();
    FieldConfig::create([
      'field_name' => 'field_parent_content',
      'entity_type' => 'node',
      'bundle' => 'page',
      'label' => 'Parent page',
    ])->save();
    FieldStorageConfig::create([
      'field_name' => 'moderation_state',
      'entity_type' => 'node',
      'type' => 'string',
    ])->save();
    FieldConfig::create([
      'field_name' => 'moderation_state',
      'entity_type' => 'node',
      'bundle' => 'page',
      'label' => 'Moderation state',
    ])->save();

    $view_path = dirname(__DIR__, 3) . '/recipes/leap_lego_sibling_nav/config/views.view.sibling_nav.yml';
    $view_data = Yaml::decode(file_get_contents($view_path));
    foreach (['lego_auto_nav', 'lego_sibling_nav'] as $display_id) {
      $view_data['display'][$display_id]['display_options']['allow'] = ['items_per_page' => FALSE];
    }
    View::create($view_data)->save();

    BlockContentType::create(['id' => 'sibling_nav', 'label' => 'Sibling Navigation'])->save();
    FieldStorageConfig::create([
      'field_name' => 'field_title',
      'entity_type' => 'block_content',
      'type' => 'string',
    ])->save();
    FieldConfig::create([
      'field_name' => 'field_title',
      'entity_type' => 'block_content',
      'bundle' => 'sibling_nav',
    ])->save();
    FieldStorageConfig::create([
      'field_name' => 'field_parent_content',
      'entity_type' => 'block_content',
      'type' => 'entity_reference',
      'settings' => ['target_type' => 'node'],
    ])->save();
    FieldConfig::create([
      'field_name' => 'field_parent_content',
      'entity_type' => 'block_content',
      'bundle' => 'sibling_nav',
    ])->save();
    FieldStorageConfig::create([
      'field_name' => 'field_sibling_nav',
      'entity_type' => 'block_content',
      'type' => 'viewfield',
    ])->save();
    FieldConfig::create([
      'field_name' => 'field_sibling_nav',
      'entity_type' => 'block_content',
      'bundle' => 'sibling_nav',
    ])->save();
  }

  /**
   * Renders published children via View and matches SiblingNavBlock output.
   */
  public function testSiblingNavBlockMatchesPluginOutput(): void {
    $this->setUpCurrentUser([], ['access content']);

    $parent = $this->createPage('Setup Guides');
    $this->createPage('Monitors', $parent);
    $this->createPage('Audio', $parent);
    $this->createPage('Unpublished draft', $parent, FALSE);

    $block = BlockContent::create([
      'type' => 'sibling_nav',
      'info' => 'Setup links',
      'field_title' => 'Setup pages',
      'field_parent_content' => ['target_id' => $parent->id()],
      'field_sibling_nav' => [
        'target_id' => 'sibling_nav',
        'display_id' => 'lego_sibling_nav',
        'arguments' => '[block_content:field_parent_content:target_id]',
      ],
    ]);
    $block->save();

    [, $lb_html, $metadata] = $this->preprocessAndRender($block);
    $crawler = new Crawler($lb_html);
    $titles = $crawler->filter('a.leap-nav-list__link')->each(static fn(Crawler $n): string => trim($n->text()));

    $this->assertSame(['Audio', 'Monitors'], $titles);
    $this->assertStringNotContainsString('Unpublished draft', $lb_html);
    $this->assertContains('route', $metadata->getCacheContexts());
    $this->assertContains('url.path', $metadata->getCacheContexts());

    $plugin = $this->container->get(BlockManagerInterface::class)->createInstance('leap_lego_sibling_nav', [
      'mode' => 'children',
      'parent_nid' => (int) $parent->id(),
      'nav_label' => 'Setup pages',
    ]);
    $plugin_build = $plugin->build();
    $plugin_html = (string) $this->container->get(RendererInterface::class)->renderInIsolation($plugin_build);

    $this->assertSame($plugin_html, $lb_html);
  }

  /**
   * Auto-nav resolves siblings from route and hides archived parents.
   */
  public function testAutoNavAndParentModerationRules(): void {
    $this->setUpCurrentUser([], ['access content']);

    $parent = $this->createPage('Guides');
    $child_a = $this->createPage('Alpha', $parent);
    $this->createPage('Beta', $parent);

    $request = Request::create('/node/' . $child_a->id());
    $request->attributes->set('_route', 'entity.node.canonical');
    $request->attributes->set('_route_object', new Route('/node/{node}'));
    $request->attributes->set('node', $child_a);
    $this->container->get('request_stack')->push($request);
    $this->container->get('current_route_match')->resetRouteMatch();

    try {
      $auto_block = BlockContent::create([
        'type' => 'sibling_nav',
        'info' => 'Auto nav',
        'field_title' => 'Related',
        'field_sibling_nav' => [
          'target_id' => 'sibling_nav',
          'display_id' => 'lego_auto_nav',
          'arguments' => '',
        ],
      ]);
      $auto_block->save();

      [, $auto_html] = $this->preprocessAndRender($auto_block);
      $crawler = new Crawler($auto_html);
      $titles = $crawler->filter('a.leap-nav-list__link')->each(static fn(Crawler $n): string => trim($n->text()));
      $this->assertSame(['Alpha', 'Beta'], $titles);

      // Archive the parent: children must no longer appear.
      $parent->set('moderation_state', 'archived')->save();
      [, $archived_html] = $this->preprocessAndRender($auto_block);
      $this->assertSame('', trim($archived_html));
    }
    finally {
      $this->container->get('request_stack')->pop();
      $this->container->get('current_route_match')->resetRouteMatch();
    }
  }

  /**
   * Creates a page node with optional parent and moderation state.
   */
  private function createPage(string $title, ?Node $parent = NULL, bool $published = TRUE, string $moderation = 'published'): Node {
    $values = [
      'type' => 'page',
      'title' => $title,
      'status' => $published ? 1 : 0,
      'moderation_state' => $moderation,
    ];
    if ($parent !== NULL) {
      $values['field_parent_content'] = ['target_id' => $parent->id()];
    }
    $node = Node::create($values);
    $node->save();
    return $node;
  }

  /**
   * Runs preprocessBlock and renders the resulting nav_list component.
   */
  private function preprocessAndRender(BlockContent $block): array {
    $variables = ['content' => ['#block_content' => $block]];
    $hooks = $this->container->get(LeapLegoSiblingNavLbHooks::class);
    $renderer = $this->container->get(RendererInterface::class);
    $context = new RenderContext();
    $html = (string) $renderer->executeInRenderContext($context, static function () use ($hooks, $renderer, &$variables): string {
      $hooks->preprocessBlock($variables);
      return (string) $renderer->render($variables['nav_list']);
    });
    $metadata = $context->isEmpty() ? new BubbleableMetadata() : $context->pop();
    return [$variables, $html, $metadata];
  }

}
