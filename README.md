# Fix Mobile V2 — login baru dan modul Repair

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

## Modul Repair
- Tiket: pelanggan, peranti, Serial/IMEI, masalah, anggaran dan deposit (disimpan dalam sen).
- Nombor tiket automatik (`R26-000001`).
- Status: Diterima → Diagnosis → Tunggu alat ganti / Sedang dibaiki → Siap → Sudah diambil, atau Dibatalkan
  (perlu sebab). Peralihan lain ditolak; status muktamad tidak boleh diubah.
- Sejarah status penuh (siapa, bila, nota). Kemas kini bersyarat elak perubahan serentak.
- Skop cawangan: staf hanya nampak dan ubah tiket cawangan sendiri; admin nampak semua.
  Tiket di luar skop dipaparkan sebagai 404 (elak IDOR). Staf tanpa cawangan tidak nampak apa-apa.
- Carian (tiket, nama, telefon, IMEI) dan tapis status.

## Persediaan (DB ujian sahaja)
1. Salin `.env.example` ke `.env`, isi kredential DB ujian (`fixmobil_ai_test`).
2. Jalankan `migrations/001_auth.sql` dan `migrations/002_repairs.sql` pada DB ujian.
3. Tambah cawangan: `INSERT INTO branches (name) VALUES ('Cawangan 1');`
4. `php bin/create-user.php admin admin` (staf: tetapkan `users.branch_id`)
5. Halakan webroot ujian ke `public/`.

## Ujian
```
php tests/run.php
# Jalankan tempatan (DB ujian dalam .env):
php -S 127.0.0.1:8000 -t public public/index.php
```
