"""Uji frontend absensi dengan fixture fiktif, bukan hak akses atau MySQL."""
import argparse
from datetime import date, timedelta
from urllib.parse import parse_qs, urlparse

from playwright.sync_api import expect, sync_playwright


def layout_ok(page):
    expect(page.get_by_role('heading', level=1)).to_have_count(1)
    assert page.evaluate('document.documentElement.scrollWidth <= innerWidth'), page.url
    assert page.locator('i[data-lucide]').count() == 0
    for form in page.locator('form[method="POST"]').all():
        assert form.locator('[name="_token"]').input_value()


def rejected_submit(page, button, method='POST'):
    with page.expect_response(lambda response: response.request.method == 'POST') as pending:
        button.click()
    response = pending.value
    assert response.status == 501
    data = parse_qs(response.request.post_data or '', keep_blank_values=True)
    assert data.get('_token', [''])[0]
    assert data.get('_method', ['POST']) == [method]
    expect(page.get_by_role('heading', name='Backend absensi belum tersambung')).to_be_visible()
    return data


def schedule_cases(page, url):
    page.goto(url + '/guru')
    page.locator('.admin-head').get_by_role('link', name='Tambah jadwal').click()
    layout_ok(page)
    page.locator('#class_id').select_option('1')
    page.locator('#subject_id').select_option('2')
    page.locator('#period').fill('3-4')
    page.locator('#start_time').fill('09:00')
    page.locator('#end_time').fill('09:00')
    page.locator('#date').fill('2026-12-07')
    page.get_by_role('button', name='Simpan jadwal').click()
    assert page.url.endswith('/guru/jadwal/tambah')
    expect(page.locator('[data-schedule-error]')).to_contain_text('Jam selesai harus setelah')
    page.locator('#end_time').fill('10:30')
    expect(page.locator('#weekday')).to_be_disabled()
    data = rejected_submit(page, page.get_by_role('button', name='Simpan jadwal'))
    assert data['kind'] == ['once'] and data['date'] == ['2026-12-07']
    assert data['subject_id'] == ['2'] and data['class_id'] == ['1']
    assert 'weekday' not in data and 'end_date' not in data and 'teacher_id' not in data

    page.goto(url + '/guru/jadwal/tambah?scenario=schedule-error')
    expect(page.locator('#end_time')).to_have_attribute('aria-invalid', 'true')
    expect(page.locator('#subject_id')).to_have_value('2')
    expect(page.locator('#kind')).to_have_value('weekly')
    expect(page.get_by_role('alert').first).to_be_focused()
    expect(page.locator('#date')).to_be_disabled()
    page.locator('#end_time').fill('10:30')
    page.locator('#start_date').fill('2026-12-07')
    page.locator('#end_date').fill('2026-12-06')
    expect(page.locator('[data-schedule-error]')).to_contain_text('Tanggal akhir')
    page.locator('#end_date').fill('2026-12-07')
    page.locator('#weekday').select_option('2')
    expect(page.locator('[data-schedule-error]')).to_contain_text('setidaknya satu hari')
    page.locator('#weekday').select_option('1')
    expect(page.locator('[data-schedule-error]')).to_be_hidden()
    page.locator('#kind').select_option('once')
    expect(page.locator('#date')).to_be_enabled()
    expect(page.locator('#end_date')).to_be_disabled()
    page.locator('#kind').select_option('weekly')
    data = rejected_submit(page, page.get_by_role('button', name='Simpan jadwal'))
    assert data['kind'] == ['weekly'] and data['weekday'] == ['1']
    assert data['start_date'] == data['end_date'] == ['2026-12-07']
    assert 'date' not in data
    page.goto(url + '/guru/jadwal/tambah')
    expect(page.locator('#subject_id')).to_have_value('')
    page.goto(url + '/guru/jadwal/tambah?scenario=empty')
    expect(page.get_by_role('heading', name='Kelas atau mapel belum tersedia')).to_be_visible()
    expect(page.get_by_role('button', name='Simpan jadwal')).to_have_count(0)


