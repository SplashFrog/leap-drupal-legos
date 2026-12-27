<?php

declare(strict_types=1);

namespace Drupal\Tests\leap_lego_tabs_lb\Kernel;

use Drupal\block_content\Entity\BlockContent;
use Drupal\block_content\Entity\BlockContentType;
use Drupal\Core\Render\BubbleableMetadata;
use Drupal\Core\Render\RenderContext;
use Drupal\Core\Render\RendererInterface;
use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\filter\Entity\FilterFormat;
use Drupal\KernelTests\KernelTestBase;
use Drupal\leap_lego_tabs_lb\Hook\LeapLegoTabsLbHooks;
use Drupal\paragraphs\Entity\Paragraph;
use Drupal\paragraphs\Entity\ParagraphsType;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\DomCrawler\Crawler;

/**
 * Tests Tabs Layout Builder block mapping, access, and text filtering.
 */
#[Group('leap_lego_tabs_lb')]
#[RunTestsInSeparateProcesses]
final class TabsContentTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'system',
    'user',
    'field',
    'filter',
    'text',
    'file',
    'block_content',
    'entity_reference_revisions',
    'paragraphs',
    'leap_lego_tabs',
    'leap_lego_tabs_lb',
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('user');
    $this->installEntitySchema('paragraph');
    $this->installEntitySchema('block_content');
    $this->installConfig(['system', 'field', 'filter', 'paragraphs']);

    FilterFormat::create([
      'format' => 'restricted',
      'name' => 'Restricted',
      'filters' => [
        'filter_html' => ['status' => TRUE, 'settings' => ['allowed_html' => '<p>']],
      ],
    ])->save();

    ParagraphsType::create(['id' => 'tabs', 'label' => 'Item'])->save();
    foreach (['field_title' => 'string', 'field_body' => 'text_long'] as $name => $type) {
      FieldStorageConfig::create(['field_name' => $name, 'entity_type' => 'paragraph', 'type' => $type])->save();
      FieldConfig::create(['field_name' => $name, 'entity_type' => 'paragraph', 'bundle' => 'tabs'])->save();
    }

    BlockContentType::create(['id' => 'tabs', 'label' => 'Tabs'])->save();
    foreach (['field_title' => 'string', 'body' => 'text_long'] as $name => $type) {
      FieldStorageConfig::create(['field_name' => $name, 'entity_type' => 'block_content', 'type' => $type])->save();
      FieldConfig::create(['field_name' => $name, 'entity_type' => 'block_content', 'bundle' => 'tabs'])->save();
    }
    FieldStorageConfig::create([
      'field_name' => 'field_tabs',
      'entity_type' => 'block_content',
      'type' => 'entity_reference_revisions',
      'settings' => ['target_type' => 'paragraph'],
      'cardinality' => -1,
    ])->save();
    FieldConfig::create(['field_name' => 'field_tabs', 'entity_type' => 'block_content', 'bundle' => 'tabs'])->save();
  }

  /**
   * Disallowed markup is stripped and allowed markup is preserved.
   */
  public function testBodyIsFiltered(): void {
    $html = $this->renderSingleItem(['value' => '<p>Hi</p><script>alert(1)</script>', 'format' => 'restricted']);

    $this->assertStringContainsString('<p>Hi</p>', $html);
    $this->assertStringNotContainsString('<script', $html);
  }

  /**
   * An item with no body still renders its title inside a panel section.
   */
  public function testEmptyBody(): void {
    $html = $this->renderSingleItem(NULL);
    $crawler = new Crawler($html);

    $this->assertCount(1, $crawler->filter('section.leap-tabs__panel'));
    $this->assertSame('Title', $crawler->filter('h2.leap-tabs__heading')->text());
  }

  /**
   * A body saved in a format that no longer exists renders nothing unsafe.
   */
  public function testMissingFormatFallsBack(): void {
    $html = $this->renderSingleItem(['value' => '<script>alert(1)</script>', 'format' => 'deleted_format']);

    $this->assertStringNotContainsString('<script', $html);
  }

  /**
   * An unpublished item is left out, and the result varies with its access.
   */
  public function testUnpublishedItemIsSkipped(): void {
    $published = Paragraph::create(['type' => 'tabs', 'field_title' => 'Shown']);
    $unpublished = Paragraph::create(['type' => 'tabs', 'field_title' => 'Hidden', 'status' => FALSE]);
    [$variables, $html, $metadata] = $this->preprocessAndRender([$published, $unpublished]);

    $this->assertCount(1, $variables['tabs']['#slots']['items']);
    $this->assertStringContainsString('Shown', $html);
    $this->assertStringNotContainsString('Hidden', $html);
    $this->assertContains('config:paragraphs.settings', $metadata->getCacheTags());
  }

  /**
   * Renders no wrapper when every item is unpublished, keeping access cache.
   */
  public function testAllUnpublishedItemsRenderNoWrapper(): void {
    $unpublished = Paragraph::create(['type' => 'tabs', 'field_title' => 'Hidden', 'status' => FALSE]);
    [, $html, $metadata] = $this->preprocessAndRender([$unpublished]);

    $this->assertSame('', trim($html));
    $this->assertContains('config:paragraphs.settings', $metadata->getCacheTags());
  }

  /**
   * A script tag in a paragraph title is escaped in component output.
   */
  public function testTitleScriptIsEscaped(): void {
    $item = Paragraph::create([
      'type' => 'tabs',
      'field_title' => 'Unsafe <script>alert(1)</script>',
    ]);
    [, $html] = $this->preprocessAndRender([$item]);

    $this->assertStringNotContainsString('<script>', $html);
    $this->assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt;', $html);
  }

  /**
   * Renders the same component output as using the tabs SDC directly.
   */
  public function testOutputMatchesDirectComponentRender(): void {
    $item = Paragraph::create([
      'type' => 'tabs',
      'field_title' => 'Desk',
      'field_body' => ['value' => '<p>Two PCs share one keyboard.</p>', 'format' => 'restricted'],
    ]);
    [, $lb_html] = $this->preprocessAndRender([$item]);

    $direct_build = [
      '#type' => 'component',
      '#component' => 'leap_lego_tabs:tabs',
      '#props' => ['label' => 'Tabs'],
      '#slots' => [
        'items' => [
          [
            '#type' => 'component',
            '#component' => 'leap_lego_tabs:tab-item',
            '#props' => [
              'title' => 'Desk',
              'heading_level' => 'h2',
              'body' => [
                '#type' => 'processed_text',
                '#text' => '<p>Two PCs share one keyboard.</p>',
                '#format' => 'restricted',
              ],
            ],
          ],
        ],
      ],
    ];
    $direct_html = (string) $this->container->get(RendererInterface::class)->renderInIsolation($direct_build);

    $this->assertSame($direct_html, $lb_html);
  }

  /**
   * Heading levels drop to h3 when the block prints a title or label.
   */
  public function testBlockTitleAndBodyAreExposed(): void {
    $item = Paragraph::create([
      'type' => 'tabs',
      'field_title' => 'Desk',
      'field_body' => ['value' => '<p>Body.</p>', 'format' => 'restricted'],
    ]);
    $block = BlockContent::create([
      'type' => 'tabs',
      'info' => 'Setup Tabs',
      'field_title' => 'Three spots, three setups',
      'body' => ['value' => '<p>Short intro.</p>', 'format' => 'restricted'],
      'field_tabs' => [$item],
    ]);
    $block->save();

    $variables = [
      'content' => [
        '#block_content' => $block,
        'body' => [
          '#type' => 'processed_text',
          '#text' => '<p>Short intro.</p>',
          '#format' => 'restricted',
        ],
      ],
    ];
    $this->container->get(LeapLegoTabsLbHooks::class)->preprocessBlock($variables);

    $this->assertSame('Three spots, three setups', $variables['tabs_title']);
    $this->assertNotNull($variables['tabs_body']);
    $this->assertSame('Three spots, three setups', $variables['tabs']['#props']['label']);
    $this->assertSame('h3', $variables['tabs']['#slots']['items'][0]['#props']['heading_level']);
  }

  /**
   * Builds a block with one item and returns the rendered tabs HTML.
   *
   * @param array|null $body
   *   The item's body field value, or NULL for no body.
   */
  private function renderSingleItem(?array $body): string {
    $item = Paragraph::create(['type' => 'tabs', 'field_title' => 'Title', 'field_body' => $body]);
    [, $html] = $this->preprocessAndRender([$item]);
    return $html;
  }

  /**
   * Runs preprocessBlock and renders the resulting tabs component.
   *
   * @param \Drupal\paragraphs\Entity\Paragraph[] $items
   *   The block's items, in order.
   *
   * @return array{0: array, 1: string, 2: \Drupal\Core\Render\BubbleableMetadata}
   *   The preprocessed variables, rendered HTML, and bubbled cache metadata.
   */
  private function preprocessAndRender(array $items): array {
    $block = BlockContent::create(['type' => 'tabs', 'info' => 'Block', 'field_tabs' => $items]);
    $block->save();

    $variables = ['content' => ['#block_content' => $block]];
    $hooks = $this->container->get(LeapLegoTabsLbHooks::class);
    $renderer = $this->container->get(RendererInterface::class);

    $context = new RenderContext();
    $html = (string) $renderer->executeInRenderContext($context, static function () use ($hooks, $renderer, &$variables): string {
      $hooks->preprocessBlock($variables);
      return (string) $renderer->render($variables['tabs']);
    });
    $metadata = $context->isEmpty() ? new BubbleableMetadata() : $context->pop();
    return [$variables, $html, $metadata];
  }

}
