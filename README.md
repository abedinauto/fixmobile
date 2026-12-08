# Fix Mobile V2 — login baru

Branch `v2-login` dimulakan kosong (tanpa kod lama). Ia mengandungi laporan audit
dalam `docs/` dan login baru yang ditulis semula dari awal.

> Laporan `V170-audit-findings.md` belum diterima. Kod ini berdasarkan dokumen V1.65
> dan perlu disemak semula terhadap V1.70.

## Kunci keselamatan
- Tiada deployment production. Jangan sambung ke DB production atau guna kredential sebenar.
- Aplikasi enggan berjalan kecuali `DB_NAME` sama tepat dengan `DB_ALLOWED_NAME` (dan `dbname` dalam DSN).
- Webroot mesti folder `public/` sahaja.

## Stack
PHP 8.1+ (diuji pada 8.3; sasaran 8.4), PDO MySQL/MariaDB, tiada framework atau pakej luar.

## Ciri keselamatan login
- Kata laluan Argon2id (`password_hash`), rehash automatik, had 1024 bait.
- Mesej ralat generik dan semakan hash palsu supaya kewujudan akaun tidak terdedah.
- Had cubaan: 5 gagal per nama pengguna / 15 minit, 20 per IP (blok `429`).
- Token CSRF pada semua POST, `hash_equals`.
- Sesi: cookie `HttpOnly`, `Secure`, `SameSite=Strict`, strict mode, ID baru selepas login,
  tamat masa terbiar (30 min) dan mutlak (8 jam), `session_version` untuk paksa log keluar.
- Header: CSP ketat, `X-Frame-Options: DENY`, `nosniff`, `no-referrer`, HSTS bila HTTPS, `no-store`.
- Prepared statements sahaja, `ATTR_EMULATE_PREPARES=false`. Output di-escape.
- Tiada akaun lalai. Cipta pengguna dengan `php bin/create-user.php <nama> [role]`.

## Persediaan (DB ujian sahaja)
1. Salin `.env.example` ke `.env`, isi kredential DB ujian (`fixmobil_ai_test`).
2. Jalankan `migrations/001_auth.sql` pada DB ujian.
3. `php bin/create-user.php admin admin`
4. Halakan webroot ujian ke `public/`.

## Ujian
```
php tests/run.php
```
