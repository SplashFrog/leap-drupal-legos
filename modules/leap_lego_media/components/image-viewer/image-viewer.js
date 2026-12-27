/**
 * @file
 * Shared native <dialog> image viewer for elements marked [data-image-viewer].
 */
((Drupal, once) => {
  let dialogEl = null;
  let lastTrigger = null;

  /**
   * Builds and appends the single page-level image viewer dialog once.
   */
  const getDialog = () => {
    if (dialogEl && dialogEl.isConnected) {
      return dialogEl;
    }

    const dialog = document.createElement('dialog');
    dialog.className = 'leap-image-viewer';
    dialog.setAttribute('aria-label', Drupal.t('Image viewer'));

    const inner = document.createElement('div');
    inner.className = 'leap-image-viewer__inner';

    const closeBtn = document.createElement('button');
    closeBtn.type = 'button';
    closeBtn.className = 'leap-image-viewer__close';
    closeBtn.setAttribute('aria-label', Drupal.t('Close image'));
    closeBtn.innerHTML =
      '<svg aria-hidden="true" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round"><path d="M6 6l12 12M18 6L6 18"/></svg>';

    const figure = document.createElement('figure');
    figure.className = 'leap-image-viewer__figure';

    const img = document.createElement('img');
    img.className = 'leap-image-viewer__img';
    img.alt = '';

    const caption = document.createElement('figcaption');
    caption.className = 'leap-image-viewer__caption';
    caption.hidden = true;

    figure.appendChild(img);
    figure.appendChild(caption);
    inner.appendChild(closeBtn);
    inner.appendChild(figure);
    dialog.appendChild(inner);
    document.body.appendChild(dialog);

    closeBtn.addEventListener('click', () => dialog.close());
    dialog.addEventListener('click', (event) => {
      if (event.target === dialog) {
        dialog.close();
      }
    });
    dialog.addEventListener('close', () => {
      if (lastTrigger && lastTrigger.isConnected) {
        lastTrigger.focus();
      }
      lastTrigger = null;
    });

    dialogEl = dialog;
    return dialog;
  };

  Drupal.behaviors.leapLegoImageViewer = {
    attach() {
      once('leap-image-viewer', 'html').forEach(() => {
        document.addEventListener('click', (event) => {
          const trigger = event.target.closest('[data-image-viewer]');
          if (!trigger || event.ctrlKey || event.metaKey || event.shiftKey) {
            return;
          }

          const src = trigger.dataset.imageViewerSrc || trigger.getAttribute('href');
          if (!src) {
            return;
          }

          event.preventDefault();
          const dialog = getDialog();
          if (typeof dialog.showModal !== 'function') {
            window.location.href = src;
            return;
          }

          const img = dialog.querySelector('.leap-image-viewer__img');
          const caption = dialog.querySelector('.leap-image-viewer__caption');
          const captionText = trigger.dataset.imageViewerCaption || '';

          img.src = src;
          img.alt = trigger.dataset.imageViewerAlt || '';
          caption.textContent = captionText;
          caption.hidden = captionText === '';

          lastTrigger = trigger;
          dialog.showModal();
        });
      });
    },
  };
})(Drupal, once);
