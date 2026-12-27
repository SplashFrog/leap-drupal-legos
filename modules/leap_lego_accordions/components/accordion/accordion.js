/**
 * @file
 * Handles single-open grouping and fragment-link reveal for leap-accordion.
 */
((Drupal, once) => {
  let groupCounter = 0;

  /**
   * Opens any closed accordion rows containing the element targeted by hash.
   */
  const openForHash = (hash) => {
    if (!hash || hash.length < 2) {
      return;
    }

    let id;
    try {
      id = decodeURIComponent(hash.slice(1));
    } catch {
      return;
    }

    const target = document.getElementById(id);
    if (!target) {
      return;
    }

    let opened = false;
    let item = target.closest('details.leap-accordion__item');
    while (item) {
      if (!item.open) {
        item.open = true;
        opened = true;
      }
      item = item.parentElement
        ? item.parentElement.closest('details.leap-accordion__item')
        : null;
    }

    if (opened) {
      target.scrollIntoView();
    }
  };

  Drupal.behaviors.leapLegoAccordion = {
    attach(context) {
      once('leap-accordion', '.leap-accordion', context).forEach((accordion) => {
        if (accordion.dataset.leapAccordionSingle !== 'true') {
          return;
        }
        groupCounter += 1;
        const groupName = `leap-accordion-${groupCounter}`;
        accordion.querySelectorAll('details.leap-accordion__item').forEach((item) => {
          if (item.closest('.leap-accordion') === accordion) {
            item.setAttribute('name', groupName);
          }
        });
      });

      once('leap-accordion-hash', 'html').forEach(() => {
        openForHash(window.location.hash);
        window.addEventListener('hashchange', () => openForHash(window.location.hash));
        document.addEventListener('click', (event) => {
          const link = event.target.closest('a[href*="#"]');
          if (
            !link ||
            !link.hash ||
            link.pathname !== window.location.pathname ||
            link.search !== window.location.search
          ) {
            return;
          }
          openForHash(link.hash);
        });
      });
    },
  };
})(Drupal, once);
