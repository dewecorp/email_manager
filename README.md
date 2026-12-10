# EMAIL MANAGER

Aplikasi pengelolaan banyak akun Gmail dalam satu dashboard (web + desktop Windows).

Status: **Fase 3 selesai** — fondasi, autentikasi aplikasi, Google OAuth 2.0 + PKCE, enkripsi token AES-256-GCM, manajemen akun, Unified Inbox, baca/balas/kirim email, lampiran, label Gmail, dan sinkronisasi incremental Gmail History API.

> Fase 3 memerlukan `GOOGLE_CLIENT_ID`, `GOOGLE_CLIENT_SECRET`, dan `GOOGLE_REDIRECT_URI` yang valid di `.env`. Tanpa itu, halaman akun menampilkan peringatan konfigurasi dan tombol tambah akun dinonaktifkan, sehingga inbox belum dapat diuji terhadap Gmail asli.

## Dokumentasi

| Dokumen | Isi |
|---|---|
| `docs/01-arsitektur.md` | Arsitektur, stack, modul, kontrak API, desktop Tauri |
| `docs/02-database.md` | Skema database lengkap (14 tabel) |
| `docs/03-auth-oauth.md` | Alur OAuth 2.0 + PKCE, lifecycle token, reconnect, backup kredensial |
| `docs/04-roadmap.md` | Rencana 7 fase + kriteria lulus |
| `docs/05-instalasi.md` | Instalasi, perintah, deployment, smoke test |

## Mulai Cepat

```bash
composer install
npm install && npm run build
copy .env.example .env   # isi APP_KEY, DB_*, ADMIN_*
php bin/migrate.php
php bin/seed.php
```

Buka `http://localhost/email_manager` (subfolder Laragon, tanpa port).

## Uji

```powershell
powershell -ExecutionPolicy Bypass -File tests\smoke.ps1      # Fase 1
powershell -ExecutionPolicy Bypass -File tests\phase2.ps1     # Fase 2 (tanpa kredensial Google)
php tests\phase2.php                                          # kriptografi + state OAuth
powershell -ExecutionPolicy Bypass -File tests\phase3.ps1     # Fase 3 (inbox, sync, label)
php tests\phase3.php                                          # MIME, sanitizer, cache, ownership
php tests\phase7.php                                          # Drive mapper, cache, filter, breadcrumb
```

## Google OAuth (Fase 2)

1. Google Cloud Console → buat project → aktifkan **Gmail API**.
2. OAuth consent screen → External → tambahkan scope `mail.google.com`, `gmail.modify`, `gmail.send`, `https://www.googleapis.com/auth/drive`, `openid`, `email`, `profile` → tambahkan test user.
3. Credentials → OAuth client ID → **Web application**.
4. Authorized redirect URI: `http://localhost/email_manager/oauth/google/callback` (samakan dengan `GOOGLE_REDIRECT_URI`).
5. Isi `GOOGLE_CLIENT_ID`, `GOOGLE_CLIENT_SECRET`, `GOOGLE_REDIRECT_URI` di `.env`.
6. Buka `/accounts` → **Tambah Akun Google**.

Detail alur, aturan token, dan skenario uji ada di `docs/03-auth-oauth.md`.

## Implementasi Fase 2

| Bagian | Lokasi |
|---|---|
| Enkripsi AES-256-GCM | `app/Security/CredentialCipher.php` |
| State + PKCE | `app/Services/OAuth/StateStore.php`, `GoogleOAuthService.php` |
| Refresh token otomatis + lock | `app/Services/OAuth/TokenService.php` |
| Manajemen akun/kategori | `app/Services/AccountService.php`, `CategoryService.php` |
| Halaman akun | `resources/views/accounts/index.php` |
| Authentication Manager | `resources/views/accounts/auth-manager.php` |
| API | `routes/api.php` |

Aturan yang diterapkan: access/refresh token tidak pernah dikirim ke browser, refresh token terenkripsi dengan AAD `account|user|key_version`, refresh otomatis dilakukan server-side dengan lock per akun, `invalid_grant` menandai `needs_reauth` tanpa menghapus data, dan reconnect tidak membuat duplikat akun.

## Implementasi Fase 3

| Bagian | Lokasi |
|---|---|
| Parsing pesan Gmail (metadata/detail, MIME, CID) | `app/Services/Gmail/GmailMessageMapper.php` |
| Cache metadata + pencarian + hitungan folder | `app/Services/Gmail/MessageCache.php` |
| Baca/aksi/kirim/lampiran live ke Gmail | `app/Services/Gmail/MessageService.php` |
| Label Gmail (list/create/patch/delete) | `app/Services/Gmail/LabelService.php` |
| Sinkronisasi History API + worker | `app/Services/Gmail/SyncService.php`, `bin/worker.php` |
| Penyusun MIME RFC 2822 + lampiran | `app/Services/Gmail/MimeBuilder.php` |
| Sanitizer HTML email + blokir gambar remote | `app/Security/HtmlSanitizer.php` |
| Unified Inbox + pencarian | `resources/views/inbox/index.php`, `public/assets/js/inbox.js` |
| Halaman sinkronisasi + riwayat | `resources/views/sync/index.php`, `public/assets/js/sync.js` |
| API pesan/label/sync | `routes/api.php`, `app/Controllers/MessageController.php`, `LabelController.php`, `SyncController.php` |

