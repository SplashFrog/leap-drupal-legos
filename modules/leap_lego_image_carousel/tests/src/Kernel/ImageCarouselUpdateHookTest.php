<?php

declare(strict_types=1);

namespace Drupal\Tests\leap_lego_image_carousel\Kernel;

use Drupal\block_content\Entity\BlockContent;
use Drupal\block_content\Entity\BlockContentType;
use Drupal\KernelTests\KernelTestBase;
use Drupal\leap_lego_image_carousel\Hook\LeapLegoImageCarouselHooks;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the update hook installing leap_lego_carousel on upgrading 2.x sites.
 */
#[Group('leap_lego_image_carousel')]
#[RunTestsInSeparateProcesses]
final class ImageCarouselUpdateHookTest extends KernelTestBase {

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
    'block_content',
    'entity_reference_revisions',
    'paragraphs',
    'leap_lego_image_carousel',
  ];

  /**
   * Installs leap_lego_carousel when upgrading from 2.x with it disabled.
   */
  public function testUpdateInstallsSharedCarouselModule(): void {
    $this->assertFalse($this->container->get('module_handler')->moduleExists('leap_lego_carousel'));
    $this->container->get('module_handler')->loadInclude('leap_lego_image_carousel', 'install');

    leap_lego_image_carousel_update_11001();

    $this->assertTrue($this->container->get('module_handler')->moduleExists('leap_lego_carousel'));
  }

  /**
   * A block does not crash the page before the database updates have run.
   */
  public function testBlockIsSkippedUntilUpdateRuns(): void {
    BlockContentType::create(['id' => 'image_carousel', 'label' => 'Carousel'])->save();
    $variables = ['content' => ['#block_content' => BlockContent::create(['type' => 'image_carousel'])]];

    $this->container->get(LeapLegoImageCarouselHooks::class)->preprocessBlock($variables);

    $this->assertArrayNotHasKey('carousel', $variables);
  }

}
