<?php

declare(strict_types=1);

namespace Drupal\Tests\leap_lego_simple_nav\Kernel;

use Drupal\block_content\Entity\BlockContentType;
use Drupal\KernelTests\KernelTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the update hook that enables leap_lego_simple_nav_lb when needed.
 */
#[Group('leap_lego_simple_nav')]
#[RunTestsInSeparateProcesses]
final class SimpleNavUpdateHookTest extends KernelTestBase {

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
    'block_content',
    'leap_lego_simple_nav',
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('user');
    $this->installEntitySchema('block_content');
    $this->installConfig(['system', 'field', 'filter']);
    $this->container->get('module_handler')->loadInclude('leap_lego_simple_nav', 'install');
  }

  /**
   * Enables leap_lego_simple_nav_lb when the simple_nav block type exists.
   */
  public function testUpdateEnablesLbModuleWhenBlockTypeExists(): void {
    BlockContentType::create(['id' => 'simple_nav', 'label' => 'Simple Nav'])->save();

    $this->assertFalse($this->container->get('module_handler')->moduleExists('leap_lego_simple_nav_lb'));
    leap_lego_simple_nav_update_11001();
    $this->assertTrue($this->container->get('module_handler')->moduleExists('leap_lego_simple_nav_lb'));
  }

  /**
   * Leaves leap_lego_simple_nav_lb disabled without the simple_nav block type.
   */
  public function testUpdateSkipsLbModuleWhenBlockTypeMissing(): void {
    $this->assertFalse($this->container->get('module_handler')->moduleExists('leap_lego_simple_nav_lb'));
    leap_lego_simple_nav_update_11001();
    $this->assertFalse($this->container->get('module_handler')->moduleExists('leap_lego_simple_nav_lb'));
  }

}