Aturan yang diterapkan: cache hanya menyimpan metadata + snippet, isi penuh dan lampiran selalu diambil live dari Gmail; HTML email disanitasi dengan blokir gambar eksternal default (gambar inline CID diproksikan lewat endpoint lampiran); lampiran dibatasi 20 MB/file dan 25 MB total dengan validasi server; setiap aksi dan pengiriman email memakai ownership check per akun + CSRF.

### Worker sinkronisasi

Jalankan periodik lewat cron/Task Scheduler:

```bash
php bin/worker.php --limit=20        # sinkron akun yang jatuh tempo
php bin/worker.php --account=5       # paksa satu akun
php bin/drive-sync.php               # sinkron semua akun Google Drive
php bin/drive-sync.php --account=5   # paksa satu akun Drive
php bin/drive-sync.php --full        # full sync, abaikan page token
```

Sync pertama mengambil maksimum 500 pesan terbaru (90 hari) lalu memakai History API secara incremental. Lock `GET_LOCK` per akun mencegah proses tumpang tindih; error kuota/`invalid_grant` dicatat tanpa menghapus data akun.

## Google Drive Manager

Halaman `/drive` mengelola banyak Google Drive dalam satu tampilan. Yang disimpan hanya metadata + link; isi file tetap di Google Drive.

| Bagian | Lokasi |
|---|---|
| Cache metadata file/folder | `database/migrations/006_drive_manager.sql`, `008_drive_public_status.sql`, `009_drive_folder_sync.sql`, `app/Services/Drive/DriveCache.php` |
| Mapping Drive → cache | `app/Services/Drive/DriveFileMapper.php` |
| Full + delta sync (`changes.list`) | `app/Services/Drive/DriveSyncService.php`, `bin/drive-sync.php` |
| Browse, upload, download, rename, move, share, copy antar akun | `app/Services/Drive/DriveService.php` |
| Halaman Drive + UI | `resources/views/drive/index.php`, `public/assets/js/drive.js` |
| API | `routes/api.php`, `app/Controllers/DriveController.php` |

Fitur: tampilan per akun dan semua akun, folder breadcrumb, pencarian cache, filter Dibagikan/Berbintang/Terbaru/Sampah, upload (maks 50 MB/file), download streaming, pratinjau gambar/PDF/Docs/Sheet/Slides, link publik, rename, move, copy antar akun, hapus ke Sampah, pulihkan, hapus permanen, aksi massal maks 100 item, dan kuota per akun.

Interaksi ala Google Drive: klik dua kali untuk membuka folder atau pratinjau file, klik kanan untuk menu konteks (buka, ganti nama, bagikan, salin link, pindahkan, bintangi, copy ke akun lain, buka di Drive, info, sampah), tombol salin link per baris, serta badge **Publik** pada item yang bisa diakses siapa pun lewat link. Status publik disimpan di `drive_files.is_public`/`public_role` dan bisa diubah/dihentikan langsung dari menu.

Pratinjau: gambar, video, audio, PDF, teks/JSON/CSV, dan Google Docs/Sheets/Slides tampil langsung di modal. File Office (docx/xlsx/pptx) dan tipe lain memakai iframe Google Drive preview. Media diambil lewat endpoint `/preview` (tanpa `Content-Disposition`), di-`fetch` lalu diubah jadi `blob:` URL, jadi tidak ditangkap download manager (IDM). Tombol **Download** tetap memakai `/download` dengan `Content-Disposition: attachment`.

Isi folder yang dibagikan orang lain tidak ikut pada listing global, jadi folder di-hydrate langsung dari Drive saat dibuka (`drive_folder_sync`, cache 5 menit).

Scope `https://www.googleapis.com/auth/drive` adalah restricted scope. Setelah menambah scope, buka `/auth-manager` → **Reconnect** tiap akun → setujui akses Drive. Tanpa reconnect, halaman Drive menampilkan tombol Reconnect dan API mengembalikan `needs_reauth`.

## Fase Berikutnya

Fase 4 — notifikasi email baru, Web Push/PWA, dan penyempurnaan pencarian Gmail lanjutan. Sinkronisasi dan pencarian dasar sudah tersedia pada Fase 3.
