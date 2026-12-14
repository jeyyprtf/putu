"""Run on a local test DB with demo billing and a Supabase Auth fixture; creates test users/classes."""
import http.cookiejar
import re
import sys
import urllib.error
import urllib.parse
import urllib.request
import uuid

base = sys.argv[1].rstrip('/')
assert urllib.parse.urlparse(base).hostname in ('127.0.0.1', 'localhost'), 'Use a local TEST server.'


class LocalRedirect(urllib.request.HTTPRedirectHandler):
    def redirect_request(self, req, fp, code, msg, headers, newurl):
        if not newurl.startswith(base + '/'):
            return None  # Never follow the connect link to real Telegram.
        return super().redirect_request(req, fp, code, msg, headers, newurl)


def client():
    return urllib.request.build_opener(LocalRedirect(), urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()))


def request(browser, path, data=None, headers=None):
    encoded = urllib.parse.urlencode(data).encode() if data is not None else None
    try:
        response = browser.open(urllib.request.Request(base + path, data=encoded, headers=headers or {}), timeout=10)
    except urllib.error.HTTPError as error:
        response = error
    with response:
        html = response.read().decode()
        assert 'Fatal error:' not in html and 'Warning:' not in html, html
        return response.status, html, response.headers


def csrf(html):
    return re.search(r'name="_csrf" value="([a-f0-9]+)"', html)[1]


settings = '/app/pages/pengaturan.php?panel=notifikasi'
anonymous = client()
assert 'Masuk' in request(anonymous, settings)[1]
browser = client()
_, html, _ = request(browser, '/app/pages/register.php')
email = 'telegram-http-' + uuid.uuid4().hex[:10] + '@example.test'
_, html, _ = request(browser, '/app/pages/register.php', {
    '_csrf': csrf(html), 'nama': 'Telegram HTTP Test', 'email': email, 'password': 'Test-local-only-1729', 'persetujuan': '1'
})
_, login, _ = request(browser, '/app/pages/login.php')
request(browser, '/app/pages/login.php', {
    '_csrf': csrf(login), 'email': email, 'password': 'Test-local-only-1729'
})
_, html, _ = request(browser, '/app/pages/gabung.php?mode=create')
_, html, _ = request(browser, '/app/pages/gabung.php?mode=create', {'_csrf': csrf(html), 'name': 'Telegram Test Class'})
_, html, _ = request(browser, settings)
assert 'Notifikasi' in html and 'Telegram belum terhubung' in html
assert re.search(r'name="reminder_hours"[^>]*value="24"', html)
assert '123:test' not in html
assert 'value="telegram_test"' not in html, 'Tombol tes hanya untuk akun terhubung.'
_, rejected, _ = request(browser, settings, {'aksi': 'telegram_test'})
assert 'Sesi form kedaluwarsa' in rejected
_, rejected, _ = request(browser, settings, {'_csrf': csrf(html), 'aksi': 'telegram_test', 'chat_id': '999999'})
assert 'Telegram dan WhatsApp tersedia' in rejected

_, rejected, _ = request(browser, settings, {'aksi': 'telegram_save', 'reminder_hours': '6'})
assert 'Sesi form kedaluwarsa' in rejected
assert re.search(r'name="reminder_hours"[^>]*value="24"', request(browser, settings)[1])
for bad in ['0', '169', '1.5', '-1', 'abc']:
    _, rejected, _ = request(browser, settings, {'_csrf': csrf(html), 'aksi': 'telegram_save', 'reminder_hours': bad})
    assert '1–168 jam' in rejected
_, rejected, _ = request(browser, settings, {'_csrf': csrf(html), 'aksi': 'telegram_save', 'reminder_hours[]': '6'})
assert 'Waktu pengingat harus' in rejected

_, html, _ = request(browser, settings, {'_csrf': csrf(html), 'aksi': 'telegram_save',
    'reminder_hours': '6', 'reminders_enabled': '1', 'id_user': '999999'})
assert 'Pengaturan notifikasi disimpan.' in html
assert re.search(r'name="reminder_hours"[^>]*value="6"', html)
assert re.search(r'name="reminders_enabled"[^>]*checked', html)
assert not re.search(r'name="news_enabled"[^>]*checked', html)

# A second user keeps independent defaults.
second = client()
_, other, _ = request(second, '/app/pages/register.php')
request(second, '/app/pages/register.php', {'_csrf': csrf(other), 'nama': 'Other User',
    'email': 'other-' + email, 'password': 'Test-local-only-1729', 'persetujuan': '1'})
_, login, _ = request(second, '/app/pages/login.php')
request(second, '/app/pages/login.php', {
    '_csrf': csrf(login), 'email': 'other-' + email, 'password': 'Test-local-only-1729'
})
_, other, _ = request(second, '/app/pages/gabung.php?mode=create')
request(second, '/app/pages/gabung.php?mode=create', {'_csrf': csrf(other), 'name': 'Other Test Class'})
_, other, _ = request(second, settings)
assert re.search(r'name="reminder_hours"[^>]*value="24"', other)

# Panel entry points and redirects use the same class and permission checks as POST.
settings_root = settings.split('?')[0]
account = request(browser, settings_root + '?panel=akun')[1]
assert 'id="profile-form"' in account and 'id="reminder-hours"' not in account
assert 'id="reminder-hours"' in html and 'id="profile-form"' not in html
assert 'id="pai-preset"' not in request(browser, settings_root + '?panel=pai')[1]
general = request(browser, settings_root + '?panel=umum')[1]
assert 'data-theme-choice' in general and 'id="profile-form"' not in general
wrong = request(browser, settings_root, {'aksi': 'bahasa', 'language': 'en'})[1]
assert '<html lang="id">' in wrong and 'Formulir tidak berlaku.' in wrong
english = request(browser, settings_root, {'_csrf': csrf(general), 'aksi': 'bahasa', 'language': 'en'})[1]
assert '<html lang="en">' in english and 'App language' in english
assert '<html lang="id">' in request(second, settings_root)[1]
request(browser, settings_root, {'_csrf': csrf(english), 'aksi': 'bahasa', 'language': 'id'})
_, upgraded, _ = request(browser, settings, {
    '_csrf': csrf(html), 'aksi': 'plus_demo', 'months': '1', 'nonce': uuid.uuid4().hex
})
assert 'Plus aktif untuk seluruh kelas' in upgraded
assert 'id="pai-preset"' in request(browser, settings_root + '?panel=pai')[1]
assert 'id="pai-credits"' in request(browser, settings_root + '?panel=usage')[1]
assert 'id="pai-credits"' not in request(second, settings_root + '?panel=usage')[1]
status, _, headers = request(browser, settings, {'_csrf': csrf(upgraded), 'aksi': 'telegram_connect'})
assert status == 302
assert re.fullmatch(r'https://t.me/putu_pbl_bot\?start=[a-f0-9]{48}', headers['Location'])
assert headers['Referrer-Policy'] == 'no-referrer'
_, html, _ = request(browser, settings, {'_csrf': csrf(html), 'aksi': 'telegram_disconnect'})
assert 'Koneksi notifikasi diputus.' in html
assert request(anonymous, '/bin/telegram-worker.php')[0] == 404

assert 'Buka debug WhatsApp' not in html
print('PASS: notification settings, CSRF and CLI guard; no provider messages sent.')
print('Test login for local visual QA: ' + email)
