<?php
/** @var array $accounts */
/** @var array $categories */
/** @var bool $oauthConfigured */
/** @var string $oauthRedirectUri */

$statusMeta = [
    'connected' => ['label' => 'Terhubung', 'class' => 'bg-emerald-50 text-emerald-700 dark:bg-emerald-500/10 dark:text-emerald-400'],
    'needs_reauth' => ['label' => 'Perlu autentikasi', 'class' => 'bg-amber-50 text-amber-700 dark:bg-amber-500/10 dark:text-amber-400'],
    'disabled' => ['label' => 'Nonaktif', 'class' => 'bg-slate-100 text-slate-600 dark:bg-slate-800 dark:text-slate-400'],
    'error' => ['label' => 'Error', 'class' => 'bg-rose-50 text-rose-700 dark:bg-rose-500/10 dark:text-rose-400'],
];
$formatDate = static fn (?string $value): string => $value && strtotime($value) ? date('d M Y, H:i', strtotime($value)) : '—';
?>

<div class="mb-6 flex flex-col gap-4 md:flex-row md:items-center md:justify-between">
    <div class="min-w-0">
        <h2 class="page-heading">Akun Google</h2>
        <p class="mt-1 text-sm text-[#5f6368]">Kelola <?= count($accounts) ?> akun Gmail yang terhubung.</p>
    </div>
    <div class="flex shrink-0 flex-wrap items-center gap-2">
        <button type="button" class="btn-secondary" data-categories-open>
            <?= icon('archive', 'h-4 w-4') ?> Kategori
        </button>
        <button type="button" class="btn-primary" data-oauth-start <?= $oauthConfigured ? '' : 'disabled title="Google OAuth belum dikonfigurasi"' ?>>
            <?= icon('plus', 'h-4 w-4') ?> Tambah Akun Google
        </button>
    </div>
</div>

<?php if (!$oauthConfigured): ?>
    <div class="mb-6 flex items-start gap-3 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800 dark:border-amber-500/30 dark:bg-amber-500/10 dark:text-amber-300">
        <span class="mt-0.5"><?= icon('alert', 'h-5 w-5') ?></span>
        <div>
            <p class="font-semibold">Google OAuth belum dikonfigurasi</p>
            <p class="mt-1">
                Isi <code class="rounded bg-amber-100 px-1 text-xs dark:bg-amber-500/20">GOOGLE_CLIENT_ID</code>,
                <code class="rounded bg-amber-100 px-1 text-xs dark:bg-amber-500/20">GOOGLE_CLIENT_SECRET</code>, dan
                <code class="rounded bg-amber-100 px-1 text-xs dark:bg-amber-500/20">GOOGLE_REDIRECT_URI</code> di <code class="text-xs">.env</code>.
                Redirect URI: <span class="font-medium"><?= e($oauthRedirectUri ?: '(belum diisi)') ?></span>.
                Panduan ada di <code class="text-xs">docs/03-auth-oauth.md</code>.
            </p>
        </div>
    </div>
<?php endif; ?>

<?php if ($accounts === []): ?>
    <div class="card"><div class="p-5">
        <div class="empty-state">
            <span class="mb-3 flex h-12 w-12 items-center justify-center rounded-full bg-slate-100 text-slate-400 dark:bg-slate-800">
                <?= icon('users', 'h-6 w-6') ?>
            </span>
            <h3 class="text-sm font-semibold text-slate-900 dark:text-white">Belum ada akun terhubung</h3>
            <p class="mt-1 max-w-md text-sm text-slate-500">
                Hubungkan akun Gmail melalui OAuth resmi Google. Password Gmail tidak pernah diminta atau disimpan.
            </p>
            <button type="button" class="btn-primary mt-4" data-oauth-start <?= $oauthConfigured ? '' : 'disabled' ?>>
                <?= icon('plus', 'h-4 w-4') ?> Tambah Akun Google
            </button>
        </div>
    </div></div>
