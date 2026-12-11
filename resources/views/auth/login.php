<div class="mb-8 text-center">
    <span class="mx-auto mb-4 flex h-12 w-12 items-center justify-center rounded-2xl bg-gradient-to-br from-[#4285f4] via-[#1a73e8] to-[#174ea6] text-base font-bold text-white shadow-lg shadow-blue-500/25">EM</span>
    <h1 class="text-xl font-semibold tracking-[-0.02em] text-[#202124] dark:text-white"><?= e(config('app.name', 'Email Manager')) ?></h1>
    <p class="mt-1 text-sm text-[#5f6368]">Masuk untuk mengelola akun Google Anda.</p>
</div>

<div class="card card-pad">
    <p id="session-expired" class="mb-4 hidden rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-800 dark:bg-amber-500/10 dark:text-amber-300">
        Sesi berakhir karena tidak ada aktivitas selama 2 jam. Silakan masuk kembali.
    </p>
    <form id="login-form" class="space-y-4" novalidate>
        <div>
            <label for="email" class="label">Email</label>
            <input id="email" name="email" type="email" autocomplete="username" required
                   class="input" placeholder="nama@contoh.com" autofocus>
        </div>

        <div>
            <label for="password" class="label">Password</label>
            <input id="password" name="password" type="password" autocomplete="current-password" required
                   class="input" placeholder="••••••••">
        </div>

        <p id="login-error" class="hidden rounded-lg bg-rose-50 px-3 py-2 text-sm text-rose-700 dark:bg-rose-500/10 dark:text-rose-300"></p>

        <button type="submit" id="login-submit" class="btn-primary w-full">
            Masuk
        </button>
    </form>
</div>

<p class="mt-6 text-center text-xs text-slate-400">
    Kredensial Google tidak pernah diminta di sini. Akun Gmail dihubungkan melalui OAuth resmi.
</p>

<script nonce="<?= e(csp_nonce()) ?>">
    (function () {
        if (!new URLSearchParams(window.location.search).has('expired')) {
            return;
        }

        var notice = document.getElementById('session-expired');
        if (notice) {
            notice.classList.remove('hidden');
        }
    })();
</script>
