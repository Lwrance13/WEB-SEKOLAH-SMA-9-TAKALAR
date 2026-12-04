'use strict';

if (window.lucide) window.lucide.createIcons();

const menuButton = document.querySelector('[data-menu-toggle]');
if (menuButton) {
    const menu = document.getElementById(menuButton.getAttribute('aria-controls'));
    const breakpoint = window.matchMedia('(max-width: 900px)');
    const setMenu = open => {
        menu.hidden = !open;
        menuButton.setAttribute('aria-expanded', String(open));
        menuButton.setAttribute('aria-label', open ? 'Tutup menu' : 'Buka menu');
    };
    const syncMenu = () => {
        menuButton.hidden = !breakpoint.matches;
        setMenu(!breakpoint.matches);
    };
    menuButton.addEventListener('click', () => setMenu(menu.hidden));
    breakpoint.addEventListener('change', syncMenu);
    syncMenu();
}

const reveal = document.querySelector('[data-reveal-password]');
if (reveal) {
    reveal.hidden = false;
    reveal.addEventListener('click', () => {
        const password = document.getElementById('password');
        const show = password.type === 'password';
        password.type = show ? 'text' : 'password';
        reveal.setAttribute('aria-pressed', String(show));
        reveal.setAttribute('aria-label', show ? 'Sembunyikan kata sandi' : 'Tampilkan kata sandi');
    });
}

const contentForm = document.getElementById('form-konten');
let dirty = false;
if (contentForm) {
    const type = document.getElementById('f-type');
    const details = document.getElementById('detail-agenda');
    const updateAgenda = () => {
        const isEvent = type.value === 'event';
        details.hidden = !isEvent;
        details.disabled = !isEvent;
        document.getElementById('f-event_date').required = isEvent;
    };
    type.addEventListener('change', updateAgenda);
    contentForm.addEventListener('input', () => { dirty = true; });
    contentForm.addEventListener('change', () => { dirty = true; });
    updateAgenda();
}

const preventUnsavedAction = event => {
    if (!dirty) return false;
    event.preventDefault();
    const message = document.getElementById('galat-belum-disimpan');
    message.hidden = false;
    message.scrollIntoView({block: 'center'});
    return true;
};
document.querySelectorAll('[data-status-change]').forEach(form => {
    form.addEventListener('submit', preventUnsavedAction);
});

const dialog = document.getElementById('hapus-dialog');
let opener;
document.querySelectorAll('[data-confirm-delete]').forEach(link => {
    link.addEventListener('click', event => {
        if (preventUnsavedAction(event)) return;
        if (!dialog || typeof dialog.showModal !== 'function') return;
        event.preventDefault();
        opener = link;
        dialog.querySelector('[data-delete-title]').textContent = link.dataset.deleteTitle;
        dialog.querySelector('[data-delete-form]').action = link.dataset.deleteAction;
        dialog.showModal();
    });
});
if (dialog) {
    dialog.querySelector('[data-close-dialog]').addEventListener('click', () => dialog.close());
    dialog.addEventListener('keydown', event => {
        if (event.key !== 'Tab') return;
        const buttons = dialog.querySelectorAll('button:not(:disabled)');
        const first = buttons[0];
        const last = buttons[buttons.length - 1];
        if (event.shiftKey && document.activeElement === first) {
            event.preventDefault();
            last.focus();
        } else if (!event.shiftKey && document.activeElement === last) {
            event.preventDefault();
            first.focus();
        }
    });
    dialog.addEventListener('close', () => opener?.focus());
}

document.querySelectorAll('form[data-confirm]').forEach(form => {
    form.addEventListener('submit', event => {
        if (!window.confirm(form.dataset.confirm)) event.preventDefault();
    });
});

document.querySelector('[data-error-summary]')?.focus();
