"""Verify scroll-linked decoration without moving controls or changing reduced-motion layouts."""
import argparse
from urllib.parse import urlparse

from playwright.sync_api import expect, sync_playwright


def settle(page):
    page.evaluate('() => new Promise(resolve => requestAnimationFrame(() => requestAnimationFrame(resolve)))')


def state(page):
    return page.evaluate('''() => ({
        scroll: scrollY,
        height: document.documentElement.scrollHeight,
        width: document.documentElement.scrollWidth,
        layers: [...document.querySelectorAll('.parallax-photo, .parallax-surface')].map(el => ({
            y: el.style.getPropertyValue('--parallax-y'),
            visible: el.getBoundingClientRect().bottom > 0 && el.getBoundingClientRect().top < innerHeight,
        })),
        controls: [...document.querySelectorAll('h1, main a, main button, main input, main select, main textarea')]
            .filter(el => el.getClientRects().length).map(el => {
                const r = el.getBoundingClientRect();
                return [r.x, r.y + scrollY, r.width, r.height];
            }),
    })''')


def test_routes(browser, url, width):
    context = browser.new_context(viewport={'width': width, 'height': 700}, reduced_motion='no-preference')
    page = context.new_page()
    errors = []
    page.on('pageerror', lambda error: errors.append(str(error)))
    routes = ['/', '/profil', '/kontak', '/penerimaan', '/berita', '/pengumuman', '/agenda',
              '/berita/anggota-pramuka-menerima-sertifikat',
              '/pengumuman/pertemuan-orang-tua-siswa-kelas-x', '/agenda/rapat-komite-sekolah',
              '/tidak-ada', '/admin/login', '/admin/publikasi', '/admin/publikasi/buat',
              '/admin/publikasi/1/edit', '/admin/publikasi/1/hapus',
              '/guru/login', '/guru', '/guru/kelas', '/guru/jadwal/tambah',
              '/guru/pertemuan/1/absensi', '/guru/pertemuan/2/absensi', '/guru/rekap', '/guru/notifikasi']
    for path in routes:
        response = page.goto(url + path)
        assert response.status == (404 if path == '/tidak-ada' else 200), path
        page.evaluate('() => document.fonts.ready')
        settle(page)
        expect(page.locator('html')).to_have_class('parallax-on')
        before = state(page)
        assert any(layer['visible'] and layer['y'] for layer in before['layers']), path
        page.evaluate('scrollTo(0, 80)')
        settle(page)
        after = state(page)
        assert before['height'] == after['height'] and after['width'] <= width, path
        assert before['controls'] == after['controls'], (path, 'Controls shifted in document')
        if after['scroll'] > 0:
            assert any(a['y'] != b['y'] for a, b in zip(before['layers'], after['layers'])), path
        for layer in after['layers']:
            if layer['y']:
                assert abs(float(layer['y'].removesuffix('px'))) <= (10 if width <= 900 else 24)
        assert page.evaluate('''() => [...document.querySelectorAll('.parallax-image')].every(image => {
            const photo = image.getBoundingClientRect(), host = image.parentElement.getBoundingClientRect();
            return photo.top <= host.top + 1 && photo.bottom >= host.bottom - 1
                && photo.left <= host.left + 1 && photo.right >= host.right - 1;
        })'''), (path, 'Uncovered photo edge')
        page.emulate_media(reduced_motion='reduce')
        settle(page)
        expect(page.locator('html')).not_to_have_class('parallax-on')
        assert all(not layer['y'] for layer in state(page)['layers'])
        assert page.locator('.parallax-image').evaluate_all('els => els.every(el => getComputedStyle(el).transform === "none")')
        page.emulate_media(reduced_motion='no-preference')
        settle(page)
        expect(page.locator('html')).to_have_class('parallax-on')
    page.emulate_media(media='print')
    settle(page)
    expect(page.locator('html')).not_to_have_class('parallax-on')
    page.emulate_media(media='screen')
    settle(page)
    expect(page.locator('html')).to_have_class('parallax-on')
    page.goto(url + '/admin/login')
    page.locator('#email').fill('operator@example.test')
    page.locator('#password').fill('demo')
    page.get_by_role('button', name='Tampilkan kata sandi').click()
    expect(page.locator('#password')).to_have_attribute('type', 'text')
    assert not errors, errors
    context.close()
    print(f'{width}px: 24 halaman, gerak scroll, batas foto, kontrol stabil, reduced-motion dan cetak lulus.', flush=True)


