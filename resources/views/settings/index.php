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
            <p class="text-[11px] font-semibold uppercase tracking-[0.08em] text-white/85">Akun terhubung</p>
            <span class="stat-icon"><?= icon('users', 'h-4 w-4') ?></span>
        </div>
        <p class="relative z-10 mt-2 text-3xl font-semibold tracking-[-0.03em] text-white"><?= (int) $summary['connected'] ?> <span class="text-sm font-normal text-white/75">/ <?= (int) $summary['accounts'] ?></span></p>
        <p class="relative z-10 mt-1 text-xs text-white/80">Dari total akun Gmail terdaftar.</p>
    </div>
    <div class="stat-card stat-amber card-pad">
        <div class="relative z-10 flex items-start justify-between gap-2">
            <p class="text-[11px] font-semibold uppercase tracking-[0.08em] text-white/85">Perlu autentikasi</p>
            <span class="stat-icon"><?= icon('alert', 'h-4 w-4') ?></span>
        </div>
        <p class="relative z-10 mt-2 text-3xl font-semibold tracking-[-0.03em] text-white"><?= (int) $summary['needs_reauth'] ?></p>
        <p class="relative z-10 mt-1 text-xs text-white/80">Akun yang tokennya perlu diperbarui.</p>
    </div>
    <div class="stat-card stat-violet card-pad">
        <div class="relative z-10 flex items-start justify-between gap-2">
            <p class="text-[11px] font-semibold uppercase tracking-[0.08em] text-white/85">Sesi aktif</p>
            <span class="stat-icon"><?= icon('device', 'h-4 w-4') ?></span>
        </div>
        <p class="relative z-10 mt-2 text-3xl font-semibold tracking-[-0.03em] text-white"><?= (int) $summary['sessions'] ?></p>
        <p class="relative z-10 mt-1 text-xs text-white/80">Perangkat yang sedang masuk.</p>
    </div>
    <div class="stat-card <?= $oauth['configured'] ? 'stat-emerald' : 'stat-rose' ?> card-pad">
        <div class="relative z-10 flex items-start justify-between gap-2">
            <p class="text-[11px] font-semibold uppercase tracking-[0.08em] text-white/85">Google OAuth</p>
            <span class="stat-icon"><?= icon('shield', 'h-4 w-4') ?></span>
        </div>
        <p class="relative z-10 mt-2 text-3xl font-semibold tracking-[-0.03em] text-white"><?= $oauth['configured'] ? 'Siap' : 'Belum' ?></p>
        <p class="relative z-10 mt-1 text-xs text-white/80"><?= $oauth['configured'] ? 'Client ID dan redirect URI terpasang.' : 'Konfigurasi OAuth belum lengkap.' ?></p>
    </div>
</div>

