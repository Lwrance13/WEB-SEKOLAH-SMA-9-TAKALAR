'use strict';

if (window.lucide) window.lucide.createIcons();

const menuButton = document.querySelector('[data-site-menu]');
if (menuButton) {
    const menu = document.getElementById(menuButton.getAttribute('aria-controls'));
    const mobile = window.matchMedia('(max-width: 1060px)');
    const setOpen = open => {
        menu.hidden = !open;
        menuButton.setAttribute('aria-expanded', String(open));
        menuButton.setAttribute('aria-label', open ? 'Tutup menu' : 'Buka menu');
    };
    const sync = () => {
        menuButton.hidden = !mobile.matches;
        setOpen(!mobile.matches);
    };
    menuButton.addEventListener('click', () => setOpen(menu.hidden));
    menu.addEventListener('keydown', event => {
        if (event.key === 'Escape' && mobile.matches) {
            setOpen(false);
            menuButton.focus();
        }
    });
    mobile.addEventListener('change', sync);
    sync();
}

const pause = document.querySelector('[data-pause-highlights]');
if (pause) {
    const rail = document.getElementById(pause.getAttribute('aria-controls'));
    const reduced = window.matchMedia('(prefers-reduced-motion: reduce)');
    let paused = false;
    const sync = () => {
        rail.classList.toggle('is-animated', !reduced.matches && !paused);
        pause.hidden = reduced.matches;
        pause.setAttribute('aria-pressed', String(paused));
        pause.textContent = paused ? 'Lanjutkan sorotan' : 'Jeda sorotan';
    };
    pause.addEventListener('click', () => {
        paused = !paused;
        sync();
    });
    reduced.addEventListener('change', sync);
    sync();
}
