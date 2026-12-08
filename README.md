# Fix Mobile V2 — login, kebenaran, Repair, stok alat ganti, bayaran

Branch `v2-login` dimulakan kosong (tanpa kod lama). Ia mengandungi laporan audit
dalam `docs/` dan login baru yang ditulis semula dari awal.

Ikut turutan dalam `docs/V170-audit-findings.md`: (1) login dan kebenaran pengguna,
(2) Repair bersama stok alat ganti dan bayaran. Kod lama hanya dijadikan rujukan, tidak disalin.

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

## Kebenaran (setiap tindakan disemak)
Disemak di laluan dan sekali lagi dalam servis. Peranan tidak dikenali tiada kebenaran langsung.

| Tindakan | staff | manager | admin |
|---|---|---|---|
| Lihat / cipta tiket, ubah status, alat ganti pada tiket, caj upah | ya | ya | ya |
| Terima bayaran | ya | ya | ya |
| Batal tiket, refund | - | ya | ya |
| Lihat stok | ya | ya | ya |
| Tambah alat ganti, laras stok | - | ya | ya |
| Semua cawangan | - | - | ya |

## Modul Repair
- Tiket: pelanggan, peranti, Serial/IMEI, masalah, anggaran dan deposit (disimpan dalam sen).
- Nombor tiket automatik (`R26-000001`).
- Status: Diterima → Diagnosis → Tunggu alat ganti / Sedang dibaiki → Siap → Sudah diambil, atau Dibatalkan
  (perlu sebab). Peralihan lain ditolak; status muktamad tidak boleh diubah.
- Sejarah status penuh (siapa, bila, nota). Kemas kini bersyarat elak perubahan serentak.
- Skop cawangan: staf hanya nampak dan ubah tiket cawangan sendiri; admin nampak semua.
  Tiket di luar skop dipaparkan sebagai 404 (elak IDOR). Staf tanpa cawangan tidak nampak apa-apa.
- Carian (tiket, nama, telefon, IMEI) dan tapis status.
- Alat ganti dari stok cawangan yang sama; stok ditolak secara atomik (tidak boleh negatif),
  dipulangkan bila dibuang atau tiket dibatalkan. Setiap pergerakan direkod (`part_movements`).
- Caj = alat ganti + upah. Bayaran: deposit, bayaran, refund (perlu sebab). Bayaran tidak boleh
  melebihi baki, refund tidak boleh melebihi jumlah dibayar. Tiada padam atau ubah bayaran.
- Peranti hanya boleh ditanda "Sudah diambil" bila baki RM 0.00.

## Status berbanding V170
| Penemuan V170 | Dalam V2 |
|---|---|
| SQL injection pada login dan meluas | Semua query guna prepared statement |
| Password teks biasa | Argon2id, rehash automatik |
| Simpan/padam tanpa semak login | Semua laluan selain login perlukan sesi + CSRF + kebenaran |
| Upload fail tidak selamat | Tiada upload dalam V2 lagi. Bila ditambah: semak jenis sebenar, nama rawak, simpan di luar webroot |
| Amaun `float`, tarikh teks, MyISAM, tiada FK | Amaun integer sen, `DATETIME`, InnoDB, foreign key |
| Nombor akaun bank / nama staf dalam kod | Tiada data sebenar dalam kod V2 |

## Server ujian (GitHub Codespaces)
1. Buka https://github.com/abedinauto/fixmobile/tree/v2-login
2. Tekan **Code** → tab **Codespaces** → **Create codespace on v2-login**.
3. Tunggu 3-5 minit (MariaDB + data rekaan disediakan automatik).
4. Buka tab **Ports**, klik ikon glob pada port **8000**.
5. Log masuk dengan akaun ujian (kata laluan `Ujian-FixMobile-2026`):
   `admin` (semua cawangan), `pengurus` (Cawangan Ujian A), `staf` (A), `stafb` (B).

Data dan kata laluan ini rekaan untuk ujian sahaja. Port kekal **Private** (hanya akaun GitHub anda).
Tutup codespace bila tidak digunakan supaya tidak guna kuota.

## Persediaan (DB ujian sahaja)
1. Salin `.env.example` ke `.env`, isi kredential DB ujian (`fixmobil_ai_test`).
2. Jalankan `migrations/001_auth.sql` dan `migrations/002_repairs.sql` pada DB ujian.
3. Tambah cawangan (sementara, belum ada skrin): `INSERT INTO branches (name) VALUES ('Cawangan 1');`
4. `php bin/create-user.php admin admin` (staf: tetapkan `users.branch_id`)
5. Halakan webroot ujian ke `public/`.

## Ujian
```
php tests/run.php
# Jalankan tempatan (DB ujian dalam .env):
php -S 127.0.0.1:8000 -t public public/index.php
```
