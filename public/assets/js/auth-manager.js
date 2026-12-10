(function () {
    'use strict';

    if (!window.EM) {
        return;
    }

    const { api, toast } = window.EM;

    function showError(error) {
        Swal.fire({
            icon: 'error',
            title: 'Gagal',
            text: error.message || 'Permintaan gagal diproses.',
        });
    }

    function rowAccount(element) {
        const row = element.closest('[data-account-id]');
        return row ? { id: row.dataset.accountId, status: row.dataset.status } : null;
    }

    document.querySelectorAll('[data-reconnect]').forEach(function (button) {
        button.addEventListener('click', async function () {
            const account = rowAccount(button);
            if (!account) return;

            button.disabled = true;
            try {
                const data = await api('/api/v1/accounts/' + account.id + '/reconnect', { method: 'POST', body: '{}' });
                window.location.href = data.auth_url;
            } catch (error) {
                button.disabled = false;
                showError(error);
            }
        });
    });

    document.querySelectorAll('[data-disconnect]').forEach(function (button) {
        button.addEventListener('click', async function () {
            const account = rowAccount(button);
            if (!account) return;

            const result = await Swal.fire({
                icon: 'warning',
                title: 'Putuskan koneksi OAuth?',
                text: 'Akses Gmail akan dicabut. Akun tetap tersimpan dan dapat dihubungkan ulang.',
                showCancelButton: true,
                confirmButtonText: 'Disconnect',
                cancelButtonText: 'Batal',
                confirmButtonColor: '#d97706',
            });
            if (!result.isConfirmed) return;

            try {
                await api('/api/v1/accounts/' + account.id + '/disconnect', { method: 'POST', body: '{}' });
                toast('success', 'Koneksi OAuth diputus.');
                setTimeout(function () { window.location.reload(); }, 650);
            } catch (error) {
                showError(error);
            }
        });
    });
})();
