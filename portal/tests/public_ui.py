"""Uji frontend publik Blade pada pratinjau lokal, bukan database produksi."""
import argparse
from urllib.parse import urlparse

from playwright.sync_api import expect, sync_playwright


def layout_ok(page, width):
    assert page.evaluate('document.documentElement.scrollWidth <= innerWidth'), (width, page.url, 'overflow')
    assert page.locator('i[data-lucide]').count() == 0
    page.evaluate('''() => Promise.all([...document.images].map(image => {
        image.loading = 'eager';
        return image.decode();
    }))''')
    expect(page.get_by_role('heading', level=1)).to_have_count(1)


def home_layout_ok(page, width):
    expect(page.get_by_role('heading', name='Tentang sekolah', exact=True)).to_have_count(1)
    about = page.locator('.about:visible').bounding_box()
    hero = page.locator('.hero').bounding_box()
    image = page.locator('.hero-media').bounding_box()
    if width > 900:
        quick = page.locator('.quick').bounding_box()
        highlight = page.locator('.highlight').bounding_box()
        assert about['y'] >= quick['y'] + quick['height']
        assert about['y'] + about['height'] <= highlight['y'] + 1
        assert image['x'] == hero['x'] and image['width'] == hero['width']
        assert image['height'] == hero['height']
        for selector in ['.hero .ribbon', '.hero h1', '.hero p', '.hero .actions']:
            box = page.locator(selector).bounding_box()
            assert abs(box['x'] + box['width'] / 2 - width / 2) <= 1, selector
        assert page.locator('.hero').evaluate('el => getComputedStyle(el).backgroundImage') == 'none'
    else:
        board = page.locator('.board').bounding_box()
        admission = page.locator('.admission').bounding_box()
        assert about['y'] >= board['y'] + board['height'] - 1
        assert about['y'] + about['height'] <= admission['y'] + 1
        if width <= 680:
            assert image['height'] == 440
            assert page.locator('.hero-copy').evaluate('el => getComputedStyle(el).textAlign') == 'start'