<div class="grid grid-cols-1 gap-6 lg:grid-cols-2">
    <div class="min-w-0 space-y-6">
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

        <div class="card card-pad scroll-mt-24" id="google-oauth-card">
            <div class="flex items-start justify-between gap-3">
                <div>
                    <h3 class="text-sm font-semibold text-slate-900 dark:text-white">Integrasi Google OAuth</h3>
                    <p class="mt-1 text-xs text-slate-500">Simpan Client ID, Client Secret, dan Redirect URI langsung dari halaman ini. Tidak perlu mengubah <code class="text-[11px]">.env</code>.</p>
                </div>
                <span class="badge shrink-0 <?= $oauth['configured'] ? 'bg-emerald-50 text-emerald-700 dark:bg-emerald-500/10 dark:text-emerald-300' : 'bg-rose-50 text-rose-700 dark:bg-rose-500/10 dark:text-rose-300' ?>">
                    <?= $oauth['configured'] ? 'Siap' : 'Belum' ?>
                </span>
            </div>

            <dl class="mt-4 grid grid-cols-1 gap-3 rounded-lg bg-slate-50 p-3 text-sm dark:bg-slate-800/50">
                <div class="flex items-center justify-between gap-3">
                    <dt class="text-xs font-medium uppercase tracking-wide text-slate-400">Sumber kredensial</dt>
                    <dd class="font-medium text-slate-700 dark:text-slate-200"><?= $oauth['source'] === 'dashboard' ? 'Dashboard' : 'Environment (.env)' ?></dd>
                </div>
                <div>
                    <dt class="text-xs font-medium uppercase tracking-wide text-slate-400">Redirect URI aktif</dt>
                    <dd class="mt-1 break-all font-mono text-[11px] text-slate-700 dark:text-slate-300" data-oauth-redirect-display><?= e((string) ($oauth['redirect_uri'] ?: '—')) ?></dd>
                </div>
                <?php if (!empty($oauth['updated_at'])): ?>
                    <div class="flex items-center justify-between gap-3">
                        <dt class="text-xs font-medium uppercase tracking-wide text-slate-400">Terakhir diubah</dt>
                        <dd class="text-xs text-slate-600 dark:text-slate-300"><?= e((string) $oauth['updated_at']) ?></dd>
                    </div>
                <?php endif; ?>
            </dl>

            <form id="google-oauth-form" class="mt-5 space-y-4" autocomplete="off">
                <div>
                    <label for="google-client-id" class="label">Google Client ID</label>
                    <input id="google-client-id" name="client_id" type="text" required maxlength="255"
                           class="input font-mono text-xs" spellcheck="false" autocomplete="off"
                           placeholder="1234567890-xxxxxxxx.apps.googleusercontent.com"
                           value="<?= e((string) ($oauth['client_id_full'] ?? '')) ?>">
                </div>
                <div>
                    <label for="google-client-secret" class="label">Google Client Secret</label>
                    <input id="google-client-secret" name="client_secret" type="password" maxlength="512"
                           class="input font-mono text-xs" spellcheck="false" autocomplete="new-password"
                           placeholder="<?= $oauth['secret_set'] ? 'Tersimpan — kosongkan jika tidak diubah' : 'GOCSPX-...' ?>">
                    <p class="mt-1 text-[11px] text-slate-400">Secret disimpan terenkripsi (AES-256-GCM) di server, tidak ditampilkan kembali.</p>
                </div>
                <div>
                    <label for="google-redirect-uri" class="label">Redirect URI</label>
                    <input id="google-redirect-uri" name="redirect_uri" type="url" required maxlength="255"
                           class="input font-mono text-xs" spellcheck="false" autocomplete="off"
                           placeholder="https://domain-anda/oauth/google/callback"
                           value="<?= e((string) ($oauth['redirect_uri'] ?: ($oauth['default_redirect_uri'] ?? ''))) ?>">
                    <p class="mt-1 text-[11px] text-slate-400">Harus sama persis dengan <strong>Authorized redirect URI</strong> di Google Cloud Console.</p>
                </div>

                <div class="flex flex-wrap items-center gap-2">
                    <button type="submit" class="btn-primary" id="google-oauth-submit">Simpan Kredensial</button>
                    <button type="button" class="btn-secondary" id="google-oauth-reset" <?= $oauth['stored'] ? '' : 'disabled' ?>>
                        Hapus dari Dashboard
                    </button>
                </div>
                <p class="text-[11px] text-slate-400">Tombol hapus mengembalikan aplikasi ke nilai <code>.env</code> (bila ada).</p>
            </form>

            <details class="mt-5 rounded-lg border border-slate-200 dark:border-slate-800" <?= $oauth['configured'] ? '' : 'open' ?>>
                <summary class="cursor-pointer list-none px-3 py-3 text-xs font-semibold text-slate-700 dark:text-slate-200">
                    Cara mendapatkan Client ID, Client Secret, dan Redirect URI
                </summary>
                <div class="space-y-4 border-t border-slate-200 px-3 py-3 text-[11px] leading-relaxed text-slate-600 dark:border-slate-800 dark:text-slate-300">
                    <div>
                        <p class="font-semibold text-slate-800 dark:text-slate-100">1. Buat / pilih project</p>
                        <p>Buka <a class="font-medium text-brand-600 hover:underline dark:text-brand-400" href="https://console.cloud.google.com/projectcreate" target="_blank" rel="noopener noreferrer">Google Cloud Console → New Project</a>. Nama project bebas. Setelah dibuat, pilih project tersebut di menu project di bagian atas. ID project tampil di <a class="font-medium text-brand-600 hover:underline dark:text-brand-400" href="https://console.cloud.google.com/home/dashboard" target="_blank" rel="noopener noreferrer">Dashboard</a>.</p>
                    </div>
                    <div>
                        <p class="font-semibold text-slate-800 dark:text-slate-100">2. Aktifkan API</p>
                        <p>Buka <a class="font-medium text-brand-600 hover:underline dark:text-brand-400" href="https://console.cloud.google.com/apis/library/gmail.googleapis.com" target="_blank" rel="noopener noreferrer">Gmail API</a> → <strong>Enable</strong>. Lalu <a class="font-medium text-brand-600 hover:underline dark:text-brand-400" href="https://console.cloud.google.com/apis/library/drive.googleapis.com" target="_blank" rel="noopener noreferrer">Google Drive API</a> → <strong>Enable</strong>. Tanpa keduanya, sinkronisasi email/Drive akan gagal.</p>
                    </div>
                    <div>
                        <p class="font-semibold text-slate-800 dark:text-slate-100">3. Isi OAuth consent screen</p>
                        <p>Buka <a class="font-medium text-brand-600 hover:underline dark:text-brand-400" href="https://console.cloud.google.com/apis/credentials/consent" target="_blank" rel="noopener noreferrer">OAuth consent screen</a>. Pilih <strong>External</strong> (atau <strong>Internal</strong> bila memakai Google Workspace), isi App name, User support email, dan Developer contact email, lalu simpan. Selama status <strong>Testing</strong>, tambahkan alamat Gmail yang akan dihubungkan ke daftar <strong>Test users</strong>.</p>
                    </div>
                    <div>
                        <p class="font-semibold text-slate-800 dark:text-slate-100">4. Buat OAuth client ID</p>
                        <p>Buka <a class="font-medium text-brand-600 hover:underline dark:text-brand-400" href="https://console.cloud.google.com/apis/credentials" target="_blank" rel="noopener noreferrer">Credentials</a> → <strong>Create credentials</strong> → <strong>OAuth client ID</strong> → Application type: <strong>Web application</strong>. Beri nama, misalnya <em>Email Manager Web</em>.</p>
                    </div>
                    <div>
                        <p class="font-semibold text-slate-800 dark:text-slate-100">5. Daftarkan Redirect URI</p>
                        <p>Di bagian <strong>Authorized redirect URIs</strong> klik <strong>Add URI</strong>, lalu tempel nilai Redirect URI dari kolom di atas (contoh: <code class="break-all rounded bg-slate-100 px-1 py-0.5 dark:bg-slate-800"><?= e((string) ($oauth['redirect_uri'] ?: ($oauth['default_redirect_uri'] ?? ''))) ?></code>). Klik <strong>Create</strong>.</p>
                    </div>
                    <div>
                        <p class="font-semibold text-slate-800 dark:text-slate-100">6. Salin kredensial ke form ini</p>
                        <p>Dialog hasil pembuatan menampilkan <strong>Client ID</strong> dan <strong>Client secret</strong>. Salin keduanya ke form di atas. Secret juga bisa dilihat lagi lewat ikon mata di daftar Credentials atau file JSON yang diunduh.</p>
                    </div>
                    <div>
                        <p class="font-semibold text-slate-800 dark:text-slate-100">7. Simpan lalu hubungkan akun</p>
                        <p>Klik <strong>Simpan Kredensial</strong>. Status berubah menjadi <strong>Siap</strong>. Lanjut ke <a class="font-medium text-brand-600 hover:underline dark:text-brand-400" href="<?= e(url('/accounts')) ?>">Akun Google</a> → <strong>Tambah Akun Google</strong>.</p>
                    </div>
                    <div class="rounded-lg bg-amber-50 px-3 py-2 text-amber-800 dark:bg-amber-500/10 dark:text-amber-300">
                        <p class="font-semibold">Jika muncul <code>redirect_uri_mismatch</code></p>
                        <p>Salin ulang Redirect URI persis dari halaman ini (skema, domain, dan path; tanpa garis miring di akhir) ke Authorized redirect URIs di Google Console, lalu coba lagi.</p>
                    </div>
                    <div>
                        <p class="font-semibold text-slate-800 dark:text-slate-100">Scope yang diminta aplikasi</p>
                        <div class="mt-1 space-y-1">
                            <?php foreach ((array) $oauth['scopes'] as $scope): ?>
                                <p class="break-all font-mono text-[10px] text-slate-500"><?= e((string) $scope) ?></p>
                            <?php endforeach; ?>
                        </div>
                        <p class="mt-2">Saat status aplikasi masih <strong>Testing</strong>, refresh token untuk akun di luar test user dapat kedaluwarsa otomatis. Untuk pemakaian jangka panjang, ajukan <strong>Publish app</strong> di OAuth consent screen.</p>
                    </div>
                </div>
            </details>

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
