(function () {
    'use strict';

    const meta = (name) => document.querySelector('meta[name="' + name + '"]')?.content || '';
    const base = meta('app-url').replace(/\/$/, '');
    const csrf = meta('csrf-token');

    async function api(path, options) {
        options = options || {};
        const headers = Object.assign({ Accept: 'application/json' }, options.headers || {});

        if (options.body && !(options.body instanceof FormData) && !headers['Content-Type']) {
            headers['Content-Type'] = 'application/json';
        }

        if (options.method && options.method !== 'GET' && csrf) {
            headers['X-CSRF-Token'] = csrf;
        }

        const response = await fetch(base + path, Object.assign({ credentials: 'same-origin' }, options, { headers }));
        let payload = null;

        try {
            payload = await response.json();
        } catch (e) {
            payload = null;
        }

        if (response.status === 401 && !path.includes('/auth/login')) {
            window.location.href = base + '/login';
            throw new Error('Sesi berakhir.');
        }

        if (!response.ok || !payload || payload.ok !== true) {
            const message = payload?.error?.message || 'Permintaan gagal diproses.';
            const error = new Error(message);
            error.status = response.status;
            error.payload = payload;
            throw error;
        }

        return payload.data;
    }

    function toast(icon, title) {
        if (typeof Swal === 'undefined') {
            return;
        }
        Swal.fire({
            toast: true,
            position: 'top-end',
            icon: icon,
            title: title,
            showConfirmButton: false,
            timer: 2600,
            timerProgressBar: true,
        });
    }

    window.EM = { api, toast, base };

    // Theme
    document.getElementById('theme-toggle')?.addEventListener('click', function () {
        const isDark = document.documentElement.classList.toggle('dark');
        try {
            localStorage.setItem('em-theme', isDark ? 'dark' : 'light');
        } catch (e) {}
    });

    // Sidebar (mobile)
    const sidebar = document.getElementById('sidebar');
    const overlay = document.getElementById('sidebar-overlay');

    function closeSidebar() {
        sidebar?.classList.add('-translate-x-full');
        overlay?.classList.add('hidden');
    }

    document.getElementById('sidebar-toggle')?.addEventListener('click', function () {
        sidebar?.classList.toggle('-translate-x-full');
        overlay?.classList.toggle('hidden');
    });
    overlay?.addEventListener('click', closeSidebar);

    // User menu
    const userMenu = document.getElementById('user-menu');
    document.getElementById('user-menu-button')?.addEventListener('click', function (event) {
        event.stopPropagation();
        userMenu?.classList.toggle('hidden');
    });
    document.addEventListener('click', function () {
        userMenu?.classList.add('hidden');
    });

    // Logout
    async function doLogout(allDevices) {
        if (typeof Swal !== 'undefined') {
            const result = await Swal.fire({
                icon: 'question',
                title: allDevices ? 'Keluar dari semua perangkat?' : 'Keluar dari aplikasi?',
                text: allDevices ? 'Semua sesi aktif akan diakhiri.' : undefined,
                showCancelButton: true,
                confirmButtonText: 'Keluar',
                cancelButtonText: 'Batal',
                confirmButtonColor: '#dc2626',
            });
            if (!result.isConfirmed) {
                return;
            }
        }

        try {
            const data = await api(allDevices ? '/api/v1/auth/logout-all' : '/api/v1/auth/logout', { method: 'POST' });
            window.location.href = data.redirect;
        } catch (error) {
            if (typeof Swal !== 'undefined') {
                Swal.fire({ icon: 'error', title: 'Gagal keluar', text: error.message });
            }
        }
    }

    document.querySelectorAll('[data-action="logout"]').forEach(function (button) {
        button.addEventListener('click', function () { doLogout(false); });
    });
    document.querySelectorAll('[data-action="logout-all"]').forEach(function (button) {
        button.addEventListener('click', function () { doLogout(true); });
    });

    // Keluar otomatis setelah tidak ada aktivitas (default 2 jam).
    const idleMinutes = parseInt(meta('session-timeout'), 10);
    if (idleMinutes > 0) {
        const limitMs = idleMinutes * 60 * 1000;
        const idleKey = 'em-last-activity';
        let lastActivity = Date.now();
        let lastPersist = 0;
        let loggingOut = false;

        // Sinkron antar-tab: aktivitas di satu tab menahan logout di tab lain.
        try {
            const stored = parseInt(localStorage.getItem(idleKey), 10);
            if (!isNaN(stored) && stored > lastActivity - limitMs && stored <= Date.now()) {
                lastActivity = stored;
            }
        } catch (e) {}

        function publishActivity() {
            if (lastActivity - lastPersist < 15000) {
                return;
            }

            lastPersist = lastActivity;

            try {
                localStorage.setItem(idleKey, String(lastActivity));
            } catch (e) {}
        }

        function markActivity() {
            lastActivity = Date.now();
            publishActivity();
        }

        ['mousemove', 'mousedown', 'keydown', 'scroll', 'touchstart', 'wheel'].forEach(function (name) {
            window.addEventListener(name, markActivity, { passive: true });
        });

        window.addEventListener('storage', function (event) {
            if (event.key !== idleKey) {
                return;
            }

            const stored = parseInt(event.newValue, 10);
            if (!isNaN(stored) && stored > lastActivity && stored <= Date.now()) {
                lastActivity = stored;
            }
        });

        function checkIdle() {
            try {
                const stored = parseInt(localStorage.getItem(idleKey), 10);
                if (!isNaN(stored) && stored > lastActivity && stored <= Date.now()) {
                    lastActivity = stored;
                }
            } catch (e) {}

            if (loggingOut || Date.now() - lastActivity < limitMs) {
                return;
            }

            loggingOut = true;

            try {
                localStorage.removeItem(idleKey);
            } catch (e) {}

            api('/api/v1/auth/logout', { method: 'POST' })
                .catch(function () {})
                .then(function () {
                    window.location.href = base + '/login?expired=1';
                });
        }

        document.addEventListener('visibilitychange', function () {
            if (!document.hidden) {
                checkIdle();
            }
        });

        window.setInterval(checkIdle, 30000);
    }

    // Application update
    document.querySelectorAll('[data-action="app-update"]').forEach(function (button) {
        button.addEventListener('click', async function (event) {
            event.stopPropagation();
            userMenu?.classList.add('hidden');

            if (typeof Swal === 'undefined') {
                return;
            }

            const confirm = await Swal.fire({
                icon: 'question',
                title: 'Update aplikasi sekarang?',
                text: 'Aplikasi akan memeriksa versi terbaru dan menerapkan perubahan. Proses ini butuh beberapa saat.',
                showCancelButton: true,
                confirmButtonText: 'Ya, update',
                cancelButtonText: 'Batal',
            });

            if (!confirm.isConfirmed) {
                return;
            }

            Swal.fire({
                title: 'Memproses pembaruan…',
                text: 'Mohon tunggu, jangan tutup halaman ini.',
                allowOutsideClick: false,
                allowEscapeKey: false,
                showConfirmButton: false,
                didOpen: function () {
                    Swal.showLoading();
                },
            });

            try {
                const data = await api('/api/v1/update/run', { method: 'POST' });
                await Swal.fire({
                    icon: 'success',
                    title: 'Update berhasil',
                    text: data.message || 'Aplikasi berhasil diperbarui.',
                });
                window.location.reload();
            } catch (error) {
                await Swal.fire({
                    icon: 'error',
                    title: 'Update gagal',
                    text: error.message || 'Pembaruan gagal diproses.',
                });
            }
        });
    });

    // Navbar clock
    (function startNavbarClock() {
        const dateEl = document.getElementById('navbar-clock-date');
        const timeEl = document.getElementById('navbar-clock-time');
        if (!dateEl && !timeEl) {
            return;
        }

        const days = ['Minggu', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'];
        const months = ['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];

        function pad(value) {
            return String(value).padStart(2, '0');
        }

        function tick() {
            const now = new Date();
            if (dateEl) {
                dateEl.textContent = days[now.getDay()] + ', ' + now.getDate() + ' ' + months[now.getMonth()] + ' ' + now.getFullYear();
            }
            if (timeEl) {
                timeEl.textContent = pad(now.getHours()) + ':' + pad(now.getMinutes()) + ':' + pad(now.getSeconds());
            }
        }

        tick();
        window.setInterval(tick, 1000);
    })();

    // Flash messages from the server
    const flashData = document.getElementById('flash-data');
    if (flashData) {
        try {
            JSON.parse(flashData.dataset.flashes || '[]').forEach(function (item) {
                const icon = item.type === 'success' ? 'success' : (item.type === 'error' ? 'error' : 'info');
                toast(icon, item.message);
            });
        } catch (e) {}
    }

    // Login form
    const loginForm = document.getElementById('login-form');
    loginForm?.addEventListener('submit', async function (event) {
        event.preventDefault();

        const email = document.getElementById('email');
        const password = document.getElementById('password');
        const errorBox = document.getElementById('login-error');
        const submit = document.getElementById('login-submit');

        errorBox?.classList.add('hidden');
        submit.disabled = true;
        submit.textContent = 'Memproses…';

        try {
            const data = await api('/api/v1/auth/login', {
                method: 'POST',
                body: JSON.stringify({ email: email.value.trim(), password: password.value }),
            });
            window.location.href = data.redirect;
        } catch (error) {
            if (errorBox) {
                errorBox.textContent = error.message;
                errorBox.classList.remove('hidden');
            }
            if (typeof Swal !== 'undefined' && error.status === 429) {
                Swal.fire({ icon: 'warning', title: 'Terlalu banyak percobaan', text: error.message });
            }
            submit.disabled = false;
            submit.textContent = 'Masuk';
        }
    });
})();
