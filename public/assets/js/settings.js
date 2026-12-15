(function () {
    'use strict';

    if (!window.EM) return;
    const { api, toast } = window.EM;

    function notifyError(error, title) {
        Swal.fire({
            icon: 'error',
            title: title || 'Gagal',
            text: error && error.message ? error.message : 'Permintaan gagal diproses.',
        });
    }

    function busy(button, state, label) {
        if (!button) return;
        if (!button.dataset.idleLabel) {
            button.dataset.idleLabel = button.textContent;
        }
        button.disabled = state;
        button.textContent = state ? label : button.dataset.idleLabel;
    }

    const profileForm = document.getElementById('profile-form');
    profileForm?.addEventListener('submit', async function (event) {
        event.preventDefault();
        const input = document.getElementById('profile-name');
        const emailInput = document.getElementById('profile-email');
        const submit = document.getElementById('profile-submit');
        const name = input.value.trim();
        const email = emailInput ? emailInput.value.trim() : '';

        if (name.length < 2) {
            toast('warning', 'Nama minimal 2 karakter.');
            return;
        }

        if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email)) {
            toast('warning', 'Alamat email tidak valid.');
            emailInput?.focus();
            return;
        }

        busy(submit, true, 'Menyimpan...');

        try {
            const data = await api('/api/v1/settings/profile', {
                method: 'PATCH',
                body: JSON.stringify({ name: name, email: email }),
            });
            toast('success', data.message || 'Profil diperbarui.');
            const label = document.querySelector('[data-profile-name]');
            if (label) {
                label.textContent = data.name || name;
            }
            document.querySelectorAll('[data-profile-email-display], [data-user-email]').forEach(function (node) {
                node.textContent = data.email || email;
            });
        } catch (error) {
            notifyError(error, 'Profil Gagal Disimpan');
        } finally {
            busy(submit, false);
        }
    });

    const passwordForm = document.getElementById('password-form');
    passwordForm?.addEventListener('submit', async function (event) {
        event.preventDefault();
        const current = document.getElementById('current-password');
        const next = document.getElementById('new-password');
        const confirm = document.getElementById('confirm-password');
        const submit = document.getElementById('password-submit');

        if (next.value !== confirm.value) {
            toast('warning', 'Konfirmasi password baru tidak cocok.');
            return;
        }

        busy(submit, true, 'Memproses...');

        try {
            const data = await api('/api/v1/settings/password', {
                method: 'POST',
                body: JSON.stringify({
                    current_password: current.value,
                    new_password: next.value,
                    confirm_password: confirm.value,
                }),
            });
            passwordForm.reset();
            toast('success', data.message || 'Password berhasil diperbarui.');
        } catch (error) {
            notifyError(error, 'Password Gagal Diperbarui');
        } finally {
            busy(submit, false);
        }
    });

    document.querySelectorAll('[data-account-toggle]').forEach(function (toggle) {
        toggle.addEventListener('change', async function () {
            const accountId = toggle.dataset.accountId;
            const field = toggle.dataset.accountToggle;
            const value = toggle.checked;

            toggle.disabled = true;

            try {
                await api('/api/v1/settings/accounts/' + encodeURIComponent(accountId), {
                    method: 'PATCH',
                    body: JSON.stringify({ [field]: value }),
                });
                toast('success', field === 'sync_enabled'
                    ? (value ? 'Sinkronisasi otomatis diaktifkan.' : 'Sinkronisasi otomatis dimatikan.')
                    : (value ? 'Notifikasi email baru diaktifkan.' : 'Notifikasi email baru dimatikan.'));
            } catch (error) {
                toggle.checked = !value;
                notifyError(error, 'Pengaturan Akun Gagal Disimpan');
            } finally {
                toggle.disabled = false;
            }
        });
    });

    document.querySelectorAll('[data-revoke-session]').forEach(function (button) {
        button.addEventListener('click', async function () {
            const sessionId = button.dataset.revokeSession;
            const result = await Swal.fire({
                icon: 'warning',
                title: 'Akhiri sesi ini?',
                text: 'Perangkat tersebut harus masuk kembali untuk mengakses aplikasi.',
                showCancelButton: true,
                confirmButtonText: 'Akhiri',
                cancelButtonText: 'Batal',
                confirmButtonColor: '#dc2626',
            });

            if (!result.isConfirmed) return;

            busy(button, true, 'Mengakhiri...');

            try {
                const data = await api('/api/v1/settings/sessions/' + encodeURIComponent(sessionId), {
                    method: 'DELETE',
                });
                const row = document.querySelector('[data-session-row="' + sessionId + '"]');
                if (row) row.remove();
                toast('success', data.message || 'Sesi diakhiri.');
            } catch (error) {
                notifyError(error, 'Sesi Gagal Diakhiri');
                busy(button, false);
            }
        });
    });

    document.getElementById('revoke-others')?.addEventListener('click', async function () {
        const button = this;
        const result = await Swal.fire({
            icon: 'warning',
            title: 'Akhiri semua sesi lain?',
            text: 'Semua perangkat lain akan keluar. Perangkat ini tetap masuk.',
            showCancelButton: true,
            confirmButtonText: 'Akhiri semua',
            cancelButtonText: 'Batal',
            confirmButtonColor: '#dc2626',
        });

        if (!result.isConfirmed) return;

        busy(button, true, 'Memproses...');

        try {
            const data = await api('/api/v1/settings/sessions/revoke-others', { method: 'POST' });
            document.querySelectorAll('[data-session-row]').forEach(function (row) {
                if (!row.querySelector('.badge.bg-brand-50, .badge[class*="brand"]')) {
                    row.remove();
                }
            });
            toast('success', data.message || 'Sesi lain diakhiri.');
        } catch (error) {
            notifyError(error, 'Sesi Gagal Diakhiri');
        } finally {
            busy(button, false);
        }
    });

    const oauthForm = document.getElementById('google-oauth-form');
    oauthForm?.addEventListener('submit', async function (event) {
        event.preventDefault();
        const clientIdInput = document.getElementById('google-client-id');
        const secretInput = document.getElementById('google-client-secret');
        const redirectInput = document.getElementById('google-redirect-uri');
        const submit = document.getElementById('google-oauth-submit');
        const clientId = clientIdInput.value.trim();
        const clientSecret = secretInput.value.trim();
        const redirectUri = redirectInput.value.trim();

        if (clientId === '') {
            toast('warning', 'Google Client ID wajib diisi.');
            clientIdInput.focus();
            return;
        }

        if (!/^https?:\/\/.+\/oauth\/google\/callback$/.test(redirectUri)) {
            toast('warning', 'Redirect URI harus berupa URL lengkap dan berakhir dengan /oauth/google/callback.');
            redirectInput.focus();
            return;
        }

        busy(submit, true, 'Menyimpan...');

        try {
            const data = await api('/api/v1/settings/google-oauth', {
                method: 'POST',
                body: JSON.stringify({
                    client_id: clientId,
                    client_secret: clientSecret,
                    redirect_uri: redirectUri,
                }),
            });
            toast('success', data.message || 'Kredensial Google OAuth disimpan.');
            setTimeout(function () { window.location.reload(); }, 700);
        } catch (error) {
            notifyError(error, 'Kredensial Gagal Disimpan');
            busy(submit, false);
        }
    });

    const oauthReset = document.getElementById('google-oauth-reset');
    oauthReset?.addEventListener('click', async function () {
        const result = await Swal.fire({
            icon: 'warning',
            title: 'Hapus kredensial dari dashboard?',
            text: 'Aplikasi akan kembali memakai nilai GOOGLE_CLIENT_ID, GOOGLE_CLIENT_SECRET, dan GOOGLE_REDIRECT_URI dari .env bila tersedia.',
            showCancelButton: true,
            confirmButtonText: 'Hapus',
            cancelButtonText: 'Batal',
            confirmButtonColor: '#dc2626',
        });

        if (!result.isConfirmed) return;

        busy(oauthReset, true, 'Menghapus...');

        try {
            const data = await api('/api/v1/settings/google-oauth', { method: 'DELETE' });
            toast('success', data.message || 'Kredensial dashboard dihapus.');
            setTimeout(function () { window.location.reload(); }, 700);
        } catch (error) {
            notifyError(error, 'Kredensial Gagal Dihapus');
            busy(oauthReset, false);
        }
    });
})();
