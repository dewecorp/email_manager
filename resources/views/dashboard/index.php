<?php
/** @var array $stats */
/** @var array $accounts */
$formatDate = static function (?string $value): string {
    if (!$value) {
        return 'Belum pernah';
    }
    $ts = strtotime($value);
    return $ts ? date('d M Y, H:i', $ts) : 'Belum pernah';
};

$statCards = [
    ['label' => 'Total akun', 'value' => $stats['total_accounts'], 'icon' => 'users', 'tone' => 'text-sky-600 dark:text-sky-400', 'icon_bg' => 'bg-sky-50 ring-sky-100 dark:bg-sky-500/10 dark:ring-sky-500/20', 'tint' => 'stat-sky'],
    ['label' => 'Akun aktif', 'value' => $stats['active_accounts'], 'icon' => 'check', 'tone' => 'text-brand-600 dark:text-brand-400', 'icon_bg' => 'bg-brand-50 ring-brand-100 dark:bg-brand-500/10 dark:ring-brand-500/20', 'tint' => 'stat-emerald'],
    ['label' => 'Perlu autentikasi', 'value' => $stats['needs_reauth'], 'icon' => 'alert', 'tone' => 'text-amber-600 dark:text-amber-400', 'icon_bg' => 'bg-amber-50 ring-amber-100 dark:bg-amber-500/10 dark:ring-amber-500/20', 'tint' => 'stat-amber'],
    ['label' => 'Email belum dibaca', 'value' => $stats['unread_total'], 'icon' => 'mail', 'tone' => 'text-brand-600 dark:text-brand-400', 'icon_bg' => 'bg-brand-50 ring-brand-100 dark:bg-brand-500/10 dark:ring-brand-500/20', 'tint' => 'stat-blue'],
    ['label' => 'Masuk hari ini', 'value' => $stats['unread_today'], 'icon' => 'inbox', 'tone' => 'text-indigo-600 dark:text-indigo-400', 'icon_bg' => 'bg-indigo-50 ring-indigo-100 dark:bg-indigo-500/10 dark:ring-indigo-500/20', 'tint' => 'stat-violet'],
];
?>

<div class="mb-6 flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
    <div>
        <h2 class="page-heading">Ringkasan</h2>
        <p class="mt-1 text-sm text-[#5f6368]">Sinkronisasi terakhir: <?= e($formatDate($stats['last_sync_at'])) ?></p>
    </div>
    <div class="flex flex-wrap gap-2">
        <a href="<?= e(url('/accounts')) ?>" class="btn-primary"><?= icon('plus', 'h-4 w-4') ?> Tambah Akun</a>
        <a href="<?= e(url('/inbox')) ?>" class="btn-secondary"><?= icon('inbox', 'h-4 w-4') ?> Unified Inbox</a>
        <a href="<?= e(url('/backup')) ?>" class="btn-secondary"><?= icon('backup', 'h-4 w-4') ?> Backup</a>
        <a href="<?= e(url('/settings')) ?>" class="btn-ghost"><?= icon('settings', 'h-4 w-4') ?> Pengaturan</a>
    </div>
</div>

<div class="grid grid-cols-2 gap-4 lg:grid-cols-5">
    <?php foreach ($statCards as $card): ?>
        <div class="stat-card <?= e($card['tint']) ?> card-pad">
            <div class="relative z-10 flex items-start justify-between gap-2">
                <p class="text-[11px] font-semibold uppercase tracking-[0.08em] text-[#5f6368] dark:text-slate-400"><?= e($card['label']) ?></p>
                <span class="stat-icon <?= e($card['icon_bg']) ?> <?= e($card['tone']) ?>"><?= icon($card['icon'], 'h-4 w-4') ?></span>
            </div>
            <p class="stat-value relative z-10 mt-3"><?= e((string) $card['value']) ?></p>
        </div>
    <?php endforeach; ?>
</div>

