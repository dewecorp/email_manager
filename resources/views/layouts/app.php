<?php
/** @var string $pageTitle */
/** @var string $content */
$user = auth_user();
$activeNav = $activeNav ?? '';
$appName = (string) config('app.name', 'Email Manager');

$navigation = [
    ['key' => 'dashboard', 'label' => 'Dashboard', 'icon' => 'dashboard', 'href' => url('/dashboard')],
    ['key' => 'inbox', 'label' => 'Inbox', 'icon' => 'inbox', 'href' => url('/inbox')],
    ['key' => 'drive', 'label' => 'Google Drive', 'icon' => 'folder', 'href' => url('/drive')],
    ['key' => 'accounts', 'label' => 'Akun Google', 'icon' => 'users', 'href' => url('/accounts')],
    ['key' => 'auth-manager', 'label' => 'Authentication', 'icon' => 'shield', 'href' => url('/auth-manager')],
    ['key' => 'sync', 'label' => 'Sinkronisasi', 'icon' => 'sync', 'href' => url('/sync')],
    ['key' => 'search', 'label' => 'Pencarian', 'icon' => 'search', 'href' => url('/search')],
    ['key' => 'backup', 'label' => 'Backup & Restore', 'icon' => 'backup', 'href' => url('/backup')],
];
?>
<!DOCTYPE html>
<html lang="id" class="h-full">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="<?= e(csrf_token()) ?>">
    <meta name="app-url" content="<?= e(url('/')) ?>">
    <meta name="session-timeout" content="<?= (int) config('security.session.lifetime', 120) ?>">
    <title><?= e($pageTitle ?? 'Dashboard') ?> · <?= e($appName) ?></title>
    <link rel="icon" href="<?= e(asset('assets/images/favicon.svg')) ?>" type="image/svg+xml">
    <link rel="stylesheet" href="<?= e(asset('assets/css/app.css')) ?>">
    <link rel="stylesheet" href="<?= e(asset('assets/vendor/sweetalert2/sweetalert2.min.css')) ?>">
    <script nonce="<?= e(csp_nonce()) ?>">
        (function () {
            try {
                var t = localStorage.getItem('em-theme');
                if (t === 'dark' || (!t && window.matchMedia('(prefers-color-scheme: dark)').matches)) {
                    document.documentElement.classList.add('dark');
                }
            } catch (e) {}
        })();
    </script>
