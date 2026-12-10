<?php

declare(strict_types=1);

namespace Drupal\Tests\leap_lego_accordions\Kernel;

use Drupal\block_content\Entity\BlockContent;
use Drupal\block_content\Entity\BlockContentType;
use Drupal\Component\Render\MarkupInterface;
use Drupal\Core\Render\BubbleableMetadata;
use Drupal\Core\Render\RenderContext;
use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\filter\Entity\FilterFormat;
use Drupal\KernelTests\KernelTestBase;
use Drupal\paragraphs\Entity\Paragraph;
use Drupal\paragraphs\Entity\ParagraphsType;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests that Accordions item content is filtered by its text format.
 */
#[Group('leap_lego_accordions')]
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
   * Disallowed markup is stripped and the result is safe markup.
   */
  public function testBodyIsFiltered(): void {
    $content = $this->renderItemContent(['value' => '<p>Hi</p><script>alert(1)</script>', 'format' => 'restricted']);

    $this->assertInstanceOf(MarkupInterface::class, $content);
    $this->assertStringContainsString('<p>Hi</p>', (string) $content);
    $this->assertStringNotContainsString('<script', (string) $content);
  }

  /**
   * An item with no body is still listed, with empty content.
   */
  public function testEmptyBody(): void {
    $this->assertSame('', (string) $this->renderItemContent(NULL));
  }

  /**
   * A body saved in a format that no longer exists renders nothing unsafe.
   */
  public function testMissingFormatFallsBack(): void {
    $content = $this->renderItemContent(['value' => '<script>alert(1)</script>', 'format' => 'deleted_format']);

    $this->assertStringNotContainsString('<script', (string) $content);
  }

  /**
   * An unpublished item is left out, and the result varies with its access.
   */
  public function testUnpublishedItemIsSkipped(): void {
    $published = Paragraph::create(['type' => 'accordions', 'field_title' => 'Shown']);
    $unpublished = Paragraph::create(['type' => 'accordions', 'field_title' => 'Hidden', 'status' => FALSE]);
    [$variables, $metadata] = $this->preprocess([$published, $unpublished]);

    $this->assertCount(1, $variables['accordion_items']);
    $this->assertSame('Shown', $variables['accordion_items'][0]['title']);
    $this->assertContains('config:paragraphs.settings', $metadata->getCacheTags());
  }

  /**
   * Builds a block with one item and returns that item's preprocessed content.
   *
   * @param array|null $body
   *   The item's body field value, or NULL for no body.
   */
  private function renderItemContent(?array $body): mixed {
    $item = Paragraph::create(['type' => 'accordions', 'field_title' => 'Title', 'field_body' => $body]);
    [$variables] = $this->preprocess([$item]);
    $this->assertCount(1, $variables['accordion_items']);
    return $variables['accordion_items'][0]['content'];
  }

  /**
   * Runs the block preprocess for a block holding the given items.
   *
   * @param \Drupal\paragraphs\Entity\Paragraph[] $items
   *   The block's items, in order.
   *
   * @return array{0: array, 1: \Drupal\Core\Render\BubbleableMetadata}
   *   The preprocessed variables and the cache metadata they bubbled.
   */
  private function preprocess(array $items): array {
    $block = BlockContent::create(['type' => 'accordions', 'info' => 'Block', 'field_accordions' => $items]);
    $block->save();

    $variables = ['content' => ['#block_content' => $block]];
    $context = new RenderContext();
    $this->container->get('renderer')->executeInRenderContext($context, static function () use (&$variables): void {
      leap_lego_accordions_preprocess_block($variables);
    });
    $metadata = $context->isEmpty() ? new BubbleableMetadata() : $context->pop();
    return [$variables, $metadata];
  }

}
