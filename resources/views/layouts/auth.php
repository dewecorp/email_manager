<?php
/** @var string $pageTitle */
/** @var string $content */
$appName = (string) config('app.name', 'Email Manager');
?>
<!DOCTYPE html>
<html lang="id" class="h-full">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="<?= e(csrf_token()) ?>">
    <meta name="app-url" content="<?= e(url('/')) ?>">
    <title><?= e($pageTitle ?? 'Masuk') ?> · <?= e($appName) ?></title>
    <link rel="icon" href="<?= e(asset('assets/images/favicon.svg')) ?>" type="image/svg+xml">
    <link rel="stylesheet" href="<?= e(asset('assets/css/app.css')) ?>">
    <link rel="stylesheet" href="<?= e(asset('assets/vendor/sweetalert2/sweetalert2.min.css')) ?>">
    <script nonce="<?= e(csp_nonce()) ?>">
        (function () {
            try {
                var t = localStorage.getItem('em-theme');
                if (t === 'dark' || (!t && window.matchMedia('(prefers-color-scheme: dark)').matches)) {
                    document.documentElement.classList.add('dark');
                }
            } catch (e) {}
        })();
    </script>
</head>
<body class="flex min-h-full items-center justify-center px-4 py-10">
    <main class="w-full max-w-md">
        <?= $content ?>
    </main>

    <script src="<?= e(asset('assets/vendor/sweetalert2/sweetalert2.all.min.js')) ?>"></script>
    <script src="<?= e(asset('assets/js/app.js')) ?>"></script>
</body>
</html>
