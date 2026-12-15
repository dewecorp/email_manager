# EMAIL MANAGER — Alur Autentikasi & OAuth

## 1. Login Aplikasi (terpisah dari Google)

```
GET /login  -> form
POST /api/v1/auth/login { email, password, csrf }
  1. RateLimiter: 5 gagal / 15 menit per (IP, email) -> 429
  2. SELECT user by email; password_verify(bcrypt / PASSWORD_DEFAULT)
  3. Gagal -> audit_logs(login_failed) + pesan generik
  4. Sukses -> session_regenerate_id(true)
     - buat row user_sessions (sha256 session id, ip, ua, expires)
     - simpan CSRF token baru
     - audit_logs(login)
  5. Redirect /dashboard
```

- Idle timeout 120 menit (sliding, diperbarui maks 1x/menit), absolut 14 hari.
- Logout: hapus sesi DB + cookie. Logout semua perangkat: `revoked_at` semua row user.
- Middleware Auth menolak sesi yang `revoked_at IS NOT NULL` atau `expires_at < NOW()`.

## 2. Menambah Akun Google (OAuth 2.0 + PKCE)

```
[UI] POST /api/v1/accounts/oauth/start
  1. Buat state acak 32 byte -> simpan sha256(state) di oauth_states
     + code_verifier acak 64 byte (S256), dienkripsi APP_KEY, expires 10 menit
  2. Bangun URL:
     https://accounts.google.com/o/oauth2/v2/auth
       client_id=<WEB_CLIENT_ID>
       redirect_uri=<APP_URL>/oauth/google/callback
       response_type=code
       scope=openid email profile
             https://mail.google.com/
             https://www.googleapis.com/auth/gmail.modify
             https://www.googleapis.com/auth/gmail.send
             https://www.googleapis.com/auth/drive
       access_type=offline
       prompt=consent            (hanya saat menambah akun baru)
       include_granted_scopes=true
       code_challenge=<S256>
       code_challenge_method=S256
       state=<state>
  3. Return { auth_url } -> browser redirect

[Google] user pilih/izin akun

GET /oauth/google/callback?code=&state=
  1. state lookup by sha256; tolak jika tidak ada / consumed / expired
  2. tandai consumed_at (sekali pakai) SEBELUM tukar code
  3. POST token endpoint (server-side, client_secret tidak pernah ke browser):
     code, client_id, client_secret, redirect_uri, code_verifier, grant_type=authorization_code
  4. Validasi id_token (aud, iss, exp) -> ambil sub, email, name, picture
     (fallback: userinfo endpoint dengan access token)
  5. Cek duplikat (user_id, sub):
     - sudah ada   -> perbarui token + status connected (reconnect), pesan "akun sudah terdaftar"
     - belum ada   -> INSERT google_accounts + oauth_credentials (token terenkripsi AES-256-GCM)
  6. Simpan refresh_token hanya jika Google mengirimkannya.
     Jika tidak ada dan akun baru -> status needs_reauth + pesan:
     "Google tidak mengirim refresh token. Cabut akses aplikasi di
      myaccount.google.com/permissions lalu hubungkan ulang."
  7. audit_logs(account_added / account_reconnected)
  8. Redirect /accounts?added=<id>
```

Aturan yang dipegang:
- Tidak pernah meminta password/OTP/cookie Google.
- Tidak menyimpan access token di frontend, log, atau respons API.
- `prompt=consent` hanya untuk penambahan akun, agar refresh token diterbitkan; reconnect memakai `prompt=consent` juga bila refresh token hilang.
- Scope minimal yang dibutuhkan; `mail.google.com` (hapus permanen), `gmail.modify`, `gmail.send`, `drive` (Drive manager).

## 3. Siklus Hidup Token Saat Runtime

```
TokenService::getValidAccessToken(accountId):
  credential = SELECT ... FOR UPDATE
  if access_token_enc && access_expires_at > now + 120s:
      return decrypt(access_token_enc)
  lock = GET_LOCK('tok:<accountId>', 5)
  if !lock: tunggu/retry sekali, lalu error sementara
  re-read credential (mungkin sudah di-refresh proses lain)
  if masih perlu refresh:
      refresh_token = decrypt(refresh_token_enc)
      POST https://oauth2.googleapis.com/token
           grant_type=refresh_token, client_id, client_secret, refresh_token
      on 200:
          encrypt(access_token) + update access_expires_at, last_refreshed_at,
          scope, refresh_fail_count=0, connection_status='connected'
      on 400 invalid_grant / 401:
          connection_status='needs_reauth'
          refresh_fail_count++, last_error=pesan
          audit_logs(token_refresh_failed)
          JANGAN hapus akun / token lama
      on 429/5xx:
          exponential backoff, error sementara, sync dijadwalkan ulang
  RELEASE_LOCK
```

