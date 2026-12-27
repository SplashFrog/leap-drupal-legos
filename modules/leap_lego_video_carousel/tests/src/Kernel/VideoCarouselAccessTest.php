<?php

declare(strict_types=1);

namespace Drupal\Tests\leap_lego_video_carousel\Kernel;

use Drupal\block_content\Entity\BlockContent;
use Drupal\block_content\Entity\BlockContentType;
use Drupal\Core\Render\BubbleableMetadata;
use Drupal\Core\Render\RenderContext;
use Drupal\Core\Render\RendererInterface;
use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\KernelTests\KernelTestBase;
use Drupal\leap_lego_video_carousel\Hook\LeapLegoVideoCarouselHooks;
use Drupal\media\Entity\Media;
use Drupal\media\MediaTypeInterface;
use Drupal\Tests\media\Traits\MediaTypeCreationTrait;
use Drupal\Tests\user\Traits\UserCreationTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests that the Video Carousel only renders media the viewer may see.
 */
#[Group('leap_lego_video_carousel')]
#[RunTestsInSeparateProcesses]
final class VideoCarouselAccessTest extends KernelTestBase {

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
    'leap_lego_carousel',
    'leap_lego_video_carousel',
  ];

  /**
   * The media type used for every test video.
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
    $this->installSchema('file', ['file_usage']);
    $this->installEntitySchema('block_content');
    $this->installConfig(['system', 'field', 'media']);

    $this->mediaType = $this->createMediaType('test');
    // Only the name is shown, so rendering needs no thumbnail files.
    $this->container->get('entity_display.repository')
      ->getViewDisplay('media', $this->mediaType->id())
      ->setComponent('name', ['type' => 'string'])
      ->removeComponent('thumbnail')
      ->save();
    BlockContentType::create(['id' => 'video_carousel', 'label' => 'Video carousel'])->save();
    FieldStorageConfig::create([
      'field_name' => 'field_videos',
      'entity_type' => 'block_content',
      'type' => 'entity_reference',
      'settings' => ['target_type' => 'media'],
      'cardinality' => -1,
    ])->save();
    FieldConfig::create([
      'field_name' => 'field_videos',
      'entity_type' => 'block_content',
      'bundle' => 'video_carousel',
    ])->save();
  }

  /**
   * Unpublished media is left out and the result varies by permissions.
   */
  public function testUnpublishedMediaIsSkipped(): void {
    $this->setUpCurrentUser([], ['view media']);
    [$variables, $html, $metadata] = $this->preprocess($this->createBlock([TRUE, FALSE]));

    $this->assertCount(1, $variables['carousel']['#slots']['slides']);
    $this->assertStringContainsString('Video 0', $html);
    $this->assertStringNotContainsString('Video 1', $html);
    $this->assertContains('user.permissions', $metadata->getCacheContexts());
  }

  /**
   * A carousel with only unpublished media gives an empty list.
   */
  public function testAllUnpublishedGivesEmptyList(): void {
    $this->setUpCurrentUser([], ['view media']);
    [$variables, $html] = $this->preprocess($this->createBlock([FALSE, FALSE]));

    $this->assertSame([], $variables['carousel']['#slots']);
    $this->assertSame('', trim($html));
  }

  /**
   * A viewer without "view media" sees no media, even published media.
   */
  public function testNoViewMediaPermissionHidesAll(): void {
    $this->setUpCurrentUser([], ['access content']);
    [$variables, $html] = $this->preprocess($this->createBlock([TRUE]));

    $this->assertSame([], $variables['carousel']['#slots']);
    $this->assertSame('', trim($html));
  }

  /**
   * Detailed block view mode maps to carousel_detailed media view mode.
   */
  public function testDetailedViewModeMapping(): void {
    $this->assertSame('carousel_detailed', LeapLegoVideoCarouselHooks::mediaViewMode('detailed'));
    $this->assertSame('carousel', LeapLegoVideoCarouselHooks::mediaViewMode('full'));
  }

  /**
   * Creates a Video Carousel block with one media item per status given.
   *
   * @param bool[] $statuses
   *   The published status of each media item, in order.
   */
  private function createBlock(array $statuses): BlockContent {
    $source_field = $this->mediaType->getSource()->getSourceFieldDefinition($this->mediaType)->getName();
    $videos = [];
    foreach ($statuses as $delta => $status) {
      $media = Media::create([
        'bundle' => $this->mediaType->id(),
        'name' => 'Video ' . $delta,
        $source_field => 'video-' . $delta,
        'status' => $status,
      ]);
      $media->save();
      $videos[] = $media;
    }
    $block = BlockContent::create([
      'type' => 'video_carousel',
      'info' => 'Carousel',
      'field_videos' => $videos,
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
    $hooks = $this->container->get(LeapLegoVideoCarouselHooks::class);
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
