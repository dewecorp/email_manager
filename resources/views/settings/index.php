<?php
/** @var array<string, mixed> $profile */
/** @var array<int, array<string, mixed>> $accounts */
/** @var array<int, array<string, mixed>> $sessions */
/** @var array<string, mixed> $oauth */
/** @var array<string, int> $summary */
$initial = static fn (string $value): string => mb_strtoupper(mb_substr($value !== '' ? $value : '?', 0, 1));
$statusLabel = static function (string $status): array {
    return match ($status) {
        'connected' => ['Tersambung', 'bg-emerald-50 text-emerald-700 dark:bg-emerald-500/10 dark:text-emerald-300'],
        'needs_reauth' => ['Perlu login ulang', 'bg-amber-50 text-amber-700 dark:bg-amber-500/10 dark:text-amber-300'],
        default => ['Terputus', 'bg-slate-100 text-slate-600 dark:bg-slate-800 dark:text-slate-300'],
    };
};
?>

<div class="mb-6">
    <h2 class="page-heading">Pengaturan</h2>
    <p class="mt-1 text-sm text-[#5f6368]">Kelola profil, keamanan akun, preferensi sinkronisasi, dan status integrasi Google OAuth.</p>
</div>

<div class="mb-6 grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">
    <div class="stat-card stat-sky card-pad">
        <div class="relative z-10 flex items-start justify-between gap-2">
            <p class="text-[11px] font-semibold uppercase tracking-[0.08em] text-[#5f6368] dark:text-slate-400">Akun terhubung</p>
            <span class="stat-icon bg-sky-50 text-sky-600 ring-sky-100 dark:bg-sky-500/10 dark:text-sky-400 dark:ring-sky-500/20"><?= icon('users', 'h-4 w-4') ?></span>
        </div>
        <p class="relative z-10 mt-2 text-3xl font-semibold tracking-[-0.03em] text-[#202124] dark:text-white"><?= (int) $summary['connected'] ?> <span class="text-sm font-normal text-[#9aa0a6]">/ <?= (int) $summary['accounts'] ?></span></p>
        <p class="relative z-10 mt-1 text-xs text-[#5f6368]">Dari total akun Gmail terdaftar.</p>
    </div>
    <div class="stat-card stat-amber card-pad">
        <div class="relative z-10 flex items-start justify-between gap-2">
            <p class="text-[11px] font-semibold uppercase tracking-[0.08em] text-[#5f6368] dark:text-slate-400">Perlu autentikasi</p>
            <span class="stat-icon bg-amber-50 text-amber-600 ring-amber-100 dark:bg-amber-500/10 dark:text-amber-400 dark:ring-amber-500/20"><?= icon('alert', 'h-4 w-4') ?></span>
        </div>
        <p class="relative z-10 mt-2 text-3xl font-semibold tracking-[-0.03em] <?= (int) $summary['needs_reauth'] > 0 ? 'text-amber-600 dark:text-amber-400' : 'text-[#202124] dark:text-white' ?>"><?= (int) $summary['needs_reauth'] ?></p>
        <p class="relative z-10 mt-1 text-xs text-[#5f6368]">Akun yang tokennya perlu diperbarui.</p>
    </div>
    <div class="stat-card stat-violet card-pad">
        <div class="relative z-10 flex items-start justify-between gap-2">
            <p class="text-[11px] font-semibold uppercase tracking-[0.08em] text-[#5f6368] dark:text-slate-400">Sesi aktif</p>
            <span class="stat-icon bg-indigo-50 text-indigo-600 ring-indigo-100 dark:bg-indigo-500/10 dark:text-indigo-400 dark:ring-indigo-500/20"><?= icon('device', 'h-4 w-4') ?></span>
        </div>
        <p class="relative z-10 mt-2 text-3xl font-semibold tracking-[-0.03em] text-[#202124] dark:text-white"><?= (int) $summary['sessions'] ?></p>
        <p class="relative z-10 mt-1 text-xs text-[#5f6368]">Perangkat yang sedang masuk.</p>
    </div>
    <div class="stat-card stat-emerald card-pad">
        <div class="relative z-10 flex items-start justify-between gap-2">
            <p class="text-[11px] font-semibold uppercase tracking-[0.08em] text-[#5f6368] dark:text-slate-400">Google OAuth</p>
            <span class="stat-icon bg-emerald-50 text-emerald-600 ring-emerald-100 dark:bg-emerald-500/10 dark:text-emerald-400 dark:ring-emerald-500/20"><?= icon('shield', 'h-4 w-4') ?></span>
        </div>
        <p class="relative z-10 mt-2 text-3xl font-semibold tracking-[-0.03em] <?= $oauth['configured'] ? 'text-emerald-600 dark:text-emerald-400' : 'text-rose-600 dark:text-rose-400' ?>"><?= $oauth['configured'] ? 'Siap' : 'Belum' ?></p>
        <p class="relative z-10 mt-1 text-xs text-[#5f6368]"><?= $oauth['configured'] ? 'Client ID dan redirect URI terpasang.' : 'Konfigurasi OAuth belum lengkap.' ?></p>
    </div>