- Access token tidak pernah ditampilkan; status di UI hanya metadata (`expires_in`, `last_refreshed_at`, `has_refresh_token`).
- Refresh berhasil → akun tetap `connected`; user tidak diminta login ulang.

## 4. Reconnect & Disconnect

- Reconnect: alur OAuth sama dengan `intent=reconnect`, `target_account_id` di `oauth_states`; callback memperbarui token akun yang sama (tidak membuat duplikat).
- Disconnect (opsional cabut akses):
  1. POST `https://oauth2.googleapis.com/revoke?token=<refresh_token>` (server-side)
  2. Hapus row `oauth_credentials`, set `connection_status='needs_reauth'`, `last_history_id=NULL`
  3. Akun + cache tetap ada; user bisa Reconnect kapan saja.
- Hapus akun: konfirmasi SweetAlert2 → jika `revoke=1` cabut token dulu → hapus akun (cascade kredensial, cache, settings, riwayat sync).

## 5. Status yang Ditampilkan (Authentication Manager)

| Kolom | Sumber |
|---|---|
| Akun terhubung | `google_accounts.email` |
| Status token | access token valid / expired / tidak ada (tanpa nilai token) |
| Autentikasi terakhir | `last_authenticated_at` |
| Status refresh token | ada/tidak ada, `refresh_expires_at`, `refresh_fail_count` |
| Sinkronisasi terakhir | `last_sync_at`, status `sync_history` terakhir |
| Pesan error | `last_error` (disanitasi, tanpa token) |
| Aksi | Reconnect, Disconnect, Sync now |

## 6. Backup Kredensial

- Kredensial di backup **tetap ciphertext**, dienkripsi ulang dengan kunci turunan password backup (Argon2id), tidak pernah plaintext.
- Setelah restore, ciphertext didekripsi lalu dienkripsi ulang dengan `APP_KEY` perangkat tujuan (kunci berbeda antar instalasi).
- Jika Google menolak refresh token (device/IP berubah, token dicabut, password Google diganti) → `needs_reauth`, tombol Reconnect muncul. Data akun tidak dihapus.

## 7. Konfigurasi Google Cloud Console (ringkas)

1. Buat project → aktifkan **Gmail API**.
2. OAuth consent screen: External (atau Internal untuk Workspace), tambahkan scope di atas, tambahkan test user selama mode Testing.
3. Credentials → OAuth client ID → **Web application**.
   - Authorized redirect URI: `https://<domain>/oauth/google/callback`
   - Untuk desktop lokal: gunakan redirect web yang sama (`http://localhost/email_manager/oauth/google/callback`) tanpa port, lalu selesaikan flow di browser sistem dan teruskan code ke aplikasi.
4. Salin Client ID/Secret/Redirect URI ke **Pengaturan → Integrasi Google OAuth** di dashboard. Panduan langkah demi langkah dengan tautan Google Cloud Console tersedia di halaman itu.
   - Nilai disimpan di `storage/config/google_oauth.json`; secret dienkripsi AES-256-GCM dengan `APP_KEY`.
   - `.env` (`GOOGLE_CLIENT_ID`, `GOOGLE_CLIENT_SECRET`, `GOOGLE_REDIRECT_URI`) tetap dipakai sebagai fallback bila belum diisi dari dashboard.
   - Tombol **Hapus dari Dashboard** mengembalikan aplikasi ke nilai `.env`.
5. Untuk produksi publik: ajukan verifikasi Google (restricted scopes) + privacy policy + demo video.

## 8. Skenario Uji Wajib

1. Tambah 3 akun berbeda → semua muncul, token terenkripsi.
2. Tambah akun yang sama → ditolak sebagai duplikat (tidak ada row baru).
3. Access token kedaluwarsa → refresh otomatis, inbox tetap terbuka tanpa login.
4. Refresh token dicabut di Google → status `needs_reauth`, tombol Reconnect, data tetap.
5. Reconnect akun yang sama → tidak membuat duplikat, status `connected`.
6. Backup (dengan & tanpa kredensial) → restore di DB kosong → akun kembali; token valid langsung jalan, token invalid menampilkan Reconnect.
7. State OAuth dipakai dua kali / kedaluwarsa → ditolak.
8. User A tidak bisa membaca akun/inbox user B (403/404).
9. Login brute force → 429 setelah 5 percobaan.
10. Logout semua perangkat → sesi lain langsung invalid.
