<?php

declare(strict_types=1);

namespace Drupal\Tests\leap_lego_cards\Kernel;

use Drupal\block_content\Entity\BlockContentType;
use Drupal\KernelTests\KernelTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the update hook that enables leap_lego_cards_lb when needed.
 */
#[Group('leap_lego_cards')]
#[RunTestsInSeparateProcesses]
final class CardsUpdateHookTest extends KernelTestBase {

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
    'image',
    'link',
    'media',
    'media_library',
    'views',
    'linkit',
    'link_attributes',
    'linkit_attributes',
    'block_content',
    'leap_lego_cards',
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('user');
    $this->installEntitySchema('block_content');
    $this->installConfig(['system', 'field', 'filter']);
    $this->container->get('module_handler')->loadInclude('leap_lego_cards', 'install');
  }

  /**
   * Enables leap_lego_cards_lb when the cards block type exists.
   */
  public function testUpdateEnablesLbModuleWhenBlockTypeExists(): void {
    BlockContentType::create(['id' => 'cards', 'label' => 'Cards'])->save();

    $this->assertFalse($this->container->get('module_handler')->moduleExists('leap_lego_cards_lb'));
    leap_lego_cards_update_11001();
    $this->assertTrue($this->container->get('module_handler')->moduleExists('leap_lego_cards_lb'));
  }

  /**
   * Leaves leap_lego_cards_lb disabled without the cards block type.
   */
  public function testUpdateSkipsLbModuleWhenBlockTypeMissing(): void {
    $this->assertFalse($this->container->get('module_handler')->moduleExists('leap_lego_cards_lb'));
    leap_lego_cards_update_11001();
    $this->assertFalse($this->container->get('module_handler')->moduleExists('leap_lego_cards_lb'));
  }

}
