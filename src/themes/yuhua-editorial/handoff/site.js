(() => {
    const nav = document.querySelector('#handoff-nav');
    const burger = document.querySelector('.burger');
    const categories = nav.querySelector('.nav-products');
    const toggle = categories.querySelector('.dd-toggle');
    const dropdown = categories.querySelector('.dd');
    const desktop = matchMedia('(min-width: 981px)');
    function showCategories(open) {
        if (!toggle) return;
        toggle.setAttribute('aria-expanded', String(open));
        dropdown.hidden = !open;
    }
    function showNavigation(open) {
        burger.setAttribute('aria-expanded', String(open));
        nav.classList.toggle('open', open);
        if (!open) showCategories(false);
    }
    burger.addEventListener('click', () => showNavigation(!nav.classList.contains('open')));
    toggle?.addEventListener('click', () => showCategories(dropdown.hidden));
    categories.addEventListener('pointerenter', event => {
        if (desktop.matches && event.pointerType === 'mouse') showCategories(true);
    });
    categories.addEventListener('pointerleave', event => {
        if (desktop.matches && event.pointerType === 'mouse' && !categories.matches(':focus-within')) showCategories(false);
    });
    categories.addEventListener('focusout', event => {
        if (!categories.contains(event.relatedTarget)) showCategories(false);
    });
    document.addEventListener('pointerdown', event => {
        if (!categories.contains(event.target)) showCategories(false);
    });
    document.addEventListener('keydown', event => {
        if (event.key !== 'Escape') return;
        if (dropdown && !dropdown.hidden) {
            showCategories(false);
            toggle.focus();
        } else if (nav.classList.contains('open')) {
            showNavigation(false);
            burger.focus();
        }
    });
    desktop.addEventListener('change', () => showNavigation(false));
    document.querySelectorAll('.language-list a').forEach(link => { link.hash = location.hash; });

    const form = document.querySelector('#lform');
    if (form) {
        const initial = new Map();
        for (const field of form.querySelectorAll('[data-label-field]')) {
            const output = document.querySelector('[data-label-output="' + field.dataset.labelField + '"]');
            initial.set(field, output.textContent);
            field.addEventListener('input', () => { output.textContent = field.value.trim() || initial.get(field); });
        }
    }

    const track = document.querySelector('.handoff-track');
    if (!track) return;
    const carousel = track.closest('.hero');
    const slides = [...track.querySelectorAll('.handoff-slide')];
    const controls = carousel.querySelector('.handoff-carousel-controls');
    const dots = [...controls.querySelectorAll('[data-carousel-index]')];
    const video = track.querySelector('video');
    const reduced = matchMedia('(prefers-reduced-motion: reduce)');
    let active = 0;
    function moveTo(index) {
        const target = (index + slides.length) % slides.length;
        track.scrollTo({left: target * track.clientWidth, behavior: reduced.matches ? 'instant' : 'smooth'});
    }
    function update(index) {
        active = index;
        slides.forEach((slide, position) => {
            slide.inert = position !== index;
            slide.setAttribute('aria-hidden', String(position !== index));
            if (position === index) dots[position].setAttribute('aria-current', 'true');
            else dots[position].removeAttribute('aria-current');
        });
        if (index > 0) video.pause();
    }
    track.addEventListener('scroll', () => {
        const index = Math.round(track.scrollLeft / track.clientWidth);
        if (index !== active && slides[index]) update(index);
    }, {passive: true});
    controls.hidden = false;
    dots.forEach((dot, index) => dot.addEventListener('click', () => moveTo(index)));
    controls.querySelectorAll('[data-carousel-step]').forEach(button => {
        button.addEventListener('click', () => moveTo(active + Number(button.dataset.carouselStep)));
    });
    carousel.addEventListener('keydown', event => {
        if (!['ArrowLeft', 'ArrowRight'].includes(event.key) || event.target.closest('video')) return;
        event.preventDefault();
        moveTo(active + (event.key === 'ArrowLeft' ? -1 : 1));
    });
    let start;
    track.addEventListener('pointerdown', event => {
        if (event.pointerType !== 'mouse' || event.button !== 0 || event.target.closest('a,button,video')) return;
        start = {x: event.clientX, left: track.scrollLeft, index: active};
        track.setPointerCapture(event.pointerId);
        track.classList.add('is-dragging');
    });
    track.addEventListener('pointermove', event => {
        if (start) track.scrollLeft = start.left + start.x - event.clientX;
    });
    track.addEventListener('pointerup', event => {
        if (!start) return;
        const distance = start.x - event.clientX;
        track.classList.remove('is-dragging');
        moveTo(start.index + (Math.abs(distance) > 45 ? Math.sign(distance) : 0));
        start = null;
    });
    track.addEventListener('lostpointercapture', () => {
        track.classList.remove('is-dragging');
        start = null;
    });
    track.querySelectorAll('img').forEach(img => { img.draggable = false; });
    if (!reduced.matches) video.play().catch(() => {});
})();
