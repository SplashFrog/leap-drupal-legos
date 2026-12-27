<?php

declare(strict_types=1);

namespace Drupal\Tests\leap_lego_accordions\Kernel;

use Drupal\block_content\Entity\BlockContentType;
use Drupal\KernelTests\KernelTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the update hook that enables leap_lego_accordions_lb when needed.
 */
#[Group('leap_lego_accordions')]
#[RunTestsInSeparateProcesses]
final class AccordionsUpdateHookTest extends KernelTestBase {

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
    $this->installEntitySchema('block_content');
    $this->installEntitySchema('paragraph');
    $this->installConfig(['system', 'field', 'filter', 'paragraphs']);
    $this->container->get('module_handler')->loadInclude('leap_lego_accordions', 'install');
  }

  /**
   * Enables leap_lego_accordions_lb when the accordions block type exists.
   */
  public function testUpdateEnablesLbModuleWhenBlockTypeExists(): void {
    BlockContentType::create([
      'id' => 'accordions',
      'label' => 'Accordions',
    ])->save();

    $this->assertFalse($this->container->get('module_handler')->moduleExists('leap_lego_accordions_lb'));

    leap_lego_accordions_update_11001();

    $this->assertTrue($this->container->get('module_handler')->moduleExists('leap_lego_accordions_lb'));
  }

  /**
   * Leaves leap_lego_accordions_lb disabled without the accordions block type.
   */
  public function testUpdateSkipsLbModuleWhenBlockTypeMissing(): void {
    $this->assertFalse($this->container->get('module_handler')->moduleExists('leap_lego_accordions_lb'));

    leap_lego_accordions_update_11001();

    $this->assertFalse($this->container->get('module_handler')->moduleExists('leap_lego_accordions_lb'));
  }

}
