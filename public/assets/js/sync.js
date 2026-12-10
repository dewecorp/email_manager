(function () {
    'use strict';

    if (!window.EM) {
        return;
    }

    const { api, toast } = window.EM;

    function showError(error) {
        Swal.fire({ icon: 'error', title: 'Sinkronisasi gagal', text: error.message || 'Permintaan gagal diproses.' });
    }

    async function runSync(url, button, label) {
        if (!window.confirm('Jalankan sinkronisasi sekarang? Proses dapat memerlukan beberapa saat.')) {
            return;
        }

        button.disabled = true;
        const original = button.innerHTML;
        button.textContent = 'Menyinkronkan…';

        try {
            const data = await api(url, { method: 'POST', body: '{}' });
            if (data.summary) {
                toast(
                    data.summary.failed ? 'warning' : 'success',
                    'Selesai: ' + (data.summary.success || 0) + ' berhasil, ' + (data.summary.failed || 0) + ' gagal, ' + (data.summary.skipped || 0) + ' dilewati.'
                );
            } else if (data.result) {
                toast(data.result.status === 'success' ? 'success' : 'warning', data.result.message || 'Sinkronisasi selesai.');
            }
            setTimeout(function () { window.location.reload(); }, 900);
        } catch (error) {
            showError(error);
            button.disabled = false;
            button.innerHTML = original;
        }
    }

    document.querySelectorAll('[data-sync-all]').forEach(function (button) {
        button.addEventListener('click', function () { runSync('/api/v1/sync/run', button, 'Sinkronkan semua'); });
    });

    document.querySelectorAll('[data-sync-account]').forEach(function (button) {
        button.addEventListener('click', function () {
            const id = button.dataset.syncAccount;
            runSync('/api/v1/accounts/' + encodeURIComponent(id) + '/sync', button, 'Sinkronkan');
        });
    });

    document.querySelectorAll('[data-refresh]').forEach(function (button) {
        button.addEventListener('click', function () {
            window.location.reload();
        });
    });
})();
