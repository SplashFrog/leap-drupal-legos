<?php

declare(strict_types=1);

namespace Drupal\Tests\leap_lego_carousel\Kernel;

use Drupal\Core\Render\RendererInterface;
use Drupal\KernelTests\KernelTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\DomCrawler\Crawler;

/**
 * Tests the standalone Carousel and Carousel Slide SDC components.
 */
#[Group('leap_lego_carousel')]
#[RunTestsInSeparateProcesses]
final class CarouselComponentTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'system',
    'leap_lego_carousel',
  ];

  /**
   * Renders carousel with slides, keyboard-focusable track, and controls.
   */
  public function testCarouselAndSlidesRender(): void {
    $build = [
      '#type' => 'component',
      '#component' => 'leap_lego_carousel:carousel',
      '#props' => [
        'label' => 'Screenshots',
      ],
      '#slots' => [
        'slides' => [
          [
            '#type' => 'component',
            '#component' => 'leap_lego_carousel:carousel-slide',
            '#slots' => [
              'content' => ['#markup' => '<figure><img src="/one.jpg" alt="One"><figcaption>First</figcaption></figure>'],
            ],
          ],
          [
            '#type' => 'component',
            '#component' => 'leap_lego_carousel:carousel-slide',
            '#slots' => [
              'content' => ['#markup' => '<figure><img src="/two.jpg" alt="Two"><figcaption>Second</figcaption></figure>'],
            ],
          ],
        ],
      ],
    ];

    $html = (string) $this->container->get(RendererInterface::class)->renderInIsolation($build);
    $crawler = new Crawler($html);

    $section = $crawler->filter('section.leap-carousel[aria-roledescription="carousel"]');
    $this->assertCount(1, $section);
    $this->assertSame('Screenshots', $section->attr('aria-label'));
    $this->assertCount(1, $crawler->filter('ul.leap-carousel__track[tabindex="0"]'));
    $this->assertCount(2, $crawler->filter('li.leap-carousel__slide[aria-roledescription="slide"]'));
    $this->assertCount(1, $crawler->filter('.leap-carousel__btn--prev'));
    $this->assertCount(1, $crawler->filter('.leap-carousel__btn--next'));
    $this->assertStringNotContainsString('data-bs-ride', $html);
  }

  /**
   * Escapes script tags in the carousel label.
   */
  public function testLabelScriptIsEscaped(): void {
    $build = [
      '#type' => 'component',
      '#component' => 'leap_lego_carousel:carousel',
      '#props' => [
        'label' => 'Gallery <script>alert(1)</script>',
      ],
      '#slots' => [
        'slides' => [
          [
            '#type' => 'component',
            '#component' => 'leap_lego_carousel:carousel-slide',
            '#slots' => [
              'content' => ['#markup' => '<p>Slide</p>'],
            ],
          ],
        ],
      ],
    ];

    $html = (string) $this->container->get(RendererInterface::class)->renderInIsolation($build);
    $this->assertStringNotContainsString('<script>', $html);
  }

  /**
   * Renders no empty wrapper when the slides slot has no content.
   */
  public function testEmptySlidesRendersNoWrapper(): void {
    $renderer = $this->container->get(RendererInterface::class);

    foreach ([[], ['slides' => ''], ['slides' => ['#markup' => "  \n "]]] as $slots) {
      $build = [
        '#type' => 'component',
        '#component' => 'leap_lego_carousel:carousel',
        '#props' => ['label' => 'Empty'],
        '#slots' => $slots,
      ];
      $this->assertSame('', trim((string) $renderer->renderInIsolation($build)));
    }
  }

  /**
   * Keeps empty slots editable and marks preview mode in Canvas preview.
   */
  public function testCanvasPreviewBehavior(): void {
    $build = [
      '#type' => 'component',
      '#component' => 'leap_lego_carousel:carousel',
      '#props' => [
        'label' => 'Preview gallery',
        'canvas_is_preview' => TRUE,
      ],
      '#slots' => [],
    ];

    $crawler = new Crawler((string) $this->container->get(RendererInterface::class)->renderInIsolation($build));
    $this->assertCount(1, $crawler->filter('section.leap-carousel[data-leap-carousel-preview="true"]'));
    $this->assertCount(0, $crawler->filter('.leap-carousel__controls'));
  }

}