def run(browser, url, width, height):
    context = browser.new_context(viewport={'width': width, 'height': height})
    page = context.new_page()
    errors, dialogs = [], []
    page.on('pageerror', lambda error: errors.append(str(error)))
    def accept_dialog(dialog):
        dialogs.append(dialog.type)
        dialog.accept()
    page.on('dialog', accept_dialog)
    schedule_cases(page, url)
    for path in ['/guru/login', '/guru', '/guru/kelas', '/guru/pertemuan/1/absensi',
                 '/guru/pertemuan/2/absensi', '/guru/rekap', '/guru/notifikasi']:
        assert page.goto(url + path).status == 200
        layout_ok(page)

    page.goto(url + '/guru/login?scenario=login-error')
    expect(page.locator('#email')).to_have_value('guru@example.test')
    expect(page.locator('#password')).to_have_value('')
    expect(page.get_by_role('alert')).to_be_focused()
    page.locator('#password').fill('kata-sandi-demo')
    data = rejected_submit(page, page.get_by_role('button', name='Masuk', exact=True))
    assert data['email'] == ['guru@example.test']

    page.goto(url + '/guru')
    today = date.fromisoformat(page.locator('#date').input_value())
    yesterday = (today - timedelta(days=1)).isoformat()
    page.locator('#date').fill(yesterday)
    page.locator('#class_id').select_option('1')
    page.get_by_role('button', name='Tampilkan', exact=True).click()
    expect(page.locator('.meeting')).to_have_count(2)
    expect(page.locator('.meeting-time')).to_contain_text(['Jam 1-2', 'Jam 7'])

    page.goto(url + '/guru/pertemuan/1/absensi')
    statuses = page.locator('[data-attendance-status]')
    expect(statuses).to_have_count(6)
    assert all(select.input_value() == '' for select in statuses.all())
    page.get_by_role('button', name='Simpan absensi', exact=True).click()
    assert page.url.endswith('/guru/pertemuan/1/absensi')
    assert not page.locator('[data-attendance-form]').evaluate('form => form.checkValidity()')
    page.locator('#status-2').select_option('sick')
    page.get_by_role('button', name='Isi yang kosong: Hadir').click()
    expect(page.locator('#status-2')).to_have_value('sick')
    expect(page.locator('[data-attendance-summary]')).to_have_text('6 dari 6 siswa terisi. 0 belum dicatat.')
    page.locator('#note-2').fill('Catatan uji frontend')
    data = rejected_submit(page, page.get_by_role('button', name='Simpan absensi', exact=True), 'PUT')
    assert data['attendance[2][status]'] == ['sick']
    assert data['attendance[2][note]'] == ['Catatan uji frontend']
    assert data['version'] == ['0']
    assert len([key for key in data if key.endswith('[status]')]) == 6
    page.goto(url + '/guru/pertemuan/1/absensi')
    assert all(select.input_value() == '' for select in statuses.all()), 'Demo must not pretend to persist'
    page.locator('#status-1').select_option('present')
    page.get_by_role('link', name='Batal', exact=True).click()
    assert 'beforeunload' in dialogs

    page.goto(url + '/guru/pertemuan/2/absensi')
    expect(page.locator('#status-2')).to_have_value('sick')
    expect(page.locator('#status-3')).to_have_value('excused')
    expect(page.locator('#status-4')).to_have_value('absent')
    page.locator('#status-4').select_option('excused')
    page.get_by_role('button', name='Simpan koreksi').click()
    assert page.url.endswith('/guru/pertemuan/2/absensi'), 'Correction reason must be required'
    page.locator('#reason').fill('Konfirmasi izin wali diterima setelah pencatatan.')
    data = rejected_submit(page, page.get_by_role('button', name='Simpan koreksi'), 'PUT')
    assert data['version'] == ['1'] and data['attendance[4][status]'] == ['excused']
    assert data['reason'] == ['Konfirmasi izin wali diterima setelah pencatatan.']
    page.goto(url + '/guru/pertemuan/1/absensi?scenario=validation')
    expect(page.locator('#status-1')).to_have_attribute('aria-invalid', 'true')
    expect(page.locator('#note-1')).to_have_value('[DEMO] Catatan tetap terisi.')
    expect(page.get_by_role('alert')).to_be_focused()

    page.goto(url + f'/guru/rekap?date={yesterday}&class_id=1')
    rows = page.locator('.attendance-table tbody tr')
    expect(rows).to_have_count(6)
    expect(rows.nth(1).locator('td')).to_have_text(['0', '0', '2', '0', '0', '2'])
    expect(rows.nth(3).locator('td')).to_have_text(['0', '0', '0', '2', '0', '2'])
    page.locator('#period').select_option('month')
    page.locator('#month').fill(yesterday[:7])
    page.get_by_role('button', name='Tampilkan rekap').click()
    expected_total = 2 + sum(day.strftime('%Y-%m') == yesterday[:7] for day in [today, today + timedelta(days=1)])
    for row in rows.all():
        counts = [int(value) for value in row.locator('td').all_text_contents()]
        assert sum(counts[:-1]) == counts[-1] == expected_total
    for label, extension in [('Ekspor Excel', 'xlsx'), ('Ekspor PDF', 'pdf')]:
        export = page.get_by_role('link', name=label)
        href = export.get_attribute('href')
        assert f'/ekspor/{extension}' in href
        assert parse_qs(urlparse(href).query)['class_id'] == ['1']
        assert parse_qs(urlparse(href).query)['period'] == ['month']
        response = context.request.get(href)
        assert response.status == 501 and 'Backend absensi belum tersambung' in response.text()
    page.emulate_media(media='print')
    expect(page.locator('.sidebar')).to_be_hidden()
    expect(page.locator('.attendance-table')).to_be_visible()
    expect(page.locator('caption')).to_contain_text('DATA DEMO, BUKAN LAPORAN RESMI')
    page.emulate_media(media='screen')

    page.goto(url + '/guru/notifikasi')
    first = page.locator('.notification-list article').first
    expect(first.locator('blockquote')).not_to_contain_text('sakit')
    first.get_by_role('button', name='Coba kirim (demo)').click()
    assert page.url.endswith('/guru/notifikasi')
    first.get_by_role('checkbox').check()
    data = rejected_submit(page, first.get_by_role('button', name='Coba kirim (demo)'))
    assert data['confirmed'] == ['1'] and data['meeting_id'] == ['2'] and data['student_id'] == ['2']
    assert 'phone' not in data and 'body' not in data

    for path in ['/guru', '/guru/kelas', '/guru/rekap', '/guru/notifikasi']:
        assert page.goto(url + path + '?scenario=empty').status == 200
        expect(page.locator('.empty-admin')).to_be_visible()
        layout_ok(page)
    for path in ['/guru?date=2026-02-31', '/guru?class_id=999', '/guru/rekap?period=bad',
                 '/guru/rekap?month=2026-13', '/guru/rekap?class_id[]=1']:
        assert page.goto(url + path).status == 422
    assert page.goto(url + '/guru/pertemuan/999/absensi').status == 404
    page.goto(url + '/')
    page.get_by_role('link', name='Masuk guru', exact=True).click()
    expect(page.get_by_role('heading', name='Masuk guru', exact=True)).to_be_visible()
    page.get_by_role('link', name='Buka demo guru').click()
    if width <= 900:
        page.get_by_role('button', name='Buka menu').click()
    page.get_by_role('navigation', name='Menu guru').get_by_role('link', name='Kelas & siswa').click()
    expect(page.get_by_role('heading', name='Kelas & siswa', exact=True)).to_be_visible()
    assert not errors, errors
    context.close()
    print(f'{width} x {height}: absensi, koreksi, filter, rekap, notifikasi dan respons 501 lulus.', flush=True)