</div>

<div class="grid grid-cols-1 gap-6 xl:grid-cols-3">
    <div class="min-w-0 space-y-6 xl:col-span-2">
        <div class="card card-pad">
            <div class="flex items-start justify-between gap-3">
                <div>
                    <h3 class="text-sm font-semibold text-slate-900 dark:text-white">Profil</h3>
                    <p class="mt-1 text-xs text-slate-500">Nama ini tampil di sidebar dan menu pengguna.</p>
                </div>
                <span class="badge bg-slate-100 text-slate-600 dark:bg-slate-800 dark:text-slate-300"><?= e(ucfirst((string) ($profile['role'] ?? 'user'))) ?></span>
            </div>

            <form id="profile-form" class="mt-5 space-y-4">
                <div class="flex items-center gap-4">
                    <span class="flex h-14 w-14 shrink-0 items-center justify-center rounded-full bg-brand-100 text-lg font-semibold text-brand-700 dark:bg-brand-600/20 dark:text-brand-300">
                        <?= e($initial((string) ($profile['name'] ?? ''))) ?>
                    </span>
                    <div class="min-w-0">
                        <p class="truncate text-sm font-medium text-slate-900 dark:text-white" data-profile-name><?= e((string) ($profile['name'] ?? '')) ?></p>
                        <p class="truncate text-xs text-slate-500" data-profile-email-display><?= e((string) ($profile['email'] ?? '')) ?></p>
                    </div>
                </div>

                <div class="grid gap-4 sm:grid-cols-2">
                    <div>
                        <label for="profile-name" class="label">Nama lengkap</label>
                        <input id="profile-name" name="name" type="text" required minlength="2" maxlength="120" class="input" value="<?= e((string) ($profile['name'] ?? '')) ?>">
                    </div>
                    <div>
                        <label for="profile-email" class="label">Email</label>
                        <input id="profile-email" name="email" type="email" required maxlength="254" autocomplete="email" class="input" value="<?= e((string) ($profile['email'] ?? '')) ?>">
                        <p class="mt-1 text-[11px] text-slate-400">Email ini juga dipakai untuk masuk.</p>
                    </div>
                </div>

                <div class="flex flex-wrap items-center justify-between gap-3">
                    <p class="text-xs text-slate-400">
                        Login terakhir: <?= e((string) ($profile['last_login_at'] ?? '—')) ?>
                    </p>
                    <button type="submit" class="btn-primary" id="profile-submit">Simpan Profil</button>
                </div>
            </form>
        </div>

        <div class="card card-pad">
            <h3 class="text-sm font-semibold text-slate-900 dark:text-white">Akun &amp; Sinkronisasi</h3>
            <p class="mt-1 text-xs text-slate-500">Atur akun mana yang ikut sinkronisasi otomatis dan mengirim notifikasi email baru.</p>

            <div class="mt-4 divide-y divide-slate-100 dark:divide-slate-800">
                <?php if ($accounts === []): ?>
                    <p class="py-6 text-center text-sm text-slate-500">Belum ada akun Gmail terhubung.</p>
                <?php endif; ?>

                <?php foreach ($accounts as $account): ?>
                    <?php [$label, $badgeClass] = $statusLabel((string) $account['connection_status']); ?>
                    <div class="flex flex-col gap-3 py-4 sm:flex-row sm:items-center sm:justify-between" data-account-row="<?= (int) $account['id'] ?>">
                        <div class="flex min-w-0 items-center gap-3">
                            <?php if (!empty($account['avatar_url'])): ?>
                                <img src="<?= e((string) $account['avatar_url']) ?>" alt="" referrerpolicy="no-referrer" class="h-10 w-10 rounded-full object-cover">
                            <?php else: ?>
                                <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-slate-200 text-sm font-semibold text-slate-600 dark:bg-slate-800 dark:text-slate-300">
                                    <?= e($initial((string) ($account['display_name'] ?: $account['email']))) ?>
                                </span>
                            <?php endif; ?>
                            <div class="min-w-0">
                                <p class="truncate text-sm font-medium text-slate-900 dark:text-white"><?= e((string) ($account['nickname'] ?: $account['display_name'] ?: $account['email'])) ?></p>
                                <p class="truncate text-xs text-slate-500"><?= e((string) $account['email']) ?></p>
                                <div class="mt-1 flex flex-wrap items-center gap-2">
                                    <span class="badge <?= e($badgeClass) ?>"><?= e($label) ?></span>
                                    <span class="text-[11px] text-slate-400">Sinkron terakhir: <?= e((string) ($account['last_sync_at'] ?? 'belum pernah')) ?></span>
                                </div>
                                <?php if (!empty($account['last_error'])): ?>
                                    <p class="mt-1 text-[11px] text-rose-600 dark:text-rose-400"><?= e((string) $account['last_error']) ?></p>
                                <?php endif; ?>
                            </div>
                        </div>

                        <div class="flex shrink-0 flex-wrap items-center gap-4">
                            <label class="flex cursor-pointer items-center gap-2 text-xs font-medium text-slate-600 dark:text-slate-300">
                                <input type="checkbox"
                                       class="h-4 w-4 rounded border-slate-300 text-brand-600 focus:ring-brand-500"
                                       data-account-toggle="sync_enabled"
                                       data-account-id="<?= (int) $account['id'] ?>"
                                       <?= $account['sync_enabled'] ? 'checked' : '' ?>>
                                Sinkron otomatis
                            </label>
                            <label class="flex cursor-pointer items-center gap-2 text-xs font-medium text-slate-600 dark:text-slate-300">
                                <input type="checkbox"
                                       class="h-4 w-4 rounded border-slate-300 text-brand-600 focus:ring-brand-500"
                                       data-account-toggle="notify_new_mail"
                                       data-account-id="<?= (int) $account['id'] ?>"
                                       <?= $account['notify_new_mail'] ? 'checked' : '' ?>>
                                Notifikasi
                            </label>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>

        <div class="card card-pad">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <h3 class="text-sm font-semibold text-slate-900 dark:text-white">Sesi &amp; Perangkat</h3>
                    <p class="mt-1 text-xs text-slate-500">Akhiri sesi yang tidak dikenal untuk mengamankan akun.</p>
                </div>
                <button type="button" class="btn-secondary text-rose-600 hover:bg-rose-50 dark:text-rose-400 dark:hover:bg-rose-500/10" id="revoke-others">
                    Akhiri sesi lain
                </button>
            </div>

            <div class="mt-4 space-y-3" id="session-list">
                <?php foreach ($sessions as $session): ?>
                    <div class="flex flex-col gap-3 rounded-lg border border-slate-200 p-3 dark:border-slate-800 sm:flex-row sm:items-center sm:justify-between" data-session-row="<?= e((string) $session['id']) ?>">
                        <div class="flex min-w-0 items-start gap-3">
                            <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-slate-100 text-slate-500 dark:bg-slate-800 dark:text-slate-300">
                                <?= icon('device', 'h-4 w-4') ?>
                            </span>
                            <div class="min-w-0">
                                <div class="flex flex-wrap items-center gap-2">
                                    <p class="text-sm font-medium text-slate-900 dark:text-white"><?= $session['current'] ? 'Perangkat ini' : 'Perangkat lain' ?></p>
                                    <?php if ($session['current']): ?>
                                        <span class="badge bg-brand-50 text-brand-700 dark:bg-brand-600/10 dark:text-brand-300">Aktif</span>
                                    <?php endif; ?>
                                </div>
                                <p class="truncate text-xs text-slate-500"><?= e((string) ($session['user_agent'] ?: 'User agent tidak diketahui')) ?></p>
                                <p class="mt-1 text-[11px] text-slate-400">
                                    IP <?= e((string) ($session['ip'] ?: '—')) ?> · Aktivitas <?= e((string) $session['last_activity_at']) ?>
                                </p>
                            </div>
                        </div>
                        <?php if (!$session['current']): ?>
                            <button type="button" class="btn-ghost shrink-0 !px-2 text-rose-600 hover:bg-rose-50 dark:text-rose-400 dark:hover:bg-rose-500/10" data-revoke-session="<?= e((string) $session['id']) ?>" title="Akhiri sesi">
                                <?= icon('x', 'h-4 w-4') ?>
                                <span>Akhiri</span>
                            </button>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    </div>

    <div class="min-w-0 space-y-6">
        <div class="card card-pad">
            <h3 class="text-sm font-semibold text-slate-900 dark:text-white">Ubah Password</h3>
            <p class="mt-1 text-xs text-slate-500">Gunakan minimal 10 karakter dan password yang belum pernah dipakai.</p>

            <form id="password-form" class="mt-5 space-y-4">
                <div>
                    <label for="current-password" class="label">Password saat ini</label>
                    <input id="current-password" name="current_password" type="password" required autocomplete="current-password" class="input">
                </div>
                <div>
                    <label for="new-password" class="label">Password baru</label>
                    <input id="new-password" name="new_password" type="password" required minlength="10" autocomplete="new-password" class="input">
                </div>
                <div>
                    <label for="confirm-password" class="label">Konfirmasi password baru</label>
                    <input id="confirm-password" name="confirm_password" type="password" required minlength="10" autocomplete="new-password" class="input">
                </div>
                <button type="submit" class="btn-primary w-full" id="password-submit">Perbarui Password</button>
            </form>
        </div>

        <div class="card card-pad">
            <h3 class="text-sm font-semibold text-slate-900 dark:text-white">Integrasi Google OAuth</h3>
            <p class="mt-1 text-xs text-slate-500">Konfigurasi dibaca dari environment aplikasi.</p>

            <dl class="mt-4 space-y-3 text-sm">
                <div>
                    <dt class="text-xs font-medium uppercase tracking-wide text-slate-400">Status</dt>
                    <dd class="mt-1">
                        <span class="badge <?= $oauth['configured'] ? 'bg-emerald-50 text-emerald-700 dark:bg-emerald-500/10 dark:text-emerald-300' : 'bg-rose-50 text-rose-700 dark:bg-rose-500/10 dark:text-rose-300' ?>">
                            <?= $oauth['configured'] ? 'Terkonfigurasi' : 'Belum dikonfigurasi' ?>
                        </span>
                    </dd>
                </div>
                <div>
                    <dt class="text-xs font-medium uppercase tracking-wide text-slate-400">Client ID</dt>
                    <dd class="mt-1 break-all font-mono text-xs text-slate-700 dark:text-slate-300"><?= e((string) ($oauth['client_id'] ?: '—')) ?></dd>
                </div>
                <div>
                    <dt class="text-xs font-medium uppercase tracking-wide text-slate-400">Redirect URI</dt>
                    <dd class="mt-1 break-all font-mono text-xs text-slate-700 dark:text-slate-300"><?= e((string) ($oauth['redirect_uri'] ?: '—')) ?></dd>
                </div>
                <div>
                    <dt class="text-xs font-medium uppercase tracking-wide text-slate-400">Scope</dt>
                    <dd class="mt-1 space-y-1">
                        <?php foreach ((array) $oauth['scopes'] as $scope): ?>
                            <p class="break-all font-mono text-[11px] text-slate-500"><?= e((string) $scope) ?></p>
                        <?php endforeach; ?>
                    </dd>
                </div>
            </dl>

            <a href="<?= e(url('/accounts')) ?>" class="btn-secondary mt-4 w-full">
                <?= icon('users', 'h-4 w-4') ?>
                Kelola Akun Google
            </a>
        </div>

        <div class="card card-pad">
            <h3 class="text-sm font-semibold text-slate-900 dark:text-white">Backup</h3>
            <p class="mt-1 text-xs text-slate-500">Simpan cadangan terenkripsi akun dan pengaturan secara berkala.</p>
            <a href="<?= e(url('/backup')) ?>" class="btn-secondary mt-4 w-full">
                <?= icon('backup', 'h-4 w-4') ?>
                Buka Backup &amp; Restore
            </a>
        </div>
    </div>
</div>
