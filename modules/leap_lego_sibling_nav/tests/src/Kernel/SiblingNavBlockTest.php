<?php

declare(strict_types=1);

namespace Drupal\Tests\leap_lego_sibling_nav\Kernel;

use Drupal\Core\Block\BlockManagerInterface;
use Drupal\Core\Block\BlockPluginInterface;
use Drupal\Core\Config\TypedConfigManagerInterface;
use Drupal\Core\Render\BubbleableMetadata;
use Drupal\Core\Render\RenderContext;
use Drupal\Core\Render\RendererInterface;
use Drupal\Core\Validation\Plugin\Validation\Constraint\FullyValidatableConstraint;
use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\KernelTests\KernelTestBase;
use Drupal\node\Entity\Node;
use Drupal\node\Entity\NodeType;
use Drupal\Tests\user\Traits\UserCreationTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Route;

/**
 * Tests the SiblingNavBlock plugin, schema, access, moderation, and preview.
 */
#[Group('leap_lego_sibling_nav')]
#[RunTestsInSeparateProcesses]
final class SiblingNavBlockTest extends KernelTestBase {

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
    'text',
    'node',
    'block',
    'path',
    'path_alias',
    'token',
    'pathauto',
    'views',
    'leap_smartpaths',
    'leap_lego_simple_nav',
    'leap_lego_sibling_nav',
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('user');
    $this->installEntitySchema('node');
    $this->installEntitySchema('path_alias');
    $this->installSchema('node', ['node_access']);
    $this->installConfig(['system', 'field', 'node', 'pathauto', 'leap_smartpaths']);

