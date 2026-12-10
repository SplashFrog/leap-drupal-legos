# Leap Legos Security Hardening Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Fix the access bypass and deprecated sanitizing in `splashfrog/leap-legos`, tidy its metadata and coding standards, and add GitHub Actions CI so it passes the same checks drupal.org would run, while staying a Packagist-only package.

**Architecture:** Fixes stay inside each submodule's `.module` file, following the existing "preprocess renders, SDC prints a string" pattern. Every entity or text that preprocess renders goes through `\Drupal::service('renderer')->render()` on a render array that carries its access and cache metadata, so cacheability bubbles to the block. CI builds a throwaway Drupal 11 site on GitHub Actions and runs phpcs, phpstan and phpunit against the repo.

**Tech Stack:** Drupal 11.3+, PHP 8.3, PHPUnit kernel/unit tests, drupal/coder (phpcs), phpstan + mglaman/phpstan-drupal, GitHub Actions.

**Spec:** The decisions recorded in the 2026-12-09 session: option A (Packagist-only, never drupal.org). In scope: S1, S2, S3, P3, P4, P7, P8 (as GitHub Actions). Out of scope: P1 licence change, P2 removing `version:`, P5, P6, P9.

## Global Constraints

- Hosting stays GitHub + Packagist as `splashfrog/leap-legos`. Keep `license: GPL-3.0-or-later`, the `LICENSE` file and `version:` lines in `.info.yml`.
- Drupal `^11.3`, PHP `>=8.3`. No new runtime dependency beyond the ones the recipes already install (P4 only declares them).
- Never push. Work on branch `feature/legos-security-hardening` off `dev`; one commit per task.
- Local checks run inside the splashfrog-site DDEV project (has phpcs + coder, phpstan, phpunit). This repo is synced into `~/Repos/splashfrog/splashfrog-site/web/modules/contrib/leap-legos/` for each check, and restored with `ddev composer reinstall splashfrog/leap-legos` at the end. That copy is disposable; do not log it in `docs/leap-module-fixes.md` (it is a test sync, not a fix).
- Max 2 test workers.

## Review Focus

- A carousel where **every** video is unpublished → `carousel_items` is `[]`, block renders without a validation error (Task 2 test).
- Anonymous user without `view media` permission → no media rendered at all, not even published ones (Task 2 test).
- Accordion/tab body saved in a format the viewer's site has since deleted → falls back to the fallback format, no fatal (Task 3 test).
- Accordion/tab body with an empty value → `content` is an empty string, item still listed (Task 3 test).
- Page cache: anonymous render with media hidden must not be served to an editor who can see it → bubbled cache contexts include `user.permissions` (Task 2 test).

---

### Task 1: Branch and local check harness

**Files:** none changed.

- [ ] **Step 1:** `git switch -c feature/legos-security-hardening dev`
- [ ] **Step 2:** Sync and confirm the harness works:
  `rsync -a --delete --exclude .git ~/Repos/splashfrog/leap-drupal-legos/ ~/Repos/splashfrog/splashfrog-site/web/modules/contrib/leap-legos/`
  then in splashfrog-site: `ddev exec vendor/bin/phpcs --standard=Drupal,DrupalPractice --extensions=php,module,install,yml web/modules/contrib/leap-legos/modules | tail -5`
  Expected: runs, reports errors (baseline). Record the error count in the Task 4 commit message.
- [ ] **Step 3:** Confirm kernel tests can run: `ddev exec vendor/bin/phpunit -c phpunit.xml --list-suites` (or `web/core/phpunit.xml.dist`). If `SIMPLETEST_DB` is not set, stop and ask the user before changing any splashfrog-site config.

### Task 2: S1 — access check on carousel media

