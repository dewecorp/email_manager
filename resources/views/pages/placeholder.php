<?php
/** @var string $heading */
/** @var string $description */
/** @var string $phase */
?>
<div class="mb-6">
    <h2 class="page-heading"><?= e($heading) ?></h2>
    <p class="mt-1 text-sm text-slate-500"><?= e($description) ?></p>
</div>

<div class="card">
    <div class="p-5">
        <div class="empty-state">
            <span class="mb-3 flex h-12 w-12 items-center justify-center rounded-full bg-slate-100 text-slate-400 dark:bg-slate-800">
                <?= icon('clock', 'h-6 w-6') ?>
            </span>
            <span class="badge mb-2 bg-amber-50 text-amber-700 dark:bg-amber-500/10 dark:text-amber-400"><?= e($phase) ?></span>
            <h3 class="text-sm font-semibold text-slate-900 dark:text-white">Modul ini sedang dalam pengembangan</h3>
            <p class="mt-1 max-w-md text-sm text-slate-500">
                Fondasi aplikasi, autentikasi, dan dashboard sudah aktif. Modul ini akan terhubung ke backend dan Google API pada tahap berikutnya.
            </p>
            <a href="<?= e(url('/dashboard')) ?>" class="btn-secondary mt-4">Kembali ke Dashboard</a>
        </div>
    </div>
</div>
