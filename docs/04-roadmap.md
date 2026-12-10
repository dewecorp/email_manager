# EMAIL MANAGER — Rencana Implementasi Bertahap

Setiap fase berakhir dengan pengujian manual + checklist. Tidak lanjut sebelum fase sebelumnya lulus.

## Fase 0 — Fondasi (½ hari)
- Composer init, autoload PSR-4, `.env.example`, `.gitignore`.
- Front controller, router, container, error handler, logger.
- Migrasi SQL + `bin/migrate.php` + seed.
- Layout UI (Tailwind build), komponen: sidebar, card, tabel, modal, toast SweetAlert2.
- **Lulus bila**: `php bin/migrate.php` membuat semua tabel; halaman login tampil.

## Fase 1 — Auth Aplikasi & Dashboard Kerangka (1 hari)
- users seed (owner), login/logout, sesi DB, CSRF, rate limit, audit log.
- Dashboard kosong (statistik 0), halaman Pengaturan dasar, tema terang/gelap.
- **Lulus bila**: login benar/salah, brute force 429, logout semua perangkat, CSRF ditolak.

## Fase 2 — Google OAuth & Manajemen Akun (1–2 hari)
- `OAuthFlowService`, `TokenService`, `CredentialCipher`.
- Tambah akun, callback, duplikat, reconnect, disconnect, hapus akun.
- CRUD kategori, nickname, urutan, default, aktif/nonaktif.
- Authentication Manager (status token tanpa nilai token).
- **Lulus bila**: skenario uji #1–#5, #7 di `03-auth-oauth.md` lulus.

## Fase 3 — Gmail Inbox & Aksi Email (2–3 hari)
- `MessageService`: list (folder, akun terpilih, pagination), detail live, modify (read/star/label/folder), trash/untrash, archive.
- Attachment list + stream download.
- Compose/reply/reply-all/forward/send + draft + upload lampiran.
- Unified Inbox UI (sidebar akun+folder, penanda akun, filter).
- **Lulus bila**: baca/balas/kirim/lampiran/arsip/hapus benar-benar mengubah akun Gmail asli.

## Fase 4 — Sinkronisasi, Pencarian, Notifikasi (1–2 hari)
- History API incremental, fallback full terbatas, worker cron, lock, backoff, riwayat sync.
- Search via Gmail API (`q` builder) + filter UI, hasil berlabel akun.
- Notifikasi email baru (in-app + Web Push/PWA bila diizinkan).
- **Lulus bila**: sync incremental tidak full ulang; quota error tertangani; hasil search akurat.

## Fase 5 — Backup & Restore (1–2 hari)
- `BackupCipher` (Argon2id + AES-256-GCM), format `.emgm.zip`.
- Backup dengan/tanpa kredensial, riwayat, unduh.
- Restore preview → pilih akun → apply → cek token per akun.
- Uji: hapus DB → restore → akun kembali.
- **Lulus bila**: skenario uji #6 lulus; tidak ada token plaintext di file.

## Fase 6 — PWA & Desktop Windows (2 hari)
- Manifest, service worker, install prompt, offline shell.
- Tauri 2: sidecar PHP, spawn/stop, DPAPI untuk `APP_KEY`, notifikasi, autostart opsional, build `.msi`/`.exe`.
- **Lulus bila**: installer desktop jalan di Windows bersih, OAuth loopback berfungsi, backup/restore dari desktop berhasil.

## Fase 7 — Hardening & Dokumentasi (1 hari)
- Uji isolasi antar user, header keamanan, audit log, retensi cache.
- Dokumentasi: instalasi web, Google Cloud Console, backup/restore, deployment, build desktop.
- Checklist akhir seluruh fitur (tidak ada tombol mati, tidak ada data dummy).

## Estimasi total
±10–13 hari kerja efektif, tergantung verifikasi Google dan kompleksitas UI. Fase 2 dan 5 adalah risiko tertinggi.