**Files:**
- Modify: `modules/leap_lego_video_carousel/leap_lego_video_carousel.module` (`leap_lego_video_carousel_preprocess_block`)
- Modify: `modules/leap_lego_image_carousel/leap_lego_image_carousel.module` (`leap_lego_image_carousel_preprocess_block`)
- Test: `modules/leap_lego_video_carousel/tests/src/Kernel/VideoCarouselAccessTest.php`
- Test: `modules/leap_lego_image_carousel/tests/src/Kernel/ImageCarouselAccessTest.php`

**Interfaces:** Produces the pattern Task 3 reuses: render a build array, apply cache metadata to it, `renderer->render()` it inside preprocess.

- [ ] **Step 1: Write `VideoCarouselAccessTest`** (`KernelTestBase`, `MediaTypeCreationTrait`, `UserCreationTrait`). Modules: `system, user, field, file, image, text, media, media_test_source, block_content, leap_lego_video_carousel`. setUp: install schemas (`user, file, media, block_content`), `createMediaType('test')`, block_content type `video_carousel`, field `field_videos` (entity_reference → media, cardinality -1). Helper `preprocess(BlockContent $block): array` that builds `['content' => ['#block_content' => $block, '#view_mode' => 'default']]`, runs the hook inside `renderer->executeInRenderContext($context, ...)` and returns `[$variables, $context->pop()]`.
  - `testUnpublishedMediaIsSkipped`: user with `view media`; one published + one unpublished media → `assertCount(1, $variables['carousel_items'])`; `assertContains('user.permissions', $metadata->getCacheContexts())`.
  - `testAllUnpublishedGivesEmptyList`: two unpublished → `assertSame([], $variables['carousel_items'])`.
  - `testNoViewMediaPermissionHidesAll`: user without `view media`, published media → `assertSame([], ...)`.
