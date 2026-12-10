<?php
/** @var array $status */
/** @var bool $oauthConfigured */
$accounts = $status['accounts'];
$summary = $status['summary'];

$statusMeta = [
    'connected' => ['label' => 'Terhubung', 'class' => 'bg-emerald-50 text-emerald-700 dark:bg-emerald-500/10 dark:text-emerald-400'],
    'needs_reauth' => ['label' => 'Perlu autentikasi', 'class' => 'bg-amber-50 text-amber-700 dark:bg-amber-500/10 dark:text-amber-400'],
    'disabled' => ['label' => 'Nonaktif', 'class' => 'bg-slate-100 text-slate-600 dark:bg-slate-800 dark:text-slate-400'],
    'error' => ['label' => 'Error', 'class' => 'bg-rose-50 text-rose-700 dark:bg-rose-500/10 dark:text-rose-400'],
];
$formatDate = static fn (?string $value): string => $value && strtotime($value) ? date('d M Y, H:i', strtotime($value)) : '—';
$cards = [
    ['label' => 'Akun terhubung', 'value' => $summary['total'], 'icon' => 'users', 'tint' => 'stat-sky', 'icon_bg' => 'bg-sky-50 text-sky-600 ring-sky-100 dark:bg-sky-500/10 dark:text-sky-400 dark:ring-sky-500/20'],
    ['label' => 'Status connected', 'value' => $summary['connected'], 'icon' => 'check', 'tint' => 'stat-emerald', 'icon_bg' => 'bg-emerald-50 text-emerald-600 ring-emerald-100 dark:bg-emerald-500/10 dark:text-emerald-400 dark:ring-emerald-500/20'],
    ['label' => 'Perlu autentikasi', 'value' => $summary['needs_reauth'], 'icon' => 'alert', 'tint' => 'stat-amber', 'icon_bg' => 'bg-amber-50 text-amber-600 ring-amber-100 dark:bg-amber-500/10 dark:text-amber-400 dark:ring-amber-500/20'],
    ['label' => 'Tanpa refresh token', 'value' => $summary['missing_refresh'], 'icon' => 'shield', 'tint' => 'stat-violet', 'icon_bg' => 'bg-violet-50 text-violet-600 ring-violet-100 dark:bg-violet-500/10 dark:text-violet-400 dark:ring-violet-500/20'],
];
?>

<div class="mb-6 flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
    <div>
        <h2 class="page-heading">Authentication Manager</h2>
        <p class="mt-1 text-sm text-[#5f6368]">Status token dan autentikasi seluruh akun. Nilai token tidak pernah ditampilkan.</p>
    </div>
    <a href="<?= e(url('/accounts')) ?>" class="btn-secondary"><?= icon('users', 'h-4 w-4') ?> Kelola Akun</a>
</div>

<?php if (!$oauthConfigured): ?>
    <div class="mb-6 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800 dark:border-amber-500/30 dark:bg-amber-500/10 dark:text-amber-300">
        Google OAuth belum dikonfigurasi. Reconnect tidak dapat dijalankan sampai kredensial OAuth diisi di <code>.env</code>.
    </div>
<?php endif; ?>

<div class="mb-6 grid grid-cols-2 gap-4 lg:grid-cols-4">
    <?php foreach ($cards as $card): ?>
        <div class="stat-card <?= e($card['tint']) ?> card-pad">
            <div class="relative z-10 flex items-center justify-between">
                <p class="text-[11px] font-semibold uppercase tracking-[0.08em] text-[#5f6368] dark:text-slate-400"><?= e($card['label']) ?></p>
                <span class="stat-icon <?= e($card['icon_bg']) ?>"><?= icon($card['icon'], 'h-4 w-4') ?></span>
            </div>
            <p class="stat-value relative z-10 mt-3"><?= e((string) $card['value']) ?></p>
        </div>
    <?php endforeach; ?>
</div>

