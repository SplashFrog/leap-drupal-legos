<?php

declare(strict_types=1);

namespace Drupal\Tests\leap_lego_cards\Kernel;

use Drupal\Core\Render\RendererInterface;
use Drupal\KernelTests\KernelTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\DomCrawler\Crawler;

/**
 * Tests the standalone Card SDC component.
 */
#[Group('leap_lego_cards')]
#[RunTestsInSeparateProcesses]
final class CardComponentTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'system',
    'leap_lego_cards',
  ];

  /**
   * Renders a card with chosen heading level, rich text body, media, and CTA.
   */
  public function testCardRendersButtonLinkAndHeadingLevel(): void {
    $build = [
      '#type' => 'component',
      '#component' => 'leap_lego_cards:card',
      '#props' => [
        'title' => 'Dual-PC Linux Workstation',
        'heading_level' => 'h2',
        'body' => ['#markup' => '<p>Two machines, one desk.</p>'],
        'url' => '/posts/dual-pc',
        'link_text' => 'Read the guide',
        'link_whole_card' => FALSE,
      ],
      '#slots' => [
        'media' => ['#markup' => '<img src="/desk.jpg" alt="Desk">'],
      ],
    ];

    $html = (string) $this->container->get(RendererInterface::class)->renderInIsolation($build);
    $crawler = new Crawler($html);

    $this->assertCount(1, $crawler->filter('article.leap-card'));
    $this->assertCount(0, $crawler->filter('article.leap-card--linked'));
    $this->assertCount(1, $crawler->filter('.leap-card__media img'));
    $this->assertSame('Dual-PC Linux Workstation', $crawler->filter('h2.leap-card__title')->text());
    $this->assertSame('Two machines, one desk.', $crawler->filter('.leap-card__text p')->text());
    $link = $crawler->filter('a.leap-card__link');
    $this->assertCount(1, $link);
    $this->assertSame('/posts/dual-pc', $link->attr('href'));
    $this->assertSame('Read the guide', $link->text());
  }

  /**
   * Whole-card link wraps the title as one link and keeps body links intact.
   */
  public function testWholeCardLinkHasSingleTitleLink(): void {
    $build = [
      '#type' => 'component',
      '#component' => 'leap_lego_cards:card',
      '#props' => [
        'title' => 'Linux Gaming',
        'heading_level' => 'h3',
        'body' => ['#markup' => '<p>See <a href="/steam">Steam notes</a>.</p>'],
        'url' => '/posts/gaming',
        'link_text' => 'Read more',
        'link_whole_card' => TRUE,
      ],
    ];

    $html = (string) $this->container->get(RendererInterface::class)->renderInIsolation($build);
    $crawler = new Crawler($html);

    $this->assertCount(1, $crawler->filter('article.leap-card.leap-card--linked'));
    $title_link = $crawler->filter('h3.leap-card__title > a.leap-card__title-link');
    $this->assertCount(1, $title_link);
    $this->assertSame('/posts/gaming', $title_link->attr('href'));
    $this->assertSame('Linux Gaming', $title_link->text());
    $this->assertCount(0, $crawler->filter('a.leap-card__link'));
    $this->assertCount(1, $crawler->filter('.leap-card__text a[href="/steam"]'));
    $this->assertCount(0, $crawler->filter('.leap-card__media'));
  }

  /**
   * Escapes script tags in title and keeps media slot open in Canvas preview.
   */
  public function testEscapesTitleAndKeepsPreviewSlot(): void {
    $build = [
      '#type' => 'component',
      '#component' => 'leap_lego_cards:card',
      '#props' => [
        'title' => 'Card <script>alert(1)</script>',
        'heading_level' => 'h4',
        'canvas_is_preview' => TRUE,
      ],
    ];

    $html = (string) $this->container->get(RendererInterface::class)->renderInIsolation($build);
    $crawler = new Crawler($html);

    $this->assertStringNotContainsString('<script>', $html);
    $this->assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt;', $html);
    $this->assertCount(1, $crawler->filter('.leap-card__media'));
  }

  /**
   * Links safe web, email and phone URLs, and drops every other scheme.
   */
  public function testOnlySafeSchemesAreLinked(): void {
    $renderer = $this->container->get(RendererInterface::class);
    $render = static function (string $url) use ($renderer): string {
      $build = [
        '#type' => 'inline_template',
        '#template' => "{{ include('leap_lego_cards:card', {title: 'T', heading_level: 'h3', link_text: 'Go', url: url}, with_context = false) }}",
        '#context' => ['url' => $url],
      ];
      return (string) $renderer->renderInIsolation($build);
    };

    foreach (['/a:b', 'about', '#top', '?page=2', 'https://example.com', 'mailto:a@example.com', 'tel:123'] as $url) {
      $this->assertStringContainsString('leap-card__link', $render($url), $url);
    }
    foreach (['javascript:alert(1)', ' JavaScript:alert(1)', 'data:text/html,x', 'vbscript:x'] as $url) {
      $this->assertStringNotContainsString('leap-card__link', $render($url), $url);
    }
  }

}
