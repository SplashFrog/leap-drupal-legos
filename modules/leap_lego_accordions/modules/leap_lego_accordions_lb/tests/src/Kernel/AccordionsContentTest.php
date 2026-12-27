<?php

declare(strict_types=1);

namespace Drupal\Tests\leap_lego_accordions_lb\Kernel;

use Drupal\block_content\Entity\BlockContent;
use Drupal\block_content\Entity\BlockContentType;
use Drupal\Core\Render\BubbleableMetadata;
use Drupal\Core\Render\RenderContext;
use Drupal\Core\Render\RendererInterface;
use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\filter\Entity\FilterFormat;
use Drupal\KernelTests\KernelTestBase;
use Drupal\leap_lego_accordions_lb\Hook\LeapLegoAccordionsLbHooks;
use Drupal\paragraphs\Entity\Paragraph;
use Drupal\paragraphs\Entity\ParagraphsType;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\DomCrawler\Crawler;

/**
 * Tests Accordions Layout Builder block mapping, access, and text filtering.
 */
#[Group('leap_lego_accordions_lb')]
#[RunTestsInSeparateProcesses]
final class AccordionsContentTest extends KernelTestBase {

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
    'leap_lego_accordions',
    'leap_lego_accordions_lb',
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

    ParagraphsType::create(['id' => 'accordions', 'label' => 'Item'])->save();
    foreach (['field_title' => 'string', 'field_body' => 'text_long'] as $name => $type) {
      FieldStorageConfig::create(['field_name' => $name, 'entity_type' => 'paragraph', 'type' => $type])->save();
      FieldConfig::create(['field_name' => $name, 'entity_type' => 'paragraph', 'bundle' => 'accordions'])->save();
    }

    BlockContentType::create(['id' => 'accordions', 'label' => 'Accordions'])->save();
    foreach (['field_title' => 'string', 'body' => 'text_long'] as $name => $type) {
      FieldStorageConfig::create(['field_name' => $name, 'entity_type' => 'block_content', 'type' => $type])->save();
      FieldConfig::create(['field_name' => $name, 'entity_type' => 'block_content', 'bundle' => 'accordions'])->save();
    }
    FieldStorageConfig::create([
      'field_name' => 'field_accordions',
      'entity_type' => 'block_content',
      'type' => 'entity_reference_revisions',
      'settings' => ['target_type' => 'paragraph'],
      'cardinality' => -1,
    ])->save();
    FieldConfig::create(['field_name' => 'field_accordions', 'entity_type' => 'block_content', 'bundle' => 'accordions'])->save();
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
   * An item with no body still renders its title inside a details element.
   */
  public function testEmptyBody(): void {
    $html = $this->renderSingleItem(NULL);
    $crawler = new Crawler($html);

    $this->assertCount(1, $crawler->filter('details.leap-accordion__item'));
    $this->assertSame('Title', $crawler->filter('h2.leap-accordion__heading')->text());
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
    $published = Paragraph::create(['type' => 'accordions', 'field_title' => 'Shown']);
    $unpublished = Paragraph::create(['type' => 'accordions', 'field_title' => 'Hidden', 'status' => FALSE]);
    [$variables, $html, $metadata] = $this->preprocessAndRender([$published, $unpublished]);

    $this->assertCount(1, $variables['accordion']['#slots']['items']);
    $this->assertStringContainsString('Shown', $html);
    $this->assertStringNotContainsString('Hidden', $html);
    $this->assertContains('config:paragraphs.settings', $metadata->getCacheTags());
  }

  /**
   * Renders no wrapper when every item is unpublished, keeping access cache.
   */
  public function testAllUnpublishedItemsRenderNoWrapper(): void {
    $unpublished = Paragraph::create(['type' => 'accordions', 'field_title' => 'Hidden', 'status' => FALSE]);
    [, $html, $metadata] = $this->preprocessAndRender([$unpublished]);

    $this->assertSame('', trim($html));
    $this->assertContains('config:paragraphs.settings', $metadata->getCacheTags());
  }

  /**
   * A script tag in a paragraph title is escaped in component output.
   */
  public function testTitleScriptIsEscaped(): void {
    $item = Paragraph::create([
      'type' => 'accordions',
      'field_title' => 'Unsafe <script>alert(1)</script>',
    ]);
    [, $html] = $this->preprocessAndRender([$item]);

    $this->assertStringNotContainsString('<script>', $html);
    $this->assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt;', $html);
  }

