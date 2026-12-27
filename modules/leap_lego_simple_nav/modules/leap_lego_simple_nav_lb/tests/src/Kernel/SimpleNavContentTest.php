<?php

declare(strict_types=1);

namespace Drupal\Tests\leap_lego_simple_nav_lb\Kernel;

use Drupal\block_content\Entity\BlockContent;
use Drupal\block_content\Entity\BlockContentType;
use Drupal\Core\Field\FieldStorageDefinitionInterface;
use Drupal\Core\Render\BubbleableMetadata;
use Drupal\Core\Render\RenderContext;
use Drupal\Core\Render\RendererInterface;
use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\filter\Entity\FilterFormat;
use Drupal\KernelTests\KernelTestBase;
use Drupal\leap_lego_simple_nav_lb\Hook\LeapLegoSimpleNavLbHooks;
use Drupal\Tests\user\Traits\UserCreationTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\DomCrawler\Crawler;

/**
 * Tests Simple Nav Layout Builder mapping, link access, and parity.
 */
#[Group('leap_lego_simple_nav_lb')]
#[RunTestsInSeparateProcesses]
final class SimpleNavContentTest extends KernelTestBase {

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
    'link',
    'linkit',
    'link_attributes',
    'linkit_attributes',
    'block_content',
    'leap_lego_simple_nav',
    'leap_lego_simple_nav_lb',
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('user');
    $this->installEntitySchema('block_content');
    $this->installConfig(['system', 'field', 'filter']);

    FilterFormat::create([
      'format' => 'restricted',
      'name' => 'Restricted',
      'filters' => [
        'filter_html' => ['status' => TRUE, 'settings' => ['allowed_html' => '<p><a>']],
      ],
    ])->save();

    BlockContentType::create(['id' => 'simple_nav', 'label' => 'Simple Navigation'])->save();
    FieldStorageConfig::create([
      'field_name' => 'field_title',
      'entity_type' => 'block_content',
      'type' => 'string',
    ])->save();
    FieldConfig::create([
      'field_name' => 'field_title',
      'entity_type' => 'block_content',
      'bundle' => 'simple_nav',
    ])->save();
    FieldStorageConfig::create([
      'field_name' => 'body',
      'entity_type' => 'block_content',
      'type' => 'text_long',
    ])->save();
    FieldConfig::create([
      'field_name' => 'body',
      'entity_type' => 'block_content',
      'bundle' => 'simple_nav',
    ])->save();
    FieldStorageConfig::create([
      'field_name' => 'field_simple_nav_links',
      'entity_type' => 'block_content',
      'type' => 'link',
      'cardinality' => FieldStorageDefinitionInterface::CARDINALITY_UNLIMITED,
    ])->save();
    FieldConfig::create([
      'field_name' => 'field_simple_nav_links',
      'entity_type' => 'block_content',
      'bundle' => 'simple_nav',
    ])->save();
  }

  /**
   * Filters denied routed links, preserves cache metadata, and maps title/body.
   */
  public function testLinkAccessFilteringAndTitleBody(): void {
    $this->setUpCurrentUser([], ['access content']);

    $block = BlockContent::create([
      'type' => 'simple_nav',
      'info' => 'Section links',
      'field_title' => 'About section',
      'body' => ['value' => '<p>Quick jumps.</p><script>bad()</script>', 'format' => 'restricted'],
      'field_simple_nav_links' => [
        ['uri' => 'https://example.com/about', 'title' => 'About'],
        // Restricted admin route should be filtered out for this user.
        ['uri' => 'internal:/admin', 'title' => 'Admin only'],
      ],
    ]);
    $block->save();

    [$variables, $html, $metadata] = $this->preprocessAndRender($block);
    $crawler = new Crawler($html);

    $this->assertSame('About section', $variables['nav_title']);
    $this->assertNotNull($variables['nav_body']);
    $this->assertCount(1, $crawler->filter('nav.leap-nav-list[aria-label="About section"]'));
    $this->assertCount(1, $crawler->filter('a.leap-nav-list__link'));
    $this->assertStringContainsString('About', $html);
    $this->assertStringNotContainsString('Admin only', $html);
    $this->assertContains('user.permissions', $metadata->getCacheContexts());
    $this->assertContains('url.path', $metadata->getCacheContexts());
  }

  /**
   * Empty links render no nav wrapper.
   */
  public function testEmptyLinksRenderNoWrapper(): void {
    $block = BlockContent::create([
      'type' => 'simple_nav',
      'info' => 'Empty nav',
      'field_title' => 'Empty',
    ]);
    $block->save();

    [, $html] = $this->preprocessAndRender($block);
    $this->assertSame('', trim($html));
  }

  /**
   * Matches direct nav-list and nav-link component output.
   */
  public function testOutputMatchesDirectComponentRender(): void {
    $block = BlockContent::create([
      'type' => 'simple_nav',
      'info' => 'Docs nav',
      'field_title' => 'Guides',
      'field_simple_nav_links' => [
        ['uri' => 'https://example.com/one', 'title' => 'One'],
        ['uri' => 'https://example.com/two', 'title' => 'Two'],
      ],
    ]);
    $block->save();

    [, $lb_html] = $this->preprocessAndRender($block);

    $direct = [
      '#type' => 'component',
      '#component' => 'leap_lego_simple_nav:nav-list',
      '#props' => ['label' => 'Guides'],
      '#slots' => [
        'items' => [
          [
            '#type' => 'component',
            '#component' => 'leap_lego_simple_nav:nav-link',
            '#props' => ['title' => 'One', 'url' => 'https://example.com/one'],
          ],
          [
            '#type' => 'component',
            '#component' => 'leap_lego_simple_nav:nav-link',
            '#props' => ['title' => 'Two', 'url' => 'https://example.com/two'],
          ],
        ],
      ],
    ];
    $direct_html = (string) $this->container->get(RendererInterface::class)->renderInIsolation($direct);

    $this->assertSame($direct_html, $lb_html);
  }

  /**
   * Runs preprocessBlock and renders the resulting nav_list component.
   */
  private function preprocessAndRender(BlockContent $block, string $label = ''): array {
    $variables = ['content' => ['#block_content' => $block]];
    if ($label !== '') {
      $variables['label'] = $label;
    }
    $hooks = $this->container->get(LeapLegoSimpleNavLbHooks::class);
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
