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
php -S 127.0.0.1:8123 -t public public/index.php
```

Buka `http://127.0.0.1:8123`.

## Uji

```powershell
powershell -ExecutionPolicy Bypass -File tests\smoke.ps1      # Fase 1
powershell -ExecutionPolicy Bypass -File tests\phase2.ps1     # Fase 2 (tanpa kredensial Google)
php tests\phase2.php                                          # kriptografi + state OAuth
powershell -ExecutionPolicy Bypass -File tests\phase3.ps1     # Fase 3 (inbox, sync, label)
php tests\phase3.php                                          # MIME, sanitizer, cache, ownership
```

## Google OAuth (Fase 2)

1. Google Cloud Console → buat project → aktifkan **Gmail API**.
2. OAuth consent screen → External → tambahkan scope `mail.google.com`, `gmail.modify`, `gmail.send`, `openid`, `email`, `profile` → tambahkan test user.
3. Credentials → OAuth client ID → **Web application**.
4. Authorized redirect URI: `http://127.0.0.1:8123/oauth/google/callback` (samakan dengan `GOOGLE_REDIRECT_URI`).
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
```

Sync pertama mengambil maksimum 500 pesan terbaru (90 hari) lalu memakai History API secara incremental. Lock `GET_LOCK` per akun mencegah proses tumpang tindih; error kuota/`invalid_grant` dicatat tanpa menghapus data akun.

## Fase Berikutnya

Fase 4 — notifikasi email baru, Web Push/PWA, dan penyempurnaan pencarian Gmail lanjutan. Sinkronisasi dan pencarian dasar sudah tersedia pada Fase 3.
