<?php

declare(strict_types=1);

namespace Drupal\Tests\leap_lego_video_carousel\Kernel;

use Drupal\block_content\Entity\BlockContent;
use Drupal\block_content\Entity\BlockContentType;
use Drupal\KernelTests\KernelTestBase;
use Drupal\leap_lego_video_carousel\Hook\LeapLegoVideoCarouselHooks;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the update hook installing leap_lego_carousel on upgrading 2.x sites.
 */
#[Group('leap_lego_video_carousel')]
#[RunTestsInSeparateProcesses]
final class VideoCarouselUpdateHookTest extends KernelTestBase {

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
    'block_content',
    'leap_lego_video_carousel',
  ];

  /**
   * Installs leap_lego_carousel when upgrading from 2.x with it disabled.
   */
  public function testUpdateInstallsSharedCarouselModule(): void {
    $this->assertFalse($this->container->get('module_handler')->moduleExists('leap_lego_carousel'));
    $this->container->get('module_handler')->loadInclude('leap_lego_video_carousel', 'install');

    leap_lego_video_carousel_update_11001();

    $this->assertTrue($this->container->get('module_handler')->moduleExists('leap_lego_carousel'));
  }

  /**
   * A block does not crash the page before the database updates have run.
   */
  public function testBlockIsSkippedUntilUpdateRuns(): void {
    BlockContentType::create(['id' => 'video_carousel', 'label' => 'Carousel'])->save();
    $variables = ['content' => ['#block_content' => BlockContent::create(['type' => 'video_carousel'])]];

    $this->container->get(LeapLegoVideoCarouselHooks::class)->preprocessBlock($variables);

    $this->assertArrayNotHasKey('carousel', $variables);
  }

}
