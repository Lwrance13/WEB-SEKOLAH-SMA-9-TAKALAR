'use strict';

(() => {
    const reduced = window.matchMedia('(prefers-reduced-motion: reduce)');
    const small = window.matchMedia('(max-width: 900px)');
    const print = window.matchMedia('print');
    const layers = [];
    document.querySelectorAll('.hero-media, .login-visual').forEach(host => {
        const image = host.querySelector(':scope > img');
        if (!image) return;
        host.classList.add('parallax-photo');
        image.classList.add('parallax-image');
        layers.push({host, image});
    });
    document.querySelectorAll('.page-head, .admission, .site-foot, .sidebar, .admin-main, .notfound').forEach(host => {
        host.classList.add('parallax-surface');
        layers.push({host, image: null});
    });
    if (!layers.length) return;

    let frame = 0;
    let enabled = false;
    const render = () => {
        frame = 0;
        if (!enabled) return;
        const viewport = window.innerHeight;
        const limit = small.matches ? 10 : 24;
        const positions = layers.map(layer => ({...layer, rect: layer.host.getBoundingClientRect()}));
        positions.forEach(({host, image, rect}) => {
            if (!rect.height || rect.bottom < 0 || rect.top > viewport) return;
            const progress = Math.max(-1, Math.min(1, (viewport - 2 * rect.top - rect.height) / (viewport + rect.height)));
            host.style.setProperty('--parallax-y', `${(progress * limit).toFixed(2)}px`);
            // Overscan by the maximum travel so moving photos never reveal an empty edge.
            if (image) host.style.setProperty('--parallax-scale', String(1 + 2 * (limit + 1) / rect.height));
        });
    };
    const schedule = () => {
        if (enabled && !frame) frame = requestAnimationFrame(render);
    };
    const sync = () => {
        enabled = !reduced.matches && !print.matches && !document.hidden;
        document.documentElement.classList.toggle('parallax-on', enabled);
        if (frame) cancelAnimationFrame(frame);
        frame = 0;
        if (!enabled) {
            layers.forEach(({host}) => {
                host.style.removeProperty('--parallax-y');
                host.style.removeProperty('--parallax-scale');
            });
        } else {
            schedule();
        }
    };
    window.addEventListener('scroll', schedule, {passive: true});
    window.addEventListener('resize', schedule, {passive: true});
    window.addEventListener('pageshow', sync);
    document.addEventListener('visibilitychange', sync);
    reduced.addEventListener('change', sync);
    print.addEventListener('change', sync);
    small.addEventListener('change', schedule);
    if ('ResizeObserver' in window) {
        const observer = new ResizeObserver(schedule);
        layers.forEach(({host}) => observer.observe(host));
    }
    sync();
})();

(() => {
    const reduced = window.matchMedia('(prefers-reduced-motion: reduce)');
    const print = window.matchMedia('print');
    const headings = [...document.querySelectorAll('h1, h2, .hero .ribbon, .login-visual .ribbon')]
        .filter(element => !element.closest('[role="alert"], dialog') && !element.querySelector('a, button, input'));
    const seen = new WeakSet();
    let observer;
    const clear = () => headings.forEach(element => element.classList.remove('text-mask-in'));
    const sync = () => {
        observer?.disconnect();
        clear();
        if (reduced.matches || print.matches || !('IntersectionObserver' in window)) return;
        observer = new IntersectionObserver(entries => {
            entries.forEach(({target, isIntersecting}) => {
                if (!isIntersecting) return;
                observer.unobserve(target);
                if (seen.has(target)) return;
                seen.add(target);
                target.classList.add('text-mask-in');
            });
        }, {threshold: 0.15});
        headings.forEach(element => {
            if (!seen.has(element)) observer.observe(element);
        });
    };
    headings.forEach(element => {
        element.addEventListener('animationend', () => element.classList.remove('text-mask-in'));
        element.addEventListener('animationcancel', () => element.classList.remove('text-mask-in'));
    });
    reduced.addEventListener('change', sync);
    print.addEventListener('change', sync);
    window.addEventListener('pageshow', event => {
        if (event.persisted) sync();
    });
    sync();
})();
