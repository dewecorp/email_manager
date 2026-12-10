<?php
/** @var string $csrfToken */
$csrfToken = $csrfToken ?? csrf_token();
?>

<div class="mb-6">
    <h2 class="page-heading">Backup &amp; Restore</h2>
    <p class="mt-1 text-sm text-[#5f6368]">Buat cadangan terenkripsi <span class="font-medium text-slate-700 dark:text-slate-300">.emgm.zip</span> dengan Argon2id dan AES-256-GCM, atau pulihkan akun dari cadangan sebelumnya.</p>
</div>

<div class="mb-6 grid grid-cols-1 gap-4 sm:grid-cols-3">
    <div class="stat-card stat-emerald card-pad">
        <div class="relative z-10 flex items-center gap-3">
            <span class="flex h-10 w-10 items-center justify-center rounded-2xl bg-gradient-to-br from-[#1a73e8] to-[#1557b0] text-white shadow-md shadow-blue-500/25">
                <?= icon('shield', 'h-5 w-5') ?>
            </span>
            <div>
                <p class="text-[11px] font-semibold uppercase tracking-[0.08em] text-[#5f6368]">Enkripsi</p>
                <p class="text-sm font-semibold text-[#202124] dark:text-white">AES-256-GCM</p>
            </div>
        </div>
        <p class="relative z-10 mt-3 text-xs text-[#5f6368]">Isi backup dienkripsi penuh. Tanpa password, data tidak dapat dibuka.</p>
    </div>
    <div class="stat-card stat-amber card-pad">
        <div class="relative z-10 flex items-center gap-3">
            <span class="flex h-10 w-10 items-center justify-center rounded-2xl bg-gradient-to-br from-[#4285f4] to-[#1a73e8] text-white shadow-md shadow-blue-500/25">
                <?= icon('clock', 'h-5 w-5') ?>
            </span>
            <div>
                <p class="text-[11px] font-semibold uppercase tracking-[0.08em] text-[#5f6368]">Kunci</p>
                <p class="text-sm font-semibold text-[#202124] dark:text-white">Argon2id</p>
            </div>
        </div>
        <p class="relative z-10 mt-3 text-xs text-[#5f6368]">Password backup diturunkan menjadi kunci dengan Argon2id, bukan disimpan.</p>
    </div>
    <div class="stat-card stat-sky card-pad">
        <div class="relative z-10 flex items-center gap-3">
            <span class="flex h-10 w-10 items-center justify-center rounded-2xl bg-gradient-to-br from-sky-500 to-blue-600 text-white shadow-md shadow-sky-500/20">
                <?= icon('backup', 'h-5 w-5') ?>
            </span>
            <div>
                <p class="text-xs font-medium uppercase tracking-wide text-slate-400">Format</p>
                <p class="text-sm font-semibold text-slate-900 dark:text-white">.emgm.zip</p>
            </div>
        </div>
        <p class="mt-3 text-xs text-slate-500">Arsip berisi <span class="font-mono">manifest.json</span> dan <span class="font-mono">data.enc</span>.</p>
    </div>
</div>

