<?php

declare(strict_types=1);

namespace Drupal\Tests\leap_lego_tabs\Kernel;

use Drupal\block_content\Entity\BlockContentType;
use Drupal\KernelTests\KernelTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the update hook that enables leap_lego_tabs_lb when needed.
 */
#[Group('leap_lego_tabs')]
#[RunTestsInSeparateProcesses]
final class TabsUpdateHookTest extends KernelTestBase {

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
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('user');
    $this->installEntitySchema('block_content');
    $this->installEntitySchema('paragraph');
    $this->installConfig(['system', 'field', 'filter', 'paragraphs']);
    $this->container->get('module_handler')->loadInclude('leap_lego_tabs', 'install');
  }

  /**
   * Enables leap_lego_tabs_lb when the tabs block type exists.
   */
  public function testUpdateEnablesLbModuleWhenBlockTypeExists(): void {
    BlockContentType::create([
      'id' => 'tabs',
      'label' => 'Tabs',
    ])->save();

    $this->assertFalse($this->container->get('module_handler')->moduleExists('leap_lego_tabs_lb'));

    leap_lego_tabs_update_11001();

    $this->assertTrue($this->container->get('module_handler')->moduleExists('leap_lego_tabs_lb'));
  }

  /**
   * Leaves leap_lego_tabs_lb disabled without the tabs block type.
   */
  public function testUpdateSkipsLbModuleWhenBlockTypeMissing(): void {
    $this->assertFalse($this->container->get('module_handler')->moduleExists('leap_lego_tabs_lb'));

    leap_lego_tabs_update_11001();

    $this->assertFalse($this->container->get('module_handler')->moduleExists('leap_lego_tabs_lb'));
  }

}