</head>
<body class="h-full">
<div class="flex min-h-full">
    <div id="sidebar-overlay" class="fixed inset-0 z-30 hidden bg-slate-900/50 backdrop-blur-sm lg:hidden"></div>

    <aside id="sidebar"
           class="fixed inset-y-0 left-0 z-40 flex w-64 -translate-x-full flex-col border-r border-[#dbe7fb] bg-gradient-to-b from-white via-[#f8fbff] to-[#eef5ff] backdrop-blur-xl transition-transform duration-200 dark:border-slate-800 dark:from-slate-900 dark:via-slate-900 dark:to-slate-950 lg:sticky lg:top-0 lg:h-[100dvh] lg:translate-x-0">
        <div class="flex h-16 items-center gap-3 border-b border-[#e3edfc] px-5 dark:border-slate-800">
            <span class="flex h-10 w-10 items-center justify-center rounded-2xl bg-gradient-to-br from-[#4285f4] via-[#1a73e8] to-[#174ea6] text-sm font-bold text-white shadow-lg shadow-blue-500/25">EM</span>
            <div class="min-w-0 flex-1">
                <p class="truncate text-sm font-semibold tracking-[-0.01em] text-[#202124] dark:text-white"><?= e($appName) ?></p>
                <p class="text-[11px] font-medium uppercase tracking-[0.12em] text-[#80868b]">Multi Account</p>
            </div>
        </div>

        <nav class="sidebar-scroll flex-1 space-y-1 overflow-y-auto scroll-smooth px-3 py-4">
            <p class="px-4 pb-2 text-[11px] font-semibold uppercase tracking-[0.12em] text-[#9aa0a6]">Utama</p>
            <?php foreach ($navigation as $item): ?>
                <a href="<?= e($item['href']) ?>" class="nav-link <?= $activeNav === $item['key'] ? 'nav-link-active' : '' ?>">
                    <?= icon($item['icon'], 'h-5 w-5 shrink-0') ?>
                    <span class="truncate"><?= e($item['label']) ?></span>
                </a>
            <?php endforeach; ?>

            <p class="px-4 pb-2 pt-5 text-[11px] font-semibold uppercase tracking-[0.12em] text-[#9aa0a6]">Sistem</p>
            <a href="<?= e(url('/settings')) ?>" class="nav-link <?= $activeNav === 'settings' ? 'nav-link-active' : '' ?>">
                <?= icon('settings', 'h-5 w-5 shrink-0') ?>
                <span>Pengaturan</span>
            </a>
        </nav>

        <div class="border-t border-[#e3edfc] p-3 dark:border-slate-800">
            <div class="flex items-center gap-3 rounded-2xl bg-[#eaf2ff] px-3 py-2.5 dark:bg-slate-800/60">
                <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-gradient-to-br from-[#1a73e8] to-[#8ab4f8] text-sm font-semibold text-white shadow-sm">
                    <?= e(mb_strtoupper(mb_substr((string) ($user['name'] ?? '?'), 0, 1))) ?>
                </span>
                <div class="min-w-0 flex-1">
                    <p class="truncate text-sm font-medium text-[#202124] dark:text-slate-100"><?= e($user['name'] ?? '') ?></p>
                    <p class="truncate text-xs text-[#5f6368] dark:text-slate-400" data-user-email><?= e($user['email'] ?? '') ?></p>
                </div>
                <button type="button" data-action="logout" class="btn-ghost !p-2" title="Keluar">
                    <?= icon('logout', 'h-4 w-4') ?>
                </button>
            </div>
            <p class="px-3 pt-2 text-[11px] text-[#9aa0a6]">v<?= e((string) config('app.version', '0.1.0')) ?></p>
        </div>
    </aside>

    <div class="flex min-w-0 flex-1 flex-col">
        <header class="sticky top-0 z-20 flex h-16 items-center gap-3 border-b border-[#dbe7fb] bg-[#f2f7ff]/85 px-4 shadow-sm shadow-blue-900/5 backdrop-blur-xl dark:border-slate-800 dark:bg-slate-950/80 sm:px-6">
            <button type="button" id="sidebar-toggle" class="btn-ghost !p-2 lg:hidden" aria-label="Buka menu">
                <?= icon('menu', 'h-5 w-5') ?>
            </button>

            <div class="min-w-0 flex-1">
                <h1 class="truncate text-[17px] font-semibold tracking-[-0.02em] text-[#202124] dark:text-white"><?= e($pageTitle ?? '') ?></h1>
            </div>

            <div class="shrink-0 text-right" aria-label="Waktu saat ini">
                <p id="navbar-clock-date" class="hidden whitespace-nowrap text-[11px] font-medium leading-4 text-[#5f6368] dark:text-slate-400 sm:block">-</p>
                <p id="navbar-clock-time" class="whitespace-nowrap text-[11px] font-semibold tabular-nums leading-4 text-[#202124] dark:text-slate-100 sm:text-sm sm:leading-5">--:--:--</p>
            </div>

            <button type="button" id="theme-toggle" class="btn-ghost !p-2" title="Ganti tema" aria-label="Ganti tema">
                <span class="dark:hidden"><?= icon('moon', 'h-5 w-5') ?></span>
                <span class="hidden dark:inline"><?= icon('sun', 'h-5 w-5') ?></span>
            </button>

            <div class="relative">
                <button type="button" id="user-menu-button" class="flex items-center gap-2 rounded-full border border-transparent px-1.5 py-1 text-sm text-[#5f6368] transition hover:border-[#e4e7ee] hover:bg-white dark:text-slate-300 dark:hover:border-slate-700 dark:hover:bg-slate-800">
                    <span class="flex h-8 w-8 items-center justify-center rounded-full bg-gradient-to-br from-[#1a73e8] to-[#8ab4f8] text-xs font-semibold text-white">
                        <?= e(mb_strtoupper(mb_substr((string) ($user['name'] ?? '?'), 0, 1))) ?>
                    </span>
                    <?= icon('chevron-down', 'h-4 w-4 text-[#9aa0a6]') ?>
                </button>

                <div id="user-menu" class="absolute right-0 mt-2 hidden w-60 overflow-hidden rounded-[20px] border border-[#e4e7ee] bg-white py-2 shadow-gmail-hover dark:border-slate-700 dark:bg-slate-900">
                    <div class="border-b border-[#eef1f6] px-4 py-3 dark:border-slate-800">
                        <p class="truncate text-sm font-semibold text-[#202124] dark:text-white"><?= e($user['name'] ?? '') ?></p>
                        <p class="truncate text-xs text-[#5f6368] dark:text-slate-400" data-user-email><?= e($user['email'] ?? '') ?></p>
                    </div>
                    <a href="<?= e(url('/settings')) ?>" class="mx-2 mt-1 flex items-center gap-2 rounded-full px-3 py-2 text-sm text-[#444746] hover:bg-[#f0f3f8] dark:text-slate-300 dark:hover:bg-slate-800">
                        <?= icon('settings', 'h-4 w-4') ?> Pengaturan
                    </a>
                    <?php if (in_array((string) ($user['role'] ?? ''), ['owner', 'admin'], true)): ?>
                        <button type="button" data-action="app-update" class="mx-2 flex w-[calc(100%-1rem)] items-center gap-2 rounded-full px-3 py-2 text-left text-sm text-[#444746] hover:bg-[#f0f3f8] dark:text-slate-300 dark:hover:bg-slate-800">
                            <?= icon('refresh', 'h-4 w-4') ?> Update
                        </button>
                    <?php endif; ?>
                    <button type="button" data-action="logout" class="mx-2 flex w-[calc(100%-1rem)] items-center gap-2 rounded-full px-3 py-2 text-left text-sm text-[#444746] hover:bg-[#f0f3f8] dark:text-slate-300 dark:hover:bg-slate-800">
                        <?= icon('logout', 'h-4 w-4') ?> Keluar
                    </button>
                    <button type="button" data-action="logout-all" class="mx-2 mb-1 flex w-[calc(100%-1rem)] items-center gap-2 rounded-full px-3 py-2 text-left text-sm text-[#d93025] hover:bg-[#fce8e6] dark:hover:bg-rose-500/10">
                        <?= icon('device', 'h-4 w-4') ?> Keluar semua perangkat
                    </button>
                </div>
            </div>
        </header>

        <main class="flex-1 px-4 py-6 sm:px-6 lg:px-8">
            <div class="mx-auto w-full max-w-7xl">
                <?= $content ?>
            </div>
        </main>
    </div>
</div>

<?php $flashes = pull_flashes(); ?>
<?php if ($flashes !== []): ?>
    <div id="flash-data" data-flashes="<?= e(json_encode($flashes, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) ?>" hidden></div>
<?php endif; ?>

<script src="<?= e(asset('assets/vendor/sweetalert2/sweetalert2.all.min.js')) ?>"></script>
<script src="<?= e(asset('assets/js/app.js')) ?>"></script>
<?php foreach (($pageScripts ?? []) as $script): ?>
    <script src="<?= e(asset($script)) ?>"></script>
<?php endforeach; ?>
</body>
</html>
