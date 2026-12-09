
<?php
// Supabase memverifikasi tautan. PUTU memeriksa token sebelum membuka sesi.
$page = 'verifikasi-email';
$title = 'Verifikasi Email';

require_once __DIR__ . '/../bootstrap.php';

header('Cache-Control: no-store');
header('Referrer-Policy: no-referrer');

if ($currentUser !== null && !is_post()) {
    redirect(home_url_for($currentUser));
}

if (is_post()) {
    header('Content-Type: application/json; charset=utf-8');
    $token = post_str('access_token');
    if (!csrf_verify() || $token === '' || strlen($token) > 8192) {
        http_response_code(400);
        echo json_encode(['error' => 'Sesi verifikasi tidak valid.']);
        return;
    }
    if ($currentUser !== null) {
        echo json_encode(['redirect' => home_url_for($currentUser)]);
        return;
    }
    try {
        $result = supabase_auth_request('user', [], 'GET', $token);
        $user = $result['data'];
        if ($result['status'] !== 200 || empty($user['id']) || empty($user['email_confirmed_at'])) {
            http_response_code(401);
            echo json_encode(['error' => 'Email belum dapat diverifikasi.']);
            return;
        }
        // Ikat login otomatis ke email yang didaftarkan di sesi browser ini.
        $pendingEmail = $_SESSION['email_verifikasi_pendaftaran'] ?? '';
        $verifiedEmail = strtolower(trim((string) ($user['email'] ?? '')));
        if (!is_string($pendingEmail) || $pendingEmail === '' || $pendingEmail !== $verifiedEmail) {
            echo json_encode(['verified' => true]);
            return;
        }

        login_user(supabase_auth_sync_profile($user));
        unset($_SESSION['email_verifikasi_pendaftaran']);
        echo json_encode(['redirect' => home_url_for(current_user())]);
    } catch (Throwable $e) {
        error_log('[verifikasi-email] Gagal memvalidasi sesi.');
        http_response_code(503);
        echo json_encode(['error' => 'Verifikasi belum dapat dipastikan.']);
    }
    return;
}

header('Content-Type: text/html; charset=utf-8');
?>
<!DOCTYPE html>
<html lang="<?= app_lang() ?>">
<head>
    <script>
    (function () {
        const params = new URLSearchParams(
            window.location.hash.substring(1)
        );

        const accessToken = params.get('access_token');

        const error = params.get('error')
            || params.get('error_description');

        // Hapus token dari URL browser secepat mungkin.
        history.replaceState(
            null,
            '',
            window.location.pathname + window.location.search
        );

        document.addEventListener('DOMContentLoaded', async function () {
            const title = document.getElementById('verify-title');
            const message = document.getElementById('verify-message');
            const icon = document.getElementById('verify-icon');

            function updateStatus(heading, description, symbol) {
                title.textContent = heading;
                message.textContent = description;
                icon.textContent = symbol;
            }

            if (error) {
                updateStatus(
                    putuText('Verifikasi gagal', "Verification failed"),
                    putuText('Link konfirmasi tidak valid atau sudah kedaluwarsa. Silakan meminta link verifikasi baru.', "This confirmation link is invalid or expired. Request a new verification link."),
                    '!'
                );
                return;
            }

            if (!accessToken) {
                updateStatus(
                    putuText('Link verifikasi tidak ditemukan', "Verification link missing"),
                    putuText('Silakan buka halaman ini melalui link konfirmasi yang dikirim ke email kamu.', "Open this page using the confirmation link in your email."),
                    '✉'
                );
                return;
            }

            try {
                const form = new URLSearchParams();
                form.set('_csrf', <?= json_encode(csrf_token()) ?>);
                form.set('access_token', accessToken);
                const response = await fetch(<?= json_encode(url('verifikasi-email')) ?>, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                    body: form,
                    cache: 'no-store',
                    referrerPolicy: 'no-referrer'
                });
                const result = await response.json();
                if (!response.ok) {
                    throw new Error('Validasi sesi gagal');
                }
                if (result.redirect) {
                    window.location.replace(result.redirect);
                } else if (result.verified) {
                    updateStatus(putuText('Email sudah terverifikasi', "Email verified"), putuText('Masuk ke PUTU untuk melanjutkan.', "Sign in to PUTU to continue."), '✓');
                }
            } catch (err) {
                updateStatus(
                    putuText('Verifikasi belum dapat dipastikan', "Could not verify email"),
                    putuText('Kami tidak dapat memeriksa hasil verifikasi. Silakan periksa status akun atau coba lagi nanti.', "We could not confirm verification. Check your account status or try again later."),
                    '!'
                );
            }
        });
    })();
    </script>
    <?php require __DIR__ . '/../components/head.php'; ?>
</head>

<body class="min-h-dvh bg-stone-950 font-sans text-stone-100 antialiased">

    <main class="flex min-h-dvh items-center justify-center px-6 py-12">

        <div class="w-full max-w-md text-center">

            <div
                id="verify-icon"
                class="mx-auto mb-6 flex size-16 items-center justify-center rounded-2xl bg-lime-400/10 text-3xl text-lime-300"
            >
                ✉
            </div>

            <p class="mb-3 text-xs font-semibold uppercase tracking-widest text-lime-400">
                <?= e(tr('PUTU / Verifikasi Email')) ?>
            </p>

            <h1
                id="verify-title"
                class="text-3xl font-semibold tracking-tight"
            >
                <?= e(tr('Memeriksa email')) ?><span class="text-lime-400">.</span>
            </h1>

            <p
                id="verify-message"
                role="status"
                aria-live="polite"
                class="mt-5 text-sm leading-7 text-stone-400"
            >
                <?= e(tr('Sedang memeriksa hasil konfirmasi email.')) ?>
            </p>

            <a
                href="<?= e(url('login')) ?>"
                class="mt-8 inline-flex min-h-11 items-center justify-center rounded-xl bg-lime-500 px-6 text-sm font-semibold text-stone-950 transition-colors hover:bg-lime-400"
            >
                <?= e(tr('Masuk ke PUTU')) ?>
            </a>

            <p class="mt-6 text-xs leading-6 text-stone-500">
                PUTU / Academic Workspace
            </p>

        </div>

    </main>

</body>
</html>
