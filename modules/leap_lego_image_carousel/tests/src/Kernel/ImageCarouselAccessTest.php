<?php

declare(strict_types=1);

namespace Drupal\Tests\leap_lego_image_carousel\Kernel;

use Drupal\block_content\Entity\BlockContent;
use Drupal\block_content\Entity\BlockContentType;
use Drupal\Core\Render\BubbleableMetadata;
use Drupal\Core\Render\RenderContext;
use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\KernelTests\KernelTestBase;
use Drupal\media\Entity\Media;
use Drupal\media\MediaTypeInterface;
use Drupal\paragraphs\Entity\Paragraph;
use Drupal\paragraphs\Entity\ParagraphsType;
use Drupal\Tests\media\Traits\MediaTypeCreationTrait;
use Drupal\Tests\user\Traits\UserCreationTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests that the Image Carousel only renders images the viewer may see.
 */
#[Group('leap_lego_image_carousel')]
#[RunTestsInSeparateProcesses]
final class ImageCarouselAccessTest extends KernelTestBase {

  use MediaTypeCreationTrait;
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
    'file',
    'image',
    'text',
    'media',
    'media_test_source',
    'block_content',
    'entity_reference_revisions',
    'paragraphs',
    'leap_lego_image_carousel',
  ];

  /**
   * The media type used for every test image.
   */
  private MediaTypeInterface $mediaType;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('user');
    $this->installEntitySchema('file');
    $this->installEntitySchema('media');
    $this->installEntitySchema('paragraph');
    $this->installEntitySchema('block_content');
    $this->installSchema('file', ['file_usage']);
    $this->installConfig(['system', 'field', 'media', 'paragraphs']);

    $this->mediaType = $this->createMediaType('test');
    // Only the name is shown, so rendering needs no thumbnail files.
    $this->container->get('entity_display.repository')
      ->getViewDisplay('media', $this->mediaType->id())
      ->setComponent('name', ['type' => 'string'])
      ->removeComponent('thumbnail')
      ->save();

    ParagraphsType::create(['id' => 'images_carousel', 'label' => 'Slide'])->save();
    FieldStorageConfig::create([
      'field_name' => 'field_image',
      'entity_type' => 'paragraph',
      'type' => 'entity_reference',
      'settings' => ['target_type' => 'media'],
    ])->save();
    FieldConfig::create([
      'field_name' => 'field_image',
      'entity_type' => 'paragraph',
      'bundle' => 'images_carousel',
    ])->save();

    BlockContentType::create(['id' => 'image_carousel', 'label' => 'Image carousel'])->save();
    FieldStorageConfig::create([
      'field_name' => 'field_carousel_images',
      'entity_type' => 'block_content',
      'type' => 'entity_reference_revisions',
      'settings' => ['target_type' => 'paragraph'],
      'cardinality' => -1,
    ])->save();
    FieldConfig::create([
      'field_name' => 'field_carousel_images',
      'entity_type' => 'block_content',
      'bundle' => 'image_carousel',
    ])->save();
  }

  /**
   * A slide keeps its place, but an unpublished image is not rendered.
   */
  public function testUnpublishedImageRendersEmpty(): void {
    $this->setUpCurrentUser([], ['view media']);
    [$variables, $metadata] = $this->preprocess($this->createBlock([TRUE, FALSE]));

    $items = $variables['carousel_items'];
    $this->assertCount(2, $items);
    $this->assertNotSame('', (string) $items[0]['media']);
    $this->assertSame('', (string) $items[1]['media']);
    $this->assertContains('user.permissions', $metadata->getCacheContexts());
  }

  /**
   * An unpublished slide is left out entirely.
   */
  public function testUnpublishedSlideIsSkipped(): void {
    $this->setUpCurrentUser([], ['view media']);
    $block = BlockContent::create([
      'type' => 'image_carousel',
      'info' => 'Carousel',
      'field_carousel_images' => [
        Paragraph::create(['type' => 'images_carousel']),
        Paragraph::create(['type' => 'images_carousel', 'status' => FALSE]),
      ],
    ]);
    $block->save();
    [$variables, $metadata] = $this->preprocess($block);

    $this->assertCount(1, $variables['carousel_items']);
    $this->assertContains('config:paragraphs.settings', $metadata->getCacheTags());
  }

  /**
   * Creates an Image Carousel block with one slide per image status given.
   *
   * @param bool[] $statuses
   *   The published status of each slide's image, in order.
   */
  private function createBlock(array $statuses): BlockContent {
    $source_field = $this->mediaType->getSource()->getSourceFieldDefinition($this->mediaType)->getName();
    $slides = [];
    foreach ($statuses as $delta => $status) {
      $media = Media::create([
        'bundle' => $this->mediaType->id(),
        'name' => 'Image ' . $delta,
        $source_field => 'image-' . $delta,
        'status' => $status,
      ]);
      $media->save();
      $slides[] = Paragraph::create(['type' => 'images_carousel', 'field_image' => $media]);
    }
    $block = BlockContent::create([
      'type' => 'image_carousel',
      'info' => 'Carousel',
      'field_carousel_images' => $slides,
    ]);
    $block->save();
    return $block;
  }

  /**
   * Runs the block preprocess and returns its variables and bubbled metadata.
   *
   * @return array{0: array, 1: \Drupal\Core\Render\BubbleableMetadata}
   *   The preprocessed variables and the cache metadata they bubbled.
   */
  private function preprocess(BlockContent $block): array {
    $variables = ['content' => ['#block_content' => $block, '#view_mode' => 'default']];
    $context = new RenderContext();
    $this->container->get('renderer')->executeInRenderContext($context, static function () use (&$variables): void {
      leap_lego_image_carousel_preprocess_block($variables);
    });
    $metadata = $context->isEmpty() ? new BubbleableMetadata() : $context->pop();
    return [$variables, $metadata];
  }

}
