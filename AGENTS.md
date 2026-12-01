# PUTU — AI coding agents

## English

- Start with the [README](README.md#english). PUTU uses server-rendered PHP, PDO/PostgreSQL, Supabase Auth, Tailwind Browser, and vanilla JavaScript. Node is used by the notification gateway.
- Trace a request through `public/index.php`, its handler in `app/pages/`, and the corresponding data module in `app/`. Use `app/components/` for shared UI. Keep the public allowlist and legacy `/index.php?page=…` links working when changing routes.
- For data changes, use prepared statements and derive user, role, and class from the authenticated PHP session. Preserve POST and CSRF checks, escaped output, and class isolation. Test access from two classes when permissions change.
- Keep changes focused and preserve work already in the checkout. Read the SQL in `docs/` before changing database code. Use throwaway data and a database name ending in `_test` for integration tests.
- Never publish credentials, private config, mail links, notification tokens, pairing QR codes, or user records. Use local fixtures for Auth and notifications. Production access, deployments, and live messages require an explicit request.
- Run the relevant checks in the [README](README.md#checks-and-contributions). Report what ran and which real integrations were simulated.

## Bahasa Indonesia

- Mulai dari [README](README.md#bahasa-indonesia). PUTU memakai PHP untuk merender halaman, PDO/PostgreSQL, Supabase Auth, Tailwind Browser, dan JavaScript biasa. Node dipakai oleh gateway notifikasi.
- Telusuri request lewat `public/index.php`, handler di `app/pages/`, lalu modul data terkait di `app/`. Pakai `app/components/` untuk UI bersama. Saat mengubah rute, pertahankan daftar rute publik dan tautan lama `/index.php?page=…`.
- Pakai prepared statement dan ambil identitas, peran, serta kelas dari sesi PHP. Pertahankan pemeriksaan POST dan CSRF, escaping HTML, serta isolasi kelas. Uji akses dari dua kelas saat mengubah izin.
- Fokus pada perubahan yang diminta dan jaga pekerjaan yang sudah ada di checkout. Baca SQL di `docs/` sebelum mengubah kode database. Pakai data sementara dan nama database berakhiran `_test` untuk uji integrasi.
- Jaga kredensial, config privat, tautan email, token notifikasi, QR pairing, dan data akun. Pakai fixture lokal untuk Auth dan notifikasi. Akses produksi, deploy, dan pengiriman pesan sungguhan memerlukan permintaan eksplisit.
- Jalankan pemeriksaan yang relevan dari [README](README.md#uji-dan-kontribusi). Sebutkan tes yang dijalankan dan integrasi yang disimulasikan.