  /**
   * Renders the same component output as using the accordion SDC directly.
   */
  public function testOutputMatchesDirectComponentRender(): void {
    $item = Paragraph::create([
      'type' => 'accordions',
      'field_title' => 'Same question',
      'field_body' => ['value' => '<p>Same answer.</p>', 'format' => 'restricted'],
    ]);
    [, $lb_html] = $this->preprocessAndRender([$item]);

    $direct_build = [
      '#type' => 'component',
      '#component' => 'leap_lego_accordions:accordion',
      '#props' => ['single' => TRUE],
      '#slots' => [
        'items' => [
          [
            '#type' => 'component',
            '#component' => 'leap_lego_accordions:accordion-item',
            '#props' => [
              'title' => 'Same question',
              'heading_level' => 'h2',
              'open' => FALSE,
              'body' => [
                '#type' => 'processed_text',
                '#text' => '<p>Same answer.</p>',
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
   * Maps block title and body variables alongside the accordion component.
   */
  public function testBlockTitleAndBodyAreExposed(): void {
    $item = Paragraph::create([
      'type' => 'accordions',
      'field_title' => 'Question',
      'field_body' => ['value' => '<p>Answer.</p>', 'format' => 'restricted'],
    ]);
    $block = BlockContent::create([
      'type' => 'accordions',
      'info' => 'FAQ Block',
      'field_title' => 'Questions I get a lot',
      'body' => ['value' => '<p>Short intro.</p>', 'format' => 'restricted'],
      'field_accordions' => [$item],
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
    $this->container->get(LeapLegoAccordionsLbHooks::class)->preprocessBlock($variables);

    $this->assertSame('Questions I get a lot', $variables['accordion_title']);
    $this->assertNotNull($variables['accordion_body']);

    // Rows drop one level below the block title.
    $item_build = $variables['accordion']['#slots']['items'][0];
    $this->assertSame('h3', $item_build['#props']['heading_level']);
  }

  /**
   * The recipe message shows only when the block type is missing.
   */
  public function testRecipeMessageIsForNewSitesOnly(): void {
    $this->container->get('module_handler')->loadInclude('leap_lego_accordions_lb', 'install');
    $messenger = $this->container->get('messenger');

    leap_lego_accordions_lb_install();
    $this->assertSame([], $messenger->all());

    BlockContentType::load('accordions')->delete();
    leap_lego_accordions_lb_install();
    $this->assertCount(1, $messenger->messagesByType('warning'));
  }

  /**
   * Builds a block with one item and returns the rendered accordion HTML.
   *
   * @param array|null $body
   *   The item's body field value, or NULL for no body.
   */
  private function renderSingleItem(?array $body): string {
    $item = Paragraph::create(['type' => 'accordions', 'field_title' => 'Title', 'field_body' => $body]);
    [, $html] = $this->preprocessAndRender([$item]);
    return $html;
  }

  /**
   * Runs preprocessBlock and renders the resulting accordion component.
   *
   * @param \Drupal\paragraphs\Entity\Paragraph[] $items
   *   The block's items, in order.
   *
   * @return array{0: array, 1: string, 2: \Drupal\Core\Render\BubbleableMetadata}
   *   The preprocessed variables, rendered HTML, and bubbled cache metadata.
   */
  private function preprocessAndRender(array $items): array {
    $block = BlockContent::create(['type' => 'accordions', 'info' => 'Block', 'field_accordions' => $items]);
    $block->save();

    $variables = ['content' => ['#block_content' => $block]];
    $hooks = $this->container->get(LeapLegoAccordionsLbHooks::class);
    $renderer = $this->container->get(RendererInterface::class);

    $context = new RenderContext();
    $html = (string) $renderer->executeInRenderContext($context, static function () use ($hooks, $renderer, &$variables): string {
      $hooks->preprocessBlock($variables);
      return (string) $renderer->render($variables['accordion']);
    });
    $metadata = $context->isEmpty() ? new BubbleableMetadata() : $context->pop();
    return [$variables, $html, $metadata];
  }

}
