<?php

declare(strict_types=1);

namespace Drupal\Tests\leap_lego_accordions_lb\Kernel;

use Drupal\Core\Recipe\Recipe;
use Drupal\Core\Recipe\RecipeRunner;
use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\KernelTests\KernelTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\Attributes\TestWith;

/**
 * Tests that the recipe works with either type of block body field.
 */
#[Group('leap_lego_accordions_lb')]
#[RunTestsInSeparateProcesses]
final class AccordionsRecipeTest extends KernelTestBase {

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
    'language',
    'block_content',
    'entity_reference_revisions',
    'paragraphs',
    'leap_lego_accordions',
    'leap_lego_accordions_lb',
  ];

  /**
   * The new body field takes the type of the body field the site already has.
   */
  #[TestWith(['text_long'])]
  #[TestWith(['text_with_summary'])]
  public function testBodyFieldFollowsTheSite(string $type): void {
    $this->installEntitySchema('user');
    $this->installEntitySchema('paragraph');
    $this->installEntitySchema('block_content');
    $this->installConfig(['system', 'field', 'filter', 'paragraphs']);

    // Drupal 11.5 moved the older type into its own module.
    if ($type === 'text_with_summary' && $this->container->get('extension.list.module')->exists($type)) {
      $this->enableModules([$type]);
    }
    FieldStorageConfig::create([
      'field_name' => 'body',
      'entity_type' => 'block_content',
      'type' => $type,
    ])->save();

    $module_path = $this->container->get('extension.list.module')->getPath('leap_lego_accordions_lb');
    RecipeRunner::processRecipe(Recipe::createFromDirectory($module_path . '/recipes/leap_lego_accordions'));

    $this->assertSame($type, FieldConfig::load('block_content.accordions.body')->getType());
    foreach (['form', 'view'] as $context) {
      $display = $this->container->get('entity_type.manager')
        ->getStorage("entity_{$context}_display")
        ->load('block_content.accordions.default');
      $this->assertNotNull($display->getComponent('body'));
      $this->assertContains('field.field.block_content.accordions.body', $display->getDependencies()['config']);
    }
  }

}