def run(browser, url, width, height):
    context = browser.new_context(viewport={'width': width, 'height': height}, locale='id-ID')
    page = context.new_page()
    errors = []
    page.on('pageerror', lambda error: errors.append(str(error)))
    routes = ['/', '/profil', '/kontak', '/penerimaan', '/berita', '/pengumuman', '/agenda',
              '/berita/anggota-pramuka-menerima-sertifikat',
              '/pengumuman/pertemuan-orang-tua-siswa-kelas-x', '/agenda/rapat-komite-sekolah']
    for path in routes:
        assert page.goto(url + path).status == 200
        layout_ok(page, width)

    page.goto(url + '/')
    layout_ok(page, width)
    home_layout_ok(page, width)
    headings = page.locator('main h2:visible').all_text_contents()
    start = headings.index('Berita, kegiatan, dan organisasi')
    assert headings[start:start + 3] == ['Berita, kegiatan, dan organisasi', 'Berita terbaru', 'Pengumuman terbaru']
    section = page.get_by_role('region', name='Berita terbaru', exact=True)
    expect(section.get_by_role('heading', level=3)).to_have_text([
        '[DEMO] Anggota pramuka menerima sertifikat', '[DEMO] Purna tugas pasukan pengibar bendera'])
    cards = section.locator('.latest-card')
    first, second = [card.bounding_box() for card in cards.all()]
    if width <= 680:
        assert first['x'] == second['x'] and second['y'] >= first['y'] + first['height']
    else:
        assert first['y'] == second['y'] and second['x'] >= first['x'] + first['width']
    expect(page.locator('.about-photo:visible')).to_have_attribute('src', url + '/site/images/gerbang-depan.jpg')
    assert page.locator('.about-photo:visible').evaluate('(img) => img.naturalWidth / img.naturalHeight') == 4 / 3
    assert 'Jadwal layanan perpustakaan' not in page.locator('main').inner_text(), 'Draft leaked on homepage'
    assert 'Latihan upacara yang sudah selesai' not in page.locator('main').inner_text()
    cards.first.click()
    expect(page.get_by_role('heading', level=1)).to_have_text('[DEMO] Anggota pramuka menerima sertifikat')
    page.get_by_role('link', name='Kembali ke berita', exact=True).click()
    expect(page.get_by_role('heading', level=1)).to_have_text('Berita')
    page.get_by_role('navigation', name='Halaman daftar konten').get_by_role('link', name='Berikutnya').click()
    expect(page.locator('.news-card h2')).to_have_text(['[DEMO] Penyematan atribut kepada siswa baru'])

    page.goto(url + '/agenda')
    expect(page.locator('.event-title')).to_have_text([
        '[DEMO] Rapat komite sekolah', '[DEMO] Pembagian rapor semester ganjil'])
    assert 'Rencana rapat' not in page.locator('main').inner_text()
    assert 'Latihan upacara yang sudah selesai' not in page.locator('main').inner_text()
    assert page.goto(url + '/agenda/latihan-upacara-selesai').status == 200
    expect(page.get_by_role('heading', level=1)).to_have_text('[DEMO] Latihan upacara yang sudah selesai')

    for path in ['/pengumuman/jadwal-layanan-perpustakaan', '/berita/rencana-kegiatan',
                 '/agenda/rencana-rapat', '/berita/tidak-ada', '/pengumuman/anggota-pramuka-menerima-sertifikat',
                 '/halaman-tidak-ada']:
        assert page.goto(url + path).status == 404, path
        expect(page.get_by_role('heading', name='Halaman tidak ditemukan')).to_be_visible()
        layout_ok(page, width)

    for path, empty in [('/berita', 'Belum ada berita.'), ('/pengumuman', 'Belum ada pengumuman.'),
                        ('/agenda', 'Belum ada agenda mendatang.')]:
        page.goto(url + path + '?scenario=empty')
        expect(page.get_by_text(empty, exact=True)).to_be_visible()
    page.goto(url + '/?scenario=empty')
    expect(section.get_by_text('Belum ada berita.', exact=True)).to_be_visible()
    expect(page.locator('.latest-card')).to_have_count(0)
    page.goto(url + '/?scenario=one')
    expect(page.locator('.latest-card')).to_have_count(1)
    layout_ok(page, width)

    page.goto(url + '/')
    rail = page.locator('#sorotan-foto')
    rail.scroll_into_view_if_needed()
    page.mouse.move(0, 0)
    track = page.locator('.rail-track').first
    before = track.evaluate('el => getComputedStyle(el).transform')
    page.wait_for_timeout(160)
    after = track.evaluate('el => getComputedStyle(el).transform')
    assert before != after, 'Sorotan must move'
    page.get_by_role('button', name='Jeda sorotan').click()
    expect(page.get_by_role('button', name='Lanjutkan sorotan')).to_have_attribute('aria-pressed', 'true')
    assert track.evaluate('el => getComputedStyle(el).animationName') == 'none'
    page.get_by_role('button', name='Lanjutkan sorotan').click()
    page.emulate_media(reduced_motion='reduce')
    expect(page.get_by_role('button', name='Jeda sorotan')).to_be_hidden()
    assert track.evaluate('el => getComputedStyle(el).animationName') == 'none'
    assert rail.evaluate('el => ["auto","scroll"].includes(getComputedStyle(el).overflowY)')
    expect(page.locator('[data-rail-clone]').first).to_be_hidden()
    page.emulate_media(reduced_motion='no-preference')

    if width <= 1060:
        toggle = page.get_by_role('button', name='Buka menu')
        toggle.click()
        nav = page.get_by_role('navigation', name='Navigasi utama')
        expect(nav).to_be_visible()
        nav.get_by_role('link', name='Beranda', exact=True).focus()
        page.keyboard.press('Escape')
        expect(nav).to_be_hidden()
        expect(toggle).to_be_focused()
        toggle.click()
        nav.get_by_role('link', name='Profil', exact=True).click()
    else:
        page.get_by_role('navigation', name='Navigasi utama').get_by_role('link', name='Profil', exact=True).click()
    expect(page.get_by_role('heading', level=1)).to_have_text('Profil sekolah')
    expect(page.get_by_role('heading', name='Visi', exact=True)).to_be_visible()
    expect(page.get_by_text('Terwujudnya Lembaga Pendidikan yang Berkarakter, Unggul dan Berwawasan Global', exact=True)).to_be_visible()
    expect(page.locator('.mission-list li')).to_have_count(8)
    expect(page.locator('.mission-list li').nth(6)).to_have_text('Membangun sistem manajemen sekolah berbasis IT.')
    page.get_by_role('link', name='Masuk operator', exact=True).click()
    expect(page.get_by_role('heading', name='Masuk operator')).to_be_visible()
    page.get_by_role('link', name='Kembali ke situs').click()
    expect(page.get_by_role('heading', level=1)).to_have_text('SMA Negeri 9 Takalar')
    assert not errors, errors
    context.close()
    print(f'{width} x {height}: semua halaman publik, detail, 404, grid, Sorotan, dan navigasi lulus.', flush=True)


def no_javascript(browser, url):
    context = browser.new_context(java_script_enabled=False, viewport={'width': 390, 'height': 844})
    page = context.new_page()
    page.goto(url)
    expect(page.get_by_role('navigation', name='Navigasi utama')).to_be_visible()
    expect(page.get_by_role('region', name='Berita terbaru').locator('.latest-card')).to_have_count(2)
    for width in [390, 900, 901, 1440, 390]:
        page.set_viewport_size({'width': width, 'height': 844})
        home_layout_ok(page, width)
    assert page.locator('.rail-track').first.evaluate('el => getComputedStyle(el).animationName') == 'none'
    page.get_by_role('navigation', name='Navigasi utama').get_by_role('link', name='Pengumuman', exact=True).click()
    expect(page.get_by_role('heading', level=1)).to_have_text('Pengumuman')
    context.close()
    print('Tanpa JavaScript: navigasi, konten Blade, dan galeri statis tetap dapat dipakai.')


if __name__ == '__main__':
    parser = argparse.ArgumentParser()
    parser.add_argument('--url', default='http://127.0.0.1:8793')
    args = parser.parse_args()
    url = args.url.rstrip('/')
    assert urlparse(url).hostname in ['localhost', '127.0.0.1', '::1']
    with sync_playwright() as pw:
        browser = pw.chromium.launch(channel='chrome', headless=True)
        for size in [(1440, 900), (1024, 768), (390, 844), (320, 640)]:
            run(browser, url, *size)
        no_javascript(browser, url)
        browser.close()
    print('Uji frontend publik lulus. Filter fixture dan 404 preview bukan bukti perlindungan database produksi.')