- [ ] **Step 2:** Run `ddev exec vendor/bin/phpunit web/modules/contrib/leap-legos/modules/leap_lego_video_carousel/tests` (after rsync). Expected: FAIL (unpublished media counted).
- [ ] **Step 3: Fix video carousel.** In the loop: `$access = $media_entity->access('view', NULL, TRUE);` build is `$access->isAllowed() ? $view_builder->view(...) : []`; `CacheableMetadata::createFromObject($access)->applyTo($build);` render it; `continue` when the rendered HTML is `''`. This also guarantees `items[].media` is never empty, so the non-nullable `media` prop in `video-carousel.component.yml` stays valid.
- [ ] **Step 4:** Run the test. Expected: PASS.
- [ ] **Step 5: Write `ImageCarouselAccessTest`.** Modules add `paragraphs, entity_reference_revisions, link`. setUp also creates paragraph type `images_carousel` with `field_image` (entity_reference → media) and block type `image_carousel` with `field_carousel_images` (entity_reference_revisions → paragraph). One test `testUnpublishedImageRendersEmpty`: two slides, second image unpublished → `assertCount(2, items)`, `assertNotSame('', (string) items[0]['media'])`, `assertSame('', (string) items[1]['media'])`, cache contexts include `user.permissions`. (Slides keep their title/link; only the image is withheld, matching today's behaviour for a slide with no image.)
- [ ] **Step 6:** Run it. Expected: FAIL.
- [ ] **Step 7: Fix image carousel** with the same access/build/applyTo/render lines, without `continue`.
- [ ] **Step 8:** Run both tests. Expected: PASS.
- [ ] **Step 9: Commit** `Check view access before rendering carousel media`.

### Task 3: S2 — replace deprecated check_markup()

**Files:**
- Modify: `modules/leap_lego_accordions/leap_lego_accordions.module`, `modules/leap_lego_tabs/leap_lego_tabs.module` (the `'content' =>` line in each preprocess_block)
- Test: `modules/leap_lego_accordions/tests/src/Kernel/AccordionsContentTest.php`, `modules/leap_lego_tabs/tests/src/Kernel/TabsContentTest.php`

- [ ] **Step 1: Write the two tests.** Modules: `system, user, field, filter, text, block_content, paragraphs, entity_reference_revisions, <module>`. setUp creates a `FilterFormat` `restricted` with `filter_html` allowing `<p>`, the paragraph type (`accordions` / `tabs`) with `field_title` (string) and `field_body` (text_long), and the block type with `field_accordions` / `field_tabs`. Same `preprocess()` helper as Task 2.
  - `testBodyIsFiltered`: body `'<p>Hi</p><script>alert(1)</script>'` in `restricted` → content contains `<p>Hi</p>`, does not contain `<script`, and `assertInstanceOf(MarkupInterface::class, content)`.
  - `testEmptyBody`: no body value → item present, `(string) content === ''`.
  - `testMissingFormatFallsBack`: body format `deleted_format` → no exception, `<script` not in content.
- [ ] **Step 2:** Run. Expected: `testBodyIsFiltered` passes already but the run reports the `check_markup` deprecation (phpunit deprecation output); note it. If nothing fails, the deprecation report is the red signal.
- [ ] **Step 3:** Replace `check_markup(...)` with rendering `['#type' => 'processed_text', '#text' => (string) $body->value, '#format' => $body->format]` through `\Drupal::service('renderer')->render()`. Store the returned Markup.
- [ ] **Step 4:** Run. Expected: PASS, no `check_markup` deprecation.
- [ ] **Step 5: Commit** `Replace deprecated check_markup() in accordions and tabs`.

### Task 4: S3 + P7 — coding standards, escaping, translatable strings

**Files:**
- Modify: all seven `.module` and `.install` files; `modules/leap_lego_image_carousel/components/image-carousel/image-carousel.twig`; `modules/leap_lego_video_carousel/components/video-carousel/video-carousel.twig`
- Create: `phpcs.xml.dist` (standards `Drupal,DrupalPractice`, extensions `php,module,install,yml,twig`, path `modules`)

- [ ] **Step 1:** In every `hook_help`, wrap `$command` with `Html::escape()` (add `use Drupal\Component\Utility\Html;`).
- [ ] **Step 2:** Merge the two `@file` docblocks in each `.module`/`.install` into one, placed before `declare(strict_types=1);`. Convert tab indentation to two spaces (`ddev exec vendor/bin/phpcbf` then review the diff).
- [ ] **Step 3:** Twig: `'Learn More'` → `'Learn More'|t`; `aria-label="Slide {{ loop.index }}"` → `aria-label="{{ 'Slide @number'|t({'@number': loop.index}) }}"` in both carousels.
- [ ] **Step 4:** Fix remaining phpcs findings by hand. Do not refactor `VideoMetadata`/`Duration` static `\Drupal::` calls unless phpcs or phpstan (Task 6) reports them.
- [ ] **Step 5:** Rsync, run `ddev exec vendor/bin/phpcs --standard=web/modules/contrib/leap-legos/phpcs.xml.dist web/modules/contrib/leap-legos`. Expected: exit 0. Run Task 2 and 3 tests again: PASS.
- [ ] **Step 6: Commit** `Apply Drupal coding standards and translatable UI strings` (include baseline → 0 error count).

### Task 5: P3 + P4 — dependency metadata

**Files:** Modify every `modules/*/*.info.yml` with a wrong prefix; `composer.json`; `README.md` requirements section.

- [ ] **Step 1:** `.info.yml` prefixes: `drupal:paragraphs` → `paragraphs:paragraphs` (accordions, tabs; also add `entity_reference_revisions:entity_reference_revisions` there); `drupal:leap_smartpaths` → `leap_smartpaths:leap_smartpaths`; `drupal:viewfield` → `viewfield:viewfield`; `drupal:linkit` → `linkit:linkit` (simple_nav).
- [ ] **Step 2:** `composer.json` `require` add: `"drupal/viewfield": "^3.0@beta"`, `"drupal/tagify": "^2.0"`, `"splashfrog/leap_smartpaths": "^1.0"`. Add `suggest`: `splashfrog/leap-starter` ("Provides the leap_media recipe the cards, image and video carousel recipes need"), `drupal/glightbox` and `drupal/glightbox_media_video` ("For the optional video lightbox recipe"). Note: `@beta` is ignored for non-root packages; sites already on viewfield beta are unaffected.
- [ ] **Step 3:** Verify: `ddev composer validate --no-check-publish web/modules/contrib/leap-legos/composer.json` (after rsync) → valid. `ddev drush cr` then `ddev drush pm:list --filter=leap_lego --format=table` → all still enabled, no dependency warnings in `ddev drush status-report --severity=2`.
- [ ] **Step 4:** README requirements: list the added packages and the leap-starter suggestion.
- [ ] **Step 5: Commit** `Declare all module and Composer dependencies`.

### Task 6: P8 — GitHub Actions CI and Duration unit test

**Files:**
- Create: `.github/workflows/ci.yml`, `phpstan.neon.dist`, `.gitattributes`
- Create: `modules/leap_lego_video_carousel/tests/src/Unit/DurationTest.php`

- [ ] **Step 1: Write `DurationTest`** (`UnitTestCase`, data providers):
  - `fromString` valid: `'0:01'`→1s, `'33:52'`→2032s, `'1:00:00'`→3600s, `'99:59:59'`→359999s; `canonical()` of 3600 is `'1:00:00'`, of 2032 is `'33:52'`; `iso8601()` of 3661 is `'PT1H1M1S'`, of 60 is `'PT1M'`.
  - `fromString` returns NULL for `''`, `'0:00'`, `'1:60'`, `'abc'`, `'1:2:3:4'`, `'100:00:00'`.
  - `fromSeconds(0)->seconds() === 1`, `fromSeconds(999999)->seconds() === 359999`.
- [ ] **Step 2:** Run it locally. Expected: PASS (existing logic; this pins it).
- [ ] **Step 3: `phpstan.neon.dist`:** level 1, paths `modules`, includes phpstan-drupal + phpstan-deprecation-rules, `drupal.drupal_root` set by CI env. Run locally in DDEV against the synced copy; fix what it reports (expected: no `check_markup` now).
- [ ] **Step 4: `ci.yml`:** on push and pull_request; ubuntu-latest, PHP 8.3, SQLite. Steps: `composer create-project drupal/recommended-project:^11.3 site --no-interaction`; in `site`, add a path repository to the checkout and `composer require splashfrog/leap-legos:*@dev drupal/core-dev:^11.3 drupal/coder mglaman/phpstan-drupal phpstan/phpstan-deprecation-rules` (`media_test_source` ships with core). Then run phpcs (`phpcs.xml.dist`), phpstan (`phpstan.neon.dist`), and `vendor/bin/phpunit -c web/core web/modules/contrib/leap-legos` with `SIMPLETEST_DB=sqlite://localhost/:memory:` and `--testdox`. Single job, no matrix.
- [ ] **Step 5: `.gitattributes`:** `export-ignore` for `/.github`, `/docs`, `/phpcs.xml.dist`, `/phpstan.neon.dist`, `/modules/*/tests` so Packagist dist archives stay lean.
- [ ] **Step 6:** Validate the workflow file parses (`python3 -c "import yaml,sys; yaml.safe_load(open('.github/workflows/ci.yml'))"`). It can only truly run after the user pushes.
- [ ] **Step 7: Commit** `Add GitHub Actions CI and Duration unit test`.

### Task 7: Wrap-up

- [ ] **Step 1:** Restore splashfrog-site: `ddev composer reinstall splashfrog/leap-legos`, `ddev drush cr`.
- [ ] **Step 2:** Update cozynerd-site `docs/leap-legos-theming.md` "Known rough edges": mark #1 fixed (already), #3 and #5 fixed by this branch (after release).
- [ ] **Step 3:** Hand off: branch name, commits, what the user must do (push, check the first Actions run, tag a release such as 2.1.0 and bump `version:` lines).