<div class="mt-6 card">
    <div class="flex items-center justify-between border-b border-[#eef1f6] px-5 py-4 dark:border-slate-800">
        <div>
            <h2 class="text-sm font-semibold text-[#202124] dark:text-white">Akun Google</h2>
            <p class="mt-0.5 text-xs text-[#5f6368]"><?= count($accounts) ?> akun terhubung</p>
        </div>
        <a href="<?= e(url('/accounts')) ?>" class="btn-secondary !py-1.5">Kelola</a>
    </div>

    <?php if ($accounts === []): ?>
        <div class="p-5">
            <div class="empty-state">
                <span class="mb-3 flex h-12 w-12 items-center justify-center rounded-full bg-[#e8f0fe] text-[#1a73e8] dark:bg-brand-500/10 dark:text-brand-300">
                    <?= icon('users', 'h-6 w-6') ?>
                </span>
                <h3 class="text-sm font-semibold text-[#202124] dark:text-white">Belum ada akun terhubung</h3>
                <p class="mt-1 max-w-sm text-sm text-[#5f6368]">
                    Hubungkan akun Gmail pertama Anda melalui OAuth resmi Google. Tidak perlu memasukkan password Gmail.
                </p>
                <a href="<?= e(url('/accounts')) ?>" class="btn-primary mt-4"><?= icon('plus', 'h-4 w-4') ?> Tambah Akun Google</a>
            </div>
        </div>
    <?php else: ?>
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="table-head">
                    <tr>
                        <th class="px-5 py-3 font-semibold">Akun</th>
                        <th class="px-5 py-3 font-semibold">Kategori</th>
                        <th class="px-5 py-3 font-semibold">Belum dibaca</th>
                        <th class="px-5 py-3 font-semibold">Status</th>
                        <th class="px-5 py-3 font-semibold whitespace-nowrap">Sinkron terakhir</th>
                        <th class="px-5 py-3"></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-[#f1f3f6] dark:divide-slate-800">
                    <?php foreach ($accounts as $account): ?>
                        <?php $connected = $account['connection_status'] === 'connected'; ?>
                        <tr class="transition hover:bg-[#f8fafd] dark:hover:bg-slate-800/40">
                            <td class="px-5 py-3">
                                <div class="flex items-center gap-3">
                                    <?php if (!empty($account['avatar_url'])): ?>
                                        <img src="<?= e($account['avatar_url']) ?>" alt="" class="h-9 w-9 rounded-full object-cover ring-2 ring-white dark:ring-slate-900" referrerpolicy="no-referrer">
                                    <?php else: ?>
                                        <span class="flex h-9 w-9 items-center justify-center rounded-full bg-gradient-to-br from-[#1a73e8] to-[#8ab4f8] text-xs font-semibold text-white">
                                            <?= e(mb_strtoupper(mb_substr((string) ($account['nickname'] ?: $account['display_name'] ?: $account['email']), 0, 1))) ?>
                                        </span>
                                    <?php endif; ?>
                                    <div class="min-w-0">
                                        <p class="truncate font-medium text-[#202124] dark:text-white">
                                            <?= e($account['nickname'] ?: $account['display_name'] ?: $account['email']) ?>
                                        </p>
                                        <p class="truncate text-xs text-[#5f6368]"><?= e($account['email']) ?></p>
                                    </div>
                                </div>
                            </td>
                            <td class="px-5 py-3">
                                <?php if (!empty($account['category_name'])): ?>
                                    <span class="badge bg-[#f1f3f4] text-[#3c4043] dark:bg-slate-800 dark:text-slate-300">
                                        <span class="h-1.5 w-1.5 rounded-full" style="background-color: <?= e($account['category_color']) ?>"></span>
                                        <?= e($account['category_name']) ?>
                                    </span>
                                <?php else: ?>
                                    <span class="text-xs text-[#9aa0a6]">—</span>
                                <?php endif; ?>
                            </td>
                            <td class="px-5 py-3 font-medium text-[#3c4043] dark:text-slate-300"><?= e((string) ($account['unread_count'] ?? 0)) ?></td>
                            <td class="px-5 py-3">
                                <span class="badge <?= $connected ? 'bg-[#e6f4ea] text-[#137333] dark:bg-emerald-500/10 dark:text-emerald-400' : 'bg-[#fef7e0] text-[#b06000] dark:bg-amber-500/10 dark:text-amber-400' ?>">
                                    <span class="h-1.5 w-1.5 rounded-full <?= $connected ? 'bg-[#34a853]' : 'bg-[#fbbc04]' ?>"></span>
                                    <?= $connected ? 'Terhubung' : 'Perlu autentikasi' ?>
                                </span>
                            </td>
                            <td class="whitespace-nowrap px-5 py-3 text-xs text-[#5f6368]"><?= e($formatDate($account['last_sync_at'])) ?></td>
                            <td class="px-5 py-3 text-right">
                                <a href="<?= e(url('/inbox')) ?>" class="btn-secondary whitespace-nowrap !px-3 !py-1.5 text-xs">Buka Inbox</a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>
