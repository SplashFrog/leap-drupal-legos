/**
 * @file
 * Scroll-snap carousel controls, keyboard navigation, and polite status updates.
 */
((Drupal, once) => {
  const prefersReducedMotion = () =>
    window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;

  /**
   * Returns the slide index closest to the track's current horizontal scroll.
   */
  const currentIndex = (track, slides) => {
    const maxScroll = Math.max(0, track.scrollWidth - track.clientWidth);
    if (maxScroll > 0 && track.scrollLeft >= maxScroll - 2) {
      return slides.length - 1;
    }
    const baseOffset = slides[0].offsetLeft;
    let best = 0;
    let bestDist = Infinity;
    slides.forEach((slide, i) => {
      const dist = Math.abs(slide.offsetLeft - baseOffset - track.scrollLeft);
      if (dist < bestDist) {
        bestDist = dist;
        best = i;
      }
    });
    return best;
  };

  Drupal.behaviors.leapLegoCarousel = {
    attach(context) {
      once('leap-carousel', '.leap-carousel', context).forEach((root) => {
        if (root.dataset.leapCarouselPreview === 'true') {
          return;
        }

        const track = root.querySelector(':scope > .leap-carousel__track');
        const controls = root.querySelector(':scope > .leap-carousel__controls');
        if (!track || !controls) {
          return;
        }

        const slides = Array.from(track.querySelectorAll('li.leap-carousel__slide')).filter(
          (slide) => slide.closest('.leap-carousel') === root,
        );
        slides.forEach((slide, i) => {
          slide.setAttribute(
            'aria-label',
            Drupal.t('@current of @total', { '@current': i + 1, '@total': slides.length }),
          );
        });

        if (slides.length <= 1) {
          controls.hidden = true;
          return;
        }

        controls.hidden = false;
        const counter = controls.querySelector('.leap-carousel__counter');
        const live = controls.querySelector('.leap-carousel__live');
        const prevBtn = controls.querySelector('.leap-carousel__btn--prev');
        const nextBtn = controls.querySelector('.leap-carousel__btn--next');
        let activeIndex = 0;

        const syncUi = (index, announce) => {
          activeIndex = Math.max(0, Math.min(slides.length - 1, index));
          const text = Drupal.t('@current of @total', {
            '@current': activeIndex + 1,
            '@total': slides.length,
          });
          if (counter) {
            counter.textContent = text;
          }
          if (prevBtn) {
            prevBtn.setAttribute('aria-disabled', String(activeIndex === 0));
          }
          if (nextBtn) {
            nextBtn.setAttribute('aria-disabled', String(activeIndex === slides.length - 1));
          }
          if (announce && live) {
            live.textContent = Drupal.t('Slide @current of @total', {
              '@current': activeIndex + 1,
              '@total': slides.length,
            });
          }
        };

        const goTo = (index) => {
          const clamped = Math.max(0, Math.min(slides.length - 1, index));
          const targetLeft = slides[clamped].offsetLeft - slides[0].offsetLeft;
          track.scrollTo({
            left: targetLeft,
            behavior: prefersReducedMotion() ? 'auto' : 'smooth',
          });
          syncUi(clamped, true);
        };

        if (prevBtn) {
          prevBtn.addEventListener('click', () => {
            if (prevBtn.getAttribute('aria-disabled') === 'true') {
              return;
            }
            goTo(activeIndex - 1);
          });
        }
        if (nextBtn) {
          nextBtn.addEventListener('click', () => {
            if (nextBtn.getAttribute('aria-disabled') === 'true') {
              return;
            }
            goTo(activeIndex + 1);
          });
        }

        track.addEventListener('keydown', (event) => {
          // Leave keys alone inside a slide, such as a video player's controls.
          if (event.target !== track) {
            return;
          }
          if (event.key === 'ArrowRight') {
            event.preventDefault();
            goTo(activeIndex + 1);
          } else if (event.key === 'ArrowLeft') {
            event.preventDefault();
            goTo(activeIndex - 1);
          } else if (event.key === 'Home') {
            event.preventDefault();
            goTo(0);
          } else if (event.key === 'End') {
            event.preventDefault();
            goTo(slides.length - 1);
          }
        });

        // Wait until scrolling stops, so quick clicks don't lose their place.
        let settleTimer = 0;
        track.addEventListener('scroll', () => {
          window.clearTimeout(settleTimer);
          settleTimer = window.setTimeout(() => {
            const idx = currentIndex(track, slides);
            if (idx !== activeIndex) {
              syncUi(idx, false);
            }
          }, 100);
        });

        // Initial UI sync without announcing on page load.
        syncUi(0, false);
      });
    },
  };
})(Drupal, once);
