<?php
$versionedAsset = static fn (string $path): string =>
    asset($path) . '?v=' . substr(hash_file('sha256', dirname(__DIR__, 2) . '/' . $path), 0, 12);
?>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
<meta name="theme-color" content="#070605">
<link rel="manifest" href="<?= e($versionedAsset('manifest.webmanifest')) ?>">
<link rel="apple-touch-icon" sizes="180x180" href="<?= e(asset('public/assets/icons/putu-180.png')) ?>">
<title>PUTU | <?= e(tr($title)) ?></title>
<style type="text/tailwindcss">
<?php readfile(__DIR__ . '/../../resources/css/tailwind-theme.css'); ?>
</style>
<script>
    window.putuText = (indonesian, english) => document.documentElement.lang === 'en' ? english : indonesian;
    (() => {
        const root = document.documentElement;
        const themeColor = document.querySelector('meta[name="theme-color"]');
        const darkThemeColor = themeColor.content;
        const systemTheme = window.matchMedia('(prefers-color-scheme: dark)');
        let preference = null;

        try {
            const saved = localStorage.getItem('putu-theme');
            if (saved === 'light' || saved === 'dark') preference = saved;
        } catch {}

        function applyTheme() {
            const isDark = preference === null ? systemTheme.matches : preference === 'dark';
            root.classList.toggle('dark', isDark);
            themeColor.content = isDark ? darkThemeColor : '#f5f5f4';
        }

        function changeTheme() {
            const reduced = matchMedia('(prefers-reduced-motion: reduce)').matches;
            if (!reduced && document.startViewTransition) {
                document.startViewTransition(applyTheme);
                return;
            }
            applyTheme();
            if (!reduced) document.body?.animate?.([{opacity: .8}, {opacity: 1}], {duration: 180});
        }

        applyTheme();
        document.addEventListener('DOMContentLoaded', () => {
            const select = document.querySelector('[data-theme-choice]');
            if (!select) return;
            select.value = preference || 'system';
            select.addEventListener('change', () => {
                preference = select.value === 'system' ? null : select.value;
                changeTheme();
                try {
                    if (preference) localStorage.setItem('putu-theme', preference);
                    else localStorage.removeItem('putu-theme');
                } catch {}
            });
        });

        systemTheme.addEventListener('change', () => {
            if (preference === null) changeTheme();
        });

        document.addEventListener('click', (event) => {
            if (!(event.target instanceof Element) || !event.target.closest('[data-theme-toggle]')) return;

            preference = root.classList.contains('dark') ? 'light' : 'dark';
            changeTheme();

            try {
                localStorage.setItem('putu-theme', preference);
            } catch {}
        });
    })();
</script>
<script src="https://cdn.jsdelivr.net/npm/@tailwindcss/browser@4">
</script>
<?php require __DIR__ . '/fonts.php'; ?>
<link rel="stylesheet" href="<?= e($versionedAsset('resources/css/app.css')) ?>">
<?php if ($page === 'dashboard'): ?>
    <script id="task-data" type="application/json" data-today="<?= $today->format('Y-m-d') ?>" data-storage-path="<?= e(asset('index.php')) ?>">
        <?= json_encode($tasks ?? [], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>
    </script>
<?php endif; ?>
<script src="<?= e($versionedAsset('public/assets/js/app.js')) ?>" defer>
</script>