<?php else: ?>
    <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
        <?php foreach ($accounts as $account): ?>
            <?php
            $status = $statusMeta[$account['connection_status']] ?? $statusMeta['error'];
            $json = e(json_encode([
                'id' => (int) $account['id'],
                'email' => $account['email'],
                'nickname' => $account['nickname'],
                'display_name' => $account['display_name'],
                'category_id' => $account['category_id'] !== null ? (int) $account['category_id'] : null,
                'is_active' => (bool) $account['is_active'],
                'is_default' => (bool) $account['is_default'],
                'connection_status' => $account['connection_status'],
                'has_refresh_token' => (bool) $account['has_refresh_token'],
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            ?>
            <div class="card flex flex-col overflow-hidden bg-gradient-to-br from-white via-white to-[#f8fafd] dark:from-slate-900 dark:via-slate-900 dark:to-slate-900" data-account="<?= $json ?>">
                <div class="h-1 w-full <?= $account['connection_status'] === 'connected' ? 'bg-gradient-to-r from-[#34a853] to-[#66bb6a]' : ($account['connection_status'] === 'needs_reauth' ? 'bg-gradient-to-r from-[#fbbc04] to-[#fdd663]' : 'bg-gradient-to-r from-[#ea4335] to-[#f28b82]') ?>"></div>
                <div class="flex items-start gap-3 p-5">
                    <?php if (!empty($account['avatar_url'])): ?>
                        <img src="<?= e($account['avatar_url']) ?>" alt="" class="h-11 w-11 rounded-full object-cover ring-2 ring-white shadow-sm dark:ring-slate-900" referrerpolicy="no-referrer">
                    <?php else: ?>
                        <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-full bg-gradient-to-br from-[#4285f4] to-[#8ab4f8] text-sm font-semibold text-white shadow-sm">
                            <?= e(mb_strtoupper(mb_substr((string) ($account['nickname'] ?: $account['display_name'] ?: $account['email']), 0, 1))) ?>
                        </span>
                    <?php endif; ?>

                    <div class="min-w-0 flex-1">
                        <div class="flex items-center gap-2">
                            <p class="truncate text-sm font-semibold text-[#202124] dark:text-white">
                                <?= e($account['nickname'] ?: $account['display_name'] ?: $account['email']) ?>
                            </p>
                            <?php if ((bool) $account['is_default']): ?>
                                <span class="badge bg-[#e8f0fe] text-[#1a73e8] dark:bg-brand-500/10 dark:text-brand-300">Default</span>
                            <?php endif; ?>
                        </div>
                        <p class="truncate text-xs text-[#5f6368]"><?= e($account['email']) ?></p>
                        <div class="mt-2 flex flex-wrap items-center gap-2">
                            <span class="badge <?= e($status['class']) ?>"><?= e($status['label']) ?></span>
                            <?php if (!empty($account['category_name'])): ?>
                                <span class="badge bg-[#f1f3f4] text-[#5f6368] dark:bg-slate-800 dark:text-slate-300">
                                    <span class="h-1.5 w-1.5 rounded-full" style="background-color: <?= e($account['category_color']) ?>"></span>
                                    <?= e($account['category_name']) ?>
                                </span>
                            <?php endif; ?>
                        </div>
                    </div>

                    <div class="relative shrink-0">
                        <button type="button" class="btn-ghost !p-2" data-menu-toggle aria-label="Menu akun">
                            <?= icon('chevron-down', 'h-4 w-4') ?>
                        </button>
                        <div class="account-menu absolute right-0 z-20 mt-1 hidden w-48 overflow-hidden rounded-xl border border-slate-200 bg-white py-1 shadow-lg dark:border-slate-700 dark:bg-slate-900" data-menu>
                            <button type="button" class="flex w-full items-center gap-2 px-3 py-2 text-left text-sm text-slate-600 hover:bg-slate-50 dark:text-slate-300 dark:hover:bg-slate-800" data-edit>
                                <?= icon('settings', 'h-4 w-4') ?> Pengaturan
                            </button>
                            <button type="button" class="flex w-full items-center gap-2 px-3 py-2 text-left text-sm text-slate-600 hover:bg-slate-50 dark:text-slate-300 dark:hover:bg-slate-800" data-default>
                                <?= icon('check', 'h-4 w-4') ?> Jadikan default
                            </button>
                            <button type="button" class="flex w-full items-center gap-2 px-3 py-2 text-left text-sm text-slate-600 hover:bg-slate-50 dark:text-slate-300 dark:hover:bg-slate-800" data-move-up>
                                <?= icon('chevron-down', 'h-4 w-4 rotate-180') ?> Naikkan urutan
                            </button>
                            <button type="button" class="flex w-full items-center gap-2 px-3 py-2 text-left text-sm text-slate-600 hover:bg-slate-50 dark:text-slate-300 dark:hover:bg-slate-800" data-move-down>
                                <?= icon('chevron-down', 'h-4 w-4') ?> Turunkan urutan
                            </button>
                            <button type="button" class="flex w-full items-center gap-2 px-3 py-2 text-left text-sm text-slate-600 hover:bg-slate-50 dark:text-slate-300 dark:hover:bg-slate-800" data-toggle-active>
                                <?= icon('device', 'h-4 w-4') ?> <?= (bool) $account['is_active'] ? 'Nonaktifkan' : 'Aktifkan' ?>
                            </button>
                            <button type="button" class="flex w-full items-center gap-2 px-3 py-2 text-left text-sm text-slate-600 hover:bg-slate-50 dark:text-slate-300 dark:hover:bg-slate-800" data-labels>
                                <?= icon('tag', 'h-4 w-4') ?> Kelola label
                            </button>
                            <button type="button" class="flex w-full items-center gap-2 px-3 py-2 text-left text-sm text-slate-600 hover:bg-slate-50 dark:text-slate-300 dark:hover:bg-slate-800" data-reconnect>
                                <?= icon('sync', 'h-4 w-4') ?> Reconnect
                            </button>
                            <button type="button" class="flex w-full items-center gap-2 px-3 py-2 text-left text-sm text-amber-700 hover:bg-amber-50 dark:text-amber-400 dark:hover:bg-amber-500/10" data-disconnect>
                                <?= icon('logout', 'h-4 w-4') ?> Disconnect
                            </button>
                            <button type="button" class="flex w-full items-center gap-2 px-3 py-2 text-left text-sm text-rose-600 hover:bg-rose-50 dark:text-rose-400 dark:hover:bg-rose-500/10" data-delete>
                                <?= icon('archive', 'h-4 w-4') ?> Hapus akun
                            </button>
                        </div>
                    </div>
                </div>

                <div class="grid grid-cols-3 gap-2 border-t border-slate-100 px-5 py-3 text-center dark:border-slate-800">
                    <div>
                        <p class="text-[11px] uppercase tracking-wide text-slate-400">Belum dibaca</p>
                        <p class="mt-0.5 text-sm font-semibold text-slate-800 dark:text-slate-200"><?= e((string) $account['unread_count']) ?></p>
                    </div>
                    <div>
                        <p class="text-[11px] uppercase tracking-wide text-slate-400">Refresh token</p>
                        <p class="mt-0.5 text-sm font-semibold <?= $account['has_refresh_token'] ? 'text-emerald-600 dark:text-emerald-400' : 'text-amber-600 dark:text-amber-400' ?>">
                            <?= $account['has_refresh_token'] ? 'Ada' : 'Tidak' ?>
                        </p>
                    </div>
                    <div>
                        <p class="text-[11px] uppercase tracking-wide text-slate-400">Sinkron</p>
                        <p class="mt-0.5 truncate text-xs font-medium text-slate-600 dark:text-slate-300"><?= e($formatDate($account['last_sync_at'])) ?></p>
                    </div>
                </div>

                <div class="mt-auto flex gap-2 border-t border-slate-100 px-5 py-3 dark:border-slate-800">
                    <a href="<?= e(url('/inbox?account=' . (int) $account['id'])) ?>" class="btn-primary flex-1 !py-1.5 text-xs">Buka Inbox</a>
                    <button type="button" class="btn-secondary !py-1.5 text-xs" data-edit>Pengaturan</button>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<!-- Edit account modal -->
<div id="account-modal" class="fixed inset-0 z-50 hidden items-center justify-center bg-slate-900/50 p-4 backdrop-blur-sm">
    <div class="card w-full max-w-md">
        <div class="flex items-center justify-between border-b border-slate-200 px-5 py-4 dark:border-slate-800">
            <h3 class="text-sm font-semibold text-slate-900 dark:text-white">Pengaturan Akun</h3>
            <button type="button" class="btn-ghost !p-1.5" data-modal-close aria-label="Tutup">✕</button>
        </div>
        <form id="account-form" class="space-y-4 p-5">
            <input type="hidden" id="account-id">
            <div>
                <p class="text-xs text-slate-500">Email</p>
                <p id="account-email" class="text-sm font-medium text-slate-800 dark:text-slate-200"></p>
            </div>
            <div>
                <label for="account-nickname" class="label">Nama panggilan</label>
                <input id="account-nickname" type="text" maxlength="120" class="input" placeholder="Opsional">
            </div>
            <div>
                <label for="account-category" class="label">Kategori</label>
                <select id="account-category" class="input">
                    <option value="">Tanpa kategori</option>
                    <?php foreach ($categories as $category): ?>
                        <option value="<?= (int) $category['id'] ?>"><?= e($category['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <label class="flex items-center gap-2 text-sm text-slate-700 dark:text-slate-300">
                <input id="account-active" type="checkbox" class="h-4 w-4 rounded border-slate-300 text-brand-600 focus:ring-brand-500">
                Akun aktif
            </label>
            <label class="flex items-center gap-2 text-sm text-slate-700 dark:text-slate-300">
                <input id="account-default" type="checkbox" class="h-4 w-4 rounded border-slate-300 text-brand-600 focus:ring-brand-500">
                Jadikan akun default
            </label>
            <div class="flex justify-end gap-2 pt-2">
                <button type="button" class="btn-secondary" data-modal-close>Batal</button>
                <button type="submit" class="btn-primary" id="account-save">Simpan</button>
            </div>
        </form>
    </div>
</div>

<!-- Gmail labels modal -->
<div id="label-modal" class="fixed inset-0 z-50 hidden items-center justify-center bg-slate-900/50 p-4 backdrop-blur-sm">
    <div class="card flex max-h-[90vh] w-full max-w-lg flex-col">
        <div class="flex items-center justify-between border-b border-slate-200 px-5 py-4 dark:border-slate-800">
            <div class="min-w-0">
                <h3 class="text-sm font-semibold text-slate-900 dark:text-white">Label Gmail</h3>
                <p class="truncate text-xs text-slate-500" data-label-account></p>
            </div>
            <button type="button" class="btn-ghost !p-1.5" data-modal-close aria-label="Tutup">✕</button>
        </div>
        <div class="min-h-0 flex-1 overflow-y-auto p-5">
            <form id="label-form" class="flex flex-col gap-2 sm:flex-row sm:items-end">
                <input type="hidden" id="label-id">
                <div class="flex-1">
                    <label for="label-name" class="label">Nama label</label>
                    <input id="label-name" type="text" maxlength="225" required class="input" placeholder="Contoh: Penting">
                </div>
                <div>
                    <label for="label-color" class="label">Warna</label>
                    <input id="label-color" type="color" value="#2563eb" class="h-10 w-14 cursor-pointer rounded-lg border border-slate-300 bg-white p-1 dark:border-slate-700 dark:bg-slate-900">
                </div>
                <button type="submit" class="btn-primary h-10" id="label-submit">Tambah</button>
            </form>

            <p class="mt-2 text-xs text-slate-400">Label Gmail disimpan langsung di akun Google. Label sistem tidak dapat diubah.</p>

            <ul class="mt-5 divide-y divide-slate-100 dark:divide-slate-800" data-label-list>
                <li class="py-3 text-sm text-slate-400">Memuat label…</li>
            </ul>
        </div>
    </div>
</div>

<!-- Categories modal -->
<div id="category-modal" class="fixed inset-0 z-50 hidden items-center justify-center bg-slate-900/50 p-4 backdrop-blur-sm">
    <div class="card w-full max-w-lg">
        <div class="flex items-center justify-between border-b border-slate-200 px-5 py-4 dark:border-slate-800">
            <h3 class="text-sm font-semibold text-slate-900 dark:text-white">Kategori Akun</h3>
            <button type="button" class="btn-ghost !p-1.5" data-modal-close aria-label="Tutup">✕</button>
        </div>
        <div class="p-5">
            <form id="category-form" class="flex flex-col gap-2 sm:flex-row sm:items-end">
                <input type="hidden" id="category-id">
                <div class="flex-1">
                    <label for="category-name" class="label">Nama kategori</label>
                    <input id="category-name" type="text" maxlength="60" required class="input" placeholder="Contoh: Organisasi">
                </div>
                <div>
                    <label for="category-color" class="label">Warna</label>
                    <input id="category-color" type="color" value="#64748b" class="h-10 w-14 cursor-pointer rounded-lg border border-slate-300 bg-white p-1 dark:border-slate-700 dark:bg-slate-900">
                </div>
                <button type="submit" class="btn-primary h-10" id="category-submit">Tambah</button>
            </form>

            <ul class="mt-5 divide-y divide-slate-100 dark:divide-slate-800">
                <?php foreach ($categories as $category): ?>
                    <li class="flex items-center gap-3 py-2.5"
                        data-category
                        data-id="<?= (int) $category['id'] ?>"
                        data-name="<?= e($category['name']) ?>"
                        data-color="<?= e($category['color']) ?>"
                        data-system="<?= (int) $category['is_system'] ?>">
                        <span class="h-3 w-3 shrink-0 rounded-full" style="background-color: <?= e($category['color']) ?>"></span>
                        <div class="min-w-0 flex-1">
                            <p class="truncate text-sm font-medium text-slate-800 dark:text-slate-200"><?= e($category['name']) ?></p>
                            <p class="text-xs text-slate-400"><?= (int) $category['account_count'] ?> akun</p>
                        </div>
                        <button type="button" class="btn-ghost !p-1.5" data-category-edit title="Ubah"><?= icon('settings', 'h-4 w-4') ?></button>
                        <?php if (!(int) $category['is_system']): ?>
                            <button type="button" class="btn-ghost !p-1.5 text-rose-600" data-category-delete title="Hapus"><?= icon('archive', 'h-4 w-4') ?></button>
                        <?php endif; ?>
                    </li>
                <?php endforeach; ?>
            </ul>
        </div>
    </div>
</div>
