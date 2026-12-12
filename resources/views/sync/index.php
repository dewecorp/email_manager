<?php
/** @var array $accounts */
/** @var array $history */
/** @var array|null $latest */

$connected = count(array_filter($accounts, static fn (array $a): bool => $a['connection_status'] === 'connected' && (int) $a['is_active'] === 1));
$needsReauth = count(array_filter($accounts, static fn (array $a): bool => $a['connection_status'] === 'needs_reauth'));
$formatDate = static fn (?string $value): string => $value && strtotime($value) ? date('d M Y, H:i', strtotime($value)) : '—';
$statusMeta = [
    'success' => ['label' => 'Berhasil', 'class' => 'bg-emerald-50 text-emerald-700 dark:bg-emerald-500/10 dark:text-emerald-400'],
    'failed' => ['label' => 'Gagal', 'class' => 'bg-rose-50 text-rose-700 dark:bg-rose-500/10 dark:text-rose-400'],
    'running' => ['label' => 'Berjalan', 'class' => 'bg-blue-50 text-blue-700 dark:bg-blue-500/10 dark:text-blue-400'],
    'partial' => ['label' => 'Sebagian', 'class' => 'bg-amber-50 text-amber-700 dark:bg-amber-500/10 dark:text-amber-400'],
];
?>

<div class="mb-6 flex flex-col gap-4 md:flex-row md:items-center md:justify-between">
    <div class="min-w-0">
        <h2 class="page-heading">Sinkronisasi</h2>
        <p class="mt-1 text-sm text-[#5f6368]">Sinkronisasi incremental Gmail History API. Worker latar belakang berjalan otomatis tiap beberapa menit.</p>
    </div>
    <div class="flex shrink-0 flex-wrap items-center gap-2">
        <button type="button" class="btn-secondary" data-refresh>Muat ulang status</button>
        <button type="button" class="btn-primary" data-sync-all <?= $connected === 0 ? 'disabled' : '' ?>>
            <?= icon('sync', 'h-4 w-4') ?> Sinkronkan semua
        </button>
    </div>
</div>

<div class="mb-6 grid grid-cols-2 gap-4 lg:grid-cols-4">
    <div class="stat-card stat-blue card-pad">
        <div class="relative z-10 flex items-start justify-between gap-2">
            <p class="text-[11px] font-semibold uppercase tracking-[0.08em] text-white/85">Akun aktif</p>
            <span class="stat-icon"><?= icon('users', 'h-4 w-4') ?></span>
        </div>
        <p class="stat-value relative z-10 mt-3"><?= count($accounts) ?></p>
    </div>
    <div class="stat-card stat-emerald card-pad">
        <div class="relative z-10 flex items-start justify-between gap-2">
            <p class="text-[11px] font-semibold uppercase tracking-[0.08em] text-white/85">Siap disinkron</p>
            <span class="stat-icon"><?= icon('sync', 'h-4 w-4') ?></span>
        </div>
        <p class="stat-value relative z-10 mt-3"><?= $connected ?></p>
    </div>
    <div class="stat-card stat-amber card-pad">
        <div class="relative z-10 flex items-start justify-between gap-2">
            <p class="text-[11px] font-semibold uppercase tracking-[0.08em] text-white/85">Perlu autentikasi</p>
            <span class="stat-icon"><?= icon('alert', 'h-4 w-4') ?></span>
        </div>
        <p class="stat-value relative z-10 mt-3"><?= $needsReauth ?></p>
    </div>
    <div class="stat-card stat-violet card-pad">
        <div class="relative z-10 flex items-start justify-between gap-2">
            <p class="text-[11px] font-semibold uppercase tracking-[0.08em] text-white/85">Sinkron terakhir</p>
            <span class="stat-icon"><?= icon('clock', 'h-4 w-4') ?></span>
        </div>
        <p class="relative z-10 mt-3 text-sm font-semibold text-white"><?= e($formatDate($latest['finished_at'] ?? $latest['started_at'] ?? null)) ?></p>
        <p class="relative z-10 text-xs text-white/80"><?= e($latest['account_email'] ?? 'Belum pernah') ?></p>
    </div>
</div>

