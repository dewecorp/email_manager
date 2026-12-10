(function () {
    'use strict';

    if (!window.EM) return;
    const { api, toast } = window.EM;

    const backupForm = document.getElementById('backup-form');
    const restoreForm = document.getElementById('restore-form');

    function showError(error, title) {
        Swal.fire({ icon: 'error', title: title || 'Gagal', text: error.message || 'Permintaan gagal diproses.' });
    }

    function setBusy(button, busy, label) {
        if (!button) return;
        const span = button.querySelector('span');
        button.disabled = busy;
        if (span) {
            if (!span.dataset.idleLabel) {
                span.dataset.idleLabel = span.textContent;
            }
            span.textContent = busy ? label : span.dataset.idleLabel;
        }
    }

    backupForm?.addEventListener('submit', async function (event) {
        event.preventDefault();
        const password = document.getElementById('backup-password').value;
        const includeCredentials = document.getElementById('include-credentials').checked;
        const submit = document.getElementById('backup-submit');

        setBusy(submit, true, 'Menyiapkan backup...');

        try {
            const response = await fetch(window.EM.base + '/api/v1/backup/create', {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-Token': document.querySelector('meta[name="csrf-token"]')?.content || '',
                },
                body: JSON.stringify({ password: password, include_credentials: includeCredentials }),
            });

            if (!response.ok) {
                const data = await response.json().catch(function () { return {}; });
                throw new Error(data.error && data.error.message ? data.error.message : 'Gagal membuat backup.');
            }

            const blob = await response.blob();
            const disposition = response.headers.get('content-disposition') || '';
            const match = disposition.match(/filename="?([^";]+)"?/i);
            const filename = match && match[1] ? match[1] : 'email_manager_backup.emgm.zip';

            const url = window.URL.createObjectURL(blob);
            const a = document.createElement('a');
            a.href = url;
            a.download = filename;
            document.body.appendChild(a);
            a.click();
            a.remove();
            window.URL.revokeObjectURL(url);

            document.getElementById('backup-password').value = '';
            toast('success', 'Backup berhasil diunduh.');
        } catch (error) {
            showError(error, 'Backup Gagal');
        } finally {
            setBusy(submit, false);
        }
    });

    restoreForm?.addEventListener('submit', async function (event) {
        event.preventDefault();
        const fileInput = document.getElementById('restore-file');
        const password = document.getElementById('restore-password').value;
        const submit = document.getElementById('restore-submit');

        if (!fileInput.files || !fileInput.files[0]) {
            toast('warning', 'Pilih file backup terlebih dahulu.');
            return;
        }

        const confirm = await Swal.fire({
            icon: 'warning',
            title: 'Pulihkan Backup?',
            text: 'Akun dari file backup akan ditambahkan atau diperbarui pada akun Anda.',
            showCancelButton: true,
            confirmButtonText: 'Pulihkan',
            cancelButtonText: 'Batal',
            confirmButtonColor: '#dc2626',
        });

        if (!confirm.isConfirmed) return;

        setBusy(submit, true, 'Memulihkan...');

        const data = new FormData();
        data.append('backup_file', fileInput.files[0]);
        data.append('password', password);

        try {
            const res = await fetch(window.EM.base + '/api/v1/backup/restore', {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    'X-CSRF-Token': document.querySelector('meta[name="csrf-token"]')?.content || '',
                },
                body: data,
            });

            const result = await res.json().catch(function () { return {}; });
            if (!res.ok || !result.ok) {
                throw new Error(result.error && result.error.message ? result.error.message : 'Pemulihan gagal.');
            }

            Swal.fire({ icon: 'success', title: 'Berhasil', text: result.data.message || 'Backup berhasil dipulihkan.' });
            restoreForm.reset();
        } catch (error) {
            showError(error, 'Pemulihan Gagal');
        } finally {
            setBusy(submit, false);
        }
    });
})();
