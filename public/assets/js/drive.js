(function () {
    'use strict';

    const app = document.getElementById('drive-app');
    if (!app || !window.EM) {
        return;
    }

    const { api, toast, base } = window.EM;
    const config = JSON.parse(app.dataset.config || '{}');

    let accounts = Array.isArray(config.accounts) ? config.accounts : [];
    let counts = config.counts || {};

    const state = {
        filters: Object.assign({ account_ids: [], view: 'root', folder_id: '', q: '' }, config.filters || {}),
        sort: 'default',
        page: 1,
        perPage: 50,
        items: [],
        total: 0,
        hasMore: false,
        loading: false,
        selected: new Set(),
        preview: null,
        previewUrl: null,
        contextItem: null,
        origin: 'root',
    };

    if (!Array.isArray(state.filters.account_ids)) {
        state.filters.account_ids = [];
    }
    state.filters.account_ids = state.filters.account_ids.map(Number).filter(Boolean);
    state.origin = state.filters.from === 'shared' ? 'shared' : 'root';

    const views = [
        { key: 'root', label: 'Drive Saya', icon: 'folder', count: 'root' },
        { key: 'shared', label: 'Dibagikan ke saya', icon: 'users', count: 'shared' },
        { key: 'starred', label: 'Berbintang', icon: 'star', count: 'starred' },
        { key: 'recent', label: 'Terbaru', icon: 'clock', count: '' },
        { key: 'all', label: 'Semua file', icon: 'archive', count: 'all' },
        { key: 'trash', label: 'Sampah', icon: 'trash', count: 'trash' },
    ];

    const els = {
        views: app.querySelector('[data-views]'),
        accountFilters: app.querySelector('[data-account-filters]'),
        allCount: app.querySelector('[data-all-count]'),
        quotas: app.querySelector('[data-quotas]'),
        list: app.querySelector('[data-list]'),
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
        sort: app.querySelector('[data-sort]'),
        breadcrumb: app.querySelector('[data-breadcrumb]'),
        uploadInput: app.querySelector('[data-upload-input]'),
        preview: app.querySelector('[data-preview]'),
        previewTitle: app.querySelector('[data-preview-title]'),
        previewMeta: app.querySelector('[data-preview-meta]'),
        previewPublic: app.querySelector('[data-preview-public]'),
        previewBody: app.querySelector('[data-preview-body]'),
        previewOpen: app.querySelector('[data-preview-open]'),
        previewDownload: app.querySelector('[data-preview-download]'),
    };

    const ICONS = {
        folder: '<path stroke-linecap="round" stroke-linejoin="round" d="M2.25 12.75V12A2.25 2.25 0 014.5 9.75h15A2.25 2.25 0 0121.75 12v.75m-8.69-6.44l-2.12-2.12a1.5 1.5 0 00-1.061-.44H4.5A2.25 2.25 0 002.25 6v12a2.25 2.25 0 002.25 2.25h15A2.25 2.25 0 0021.75 18V9a2.25 2.25 0 00-2.25-2.25h-5.379a1.5 1.5 0 01-1.06-.44z"/>',
        doc: '<path stroke-linecap="round" stroke-linejoin="round" d="M19.5 14.25v-2.625a3.375 3.375 0 00-3.375-3.375h-1.5A1.125 1.125 0 0113.5 7.125v-1.5a3.375 3.375 0 00-3.375-3.375H8.25m2.25 0H5.625c-.621 0-1.125.504-1.125 1.125v17.25c0 .621.504 1.125 1.125 1.125h12.75c.621 0 1.125-.504 1.125-1.125V11.25a9 9 0 00-9-9z"/>',
        image: '<path stroke-linecap="round" stroke-linejoin="round" d="M2.25 15.75l5.159-5.159a2.25 2.25 0 013.182 0l5.159 5.159m-1.5-1.5l1.409-1.409a2.25 2.25 0 013.182 0l2.909 2.909M3.75 21h16.5a1.5 1.5 0 001.5-1.5V4.5a1.5 1.5 0 00-1.5-1.5H3.75A1.5 1.5 0 002.25 4.5v15A1.5 1.5 0 003.75 21z"/>',
        video: '<path stroke-linecap="round" stroke-linejoin="round" d="M15.75 10.5l4.72-4.72a.75.75 0 011.28.53v11.38a.75.75 0 01-1.28.53l-4.72-4.72M4.5 18.75h9a2.25 2.25 0 002.25-2.25v-9a2.25 2.25 0 00-2.25-2.25h-9A2.25 2.25 0 002.25 7.5v9a2.25 2.25 0 002.25 2.25z"/>',
        archive: '<path stroke-linecap="round" stroke-linejoin="round" d="M20.25 7.5l-.625 10.632a2.25 2.25 0 01-2.247 2.118H6.622a2.25 2.25 0 01-2.247-2.118L4.75 7.5M3.375 7.5h17.25c.621 0 1.125-.504 1.125-1.125v-1.5c0-.621-.504-1.125-1.125-1.125H3.375c-.621 0-1.125.504-1.125 1.125v1.5c0 .621.504 1.125 1.125 1.125z"/>',
        sheet: '<path stroke-linecap="round" stroke-linejoin="round" d="M3.75 3.75v16.5h16.5V3.75H3.75zm0 5.25h16.5M9 9v11.25m6-11.25v11.25M3.75 15h16.5"/>',
        slide: '<path stroke-linecap="round" stroke-linejoin="round" d="M3.75 4.5h16.5v11.25H3.75V4.5zm0 11.25h16.5M12 15.75v3.75m-3 0h6"/>',
        audio: '<path stroke-linecap="round" stroke-linejoin="round" d="M9 9l10.5-3m0 6.553v3.75a2.25 2.25 0 01-1.632 2.163l-1.32.377a1.803 1.803 0 11-.99-3.467l2.31-.66a2.25 2.25 0 001.632-2.163zm0 0V2.25L9 5.25v10.303m0 0v3.75a2.25 2.25 0 01-1.632 2.163l-1.32.377a1.803 1.803 0 01-.99-3.467l2.31-.66A2.25 2.25 0 009 15.553z"/>',
        file: '<path stroke-linecap="round" stroke-linejoin="round" d="M19.5 14.25v-2.625a3.375 3.375 0 00-3.375-3.375h-1.5A1.125 1.125 0 0113.5 7.125v-1.5a3.375 3.375 0 00-3.375-3.375H8.25m0 12.75h7.5m-7.5 3H12M10.5 2.25H5.625c-.621 0-1.125.504-1.125 1.125v17.25c0 .621.504 1.125 1.125 1.125h12.75c.621 0 1.125-.504 1.125-1.125V11.25a9 9 0 00-9-9z"/>',
        download: '<path stroke-linecap="round" stroke-linejoin="round" d="M3 16.5v2.25A2.25 2.25 0 005.25 21h13.5A2.25 2.25 0 0021 18.75V16.5M16.5 12L12 16.5m0 0L7.5 12m4.5 4.5V3"/>',
        truncate: '<path stroke-linecap="round" stroke-linejoin="round" d="M14.74 9l-.346 9m-4.788 0L9.26 9m9.968-3.21c.342.052.682.107 1.022.166m-1.022-.165L18.16 19.673a2.25 2.25 0 01-2.244 2.077H8.084a2.25 2.25 0 01-2.244-2.077L4.772 5.79m14.456 0a48.108 48.108 0 00-3.478-.397m-12 .562c.34-.059.68-.114 1.022-.165m0 0a48.11 48.11 0 013.478-.397m7.5 0v-.916c0-1.18-.91-2.164-2.09-2.201a51.964 51.964 0 00-3.32 0c-1.18.037-2.09 1.022-2.09 2.201v.916m7.5 0a48.667 48.667 0 00-7.5 0"/>',
        link: '<path stroke-linecap="round" stroke-linejoin="round" d="M13.19 8.688a4.5 4.5 0 011.242 7.244l-4.5 4.5a4.5 4.5 0 01-6.364-6.364l1.757-1.757m13.35-.622l1.757-1.757a4.5 4.5 0 00-6.364-6.364l-4.5 4.5a4.5 4.5 0 001.242 7.244"/>',
        share: '<path stroke-linecap="round" stroke-linejoin="round" d="M18 7.5a3 3 0 100-6 3 3 0 000 6zm0 0v3m-9 3.75a3 3 0 100-6 3 3 0 000 6zm9 8.25a3 3 0 100-6 3 3 0 000 6zM9 10.5l6-3M9 13.5l6 3"/>',
        info: '<path stroke-linecap="round" stroke-linejoin="round" d="M11.25 11.25l.041-.02a.75.75 0 011.063.852l-.708 2.836a.75.75 0 001.063.853l.041-.021M21 12a9 9 0 11-18 0 9 9 0 0118 0zm-9-3.75h.008v.008H12V8.25z"/>',
        more: '<path stroke-linecap="round" stroke-linejoin="round" d="M12 6.75a.75.75 0 110-1.5.75.75 0 010 1.5zM12 12.75a.75.75 0 110-1.5.75.75 0 010 1.5zM12 18.75a.75.75 0 110-1.5.75.75 0 010 1.5z"/>',
        external: '<path stroke-linecap="round" stroke-linejoin="round" d="M13.5 6H5.25A2.25 2.25 0 003 8.25v10.5A2.25 2.25 0 005.25 21h10.5A2.25 2.25 0 0018 18.75V10.5m-10.5 6L21 3m0 0h-5.25M21 3v5.25"/>',
        star: '<path stroke-linecap="round" stroke-linejoin="round" d="M11.48 3.499a.562.562 0 011.04 0l2.125 5.111a.563.563 0 00.475.345l5.518.442c.499.04.701.663.321.988l-4.204 3.602a.563.563 0 00-.182.557l1.285 5.385a.562.562 0 01-.84.61l-4.725-2.885a.563.563 0 00-.586 0L6.982 20.54a.562.562 0 01-.84-.61l1.285-5.386a.562.562 0 00-.182-.557l-4.204-3.602a.563.563 0 01.321-.988l5.518-.442a.563.563 0 00.475-.345L11.48 3.5z"/>',
        undo: '<path stroke-linecap="round" stroke-linejoin="round" d="M9 15L3 9m0 0l6-6M3 9h12a6 6 0 010 12h-3"/>',
    };

    function escapeHtml(value) {
        return String(value == null ? '' : value).replace(/[&<>"']/g, function (ch) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[ch];
        });
    }

    function ico(name, cls) {
        return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" class="' + (cls || 'h-5 w-5') + '">' + (ICONS[name] || ICONS.file) + '</svg>';
    }

    function mimeKind(item) {
        const mime = item.mime_type || '';
        if (item.is_folder) return { icon: 'folder', color: 'bg-amber-100 text-amber-600 dark:bg-amber-500/15 dark:text-amber-300' };
        if (mime.indexOf('google-apps.document') >= 0) return { icon: 'doc', color: 'bg-blue-100 text-blue-600 dark:bg-blue-500/15 dark:text-blue-300' };
        if (mime.indexOf('google-apps.spreadsheet') >= 0) return { icon: 'sheet', color: 'bg-emerald-100 text-emerald-600 dark:bg-emerald-500/15 dark:text-emerald-300' };
        if (mime.indexOf('google-apps.presentation') >= 0) return { icon: 'slide', color: 'bg-orange-100 text-orange-600 dark:bg-orange-500/15 dark:text-orange-300' };
        if (mime.indexOf('pdf') >= 0) return { icon: 'doc', color: 'bg-rose-100 text-rose-600 dark:bg-rose-500/15 dark:text-rose-300' };
        if (mime.indexOf('image/') === 0 || mime.indexOf('google-apps.drawing') >= 0) return { icon: 'image', color: 'bg-violet-100 text-violet-600 dark:bg-violet-500/15 dark:text-violet-300' };
        if (mime.indexOf('video/') === 0) return { icon: 'video', color: 'bg-pink-100 text-pink-600 dark:bg-pink-500/15 dark:text-pink-300' };
        if (mime.indexOf('audio/') === 0) return { icon: 'audio', color: 'bg-teal-100 text-teal-600 dark:bg-teal-500/15 dark:text-teal-300' };
        if (mime.indexOf('zip') >= 0 || mime.indexOf('rar') >= 0 || mime.indexOf('tar') >= 0) return { icon: 'archive', color: 'bg-amber-100 text-amber-700 dark:bg-amber-500/15 dark:text-amber-300' };
        if (mime.indexOf('google-apps.folder') >= 0) return { icon: 'folder', color: 'bg-amber-100 text-amber-600 dark:bg-amber-500/15 dark:text-amber-300' };
        return { icon: 'file', color: 'bg-slate-100 text-slate-500 dark:bg-slate-800 dark:text-slate-300' };
    }

    function fmtSize(bytes) {
        if (bytes == null || bytes === '') return '';
        const n = Number(bytes);
        if (!n) return '';
        const units = ['B', 'KB', 'MB', 'GB', 'TB'];
        let i = 0;
        let value = n;
        while (value >= 1024 && i < units.length - 1) {
            value /= 1024;
            i++;
        }
        return (value >= 10 || i === 0 ? Math.round(value) : value.toFixed(1)) + ' ' + units[i];
    }

    function fmtDate(value) {
        if (!value) return '';
        const iso = String(value).replace(' ', 'T') + 'Z';
        const date = new Date(iso);
        if (isNaN(date.getTime())) return String(value);
        return date.toLocaleDateString('id-ID', { day: '2-digit', month: 'short', year: 'numeric' });
    }

    function downloadUrl(item, inline) {
        const url = base + '/api/v1/drive/files/' + item.account_id + '/' + encodeURIComponent(item.file_id);
        return inline ? url + '/preview' : url + '/download';
    }

    async function downloadFile(item) {
        try {
            const response = await fetch(downloadUrl(item, false), { credentials: 'same-origin' });
            if (!response.ok) {
                let message = 'Gagal mengunduh file Drive.';
                try {
                    const payload = await response.json();
                    message = payload?.error?.message || message;
                } catch (_) {}
                throw new Error(message);
            }

            const blob = await response.blob();
            const url = URL.createObjectURL(blob);
            const link = document.createElement('a');
            link.href = url;
            link.download = item.name || 'drive-file';
            document.body.appendChild(link);
            link.click();
            link.remove();
            setTimeout(function () { URL.revokeObjectURL(url); }, 1000);
        } catch (error) {
            Swal.fire({
                icon: 'error',
                title: 'Unduhan gagal',
                text: error.message || 'Gagal mengunduh file Drive.',
                confirmButtonText: 'Tutup',
            });
        }
    }

    function drivePreviewUrl(item) {
        return 'https://drive.google.com/file/d/' + encodeURIComponent(item.file_id) + '/preview';
    }

    function publicLink(item) {
        return item.web_view_link || '';
    }

    function selectedKey(item) {
        return item.account_id + ':' + item.file_id;
    }

    function keyOf(value) {
        const parts = String(value).split(':');
        return { account_id: Number(parts[0]), file_id: parts.slice(1).join(':') };
    }

    function publicBadge(item) {
        if (!item.is_public) return '';
        return '<span class="inline-flex shrink-0 items-center gap-1 rounded-full bg-emerald-100 px-1.5 py-0.5 text-[10px] font-semibold text-emerald-700 dark:bg-emerald-500/15 dark:text-emerald-300" title="Siapa pun dengan link bisa melihat">' +
            ico('link', 'h-3 w-3') + 'Publik</span>';
    }

    function showError(error) {
        const message = error && error.message ? error.message : 'Permintaan gagal diproses.';
        if (typeof Swal === 'undefined') {
            toast('error', message);
            return;
        }
        const needsReauth = error && error.payload && error.payload.error && error.payload.error.details && error.payload.error.details.needs_reauth;
        if (needsReauth) {
            Swal.fire({
                icon: 'error',
                title: 'Izin Drive kurang',
                html: escapeHtml(message) + '<div class="mt-3"><a class="font-semibold text-[#1a73e8] underline" href="' + base + '/auth-manager">Buka Authentication Manager</a></div>',
            });
            return;
        }
        Swal.fire({ icon: 'error', title: 'Gagal', text: message });
    }

    function notifyError(message) {
        if (els.error) {
            els.error.textContent = message;
            els.error.classList.remove('hidden');
        }
    }

    function clearError() {
        if (els.error) {
            els.error.classList.add('hidden');
            els.error.textContent = '';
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
            confirmButtonText: confirmText || 'Lanjutkan',
            cancelButtonText: 'Batal',
            confirmButtonColor: '#d93025',
            reverseButtons: true,
        });
        return result.isConfirmed;
    }

    async function copyText(text) {
        try {
            if (navigator.clipboard && window.isSecureContext) {
                await navigator.clipboard.writeText(text);
                return true;
            }
        } catch (e) {
            /* fallback di bawah */
        }

        const area = document.createElement('textarea');
        area.value = text;
        area.setAttribute('readonly', '');
        area.style.position = 'fixed';
        area.style.left = '-9999px';
        document.body.appendChild(area);
        area.select();

        let ok = false;
        try {
            ok = document.execCommand('copy');
        } catch (e) {
            ok = false;
        }
        area.remove();
        return ok;
    }

    async function showShareLink(item, link) {
        const url = link || publicLink(item);
        if (!url) {
            toast('warning', 'Link Drive tidak tersedia untuk item ini.');
            return;
        }

        const copied = await copyText(url);

        if (typeof Swal === 'undefined') {
            toast(copied ? 'success' : 'info', copied ? 'Link publik disalin.' : url);
            return;
        }

        await Swal.fire({
            icon: 'success',
            title: copied ? 'Link publik disalin' : 'Link publik',
            html: '<p class="mb-2 text-xs text-slate-500">Siapa pun dengan link bisa melihat item ini.</p>' +
                '<div class="flex items-center gap-2">' +
                '<input readonly data-share-link class="w-full min-w-0 rounded-lg border border-slate-300 px-3 py-2 text-xs dark:border-slate-700 dark:bg-slate-900" value="' + escapeHtml(url) + '">' +
                '<button type="button" data-share-copy class="inline-flex shrink-0 items-center gap-1 rounded-lg bg-[#1a73e8] px-3 py-2 text-xs font-semibold text-white transition hover:bg-[#1765cc]">' +
                ico('link', 'h-3.5 w-3.5') + '<span data-share-copy-label>Salin</span>' +
                '</button>' +
                '</div>',
            confirmButtonText: 'Tutup',
            didOpen: function () {
                const input = document.querySelector('[data-share-link]');
                const button = document.querySelector('[data-share-copy]');
                const label = button ? button.querySelector('[data-share-copy-label]') : null;

                button?.addEventListener('click', async function () {
                    const value = input ? input.value : url;
                    if (input) {
                        input.focus();
                        input.select();
                    }
                    const ok = await copyText(value);
                    if (label) {
                        label.textContent = ok ? 'Tersalin' : 'Pilih manual';
                        window.setTimeout(function () { label.textContent = 'Salin'; }, 1600);
                    }
                });
            },
        });
    }

    function driveAccounts() {
        return accounts.filter(function (a) {
            return a.drive_ready && a.is_active && a.connection_status === 'connected';
        });
    }

    function renderAccounts() {
        if (!els.accountFilters) return;

        const ready = driveAccounts();
        const total = counts.all != null ? counts.all : (counts.total || 0);
        if (els.allCount) els.allCount.textContent = total;

        els.accountFilters.innerHTML = '';

        if (accounts.length === 0) {
            els.accountFilters.innerHTML = '<p class="px-3 py-2 text-xs text-slate-500">Belum ada akun.</p>';
            return;
        }

        accounts.forEach(function (account) {
            const active = state.filters.account_ids.indexOf(account.id) >= 0;
            const button = document.createElement('button');
            button.type = 'button';
            button.className = 'flex w-full items-center gap-2 rounded-full px-3 py-2 text-left text-sm transition ' +
                (active ? 'bg-[#e8f0fe] font-medium text-[#174ea6] dark:bg-brand-500/15 dark:text-brand-300' : 'text-[#444746] hover:bg-[#eef1f6] dark:text-slate-300 dark:hover:bg-slate-800');
            button.innerHTML = '<span class="flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-gradient-to-br from-[#1a73e8] to-[#8ab4f8] text-[10px] font-semibold text-white">' +
                escapeHtml((account.email || '?').charAt(0).toUpperCase()) + '</span>' +
                '<span class="min-w-0 flex-1 truncate">' + escapeHtml(account.nickname || account.email) + '</span>' +
                (account.drive_ready
                    ? '<span class="badge bg-slate-100 text-[#5f6368] dark:bg-slate-800 dark:text-slate-300">' + (Number(account.files) || 0) + '</span>'
                    : '<span class="badge bg-amber-100 text-amber-700 dark:bg-amber-500/15 dark:text-amber-300">Reconnect</span>');
            button.addEventListener('click', function () {
                const index = state.filters.account_ids.indexOf(account.id);
                if (index >= 0) {
                    state.filters.account_ids.splice(index, 1);
                } else {
                    state.filters.account_ids.push(account.id);
                }
                state.filters.account_ids = state.filters.account_ids.filter(Boolean);
                state.filters.folder_id = '';
                state.filters.view = state.filters.view === 'folder' ? 'root' : state.filters.view;
                state.page = 1;
                syncUrl();
                renderAccounts();
                renderQuotas();
                renderViews();
                load(true);
            });
            els.accountFilters.appendChild(button);
        });

        if (ready.length === 0) {
            const hint = document.createElement('p');
            hint.className = 'px-3 pb-1 pt-2 text-[11px] leading-relaxed text-amber-600 dark:text-amber-300';
            hint.textContent = 'Reconnect akun untuk memberi izin Google Drive.';
            els.accountFilters.appendChild(hint);
        }
    }

    function renderQuotas() {
        if (!els.quotas) return;

        const list = accounts.filter(function (a) { return a.usage_bytes != null || a.limit_bytes != null; });
        if (list.length === 0) {
            els.quotas.innerHTML = '<p class="text-[11px] leading-relaxed text-slate-500">Kuota muncul setelah sinkronisasi pertama.</p>';
            return;
        }

        els.quotas.innerHTML = list.map(function (account) {
            const limit = Number(account.limit_bytes || 0);
            const usage = Number(account.usage_bytes || 0);
            const percent = limit > 0 ? Math.min(100, Math.round((usage / limit) * 100)) : null;
            const barColor = percent !== null && percent >= 90 ? 'bg-rose-500' : percent !== null && percent >= 75 ? 'bg-amber-500' : 'bg-brand-500';
            return '<div>' +
                '<div class="mb-1 flex items-center justify-between gap-2 text-[11px] text-[#5f6368] dark:text-slate-400">' +
                '<span class="truncate">' + escapeHtml(account.nickname || account.email) + '</span>' +
                '<span class="shrink-0">' + (percent === null ? '—' : percent + '%') + '</span>' +
                '</div>' +
                (percent === null ? '' : '<div class="h-1.5 w-full overflow-hidden rounded-full bg-slate-200 dark:bg-slate-800"><div class="h-full rounded-full ' + barColor + '" style="width:' + percent + '%"></div></div>') +
                '<p class="mt-1 text-[10px] text-slate-500">' + fmtSize(usage) + ' dari ' + (limit > 0 ? fmtSize(limit) : '—') + '</p>' +
                (Number(account.usage_in_trash) > 0 ? '<p class="text-[10px] text-slate-400">Sampah: ' + fmtSize(account.usage_in_trash) + '</p>' : '') +
                '</div>';
        }).join('');
    }

    function renderViews() {
        if (!els.views) return;

        els.views.innerHTML = '';

        views.forEach(function (view) {
            const active = state.filters.view === view.key || (view.key === state.origin && state.filters.view === 'folder' && state.filters.q === '');
            const button = document.createElement('button');
            button.type = 'button';
            button.className = 'flex w-full items-center gap-2 rounded-full px-3 py-2 text-left text-sm transition ' +
                (active ? 'bg-[#e8f0fe] font-medium text-[#174ea6] dark:bg-brand-500/15 dark:text-brand-300' : 'text-[#444746] hover:bg-[#eef1f6] dark:text-slate-300 dark:hover:bg-slate-800');
            button.innerHTML = ico(view.icon, 'h-4 w-4 shrink-0') +
                '<span class="min-w-0 flex-1 truncate">' + escapeHtml(view.label) + '</span>' +
                (view.count && counts[view.count] != null
                    ? '<span class="badge bg-slate-100 text-[#5f6368] dark:bg-slate-800 dark:text-slate-300">' + counts[view.count] + '</span>'
                    : '');
            button.addEventListener('click', function () {
                state.filters.view = view.key;
                state.filters.folder_id = '';
                state.filters.q = '';
                state.page = 1;
                if (els.searchInput) els.searchInput.value = '';
                syncUrl();
                renderViews();
                load(true);
            });
            els.views.appendChild(button);
        });
    }

    function renderBreadcrumb(breadcrumb) {
        if (!els.breadcrumb) return;

        const rootLabel = state.origin === 'shared' ? 'Dibagikan ke saya' : 'Drive Saya';
        const parts = ['<button type="button" class="shrink-0 rounded-full px-2 py-1 hover:bg-[#eef1f6] dark:hover:bg-slate-800" data-crumb-root>' + rootLabel + '</button>'];

        (breadcrumb || []).forEach(function (crumb) {
            parts.push('<span class="shrink-0 text-slate-300">/</span>');
            parts.push('<button type="button" class="max-w-[160px] truncate rounded-full px-2 py-1 hover:bg-[#eef1f6] dark:hover:bg-slate-800" data-crumb="' + escapeHtml(crumb.id) + '">' + escapeHtml(crumb.name) + '</button>');
        });

        els.breadcrumb.innerHTML = parts.join('');
        els.breadcrumb.querySelector('[data-crumb-root]')?.addEventListener('click', function () {
            state.filters.view = state.origin === 'shared' ? 'shared' : 'root';
            state.filters.folder_id = '';
            state.filters.q = '';
            if (els.searchInput) els.searchInput.value = '';
            state.page = 1;
            syncUrl();
            renderViews();
            load(true);
        });
        els.breadcrumb.querySelectorAll('[data-crumb]').forEach(function (el) {
            el.addEventListener('click', function () {
                openFolder(el.dataset.crumb);
            });
        });
    }

    function openFolder(folderId) {
        state.origin = state.filters.view === 'shared' ? 'shared' : 'root';
        state.filters.view = 'folder';
        state.filters.folder_id = folderId;
        state.filters.q = '';
        if (els.searchInput) els.searchInput.value = '';
        state.page = 1;
        syncUrl();
        renderViews();
        load(true);
    }

    function updateBulkBar() {
        const items = Array.from(state.selected);
        if (els.bulkBar) els.bulkBar.classList.toggle('hidden', items.length === 0);
        if (els.bulkBar) els.bulkBar.classList.toggle('flex', items.length > 0);
        if (els.selectedCount) els.selectedCount.textContent = items.length + ' dipilih';

        const inTrash = state.filters.view === 'trash';
        app.querySelectorAll('[data-bulk-hide-trash]').forEach(function (el) { el.classList.toggle('hidden', inTrash); });
        app.querySelectorAll('[data-bulk-only-trash]').forEach(function (el) { el.classList.toggle('hidden', !inTrash); });
    }

    function updateSelectAll() {
        if (!els.selectAll) return;
        const boxes = Array.from(els.list.querySelectorAll('[data-select]'));
        const checked = boxes.filter(function (box) { return box.checked; }).length;
        els.selectAll.checked = boxes.length > 0 && checked === boxes.length;
        els.selectAll.indeterminate = checked > 0 && checked < boxes.length;
    }

    function paintSelection() {
        els.list.querySelectorAll('[data-item]').forEach(function (row) {
            const on = state.selected.has(row.dataset.key);
            row.classList.toggle('bg-[#e8f0fe]', on);
            row.classList.toggle('dark:bg-brand-500/10', on);
            const box = row.querySelector('[data-select]');
            if (box) box.checked = on;
        });
        updateBulkBar();
        updateSelectAll();
    }

    function renderList() {
        if (!els.list) return;

        if (state.items.length === 0) {
            els.list.innerHTML = '';
            els.empty?.classList.remove('hidden');
            if (els.emptyTitle) {
                els.emptyTitle.textContent = state.filters.q ? 'Tidak ada hasil' : (state.filters.view === 'trash' ? 'Sampah kosong' : 'Belum ada file');
            }
            if (els.emptyText) {
                els.emptyText.textContent = state.filters.q
                    ? 'Coba kata kunci lain, atau jalankan sinkronisasi untuk memperbarui cache.'
                    : (state.filters.view === 'trash' ? 'File yang dihapus akan muncul di sini.' : 'Jalankan sinkronisasi untuk mengambil daftar file dari Drive.');
            }
        } else {
            els.empty?.classList.add('hidden');
            els.list.innerHTML = state.items.map(renderRow).join('');
        }

        els.list.querySelectorAll('[data-item]').forEach(function (row) {
            row.addEventListener('click', function (event) {
                if (event.target.closest('button, a, input, label')) return;
                // Klik tunggal hanya memberi fokus visual, tidak mencentang checkbox.
                els.list.querySelectorAll('[data-item]').forEach(function (other) {
                    other.classList.remove('ring-1', 'ring-brand-300', 'dark:ring-brand-500/40');
                });
                row.classList.add('ring-1', 'ring-brand-300', 'dark:ring-brand-500/40');
            });
            row.addEventListener('dblclick', function (event) {
                event.preventDefault();
                window.getSelection()?.removeAllRanges();
                if (event.target.closest('button, a, input')) return;
                const item = findItem(row.dataset.account, row.dataset.file);
                if (!item) return;
                if (item.is_folder) {
                    openFolder(item.file_id);
                } else {
                    openPreview(item);
                }
            });
            row.addEventListener('contextmenu', function (event) {
                event.preventDefault();
                const item = findItem(row.dataset.account, row.dataset.file);
                if (!item) return;
                openContextMenu(item, event.clientX, event.clientY);
            });
        });

        els.list.querySelectorAll('[data-select]').forEach(function (box) {
            box.addEventListener('change', function () {
                const key = box.closest('[data-item]').dataset.key;
                if (box.checked) state.selected.add(key); else state.selected.delete(key);
                paintSelection();
            });
        });

        els.list.querySelectorAll('[data-download]').forEach(function (button) {
            button.addEventListener('click', function (event) {
                event.stopPropagation();
                const item = findItemByKey(button.dataset.download);
                if (item) downloadFile(item);
            });
        });

        els.list.querySelectorAll('[data-trash]').forEach(function (button) {
            button.addEventListener('click', function (event) {
                event.stopPropagation();
                const item = findItemByKey(button.dataset.trash);
                if (item) trashItem(item);
            });
        });

        els.list.querySelectorAll('[data-restore]').forEach(function (button) {
            button.addEventListener('click', function (event) {
                event.stopPropagation();
                const item = findItemByKey(button.dataset.restore);
                if (item) runAction(item, 'untrash');
            });
        });

        els.list.querySelectorAll('[data-copy-link]').forEach(function (button) {
            button.addEventListener('click', function (event) {
                event.stopPropagation();
                const item = findItemByKey(button.dataset.copyLink);
                if (item) copyPublicLink(item);
            });
        });

        els.list.querySelectorAll('[data-menu]').forEach(function (button) {
            button.addEventListener('click', function (event) {
                event.stopPropagation();
                const item = findItemByKey(button.dataset.menu);
                if (!item) return;
                const rect = button.getBoundingClientRect();
                openContextMenu(item, rect.left, rect.bottom + 4);
            });
        });

        paintSelection();
    }

    function renderRow(item) {
        const key = selectedKey(item);
        const kind = mimeKind(item);
        const thumb = item.thumbnail_link && item.mime_type && item.mime_type.indexOf('image/') === 0
            ? '<img src="' + escapeHtml(item.thumbnail_link) + '" alt="" loading="lazy" class="h-10 w-10 rounded-lg object-cover" onerror="this.remove()">'
            : '';
        const inTrash = state.filters.view === 'trash';
        const owner = item.shared_with_me && item.owner_email
            ? 'Dibagikan oleh ' + item.owner_email
            : (item.owner_email || item.account_nickname || item.account_email);
        const selected = state.selected.has(key);

        return '<div data-item data-key="' + escapeHtml(key) + '" data-account="' + item.account_id + '" data-file="' + escapeHtml(item.file_id) + '" class="drive-row group flex cursor-pointer items-center gap-3 px-3 py-2 transition hover:bg-[#f6f9fe] dark:hover:bg-slate-800/60' + (selected ? ' bg-[#e8f0fe] dark:bg-brand-500/10' : '') + '">' +
            '<label class="drive-check-wrap" title="Pilih">' +
            '<input type="checkbox" data-select class="drive-check"' + (selected ? ' checked' : '') + '>' +
            '</label>' +
            '<span class="flex h-10 w-10 shrink-0 items-center justify-center overflow-hidden rounded-xl ' + kind.color + '">' + (thumb || ico(kind.icon, 'h-5 w-5')) + '</span>' +
            '<div class="min-w-0 flex-1">' +
            '<div class="flex min-w-0 items-center gap-2">' +
            '<p class="truncate text-sm font-medium text-[#202124] dark:text-slate-100">' + escapeHtml(item.name || '(tanpa nama)') + '</p>' +
            publicBadge(item) +
            '</div>' +
            '<p class="truncate text-xs text-[#5f6368] dark:text-slate-400">' + escapeHtml(owner || '') + ' · ' + escapeHtml(item.account_nickname || item.account_email) + ' · ' + fmtDate(item.modified_time) + '</p>' +
            '</div>' +
            '<span class="hidden shrink-0 text-xs text-[#5f6368] dark:text-slate-400 sm:block">' + (item.is_folder ? 'Folder' : fmtSize(item.size)) + '</span>' +
            '<div class="flex shrink-0 items-center gap-0.5">' +
            (!inTrash && !item.is_folder ? '<button type="button" class="btn-ghost !p-1.5" title="Download" data-download="' + escapeHtml(key) + '">' + ico('download', 'h-4 w-4') + '</button>' : '') +
            (!inTrash ? '<button type="button" class="btn-ghost !p-1.5 ' + (item.is_public ? 'text-emerald-600 dark:text-emerald-400' : '') + '" title="Salin link publik" data-copy-link="' + escapeHtml(key) + '">' + ico('link', 'h-4 w-4') + '</button>' : '') +
            (!inTrash ? '<button type="button" class="btn-ghost !p-1.5 text-rose-600 dark:text-rose-400" title="Hapus" data-trash="' + escapeHtml(key) + '">' + ico('truncate', 'h-4 w-4') + '</button>' : '') +
            (inTrash ? '<button type="button" class="btn-ghost !p-1.5" title="Pulihkan" data-restore="' + escapeHtml(key) + '">' + ico('undo', 'h-4 w-4') + '</button>' +
                '<button type="button" class="btn-ghost !p-1.5 text-rose-600 dark:text-rose-400" title="Hapus permanen" data-trash="' + escapeHtml(key) + '">' + ico('truncate', 'h-4 w-4') + '</button>' : '') +
            '<button type="button" class="btn-ghost !p-1.5" title="Menu" data-menu="' + escapeHtml(key) + '">' + ico('more', 'h-4 w-4') + '</button>' +
            '</div>' +
            '</div>';
    }

    function findItem(accountId, fileId) {
        return state.items.find(function (item) {
            return String(item.account_id) === String(accountId) && String(item.file_id) === String(fileId);
        }) || null;
    }

    function findItemByKey(key) {
        const parsed = keyOf(key);
        return findItem(parsed.account_id, parsed.file_id);
    }

    function buildQuery() {
        const params = new URLSearchParams();
        params.set('view', state.filters.view);
        if (state.filters.folder_id) params.set('folder_id', state.filters.folder_id);
        if (state.filters.q) params.set('q', state.filters.q);
        if (state.filters.account_ids.length) params.set('account_ids', state.filters.account_ids.join(','));
        params.set('page', String(state.page));
        params.set('per_page', String(state.perPage));
        params.set('sort', state.sort);
        return params.toString();
    }

    async function load(reset) {
        if (state.loading) return;
        state.loading = true;
        clearError();

        if (reset) {
            state.page = 1;
            state.items = [];
            state.selected.clear();
        }

        els.loading?.classList.remove('hidden');

        try {
            const data = await api('/api/v1/drive/files?' + buildQuery());
            const items = Array.isArray(data.items) ? data.items : [];

            state.items = reset ? items : state.items.concat(items);
            state.total = Number(data.total) || 0;
            state.hasMore = state.items.length < state.total;
            counts = data.counts || counts;

            renderList();
            renderViews();
            renderAccounts();
            renderBreadcrumb(data.breadcrumb || []);

            if (els.summary) {
                const viewLabel = state.filters.q
                    ? 'hasil untuk "' + state.filters.q + '"'
                    : (state.filters.view === 'folder' ? 'folder ini' : (views.find(function (v) { return v.key === state.filters.view; })?.label || 'Drive'));
                els.summary.textContent = 'Menampilkan ' + state.items.length + ' dari ' + state.total + ' item · ' + viewLabel;
            }

            if (els.moreWrap) {
                els.moreWrap.classList.toggle('hidden', !state.hasMore);
                els.moreWrap.classList.toggle('flex', state.hasMore);
            }
        } catch (error) {
            notifyError(error.message || 'Gagal memuat Drive.');
        } finally {
            state.loading = false;
            els.loading?.classList.add('hidden');
        }
    }

    async function refreshOverview() {
        try {
            const data = await api('/api/v1/drive/overview');
            accounts = Array.isArray(data.accounts) ? data.accounts : accounts;
            counts = data.counts || counts;
            renderAccounts();
            renderQuotas();
            renderViews();
        } catch (error) {
            /* diamkan: overview gagal tidak memblokir daftar */
        }
    }

    async function syncDrive() {
        if (typeof Swal !== 'undefined') {
            Swal.fire({ title: 'Sinkronisasi Drive…', text: 'Mengambil metadata file dari Google Drive.', allowOutsideClick: false, didOpen: function () { Swal.showLoading(); } });
        }

        try {
            const data = await api('/api/v1/drive/sync', {
                method: 'POST',
                body: JSON.stringify({ account_ids: state.filters.account_ids }),
            });
            if (typeof Swal !== 'undefined') Swal.close();
            toast(data.failed > 0 ? 'warning' : 'success', data.message || 'Sinkronisasi selesai.');
            await refreshOverview();
            await load(true);
        } catch (error) {
            if (typeof Swal !== 'undefined') Swal.close();
            showError(error);
        }
    }

    async function chooseAccount(title, excludeId) {
        const list = driveAccounts().filter(function (a) { return a.id !== excludeId; });
        if (list.length === 0) {
            toast('warning', 'Tidak ada akun Drive lain yang siap.');
            return null;
        }
        if (list.length === 1) {
            return list[0].id;
        }
        if (typeof Swal === 'undefined') {
            return list[0].id;
        }

        const options = {};
        list.forEach(function (a) {
            options[a.id] = a.nickname || a.email;
        });

        const result = await Swal.fire({
            title: title,
            input: 'select',
            inputOptions: options,
            showCancelButton: true,
            confirmButtonText: 'Lanjut',
            cancelButtonText: 'Batal',
        });

        return result.isConfirmed ? Number(result.value) : null;
    }

    async function chooseFolder(accountId, title) {
        let folders = [];
        try {
            const data = await api('/api/v1/drive/files?view=all&per_page=200&sort=name&account_ids=' + accountId);
            folders = (data.items || []).filter(function (item) { return item.is_folder; });
        } catch (error) {
            folders = [];
        }

        const options = { root: 'Drive Saya (root)' };
        folders.forEach(function (folder) {
            options[folder.file_id] = folder.name + (folder.parent_id && folder.parent_id !== 'root' ? ' / …' : '');
        });

        if (typeof Swal === 'undefined') {
            return 'root';
        }

        const result = await Swal.fire({
            title: title,
            input: 'select',
            inputOptions: options,
            inputValue: 'root',
            showCancelButton: true,
            confirmButtonText: 'Pilih',
            cancelButtonText: 'Batal',
        });

        return result.isConfirmed ? String(result.value) : null;
    }

    async function newFolder() {
        const accountId = state.filters.account_ids.length === 1 ? state.filters.account_ids[0] : await chooseAccount('Pilih akun untuk folder baru');
        if (!accountId) return;

        if (typeof Swal === 'undefined') {
            return;
        }

        const result = await Swal.fire({
            title: 'Folder baru',
            input: 'text',
            inputLabel: 'Nama folder',
            inputPlaceholder: 'Contoh: Arsip 2026',
            showCancelButton: true,
            confirmButtonText: 'Buat',
            cancelButtonText: 'Batal',
            inputValidator: function (value) {
                if (!value || !value.trim()) return 'Nama folder wajib diisi.';
                return null;
            },
        });
        if (!result.isConfirmed) return;

        try {
            await api('/api/v1/drive/folders', {
                method: 'POST',
                body: JSON.stringify({
                    account_id: accountId,
                    parent_id: state.filters.view === 'folder' && state.filters.folder_id ? state.filters.folder_id : 'root',
                    name: result.value.trim(),
                }),
            });
            toast('success', 'Folder dibuat.');
            await load(true);
        } catch (error) {
            showError(error);
        }
    }

    function upload() {
        els.uploadInput?.click();
    }

    async function handleUpload(files) {
        if (!files || files.length === 0) return;

        const accountId = state.filters.account_ids.length === 1
            ? state.filters.account_ids[0]
            : await chooseAccount('Upload ke akun mana?');
        if (!accountId) return;

        const parentId = state.filters.view === 'folder' && state.filters.folder_id ? state.filters.folder_id : 'root';
        let ok = 0;
        let failed = 0;
        const messages = [];

        for (let i = 0; i < files.length; i++) {
            const file = files[i];
            const body = new FormData();
            body.append('account_id', String(accountId));
            body.append('parent_id', parentId);
            body.append('file', file);

            if (typeof Swal !== 'undefined') {
                Swal.fire({
                    title: 'Mengunggah ' + (i + 1) + '/' + files.length,
                    text: file.name,
                    allowOutsideClick: false,
                    didOpen: function () { Swal.showLoading(); },
                });
            }

            try {
                await fetch(base + '/api/v1/drive/upload', {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: {
                        'Accept': 'application/json',
                        'X-CSRF-Token': document.querySelector('meta[name="csrf-token"]')?.content || '',
                    },
                    body: body,
                }).then(async function (response) {
                    let payload = null;
                    try { payload = await response.json(); } catch (e) { payload = null; }
                    if (!response.ok || !payload || payload.ok !== true) {
                        throw new Error(payload?.error?.message || ('Upload gagal (HTTP ' + response.status + ').'));
                    }
                    return payload.data;
                });
                ok++;
            } catch (error) {
                failed++;
                messages.push(file.name + ': ' + (error.message || 'gagal'));
            }
        }

        if (typeof Swal !== 'undefined') Swal.close();
        if (ok > 0) toast('success', ok + ' file terunggah.');
        if (failed > 0) notifyError(messages.slice(0, 3).join(' · '));
        await load(true);
    }

    function updatePreviewPublic(item) {
        if (!els.previewPublic) return;
        if (item.is_public) {
            els.previewPublic.innerHTML = ico('link', 'h-3 w-3') + 'Publik';
            els.previewPublic.classList.remove('hidden');
            els.previewPublic.classList.add('inline-flex', 'items-center', 'gap-1');
        } else {
            els.previewPublic.classList.add('hidden');
            els.previewPublic.classList.remove('inline-flex', 'items-center', 'gap-1');
            els.previewPublic.innerHTML = '';
        }

        app.querySelectorAll('[data-preview-action]').forEach(function (button) {
            if (button.dataset.previewAction === 'share') {
                button.textContent = item.is_public ? 'Hentikan publik' : 'Jadikan publik';
            }
        });
    }

    function releasePreviewUrl() {
        if (state.previewUrl) {
            URL.revokeObjectURL(state.previewUrl);
            state.previewUrl = null;
        }
    }

    async function loadPreviewBlob(item) {
        const response = await fetch(downloadUrl(item, true), { credentials: 'same-origin' });
        if (!response.ok) {
            throw new Error('Gagal memuat pratinjau (HTTP ' + response.status + ').');
        }

        const blob = await response.blob();
        if (state.preview !== item) {
            return null;
        }

        releasePreviewUrl();
        state.previewUrl = URL.createObjectURL(blob);
        return state.previewUrl;
    }

    function openPreview(item) {
        state.preview = item;
        if (!els.preview) return;

        els.preview.classList.remove('hidden');
        els.preview.classList.add('flex');
        els.previewTitle.textContent = item.name || 'File';
        els.previewMeta.textContent = (item.account_nickname || item.account_email) + ' · ' + fmtSize(item.size) + ' · ' + fmtDate(item.modified_time);
        els.previewOpen.href = item.web_view_link || '#';
        els.previewOpen.classList.toggle('hidden', !item.web_view_link);
        els.previewDownload.href = '#';
        els.previewDownload.onclick = function (event) {
            event.preventDefault();
            downloadFile(item);
        };
        updatePreviewPublic(item);

        releasePreviewUrl();

        const mime = item.mime_type || '';
        const isImage = mime.indexOf('image/') === 0 || mime.indexOf('google-apps.drawing') >= 0;
        const isVideo = mime.indexOf('video/') === 0;
        const isAudio = mime.indexOf('audio/') === 0;
        const isPdf = mime.indexOf('pdf') >= 0
            || mime.indexOf('google-apps.document') >= 0
            || mime.indexOf('google-apps.spreadsheet') >= 0
            || mime.indexOf('google-apps.presentation') >= 0;
        const isOffice = mime.indexOf('officedocument') >= 0
            || mime.indexOf('ms-excel') >= 0
            || mime.indexOf('ms-powerpoint') >= 0
            || mime.indexOf('opendocument') >= 0
            || mime === 'application/rtf'
            || mime.indexOf('wordprocessingml') >= 0
            || mime.indexOf('spreadsheetml') >= 0
            || mime.indexOf('presentationml') >= 0;

        function renderMedia(media, url) {
            if (media === 'image') {
                return '<img src="' + escapeHtml(url) + '" alt="" class="mx-auto max-h-[70vh] rounded-xl">';
            }
            if (media === 'video') {
                return '<video controls allow="autoplay" class="mx-auto max-h-[70vh] w-full rounded-xl" src="' + escapeHtml(url) + '"></video>';
            }
            if (media === 'audio') {
                return '<div class="flex h-full flex-col items-center justify-center gap-4 p-8"><span class="flex h-16 w-16 items-center justify-center rounded-2xl ' + mimeKind(item).color + '">' + ico('audio', 'h-8 w-8') + '</span><audio controls class="w-full max-w-md" src="' + escapeHtml(url) + '"></audio></div>';
            }
            return '<iframe src="' + escapeHtml(url) + '#view=FitH" title="Pratinjau" class="h-[70vh] w-full rounded-xl border border-slate-200 bg-white dark:border-slate-700"></iframe>';
        }

        let body = '';

        if (isImage || isVideo || isAudio || isPdf) {
            const media = isImage ? 'image' : isVideo ? 'video' : isAudio ? 'audio' : 'pdf';
            body = '<div class="flex h-full items-center justify-center p-6"><p class="text-sm text-slate-500">Memuat pratinjau…</p></div>';
            els.previewBody.innerHTML = body;

            loadPreviewBlob(item)
                .then(function (url) {
                    if (!url || state.preview !== item) return;
                    els.previewBody.innerHTML = renderMedia(media, url);
                })
                .catch(function (error) {
                    if (state.preview !== item) return;
                    els.previewBody.innerHTML = '<div class="flex h-full flex-col items-center justify-center gap-3 p-8 text-center">' +
                        '<span class="flex h-16 w-16 items-center justify-center rounded-2xl ' + mimeKind(item).color + '">' + ico(mimeKind(item).icon, 'h-8 w-8') + '</span>' +
                        '<p class="text-sm font-medium text-slate-700 dark:text-slate-200">Pratinjau gagal dimuat.</p>' +
                        '<p class="text-xs text-slate-500">' + escapeHtml(error.message || '') + ' Gunakan tombol Download.</p>' +
                        '</div>';
                });

            return;
        }

        if (mime.indexOf('text/') === 0 || mime === 'application/json' || mime === 'text/csv') {
            body = '<p class="p-6 text-sm text-slate-500">Memuat teks…</p>';
            fetch(downloadUrl(item, true), { credentials: 'same-origin' })
                .then(function (response) { return response.ok ? response.text() : Promise.reject(new Error('Gagal memuat teks.')); })
                .then(function (text) {
                    if (state.preview !== item) return;
                    els.previewBody.innerHTML = '<pre class="max-h-[70vh] overflow-auto whitespace-pre-wrap rounded-xl bg-white p-4 text-xs text-slate-700 dark:bg-slate-900 dark:text-slate-200">' + escapeHtml(text.slice(0, 500000)) + '</pre>';
                })
                .catch(function () {
                    if (state.preview !== item) return;
                    els.previewBody.innerHTML = '<p class="p-6 text-sm text-slate-500">Pratinjau teks tidak tersedia.</p>';
                });
        } else if (isOffice) {
            body = '<div class="flex h-full flex-col gap-2">' +
                '<iframe src="' + escapeHtml(drivePreviewUrl(item)) + '" title="Pratinjau" allow="autoplay" class="h-[70vh] w-full rounded-xl border border-slate-200 bg-white dark:border-slate-700"></iframe>' +
                '<p class="px-1 text-[11px] text-slate-500">Pratinjau memakai Google Drive. Jika kosong, pastikan akun Google sudah login, atau pakai tombol Buka di Drive / Download.</p>' +
                '</div>';
        } else {
            body = '<div class="flex h-full flex-col gap-2">' +
                '<iframe src="' + escapeHtml(drivePreviewUrl(item)) + '" title="Pratinjau" allow="autoplay" class="h-[70vh] w-full rounded-xl border border-slate-200 bg-white dark:border-slate-700"></iframe>' +
                '<div class="flex flex-wrap items-center justify-between gap-2 px-1 text-[11px] text-slate-500">' +
                '<span>Tipe <span class="font-medium">' + escapeHtml(mime || 'tidak dikenal') + '</span> dipratinjau lewat Google Drive. Arsip/berkas biner mungkin tidak bisa ditampilkan.</span>' +
                (item.web_view_link ? '<a href="' + escapeHtml(item.web_view_link) + '" target="_blank" rel="noopener" class="font-semibold text-[#1a73e8] dark:text-brand-300">Buka di Drive</a>' : '') +
                '</div>' +
                '</div>';
        }

        els.previewBody.innerHTML = body;
    }

    function closePreview() {
        state.preview = null;
        releasePreviewUrl();
        els.preview?.classList.add('hidden');
        els.preview?.classList.remove('flex');
        if (els.previewBody) els.previewBody.innerHTML = '';
    }

    async function runAction(item, action, payload, options) {
        options = options || {};

        if ((action === 'trash' || action === 'delete') && !options.skipConfirm) {
            const permanent = action === 'delete';
            const ok = await confirmAction(
                permanent ? 'Hapus permanen?' : 'Hapus file?',
                permanent
                    ? 'File akan dihapus permanen dari Google Drive dan tidak bisa dipulihkan.'
                    : 'File akan dipindahkan ke Sampah Drive. Anda masih bisa memulihkannya.',
                permanent ? 'Hapus permanen' : 'Hapus'
            );
            if (!ok) return false;
        }

        try {
            const data = await api('/api/v1/drive/files/' + item.account_id + '/' + encodeURIComponent(item.file_id) + '/action', {
                method: 'POST',
                body: JSON.stringify(Object.assign({ action: action }, payload || {})),
            });

            if (action === 'share') {
                item.is_public = true;
                item.public_role = 'reader';
                if (data.result && data.result.share_link) {
                    await showShareLink(item, data.result.share_link);
                }
            } else if (action === 'unshare') {
                item.is_public = false;
                item.public_role = null;
                toast('success', 'Akses publik dihentikan.');
            } else {
                toast('success', options.message || 'Aksi berhasil.');
            }

            if (state.preview) closePreview();
            renderList();
            if (action !== 'share' && action !== 'unshare') {
                await load(true);
            }
            return true;
        } catch (error) {
            showError(error);
            return false;
        }
    }

    async function setPublic(item, makePublic) {
        if (makePublic && !item.is_public) {
            const ok = await confirmAction(
                'Jadikan publik?',
                'Siapa pun yang memiliki link dapat melihat item ini tanpa perlu login.',
                'Jadikan publik'
            );
            if (!ok) return false;
        }

        if (!makePublic && item.is_public) {
            const ok = await confirmAction(
                'Hentikan akses publik?',
                'Link publik sebelumnya tidak akan bisa dibuka lagi.',
                'Hentikan publik'
            );
            if (!ok) return false;
        }

        return runAction(item, makePublic ? 'share' : 'unshare');
    }

    async function copyPublicLink(item) {
        const link = publicLink(item);

        if (!item.is_public) {
            const ok = await confirmAction(
                'Jadikan publik lalu salin link?',
                'Siapa pun yang memiliki link dapat melihat item ini tanpa perlu login.',
                'Jadikan publik'
            );
            if (!ok) return;

            try {
                const data = await api('/api/v1/drive/files/' + item.account_id + '/' + encodeURIComponent(item.file_id) + '/action', {
                    method: 'POST',
                    body: JSON.stringify({ action: 'share' }),
                });
                item.is_public = true;
                item.public_role = 'reader';
                const sharedLink = (data.result && data.result.share_link) ? data.result.share_link : link;
                if (sharedLink) item.web_view_link = sharedLink;
                renderList();
                updatePreviewPublic(item);
                await showShareLink(item, sharedLink);
            } catch (error) {
                showError(error);
            }
            return;
        }

        await showShareLink(item, link);
    }

    async function trashItem(item) {
        const permanent = state.filters.view === 'trash';
        await runAction(item, permanent ? 'delete' : 'trash');
    }

    async function renameItem(item) {
        if (typeof Swal === 'undefined') return;
        const result = await Swal.fire({
            title: 'Ubah nama',
            input: 'text',
            inputValue: item.name || '',
            showCancelButton: true,
            confirmButtonText: 'Simpan',
            cancelButtonText: 'Batal',
            inputValidator: function (value) {
                if (!value || !value.trim()) return 'Nama wajib diisi.';
                return null;
            },
        });
        if (!result.isConfirmed) return;
        await runAction(item, 'rename', { name: result.value.trim() });
    }

    async function moveItem(item) {
        const folderId = await chooseFolder(item.account_id, 'Pindahkan ke folder');
        if (folderId === null) return;
        await runAction(item, 'move', { parent_id: folderId });
    }

    async function copyItem(item) {
        const targetAccountId = await chooseAccount('Copy ke akun Drive lain', item.account_id);
        if (!targetAccountId) return;

        const folderId = await chooseFolder(targetAccountId, 'Pilih folder tujuan');
        if (folderId === null) return;

        if (typeof Swal !== 'undefined') {
            Swal.fire({ title: 'Menyalin file…', allowOutsideClick: false, didOpen: function () { Swal.showLoading(); } });
        }

        try {
            await api('/api/v1/drive/files/' + item.account_id + '/' + encodeURIComponent(item.file_id) + '/copy', {
                method: 'POST',
                body: JSON.stringify({ target_account_id: targetAccountId, target_parent_id: folderId }),
            });
            if (typeof Swal !== 'undefined') Swal.close();
            toast('success', 'File disalin ke akun tujuan.');
            closePreview();
            await load(true);
        } catch (error) {
            if (typeof Swal !== 'undefined') Swal.close();
            showError(error);
        }
    }

    function showInfo(item) {
        if (!item.is_folder) {
            openPreview(item);
            return;
        }

        if (typeof Swal === 'undefined') {
            return;
        }

        Swal.fire({
            title: item.name || 'Folder',
            html: '<div class="space-y-2 text-left text-sm">' +
                '<div class="flex justify-between gap-4"><span class="text-slate-500">Akun</span><span class="font-medium">' + escapeHtml(item.account_nickname || item.account_email) + '</span></div>' +
                '<div class="flex justify-between gap-4"><span class="text-slate-500">Pemilik</span><span class="font-medium">' + escapeHtml(item.owner_email || '-') + '</span></div>' +
                '<div class="flex justify-between gap-4"><span class="text-slate-500">Diubah</span><span class="font-medium">' + escapeHtml(fmtDate(item.modified_time) || '-') + '</span></div>' +
                '<div class="flex justify-between gap-4"><span class="text-slate-500">Akses</span><span class="font-medium ' + (item.is_public ? 'text-emerald-600' : '') + '">' + (item.is_public ? 'Publik (siapa pun dengan link)' : 'Tidak publik') + '</span></div>' +
                '</div>',
            confirmButtonText: 'Tutup',
        });
    }

    async function bulkAction(action) {
        const items = Array.from(state.selected).map(keyOf);
        if (items.length === 0) return;

        if (action === 'copylink') {
            const selectedItems = Array.from(state.selected)
                .map(findItemByKey)
                .filter(Boolean);
            const privateItems = selectedItems.filter(function (item) { return !item.is_public; });

            if (privateItems.length > 0) {
                const ok = await confirmAction(
                    'Jadikan publik & salin link?',
                    privateItems.length + ' item belum publik. Siapa pun dengan link dapat melihatnya setelah ini.',
                    'Publikkan & salin'
                );
                if (!ok) return;

                let failed = 0;
                for (const item of privateItems) {
                    try {
                        const data = await api('/api/v1/drive/files/' + item.account_id + '/' + encodeURIComponent(item.file_id) + '/action', {
                            method: 'POST',
                            body: JSON.stringify({ action: 'share' }),
                        });
                        item.is_public = true;
                        item.public_role = 'reader';
                        if (data.result && data.result.share_link) item.web_view_link = data.result.share_link;
                    } catch (e) {
                        failed++;
                    }
                }
                if (failed > 0) toast('warning', failed + ' item gagal dijadikan publik.');
                renderList();
            }

            const links = selectedItems
                .map(function (item) { return publicLink(item); })
                .filter(Boolean);

            if (links.length === 0) {
                toast('warning', 'Link tidak tersedia untuk item yang dipilih.');
                return;
            }

            const text = links.join('\n');
            const copied = await copyText(text);
            const label = links.length === 1 ? 'Link disalin.' : links.length + ' link disalin.';

            if (copied) {
                toast('success', label);
                return;
            }

            if (typeof Swal !== 'undefined') {
                await Swal.fire({
                    icon: 'info',
                    title: 'Link',
                    html: '<textarea readonly class="h-40 w-full rounded-lg border border-slate-300 p-3 text-xs dark:border-slate-700 dark:bg-slate-900">' + escapeHtml(text) + '</textarea>',
                    confirmButtonText: 'Tutup',
                });
            } else {
                window.prompt('Link', text);
            }
            return;
        }

        if (action === 'trash' || action === 'delete') {
            const permanent = action === 'delete';
            const ok = await confirmAction(
                permanent ? 'Hapus ' + items.length + ' file permanen?' : 'Hapus ' + items.length + ' file?',
                permanent
                    ? 'File akan dihapus permanen dari Google Drive dan tidak bisa dipulihkan.'
                    : 'File akan dipindahkan ke Sampah Drive.',
                permanent ? 'Hapus permanen' : 'Hapus'
            );
            if (!ok) return;
        }

        if (action === 'share') {
            const ok = await confirmAction(
                'Publikkan ' + items.length + ' item?',
                'Siapa pun dengan link dapat melihat item yang dipilih.',
                'Publikkan'
            );
            if (!ok) return;
        }

        if (action === 'unshare') {
            const ok = await confirmAction(
                'Hentikan publik untuk ' + items.length + ' item?',
                'Semua link publik item yang dipilih tidak akan bisa diakses lagi.',
                'Hentikan publik'
            );
            if (!ok) return;
        }

        try {
            const result = await api('/api/v1/drive/bulk', {
                method: 'POST',
                body: JSON.stringify({ action: action, items: items }),
            });

            const failed = Number(result.failed) || 0;
            const skipped = Number(result.skipped) || 0;
            let message = result.processed + ' item diproses';
            if (failed) message += ', ' + failed + ' gagal';
            if (skipped) message += ', ' + skipped + ' dilewati (maks 100 per aksi)';
            toast(failed || skipped ? 'warning' : 'success', message + '.');

            state.selected.clear();
            await load(true);
        } catch (error) {
            showError(error);
        }
    }

    // Context menu -----------------------------------------------------------
    let contextEl = null;

    function closeContextMenu() {
        if (contextEl) {
            contextEl.remove();
            contextEl = null;
        }
        state.contextItem = null;
    }

    function menuButton(cmd, iconName, label, options) {
        options = options || {};
        const cls = 'flex w-full items-center gap-3 rounded-lg px-3 py-2 text-left text-[13px] leading-5 transition ' +
            (options.danger
                ? 'text-rose-600 hover:bg-rose-50 dark:text-rose-400 dark:hover:bg-rose-500/10'
                : 'text-[#202124] hover:bg-[#f1f3f4] dark:text-slate-200 dark:hover:bg-slate-800');
        return '<button type="button" data-cmd="' + cmd + '" class="' + cls + '">' +
            ico(iconName || 'file', 'h-4 w-4 shrink-0 opacity-80') +
            '<span class="flex-1">' + escapeHtml(label) + '</span>' +
            (options.hint ? '<span class="text-[11px] text-slate-400">' + escapeHtml(options.hint) + '</span>' : '') +
            '</button>';
    }

    function submenu(iconName, label, content) {
        return '<div class="group relative">' +
            '<div class="flex w-full cursor-default items-center gap-3 rounded-lg px-3 py-2 text-left text-[13px] leading-5 text-[#202124] transition hover:bg-[#f1f3f4] dark:text-slate-200 dark:hover:bg-slate-800">' +
            ico(iconName, 'h-4 w-4 shrink-0 opacity-80') +
            '<span class="flex-1">' + escapeHtml(label) + '</span>' +
            '<span class="text-slate-400">›</span>' +
            '</div>' +
            '<div class="absolute left-full top-0 z-[71] hidden min-w-[215px] rounded-xl border border-slate-200 bg-white p-1.5 shadow-2xl group-hover:block dark:border-slate-700 dark:bg-slate-900">' + content + '</div>' +
            '</div>';
    }

    function divider() {
        return '<div class="my-1 h-px bg-slate-100 dark:bg-slate-800"></div>';
    }

    function menuHtml(item) {
        const inTrash = state.filters.view === 'trash';
        let html = '<div class="p-1">';

        html += menuButton('open', item.is_folder ? 'folder' : 'doc', item.is_folder ? 'Buka folder' : 'Buka', { hint: 'Enter' });
        if (!inTrash && !item.is_folder) {
            html += menuButton('download', 'download', 'Download');
        }
        if (!inTrash) {
            html += menuButton('rename', 'doc', 'Ganti nama', { hint: 'F2' });
        }

        if (!inTrash) {
            html += divider();
            const shareItems = [];
            if (!item.is_public) {
                shareItems.push(menuButton('publicize', 'share', 'Jadikan publik'));
            } else {
                shareItems.push(menuButton('unpublicize', 'link', 'Hentikan akses publik'));
            }
            shareItems.push(menuButton('copylink', 'link', item.is_public ? 'Salin link publik' : 'Jadikan publik & salin link'));
            html += submenu('share', 'Bagikan', shareItems.join(''));
        }

        if (!inTrash) {
            const manage = [];
            manage.push(menuButton('move', 'folder', 'Pindahkan ke folder'));
            manage.push(menuButton(item.is_starred ? 'unstar' : 'star', 'star', item.is_starred ? 'Hapus bintang' : 'Bintangi'));
            if (!item.is_folder) {
                manage.push(menuButton('copyaccount', 'share', 'Copy ke akun lain'));
            }
            if (item.web_view_link) {
                manage.push(menuButton('openlink', 'external', 'Buka di Drive'));
            }
            html += submenu('more', 'Atur', manage.join(''));
        }

        html += menuButton('info', 'info', item.is_folder ? 'Informasi folder' : 'Informasi file');

        html += divider();

        if (inTrash) {
            html += menuButton('restore', 'undo', 'Pulihkan');
            html += menuButton('delete', 'truncate', 'Hapus permanen', { danger: true });
        } else {
            html += menuButton('trash', 'truncate', 'Pindahkan ke sampah', { danger: true, hint: 'Delete' });
        }

        return html + '</div>';
    }

    function openContextMenu(item, x, y) {
        closeContextMenu();
        state.contextItem = item;

        contextEl = document.createElement('div');
        contextEl.className = 'drive-context-menu fixed z-[70] min-w-[240px] rounded-xl border border-slate-200 bg-white p-1.5 shadow-2xl dark:border-slate-700 dark:bg-slate-900';
        contextEl.style.left = Math.max(8, x) + 'px';
        contextEl.style.top = Math.max(8, y) + 'px';
        contextEl.innerHTML = menuHtml(item);
        document.body.appendChild(contextEl);

        const rect = contextEl.getBoundingClientRect();
        if (rect.right > window.innerWidth - 8) {
            contextEl.style.left = Math.max(8, x - rect.width) + 'px';
            contextEl.querySelectorAll('.group.relative > div:last-child').forEach(function (panel) {
                panel.style.left = 'auto';
                panel.style.right = '100%';
            });
        }
        if (rect.bottom > window.innerHeight - 8) {
            contextEl.style.top = Math.max(8, window.innerHeight - rect.height - 8) + 'px';
        }

        contextEl.addEventListener('click', function (event) {
            const button = event.target.closest('[data-cmd]');
            if (!button) return;
            event.stopPropagation();
            const cmd = button.dataset.cmd;
            const target = state.contextItem;
            closeContextMenu();
            if (target) runContextCommand(cmd, target);
        });
    }

    function runContextCommand(cmd, item) {
        switch (cmd) {
            case 'open':
                if (item.is_folder) openFolder(item.file_id); else openPreview(item);
                break;
            case 'download':
                window.location.href = downloadUrl(item, false);
                break;
            case 'rename':
                renameItem(item);
                break;
            case 'publicize':
                setPublic(item, true);
                break;
            case 'unpublicize':
                setPublic(item, false);
                break;
            case 'copylink':
                copyPublicLink(item);
                break;
            case 'move':
                moveItem(item);
                break;
            case 'star':
                runAction(item, 'star');
                break;
            case 'unstar':
                runAction(item, 'unstar');
                break;
            case 'copyaccount':
                copyItem(item);
                break;
            case 'openlink':
                if (item.web_view_link) window.open(item.web_view_link, '_blank', 'noopener');
                break;
            case 'info':
                showInfo(item);
                break;
            case 'trash':
                runAction(item, 'trash');
                break;
            case 'restore':
                runAction(item, 'untrash');
                break;
            case 'delete':
                runAction(item, 'delete');
                break;
        }
    }

    function syncUrl() {
        const params = new URLSearchParams();
        if (state.filters.view !== 'root') params.set('view', state.filters.view);
        if (state.filters.folder_id) params.set('folder_id', state.filters.folder_id);
        if (state.filters.q) params.set('q', state.filters.q);
        if (state.filters.view === 'folder' && state.origin === 'shared') params.set('from', 'shared');
        if (state.filters.account_ids.length) params.set('account_ids', state.filters.account_ids.join(','));
        const query = params.toString();
        window.history.replaceState({}, '', base + '/drive' + (query ? '?' + query : ''));
    }

    // Events -----------------------------------------------------------------
    app.querySelector('[data-drive-sync]')?.addEventListener('click', syncDrive);
    app.querySelector('[data-upload]')?.addEventListener('click', upload);
    app.querySelector('[data-new-folder]')?.addEventListener('click', newFolder);

    els.uploadInput?.addEventListener('change', function () {
        handleUpload(Array.from(els.uploadInput.files || []));
        els.uploadInput.value = '';
    });

    els.searchForm?.addEventListener('submit', function (event) {
        event.preventDefault();
        state.filters.q = (els.searchInput?.value || '').trim();
        if (state.filters.q) {
            state.filters.view = 'all';
            state.filters.folder_id = '';
        }
        state.page = 1;
        syncUrl();
        renderViews();
        load(true);
    });

    els.sort?.addEventListener('change', function () {
        state.sort = els.sort.value;
        load(true);
    });

    app.querySelector('[data-account-all]')?.addEventListener('click', function () {
        state.filters.account_ids = [];
        state.filters.folder_id = '';
        state.filters.view = state.filters.view === 'folder' ? 'root' : state.filters.view;
        state.page = 1;
        syncUrl();
        renderAccounts();
        renderQuotas();
        renderViews();
        load(true);
    });

    els.more?.addEventListener('click', function () {
        state.page++;
        load(false).then(function () {
            els.list.lastElementChild?.scrollIntoView({ block: 'nearest' });
        });
    });

    els.selectAll?.addEventListener('change', function () {
        const checked = els.selectAll.checked;
        els.list.querySelectorAll('[data-item]').forEach(function (row) {
            const box = row.querySelector('[data-select]');
            if (!box) return;
            box.checked = checked;
            if (checked) state.selected.add(row.dataset.key); else state.selected.delete(row.dataset.key);
        });
        paintSelection();
    });

    app.querySelectorAll('[data-bulk-action]').forEach(function (button) {
        button.addEventListener('click', function () {
            bulkAction(button.dataset.bulkAction);
        });
    });

    app.querySelector('[data-bulk-clear]')?.addEventListener('click', function () {
        state.selected.clear();
        paintSelection();
    });

    els.preview?.addEventListener('click', function (event) {
        if (event.target === els.preview) closePreview();
    });
    app.querySelector('[data-preview-close]')?.addEventListener('click', closePreview);

    app.querySelectorAll('[data-preview-action]').forEach(function (button) {
        button.addEventListener('click', function () {
            const item = state.preview;
            if (!item) return;

            switch (button.dataset.previewAction) {
                case 'star':
                    runAction(item, item.is_starred ? 'unstar' : 'star');
                    break;
                case 'rename':
                    renameItem(item);
                    break;
                case 'move':
                    moveItem(item);
                    break;
                case 'share':
                    setPublic(item, !item.is_public);
                    break;
                case 'copylink':
                    copyPublicLink(item);
                    break;
                case 'copy':
                    copyItem(item);
                    break;
                case 'trash':
                    if (state.filters.view === 'trash') runAction(item, 'delete'); else runAction(item, 'trash');
                    break;
            }
        });
    });

    document.addEventListener('click', function (event) {
        if (contextEl && !contextEl.contains(event.target)) closeContextMenu();
    });
    window.addEventListener('scroll', closeContextMenu, true);
    window.addEventListener('resize', closeContextMenu);

    document.addEventListener('keydown', function (event) {
        if (event.key === 'Escape') {
            if (contextEl) {
                closeContextMenu();
                return;
            }
            if (state.preview) closePreview();
        }
        if (event.key === 'F2' && state.selected.size === 1 && !state.preview) {
            const key = Array.from(state.selected)[0];
            const item = findItemByKey(key);
            if (item) {
                event.preventDefault();
                renameItem(item);
            }
        }
        if (event.key === 'Delete' && state.selected.size > 0 && !state.preview) {
            const items = Array.from(state.selected).map(findItemByKey).filter(Boolean);
            items.forEach(function (item) {
                runAction(item, state.filters.view === 'trash' ? 'delete' : 'trash');
            });
        }
    });

    // Boot -------------------------------------------------------------------
    renderAccounts();
    renderQuotas();
    renderViews();
    load(true);
})();