<div class="card mb-6 overflow-hidden">
    <div class="flex items-center justify-between border-b border-slate-200 px-5 py-4 dark:border-slate-800">
        <div>
            <h3 class="text-sm font-semibold text-slate-900 dark:text-white">Status akun</h3>
            <p class="text-xs text-slate-500">Sinkron per akun memakai lock agar tidak tumpang tindih.</p>
        </div>
        <span class="badge bg-slate-100 text-slate-500 dark:bg-slate-800 dark:text-slate-400" data-sync-summary><?= count($accounts) ?> akun</span>
    </div>

    <?php if ($accounts === []): ?>
        <div class="p-5">
            <div class="empty-state">
                <span class="mb-3 flex h-12 w-12 items-center justify-center rounded-full bg-slate-100 text-slate-400 dark:bg-slate-800"><?= icon('users', 'h-6 w-6') ?></span>
                <h3 class="text-sm font-semibold text-slate-900 dark:text-white">Belum ada akun</h3>
                <p class="mt-1 text-sm text-slate-500">Tambahkan akun Google terlebih dahulu sebelum menjalankan sinkronisasi.</p>
                <a href="<?= e(url('/accounts')) ?>" class="btn-primary mt-4">Tambah Akun</a>
            </div>
        </div>
    <?php else: ?>
        <div class="divide-y divide-slate-100 dark:divide-slate-800" data-account-list>
            <?php foreach ($accounts as $account): ?>
                <?php
                $canSync = $account['connection_status'] === 'connected' && (int) $account['is_active'] === 1;
                $badge = $account['connection_status'] === 'connected'
                    ? 'bg-emerald-50 text-emerald-700 dark:bg-emerald-500/10 dark:text-emerald-400'
                    : 'bg-amber-50 text-amber-700 dark:bg-amber-500/10 dark:text-amber-400';
                ?>
                <div class="flex flex-col gap-3 px-5 py-4 sm:flex-row sm:items-center sm:justify-between"
                     data-account-row="<?= (int) $account['id'] ?>">
                    <div class="flex min-w-0 items-center gap-3">
                        <?php if (!empty($account['avatar_url'])): ?>
                            <img src="<?= e($account['avatar_url']) ?>" alt="" class="h-9 w-9 rounded-full object-cover" referrerpolicy="no-referrer">
                        <?php else: ?>
                            <span class="flex h-9 w-9 items-center justify-center rounded-full bg-slate-200 text-xs font-semibold text-slate-600 dark:bg-slate-800 dark:text-slate-300">
                                <?= e(mb_strtoupper(mb_substr((string) $account['email'], 0, 1))) ?>
                            </span>
                        <?php endif; ?>
                        <div class="min-w-0">
                            <p class="truncate text-sm font-medium text-slate-900 dark:text-white"><?= e($account['nickname'] ?: $account['display_name'] ?: $account['email']) ?></p>
                            <p class="truncate text-xs text-slate-500"><?= e($account['email']) ?></p>
                        </div>
                    </div>
                    <div class="flex flex-wrap items-center gap-3 text-xs">
                        <span class="badge <?= e($badge) ?>"><?= e($account['connection_status'] === 'connected' ? 'Terhubung' : 'Perlu autentikasi') ?></span>
                        <span class="text-slate-400">Sync: <?= e($formatDate($account['last_sync_at'])) ?></span>
                        <span class="text-slate-400">History: <?= e($account['last_history_id'] ? 'tersimpan' : 'belum ada') ?></span>
                        <button type="button" class="btn-secondary !px-2.5 !py-1.5 text-xs" data-sync-account="<?= (int) $account['id'] ?>" <?= $canSync ? '' : 'disabled' ?>>
                            Sinkronkan
                        </button>
                    </div>
                    <?php if (!empty($account['last_error'])): ?>
                        <p class="w-full text-xs text-rose-600 dark:text-rose-400 sm:order-last"><?= e($account['last_error']) ?></p>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>

<!-- sync-history-scroll:v3 -->
<style nonce="<?= e(csp_nonce()) ?>">
    .sync-history-scroll {
        max-height: 26rem;
        overflow: auto;
        overscroll-behavior: contain;
    }
    .sync-history-scroll thead th {
        position: sticky;
        top: 0;
        z-index: 20;
        background-color: #ffffff;
    }
    .dark .sync-history-scroll thead th {
        background-color: #0f172a;
    }
</style>

<div class="card overflow-hidden">
    <div class="flex items-center justify-between border-b border-slate-200 px-5 py-4 dark:border-slate-800">
        <div>
            <h3 class="text-sm font-semibold text-slate-900 dark:text-white">Riwayat sinkronisasi</h3>
            <p class="text-xs text-slate-500">100 aktivitas terakhir, otomatis dihapus setelah 24 jam.</p>
        </div>
        <button type="button" class="btn-ghost !px-2.5 !py-1.5 text-xs" data-refresh>Refresh</button>
    </div>

    <?php if ($history === []): ?>
        <div class="p-5 text-sm text-slate-500">Belum ada riwayat sinkronisasi.</div>
    <?php else: ?>
        <div class="scroll-panel sync-history-scroll" style="max-height: 26rem; overflow: auto; overscroll-behavior: contain;">
            <table class="w-full text-sm">
                <thead class="table-head sticky-head">
                    <tr>
                        <th class="px-5 py-3 font-semibold">Waktu</th>
                        <th class="px-5 py-3 font-semibold">Akun</th>
                        <th class="px-5 py-3 font-semibold">Tipe</th>
                        <th class="px-5 py-3 font-semibold">Status</th>
                        <th class="px-5 py-3 font-semibold">Pesan</th>
                        <th class="px-5 py-3 font-semibold">Durasi</th>
                        <th class="hidden px-5 py-3 font-semibold xl:table-cell">Error</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 dark:divide-slate-800" data-history-body>
                    <?php foreach ($history as $row): ?>
                        <?php $status = $statusMeta[$row['status']] ?? $statusMeta['failed']; ?>
                        <tr class="hover:bg-slate-50/70 dark:hover:bg-slate-800/40">
                            <td class="whitespace-nowrap px-5 py-3 text-xs text-slate-500"><?= e($formatDate($row['started_at'])) ?></td>
                            <td class="px-5 py-3">
                                <p class="max-w-[220px] truncate text-xs font-medium text-slate-700 dark:text-slate-200"><?= e($row['account_email']) ?></p>
                            </td>
                            <td class="px-5 py-3 text-xs text-slate-500"><?= e($row['type']) ?></td>
                            <td class="px-5 py-3"><span class="badge <?= e($status['class']) ?>"><?= e($status['label']) ?></span></td>
                            <td class="px-5 py-3 text-xs text-slate-500"><?= (int) $row['messages_fetched'] ?></td>
                            <td class="px-5 py-3 text-xs text-slate-500"><?= $row['duration_ms'] !== null ? number_format(((int) $row['duration_ms']) / 1000, 1) . ' dtk' : '—' ?></td>
                            <td class="hidden max-w-[280px] px-5 py-3 xl:table-cell">
                                <?php if (!empty($row['error_message'])): ?>
                                    <p class="line-clamp-2 text-xs text-rose-600 dark:text-rose-400" title="<?= e($row['error_message']) ?>"><?= e($row['error_message']) ?></p>
                                <?php else: ?>
                                    <span class="text-xs text-slate-400">—</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>
