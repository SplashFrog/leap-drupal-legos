<?php

declare(strict_types=1);

namespace Drupal\Tests\leap_lego_sibling_nav\Kernel;

use Drupal\block_content\Entity\BlockContentType;
use Drupal\KernelTests\KernelTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests leap_lego_sibling_nav_update_11001() upgrade behavior.
 */
#[Group('leap_lego_sibling_nav')]
#[RunTestsInSeparateProcesses]
final class SiblingNavUpdateHookTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'system',
    'user',
    'field',
    'text',
    'node',
    'path',
    'path_alias',
    'token',
    'pathauto',
    'views',
    'block_content',
    'viewfield',
    'tagify',
    'leap_smartpaths',
    'leap_lego_simple_nav',
    'leap_lego_sibling_nav',
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('user');
    $this->installEntitySchema('node');
    $this->installEntitySchema('block_content');
    $this->installConfig(['system', 'field', 'node']);
    $this->container->get('module_handler')->loadInclude('leap_lego_sibling_nav', 'install');
  }

  /**
   * Enables leap_lego_sibling_nav_lb when the sibling_nav block type exists.
   */
  public function testEnablesLbSubmoduleWhenBlockTypeExists(): void {
    BlockContentType::create(['id' => 'sibling_nav', 'label' => 'Sibling Navigation'])->save();
    $this->assertFalse($this->container->get('module_handler')->moduleExists('leap_lego_sibling_nav_lb'));

    leap_lego_sibling_nav_update_11001();

    $this->assertTrue($this->container->get('module_handler')->moduleExists('leap_lego_simple_nav'));
    $this->assertTrue($this->container->get('module_handler')->moduleExists('leap_lego_sibling_nav_lb'));
  }

  /**
   * Leaves leap_lego_sibling_nav_lb disabled when block type does not exist.
   */
  public function testSkipsLbSubmoduleWithoutBlockType(): void {
    $this->assertFalse($this->container->get('module_handler')->moduleExists('leap_lego_sibling_nav_lb'));

    leap_lego_sibling_nav_update_11001();

    $this->assertTrue($this->container->get('module_handler')->moduleExists('leap_lego_simple_nav'));
    $this->assertFalse($this->container->get('module_handler')->moduleExists('leap_lego_sibling_nav_lb'));
  }

}
