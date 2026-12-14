"""Test PUTU's public entry point against a local HTTP server."""
from hashlib import sha256
from http.cookiejar import CookieJar
from pathlib import Path
import json
import re
import sys
from urllib.error import HTTPError
from urllib.parse import urlencode, urljoin
from urllib.request import HTTPCookieProcessor, HTTPRedirectHandler, Request, build_opener


class NoRedirect(HTTPRedirectHandler):
    def redirect_request(self, req, fp, code, msg, headers, newurl):
        return None


base = sys.argv[1].rstrip("/")
repo = Path(__file__).resolve().parents[1]
client = build_opener(NoRedirect(), HTTPCookieProcessor(CookieJar()))
manifest_path = "/manifest.webmanifest"
manifest_hash = sha256((repo / manifest_path.lstrip("/")).read_bytes()).hexdigest()[:12]
manifest_link = f"{manifest_path}?v={manifest_hash}"


def request(path, method="GET", data=None):
    try:
        response = client.open(Request(base + path, data=data, method=method), timeout=10)
    except HTTPError as error:
        response = error
    with response:
        return response.code, response.headers, response.read()


for path in ("/", "/index.php?page=login", "/app/pages/login.php", "/app/pages/register.php",
             "/app/pages/verifikasi-email.php", "/app/pages/lupa-password.php", "/app/pages/reset-password.php"):
    code, _, body = request(path)
    assert code == 200 and b"<!doctype html>" in body.lower(), path
    assert re.search(rb'href="/resources/css/app\.css\?v=[0-9a-f]{12}"', body), path
    assert re.search(rb'src="/public/assets/js/app\.js\?v=[0-9a-f]{12}"', body), path
    assert f'rel="manifest" href="{manifest_link}"'.encode() in body, path
    assert b'rel="apple-touch-icon" sizes="180x180" href="/public/assets/icons/putu-180.png"' in body, path

path = "/app/pages/register.php"
_, _, body = request(path)
checkbox = re.search(rb'<input[^>]*name="persetujuan"[^>]*>', body)[0]
assert b'type="checkbox"' in checkbox and b"checked" in checkbox and b"required" in checkbox
for topic in ("ketentuan", "privasi"):
    assert f'href="/index.php?page=bantuan&amp;topik={topic}"'.encode() in body
csrf = re.search(rb'name="_csrf" value="([^"]+)"', body)[1]
code, _, body = request(path, "POST", urlencode({"_csrf": csrf}).encode())
assert code == 200 and b"Setujui Ketentuan Layanan dan Kebijakan Privasi" in body
assert not re.search(rb'name="persetujuan"[^>]*checked', body)

for topic, heading in (("pusat", "Help center"), ("privasi", "Privacy policy"), ("ketentuan", "Terms of service")):
    req = Request(base + "/index.php?page=bantuan&topik=" + topic, headers={"Cookie": "putu-lang=en"})
    with client.open(req) as response:
        body = response.read().decode()
        assert response.status == 200 and '<html lang="en">' in body and heading in body
assert request("/index.php?page=bantuan&topik=invalid")[0] == 404

for path in ("/index.php?page=dashboard", "/app/pages/dashboard.php", "/app/pages/anggota.php", "/app/pages/arsip.php",
             "/app/pages/admin/jadwal.php", "/app/pages/admin/tugas.php"):
    code, headers, _ = request(path)
    assert code == 302 and headers["Location"] == "/app/pages/login.php", path

path = "/app/pages/reset-password.php"
code, headers, _ = request(path + "?token_hash=" + "a" * 32)
assert code == 303 and headers["Location"] == path
code, _, body = request(path)
assert code == 200 and b"Buat password baru" in body
form = {}
for field in ("_csrf", "recovery_id"):
    match = re.search(r'name="' + field + r'" value="([^"]+)"', body.decode())
    assert match is not None, field
    form[field] = match[1]
form.update(password="test-password-1", password_confirmation="test-password-2")
code, _, body = request(path, "POST", urlencode(form).encode())
assert code == 200 and b"Konfirmasi password belum sama" in body

code, _, body = request("/app/pages/lupa-password.php", "POST", b"email=test%40example.test")
assert code == 200 and b"Sesi form kedaluwarsa" in body

assets = {
    "/manifest.webmanifest": "application/manifest+json",
    "/public/assets/icons/putu-180.png": "image/png",
    "/resources/css/app.css": "text/css",
    "/public/assets/images/library-study.jpg": "image/jpeg",
    "/public/assets/images/hero-reminder-dashboard.webp": "image/webp",
    "/public/assets/images/hero-dashboard.webp": "image/webp",
    "/public/assets/images/hero-mahasiswa.webp": "image/webp",
    "/public/assets/images/hero-tugas.webp": "image/webp",
    "/public/assets/images/hero-jadwal.webp": "image/webp",
    "/public/assets/js/app.js": "text/javascript",
    "/public/assets/js/putu-plus.js": "text/javascript",
    "/public/assets/js/web-push.js": "text/javascript",
    "/notification-sw.js": "text/javascript",
}
for path, content_type in assets.items():
    code, headers, body = request(path + "?v=test")
    assert code == 200 and headers.get_content_type() == content_type, path
    assert body == (repo / path.lstrip("/")).read_bytes(), path

code, headers, body = request(manifest_link)
assert code == 200 and headers.get_content_type() == "application/manifest+json"
manifest = json.loads(body)
assert manifest["display"] == "standalone"
assert urljoin(manifest_path, manifest["id"]) == "/"
scope = urljoin(manifest_path, manifest["scope"])
start = urljoin(manifest_path, manifest["start_url"])
assert scope == "/" and start == "/app/pages/dashboard.php"
assert request(start)[1]["Location"] == "/app/pages/login.php"
assert {"192x192", "512x512"} <= {icon["sizes"] for icon in manifest["icons"]
                                if "any" in icon.get("purpose", "any").split()}
icons = manifest["icons"] + [{"src": "/public/assets/icons/putu-180.png", "sizes": "180x180"}]
for icon in icons:
    code, headers, body = request(urljoin(manifest_path, icon["src"]))
    assert code == 200 and headers.get_content_type() == "image/png", icon["src"]
    assert body.startswith(b"\x89PNG\r\n\x1a\n"), icon["src"]
    dimensions = tuple(int.from_bytes(body[i:i+4], "big") for i in (16, 20))
    assert dimensions == tuple(map(int, icon["sizes"].split("x"))), icon["src"]

code, headers, body = request("/notification-sw.js", "HEAD")
assert code == 200 and int(headers["Content-Length"]) > 0 and body == b""

for path in ("/tidak-ada", "/index.php?page=tidak-ada", "/index.php?page%5B%5D=login",
             "/app/config/database.php", "/app/pai.php", "/app/pai-preferences.php", "/app/notification-style.php",
             "/pai/assistant.cjs", "/bin/pai-reminder-copy.php", "/docs/PUTU_PDM.sql",
             "/bin/putu-plus.php",
             "/assets/images/SOURCES.md"):
    assert request(path)[0] == 404, path

print("PASS: public pages, legacy routes, auth redirects, callback, POST, assets and restricted paths.")