<div class="grid grid-cols-1 gap-6 lg:grid-cols-2">
    <!-- Backup Card -->
    <div class="card card-pad">
        <div class="flex items-start justify-between gap-3">
            <div>
                <h3 class="text-sm font-semibold text-slate-900 dark:text-white">Buat Backup Baru</h3>
                <p class="mt-1 text-xs text-slate-500">Cadangan berisi daftar akun, kategori, pengaturan, dan opsi kredensial OAuth terenkripsi.</p>
            </div>
            <span class="badge bg-emerald-50 text-emerald-700 dark:bg-emerald-500/10 dark:text-emerald-300">Aman</span>
        </div>

        <form id="backup-form" class="mt-5 space-y-4">
            <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
            <div>
                <label for="backup-password" class="label">Password Backup</label>
                <input id="backup-password" type="password" required minlength="6" autocomplete="new-password" class="input" placeholder="Minimal 6 karakter">
                <p class="mt-1 text-xs text-slate-400">Password ini diperlukan saat Anda memulihkan data backup. Simpan di tempat aman.</p>
            </div>
            <div class="flex items-start gap-2 rounded-lg border border-slate-200 bg-slate-50 p-3 dark:border-slate-800 dark:bg-slate-950/40">
                <input id="include-credentials" type="checkbox" checked class="mt-0.5 h-4 w-4 rounded border-slate-300 text-brand-600 focus:ring-brand-500">
                <label for="include-credentials" class="text-sm text-slate-700 dark:text-slate-300">
                    <span class="font-medium">Sertakan kredensial OAuth</span>
                    <span class="mt-0.5 block text-xs text-slate-500">Refresh token ikut dibackup agar akun tidak perlu dihubungkan ulang. Tetap terenkripsi di dalam file.</span>
                </label>
            </div>
            <button type="submit" class="btn-primary w-full" id="backup-submit">
                <?= icon('download', 'h-4 w-4') ?>
                <span>Unduh File Backup (.emgm.zip)</span>
            </button>
        </form>
    </div>

    <!-- Restore Card -->
    <div class="card card-pad">
        <div class="flex items-start justify-between gap-3">
            <div>
                <h3 class="text-sm font-semibold text-slate-900 dark:text-white">Pulihkan Backup</h3>
                <p class="mt-1 text-xs text-slate-500">Unggah file <span class="font-mono">.emgm.zip</span> dan masukkan password backup untuk memulihkan akun.</p>
            </div>
            <span class="badge bg-amber-50 text-amber-700 dark:bg-amber-500/10 dark:text-amber-300">Hati-hati</span>
        </div>

        <form id="restore-form" class="mt-5 space-y-4">
            <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
            <div>
                <label for="restore-file" class="label">File Backup (.emgm.zip)</label>
                <input id="restore-file" type="file" accept=".zip,application/zip" required class="block w-full cursor-pointer rounded-lg border border-dashed border-slate-300 bg-slate-50 px-3 py-2 text-sm text-slate-600 file:mr-3 file:rounded-md file:border-0 file:bg-brand-600 file:px-3 file:py-1.5 file:text-xs file:font-medium file:text-white dark:border-slate-700 dark:bg-slate-950/40 dark:text-slate-300">
            </div>
            <div>
                <label for="restore-password" class="label">Password Backup</label>
                <input id="restore-password" type="password" required autocomplete="current-password" class="input" placeholder="Password saat backup dibuat">
            </div>
            <div class="flex items-start gap-2 rounded-lg border border-amber-200 bg-amber-50 p-3 text-xs text-amber-800 dark:border-amber-500/20 dark:bg-amber-500/10 dark:text-amber-300">
                <?= icon('alert', 'h-4 w-4 shrink-0') ?>
                <p>Restore menambahkan akun dari file backup ke akun Anda. Akun dengan email yang sama akan diperbarui, bukan diduplikasi.</p>
            </div>
            <button type="submit" class="btn-secondary w-full text-rose-600 hover:bg-rose-50 dark:text-rose-400 dark:hover:bg-rose-500/10" id="restore-submit">
                <?= icon('refresh', 'h-4 w-4') ?>
                <span>Pulihkan Akun</span>
            </button>
        </form>
    </div>
</div>

<div class="mt-6 card card-pad">
    <h3 class="text-sm font-semibold text-slate-900 dark:text-white">Cara kerja backup</h3>
    <div class="mt-4 grid grid-cols-1 gap-4 sm:grid-cols-3">
        <div class="flex gap-3">
            <span class="flex h-7 w-7 shrink-0 items-center justify-center rounded-full bg-brand-600 text-xs font-semibold text-white">1</span>
            <div>
                <p class="text-sm font-medium text-slate-800 dark:text-slate-100">Siapkan data</p>
                <p class="mt-1 text-xs text-slate-500">Akun, kategori, pengaturan, dan kredensial opsional dikumpulkan.</p>
            </div>
        </div>
        <div class="flex gap-3">
            <span class="flex h-7 w-7 shrink-0 items-center justify-center rounded-full bg-brand-600 text-xs font-semibold text-white">2</span>
            <div>
                <p class="text-sm font-medium text-slate-800 dark:text-slate-100">Enkripsi</p>
                <p class="mt-1 text-xs text-slate-500">JSON dienkripsi AES-256-GCM dengan kunci dari Argon2id.</p>
            </div>
        </div>
        <div class="flex gap-3">
            <span class="flex h-7 w-7 shrink-0 items-center justify-center rounded-full bg-brand-600 text-xs font-semibold text-white">3</span>
            <div>
                <p class="text-sm font-medium text-slate-800 dark:text-slate-100">Kemas ZIP</p>
                <p class="mt-1 text-xs text-slate-500">Manifest dan ciphertext dibungkus menjadi satu file <span class="font-mono">.emgm.zip</span>.</p>
            </div>
        </div>
    </div>
</div>
