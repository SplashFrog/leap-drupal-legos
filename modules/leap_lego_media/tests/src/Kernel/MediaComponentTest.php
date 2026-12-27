<?php

declare(strict_types=1);

namespace Drupal\Tests\leap_lego_media\Kernel;

use Drupal\Core\Render\RendererInterface;
use Drupal\KernelTests\KernelTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\DomCrawler\Crawler;

/**
 * Tests leap_lego_media image and video SDC components.
 */
#[Group('leap_lego_media')]
#[RunTestsInSeparateProcesses]
final class MediaComponentTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'system',
    'user',
    'file',
    'image',
    'media',
    'field',
    'filter',
    'text',
    'link',
    'options',
    'path',
    'path_alias',
    'canvas',
    'leap_lego_media',
  ];

  /**
   * Renders image with zoom, alignment, caption, and non-zoom variants.
   */
  public function testImageComponentRenders(): void {
    $renderer = $this->container->get(RendererInterface::class);

    $base_props = [
      'image' => [
        'src' => '/sites/default/files/sample.jpg',
        'alt' => 'Sample photo',
        'width' => 1200,
        'height' => 800,
      ],
      'caption' => 'Desktop view',
      'align' => 'right',
      'zoom' => TRUE,
    ];
    $build = [
      '#type' => 'component',
      '#component' => 'leap_lego_media:image',
      '#props' => $base_props,
    ];
    $html = (string) $renderer->renderInIsolation($build);
    $crawler = new Crawler($html);

    $this->assertCount(1, $crawler->filter('figure.leap-image.leap-image--align-right'));
    $trigger = $crawler->filter('a.leap-image__trigger[data-image-viewer]');
    $this->assertCount(1, $trigger);
    $this->assertSame('/sites/default/files/sample.jpg', $trigger->attr('href'));
    $this->assertSame('Desktop view', $crawler->filter('figcaption.leap-image__caption')->text());

    $no_zoom = [
      '#type' => 'component',
      '#component' => 'leap_lego_media:image',
      '#props' => ['zoom' => FALSE] + $base_props,
    ];
    $no_zoom_crawler = new Crawler((string) $renderer->renderInIsolation($no_zoom));
    $this->assertCount(0, $no_zoom_crawler->filter('[data-image-viewer]'));
    $this->assertCount(1, $no_zoom_crawler->filter('img'));
  }

  /**
   * Renders YouTube video facade without iframe and falls back for non-YouTube.
   */
  public function testVideoComponentFacadeAndFallbacks(): void {
    $renderer = $this->container->get(RendererInterface::class);

    $yt_build = [
      '#type' => 'component',
      '#component' => 'leap_lego_media:video',
      '#props' => [
        'url' => 'https://youtu.be/dQw4w9WgXcQ?t=15',
        'title' => 'Couch gaming on Linux',
        'duration' => '12:40',
        'size' => 'large',
      ],
    ];
    $yt_html = (string) $renderer->renderInIsolation($yt_build);
    $yt_crawler = new Crawler($yt_html);

    $this->assertStringNotContainsString('<iframe', $yt_html);
    $this->assertStringNotContainsString('ytimg.com', $yt_html);
    $trigger = $yt_crawler->filter('a.leap-video__trigger[data-youtube-id="dQw4w9WgXcQ"]');
    $this->assertCount(1, $trigger);
    $this->assertCount(1, $yt_crawler->filter('.leap-video__poster--empty'));

    $non_yt = [
      '#type' => 'component',
      '#component' => 'leap_lego_media:video',
      '#props' => [
        'url' => 'https://vimeo.com/123456789',
        'title' => 'External talk',
        'size' => 'row',
      ],
    ];
    $non_yt_crawler = new Crawler((string) $renderer->renderInIsolation($non_yt));
    $this->assertCount(0, $non_yt_crawler->filter('[data-youtube-id]'));
    $this->assertSame('https://vimeo.com/123456789', $non_yt_crawler->filter('a.leap-video__fallback-link')->attr('href'));

    $bad_scheme = [
      '#type' => 'component',
      '#component' => 'leap_lego_media:video',
      '#props' => [
        'url' => 'javascript:alert(1)',
        'title' => 'Unsafe link',
      ],
    ];
    $bad_html = (string) $renderer->renderInIsolation($bad_scheme);
    $this->assertStringNotContainsString('javascript:', $bad_html);
  }

}
