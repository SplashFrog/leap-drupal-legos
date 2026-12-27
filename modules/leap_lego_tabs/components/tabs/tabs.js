/**
 * @file
 * Progressive ARIA tabs enhancement and fragment-link reveal for leap-tabs.
 */
((Drupal, once) => {
  let groupCounter = 0;

  /**
   * Selects the tab at index inside a leap-tabs group.
   */
  const selectTab = (tabs, panels, index, moveFocus) => {
    tabs.forEach((tab, i) => {
      const active = i === index;
      tab.setAttribute('aria-selected', String(active));
      tab.tabIndex = active ? 0 : -1;
      panels[i].hidden = !active;
    });
    if (moveFocus && tabs[index]) {
      tabs[index].focus();
    }
  };

  /**
   * Activates any hidden tab panels containing the element targeted by hash.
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

    let switched = false;
    let panel = target.closest('section.leap-tabs__panel');
    while (panel) {
      if (panel.hidden) {
        const tabId = panel.getAttribute('aria-labelledby');
        const tab = tabId ? document.getElementById(tabId) : null;
        if (tab) {
          tab.click();
          switched = true;
        }
      }
      panel = panel.parentElement
        ? panel.parentElement.closest('section.leap-tabs__panel')
        : null;
    }

    if (switched) {
      target.scrollIntoView();
    }
  };

  Drupal.behaviors.leapLegoTabs = {
    attach(context) {
      once('leap-tabs', '.leap-tabs', context).forEach((root) => {
        if (root.dataset.leapTabsPreview === 'true') {
          return;
        }

        const panels = Array.from(root.querySelectorAll('section.leap-tabs__panel')).filter(
          (panel) => panel.closest('.leap-tabs') === root,
        );
        if (panels.length === 0) {
          return;
        }

        groupCounter += 1;
        const groupId = groupCounter;

        const tablist = document.createElement('div');
        tablist.className = 'leap-tabs__list';
        tablist.setAttribute('role', 'tablist');
        if (root.dataset.leapTabsLabel) {
          tablist.setAttribute('aria-label', root.dataset.leapTabsLabel);
        }

        const tabs = panels.map((panel, index) => {
          const heading = panel.querySelector(':scope > .leap-tabs__heading');
          const label = heading ? heading.textContent.trim() : '';
          if (heading) {
            heading.hidden = true;
          }

          const tabId = `leap-tabs-${groupId}-tab-${index + 1}`;
          const panelId = `leap-tabs-${groupId}-panel-${index + 1}`;

          const button = document.createElement('button');
          button.type = 'button';
          button.className = 'leap-tabs__tab';
          button.id = tabId;
          button.setAttribute('role', 'tab');
          button.setAttribute('aria-controls', panelId);
          button.textContent = label;

          panel.id = panelId;
          panel.setAttribute('role', 'tabpanel');
          panel.setAttribute('aria-labelledby', tabId);
          panel.tabIndex = 0;

          tablist.appendChild(button);
          return button;
        });

        tabs.forEach((button, index) => {
          button.addEventListener('click', () => selectTab(tabs, panels, index, false));
          button.addEventListener('keydown', (event) => {
            let next = -1;
            if (event.key === 'ArrowRight') {
              next = (index + 1) % tabs.length;
            } else if (event.key === 'ArrowLeft') {
              next = (index - 1 + tabs.length) % tabs.length;
            } else if (event.key === 'Home') {
              next = 0;
            } else if (event.key === 'End') {
              next = tabs.length - 1;
            }
            if (next >= 0) {
              event.preventDefault();
              selectTab(tabs, panels, next, true);
            }
          });
        });

        root.prepend(tablist);
        root.classList.add('leap-tabs--enhanced');
        // Keep 2.x default: the first tab is selected initially.
        selectTab(tabs, panels, 0, false);
      });

      once('leap-tabs-hash', 'html').forEach(() => {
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
