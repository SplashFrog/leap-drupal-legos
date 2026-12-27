<?php

declare(strict_types=1);

namespace Drupal\Tests\leap_lego_accordions\Kernel;

use Drupal\Core\Render\RendererInterface;
use Drupal\KernelTests\KernelTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\DomCrawler\Crawler;

/**
 * Tests the standalone Accordion and Accordion Item SDC components.
 */
#[Group('leap_lego_accordions')]
#[RunTestsInSeparateProcesses]
final class AccordionComponentTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'system',
    'leap_lego_accordions',
  ];

  /**
   * Renders an accordion with multiple items via #type: component.
   */
  public function testAccordionAndItemsRender(): void {
    $build = [
      '#type' => 'component',
      '#component' => 'leap_lego_accordions:accordion',
      '#props' => [
        'single' => TRUE,
      ],
      '#slots' => [
        'items' => [
          [
            '#type' => 'component',
            '#component' => 'leap_lego_accordions:accordion-item',
            '#props' => [
              'title' => 'First question',
              'heading_level' => 'h2',
              'open' => TRUE,
            ],
            '#slots' => [
              'content' => ['#markup' => '<p>First answer.</p>'],
            ],
          ],
          [
            '#type' => 'component',
            '#component' => 'leap_lego_accordions:accordion-item',
            '#props' => [
              'title' => 'Second question',
              'heading_level' => 'h4',
              'open' => FALSE,
            ],
            '#slots' => [
              'content' => ['#markup' => '<p>Second answer.</p>'],
            ],
          ],
        ],
      ],
    ];

    $html = (string) $this->container->get(RendererInterface::class)->renderInIsolation($build);
    $crawler = new Crawler($html);

    $this->assertCount(1, $crawler->filter('div.leap-accordion[data-leap-accordion-single="true"]'));
    $items = $crawler->filter('details.leap-accordion__item');
    $this->assertCount(2, $items);

    $this->assertNotNull($items->eq(0)->attr('open'));
    $this->assertSame('First question', $items->eq(0)->filter('summary > h2.leap-accordion__heading')->text());
    $this->assertSame('First answer.', $items->eq(0)->filter('.leap-accordion__content p')->text());

    $this->assertNull($items->eq(1)->attr('open'));
    $this->assertSame('Second question', $items->eq(1)->filter('summary > h4.leap-accordion__heading')->text());
    $this->assertSame('Second answer.', $items->eq(1)->filter('.leap-accordion__content p')->text());
  }

  /**
   * Escapes script tags placed in an accordion item title.
   */
  public function testTitleScriptIsEscaped(): void {
    $build = [
      '#type' => 'component',
      '#component' => 'leap_lego_accordions:accordion-item',
      '#props' => [
        'title' => 'Safe <script>alert(1)</script> title',
        'heading_level' => 'h3',
      ],
      '#slots' => [
        'content' => ['#markup' => '<p>Body</p>'],
      ],
    ];

    $html = (string) $this->container->get(RendererInterface::class)->renderInIsolation($build);

    $this->assertStringNotContainsString('<script>', $html);
    $this->assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt;', $html);
  }

  /**
   * Renders no empty wrapper when the items slot has no content.
   */
  public function testEmptyItemsRendersNoWrapper(): void {
    $renderer = $this->container->get(RendererInterface::class);

    foreach ([[], ['items' => ''], ['items' => ['#markup' => "   \n  "]]] as $slots) {
      $build = [
        '#type' => 'component',
        '#component' => 'leap_lego_accordions:accordion',
        '#props' => ['single' => FALSE],
        '#slots' => $slots,
      ];
      $html = trim((string) $renderer->renderInIsolation($build));
      $this->assertSame('', $html);
    }
  }

  /**
   * Renders every row open and keeps empty slots editable in Canvas preview.
   */
  public function testCanvasPreviewBehavior(): void {
    $renderer = $this->container->get(RendererInterface::class);

    $item_build = [
      '#type' => 'component',
      '#component' => 'leap_lego_accordions:accordion-item',
      '#props' => [
        'title' => 'Closed by default',
        'heading_level' => 'h3',
        'open' => FALSE,
        'canvas_is_preview' => TRUE,
      ],
      '#slots' => [
        'content' => ['#markup' => '<p>Editable in Canvas.</p>'],
      ],
    ];
    $item_crawler = new Crawler((string) $renderer->renderInIsolation($item_build));
    $this->assertCount(1, $item_crawler->filter('details.leap-accordion__item[open]'));

    $accordion_build = [
      '#type' => 'component',
      '#component' => 'leap_lego_accordions:accordion',
      '#props' => [
        'single' => TRUE,
        'canvas_is_preview' => TRUE,
      ],
      '#slots' => [],
    ];
    $accordion_crawler = new Crawler((string) $renderer->renderInIsolation($accordion_build));
    $this->assertCount(1, $accordion_crawler->filter('div.leap-accordion'));
    $this->assertCount(0, $accordion_crawler->filter('div.leap-accordion[data-leap-accordion-single]'));
  }

}
