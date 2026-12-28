(() => {
  'use strict';
  const page = document.querySelector('.ed-page');
  if (!page) return;
  const reduced = matchMedia('(prefers-reduced-motion: reduce)');
  const reveals = [...page.querySelectorAll('.ed-reveal')];
  if ('IntersectionObserver' in window && !reduced.matches) {
    const observer = new IntersectionObserver(entries => entries.forEach(entry => {
      if (entry.isIntersecting) { entry.target.classList.add('ed-visible'); observer.unobserve(entry.target); }
    }), {threshold: 0.08, rootMargin: '0px 0px 35px 0px'});
    reveals.forEach(el => {
      const rect = el.getBoundingClientRect();
      if (rect.top < innerHeight && rect.bottom > 0) el.classList.add('ed-visible');
      else observer.observe(el);
    });
    page.classList.add('ed-js');
    reduced.addEventListener('change', () => {
      if (reduced.matches) { reveals.forEach(el => el.classList.add('ed-visible')); observer.disconnect(); }
    });
  }
  const videos = [...page.querySelectorAll('.ed-video')];
  videos.forEach(video => {
    const figure = video.closest('.ed-film');
    const button = figure.querySelector('.ed-play');
    const error = figure.querySelector('.ed-video-error');
    button.hidden = false;
    button.addEventListener('click', () => {
      button.disabled = true;
      video.play().catch(() => { error.hidden = false; }).finally(() => { button.disabled = false; });
    });
    video.addEventListener('play', () => {
      button.hidden = true;
      error.hidden = true;
      videos.forEach(other => { if (other !== video) other.pause(); });
    });
    video.addEventListener('ended', () => { button.hidden = false; });
    video.addEventListener('error', () => { button.hidden = true; error.hidden = false; });
  });
  let queued = false;
  const processes = [...page.querySelectorAll('.ed-process')];
  function updateProgress() {
    queued = false;
    processes.forEach(el => {
      const rect = el.getBoundingClientRect();
      const progress = reduced.matches ? 1 : Math.max(0, Math.min(1, (innerHeight * .85 - rect.top) / Math.max(rect.height * .65, 1)));
      el.style.setProperty('--ed-progress', progress.toFixed(3));
    });
  }
  if (processes.length) {
    addEventListener('scroll', () => { if (!queued) { queued = true; requestAnimationFrame(updateProgress); } }, {passive:true});
    addEventListener('resize', updateProgress);
    reduced.addEventListener('change', updateProgress);
    updateProgress();
  }
  const request = page.querySelector('.yh-form textarea[name="request"]');
  if (request && !request.value && page.dataset.inquiryPrompt) request.value = page.dataset.inquiryPrompt;
  page.querySelectorAll('[role="tablist"]').forEach(tablist => {
    const tabs = [...tablist.querySelectorAll('[role="tab"]')];
    function select(tab, focus=false) {
      tabs.forEach(item => {
        const active = item === tab;
        item.setAttribute('aria-selected', String(active));
        item.tabIndex = active ? 0 : -1;
        const panel = document.getElementById(item.getAttribute('aria-controls'));
        if (panel) panel.hidden = !active;
      });
      if (focus) tab.focus();
    }
    tabs.forEach((tab, i) => {
      tab.addEventListener('click', () => select(tab));
      tab.addEventListener('keydown', event => {
        const next = {ArrowRight:(i+1)%tabs.length,ArrowLeft:(i+tabs.length-1)%tabs.length,Home:0,End:tabs.length-1}[event.key];
        if (next !== undefined) { event.preventDefault(); select(tabs[next], true); }
      });
    });
  });
})();
