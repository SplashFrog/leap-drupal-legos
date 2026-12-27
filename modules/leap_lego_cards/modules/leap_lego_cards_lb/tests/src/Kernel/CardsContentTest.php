<?php

declare(strict_types=1);

namespace Drupal\Tests\leap_lego_cards_lb\Kernel;

use Drupal\block_content\Entity\BlockContent;
use Drupal\block_content\Entity\BlockContentType;
use Drupal\Core\Render\BubbleableMetadata;
use Drupal\Core\Render\RenderContext;
use Drupal\Core\Render\RendererInterface;
use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\filter\Entity\FilterFormat;
use Drupal\KernelTests\KernelTestBase;
use Drupal\leap_lego_cards_lb\Hook\LeapLegoCardsLbHooks;
use Drupal\media\Entity\Media;
use Drupal\media\MediaTypeInterface;
use Drupal\Tests\media\Traits\MediaTypeCreationTrait;
use Drupal\Tests\user\Traits\UserCreationTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\DomCrawler\Crawler;

/**
 * Tests Cards Layout Builder block mapping, media access, and text filtering.
 */
#[Group('leap_lego_cards_lb')]
#[RunTestsInSeparateProcesses]
final class CardsContentTest extends KernelTestBase {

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
    'filter',
    'text',
    'file',
    'image',
    'link',
    'media',
    'media_library',
    'media_test_source',
    'views',
    'linkit',
    'link_attributes',
    'linkit_attributes',
    'block_content',
    'leap_lego_cards',
    'leap_lego_cards_lb',
  ];

  /**
   * Media type used for card media tests.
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
    $this->installEntitySchema('block_content');
    $this->installSchema('file', ['file_usage']);
    $this->installConfig(['system', 'field', 'filter', 'media']);

    FilterFormat::create([
      'format' => 'restricted',
      'name' => 'Restricted',
      'filters' => [
        'filter_html' => ['status' => TRUE, 'settings' => ['allowed_html' => '<p><a>']],
      ],
    ])->save();

    $this->mediaType = $this->createMediaType('test');
    $this->container->get('entity_display.repository')
      ->getViewDisplay('media', $this->mediaType->id())
      ->setComponent('name', ['type' => 'string'])
      ->removeComponent('thumbnail')
      ->save();

    BlockContentType::create(['id' => 'cards', 'label' => 'Cards'])->save();
    $fields = [
      'field_title' => 'string',
      'body' => 'text_long',
      'field_link' => 'link',
      'field_card_link_wrap' => 'boolean',
    ];
    foreach ($fields as $name => $type) {
      FieldStorageConfig::create(['field_name' => $name, 'entity_type' => 'block_content', 'type' => $type])->save();
      FieldConfig::create(['field_name' => $name, 'entity_type' => 'block_content', 'bundle' => 'cards'])->save();
    }
    FieldStorageConfig::create([
      'field_name' => 'field_media',
      'entity_type' => 'block_content',
      'type' => 'entity_reference',
      'settings' => ['target_type' => 'media'],
    ])->save();
    FieldConfig::create(['field_name' => 'field_media', 'entity_type' => 'block_content', 'bundle' => 'cards'])->save();
  }

  /**
   * Filters body text, respects link_wrap toggle, and enforces media access.
   */
  public function testCardMappingFilteringAndMediaAccess(): void {
    $this->setUpCurrentUser([], ['view media']);
    $source_field = $this->mediaType->getSource()->getSourceFieldDefinition($this->mediaType)->getName();
    $hidden_media = Media::create([
      'bundle' => $this->mediaType->id(),
      'name' => 'Hidden Image',
      $source_field => 'hidden',
      'status' => FALSE,
    ]);
    $hidden_media->save();

    $block = BlockContent::create([
      'type' => 'cards',
      'info' => 'Card block',
      'field_title' => 'Card <script>alert(1)</script>',
      'body' => ['value' => '<p>Hello</p><script>bad()</script>', 'format' => 'restricted'],
      'field_link' => ['uri' => 'https://example.com', 'title' => 'Visit'],
      'field_card_link_wrap' => TRUE,
      'field_media' => $hidden_media,
    ]);
    $block->save();

    [, $html, $metadata] = $this->preprocessAndRender($block);
    $crawler = new Crawler($html);

    $this->assertStringNotContainsString('<script>', $html);
    $this->assertStringContainsString('<p>Hello</p>', $html);
    $this->assertStringNotContainsString('Hidden Image', $html);
    $this->assertCount(1, $crawler->filter('article.leap-card.leap-card--linked'));
    $this->assertCount(1, $crawler->filter('h2.leap-card__title > a.leap-card__title-link'));
    $this->assertContains('user.permissions', $metadata->getCacheContexts());
  }

  /**
   * Matches direct leap_lego_cards:card component output.
   */
  public function testOutputMatchesDirectComponentRender(): void {
    $block = BlockContent::create([
      'type' => 'cards',
      'info' => 'Card block',
      'field_title' => 'Dual-PC Workstation',
      'body' => ['value' => '<p>Two machines, one desk.</p>', 'format' => 'restricted'],
      'field_link' => ['uri' => 'https://example.com/setup', 'title' => 'Read more'],
      'field_card_link_wrap' => FALSE,
    ]);
    $block->save();

    [, $lb_html] = $this->preprocessAndRender($block);

    $direct = [
      '#type' => 'component',
      '#component' => 'leap_lego_cards:card',
      '#props' => [
        'title' => 'Dual-PC Workstation',
        'heading_level' => 'h2',
        'link_whole_card' => FALSE,
        'body' => [
          '#type' => 'processed_text',
          '#text' => '<p>Two machines, one desk.</p>',
          '#format' => 'restricted',
        ],
        'url' => 'https://example.com/setup',
        'link_text' => 'Read more',
      ],
    ];
    $direct_html = (string) $this->container->get(RendererInterface::class)->renderInIsolation($direct);

    $this->assertSame($direct_html, $lb_html);
  }

  /**
   * Shows media in the view mode the block's display settings choose.
   */
  public function testMediaUsesConfiguredViewMode(): void {
    $this->setUpCurrentUser([], ['view media']);
    $source_field = $this->mediaType->getSource()->getSourceFieldDefinition($this->mediaType)->getName();
    $media = Media::create([
      'bundle' => $this->mediaType->id(),
      'name' => 'Desk',
      $source_field => 'desk',
    ]);
    $media->save();
    $block = BlockContent::create([
      'type' => 'cards',
      'info' => 'Card block',
      'field_title' => 'Card',
      'field_media' => $media,
    ]);
    $block->save();

    [$variables, $html] = $this->preprocessAndRender($block, '', 'card');

    $this->assertSame('card', $variables['card']['#slots']['media'][0]['#view_mode']);
    $this->assertCount(1, (new Crawler($html))->filter('.leap-card__media'));
  }

  /**
   * Runs preprocessBlock and renders the resulting card component.
   */
  private function preprocessAndRender(BlockContent $block, string $label = '', string $media_view_mode = 'default'): array {
    $variables = [
      'content' => [
        '#block_content' => $block,
        'field_media' => $block->get('field_media')->view([
          'type' => 'entity_reference_entity_view',
          'label' => 'hidden',
          'settings' => ['view_mode' => $media_view_mode],
        ]),
      ],
    ];
    if ($label !== '') {
      $variables['label'] = $label;
    }
    $hooks = $this->container->get(LeapLegoCardsLbHooks::class);
    $renderer = $this->container->get(RendererInterface::class);
    $context = new RenderContext();
    $html = (string) $renderer->executeInRenderContext($context, static function () use ($hooks, $renderer, &$variables): string {
      $hooks->preprocessBlock($variables);
      return (string) $renderer->render($variables['card']);
    });
    $metadata = $context->isEmpty() ? new BubbleableMetadata() : $context->pop();
    return [$variables, $html, $metadata];
  }

}
