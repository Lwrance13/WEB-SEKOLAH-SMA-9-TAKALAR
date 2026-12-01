"""Uji frontend Blade, bukan autentikasi/database. Jalankan dengan URL preview lokal."""
import argparse
from urllib.parse import parse_qs, urlparse

from playwright.sync_api import expect, sync_playwright


def check_layout(page, width):
    expect(page.get_by_role('complementary', name='Pratinjau frontend')).to_be_visible()
    assert page.evaluate('document.documentElement.scrollWidth <= innerWidth'), (width, page.url, 'overflow')
    assert page.evaluate('''async () => {
        const results = await Promise.all([...document.images].map(async image => {
            image.loading = 'eager';
            await image.decode();
            return image.naturalWidth > 0;
        }));
        return results.every(Boolean);
    }''')
    assert page.locator('i[data-lucide]').count() == 0, 'Ikon tidak termuat'
    for form in page.locator('form[method="POST"]').all():
        assert form.locator('input[name="_token"]').input_value(), 'Token CSRF belum terpasang'


def run(browser, url, width, height):
    context = browser.new_context(viewport={'width': width, 'height': height}, locale='id-ID')
    page = context.new_page()
    errors = []
    page.on('pageerror', lambda error: errors.append(str(error)))
    routes = [
        '/admin/login', '/admin/login?scenario=login-error',
        '/admin/publikasi', '/admin/publikasi?page=2',
        '/admin/publikasi?scenario=empty', '/admin/publikasi?scenario=error',
        '/admin/publikasi/buat', '/admin/publikasi/buat?type=event&scenario=validation',
        '/admin/publikasi/1/edit', '/admin/publikasi/2/edit', '/admin/publikasi/3/edit',
        '/admin/publikasi/1/hapus',
    ]
    for route in routes:
        response = page.goto(url + route)
        assert response.status == 200, (route, response.status)
        check_layout(page, width)

    def rejected_submit(button, path, method, fields):
        with page.expect_response(lambda response: response.url == url + path and response.request.method == 'POST') as pending:
            button.click()
        response = pending.value
        assert response.status == 501, 'Preview must not pretend to save or authenticate'
        data = parse_qs(response.request.post_data or '', keep_blank_values=True)
        assert data.get('_token', [''])[0]
        assert data.get('_method', ['POST']) == [method]
        for key, value in fields.items():
            assert data.get(key) == [value], (key, data)
        expect(page.get_by_role('heading', name='Backend belum tersambung')).to_be_visible()
        return data

    page.goto(url + '/admin/login?scenario=login-error')
    expect(page.locator('#email')).to_have_value('operator@contoh.sch.id')
    expect(page.locator('#password')).to_have_value('')
    expect(page.locator('#email')).to_have_attribute('aria-invalid', 'true')
    expect(page.locator('#ringkasan-galat')).to_be_focused()
    page.get_by_role('button', name='Tampilkan kata sandi').click()
    expect(page.locator('#password')).to_have_attribute('type', 'text')
    page.get_by_role('button', name='Sembunyikan kata sandi').click()
    page.locator('#password').fill('kata-sandi-uji-tampilan')
    rejected_submit(page.get_by_role('button', name='Masuk', exact=True), '/admin/login', 'POST',
                    {'email': 'operator@contoh.sch.id', 'password': 'kata-sandi-uji-tampilan'})

    page.goto(url + '/admin/publikasi')
    page.locator('#filter-type').select_option('announcement')
    page.locator('#filter-status').select_option('draft')
    page.get_by_role('button', name='Terapkan filter').click()
    expect(page.get_by_role('heading', level=1)).to_have_text('Pengumuman')
    assert parse_qs(urlparse(page.url).query) == {'type': ['announcement'], 'status': ['draft']}
    row = page.locator('tr, .content-card').filter(has_text='Jadwal layanan perpustakaan').filter(visible=True)
    expect(row).to_have_count(1)
    expect(page.locator('.count')).to_have_text('1 konten')
    rejected_submit(row.get_by_role('button', name='Terbitkan', exact=True), '/admin/publikasi/1/terbitkan', 'PATCH', {})

    page.goto(url + '/admin/publikasi')
    page.get_by_role('link', name='Berikutnya', exact=True).click()
    expect(page.get_by_role('navigation', name='Halaman daftar konten')).to_contain_text('Halaman 2 dari 4')
    check_layout(page, width)

    page.goto(url + '/admin/publikasi/buat?type=event&scenario=validation')
    expect(page.locator('#f-body')).to_have_value('[DEMO] Siswa berkumpul di lapangan pukul 07.00 WITA.')
    expect(page.locator('#f-location')).to_have_value('Lapangan sekolah')
    expect(page.locator('#f-event_date')).to_have_attribute('aria-invalid', 'true')
    expect(page.locator('#detail-agenda')).to_be_visible()
    expect(page.locator('#f-event_date')).to_have_attribute('required', '')
    page.locator('#f-type').select_option('announcement')
    expect(page.locator('#detail-agenda')).to_be_hidden()
    expect(page.locator('#f-event_date')).to_be_disabled()
    page.locator('#f-title').fill('Pengumuman dari Yahya')
    sent = rejected_submit(page.get_by_role('button', name='Simpan draf'), '/admin/publikasi', 'POST',
                           {'title': 'Pengumuman dari Yahya', 'status': 'draft', 'type': 'announcement'})
    assert 'event_date' not in sent and 'location' not in sent

    page.goto(url + '/admin/publikasi/buat?type=event')
    page.locator('#f-title').fill('Latihan upacara')
    page.locator('#f-body').fill('Siswa berkumpul di lapangan.')
    page.locator('#f-event_date').fill('2026-12-05')
    page.locator('#f-location').fill('Lapangan')
    rejected_submit(page.get_by_role('button', name='Terbitkan', exact=True), '/admin/publikasi', 'POST',
                    {'type': 'event', 'status': 'published', 'event_date': '2026-12-05', 'location': 'Lapangan'})

    page.goto(url + '/admin/publikasi/2/edit')
    page.locator('#f-title').fill('Judul diperbarui')
    page.get_by_role('button', name='Tarik ke draf').click()
    expect(page.locator('#galat-belum-disimpan')).to_be_visible()
    assert urlparse(page.url).path.endswith('/2/edit'), 'Dirty status action must not submit'
    sent = rejected_submit(page.get_by_role('button', name='Simpan perubahan'), '/admin/publikasi/2', 'PATCH',
                           {'title': 'Judul diperbarui', 'type': 'announcement'})
    assert 'status' not in sent and 'published_at' not in sent and 'slug' not in sent
    page.goto(url + '/admin/publikasi/2/edit')
    rejected_submit(page.get_by_role('button', name='Tarik ke draf'), '/admin/publikasi/2/tarik', 'PATCH', {})

    page.goto(url + '/admin/publikasi')
    row = page.locator('tr, .content-card').filter(has_text='Jadwal layanan perpustakaan').filter(visible=True)
    delete = row.get_by_role('link', name='Hapus [DEMO] Jadwal layanan perpustakaan')
    delete.click()
    dialog = page.get_by_role('dialog', name='Hapus konten ini?')
    expect(dialog).to_be_visible()
    expect(dialog).to_contain_text('[DEMO] Jadwal layanan perpustakaan')
    expect(dialog.get_by_role('button', name='Batal')).to_be_focused()
    page.keyboard.press('Shift+Tab')
    expect(dialog.get_by_role('button', name='Hapus', exact=True)).to_be_focused()
    page.keyboard.press('Escape')
    expect(dialog).to_be_hidden()
    expect(delete).to_be_focused()
    delete.click()
    dialog.get_by_role('button', name='Batal').click()
    expect(dialog).to_be_hidden()
    delete.click()
    rejected_submit(dialog.get_by_role('button', name='Hapus', exact=True), '/admin/publikasi/1', 'DELETE', {})

    page.goto(url + '/admin/publikasi')
    if width <= 900:
        page.get_by_role('button', name='Buka menu').click()
    rejected_submit(page.get_by_role('button', name='Keluar'), '/admin/logout', 'POST', {})
    assert not errors, errors
    context.close()
    print(f'{width} x {height}: Blade, responsive, payload, validasi, filter, pagination, konfirmasi hapus lulus.', flush=True)


