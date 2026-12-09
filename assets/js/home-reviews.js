/* Local review layout: native scrolling, no autoplay or extra slider dependency. */
(() => {
  'use strict';
  function init(root) {
    if (root.dataset.reviewsReady) return;
    root.dataset.reviewsReady = '1';
    const track = root.querySelector('.jd-reviews__track');
    const cards = [...track.children];
    const controls = root.querySelector('.jd-reviews__controls');
    const previous = root.querySelector('[data-reviews-prev]');
    const next = root.querySelector('[data-reviews-next]');
    const dots = root.querySelector('.jd-reviews__dots');
    const status = root.querySelector('[data-reviews-status]');
    let positions = [];
    let page = 0;
    function sync() {
      page = positions.reduce((best, x, i) => Math.abs(x - track.scrollLeft) < Math.abs(positions[best] - track.scrollLeft) ? i : best, 0);
      previous.disabled = page === 0;
      next.disabled = page === positions.length - 1;
      [...dots.children].forEach((dot, i) => dot.setAttribute('aria-current', String(i === page)));
      status.textContent = document.documentElement.lang.startsWith('ru') ? `Страница ${page + 1} из ${positions.length}` : `Puslapis ${page + 1} iš ${positions.length}`;
    }
    function go(index) {
      index = Math.max(0, Math.min(positions.length - 1, index));
      track.scrollTo({left: positions[index], behavior: matchMedia('(prefers-reduced-motion: reduce)').matches ? 'instant' : 'smooth'});
    }
    function layout() {
      const gap = parseFloat(getComputedStyle(track).columnGap) || 0;
      const step = cards[0].getBoundingClientRect().width + gap;
      const visible = Math.max(1, Math.round((track.clientWidth + gap) / step));
      const max = Math.max(0, track.scrollWidth - track.clientWidth);
      positions = [];
      for (let i = 0; i < cards.length; i += visible) positions.push(Math.min(i * step, max));
      positions = [...new Set(positions)];
      dots.replaceChildren();
      positions.forEach((_, i) => {
        const dot = document.createElement('button');
        dot.type = 'button';
        dot.className = 'jd-reviews__dot';
        dot.setAttribute('aria-label', document.documentElement.lang.startsWith('ru') ? `Показать страницу отзывов ${i + 1}` : `Rodyti atsiliepimų puslapį ${i + 1}`);
        dot.setAttribute('aria-controls', track.id);
        dot.addEventListener('click', () => go(i));
        dots.append(dot);
      });
      controls.hidden = positions.length < 2;
      sync();
    }
    previous.addEventListener('click', () => go(page - 1));
    next.addEventListener('click', () => go(page + 1));
    track.addEventListener('keydown', (event) => {
      const actions = {ArrowLeft: page - 1, ArrowRight: page + 1, Home: 0, End: positions.length - 1};
      if (event.key in actions) { event.preventDefault(); go(actions[event.key]); }
    });
    track.addEventListener('scroll', sync, {passive: true});
    new ResizeObserver(layout).observe(track);
    root.classList.add('jd-reviews--ready');
    layout();
  }
  const start = () => document.querySelectorAll('[data-jd-reviews]').forEach(init);
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start);
  else start();
  // Savoy can replace the shop content after a filter/navigation request.
  document.addEventListener('nm_shop_updated', start);
})();
