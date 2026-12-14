# Cloudflare Turnstile CAPTCHA (OTP Guard)

Verifikasi CAPTCHA wajib sebelum OTP dikirim. Token **selalu** divalidasi ulang
di backend lewat Cloudflare Siteverify; status dari frontend tidak dipercaya.

## Alur

1. Pengguna mengisi email/nomor telepon.
2. Widget Turnstile (mode Managed, `appearance: always`) selesai → token di memori.
3. Tombol "Kirim Kode OTP" baru aktif setelah token ada.
4. Backend menerima `captcha_token` + identifier, validasi input, lalu memanggil
   `POST https://challenges.cloudflare.com/turnstile/v0/siteverify`.
5. OTP hanya dikirim bila `success = true`, hostname cocok, action cocok, dan
   token belum pernah dipakai (anti replay).
6. Token di-reset di widget setiap kali dipakai, karena token Turnstile sekali pakai.

## Environment

Backend (`.env`):

```env
TURNSTILE_ENABLED=true            # false = CAPTCHA dilewati (local/CI)
TURNSTILE_TEST_MODE=true          # lokal/CI: pakai kunci uji resmi Cloudflare
TURNSTILE_SECRET_KEY=0x4AAA...    # SECRET produksi, jangan pernah ke browser
TURNSTILE_SITE_KEY=0x4BBB...      # site key produksi
TURNSTILE_HOSTNAMES=domainkamu.com,www.domainkamu.com   # opsional; kosong = app.url + host request
TURNSTILE_TIMEOUT=5               # detik, timeout request siteverify
TURNSTILE_REPLAY_TTL=600          # detik, cache penanda token terpakai
```

### Mode uji resmi Cloudflare

Sitekey produksi hanya bisa dipakai pada domain yang terdaftar di dashboard
Turnstile. Karena itu di local/CI pakai kunci uji resmi:

| Kunci | Nilai |
| --- | --- |
| Sitekey (always pass) | `1x00000000000000000000AA` |
| Secret (always pass) | `1x0000000000000000000000000000000AA` |

`TURNSTILE_TEST_MODE=true` membuat backend memakai pasangan kunci di atas dan
melewati cek hostname/action (Cloudflare mengembalikan `hostname: example.com`
untuk kunci uji). Nilai ini **diabaikan otomatis saat `APP_ENV=production`**.
Uji alternatif: `2x00000000000000000000AB` (selalu gagal) dan
`3x00000000000000000000FF` (memaksa challenge interaktif).

### Checklist production

1. `TURNSTILE_TEST_MODE=false`
2. Daftarkan domain di dashboard Cloudflare → Turnstile → widget → *Hostname
   Management* (termasuk `www`). Tanpa ini widget akan error `1102xx`.
3. Isi `TURNSTILE_HOSTNAMES` dengan domain final (opsional tapi disarankan).
4. `TURNSTILE_SITE_KEY`/`TURNSTILE_SECRET_KEY` produksi, lalu `php artisan config:cache`.
5. Site key frontend diambil dari `GET /auth/captcha-config`; `VITE_TURNSTILE_SITE_KEY`
   hanya perlu diisi bila frontend di-host terpisah dari backend (tanpa proxy).

Frontend (Vite), opsional:

```env
VITE_TURNSTILE_SITE_KEY="${TURNSTILE_SITE_KEY}"
```

Normalnya site key tidak perlu di env frontend: frontend membaca
`GET /api/v1/identity/auth/captcha-config` (`enabled`, `site_key`, `test_mode`,
`actions`) sehingga backend menjadi satu-satunya sumber kebenaran. Endpoint ini
hanya mengembalikan kunci publik.

## Endpoint yang dilindungi

| Method | Endpoint | Action |
| --- | --- | --- |
| POST | `/auth/password-login` | `otp_request` |
| POST | `/auth/register-with-otp` | `otp_request` |
| POST | `/auth/forgot-password` | `otp_request` |
| POST | `/auth/send-password-reset-code` | `otp_request` |
| POST | `/auth/password-login/resend` | (token wajib, action opsional) |
| POST | `/auth/firebase-login/resend` | (token wajib, action opsional) |
| POST | `/auth/resend-registration-otp` | (token wajib, action opsional) |
| POST | `/auth/verify-email-code` | (token wajib) |
| POST | `/auth/reset-password-with-code` | (token wajib) |
| POST | `/auth/change-password` | `password_change` |

### Pengecualian: login admin

Login panel admin **tanpa CAPTCHA dan tanpa OTP** (permintaan produk):

- Backend: `TURNSTILE_SKIP_ADMIN=true` membuat `/auth/password-login` dengan
  `role=admin` tidak menambahkan aturan CAPTCHA, dan `LoginUserUseCase`
  langsung menerbitkan token tanpa challenge OTP.
- Klaim `role=admin` tidak membuka bypass untuk akun non-admin: role tetap
  divalidasi (`Akun ini tidak memiliki akses admin.`).
- Frontend: halaman login portal admin tidak merender widget CAPTCHA dan
  tombol "Masuk ke Admin" aktif tanpa verifikasi.
- Set `TURNSTILE_SKIP_ADMIN=false` bila admin tetap wajib CAPTCHA; OTP admin
  tetap dilewati oleh `LoginUserUseCase` (perilaku lama, di luar CAPTCHA).

`/auth/firebase-login` (permintaan pertama) tidak memakai CAPTCHA karena sudah
membutuhkan Firebase ID token yang diverifikasi server.
`/auth/send-verification-code` (user sudah login) hanya dibatasi `throttle`.

## Proteksi berlapis

- Rate limit route: `throttle:otp-request` menghitung per IP (10/menit),
  per identifier email/phone/challenge (4/menit), dan per user (6/menit).
- `CaptchaRule` menolak setelah 10 kegagalan verifikasi per IP per menit.
- Token sekali pakai: cache `auth.captcha.used.<sha256(token)>` (TTL 600s).
- `EmailVerificationEngine`: OTP berlaku 10 menit, maksimal 5 percobaan.
- `OtpSecurityEngine`: TTL 5 menit, 5 percobaan, cooldown resend 60 detik.
- Secret key, token CAPTCHA, dan kode OTP tidak pernah ditulis ke log/response.

## Pengujian

```bash
php artisan test tests/Feature/Auth/TurnstileCaptchaTest.php
npx vitest run resources/react/src/shared/components/ui/CloudflareTurnstile.test.jsx
```

Untuk development, Cloudflare menyediakan site key & secret key uji:
<https://developers.cloudflare.com/turnstile/troubleshooting/testing/>

## Catatan

- Turnstile menentukan perlu/tidaknya interaksi berdasarkan risk score, jadi
  puzzle tidak selalu muncul.
- Bila `TURNSTILE_ENABLED=true` tetapi `TURNSTILE_SECRET_KEY` kosong, semua
  permintaan OTP ditolak dengan pesan ramah (fail-closed).
