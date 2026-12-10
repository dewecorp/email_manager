<?php
/** @var string $mode */
/** @var array $accounts */
/** @var array $initialFilters */
/** @var bool $hasConnectedAccount */

$connected = array_values(array_filter($accounts, static fn (array $a): bool => $a['connection_status'] === 'connected' && (int) $a['is_active'] === 1));
$config = e(json_encode([
    'mode' => $mode,
    'filters' => $initialFilters,
    'accounts' => array_map(static fn (array $a): array => [
        'id' => (int) $a['id'],
        'email' => $a['email'],
        'nickname' => $a['nickname'],
        'display_name' => $a['display_name'],
        'avatar_url' => $a['avatar_url'],
        'is_default' => (int) $a['is_default'] === 1,
        'is_active' => (int) $a['is_active'] === 1,
        'connection_status' => $a['connection_status'],
        'unread_count' => (int) $a['unread_count'],
    ], $accounts),
    'folders' => [
        ['key' => 'inbox', 'label' => 'Inbox'],
        ['key' => 'unread', 'label' => 'Belum dibaca'],
        ['key' => 'starred', 'label' => 'Berbintang'],
        ['key' => 'sent', 'label' => 'Terkirim'],
        ['key' => 'archive', 'label' => 'Arsip'],
        ['key' => 'spam', 'label' => 'Spam'],
        ['key' => 'trash', 'label' => 'Sampah'],
        ['key' => 'all', 'label' => 'Semua email'],
    ],
    'categories' => [
        ['key' => 'all', 'label' => 'Semua'],
        ['key' => 'primary', 'label' => 'Utama'],
        ['key' => 'social', 'label' => 'Sosial'],
        ['key' => 'promotions', 'label' => 'Promosi'],
        ['key' => 'updates', 'label' => 'Pembaruan'],
        ['key' => 'forums', 'label' => 'Forum'],
    ],
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
?>

<div id="inbox-app" data-config="<?= $config ?>" class="min-h-[70vh]">
    <div class="mb-4 flex flex-col gap-3 md:flex-row md:items-center md:justify-between">
        <div class="min-w-0">
            <h2 class="page-heading">
                <?= $mode === 'search' ? 'Pencarian Email' : 'Unified Inbox' ?>
            </h2>
            <p class="mt-1 text-sm text-[#5f6368]">
                <?= $mode === 'search'
                    ? 'Cari email dari seluruh akun pada cache lokal. Klik email untuk membaca isi lengkap dari Gmail.'
                    : 'Semua akun Gmail dalam satu kotak masuk.' ?>
            </p>
        </div>
        <div class="flex shrink-0 flex-wrap items-center gap-2">
            <button type="button" class="btn-secondary" data-sync>
                <?= icon('sync', 'h-4 w-4') ?> Sinkronkan
            </button>
            <button type="button" class="btn-primary" data-compose <?= $hasConnectedAccount ? '' : 'disabled title="Hubungkan akun Gmail terlebih dahulu"' ?>>
                <?= icon('send', 'h-4 w-4') ?> Tulis Email
            </button>
        </div>
    </div>

    <?php if ($accounts === []): ?>
        <div class="card"><div class="p-5">
            <div class="empty-state">
                <span class="mb-3 flex h-12 w-12 items-center justify-center rounded-full bg-slate-100 text-slate-400 dark:bg-slate-800">
                    <?= icon('inbox', 'h-6 w-6') ?>
                </span>
                <h3 class="text-sm font-semibold text-slate-900 dark:text-white">Belum ada akun Gmail</h3>
                <p class="mt-1 max-w-md text-sm text-slate-500">Hubungkan akun Google terlebih dahulu untuk mulai menerima dan mengirim email dari aplikasi.</p>
                <a href="<?= e(url('/accounts')) ?>" class="btn-primary mt-4">Tambah Akun Google</a>
            </div>
        </div></div>
    <?php elseif (!$hasConnectedAccount): ?>
        <div class="mb-4 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800 dark:border-amber-500/30 dark:bg-amber-500/10 dark:text-amber-300">
            Semua akun butuh autentikasi ulang. Buka <a class="font-semibold underline" href="<?= e(url('/auth-manager')) ?>">Authentication Manager</a> untuk menghubungkan ulang.
        </div>
    <?php endif; ?>

    <div class="grid gap-4 md:h-[calc(100vh-11.5rem)] md:grid-cols-[220px_minmax(0,1fr)]">
        <aside class="card inbox-scroll h-fit overflow-hidden bg-gradient-to-b from-[#fbfcfe] to-white md:h-full md:overflow-y-auto dark:from-slate-900 dark:to-slate-900">
            <div class="border-b border-[#eef1f6] p-3 dark:border-slate-800">
                <p class="px-3 pb-2 text-[11px] font-semibold uppercase tracking-[0.1em] text-[#9aa0a6]">Folder</p>
                <div class="space-y-0.5" data-folders></div>
            </div>
            <div class="p-3">
                <p class="px-3 pb-2 text-[11px] font-semibold uppercase tracking-[0.1em] text-[#9aa0a6]">Akun</p>
                <button type="button" class="flex w-full items-center justify-between gap-2 rounded-full px-3 py-2 text-left text-sm text-[#444746] transition hover:bg-[#eef1f6] dark:text-slate-300 dark:hover:bg-slate-800" data-account-all>
                    <span>Semua akun</span>
                    <span class="badge bg-[#e8f0fe] text-[#1a73e8] dark:bg-brand-500/15 dark:text-brand-300" data-all-unread>0</span>
                </button>
                <div class="mt-0.5 space-y-0.5" data-account-filters></div>
            </div>
            <div class="border-t border-[#eef1f6] p-3 dark:border-slate-800">
                <a href="<?= e(url('/accounts')) ?>" class="flex items-center gap-2 rounded-full px-3 py-2 text-xs font-medium text-[#5f6368] transition hover:bg-[#eef1f6] dark:hover:bg-slate-800">
                    <?= icon('plus', 'h-4 w-4') ?> Kelola akun
                </a>
            </div>
        </aside>

        <section class="card flex min-h-0 min-w-0 flex-col overflow-hidden md:h-full">
            <div class="shrink-0 border-b border-slate-100 p-3 dark:border-slate-800">
                <form data-search-form class="flex gap-2">
                    <div class="relative flex-1">
                        <span class="pointer-events-none absolute inset-y-0 left-3.5 flex items-center text-[#5f6368]"><?= icon('search', 'h-4 w-4') ?></span>
                        <input type="search" data-search-input class="search-pill" placeholder="Cari subjek, pengirim, penerima, atau cuplikan…" value="<?= e((string) $initialFilters['q']) ?>" autocomplete="off">
                    </div>
                    <button type="submit" class="btn-secondary">Cari</button>
                    <button type="button" class="btn-ghost !px-2.5" data-reload title="Muat ulang"><?= icon('refresh', 'h-4 w-4') ?></button>
                </form>
                <div class="mt-2 flex flex-wrap items-center justify-between gap-2">
                    <div class="flex min-w-0 items-center gap-2">
                        <label class="flex shrink-0 cursor-pointer items-center gap-1.5 text-xs text-[#5f6368]" title="Pilih semua email yang tampil">
                            <input type="checkbox" class="h-3.5 w-3.5 rounded border-slate-300 text-brand-600 focus:ring-brand-500" data-select-all>
                            <span>Pilih</span>
                        </label>
                        <p class="truncate text-xs text-[#5f6368]" data-result-summary>Memuat email…</p>
                    </div>
                    <label class="flex items-center gap-2 text-xs text-[#5f6368]">
                        <span>Per halaman</span>
                        <select class="rounded-full border border-[#e4e7ee] bg-white px-2.5 py-1 text-xs text-[#3c4043] dark:border-slate-700 dark:bg-slate-900 dark:text-slate-200" data-per-page>
                            <option value="10">10</option>
                            <option value="25" selected>25</option>
                            <option value="50">50</option>
                            <option value="100">100</option>
                        </select>
                    </label>
                </div>
            </div>

            <div class="shrink-0 border-b border-slate-100 px-3 dark:border-slate-800" data-category-tabs-wrap>
                <nav class="category-tabs flex gap-1 overflow-x-auto pb-0.5" data-category-tabs aria-label="Kategori kotak masuk"></nav>
            </div>

            <div data-error class="hidden shrink-0 border-b border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-700 dark:border-rose-500/30 dark:bg-rose-500/10 dark:text-rose-300"></div>

            <div data-bulk-bar class="hidden shrink-0 flex-wrap items-center gap-1.5 border-b border-slate-100 bg-[#f8fafd] px-3 py-2 dark:border-slate-800 dark:bg-slate-900/60">
                <span class="mr-1 text-xs font-semibold text-[#1a73e8] dark:text-brand-300" data-selected-count>0 dipilih</span>
                <button type="button" class="btn-secondary !px-2.5 !py-1 text-xs" data-bulk-action="read">Tandai dibaca</button>
                <button type="button" class="btn-secondary !px-2.5 !py-1 text-xs" data-bulk-action="unread">Belum dibaca</button>
                <button type="button" class="btn-secondary !px-2.5 !py-1 text-xs" data-bulk-action="archive" data-bulk-hide-trash>Arsipkan</button>
                <button type="button" class="btn-secondary !px-2.5 !py-1 text-xs" data-bulk-action="spam" data-bulk-hide-trash>Tandai spam</button>
                <button type="button" class="btn-secondary !px-2.5 !py-1 text-xs text-rose-600 dark:text-rose-400" data-bulk-action="trash" data-bulk-hide-trash>Hapus</button>
                <button type="button" class="btn-secondary !px-2.5 !py-1 text-xs" data-bulk-action="untrash" data-bulk-only-trash>Pulihkan</button>
                <button type="button" class="btn-secondary !px-2.5 !py-1 text-xs text-rose-600 dark:text-rose-400" data-bulk-action="delete" data-bulk-only-trash>Hapus permanen</button>
                <button type="button" class="btn-ghost !px-2.5 !py-1 text-xs ml-auto" data-bulk-clear>Batal</button>
            </div>

            <div class="inbox-scroll min-h-0 max-h-[60vh] flex-1 overflow-y-auto md:max-h-none" data-list-scroll>
                <div data-list class="space-y-1 p-2"></div>

                <div data-loading class="hidden p-5">
                    <div class="flex items-center justify-center gap-2 text-sm text-slate-500">
                        <span class="h-4 w-4 animate-spin rounded-full border-2 border-slate-300 border-t-brand-600 dark:border-slate-700 dark:border-t-brand-400"></span>
                        Memuat email…
                    </div>
                </div>

                <div data-empty class="hidden p-5">
                    <div class="empty-state">
                        <span class="mb-3 flex h-12 w-12 items-center justify-center rounded-full bg-slate-100 text-slate-400 dark:bg-slate-800">
                            <?= icon('mail', 'h-6 w-6') ?>
                        </span>
                        <h3 class="text-sm font-semibold text-slate-900 dark:text-white" data-empty-title>Belum ada email</h3>
                        <p class="mt-1 max-w-sm text-sm text-slate-500" data-empty-text>Jalankan sinkronisasi untuk mengambil email dari Gmail.</p>
                        <button type="button" class="btn-secondary mt-4" data-sync>Sinkronkan sekarang</button>
                    </div>
                </div>
            </div>

            <div class="hidden shrink-0 items-center justify-center border-t border-slate-100 p-3 dark:border-slate-800" data-more-wrap>
                <button type="button" class="btn-secondary" data-more>Muat lebih banyak</button>
            </div>
        </section>
    </div>

    <!-- Message detail -->
    <div id="message-panel" class="fixed inset-0 z-50 hidden items-center justify-center bg-slate-950/60 p-0 backdrop-blur-md sm:p-6">
        <div class="message-modal flex h-full w-full flex-col overflow-hidden bg-white shadow-2xl shadow-slate-950/30 dark:bg-slate-900 sm:h-auto sm:max-h-[92vh] sm:max-w-4xl sm:rounded-[28px] sm:border sm:border-white/70 sm:dark:border-slate-700" role="dialog" aria-modal="true" aria-label="Detail email">
            <div class="flex shrink-0 items-center gap-3 border-b border-[#e7eaf0] bg-gradient-to-r from-[#e8f0fe] via-[#f3f7fe] to-white px-4 py-3.5 dark:border-slate-800 dark:from-slate-900 dark:via-slate-900 dark:to-slate-900 sm:px-6">
                <div class="hidden h-11 w-11 shrink-0 items-center justify-center rounded-2xl bg-gradient-to-br from-[#4285f4] via-[#1a73e8] to-[#174ea6] text-white shadow-lg shadow-blue-500/25 sm:flex">
                    <?= icon('mail', 'h-5 w-5') ?>
                </div>
                <div class="min-w-0 flex-1">
                    <p class="truncate text-sm font-semibold text-[#202124] dark:text-white sm:text-base" data-detail-subject>Email</p>
                    <p class="truncate text-xs text-[#5f6368]" data-detail-account></p>
                </div>
                <span class="hidden items-center gap-1.5 rounded-full border border-slate-200 bg-white px-2.5 py-1 text-[11px] font-medium text-slate-500 shadow-sm dark:border-slate-700 dark:bg-slate-900 dark:text-slate-400 sm:inline-flex">
                    <span class="h-1.5 w-1.5 rounded-full bg-emerald-500"></span>
                    Gmail
                </span>
                <button type="button" class="btn-ghost !p-2" data-detail-close aria-label="Tutup"><?= icon('x', 'h-5 w-5') ?></button>
            </div>

            <div class="inbox-scroll min-w-0 flex-1 overflow-x-hidden overflow-y-auto" data-detail-body>
                <div class="min-w-0 p-4 sm:p-6">
                    <div class="flex flex-col items-center justify-center gap-3 py-20 text-sm text-slate-500">
                        <span class="h-8 w-8 animate-spin rounded-full border-[3px] border-slate-200 border-t-brand-600 dark:border-slate-700 dark:border-t-brand-400"></span>
                        Memuat email…
                    </div>
                </div>
            </div>

            <div class="shrink-0 border-t border-slate-200/80 bg-white/95 px-3 py-2.5 backdrop-blur dark:border-slate-800 dark:bg-slate-900/95 sm:px-5">
                <div class="flex flex-wrap items-center gap-1.5" data-detail-actions></div>
            </div>
        </div>
    </div>

    <!-- Compose -->
    <div id="compose-modal" class="fixed inset-0 z-50 hidden items-center justify-center bg-slate-950/60 p-4 backdrop-blur-md">
        <div class="card flex max-h-[92vh] w-full max-w-3xl flex-col overflow-hidden rounded-[24px]">
            <div class="flex items-center justify-between border-b border-[#e7eaf0] bg-gradient-to-r from-[#e8f0fe] via-[#f3f7fe] to-white px-5 py-4 dark:border-slate-800 dark:from-slate-900 dark:via-slate-900 dark:to-slate-900">
                <h3 class="text-sm font-semibold text-[#202124] dark:text-white" data-compose-title>Tulis Email</h3>
                <button type="button" class="btn-ghost !p-1.5" data-compose-close aria-label="Tutup"><?= icon('x', 'h-4 w-4') ?></button>
            </div>
            <form data-compose-form class="flex min-h-0 flex-1 flex-col">
                <div class="min-h-0 flex-1 space-y-3 overflow-y-auto p-5">
                    <div class="grid gap-3 sm:grid-cols-2">
                        <div>
                            <label class="label" for="compose-account">Kirim dari</label>
                            <select id="compose-account" class="input" data-compose-account>
                                <?php foreach ($connected as $account): ?>
                                    <option value="<?= (int) $account['id'] ?>" <?= (int) $account['is_default'] === 1 ? 'selected' : '' ?>>
                                        <?= e($account['nickname'] ?: $account['email']) ?> · <?= e($account['email']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div>
                            <label class="label" for="compose-subject">Subjek</label>
                            <input id="compose-subject" type="text" maxlength="998" class="input" data-compose-subject placeholder="Subjek email">
                        </div>
                    </div>
                    <div>
                        <label class="label" for="compose-to">Kepada</label>
                        <input id="compose-to" type="text" class="input" data-compose-to placeholder="email@contoh.com, email2@contoh.com" autocomplete="off">
                    </div>
                    <div class="grid gap-3 sm:grid-cols-2">
                        <div>
                            <label class="label" for="compose-cc">CC</label>
                            <input id="compose-cc" type="text" class="input" data-compose-cc placeholder="Opsional" autocomplete="off">
                        </div>
                        <div>
                            <label class="label" for="compose-bcc">BCC</label>
                            <input id="compose-bcc" type="text" class="input" data-compose-bcc placeholder="Opsional" autocomplete="off">
                        </div>
                    </div>
                    <div>
                        <label class="label" for="compose-body">Isi email</label>
                        <textarea id="compose-body" rows="10" class="input resize-y" data-compose-body placeholder="Tulis pesan…"></textarea>
                    </div>
                    <div>
                        <label class="label" for="compose-attachments">Lampiran</label>
                        <input id="compose-attachments" type="file" multiple class="block w-full cursor-pointer rounded-lg border border-dashed border-slate-300 bg-slate-50 px-3 py-2 text-sm text-slate-600 file:mr-3 file:rounded-md file:border-0 file:bg-brand-600 file:px-3 file:py-1.5 file:text-xs file:font-medium file:text-white dark:border-slate-700 dark:bg-slate-950/40 dark:text-slate-300" data-compose-files>
                        <p class="mt-1 text-xs text-slate-400">Maksimal 20 MB per file dan 25 MB total. Lampiran dikirim langsung ke Gmail.</p>
                        <ul class="mt-2 space-y-1 text-xs text-slate-500" data-compose-file-list></ul>
                    </div>
                </div>
                <div class="flex items-center justify-between gap-2 border-t border-slate-200 px-5 py-3 dark:border-slate-800">
                    <p class="text-xs text-slate-400" data-compose-status></p>
                    <div class="flex gap-2">
                        <button type="button" class="btn-secondary" data-compose-close>Batal</button>
                        <button type="submit" class="btn-primary" data-compose-send><?= icon('send', 'h-4 w-4') ?> Kirim</button>
                    </div>
                </div>
            </form>
        </div>
    </div>
</div>