def static_layouts(browser, url):
    snapshots = []
    for options in [{'java_script_enabled': False}, {'reduced_motion': 'reduce'}]:
        context = browser.new_context(viewport={'width': 390, 'height': 700}, **options)
        page = context.new_page()
        pages = []
        for path in ['/', '/admin/login', '/guru/login']:
            page.goto(url + path)
            page.evaluate('() => document.fonts.ready')
            # Navigation enhancement differs with JS; compare just the photo's own geometry.
            pages.append(page.locator('.hero-media > img, .login-photo').evaluate('el => [el.clientWidth, el.clientHeight, getComputedStyle(el).transform]'))
            expect(page.locator('html')).not_to_have_class('parallax-on')
        snapshots.append(pages)
        context.close()
    assert snapshots[0] == snapshots[1]
    print('Tanpa JavaScript dan reduced-motion: foto statis memiliki geometri yang sama.')


def text_and_transitions(browser, url):
    context = browser.new_context(viewport={'width': 390, 'height': 700}, reduced_motion='no-preference')
    context.add_init_script('''
        window.maskEvents = [];
        document.addEventListener('animationstart', event => {
            if (event.animationName === 'text-mask-in') window.maskEvents.push(event.target.textContent.trim());
        });
        window.transitionObserved = false;
        window.addEventListener('pagereveal', event => {
            window.transitionObserved = Boolean(event.viewTransition);
        });
    ''')
    page = context.new_page()
    errors = []
    page.on('pageerror', lambda error: errors.append(str(error)))
    page.goto(url)
    page.wait_for_function('window.maskEvents.some(text => text.includes("SMA Negeri 9"))')
    heading = page.get_by_role('heading', level=1)
    expect(heading).to_have_text('SMA Negeri 9 Takalar')
    page.wait_for_function('!document.querySelector("h1").classList.contains("text-mask-in")')
    expect(heading).to_have_css('clip-path', 'none')
    about = page.get_by_role('heading', name='Tentang sekolah', exact=True)
    about.scroll_into_view_if_needed()
    page.wait_for_function('window.maskEvents.includes("Tentang sekolah")')
    page.wait_for_function('!document.querySelector(".about:has(h2.text-mask-in)")')
    count = page.evaluate('window.maskEvents.filter(text => text === "Tentang sekolah").length')
    page.evaluate('scrollTo(0,0)')
    about.scroll_into_view_if_needed()
    page.wait_for_timeout(100)
    assert page.evaluate('window.maskEvents.filter(text => text === "Tentang sekolah").length') == count == 1
    page.locator('.about:visible').get_by_role('link', name='Baca profil sekolah').click()
    page.wait_for_url(url + '/profil')
    expect(page.get_by_role('heading', level=1)).to_have_text('Profil sekolah')
    if page.evaluate('"onpagereveal" in window'):
        page.wait_for_function('window.transitionObserved')
    page.go_back()
    expect(page.get_by_role('heading', level=1)).to_have_text('SMA Negeri 9 Takalar')
    page.go_forward()
    expect(page.get_by_role('heading', level=1)).to_have_text('Profil sekolah')
    page.emulate_media(reduced_motion='reduce')
    settle(page)
    assert page.locator('.text-mask-in').count() == 0
    page.get_by_role('link', name='Masuk guru', exact=True).click()
    page.wait_for_url(url + '/guru/login')
    assert page.evaluate('getComputedStyle(document.documentElement, "::view-transition-new(root)").animationName') == 'none'
    assert page.evaluate('window.maskEvents.length') == 0
    page.emulate_media(reduced_motion='no-preference')
    page.goto(url + '/guru/pertemuan/1/absensi')
    page.locator('#status-1').select_option('present')
    dialogs = []
    def cancel_navigation(dialog):
        dialogs.append(dialog.type)
        dialog.dismiss()
    page.once('dialog', cancel_navigation)
    page.get_by_role('link', name='Batal', exact=True).click()
    assert dialogs == ['beforeunload']
    assert page.url.endswith('/guru/pertemuan/1/absensi')
    expect(page.locator('#status-1')).to_have_value('present')
    page.get_by_role('button', name='Isi yang kosong: Hadir').click()
    with page.expect_response(lambda response: response.request.method == 'POST') as pending:
        page.get_by_role('button', name='Simpan absensi', exact=True).click()
    assert pending.value.status == 501
    expect(page.get_by_role('heading', level=1)).to_have_text('Backend absensi belum tersambung')
    page.emulate_media(media='print')
    settle(page)
    assert page.locator('.text-mask-in').count() == 0
    assert not errors, errors
    context.close()
    print('Masking sekali, navigasi native/transisi, Back/Forward, reduced-motion dan form belum disimpan lulus.')


if __name__ == '__main__':
    parser = argparse.ArgumentParser()
    parser.add_argument('--url', default='http://127.0.0.1:8793')
    url = parser.parse_args().url.rstrip('/')
    assert urlparse(url).hostname in ['localhost', '127.0.0.1', '::1']
    with sync_playwright() as pw:
        browser = pw.chromium.launch(channel='chrome', headless=True)
        for width in [1440, 390, 320]:
            test_routes(browser, url, width)
        static_layouts(browser, url)
        text_and_transitions(browser, url)
        browser.close()