def no_javascript(browser, url):
    context = browser.new_context(java_script_enabled=False, viewport={'width': 390, 'height': 844})
    page = context.new_page()
    page.goto(url + '/guru/pertemuan/1/absensi')
    expect(page.get_by_role('navigation', name='Menu guru')).to_be_visible()
    expect(page.get_by_role('button', name='Isi yang kosong: Hadir')).to_be_hidden()
    for select in page.locator('[data-attendance-status]').all():
        select.select_option('present')
    rejected_submit(page, page.get_by_role('button', name='Simpan absensi', exact=True), 'PUT')
    for kind in ['once', 'weekly']:
        page.goto(url + '/guru/jadwal/tambah')
        page.locator('#class_id').select_option('1')
        page.locator('#subject_id').select_option('1')
        page.locator('#kind').select_option(kind)
        page.locator('#start_time').fill('07:30')
        page.locator('#end_time').fill('09:00')
        page.locator('#period').fill('1-2')
        if kind == 'once':
            page.locator('#date').fill('2026-12-07')
        else:
            page.locator('#weekday').select_option('1')
            page.locator('#start_date').fill('2026-12-07')
            page.locator('#end_date').fill('2026-12-28')
        data = rejected_submit(page, page.get_by_role('button', name='Simpan jadwal'))
        assert data['kind'] == [kind]
    context.close()
    print('Tanpa JavaScript: daftar siswa, isian dan pengiriman form tetap bekerja.')


if __name__ == '__main__':
    parser = argparse.ArgumentParser()
    parser.add_argument('--url', default='http://127.0.0.1:8793')
    url = parser.parse_args().url.rstrip('/')
    assert urlparse(url).hostname in ['localhost', '127.0.0.1', '::1']
    with sync_playwright() as pw:
        browser = pw.chromium.launch(channel='chrome', headless=True)
        for size in [(1440, 900), (1024, 768), (390, 844), (320, 640)]:
            run(browser, url, *size)
        no_javascript(browser, url)
        browser.close()
    print('Frontend guru lulus. Autentikasi, persistensi, ekspor dan pengiriman pesan belum diimplementasikan.')
