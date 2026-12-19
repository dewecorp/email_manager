<?php
/** @var array $accounts */
/** @var array $counts */
/** @var array $initialFilters */
/** @var bool $hasDriveAccount */
/** @var array<string, array<int, string>> $previewAssets */

$config = e(json_encode([
    'accounts' => $accounts,
    'counts' => $counts,
    'filters' => $initialFilters,
    'previewAssets' => $previewAssets ?? [],
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

$needsReconnect = array_values(array_filter($accounts, static fn (array $a): bool => empty($a['drive_ready'])));
?>

<div id="drive-app" data-config="<?= $config ?>" class="min-h-[70vh]">
    <div class="mb-4 flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between">
        <div class="min-w-0">
            <h2 class="page-heading">Google Drive</h2>
            <p class="mt-1 text-sm text-[#5f6368]">
                Semua Drive dari akun yang terhubung dalam satu tempat. File tetap disimpan di Google Drive.
            </p>
        </div>
        <div class="flex shrink-0 flex-wrap items-center gap-2 lg:justify-end">
            <button type="button" class="btn-secondary shrink-0 whitespace-nowrap" data-drive-sync>
                <?= icon('sync', 'h-4 w-4') ?> Sinkronkan
            </button>
            <button type="button" class="btn-secondary shrink-0 whitespace-nowrap" data-new-folder <?= $hasDriveAccount ? '' : 'disabled' ?>>
                <?= icon('folder', 'h-4 w-4') ?> Folder baru
            </button>
            <button type="button" class="btn-primary shrink-0 whitespace-nowrap" data-upload <?= $hasDriveAccount ? '' : 'disabled title="Reconnect akun dengan izin Drive terlebih dahulu"' ?>>
                <?= icon('plus', 'h-4 w-4') ?> Upload
            </button>
        </div>
    </div>

    <?php if ($accounts === []): ?>
        <div class="card"><div class="p-5">
            <div class="empty-state">
                <span class="mb-3 flex h-12 w-12 items-center justify-center rounded-full bg-slate-100 text-slate-400 dark:bg-slate-800">
                    <?= icon('folder', 'h-6 w-6') ?>
                </span>
                <h3 class="text-sm font-semibold text-slate-900 dark:text-white">Belum ada akun Google</h3>
                <p class="mt-1 max-w-md text-sm text-slate-500">Hubungkan akun Google terlebih dahulu untuk mengakses Drive.</p>
                <a href="<?= e(url('/accounts')) ?>" class="btn-primary mt-4">Tambah Akun Google</a>
            </div>
        </div></div>
    <?php elseif (!$hasDriveAccount): ?>
        <div class="mb-4 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800 dark:border-amber-500/30 dark:bg-amber-500/10 dark:text-amber-300">
            Belum ada akun dengan izin Google Drive. Buka
            <a class="font-semibold underline" href="<?= e(url('/auth-manager')) ?>">Authentication Manager</a>,
            klik <strong>Reconnect</strong> pada tiap akun, lalu setujui akses Google Drive.
        </div>
    <?php elseif ($needsReconnect !== []): ?>
        <div class="mb-4 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800 dark:border-amber-500/30 dark:bg-amber-500/10 dark:text-amber-300">
            <?= count($needsReconnect) ?> akun belum memberi izin Drive.
            <a class="font-semibold underline" href="<?= e(url('/auth-manager')) ?>">Reconnect sekarang</a>.
        </div>
    <?php endif; ?>

    <div class="grid gap-4 md:grid-cols-[240px_minmax(0,1fr)]">
        <aside class="card h-fit overflow-hidden bg-gradient-to-b from-[#fbfcfe] to-white dark:from-slate-900 dark:to-slate-900">
            <div class="border-b border-[#eef1f6] p-3 dark:border-slate-800">
                <p class="px-3 pb-2 text-[11px] font-semibold uppercase tracking-[0.1em] text-[#9aa0a6]">Drive</p>
                <div class="space-y-0.5" data-views></div>
            </div>

            <div class="border-b border-[#eef1f6] p-3 dark:border-slate-800">
                <p class="px-3 pb-2 text-[11px] font-semibold uppercase tracking-[0.1em] text-[#9aa0a6]">Akun</p>
                <button type="button" class="flex w-full items-center justify-between gap-2 rounded-full px-3 py-2 text-left text-sm text-[#444746] transition hover:bg-[#eef1f6] dark:text-slate-300 dark:hover:bg-slate-800" data-account-all>
                    <span>Semua akun</span>
                    <span class="badge bg-[#e8f0fe] text-[#1a73e8] dark:bg-brand-500/15 dark:text-brand-300" data-all-count>0</span>
                </button>
                <div class="mt-1 space-y-1" data-account-filters></div>
            </div>

            <div class="p-3">
                <p class="px-3 pb-2 text-[11px] font-semibold uppercase tracking-[0.1em] text-[#9aa0a6]">Penyimpanan</p>
                <div class="space-y-2.5 px-3 pb-1" data-quotas></div>
            </div>
        </aside>

        <section class="card flex min-h-0 min-w-0 flex-col overflow-hidden">
            <div class="shrink-0 border-b border-slate-100 p-3 dark:border-slate-800">
                <form data-search-form class="flex flex-wrap gap-2">
                    <div class="relative min-w-[180px] flex-1">
                        <span class="pointer-events-none absolute inset-y-0 left-3.5 flex items-center text-[#5f6368]"><?= icon('search', 'h-4 w-4') ?></span>
                        <input type="search" data-search-input class="search-pill" placeholder="Cari nama file atau folder…" value="<?= e((string) $initialFilters['q']) ?>" autocomplete="off">
                    </div>
                    <select class="rounded-full border border-[#e4e7ee] bg-white px-3 py-2 text-xs text-[#3c4043] dark:border-slate-700 dark:bg-slate-900 dark:text-slate-200" data-sort>
                        <option value="default">Urut default</option>
                        <option value="name">Nama A-Z</option>
                        <option value="modified">Terbaru</option>
                        <option value="size">Ukuran terbesar</option>
                    </select>
                    <button type="submit" class="btn-secondary">Cari</button>
                </form>
                <div class="mt-2 flex flex-wrap items-center justify-between gap-2">
                    <div class="flex min-w-0 items-center gap-2">
                        <label class="flex shrink-0 cursor-pointer items-center gap-1.5 text-xs text-[#5f6368]" title="Pilih semua file yang tampil">
                            <input type="checkbox" class="h-3.5 w-3.5 rounded border-slate-300 text-brand-600 focus:ring-brand-500" data-select-all>
                            <span>Pilih</span>
                        </label>
                        <nav class="flex min-w-0 items-center gap-1 overflow-x-auto text-xs text-[#5f6368]" data-breadcrumb></nav>
                    </div>
                    <p class="shrink-0 text-xs text-[#5f6368]" data-result-summary>Memuat Drive…</p>
                </div>
            </div>

            <div data-error class="hidden shrink-0 border-b border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-700 dark:border-rose-500/30 dark:bg-rose-500/10 dark:text-rose-300"></div>

            <div data-bulk-bar class="hidden shrink-0 flex-wrap items-center gap-1.5 border-b border-slate-100 bg-[#f8fafd] px-3 py-2 dark:border-slate-800 dark:bg-slate-900/60">
                <span class="mr-1 text-xs font-semibold text-[#1a73e8] dark:text-brand-300" data-selected-count>0 dipilih</span>
                <button type="button" class="btn-secondary !px-2.5 !py-1 text-xs" data-bulk-action="star">Bintangi</button>
                <button type="button" class="btn-secondary !px-2.5 !py-1 text-xs" data-bulk-action="unstar">Hapus bintang</button>
                <button type="button" class="btn-secondary !px-2.5 !py-1 text-xs" data-bulk-action="copylink">Salin link</button>
                <button type="button" class="btn-secondary !px-2.5 !py-1 text-xs" data-bulk-action="share">Publikkan</button>
                <button type="button" class="btn-secondary !px-2.5 !py-1 text-xs" data-bulk-action="unshare">Hentikan publik</button>
                <button type="button" class="btn-secondary !px-2.5 !py-1 text-xs text-rose-600 dark:text-rose-400" data-bulk-action="trash" data-bulk-hide-trash>Hapus</button>
                <button type="button" class="btn-secondary !px-2.5 !py-1 text-xs" data-bulk-action="untrash" data-bulk-only-trash>Pulihkan</button>
                <button type="button" class="btn-secondary !px-2.5 !py-1 text-xs text-rose-600 dark:text-rose-400" data-bulk-action="delete" data-bulk-only-trash>Hapus permanen</button>
                <button type="button" class="btn-ghost !px-2.5 !py-1 text-xs ml-auto" data-bulk-clear>Batal</button>
            </div>

            <div class="min-h-0 flex-1 overflow-y-auto" style="max-height: 62vh;">
                <div data-list class="divide-y divide-slate-100 dark:divide-slate-800"></div>

                <div data-loading class="hidden p-5">
                    <div class="flex items-center justify-center gap-2 text-sm text-slate-500">
                        <span class="h-4 w-4 animate-spin rounded-full border-2 border-slate-300 border-t-brand-600 dark:border-slate-700 dark:border-t-brand-400"></span>
                        Memuat file…
                    </div>
                </div>

                <div data-empty class="hidden p-5">
                    <div class="empty-state">
                        <span class="mb-3 flex h-12 w-12 items-center justify-center rounded-full bg-slate-100 text-slate-400 dark:bg-slate-800">
                            <?= icon('folder', 'h-6 w-6') ?>
                        </span>
                        <h3 class="text-sm font-semibold text-slate-900 dark:text-white" data-empty-title>Belum ada file</h3>
                        <p class="mt-1 max-w-sm text-sm text-slate-500" data-empty-text>Jalankan sinkronisasi untuk mengambil daftar file dari Drive.</p>
                        <button type="button" class="btn-secondary mt-4" data-drive-sync>Sinkronkan sekarang</button>
                    </div>
                </div>
            </div>

            <div class="hidden shrink-0 items-center justify-center border-t border-slate-100 p-3 dark:border-slate-800" data-more-wrap>
                <button type="button" class="btn-secondary" data-more>Muat lebih banyak</button>
            </div>
        </section>
    </div>

    <input type="file" data-upload-input class="hidden" multiple>

    <div data-preview class="fixed inset-0 z-50 hidden items-center justify-center bg-slate-900/60 p-3 backdrop-blur-sm sm:p-6">
        <div class="flex h-full max-h-[92vh] w-full max-w-5xl flex-col overflow-hidden rounded-2xl bg-white shadow-2xl dark:bg-slate-900">
            <div class="flex shrink-0 items-center gap-2 border-b border-slate-200 px-4 py-3 dark:border-slate-800">
                <div class="min-w-0 flex-1">
                    <div class="flex items-center gap-2">
                        <p class="truncate text-sm font-semibold text-slate-900 dark:text-white" data-preview-title>File</p>
                        <span data-preview-public class="hidden shrink-0 items-center gap-1 rounded-full bg-emerald-100 px-2 py-0.5 text-[10px] font-semibold text-emerald-700 dark:bg-emerald-500/15 dark:text-emerald-300"></span>
                    </div>
                    <p class="truncate text-xs text-slate-500" data-preview-meta></p>
                </div>
                <button type="button" class="btn-secondary !p-2" data-preview-action="copylink" title="Salin link publik" aria-label="Salin link publik"><?= icon('link', 'h-4 w-4') ?></button>
                <a data-preview-open class="btn-secondary !px-2.5 !py-1 text-xs" target="_blank" rel="noopener">Buka di Drive</a>
                <a data-preview-download class="btn-secondary !px-2.5 !py-1 text-xs">Download</a>
                <button type="button" class="btn-ghost !p-2" data-preview-close aria-label="Tutup"><?= icon('x', 'h-4 w-4') ?></button>
            </div>
            <div class="min-h-0 flex-1 overflow-auto bg-slate-50 p-3 dark:bg-slate-950" data-preview-body></div>
            <div class="flex flex-wrap gap-1.5 border-t border-slate-200 px-3 py-2 dark:border-slate-800">
                <button type="button" class="btn-ghost !px-2.5 !py-1 text-xs" data-preview-action="star">Bintangi</button>
                <button type="button" class="btn-ghost !px-2.5 !py-1 text-xs" data-preview-action="rename">Ubah nama</button>
                <button type="button" class="btn-ghost !px-2.5 !py-1 text-xs" data-preview-action="move">Pindahkan</button>
                <button type="button" class="btn-ghost !px-2.5 !py-1 text-xs" data-preview-action="share">Jadikan publik</button>
                <button type="button" class="btn-ghost !px-2.5 !py-1 text-xs" data-preview-action="copylink">Salin link publik</button>
                <button type="button" class="btn-ghost !px-2.5 !py-1 text-xs" data-preview-action="copy">Copy ke akun lain</button>
                <button type="button" class="btn-ghost !px-2.5 !py-1 text-xs text-rose-600 dark:text-rose-400 ml-auto" data-preview-action="trash">Hapus</button>
            </div>
        </div>
    </div>
</div>
