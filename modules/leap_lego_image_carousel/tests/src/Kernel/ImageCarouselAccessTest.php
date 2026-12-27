<?php

declare(strict_types=1);

namespace Drupal\Tests\leap_lego_image_carousel\Kernel;

use Drupal\block_content\Entity\BlockContent;
use Drupal\block_content\Entity\BlockContentType;
use Drupal\Core\Render\BubbleableMetadata;
use Drupal\Core\Render\RenderContext;
use Drupal\Core\Render\RendererInterface;
use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\KernelTests\KernelTestBase;
use Drupal\leap_lego_image_carousel\Hook\LeapLegoImageCarouselHooks;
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
    'link',
    'text',
    'media',
    'media_test_source',
    'block_content',
    'entity_reference_revisions',
    'paragraphs',
    'leap_lego_carousel',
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
    FieldStorageConfig::create([
      'field_name' => 'field_title',
      'entity_type' => 'paragraph',
      'type' => 'string',
    ])->save();
    FieldConfig::create([
      'field_name' => 'field_title',
      'entity_type' => 'paragraph',
      'bundle' => 'images_carousel',
    ])->save();
    FieldStorageConfig::create([
      'field_name' => 'field_link',
      'entity_type' => 'paragraph',
      'type' => 'link',
    ])->save();
    FieldConfig::create([
      'field_name' => 'field_link',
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
    [$variables, $html, $metadata] = $this->preprocess($this->createBlock([TRUE, FALSE]));

    $slides = $variables['carousel']['#slots']['slides'];
    $this->assertCount(2, $slides);
    $this->assertArrayHasKey('media', $slides[0]['#slots']['content']);
    $this->assertArrayNotHasKey('content', $slides[1]['#slots']);
    $this->assertStringContainsString('Image 0', $html);
    $this->assertStringNotContainsString('Image 1', $html);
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
        Paragraph::create(['type' => 'images_carousel', 'field_title' => 'Visible slide']),
        Paragraph::create(['type' => 'images_carousel', 'field_title' => 'Hidden slide', 'status' => FALSE]),
      ],
    ]);
    $block->save();
    [$variables, $html, $metadata] = $this->preprocess($block);

    $this->assertCount(1, $variables['carousel']['#slots']['slides']);
    $this->assertStringContainsString('Visible slide', $html);
    $this->assertStringNotContainsString('Hidden slide', $html);
    $this->assertContains('config:paragraphs.settings', $metadata->getCacheTags());
  }

  /**
   * Slide title and link render inside the shared carousel-slide component.
   */
  public function testSlideTitleAndLinkRender(): void {
    $this->setUpCurrentUser([], ['view media']);
    $block = BlockContent::create([
      'type' => 'image_carousel',
      'info' => 'Carousel',
      'field_carousel_images' => [
        Paragraph::create([
          'type' => 'images_carousel',
          'field_title' => 'Slide heading <b>& more',
          'field_link' => ['uri' => 'https://example.com', 'title' => 'Read post'],
        ]),
      ],
    ]);
    $block->save();
    [, $html] = $this->preprocess($block);

    $this->assertStringContainsString('Slide heading &lt;b&gt;&amp; more', $html);
    $this->assertStringContainsString('https://example.com', $html);
    $this->assertStringContainsString('Read post', $html);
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
   * Runs the block preprocess and renders the carousel component.
   *
   * @return array{0: array, 1: string, 2: \Drupal\Core\Render\BubbleableMetadata}
   *   The preprocessed variables, rendered HTML, and bubbled cache metadata.
   */
  private function preprocess(BlockContent $block): array {
    $variables = ['content' => ['#block_content' => $block, '#view_mode' => 'default']];
    $hooks = $this->container->get(LeapLegoImageCarouselHooks::class);
    $renderer = $this->container->get(RendererInterface::class);
    $context = new RenderContext();
    $html = (string) $renderer->executeInRenderContext($context, static function () use ($hooks, $renderer, &$variables): string {
      $hooks->preprocessBlock($variables);
      return (string) $renderer->render($variables['carousel']);
    });
    $metadata = $context->isEmpty() ? new BubbleableMetadata() : $context->pop();
    return [$variables, $html, $metadata];
  }

}