    NodeType::create(['type' => 'article', 'name' => 'Article'])->save();
    FieldStorageConfig::create([
      'field_name' => 'field_parent_content',
      'entity_type' => 'node',
      'type' => 'entity_reference',
      'settings' => ['target_type' => 'node'],
    ])->save();
    FieldConfig::create([
      'field_name' => 'field_parent_content',
      'entity_type' => 'node',
      'bundle' => 'article',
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
      'bundle' => 'article',
      'label' => 'Moderation state',
    ])->save();
  }

  /**
   * Settings schema opts into FullyValidatable and validates defaults.
   */
  public function testSettingsSchemaIsFullyValidatable(): void {
    $block = $this->createBlock();
    $this->assertSame('leap_lego_sibling_nav', $block->getPluginId());
    $typed_config = $this->container->get(TypedConfigManagerInterface::class);
    $definition = $block->getPluginDefinition();
    $data = $typed_config->createFromNameAndData('block.settings.leap_lego_sibling_nav', $block->defaultConfiguration() + [
      'id' => 'leap_lego_sibling_nav',
      'provider' => $definition['provider'] ?? 'leap_lego_sibling_nav',
      'label' => (string) $definition['admin_label'],
      'label_display' => '0',
    ]);

    $has_constraint = FALSE;
    foreach ($data->getConstraints() as $constraint) {
      if ($constraint instanceof FullyValidatableConstraint) {
        $has_constraint = TRUE;
        break;
      }
    }
    $this->assertTrue($has_constraint);
    $this->assertCount(0, $data->validate());

    $invalid = $typed_config->createFromNameAndData('block.settings.leap_lego_sibling_nav', [
      'id' => 'leap_lego_sibling_nav',
      'provider' => 'leap_lego_sibling_nav',
      'label' => 'Sibling Navigation',
      'label_display' => '0',
      'mode' => 'invalid_mode',
      'parent_nid' => NULL,
      'nav_label' => 'Section navigation',
    ]);
    $this->assertGreaterThan(0, $invalid->validate()->count());
  }

  /**
   * Siblings mode lists published siblings sorted by title and caches per page.
   */
  public function testSiblingsModeListsPublishedSiblingsSorted(): void {
    $this->setUpCurrentUser([], ['access content']);

    $parent = $this->createArticle('Guides');
    $child_b = $this->createArticle('Zorin setup', $parent);
    $this->createArticle('Audio routing', $parent);
    $this->createArticle('Draft notes', $parent, FALSE);

    $this->pushNodeRoute($child_b);
    try {
      $block = $this->createBlock(['mode' => 'siblings', 'nav_label' => 'Guide pages']);
      [$html, $metadata] = $this->renderBlock($block);
      $crawler = new Crawler($html);

      $this->assertCount(1, $crawler->filter('nav.leap-nav-list[aria-label="Guide pages"]'));
      $titles = $crawler->filter('a.leap-nav-list__link')->each(static fn(Crawler $n): string => trim($n->text()));
      $this->assertSame(['Audio routing', 'Zorin setup'], $titles);
      $this->assertStringNotContainsString('Draft notes', $html);
      $this->assertContains('route', $metadata->getCacheContexts());
      $this->assertContains('url.path', $metadata->getCacheContexts());
      $this->assertContains('node_list', $metadata->getCacheTags());
    }
    finally {
      $this->container->get('request_stack')->pop();
      $this->container->get('current_route_match')->resetRouteMatch();
    }
  }

  /**
   * Children mode lists published children of the configured parent page.
   */
  public function testChildrenModeListsChildrenOfPickedParent(): void {
    $this->setUpCurrentUser([], ['access content']);

    $parent = $this->createArticle('Hardware');
    $this->createArticle('Monitors', $parent);
    $this->createArticle('Audio', $parent);
    $this->createArticle('Unpublished gear', $parent, FALSE);

    $block = $this->createBlock([
      'mode' => 'children',
      'parent_nid' => (int) $parent->id(),
      'nav_label' => 'Hardware pages',
    ]);
    [$html] = $this->renderBlock($block);
    $crawler = new Crawler($html);

    $titles = $crawler->filter('a.leap-nav-list__link')->each(static fn(Crawler $n): string => trim($n->text()));
    $this->assertSame(['Audio', 'Monitors'], $titles);
    $this->assertStringNotContainsString('Unpublished gear', $html);
  }

  /**
   * Unpublished or archived parents never reveal their children.
   */
  public function testUnpublishedAndArchivedParentsHideChildren(): void {
    $this->setUpCurrentUser([], ['access content']);

    $unpublished_parent = $this->createArticle('Unpublished parent', NULL, FALSE);
    $this->createArticle('Secret child 1', $unpublished_parent);

    $archived_parent = $this->createArticle('Archived parent', NULL, TRUE, 'archived');
    $this->createArticle('Secret child 2', $archived_parent);

    [$html_unpub] = $this->renderBlock($this->createBlock([
      'mode' => 'children',
      'parent_nid' => (int) $unpublished_parent->id(),
    ]));
    $this->assertSame('', trim($html_unpub));

    [$html_archived] = $this->renderBlock($this->createBlock([
      'mode' => 'children',
      'parent_nid' => (int) $archived_parent->id(),
    ]));
    $this->assertSame('', trim($html_archived));
  }

  /**
   * Visitors see nothing when empty; Canvas preview shows a short note.
   */
  public function testPreviewShowsShortNoteWhenEmpty(): void {
    $this->setUpCurrentUser([], ['access content']);

    $block = $this->createBlock(['mode' => 'siblings']);
    [$visitor_html] = $this->renderBlock($block);
    $this->assertSame('', trim($visitor_html));

    $request = Request::create('/canvas/api/v0/layout/canvas_page/1');
    $request->attributes->set('_route', 'canvas.api.layout.get');
    $request->attributes->set('_route_object', new Route('/canvas/api/v0/layout/canvas_page/1'));
    $this->container->get('request_stack')->push($request);
    $this->container->get('current_route_match')->resetRouteMatch();

    try {
      [$preview_html] = $this->renderBlock($block);
      $crawler = new Crawler($preview_html);
      $this->assertCount(1, $crawler->filter('p.leap-sibling-nav__preview-note'));
    }
    finally {
      $this->container->get('request_stack')->pop();
      $this->container->get('current_route_match')->resetRouteMatch();
    }
  }

  /**
   * Creates a SiblingNavBlock instance.
   */
  private function createBlock(array $config = []): BlockPluginInterface {
    return $this->container->get(BlockManagerInterface::class)->createInstance('leap_lego_sibling_nav', $config);
  }

  /**
   * Creates an article node with optional parent and moderation state.
   */
  private function createArticle(string $title, ?Node $parent = NULL, bool $published = TRUE, string $moderation = 'published'): Node {
    $values = [
      'type' => 'article',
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
   * Pushes a node canonical route onto the request stack.
   */
  private function pushNodeRoute(Node $node): void {
    $request = Request::create('/node/' . $node->id());
    $request->attributes->set('_route', 'entity.node.canonical');
    $request->attributes->set('_route_object', new Route('/node/{node}'));
    $request->attributes->set('node', $node);
    $this->container->get('request_stack')->push($request);
    $this->container->get('current_route_match')->resetRouteMatch();
  }

  /**
   * Renders a block build array and captures its cache metadata.
   */
  private function renderBlock(BlockPluginInterface $block): array {
    $renderer = $this->container->get(RendererInterface::class);
    $context = new RenderContext();
    $html = (string) $renderer->executeInRenderContext($context, static function () use ($block, $renderer): string {
      $build = $block->build();
      return (string) $renderer->render($build);
    });
    $metadata = $context->isEmpty() ? new BubbleableMetadata() : $context->pop();
    return [$html, $metadata];
  }

}