def no_javascript(browser, url):
    context = browser.new_context(java_script_enabled=False, viewport={'width': 390, 'height': 844})
    page = context.new_page()
    page.goto(url + '/admin/publikasi')
    page.locator('.content-card').filter(has_text='Jadwal layanan perpustakaan').get_by_role('link', name='Hapus [DEMO] Jadwal layanan perpustakaan').click()
    expect(page.get_by_role('heading', name='Hapus konten ini?')).to_be_visible()
    assert urlparse(page.url).path == '/admin/publikasi/1/hapus'
    page.get_by_role('link', name='Batal', exact=True).click()
    expect(page.get_by_role('heading', name='Semua konten')).to_be_visible()
    context.close()
    print('Tanpa JavaScript: halaman konfirmasi hapus dan Batal lulus.')


if __name__ == '__main__':
    parser = argparse.ArgumentParser()
    parser.add_argument('--url', default='http://127.0.0.1:8793')
    args = parser.parse_args()
    url = args.url.rstrip('/')
    assert urlparse(url).hostname in ['127.0.0.1', 'localhost', '::1'], 'Uji hanya untuk pratinjau lokal'
    with sync_playwright() as pw:
        browser = pw.chromium.launch(channel='chrome', headless=True)
        for size in [(1440, 900), (1024, 768), (390, 844), (320, 640)]:
            run(browser, url, *size)
        no_javascript(browser, url)
        browser.close()
    print('Frontend lulus. Autentikasi, validasi server, dan penyimpanan MySQL belum diuji atau diimplementasikan.')
