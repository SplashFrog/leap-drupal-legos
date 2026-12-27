<?php

declare(strict_types=1);

namespace Drupal\Tests\leap_lego_tabs\Kernel;

use Drupal\Core\Render\RendererInterface;
use Drupal\KernelTests\KernelTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\DomCrawler\Crawler;

/**
 * Tests the standalone Tabs and Tab Item SDC components.
 */
#[Group('leap_lego_tabs')]
#[RunTestsInSeparateProcesses]
final class TabsComponentTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'system',
    'leap_lego_tabs',
  ];

  /**
   * Renders tabs and tab items as headed sections via #type: component.
   */
  public function testTabsAndItemsRender(): void {
    $build = [
      '#type' => 'component',
      '#component' => 'leap_lego_tabs:tabs',
      '#props' => [
        'label' => 'Setups',
      ],
      '#slots' => [
        'items' => [
          [
            '#type' => 'component',
            '#component' => 'leap_lego_tabs:tab-item',
            '#props' => [
              'title' => 'Desk',
              'heading_level' => 'h2',
            ],
            '#slots' => [
              'content' => ['#markup' => '<p>Desk setup.</p>'],
            ],
          ],
          [
            '#type' => 'component',
            '#component' => 'leap_lego_tabs:tab-item',
            '#props' => [
              'title' => 'Couch',
              'heading_level' => 'h4',
              'body' => ['#markup' => '<p>Couch setup.</p>'],
            ],
          ],
        ],
      ],
    ];

    $html = (string) $this->container->get(RendererInterface::class)->renderInIsolation($build);
    $crawler = new Crawler($html);

    $this->assertCount(1, $crawler->filter('div.leap-tabs[data-leap-tabs-label="Setups"]'));
    $panels = $crawler->filter('section.leap-tabs__panel');
    $this->assertCount(2, $panels);
    $this->assertSame('Desk', $panels->eq(0)->filter('h2.leap-tabs__heading')->text());
    $this->assertSame('Desk setup.', $panels->eq(0)->filter('.leap-tabs__content p')->text());
    $this->assertSame('Couch', $panels->eq(1)->filter('h4.leap-tabs__heading')->text());
    $this->assertSame('Couch setup.', $panels->eq(1)->filter('.leap-tabs__content p')->text());
  }

  /**
   * Escapes script tags in tab labels and tab item titles.
   */
  public function testTitleAndLabelScriptsAreEscaped(): void {
    $build = [
      '#type' => 'component',
      '#component' => 'leap_lego_tabs:tabs',
      '#props' => [
        'label' => 'Setups <script>alert(1)</script>',
      ],
      '#slots' => [
        'items' => [
          [
            '#type' => 'component',
            '#component' => 'leap_lego_tabs:tab-item',
            '#props' => [
              'title' => 'Tab <script>alert(2)</script>',
              'heading_level' => 'h3',
            ],
          ],
        ],
      ],
    ];

    $html = (string) $this->container->get(RendererInterface::class)->renderInIsolation($build);

    $this->assertStringNotContainsString('<script>', $html);
    $this->assertStringContainsString('&lt;script&gt;alert(2)&lt;/script&gt;', $html);
  }

  /**
   * Renders no empty wrapper when the items slot has no content.
   */
  public function testEmptyItemsRendersNoWrapper(): void {
    $renderer = $this->container->get(RendererInterface::class);

    foreach ([[], ['items' => ''], ['items' => ['#markup' => "   \n  "]]] as $slots) {
      $build = [
        '#type' => 'component',
        '#component' => 'leap_lego_tabs:tabs',
        '#props' => ['label' => 'Empty tabs'],
        '#slots' => $slots,
      ];
      $this->assertSame('', trim((string) $renderer->renderInIsolation($build)));
    }
  }

  /**
   * Keeps empty slots editable and flags preview mode in Canvas preview.
   */
  public function testCanvasPreviewBehavior(): void {
    $renderer = $this->container->get(RendererInterface::class);

    $build = [
      '#type' => 'component',
      '#component' => 'leap_lego_tabs:tabs',
      '#props' => [
        'label' => 'Preview tabs',
        'canvas_is_preview' => TRUE,
      ],
      '#slots' => [],
    ];
    $crawler = new Crawler((string) $renderer->renderInIsolation($build));

    $this->assertCount(1, $crawler->filter('div.leap-tabs[data-leap-tabs-preview="true"]'));
  }

}
