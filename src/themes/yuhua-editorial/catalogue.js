(() => {
    'use strict';
    const page = document.querySelector('.cat-page');
    if (!page) return;
    const reduced = matchMedia('(prefers-reduced-motion: reduce)');
    const language = document.documentElement.lang.split('-')[0];

    const reveals = page.querySelectorAll('[data-cat-reveal]');
    if ('IntersectionObserver' in window) {
        const observer = new IntersectionObserver(entries => {
            entries.forEach(entry => {
                if (entry.isIntersecting) {
                    entry.target.classList.add('cat-visible');
                    observer.unobserve(entry.target);
                }
            });
        }, {threshold: 0.08});
        reveals.forEach(element => observer.observe(element));
        page.classList.add('cat-animate');
    }

    const slideshow = page.querySelector('.cat-slideshow');
    if (slideshow) {
        const slides = [...slideshow.querySelectorAll('.cat-slide')];
        const controls = slideshow.querySelector('.cat-slide-controls');
        if (controls) {
            controls.hidden = false;
            const dots = [...controls.querySelectorAll('[data-slide]')];
            const toggle = controls.querySelector('.cat-autoplay');
            let current = 0;
            let paused = reduced.matches;
            let timer;
            function show(index) {
                current = index;
                slides.forEach((slide, position) => {
                    const active = position === current;
                    slide.classList.toggle('is-active', active);
                    slide.setAttribute('aria-hidden', String(!active));
                    slide.tabIndex = active ? 0 : -1;
                    dots[position].setAttribute('aria-pressed', String(active));
                });
            }
            function schedule() {
                clearInterval(timer);
                if (!paused && !document.hidden && !slideshow.matches(':hover') && !slideshow.contains(document.activeElement)) {
                    timer = setInterval(() => show((current + 1) % slides.length), 5000);
                }
            }
            function setPaused(value) {
                paused = value;
                toggle.textContent = paused ? '▶' : 'Ⅱ';
                const labels = {ar: ['إيقاف العرض مؤقتًا', 'تشغيل العرض'], zh: ['暂停轮播', '播放轮播']};
                toggle.setAttribute('aria-label', (labels[language] || ['Pause slideshow','Play slideshow'])[Number(paused)]);
                schedule();
            }
            dots.forEach((dot, index) => dot.addEventListener('click', () => {
                show(index);
                setPaused(true);
            }));
            toggle.addEventListener('click', () => setPaused(!paused));
            slideshow.addEventListener('mouseenter', schedule);
            slideshow.addEventListener('mouseleave', schedule);
            slideshow.addEventListener('focusin', schedule);
            slideshow.addEventListener('focusout', () => setTimeout(schedule, 0));
            document.addEventListener('visibilitychange', schedule);
            reduced.addEventListener('change', () => setPaused(reduced.matches));
            setPaused(paused);
        }
    }

    const rail = page.querySelector('.cat-product-rail');
    const cards = [...rail.querySelectorAll('.cat-product-card')];
    const filters = page.querySelector('.cat-filters');
    const actions = page.querySelector('.cat-carousel-actions');
    const previous = actions.querySelector('.cat-previous');
    const next = actions.querySelector('.cat-next');
    const progress = page.querySelector('.cat-scroll-progress');
    const count = page.querySelector('.cat-model-count');
    actions.hidden = false;
    progress.hidden = false;

    function updateRail() {
        const distance = rail.scrollWidth - rail.clientWidth;
        actions.hidden = distance <= 2;
        progress.hidden = distance <= 2;
        page.querySelector('.cat-rail-hint').hidden = distance <= 2;
        progress.value = distance > 0 ? rail.scrollLeft / distance : 1;
        previous.disabled = rail.scrollLeft < 2;
        next.disabled = rail.scrollLeft >= distance - 2;
    }
    function move(direction) {
        const card = cards.find(item => !item.hidden);
        const distance = card ? card.getBoundingClientRect().width : rail.clientWidth;
        rail.scrollBy({left: direction * distance, behavior: reduced.matches ? 'instant' : 'smooth'});
    }
    previous.addEventListener('click', () => move(-1));
    next.addEventListener('click', () => move(1));
    rail.addEventListener('scroll', updateRail, {passive:true});
    rail.addEventListener('wheel', event => {
        if (event.ctrlKey || Math.abs(event.deltaX) >= Math.abs(event.deltaY)) return;
        const distance = rail.scrollWidth - rail.clientWidth;
        const canMove = event.deltaY > 0 ? rail.scrollLeft < distance - 2 : rail.scrollLeft > 2;
        if (!canMove) return;
        event.preventDefault();
        const pixels = event.deltaY * (event.deltaMode === 1 ? 16 : event.deltaMode === 2 ? rail.clientWidth : 1);
        rail.scrollLeft += pixels;
    }, {passive:false});
    if ('ResizeObserver' in window) new ResizeObserver(updateRail).observe(rail);
    window.addEventListener('resize', updateRail, {passive:true});
    if (filters) {
        filters.hidden = false;
        const buttons = [...filters.querySelectorAll('button')];
        buttons.forEach(button => button.addEventListener('click', () => {
            const family = button.dataset.filter;
            buttons.forEach(item => item.setAttribute('aria-pressed', String(item === button)));
            cards.forEach(card => {
                card.hidden = family !== 'all' && card.dataset.family !== family;
                if (!card.hidden) card.classList.add('cat-visible');
            });
            const visibleCount = cards.filter(card => !card.hidden).length;
            const unit = language === 'zh' ? '款' : language === 'ar' ? (visibleCount > 2 && visibleCount <= 10 ? 'طرازات' : 'طراز') : (visibleCount === 1 ? 'model' : 'models');
            count.textContent = visibleCount + ' ' + unit;
            rail.scrollLeft = 0;
            updateRail();
        }));
    }
    updateRail();
})();
