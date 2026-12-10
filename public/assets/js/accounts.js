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

    function reloadSoon(message) {
        toast('success', message);
        setTimeout(function () { window.location.reload(); }, 650);
    }

    function openModal(element) {
        if (!element) return;
        element.classList.remove('hidden');
        element.classList.add('flex');
    }

    function closeModal(element) {
        if (!element) return;
        element.classList.add('hidden');
        element.classList.remove('flex');
    }

    // Add account via OAuth
    document.querySelectorAll('[data-oauth-start]').forEach(function (button) {
        button.addEventListener('click', async function () {
            button.disabled = true;
            const original = button.innerHTML;
            button.textContent = 'Membuka Google…';

            try {
                const data = await api('/api/v1/accounts/oauth/start', { method: 'POST', body: '{}' });
                window.location.href = data.auth_url;
            } catch (error) {
                button.disabled = false;
                button.innerHTML = original;
                showError(error);
            }
        });
    });

    // Account menus
    document.querySelectorAll('[data-menu-toggle]').forEach(function (toggle) {
        toggle.addEventListener('click', function (event) {
            event.stopPropagation();
            const menu = toggle.parentElement.querySelector('[data-menu]');
            document.querySelectorAll('[data-menu]').forEach(function (other) {
                if (other !== menu) other.classList.add('hidden');
            });
            menu?.classList.toggle('hidden');
        });
    });

    document.addEventListener('click', function () {
        document.querySelectorAll('[data-menu]').forEach(function (menu) {
            menu.classList.add('hidden');
        });
    });

    function accountOf(element) {
        const card = element.closest('[data-account]');
        if (!card) return null;
        try {
            return JSON.parse(card.dataset.account);
        } catch (e) {
            return null;
        }
    }

    // Edit account
    const accountModal = document.getElementById('account-modal');
    const accountForm = document.getElementById('account-form');

    function openEdit(account) {
        if (!account) return;
        document.getElementById('account-id').value = account.id;
        document.getElementById('account-email').textContent = account.email;
        document.getElementById('account-nickname').value = account.nickname || '';
        document.getElementById('account-category').value = account.category_id ? String(account.category_id) : '';
        document.getElementById('account-active').checked = !!account.is_active;
        document.getElementById('account-default').checked = !!account.is_default;
        openModal(accountModal);
    }

    document.querySelectorAll('[data-edit]').forEach(function (button) {
        button.addEventListener('click', function (event) {
            event.stopPropagation();
            openEdit(accountOf(button));
        });
    });

    accountForm?.addEventListener('submit', async function (event) {
        event.preventDefault();
        const id = document.getElementById('account-id').value;
        const save = document.getElementById('account-save');
        const categoryValue = document.getElementById('account-category').value;

        save.disabled = true;
        save.textContent = 'Menyimpan…';

        try {
            await api('/api/v1/accounts/' + id, {
                method: 'PATCH',
                body: JSON.stringify({
                    nickname: document.getElementById('account-nickname').value,
                    category_id: categoryValue === '' ? null : Number(categoryValue),
                    is_active: document.getElementById('account-active').checked,
                    is_default: document.getElementById('account-default').checked,
                }),
            });
            closeModal(accountModal);
            reloadSoon('Akun diperbarui.');
        } catch (error) {
            showError(error);
        } finally {
            save.disabled = false;
            save.textContent = 'Simpan';
        }
    });

    // Reorder accounts
    document.querySelectorAll('[data-move-up], [data-move-down]').forEach(function (button) {
        button.addEventListener('click', async function (event) {
            event.stopPropagation();
            const card = button.closest('[data-account]');
            if (!card) return;

            const grid = card.parentElement;
            const cards = Array.from(grid.querySelectorAll('[data-account]'));
            const index = cards.indexOf(card);
            const direction = button.hasAttribute('data-move-up') ? -1 : 1;
            const target = cards[index + direction];

            if (!target) {
                toast('info', 'Akun sudah berada di urutan paling ' + (direction === -1 ? 'atas' : 'bawah') + '.');
                return;
            }

            if (direction === -1) {
                grid.insertBefore(card, target);
            } else {
                grid.insertBefore(target, card);
            }

            const ids = Array.from(grid.querySelectorAll('[data-account]')).map(function (element) {
                try {
                    return JSON.parse(element.dataset.account).id;
                } catch (e) {
                    return null;
                }
            }).filter(Boolean);

            try {
                await api('/api/v1/accounts/reorder', { method: 'POST', body: JSON.stringify({ ids: ids }) });
                toast('success', 'Urutan akun disimpan.');
                setTimeout(function () { window.location.reload(); }, 500);
            } catch (error) {
                showError(error);
            }
        });
    });

    // Set default
    document.querySelectorAll('[data-default]').forEach(function (button) {
        button.addEventListener('click', async function (event) {
            event.stopPropagation();
            const account = accountOf(button);
            if (!account) return;

            const result = await Swal.fire({
                icon: 'question',
                title: 'Jadikan akun default?',
                text: account.email,
                showCancelButton: true,
                confirmButtonText: 'Jadikan default',
                cancelButtonText: 'Batal',
            });
            if (!result.isConfirmed) return;

            try {
                await api('/api/v1/accounts/' + account.id + '/default', { method: 'POST', body: '{}' });
                reloadSoon('Akun default diperbarui.');
            } catch (error) {
                showError(error);
            }
        });
    });

    // Enable / disable
    document.querySelectorAll('[data-toggle-active]').forEach(function (button) {
        button.addEventListener('click', async function (event) {
            event.stopPropagation();
            const account = accountOf(button);
            if (!account) return;

            try {
                await api('/api/v1/accounts/' + account.id, {
                    method: 'PATCH',
                    body: JSON.stringify({ is_active: !account.is_active }),
                });
                reloadSoon(account.is_active ? 'Akun dinonaktifkan.' : 'Akun diaktifkan.');
            } catch (error) {
                showError(error);
            }
        });
    });

    // Reconnect
    document.querySelectorAll('[data-reconnect]').forEach(function (button) {
        button.addEventListener('click', async function (event) {
            event.stopPropagation();
            const account = accountOf(button);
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

    // Disconnect
    document.querySelectorAll('[data-disconnect]').forEach(function (button) {
        button.addEventListener('click', async function (event) {
            event.stopPropagation();
            const account = accountOf(button);
            if (!account) return;

            const result = await Swal.fire({
                icon: 'warning',
                title: 'Putuskan koneksi OAuth?',
                html: 'Akses aplikasi ke <b>' + account.email + '</b> akan dicabut. Data akun tetap tersimpan dan dapat dihubungkan ulang.',
                showCancelButton: true,
                confirmButtonText: 'Disconnect',
                cancelButtonText: 'Batal',
                confirmButtonColor: '#d97706',
            });
            if (!result.isConfirmed) return;

            try {
                await api('/api/v1/accounts/' + account.id + '/disconnect', { method: 'POST', body: '{}' });
                reloadSoon('Koneksi OAuth diputus.');
            } catch (error) {
                showError(error);
            }
        });
    });

    // Delete
    document.querySelectorAll('[data-delete]').forEach(function (button) {
        button.addEventListener('click', async function (event) {
            event.stopPropagation();
            const account = accountOf(button);
            if (!account) return;

            const result = await Swal.fire({
                icon: 'warning',
                title: 'Hapus akun dari aplikasi?',
                html: '<b>' + account.email + '</b> akan dihapus beserta cache dan pengaturannya. Akses OAuth juga dicabut dari akun Google.',
                showCancelButton: true,
                confirmButtonText: 'Hapus akun',
                cancelButtonText: 'Batal',
                confirmButtonColor: '#dc2626',
            });
            if (!result.isConfirmed) return;

            try {
                await api('/api/v1/accounts/' + account.id + '?revoke=1', { method: 'DELETE' });
                reloadSoon('Akun dihapus.');
            } catch (error) {
                showError(error);
            }
        });
    });

    // Categories
    const categoryModal = document.getElementById('category-modal');
    const categoryForm = document.getElementById('category-form');

    document.querySelectorAll('[data-categories-open]').forEach(function (button) {
        button.addEventListener('click', function () {
            openModal(categoryModal);
        });
    });

    categoryForm?.addEventListener('submit', async function (event) {
        event.preventDefault();
        const id = document.getElementById('category-id').value;
        const payload = {
            name: document.getElementById('category-name').value,
            color: document.getElementById('category-color').value,
        };

        try {
            if (id) {
                await api('/api/v1/categories/' + id, { method: 'PATCH', body: JSON.stringify(payload) });
                toast('success', 'Kategori diperbarui.');
            } else {
                await api('/api/v1/categories', { method: 'POST', body: JSON.stringify(payload) });
                toast('success', 'Kategori ditambahkan.');
            }
            setTimeout(function () { window.location.reload(); }, 600);
        } catch (error) {
            showError(error);
        }
    });

    document.querySelectorAll('[data-category]').forEach(function (item) {
        item.querySelector('[data-category-edit]')?.addEventListener('click', function () {
            document.getElementById('category-id').value = item.dataset.id;
            document.getElementById('category-name').value = item.dataset.name;
            document.getElementById('category-color').value = item.dataset.color;
            document.getElementById('category-submit').textContent = 'Simpan';
            document.getElementById('category-name').focus();
        });

        item.querySelector('[data-category-delete]')?.addEventListener('click', async function () {
            const result = await Swal.fire({
                icon: 'warning',
                title: 'Hapus kategori?',
                text: item.dataset.name,
                showCancelButton: true,
                confirmButtonText: 'Hapus',
                cancelButtonText: 'Batal',
                confirmButtonColor: '#dc2626',
            });
            if (!result.isConfirmed) return;

            try {
                await api('/api/v1/categories/' + item.dataset.id, { method: 'DELETE' });
                toast('success', 'Kategori dihapus.');
                setTimeout(function () { window.location.reload(); }, 600);
            } catch (error) {
                showError(error);
            }
        });
    });

    // Gmail labels
    const labelModal = document.getElementById('label-modal');
    const labelForm = document.getElementById('label-form');
    const labelList = labelModal?.querySelector('[data-label-list]');
    const labelAccountText = labelModal?.querySelector('[data-label-account]');
    let labelAccountId = null;

    async function loadLabels() {
        if (!labelList || !labelAccountId) return;

        labelList.innerHTML = '<li class="py-3 text-sm text-slate-400">Memuat label…</li>';

        try {
            const data = await api('/api/v1/labels/' + labelAccountId);
            labelList.innerHTML = '';

            const labels = data.labels || [];
            if (!labels.length) {
                labelList.innerHTML = '<li class="py-3 text-sm text-slate-400">Belum ada label.</li>';
                return;
            }

            labels.forEach(function (label) {
                const item = document.createElement('li');
                item.className = 'flex items-center gap-3 py-2.5';

                const dot = document.createElement('span');
                dot.className = 'h-3 w-3 shrink-0 rounded-full';
                dot.style.backgroundColor = label.color && label.color.background ? label.color.background : '#94a3b8';

                const info = document.createElement('div');
                info.className = 'min-w-0 flex-1';
                const name = document.createElement('p');
                name.className = 'truncate text-sm font-medium text-slate-800 dark:text-slate-200';
                name.textContent = label.name;
                const meta = document.createElement('p');
                meta.className = 'text-xs text-slate-400';
                meta.textContent = (label.type === 'system' ? 'Label sistem' : 'Label user') + ' · ' + numberFormat(label.messages_total) + ' email';
                info.appendChild(name);
                info.appendChild(meta);

                item.appendChild(dot);
                item.appendChild(info);

                if (label.type === 'user') {
                    const edit = document.createElement('button');
                    edit.type = 'button';
                    edit.className = 'btn-ghost !p-1.5';
                    edit.title = 'Ubah label';
                    edit.innerHTML = '<svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.7" stroke="currentColor" class="h-4 w-4"><path stroke-linecap="round" stroke-linejoin="round" d="M16.862 4.487l1.687-1.688a1.875 1.875 0 112.652 2.652L6.832 19.82a4.5 4.5 0 01-1.897 1.13l-2.685.8.8-2.685a4.5 4.5 0 011.13-1.897L16.862 4.487z"/></svg>';
                    edit.addEventListener('click', function () {
                        document.getElementById('label-id').value = label.id;
                        document.getElementById('label-name').value = label.name;
                        document.getElementById('label-color').value = label.color && label.color.background ? label.color.background : '#2563eb';
                        document.getElementById('label-submit').textContent = 'Simpan';
                        document.getElementById('label-name').focus();
                    });

                    const remove = document.createElement('button');
                    remove.type = 'button';
                    remove.className = 'btn-ghost !p-1.5 text-rose-600';
                    remove.title = 'Hapus label';
                    remove.innerHTML = '<svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.7" stroke="currentColor" class="h-4 w-4"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/></svg>';
                    remove.addEventListener('click', async function () {
                        const result = await Swal.fire({
                            icon: 'warning',
                            title: 'Hapus label Gmail?',
                            text: label.name,
                            showCancelButton: true,
                            confirmButtonText: 'Hapus',
                            cancelButtonText: 'Batal',
                            confirmButtonColor: '#dc2626',
                        });
                        if (!result.isConfirmed) return;

                        try {
                            await api('/api/v1/labels/' + labelAccountId + '/' + encodeURIComponent(label.id), { method: 'DELETE' });
                            toast('success', 'Label dihapus.');
                            await loadLabels();
                        } catch (error) {
                            showError(error);
                        }
                    });

                    item.appendChild(edit);
                    item.appendChild(remove);
                }

                labelList.appendChild(item);
            });
        } catch (error) {
            labelList.innerHTML = '';
            const item = document.createElement('li');
            item.className = 'py-3 text-sm text-rose-600 dark:text-rose-400';
            item.textContent = error.message || 'Gagal memuat label.';
            labelList.appendChild(item);
        }
    }

    function numberFormat(value) {
        return new Intl.NumberFormat('id-ID').format(Number(value) || 0);
    }

    document.querySelectorAll('[data-labels]').forEach(function (button) {
        button.addEventListener('click', function (event) {
            event.stopPropagation();
            const account = accountOf(button);
            if (!account) return;

            labelAccountId = account.id;
            if (labelAccountText) labelAccountText.textContent = account.email;
            labelForm.reset();
            document.getElementById('label-id').value = '';
            document.getElementById('label-submit').textContent = 'Tambah';
            openModal(labelModal);
            loadLabels();
        });
    });

    labelForm?.addEventListener('submit', async function (event) {
        event.preventDefault();
        if (!labelAccountId) return;

        const id = document.getElementById('label-id').value;
        const payload = {
            name: document.getElementById('label-name').value,
            color: document.getElementById('label-color').value,
        };
        const submit = document.getElementById('label-submit');
        submit.disabled = true;

        try {
            if (id) {
                await api('/api/v1/labels/' + labelAccountId + '/' + encodeURIComponent(id), { method: 'PATCH', body: JSON.stringify(payload) });
                toast('success', 'Label diperbarui.');
            } else {
                await api('/api/v1/labels/' + labelAccountId, { method: 'POST', body: JSON.stringify(payload) });
                toast('success', 'Label dibuat.');
            }

            labelForm.reset();
            document.getElementById('label-id').value = '';
            submit.textContent = 'Tambah';
            await loadLabels();
        } catch (error) {
            showError(error);
        } finally {
            submit.disabled = false;
        }
    });

    // Modal close buttons / backdrop
    document.querySelectorAll('[data-modal-close]').forEach(function (button) {
        button.addEventListener('click', function () {
            closeModal(button.closest('.fixed'));
        });
    });

    [accountModal, categoryModal, labelModal].forEach(function (modal) {
        modal?.addEventListener('click', function (event) {
            if (event.target === modal) closeModal(modal);
        });
    });
})();