<div class="card overflow-hidden">
    <?php if ($accounts === []): ?>
        <div class="p-5">
            <div class="empty-state">
                <span class="mb-3 flex h-12 w-12 items-center justify-center rounded-full bg-slate-100 text-slate-400 dark:bg-slate-800">
                    <?= icon('shield', 'h-6 w-6') ?>
                </span>
                <h3 class="text-sm font-semibold text-slate-900 dark:text-white">Belum ada akun</h3>
                <p class="mt-1 text-sm text-slate-500">Tambahkan akun Google terlebih dahulu untuk memantau status autentikasi.</p>
                <a href="<?= e(url('/accounts')) ?>" class="btn-primary mt-4">Tambah Akun</a>
            </div>
        </div>
    <?php else: ?>
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="table-head">
                    <tr>
                        <th class="px-5 py-3 font-semibold">Akun</th>
                        <th class="px-5 py-3 font-semibold">Status</th>
                        <th class="px-5 py-3 font-semibold">Access token</th>
                        <th class="px-5 py-3 font-semibold">Refresh token</th>
                        <th class="hidden px-5 py-3 font-semibold lg:table-cell">Autentikasi</th>
                        <th class="hidden px-5 py-3 font-semibold xl:table-cell">Error</th>
                        <th class="px-5 py-3"></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                    <?php foreach ($accounts as $account): ?>
                        <?php
                        $statusInfo = $statusMeta[$account['connection_status']] ?? $statusMeta['error'];
                        $canReconnect = $account['connection_status'] !== 'connected' || !$account['has_refresh_token'];
                        ?>
                        <tr class="hover:bg-slate-50/70 dark:hover:bg-slate-800/40"
                            data-account-id="<?= (int) $account['id'] ?>"
                            data-status="<?= e($account['connection_status']) ?>">
                            <td class="px-5 py-3">
                                <div class="flex items-center gap-3">
                                    <?php if (!empty($account['avatar_url'])): ?>
                                        <img src="<?= e($account['avatar_url']) ?>" alt="" class="h-8 w-8 rounded-full object-cover" referrerpolicy="no-referrer">
                                    <?php else: ?>
                                        <span class="flex h-8 w-8 items-center justify-center rounded-full bg-slate-200 text-xs font-semibold text-slate-600 dark:bg-slate-800 dark:text-slate-300">
                                            <?= e(mb_strtoupper(mb_substr((string) ($account['email']), 0, 1))) ?>
                                        </span>
                                    <?php endif; ?>
                                    <div class="min-w-0">
                                        <p class="truncate font-medium text-slate-900 dark:text-white"><?= e($account['nickname'] ?: $account['display_name'] ?: $account['email']) ?></p>
                                        <p class="truncate text-xs text-slate-500"><?= e($account['email']) ?></p>
                                    </div>
                                </div>
                            </td>
                            <td class="px-5 py-3">
                                <span class="badge <?= e($statusInfo['class']) ?>"><?= e($statusInfo['label']) ?></span>
                            </td>
                            <td class="px-5 py-3">
                                <p class="font-medium <?= $account['access_valid'] ? 'text-emerald-600 dark:text-emerald-400' : 'text-amber-600 dark:text-amber-400' ?>">
                                    <?= $account['access_valid'] ? 'Valid' : ($account['has_access_token'] ? 'Kedaluwarsa' : 'Tidak ada') ?>
                                </p>
                                <p class="text-xs text-slate-400">
                                    <?= $account['access_expires_at'] ? 's/d ' . e($formatDate($account['access_expires_at'])) : '—' ?>
                                </p>
                            </td>
                            <td class="px-5 py-3">
                                <p class="font-medium <?= $account['has_refresh_token'] ? 'text-emerald-600 dark:text-emerald-400' : 'text-rose-600 dark:text-rose-400' ?>">
                                    <?= $account['has_refresh_token'] ? 'Ada' : 'Tidak ada' ?>
                                </p>
                                <p class="text-xs text-slate-400">
                                    <?= $account['refresh_fail_count'] > 0 ? 'Gagal refresh: ' . (int) $account['refresh_fail_count'] . '×' : 'Tidak ada kegagalan' ?>
                                </p>
                            </td>
                            <td class="hidden px-5 py-3 lg:table-cell">
                                <p class="text-xs text-slate-600 dark:text-slate-300">Login: <?= e($formatDate($account['last_authenticated_at'])) ?></p>
                                <p class="text-xs text-slate-400">Refresh: <?= e($formatDate($account['last_refreshed_at'])) ?></p>
                                <p class="text-xs text-slate-400">Sync: <?= e($formatDate($account['last_sync_at'])) ?></p>
                            </td>
                            <td class="hidden max-w-[220px] px-5 py-3 xl:table-cell">
                                <?php if (!empty($account['last_error'])): ?>
                                    <p class="line-clamp-2 text-xs text-rose-600 dark:text-rose-400" title="<?= e($account['last_error']) ?>"><?= e($account['last_error']) ?></p>
                                <?php else: ?>
                                    <span class="text-xs text-slate-400">—</span>
                                <?php endif; ?>
                            </td>
                            <td class="whitespace-nowrap px-5 py-3 text-right">
                                <?php if ($canReconnect): ?>
                                    <button type="button" class="btn-secondary !px-2.5 !py-1.5 text-xs" data-reconnect <?= $oauthConfigured ? '' : 'disabled' ?>>Reconnect</button>
                                <?php endif; ?>
                                <?php if ($account['has_access_token'] || $account['has_refresh_token']): ?>
                                    <button type="button" class="btn-ghost !px-2.5 !py-1.5 text-xs text-rose-600 dark:text-rose-400" data-disconnect>Disconnect</button>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<p class="mt-4 text-xs text-slate-400">
    Refresh token disimpan terenkripsi AES-256-GCM dan tidak pernah ditampilkan. Access token diperbarui otomatis saat kedaluwarsa.
</p>
