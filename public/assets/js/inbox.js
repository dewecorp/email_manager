(function () {
    'use strict';

    const app = document.getElementById('inbox-app');
    if (!app || !window.EM) {
        return;
    }

    const { api, toast, base } = window.EM;
    const config = JSON.parse(app.dataset.config || '{}');
    const accounts = Array.isArray(config.accounts) ? config.accounts : [];
    const connectedAccounts = accounts.filter(function (a) {
        return a.connection_status === 'connected' && a.is_active;
    });

    const state = {
        mode: config.mode || 'inbox',
        filters: Object.assign({ account_ids: [], folder: 'inbox', category: 'all', q: '' }, config.filters || {}),
        page: 1,
        perPage: 25,
        messages: [],
        total: 0,
        hasMore: false,
        loading: false,
        current: null,
        labels: [],
        labelsFor: null,
        counts: null,
        unreadByAccount: null,
        selected: new Set(),
    };

    if (!Array.isArray(state.filters.account_ids)) {
        state.filters.account_ids = [];
    }
    state.filters.account_ids = state.filters.account_ids.map(Number).filter(Boolean);

    const els = {
        folders: app.querySelector('[data-folders]'),
        accountFilters: app.querySelector('[data-account-filters]'),
        allUnread: app.querySelector('[data-all-unread]'),
        categoryTabsWrap: app.querySelector('[data-category-tabs-wrap]'),
        categoryTabs: app.querySelector('[data-category-tabs]'),
        list: app.querySelector('[data-list]'),
        listScroll: app.querySelector('[data-list-scroll]'),
        loading: app.querySelector('[data-loading]'),
        empty: app.querySelector('[data-empty]'),
        emptyTitle: app.querySelector('[data-empty-title]'),
        emptyText: app.querySelector('[data-empty-text]'),
        error: app.querySelector('[data-error]'),
        bulkBar: app.querySelector('[data-bulk-bar]'),
        selectedCount: app.querySelector('[data-selected-count]'),
        selectAll: app.querySelector('[data-select-all]'),
        summary: app.querySelector('[data-result-summary]'),
        moreWrap: app.querySelector('[data-more-wrap]'),
        more: app.querySelector('[data-more]'),
        searchForm: app.querySelector('[data-search-form]'),
        searchInput: app.querySelector('[data-search-input]'),
        perPage: app.querySelector('[data-per-page]'),
        panel: document.getElementById('message-panel'),
        detailSubject: app.querySelector('[data-detail-subject]'),
        detailAccount: app.querySelector('[data-detail-account]'),
        detailBody: app.querySelector('[data-detail-body]'),
        detailActions: app.querySelector('[data-detail-actions]'),
        compose: document.getElementById('compose-modal'),
        composeForm: app.querySelector('[data-compose-form]'),
        composeTitle: app.querySelector('[data-compose-title]'),
        composeStatus: app.querySelector('[data-compose-status]'),
        composeFiles: app.querySelector('[data-compose-files]'),
        composeFileList: app.querySelector('[data-compose-file-list]'),
    };

    const composeReplyContext = { inReplyTo: '', references: '', threadId: '', prefix: '' };

    function showError(error) {
        const message = error && error.message ? error.message : 'Permintaan gagal diproses.';
        if (typeof Swal !== 'undefined') {
            if (error && error.status === 403 && message.indexOf('izin Gmail penuh') >= 0) {
                Swal.fire({
                    icon: 'error',
                    title: 'Izin Gmail kurang',
                    html: escapeHtml(message) + '<div class="mt-3"><a class="font-semibold text-[#1a73e8] underline" href="' + base + '/auth-manager">Buka Authentication Manager</a></div>',
                });
                return;
            }
            Swal.fire({ icon: 'error', title: 'Gagal', text: message });
        } else {
            toast('error', message);
        }
    }

    function el(tag, className, text) {
        const node = document.createElement(tag);
        if (className) node.className = className;
        if (text !== undefined && text !== null) node.textContent = String(text);
        return node;
    }

    function formatDate(value) {
        const date = new Date(value);
        if (isNaN(date.getTime())) return '';
        const now = new Date();
        if (date.toDateString() === now.toDateString()) {
            return date.toLocaleTimeString('id-ID', { hour: '2-digit', minute: '2-digit' });
        }
        if (date.getFullYear() === now.getFullYear()) {
            return date.toLocaleDateString('id-ID', { day: '2-digit', month: 'short' });
        }
        return date.toLocaleDateString('id-ID', { day: '2-digit', month: 'short', year: 'numeric' });
    }

    function formatDateTime(value) {
        const date = new Date(value);
        if (isNaN(date.getTime())) return '';
        return date.toLocaleString('id-ID', { dateStyle: 'medium', timeStyle: 'short' });
    }

    function formatBytes(bytes) {
        const size = Number(bytes) || 0;
        if (size < 1024) return size + ' B';
        if (size < 1024 * 1024) return (size / 1024).toFixed(1) + ' KB';
        return (size / 1024 / 1024).toFixed(1) + ' MB';
    }

    function initial(value) {
        return (value || '?').trim().charAt(0).toUpperCase();
    }

    function accountById(id) {
        return accounts.find(function (account) { return account.id === Number(id); }) || null;
    }

    function accountLabel(account) {
        return account ? (account.nickname || account.display_name || account.email) : '';
    }

    function folderLabel(key) {
        const folder = (config.folders || []).find(function (item) { return item.key === key; });
        return folder ? folder.label : key;
    }

    function categoryLabel(key) {
        const category = (config.categories || []).find(function (item) { return item.key === key; });
        return category ? category.label : key;
    }

    // Sidebar -----------------------------------------------------------------
    function renderFolders() {
        if (!els.folders) return;
        els.folders.innerHTML = '';

        (config.folders || []).forEach(function (folder) {
            const button = el('button', 'flex w-full items-center justify-between gap-2 rounded-full px-3 py-2 text-left text-sm text-[#444746] transition hover:bg-[#eef1f6] dark:text-slate-300 dark:hover:bg-slate-800');
            button.type = 'button';
            button.dataset.folder = folder.key;
            const label = el('span', '', folder.label);
            const count = el('span', 'badge bg-[#f1f3f4] text-[#5f6368] dark:bg-slate-800 dark:text-slate-400', '0');
            count.dataset.folderCount = folder.key;
            button.appendChild(label);
            button.appendChild(count);
            button.addEventListener('click', function () {
                state.filters.folder = folder.key;
                if (folder.key !== 'inbox') {
                    state.filters.category = 'all';
                    updateCategoryStyles();
                }
                updateCategoryVisibility();
                state.page = 1;
                state.filters.q = els.searchInput ? els.searchInput.value.trim() : state.filters.q;
                updateFolderStyles();
                syncUrl();
                loadMessages(true);
            });
            els.folders.appendChild(button);
        });

        updateFolderStyles();
    }

    function updateFolderStyles() {
        if (!els.folders) return;
        els.folders.querySelectorAll('[data-folder]').forEach(function (button) {
            const active = button.dataset.folder === state.filters.folder;
            button.classList.toggle('bg-[#e8f0fe]', active);
            button.classList.toggle('text-[#1a73e8]', active);
            button.classList.toggle('dark:bg-brand-500/15', active);
            button.classList.toggle('dark:text-brand-300', active);
            button.classList.toggle('text-[#444746]', !active);
            button.classList.toggle('dark:text-slate-300', !active);
            button.classList.toggle('hover:bg-[#eef1f6]', !active);
            button.classList.toggle('dark:hover:bg-slate-800', !active);
            button.classList.toggle('font-semibold', active);
        });
    }

    function renderCategoryTabs() {
        if (!els.categoryTabs) return;
        els.categoryTabs.innerHTML = '';

        (config.categories || []).forEach(function (category) {
            const button = el('button', 'relative flex shrink-0 items-center gap-1.5 whitespace-nowrap border-b-2 border-transparent px-3 py-2 text-xs font-medium text-[#5f6368] transition hover:bg-[#eef1f6] dark:text-slate-400 dark:hover:bg-slate-800');
            button.type = 'button';
            button.dataset.category = category.key;
            button.appendChild(el('span', '', category.label));
            if (category.key !== 'all') {
                const count = el('span', 'rounded-full bg-[#f1f3f4] px-1.5 py-0.5 text-[10px] text-[#5f6368] dark:bg-slate-800 dark:text-slate-400', '0');
                count.dataset.categoryCount = category.key;
                button.appendChild(count);
            }
            button.addEventListener('click', function () {
                state.filters.category = category.key;
                state.page = 1;
                updateCategoryStyles();
                syncUrl();
                loadMessages(true);
            });
            els.categoryTabs.appendChild(button);
        });

        updateCategoryStyles();
        updateCategoryVisibility();
    }

    function updateCategoryStyles() {
        if (!els.categoryTabs) return;
        els.categoryTabs.querySelectorAll('[data-category]').forEach(function (button) {
            const active = button.dataset.category === (state.filters.category || 'all');
            button.classList.toggle('border-[#1a73e8]', active);
            button.classList.toggle('text-[#1a73e8]', active);
            button.classList.toggle('dark:border-brand-400', active);
            button.classList.toggle('dark:text-brand-300', active);
            button.classList.toggle('font-semibold', active);
        });
    }

    function updateCategoryVisibility() {
        if (!els.categoryTabsWrap) return;
        const visible = state.mode !== 'search' && state.filters.folder === 'inbox';
        els.categoryTabsWrap.classList.toggle('hidden', !visible);
    }

    function renderAccountFilters() {
        if (!els.accountFilters) return;
        els.accountFilters.innerHTML = '';

        accounts.forEach(function (account) {
            const button = el('button', 'flex w-full items-center justify-between gap-2 rounded-full px-3 py-2 text-left text-sm text-[#444746] transition hover:bg-[#eef1f6] dark:text-slate-300 dark:hover:bg-slate-800');
            button.type = 'button';
            button.dataset.accountFilter = String(account.id);

            const left = el('span', 'flex min-w-0 items-center gap-2');
            const dot = el('span', 'h-2 w-2 shrink-0 rounded-full ' + (account.connection_status === 'connected' ? 'bg-emerald-500' : 'bg-amber-500'));
            dot.dataset.accountDot = String(account.id);
            const text = el('span', 'truncate', account.nickname || account.email);
            text.title = account.email;
            left.appendChild(dot);
            left.appendChild(text);

            const count = el('span', 'badge bg-[#f1f3f4] text-[#5f6368] dark:bg-slate-800 dark:text-slate-400', String(account.unread_count || 0));
            count.dataset.accountUnread = String(account.id);

            button.appendChild(left);
            button.appendChild(count);
            button.addEventListener('click', function () {
                toggleAccount(account.id);
            });
            els.accountFilters.appendChild(button);
        });

        updateAccountStyles();
    }

    function toggleAccount(id) {
        const index = state.filters.account_ids.indexOf(Number(id));
        if (index >= 0) {
            state.filters.account_ids.splice(index, 1);
        } else {
            state.filters.account_ids.push(Number(id));
        }
        state.page = 1;
        updateAccountStyles();
        syncUrl();
        loadMessages(true);
    }

    function updateAccountStyles() {
        if (!els.accountFilters) return;
        els.accountFilters.querySelectorAll('[data-account-filter]').forEach(function (button) {
            const active = state.filters.account_ids.indexOf(Number(button.dataset.accountFilter)) >= 0;
            button.classList.toggle('bg-[#e8f0fe]', active);
            button.classList.toggle('text-[#1a73e8]', active);
            button.classList.toggle('dark:bg-brand-500/15', active);
            button.classList.toggle('dark:text-brand-300', active);
            button.classList.toggle('font-semibold', active);
            button.classList.toggle('text-[#444746]', !active);
            button.classList.toggle('dark:text-slate-300', !active);
            button.classList.toggle('hover:bg-[#eef1f6]', !active);
            button.classList.toggle('dark:hover:bg-slate-800', !active);
        });

        app.querySelectorAll('[data-account-all]').forEach(function (button) {
            const active = state.filters.account_ids.length === 0;
            button.classList.toggle('bg-[#e8f0fe]', active);
            button.classList.toggle('text-[#1a73e8]', active);
            button.classList.toggle('dark:bg-brand-500/15', active);
            button.classList.toggle('dark:text-brand-300', active);
            button.classList.toggle('font-semibold', active);
        });
    }

    app.querySelectorAll('[data-account-all]').forEach(function (button) {
        button.addEventListener('click', function () {
            state.filters.account_ids = [];
            state.page = 1;
            updateAccountStyles();
            syncUrl();
            loadMessages(true);
        });
    });

    function updateCounts(counts, unreadByAccount) {
        if (!counts) return;
        Object.keys(counts).forEach(function (key) {
            if (key.indexOf('category_') === 0) {
                const categoryNode = app.querySelector('[data-category-count="' + key.slice(9) + '"]');
                if (categoryNode) categoryNode.textContent = String(counts[key]);
                return;
            }
            const node = app.querySelector('[data-folder-count="' + key + '"]');
            if (node) node.textContent = String(counts[key]);
        });

        if (els.allUnread) {
            els.allUnread.textContent = String(counts.unread || 0);
        }

        (unreadByAccount || []).forEach(function (row) {
            const node = app.querySelector('[data-account-unread="' + row.account_id + '"]');
            if (node) node.textContent = String(row.unread);
            const account = accountById(row.account_id);
            if (account) account.unread_count = row.unread;
        });
    }

    // Selection ---------------------------------------------------------------
    function messageKey(message) {
        return String(message.account_id) + ':' + message.gmail_message_id;
    }

    function selectedItems() {
        return state.messages
            .filter(function (message) { return state.selected.has(messageKey(message)); })
            .map(function (message) {
                return { account_id: message.account_id, message_id: message.gmail_message_id };
            });
    }

    function updateSelectionUI() {
        const count = state.selected.size;
        if (els.selectedCount) els.selectedCount.textContent = count + ' dipilih';
        if (els.bulkBar) {
            els.bulkBar.classList.toggle('hidden', count === 0);
            els.bulkBar.classList.toggle('flex', count > 0);
        }

        const trashMode = state.filters.folder === 'trash';
        app.querySelectorAll('[data-bulk-hide-trash]').forEach(function (button) {
            button.classList.toggle('hidden', trashMode);
        });
        app.querySelectorAll('[data-bulk-only-trash]').forEach(function (button) {
            button.classList.toggle('hidden', !trashMode);
        });

        app.querySelectorAll('[data-select-message]').forEach(function (input) {
            input.checked = state.selected.has(input.dataset.selectMessage);
        });

        if (els.selectAll) {
            const visible = state.messages.length;
            const selectedVisible = state.messages.filter(function (message) {
                return state.selected.has(messageKey(message));
            }).length;
            els.selectAll.checked = visible > 0 && selectedVisible === visible;
            els.selectAll.indeterminate = selectedVisible > 0 && selectedVisible < visible;
        }
    }

    function clearSelection() {
        state.selected.clear();
        updateSelectionUI();
    }

    function toggleSelection(message, checked) {
        const key = messageKey(message);
        if (checked) {
            state.selected.add(key);
        } else {
            state.selected.delete(key);
        }
        updateSelectionUI();
    }

    function selectAllVisible(checked) {
        state.messages.forEach(function (message) {
            const key = messageKey(message);
            if (checked) {
                state.selected.add(key);
            } else {
                state.selected.delete(key);
            }
        });
        updateSelectionUI();
    }

    // Message list ------------------------------------------------------------
    function setLoading(value) {
        state.loading = value;
        els.loading?.classList.toggle('hidden', !value);
        els.list?.classList.toggle('hidden', value && state.messages.length === 0);
    }

    function showEmpty(title, text, showSync) {
        els.emptyTitle.textContent = title;
        els.emptyText.textContent = text;
        const syncButton = els.empty.querySelector('[data-sync]');
        if (syncButton) syncButton.classList.toggle('hidden', !showSync);
        els.empty.classList.remove('hidden');
    }

    function hideEmpty() {
        els.empty.classList.add('hidden');
    }

    function messageRow(message) {
        const row = el('div', 'group flex cursor-pointer gap-3 rounded-2xl border border-transparent px-3 py-3 transition duration-150 hover:border-[#e4e7ee] hover:bg-white hover:shadow-sm dark:hover:border-slate-700 dark:hover:bg-slate-800/60');
        row.tabIndex = 0;
        row.setAttribute('role', 'button');
        row.dataset.messageId = message.gmail_message_id;
        row.dataset.accountId = String(message.account_id);
        row.dataset.unread = message.is_unread ? '1' : '0';

        if (message.is_unread) {
            row.classList.add('bg-[#f3f8fe]', 'ring-1', 'ring-[#dbe7fb]', 'dark:bg-brand-500/10', 'dark:ring-brand-500/20');
        }

        const selectWrap = el('label', 'flex shrink-0 cursor-pointer items-center self-center');
        const select = el('input', 'h-4 w-4 rounded border-slate-300 text-brand-600 focus:ring-brand-500 dark:border-slate-600');
        select.type = 'checkbox';
        select.checked = state.selected.has(messageKey(message));
        select.dataset.selectMessage = messageKey(message);
        select.setAttribute('aria-label', 'Pilih email');
        selectWrap.addEventListener('click', function (event) { event.stopPropagation(); });
        select.addEventListener('change', function () { toggleSelection(message, select.checked); });
        selectWrap.appendChild(select);

        const avatarWrap = el('div', 'relative shrink-0');
        if (message.account && message.account.avatar_url) {
            const img = el('img', 'h-10 w-10 rounded-full object-cover ring-2 ring-white dark:ring-slate-900');
            img.src = message.account.avatar_url;
            img.alt = '';
            img.referrerPolicy = 'no-referrer';
            avatarWrap.appendChild(img);
        } else {
            avatarWrap.appendChild(el('span', 'flex h-10 w-10 items-center justify-center rounded-full bg-gradient-to-br from-[#4285f4] to-[#8ab4f8] text-xs font-semibold text-white', initial(message.from_name || message.from_email)));
        }
        if (message.is_unread) {
            const unreadDot = el('span', 'absolute -right-0.5 -top-0.5 h-2.5 w-2.5 rounded-full border-2 border-white bg-[#1a73e8] dark:border-slate-900');
            unreadDot.dataset.unreadDot = '1';
            avatarWrap.appendChild(unreadDot);
        }

        const main = el('div', 'min-w-0 flex-1');
        const top = el('div', 'flex items-start justify-between gap-3');
        const from = el('p', 'truncate text-sm ' + (message.is_unread ? 'font-bold text-[#202124] dark:text-white' : 'font-medium text-[#444746] dark:text-slate-300'), message.from_name || message.from_email || '(tanpa pengirim)');
        from.dataset.messageFrom = '1';
        const date = el('span', 'shrink-0 text-xs text-[#5f6368]', formatDate(message.date));
        top.appendChild(from);
        top.appendChild(date);

        const subject = el('p', 'mt-0.5 truncate text-sm ' + (message.is_unread ? 'font-semibold text-[#202124] dark:text-white' : 'text-[#3c4043] dark:text-slate-300'), message.subject || '(tanpa subjek)');
        subject.dataset.messageSubject = '1';
        const snippet = el('p', 'mt-0.5 line-clamp-2 text-xs text-[#5f6368]', message.snippet || '');
        const meta = el('div', 'mt-1.5 flex flex-wrap items-center gap-2');
        if (message.account) {
            meta.appendChild(el('span', 'badge bg-[#f1f3f4] text-[10px] text-[#5f6368] dark:bg-slate-800 dark:text-slate-400', message.account.nickname || message.account.email));
        }
        if (message.has_attachment) {
            const attach = el('span', 'inline-flex items-center gap-1 text-[10px] text-[#80868b]');
            attach.appendChild(el('span', '', '📎'));
            attach.appendChild(el('span', '', 'Lampiran'));
            meta.appendChild(attach);
        }

        main.appendChild(top);
        main.appendChild(subject);
        main.appendChild(snippet);
        main.appendChild(meta);

        const star = el('button', 'shrink-0 self-start rounded-md p-1.5 text-lg leading-none transition ' + (message.is_starred ? 'text-amber-400 hover:bg-amber-50 dark:hover:bg-amber-500/10' : 'text-slate-300 hover:bg-slate-100 hover:text-amber-400 dark:text-slate-600 dark:hover:bg-slate-800'));
        star.type = 'button';
        star.textContent = message.is_starred ? '★' : '☆';
        star.title = message.is_starred ? 'Hapus bintang' : 'Beri bintang';
        star.setAttribute('aria-label', star.title);
        star.addEventListener('click', function (event) {
            event.stopPropagation();
            toggleStar(message);
        });

        const remove = el('button', 'shrink-0 self-start rounded-md p-1.5 text-slate-300 transition hover:bg-rose-50 hover:text-rose-600 dark:text-slate-600 dark:hover:bg-rose-500/10 dark:hover:text-rose-400');
        remove.type = 'button';
        remove.title = message.folder === 'trash' ? 'Hapus permanen' : 'Hapus';
        remove.setAttribute('aria-label', remove.title);
        remove.innerHTML = '<svg viewBox="0 0 24 24" class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 6h18"/><path d="M8 6V4h8v2"/><path d="M19 6l-1 14H6L5 6"/><path d="M10 11v5M14 11v5"/></svg>';
        remove.addEventListener('click', function (event) {
            event.stopPropagation();
            quickDelete(message);
        });

        row.appendChild(selectWrap);
        row.appendChild(avatarWrap);
        row.appendChild(main);
        row.appendChild(star);
        row.appendChild(remove);
        row.addEventListener('click', function () { openMessage(message); });
        row.addEventListener('keydown', function (event) {
            if (event.target !== row) return;
            if (event.key === 'Enter' || event.key === ' ') {
                event.preventDefault();
                openMessage(message);
            }
        });

        return row;
    }

    function renderMessages() {
        els.list.innerHTML = '';
        state.messages.forEach(function (message) {
            els.list.appendChild(messageRow(message));
        });
    }

    function markMessageRead(message) {
        const wasUnread = !!message.is_unread;
        message.is_unread = false;

        const row = Array.from(els.list ? els.list.children : []).find(function (node) {
            return node.dataset.messageId === message.gmail_message_id
                && node.dataset.accountId === String(message.account_id);
        });

        if (row) {
            row.dataset.unread = '0';
            row.classList.remove('bg-[#f3f8fe]', 'ring-1', 'ring-[#dbe7fb]', 'dark:bg-brand-500/10', 'dark:ring-brand-500/20');

            const dot = row.querySelector('[data-unread-dot]');
            if (dot) dot.remove();

            const from = row.querySelector('[data-message-from]');
            if (from) {
                from.classList.remove('font-semibold', 'text-slate-900', 'dark:text-white');
                from.classList.add('font-medium', 'text-slate-700', 'dark:text-slate-300');
            }

            const subject = row.querySelector('[data-message-subject]');
            if (subject) {
                subject.classList.remove('font-medium', 'text-slate-900', 'dark:text-white');
                subject.classList.add('text-slate-700', 'dark:text-slate-300');
            }
        }

        if (!wasUnread || !state.counts) return;

        state.counts.unread = Math.max(0, (Number(state.counts.unread) || 0) - 1);
        if (Array.isArray(state.unreadByAccount)) {
            const accountRow = state.unreadByAccount.find(function (item) {
                return Number(item.account_id) === Number(message.account_id);
            });
            if (accountRow) {
                accountRow.unread = Math.max(0, (Number(accountRow.unread) || 0) - 1);
            }
        }
        updateCounts(state.counts, state.unreadByAccount);
    }

    async function loadMessages(reset) {
        if (state.loading) return;

        if (state.mode === 'search' && !String(state.filters.q || '').trim()) {
            els.list.innerHTML = '';
            els.summary.textContent = 'Masukkan kata kunci pencarian.';
            hideEmpty();
            showEmpty('Cari email', 'Ketik subjek, nama pengirim, alamat email, atau cuplikan pesan pada kolom pencarian.', false);
            els.moreWrap.classList.add('hidden');
            return;
        }

        if (reset) {
            state.page = 1;
            state.messages = [];
            clearSelection();
            els.list.innerHTML = '';
            if (els.listScroll) els.listScroll.scrollTop = 0;
            hideEmpty();
            els.moreWrap.classList.add('hidden');
        }

        state.loading = true;
        els.error.classList.add('hidden');
        setLoading(true);
        els.summary.textContent = 'Memuat email…';

        const params = new URLSearchParams();
        params.set('folder', state.filters.folder || 'inbox');
        if (state.filters.folder === 'inbox' && state.filters.category && state.filters.category !== 'all') {
            params.set('category', state.filters.category);
        }
        params.set('page', String(state.page));
        params.set('per_page', String(state.perPage));
        if (state.filters.q) params.set('q', state.filters.q);
        if (state.filters.account_ids.length) params.set('account_ids', state.filters.account_ids.join(','));

        try {
            const data = await api('/api/v1/messages?' + params.toString());
            state.messages = reset ? data.messages : state.messages.concat(data.messages);
            state.total = data.total;
            state.hasMore = data.has_more;
            renderMessages();
            state.counts = data.counts || null;
            state.unreadByAccount = Array.isArray(data.unread_by_account) ? data.unread_by_account : null;
            updateCounts(data.counts, data.unread_by_account);
            updateSelectionUI();
            setLoading(false);

            const shown = state.messages.length;
            const scope = state.filters.folder === 'inbox' && state.filters.category && state.filters.category !== 'all'
                ? folderLabel(state.filters.folder) + ' · ' + categoryLabel(state.filters.category)
                : folderLabel(state.filters.folder);
            els.summary.textContent = data.total === 0
                ? 'Tidak ada email.'
                : 'Menampilkan ' + shown + ' dari ' + data.total + ' email · ' + scope;

            if (data.total === 0) {
                showEmpty(
                    state.mode === 'search' ? 'Tidak ada hasil' : 'Folder ini kosong',
                    state.mode === 'search'
                        ? 'Tidak ada email yang cocok dengan kata kunci tersebut.'
                        : (accounts.length === 0 ? 'Tambahkan akun Google terlebih dahulu.' : 'Jalankan sinkronisasi untuk mengambil email dari Gmail.'),
                    accounts.length > 0
                );
            } else {
                hideEmpty();
            }

            els.moreWrap.classList.toggle('hidden', !state.hasMore);
        } catch (error) {
            setLoading(false);
            els.error.textContent = error.message || 'Gagal memuat email.';
            els.error.classList.remove('hidden');
            els.summary.textContent = 'Gagal memuat email.';
            if (state.messages.length === 0) {
                els.list.innerHTML = '';
            }
        } finally {
            state.loading = false;
            setLoading(false);
        }
    }

    async function toggleStar(message) {
        const action = message.is_starred ? 'unstar' : 'star';
        try {
            await api('/api/v1/messages/' + message.account_id + '/' + encodeURIComponent(message.gmail_message_id) + '/action', {
                method: 'POST',
                body: JSON.stringify({ action: action }),
            });
            message.is_starred = !message.is_starred;
            if (state.current && state.current.gmail_message_id === message.gmail_message_id) {
                state.current.is_starred = message.is_starred;
                renderDetailActions(state.current);
            }
            await loadMessages(true);
        } catch (error) {
            showError(error);
        }
    }

    async function confirmAction(title, text, confirmText) {
        if (typeof Swal === 'undefined') {
            return window.confirm(title + '\n' + text);
        }

        const result = await Swal.fire({
            icon: 'warning',
            title: title,
            text: text,
            showCancelButton: true,
            confirmButtonText: confirmText || 'Hapus',
            cancelButtonText: 'Batal',
            confirmButtonColor: '#dc2626',
        });

        return result.isConfirmed;
    }

    async function quickDelete(message) {
        const permanent = message.folder === 'trash';
        const ok = await confirmAction(
            permanent ? 'Hapus permanen?' : 'Hapus email?',
            permanent
                ? 'Email akan dihapus permanen dari Gmail dan tidak bisa dipulihkan.'
                : 'Email akan dipindahkan ke Sampah. Anda masih bisa memulihkannya nanti.',
            permanent ? 'Hapus permanen' : 'Hapus'
        );
        if (!ok) return;

        try {
            await api('/api/v1/messages/' + message.account_id + '/' + encodeURIComponent(message.gmail_message_id) + '/action', {
                method: 'POST',
                body: JSON.stringify({ action: permanent ? 'delete' : 'trash' }),
            });
            toast('success', permanent ? 'Email dihapus permanen.' : 'Email dipindahkan ke Sampah.');
            if (state.current && state.current.gmail_message_id === message.gmail_message_id) {
                closePanel();
            }
            await loadMessages(true);
        } catch (error) {
            showError(error);
        }
    }

    async function runBulk(action) {
        const items = selectedItems();
        if (!items.length) return;

        if (action === 'delete') {
            const ok = await confirmAction(
                'Hapus ' + items.length + ' email permanen?',
                'Email akan dihapus permanen dari Gmail dan tidak bisa dipulihkan.',
                'Hapus permanen'
            );
            if (!ok) return;
        } else if (action === 'trash') {
            const ok = await confirmAction(
                'Hapus ' + items.length + ' email?',
                'Email akan dipindahkan ke Sampah. Anda masih bisa memulihkannya nanti.',
                'Hapus'
            );
            if (!ok) return;
        }

        try {
            const result = await api('/api/v1/messages/bulk', {
                method: 'POST',
                body: JSON.stringify({ action: action, items: items }),
            });
            const failed = Number(result.failed) || 0;
            const skipped = Number(result.skipped) || 0;
            let message = result.processed + ' email diproses';
            if (failed) message += ', ' + failed + ' gagal';
            if (skipped) message += ', ' + skipped + ' dilewati (maks 100 per aksi)';
            toast(failed || skipped ? 'warning' : 'success', message + '.');
            clearSelection();
            closePanel();
            await loadMessages(true);
        } catch (error) {
            showError(error);
        }
    }

    // Detail ------------------------------------------------------------------
    function openPanel() {
        els.panel.classList.remove('hidden');
        els.panel.classList.add('flex');
        document.body.classList.add('overflow-hidden');
    }

    function closePanel() {
        els.panel.classList.add('hidden');
        els.panel.classList.remove('flex');
        document.body.classList.remove('overflow-hidden');
        state.current = null;
    }

    function detailTextBlock(label, value) {
        const wrap = el('div', 'grid gap-0.5 text-xs text-slate-500 sm:grid-cols-[64px_minmax(0,1fr)]');
        wrap.appendChild(el('span', 'font-medium text-slate-400', label));
        wrap.appendChild(el('span', 'break-words text-slate-600 dark:text-slate-300', value));
        return wrap;
    }

    function addressLabel(address) {
        return address && address.name
            ? address.name + ' <' + address.email + '>'
            : (address && address.email ? address.email : '');
    }

    async function openMessage(message) {
        state.current = null;
        openPanel();
        els.detailBody.scrollTop = 0;
        els.detailSubject.textContent = message.subject || '(tanpa subjek)';
        els.detailAccount.textContent = message.account ? (message.account.nickname || message.account.email) : '';
        els.detailActions.innerHTML = '';
        els.detailBody.innerHTML = '<div class="p-5"><div class="flex flex-col items-center justify-center gap-3 py-20 text-sm text-slate-500"><span class="h-8 w-8 animate-spin rounded-full border-[3px] border-slate-200 border-t-brand-600 dark:border-slate-700 dark:border-t-brand-400"></span> Memuat email…</div></div>';

        try {
            const data = await api('/api/v1/messages/' + message.account_id + '/' + encodeURIComponent(message.gmail_message_id));
            state.current = data.message;
            renderDetail(data.message);
            markMessageRead(message);
        } catch (error) {
            els.detailBody.innerHTML = '';
            const box = el('div', 'p-5');
            box.appendChild(el('div', 'rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-700 dark:border-rose-500/30 dark:bg-rose-500/10 dark:text-rose-300', error.message || 'Gagal memuat email.'));
            els.detailBody.appendChild(box);
        }
    }

    function renderDetail(message) {
        els.detailSubject.textContent = message.subject || '(tanpa subjek)';
        const account = accountById(message.account_id);
        els.detailAccount.textContent = account ? (account.nickname || account.email) : '';

        els.detailBody.innerHTML = '';
        const wrap = el('div', 'px-4 pb-8 pt-5 sm:px-8 sm:pt-6');

        /* Gmail-style sender block */
        const sender = el('div', 'mb-5 flex items-start gap-3');
        const senderName = message.from && message.from.name ? message.from.name : (message.from ? message.from.email : '(tanpa pengirim)');
        const avatar = el('span', 'flex h-11 w-11 shrink-0 items-center justify-center rounded-full bg-gradient-to-br from-indigo-500 via-brand-500 to-sky-500 text-sm font-semibold text-white shadow-md shadow-brand-500/20', initial(senderName));
        sender.appendChild(avatar);

        const senderInfo = el('div', 'min-w-0 flex-1');
        const senderTop = el('div', 'flex flex-col gap-0.5 sm:flex-row sm:items-center sm:justify-between sm:gap-3');
        const senderLeft = el('div', 'min-w-0');
        senderLeft.appendChild(el('p', 'truncate text-sm font-semibold text-slate-900 dark:text-white', senderName));
        if (message.from && message.from.email) {
            senderLeft.appendChild(el('p', 'truncate text-xs text-slate-500', message.from.email));
        }
        senderTop.appendChild(senderLeft);
        senderTop.appendChild(el('p', 'shrink-0 text-xs text-slate-400', formatDateTime(message.date)));
        senderInfo.appendChild(senderTop);

        const details = el('details', 'group mt-1 text-xs text-slate-500');
        const summary = el('summary', 'inline-flex cursor-pointer list-none items-center gap-1 rounded-md py-0.5 text-slate-500 hover:text-slate-700 dark:hover:text-slate-300', 'kepada saya');
        summary.appendChild(el('span', 'text-[10px] transition group-open:rotate-180', '▾'));
        details.appendChild(summary);
        const addresses = el('div', 'mt-2 space-y-1.5 rounded-xl border border-slate-100 bg-slate-50/80 px-3 py-2.5 dark:border-slate-800 dark:bg-slate-950/40');
        if (message.from) addresses.appendChild(detailTextBlock('Dari', addressLabel(message.from)));
        if (message.to && message.to.length) addresses.appendChild(detailTextBlock('Kepada', message.to.map(addressLabel).join(', ')));
        if (message.cc && message.cc.length) addresses.appendChild(detailTextBlock('CC', message.cc.map(addressLabel).join(', ')));
        details.appendChild(addresses);
        senderInfo.appendChild(details);
        sender.appendChild(senderInfo);
        wrap.appendChild(sender);

        const canvas = el('div', 'email-canvas rounded-[20px] border border-[#e8eaed] px-4 py-5 shadow-sm dark:border-slate-700/80 sm:px-6 sm:py-6');
        const body = el('div', 'email-body prose prose-sm max-w-none text-sm text-slate-700');
        if (message.html) {
            body.innerHTML = message.html;
        } else {
            const pre = el('pre', 'whitespace-pre-wrap break-words font-sans text-sm text-slate-700', message.text || '');
            body.appendChild(pre);
        }
        canvas.appendChild(body);
        wrap.appendChild(canvas);

        if (message.attachments && message.attachments.length) {
            const section = el('div', 'mt-5');
            const heading = el('div', 'mb-2 flex items-center gap-2');
            heading.appendChild(el('span', 'text-sm', '📎'));
            heading.appendChild(el('p', 'text-[11px] font-semibold uppercase tracking-[0.08em] text-[#5f6368]', 'Lampiran'));
            heading.appendChild(el('span', 'badge bg-[#f1f3f4] text-[10px] text-[#5f6368] dark:bg-slate-800 dark:text-slate-400', String(message.attachments.length)));
            section.appendChild(heading);

            const list = el('div', 'grid gap-2 sm:grid-cols-2');
            message.attachments.forEach(function (attachment) {
                const filename = attachment.filename || 'lampiran';
                const extension = (filename.split('.').pop() || 'FILE').slice(0, 4).toUpperCase();
                const link = el('a', 'group flex min-w-0 items-center gap-3 rounded-2xl border border-[#e4e7ee] bg-white px-3 py-2.5 text-sm shadow-sm transition hover:-translate-y-0.5 hover:border-[#1a73e8]/40 hover:shadow-md dark:border-slate-700 dark:bg-slate-900 dark:hover:border-brand-500/40');
                link.href = base + '/api/v1/attachments/' + message.account_id + '/' + encodeURIComponent(message.gmail_message_id) + '/' + encodeURIComponent(attachment.id);
                link.setAttribute('download', filename);

                const badge = el('span', 'flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-gradient-to-br from-[#e8f0fe] to-[#d2e3fc] text-[9px] font-bold text-[#1a73e8] dark:from-slate-800 dark:to-slate-700 dark:text-slate-300', extension);
                const info = el('div', 'min-w-0 flex-1');
                info.appendChild(el('p', 'truncate text-xs font-medium text-[#202124] dark:text-slate-200', filename));
                info.appendChild(el('p', 'mt-0.5 text-[11px] text-[#80868b]', formatBytes(attachment.size)));
                link.appendChild(badge);
                link.appendChild(info);
                link.appendChild(el('span', 'shrink-0 text-xs font-semibold text-[#1a73e8] opacity-0 transition group-hover:opacity-100 dark:text-brand-400', 'Unduh'));
                list.appendChild(link);
            });
            section.appendChild(list);
            wrap.appendChild(section);
        }

        const labelsSection = el('div', 'mt-5');
        labelsSection.dataset.labelsSection = '1';
        labelsSection.classList.add('hidden');
        wrap.appendChild(labelsSection);

        els.detailBody.appendChild(wrap);
        renderDetailActions(message);
        setupImageFallback(message);
    }

    /**
     * Show remote images immediately. The "Tampilkan gambar" fallback only
     * appears when an image fails or is still loading after a short grace
     * period, and retries the source with a cache-busting query.
     */
    function setupImageFallback(message) {
        if (!els.detailBody) return;
        const seq = String((parseInt(els.detailBody.dataset.imageSeq || '0', 10) || 0) + 1);
        els.detailBody.dataset.imageSeq = seq;

        const images = Array.prototype.slice.call(els.detailBody.querySelectorAll('.email-body img'));
        if (!images.length) return;

        let startedAt = Date.now();
        const original = new WeakMap();
        images.forEach(function (img) {
            original.set(img, img.src);
        });

        function noticeNode() {
            return els.detailBody.querySelector('[data-image-notice]');
        }

        function removeNotice() {
            const node = noticeNode();
            if (node) node.remove();
        }

        function showNotice() {
            if (els.detailBody.dataset.imageSeq !== seq) return;
            if (noticeNode()) return;
            const canvas = els.detailBody.querySelector('.email-canvas');
            if (!canvas) return;

            const notice = el('div', 'mb-4 flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-[#f6d8a8] bg-[#fef7e0] px-4 py-2.5 text-xs text-[#8a5300] dark:border-amber-500/30 dark:bg-amber-500/10 dark:text-amber-300');
            notice.dataset.imageNotice = '1';
            notice.appendChild(el('span', '', 'Sebagian gambar email belum tampil. Muat ulang gambar jika diperlukan.'));

            const button = el('button', 'btn-secondary !px-3 !py-1 text-xs', 'Tampilkan gambar');
            button.type = 'button';
            button.addEventListener('click', function () {
                button.disabled = true;
                removeNotice();
                startedAt = Date.now();

                images.forEach(function (img) {
                    const source = img.dataset.blockedSrc || original.get(img) || img.src;
                    if (!source || /^data:/i.test(source)) return;
                    const url = new URL(source, base || location.href);
                    url.searchParams.set('em_retry', String(Date.now()));
                    img.classList.add('email-image-loading');
                    img.addEventListener('load', onSettled, { once: true });
                    img.addEventListener('error', onSettled, { once: true });
                    img.src = url.href;
                });
            });

            notice.appendChild(button);
            canvas.parentNode.insertBefore(notice, canvas);
        }

        function evaluate() {
            if (els.detailBody.dataset.imageSeq !== seq) return;
            const broken = images.filter(function (img) { return img.complete && img.naturalWidth === 0; });
            const pending = images.filter(function (img) { return !img.complete; });
            const elapsed = Date.now() - startedAt;

            if (!broken.length && !pending.length) {
                removeNotice();
                return;
            }

            if (broken.length || (pending.length && elapsed > 5000)) {
                showNotice();
            }
        }

        function onSettled(event) {
            if (event && event.target && event.target.classList) {
                event.target.classList.remove('email-image-loading');
            }
            evaluate();
        }

        images.forEach(function (img) {
            if (img.complete && img.naturalWidth > 0) return;
            img.addEventListener('load', onSettled);
            img.addEventListener('error', onSettled);
        });

        window.setTimeout(evaluate, 5000);
        window.setTimeout(evaluate, 12000);
    }

    function renderDetailActions(message) {
        els.detailActions.innerHTML = '';
        if (!message) return;

        const reply = el('button', 'btn-primary !px-3 !py-1.5 text-xs shadow-sm', 'Balas');
        reply.type = 'button';
        reply.addEventListener('click', function () { openCompose('reply', message); });

        const replyAll = el('button', 'btn-secondary !px-3 !py-1.5 text-xs', 'Balas semua');
        replyAll.type = 'button';
        replyAll.addEventListener('click', function () { openCompose('reply_all', message); });

        const forward = el('button', 'btn-secondary !px-3 !py-1.5 text-xs', 'Teruskan');
        forward.type = 'button';
        forward.addEventListener('click', function () { openCompose('forward', message); });

        const star = el('button', 'btn-ghost !px-3 !py-1.5 text-xs ' + (message.is_starred ? 'text-amber-500' : ''), message.is_starred ? '★ Berbintang' : '☆ Beri bintang');
        star.type = 'button';
        star.addEventListener('click', function () { toggleStar(message); });

        const unread = el('button', 'btn-ghost !px-3 !py-1.5 text-xs', 'Tandai belum dibaca');
        unread.type = 'button';
        unread.addEventListener('click', function () { runAction('unread'); });

        const labels = el('button', 'btn-ghost !px-3 !py-1.5 text-xs', 'Label');
        labels.type = 'button';
        labels.addEventListener('click', function () { toggleLabelsSection(message); });

        els.detailActions.appendChild(reply);
        els.detailActions.appendChild(replyAll);
        els.detailActions.appendChild(forward);
        els.detailActions.appendChild(star);
        els.detailActions.appendChild(unread);
        els.detailActions.appendChild(labels);

        if (message.folder === 'trash') {
            const restore = el('button', 'btn-secondary !px-3 !py-1.5 text-xs', 'Pulihkan dari sampah');
            restore.type = 'button';
            restore.addEventListener('click', function () { runAction('untrash'); });
            els.detailActions.appendChild(restore);

            const deleteForever = el('button', 'btn-ghost !px-3 !py-1.5 text-xs text-rose-600 dark:text-rose-400', 'Hapus permanen');
            deleteForever.type = 'button';
            deleteForever.addEventListener('click', function () { runAction('delete'); });
            els.detailActions.appendChild(deleteForever);
        } else {
            const archive = el('button', 'btn-ghost !px-3 !py-1.5 text-xs', message.folder === 'archive' ? 'Pindahkan ke inbox' : 'Arsipkan');
            archive.type = 'button';
            archive.addEventListener('click', function () { runAction(message.folder === 'archive' ? 'move-inbox' : 'archive'); });
            els.detailActions.appendChild(archive);

            const trash = el('button', 'btn-ghost !px-3 !py-1.5 text-xs text-rose-600 dark:text-rose-400', 'Hapus');
            trash.type = 'button';
            trash.addEventListener('click', function () { runAction('trash'); });
            els.detailActions.appendChild(trash);
        }

        if (message.folder === 'spam') {
            const notSpam = el('button', 'btn-secondary !px-3 !py-1.5 text-xs', 'Bukan spam');
            notSpam.type = 'button';
            notSpam.addEventListener('click', function () { runAction('not-spam'); });
            els.detailActions.appendChild(notSpam);
        } else {
            const spam = el('button', 'btn-ghost !px-3 !py-1.5 text-xs text-amber-700 dark:text-amber-400', 'Tandai spam');
            spam.type = 'button';
            spam.addEventListener('click', function () { runAction('spam'); });
            els.detailActions.appendChild(spam);
        }
    }

    async function runAction(action) {
        const message = state.current;
        if (!message) return;

        if (action === 'trash' || action === 'delete') {
            const permanent = action === 'delete';
            const ok = await confirmAction(
                permanent ? 'Hapus permanen?' : 'Hapus email?',
                permanent
                    ? 'Email akan dihapus permanen dari Gmail dan tidak bisa dipulihkan.'
                    : 'Email akan dipindahkan ke Sampah. Anda masih bisa memulihkannya nanti.',
                permanent ? 'Hapus permanen' : 'Hapus'
            );
            if (!ok) return;
        }

        try {
            await api('/api/v1/messages/' + message.account_id + '/' + encodeURIComponent(message.gmail_message_id) + '/action', {
                method: 'POST',
                body: JSON.stringify({ action: action }),
            });
            toast('success', action === 'delete' ? 'Email dihapus permanen.' : 'Aksi email berhasil.');
            closePanel();
            await loadMessages(true);
        } catch (error) {
            showError(error);
        }
    }

    async function toggleLabelsSection(message) {
        const section = els.detailBody.querySelector('[data-labels-section]');
        if (!section) return;

        if (!section.classList.contains('hidden')) {
            section.classList.add('hidden');
            return;
        }

        section.classList.remove('hidden');
        section.innerHTML = '';
        section.appendChild(el('p', 'mb-2 text-xs font-semibold uppercase tracking-wide text-slate-500', 'Label Gmail'));

        const loading = el('p', 'text-xs text-slate-400', 'Memuat label…');
        section.appendChild(loading);

        try {
            if (state.labelsFor !== message.account_id) {
                const data = await api('/api/v1/labels/' + message.account_id);
                state.labels = data.labels || [];
                state.labelsFor = message.account_id;
            }

            loading.remove();
            const userLabels = state.labels.filter(function (label) { return label.type === 'user'; });

            if (!userLabels.length) {
                section.appendChild(el('p', 'text-xs text-slate-400', 'Belum ada label user pada akun ini. Buat label dari Gmail atau halaman pengaturan label.'));
                return;
            }

            userLabels.forEach(function (label) {
                const checked = (message.label_ids || []).indexOf(label.id) >= 0;
                const row = el('label', 'flex cursor-pointer items-center gap-2 rounded-lg px-2 py-1.5 text-sm hover:bg-slate-50 dark:hover:bg-slate-800');
                const input = el('input', 'h-4 w-4 rounded border-slate-300 text-brand-600 focus:ring-brand-500');
                input.type = 'checkbox';
                input.checked = checked;
                const name = el('span', 'truncate text-slate-700 dark:text-slate-300', label.name);
                row.appendChild(input);
                row.appendChild(name);

                input.addEventListener('change', async function () {
                    input.disabled = true;
                    try {
                        await api('/api/v1/messages/' + message.account_id + '/' + encodeURIComponent(message.gmail_message_id) + '/modify', {
                            method: 'POST',
                            body: JSON.stringify(input.checked
                                ? { add_label_ids: [label.id] }
                                : { remove_label_ids: [label.id] }),
                        });
                        message.label_ids = message.label_ids || [];
                        if (input.checked) {
                            message.label_ids.push(label.id);
                        } else {
                            message.label_ids = message.label_ids.filter(function (id) { return id !== label.id; });
                        }
                        toast('success', 'Label diperbarui.');
                    } catch (error) {
                        input.checked = !input.checked;
                        showError(error);
                    } finally {
                        input.disabled = false;
                    }
                });

                section.appendChild(row);
            });
        } catch (error) {
            loading.textContent = error.message || 'Gagal memuat label.';
        }
    }

    app.querySelector('[data-detail-close]')?.addEventListener('click', closePanel);
    app.querySelector('[data-detail-reply]')?.addEventListener('click', function () {
        if (state.current) openCompose('reply', state.current);
    });
    app.querySelector('[data-detail-forward]')?.addEventListener('click', function () {
        if (state.current) openCompose('forward', state.current);
    });
    els.panel?.addEventListener('click', function (event) {
        if (event.target === els.panel) closePanel();
    });

    // Compose -----------------------------------------------------------------
    function openCompose(mode, message) {
        if (!connectedAccounts.length) {
            toast('warning', 'Hubungkan akun Gmail terlebih dahulu.');
            return;
        }

        const form = els.composeForm;
        form.reset();
        els.composeFiles.value = '';
        els.composeFileList.innerHTML = '';
        els.composeStatus.textContent = '';
        composeReplyContext.inReplyTo = '';
        composeReplyContext.references = '';
        composeReplyContext.threadId = '';

        const accountSelect = form.querySelector('[data-compose-account]');
        const to = form.querySelector('[data-compose-to]');
        const cc = form.querySelector('[data-compose-cc]');
        const subject = form.querySelector('[data-compose-subject]');
        const body = form.querySelector('[data-compose-body]');

        if (message) {
            accountSelect.value = String(message.account_id);
            composeReplyContext.inReplyTo = message.message_id_header || '';
            composeReplyContext.references = [message.references, message.message_id_header].filter(Boolean).join(' ');
            composeReplyContext.threadId = message.thread_id || '';
            subject.value = message.subject || '';
            body.value = '';

            if (mode === 'reply' || mode === 'reply_all') {
                to.value = message.from && message.from.email ? message.from.email : '';
                if (mode === 'reply_all') {
                    const own = accountById(message.account_id);
                    const ownEmail = own ? own.email.toLowerCase() : '';
                    const others = (message.to || []).map(function (item) { return item.email; }).filter(function (email) {
                        return email && email.toLowerCase() !== ownEmail && email.toLowerCase() !== (message.from && message.from.email ? message.from.email.toLowerCase() : '');
                    });
                    to.value = [to.value].concat(others).filter(Boolean).join(', ');
                    cc.value = (message.cc || []).map(function (item) { return item.email; }).join(', ');
                }
                if (!/^re:/i.test(subject.value)) subject.value = 'Re: ' + subject.value;
            } else if (mode === 'forward') {
                if (!/^fwd:/i.test(subject.value)) subject.value = 'Fwd: ' + subject.value;
                const dt = formatDateTime(message.date);
                const fromLabel = message.from && message.from.name ? message.from.name + ' <' + message.from.email + '>' : (message.from ? message.from.email : '');
                body.value = '\n\n---------- Pesan yang diteruskan ----------\nDari: ' + fromLabel + '\nTanggal: ' + dt + '\nSubjek: ' + (message.subject || '') + '\n\n' + (message.text || '');
            }
        }

        els.composeTitle.textContent = mode === 'forward' ? 'Teruskan Email' : (mode === 'reply' || mode === 'reply_all' ? 'Balas Email' : 'Tulis Email');
        els.compose.classList.remove('hidden');
        els.compose.classList.add('flex');
        setTimeout(function () { (to.value ? body : to).focus(); }, 30);
    }

    function closeCompose() {
        els.compose.classList.add('hidden');
        els.compose.classList.remove('flex');
    }

    app.querySelectorAll('[data-compose]').forEach(function (button) {
        button.addEventListener('click', function () { openCompose('new', null); });
    });
    app.querySelectorAll('[data-compose-close]').forEach(function (button) {
        button.addEventListener('click', closeCompose);
    });
    els.compose?.addEventListener('click', function (event) {
        if (event.target === els.compose) closeCompose();
    });

    els.composeFiles?.addEventListener('change', function () {
        els.composeFileList.innerHTML = '';
        Array.from(els.composeFiles.files || []).forEach(function (file) {
            els.composeFileList.appendChild(el('li', 'flex items-center justify-between gap-2', file.name + ' · ' + formatBytes(file.size)));
        });
    });

    function escapeHtml(value) {
        return String(value)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    }

    els.composeForm?.addEventListener('submit', async function (event) {
        event.preventDefault();

        const form = els.composeForm;
        const submit = form.querySelector('[data-compose-send]');
        const text = form.querySelector('[data-compose-body]').value;

        submit.disabled = true;
        submit.textContent = 'Mengirim…';
        els.composeStatus.textContent = 'Mengirim melalui Gmail…';

        const data = new FormData();
        data.append('account_id', form.querySelector('[data-compose-account]').value);
        data.append('to', form.querySelector('[data-compose-to]').value);
        data.append('cc', form.querySelector('[data-compose-cc]').value);
        data.append('bcc', form.querySelector('[data-compose-bcc]').value);
        data.append('subject', form.querySelector('[data-compose-subject]').value);
        data.append('text', text);
        data.append('html', '<div style="font-family:Arial,Helvetica,sans-serif;font-size:14px;line-height:1.55;white-space:pre-wrap">' + escapeHtml(text) + '</div>');
        if (composeReplyContext.inReplyTo) data.append('in_reply_to', composeReplyContext.inReplyTo);
        if (composeReplyContext.references) data.append('references', composeReplyContext.references);
        if (composeReplyContext.threadId) data.append('thread_id', composeReplyContext.threadId);
        Array.from(els.composeFiles.files || []).forEach(function (file) {
            data.append('attachments[]', file, file.name);
        });

        try {
            await api('/api/v1/messages/send', { method: 'POST', body: data });
            closeCompose();
            toast('success', 'Email berhasil dikirim.');
            await loadMessages(true);
        } catch (error) {
            els.composeStatus.textContent = '';
            showError(error);
        } finally {
            submit.disabled = false;
            submit.innerHTML = 'Kirim';
        }
    });

    // Toolbar -----------------------------------------------------------------
    els.selectAll?.addEventListener('change', function () {
        selectAllVisible(els.selectAll.checked);
    });

    app.querySelectorAll('[data-bulk-action]').forEach(function (button) {
        button.addEventListener('click', function () {
            runBulk(button.dataset.bulkAction);
        });
    });

    app.querySelector('[data-bulk-clear]')?.addEventListener('click', clearSelection);

    els.searchForm?.addEventListener('submit', function (event) {
        event.preventDefault();
        state.filters.q = els.searchInput.value.trim();
        state.page = 1;
        syncUrl();
        loadMessages(true);
    });

    els.perPage?.addEventListener('change', function () {
        state.perPage = Number(els.perPage.value) || 25;
        loadMessages(true);
    });

    app.querySelectorAll('[data-reload]').forEach(function (button) {
        button.addEventListener('click', function () { loadMessages(true); });
    });

    els.more?.addEventListener('click', function () {
        if (state.loading || !state.hasMore) return;
        state.page += 1;
        loadMessages(false);
    });

    app.querySelectorAll('[data-sync]').forEach(function (button) {
        button.addEventListener('click', async function () {
            if (!accounts.length) {
                toast('info', 'Belum ada akun untuk disinkronkan.');
                return;
            }

            button.disabled = true;
            const original = button.innerHTML;
            button.textContent = 'Menyinkronkan…';

            try {
                const result = await api('/api/v1/sync/run', { method: 'POST', body: '{}' });
                const summary = result.summary || {};
                toast(summary.failed ? 'warning' : 'success', 'Sinkronisasi selesai: ' + (summary.success || 0) + ' berhasil, ' + (summary.failed || 0) + ' gagal.');
                await loadMessages(true);
            } catch (error) {
                showError(error);
            } finally {
                button.disabled = false;
                button.innerHTML = original;
            }
        });
    });

    function syncUrl() {
        const params = new URLSearchParams();
        if (state.filters.folder && state.filters.folder !== 'inbox') params.set('folder', state.filters.folder);
        if (state.filters.folder === 'inbox' && state.filters.category && state.filters.category !== 'all') {
            params.set('category', state.filters.category);
        }
        if (state.filters.q) params.set('q', state.filters.q);
        if (state.filters.account_ids.length) params.set('account_ids', state.filters.account_ids.join(','));
        const query = params.toString();
        const path = state.mode === 'search' ? '/search' : '/inbox';
        history.replaceState({}, '', base + path + (query ? '?' + query : ''));
    }

    document.addEventListener('keydown', function (event) {
        if (event.key === 'Escape') {
            if (!els.panel.classList.contains('hidden')) {
                closePanel();
            } else if (!els.compose.classList.contains('hidden')) {
                closeCompose();
            }
        }
    });

    // Boot --------------------------------------------------------------------
    renderFolders();
    renderCategoryTabs();
    renderAccountFilters();
    updateAccountStyles();

    if (state.mode === 'search') {
        state.filters.q = String(state.filters.q || '');
        els.searchInput.value = state.filters.q;
        els.searchInput.focus();
        if (!state.filters.q.trim()) {
            showEmpty('Cari email', 'Ketik subjek, nama pengirim, alamat email, atau cuplikan pesan pada kolom pencarian.', false);
            els.summary.textContent = 'Masukkan kata kunci pencarian.';
        } else {
            loadMessages(true);
        }
    } else {
        loadMessages(true);
    }
})();
