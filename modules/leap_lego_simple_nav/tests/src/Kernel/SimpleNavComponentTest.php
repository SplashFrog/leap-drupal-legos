<?php

declare(strict_types=1);

namespace Drupal\Tests\leap_lego_simple_nav\Kernel;

use Drupal\Core\Render\BubbleableMetadata;
use Drupal\Core\Render\RenderContext;
use Drupal\Core\Render\RendererInterface;
use Drupal\KernelTests\KernelTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\HttpFoundation\Request;

/**
 * Tests the standalone Nav List and Nav Link SDC components.
 */
#[Group('leap_lego_simple_nav')]
#[RunTestsInSeparateProcesses]
final class SimpleNavComponentTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'system',
    'leap_lego_simple_nav',
  ];

  /**
   * Marks the current page with aria-current="page" and bubbles url.path cache.
   */
  public function testNavListMarksCurrentPageAndCachesByPath(): void {
    $request_stack = $this->container->get('request_stack');
    $request_stack->push(Request::create('/my-setup'));

    $build = [
      '#type' => 'component',
      '#component' => 'leap_lego_simple_nav:nav-list',
      '#props' => ['label' => 'About section'],
      '#slots' => [
        'items' => [
          [
            '#type' => 'component',
            '#component' => 'leap_lego_simple_nav:nav-link',
            '#props' => ['title' => 'About me', 'url' => '/about'],
          ],
          [
            '#type' => 'component',
            '#component' => 'leap_lego_simple_nav:nav-link',
            '#props' => ['title' => 'My setup', 'url' => '/my-setup'],
          ],
          [
            '#type' => 'component',
            '#component' => 'leap_lego_simple_nav:nav-link',
            '#props' => ['title' => 'Contact', 'url' => '/contact'],
          ],
        ],
      ],
    ];

    $renderer = $this->container->get(RendererInterface::class);
    $context = new RenderContext();
    $html = (string) $renderer->executeInRenderContext($context, static fn (): string => (string) $renderer->render($build));
    $metadata = $context->isEmpty() ? new BubbleableMetadata() : $context->pop();
    $request_stack->pop();

    $crawler = new Crawler($html);
    $nav = $crawler->filter('nav.leap-nav-list[aria-label="About section"]');
    $this->assertCount(1, $nav);
    $links = $crawler->filter('ul.leap-nav-list__items > li.leap-nav-list__item > a.leap-nav-list__link');
    $this->assertCount(3, $links);
    $this->assertNull($links->eq(0)->attr('aria-current'));
    $this->assertSame('page', $links->eq(1)->attr('aria-current'));
    $this->assertNull($links->eq(2)->attr('aria-current'));
    $this->assertContains('url.path', $metadata->getCacheContexts());
  }

  /**
   * Renders no wrapper when items slot is empty, and keeps preview droppable.
   */
  public function testEmptyAndPreviewBehavior(): void {
    $renderer = $this->container->get(RendererInterface::class);

    $empty = [
      '#type' => 'component',
      '#component' => 'leap_lego_simple_nav:nav-list',
      '#props' => ['label' => 'Empty'],
      '#slots' => [],
    ];
    $this->assertSame('', trim((string) $renderer->renderInIsolation($empty)));

    $preview = [
      '#type' => 'component',
      '#component' => 'leap_lego_simple_nav:nav-list',
      '#props' => ['label' => 'Preview nav', 'canvas_is_preview' => TRUE],
      '#slots' => [],
    ];
    $crawler = new Crawler((string) $renderer->renderInIsolation($preview));
    $this->assertCount(1, $crawler->filter('nav.leap-nav-list'));
  }

  /**
   * Escapes script tags in link titles and rejects javascript: URLs.
   */
  public function testEscapesTitleAndBlocksUnsafeScheme(): void {
    $build = [
      '#type' => 'component',
      '#component' => 'leap_lego_simple_nav:nav-link',
      '#props' => [
        'title' => 'Safe <script>alert(1)</script>',
        'url' => 'javascript:alert(1)',
      ],
    ];
    $html = (string) $this->container->get(RendererInterface::class)->renderInIsolation($build);

    $this->assertStringNotContainsString('<script>', $html);
    $this->assertStringNotContainsString('javascript:', $html);
  }

  /**
   * Schemes hidden with control characters or odd casing are rejected.
   */
  public function testSafeNavUrl(): void {
    $extension = $this->container->get('leap_lego_simple_nav.twig_extension');

    foreach (['/a:b', '#top', 'https://example.com/x?y=1', 'mailto:a@example.com', 'tel:123'] as $url) {
      $this->assertSame($url, $extension->safeNavUrl($url));
    }
    foreach (['JavaScript:alert(1)', "java\tscript:alert(1)", "\x01javascript:alert(1)", 'data:text/html,x'] as $url) {
      $this->assertSame('', $extension->safeNavUrl($url));
    }
  }

}
