/**
 * @file
 * Swaps YouTube video facade for a privacy-enhanced iframe on user click.
 */
((Drupal, once) => {
  const ID_PATTERN = /^[A-Za-z0-9_-]{11}$/;

  Drupal.behaviors.leapLegoVideo = {
    attach(context) {
      once('leap-video', '.leap-video__trigger[data-youtube-id]', context).forEach((trigger) => {
        const wrapper = trigger.closest('.leap-video');
        if (wrapper && wrapper.dataset.leapVideoPreview === 'true') {
          return;
        }

        trigger.addEventListener('click', (event) => {
          const id = trigger.dataset.youtubeId || '';
          if (!ID_PATTERN.test(id) || event.ctrlKey || event.metaKey || event.shiftKey) {
            return;
          }

          event.preventDefault();
          const title = trigger.dataset.videoTitle || Drupal.t('YouTube video');
          const player = document.createElement('div');
          player.className = 'leap-video__player';

          const iframe = document.createElement('iframe');
          iframe.className = 'leap-video__iframe';
          iframe.src = `https://www.youtube-nocookie.com/embed/${id}?autoplay=1&rel=0`;
          iframe.title = title;
          iframe.allow = 'accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture';
          iframe.allowFullscreen = true;
          // YouTube refuses to play when it gets no referrer.
          iframe.referrerPolicy = 'strict-origin-when-cross-origin';
          iframe.tabIndex = -1;

          player.appendChild(iframe);
          trigger.replaceWith(player);
          iframe.focus();
        });
      });
    },
  };
})(Drupal, once);
