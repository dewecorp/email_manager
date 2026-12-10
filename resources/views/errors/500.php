<?php
/** @var string|null $debugMessage */
$appName = (string) config('app.name', 'Email Manager');
?>
<!DOCTYPE html>
<html lang="id" class="h-full">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Kesalahan server · <?= e($appName) ?></title>
    <link rel="stylesheet" href="<?= e(asset('assets/css/app.css')) ?>">
</head>
<body class="flex min-h-full items-center justify-center px-4 py-10">
    <main class="w-full max-w-md">
        <div class="card card-pad text-center">
            <p class="text-sm font-semibold text-rose-600">500</p>
            <h1 class="mt-2 text-xl font-semibold text-slate-900 dark:text-white">Terjadi kesalahan pada server</h1>
            <p class="mt-2 text-sm text-slate-500">Permintaan tidak dapat diproses. Coba muat ulang halaman.</p>
            <?php if (!empty($debugMessage)): ?>
                <pre class="mt-4 overflow-x-auto rounded-lg bg-slate-950 p-3 text-left text-xs text-rose-300"><?= e($debugMessage) ?></pre>
            <?php endif; ?>
            <a href="<?= e(url('/dashboard')) ?>" class="btn-primary mt-5">Kembali ke Dashboard</a>
        </div>
    </main>
</body>
</html>
