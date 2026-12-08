# Fix Mobile - Hasil audit kod V1.65 dan skema V1.69 (8 Dis 2026)

Semakan statik sahaja. Aplikasi PHP tidak dijalankan. Tiada akses ke production, tiada deployment.

## Skema
- Diimport ke database kosong (MariaDB 10.11 setempat; asal 10.6) tanpa error.
- 96 jadual (74 InnoDB, 22 MyISAM), 2 foreign key sahaja (`cuti`, `gaji`), 0 baris data.
- Tarikh/masa banyak disimpan sebagai teks; amaun banyak guna `float`.
- Jadual dipanggil kod tetapi tiada dalam skema: `exp` (perbelanjaan; `expense.php`, `semakexpense.php`, `dashboard.php`) dan `attendance_records` (`view_attendance.php`, `show_attendance.php`). Sahkan dalam database asal sama ada wujud. Nama lain (`cash_balancing`, `employee`, `*_testing`) perlu disemak.

## Keselamatan (perlu dibaiki sebelum mana-mana versi dibuka)
Sistem live mungkin ada masalah yang sama; ini belum disahkan.

1. **SQL injection pada login.** `fixniaga/login.php` dan `inventory/siud/login-process.php` memasukkan input terus ke SQL.
2. **Password disimpan dan dibandingkan sebagai teks biasa.** `login-process.php`, `login.php`.
3. **Simpan/padam tanpa semak login.** 133 daripada 252 fail yang menulis ke database tidak merujuk `$_SESSION` langsung (anggaran statik). Disahkan contoh: `inventory/apps/barang/deletebarang.php`, `inventory/apps/saveRemark.php`.
4. **Upload fail tidak selamat.** `savebarang.php`, `save-cdm.php` percaya jenis fail daripada pelayar dan kekalkan nama asal, jadi fail `.php` boleh dimuat naik. 24 fail ada upload; semua perlu disemak.
5. **SQL injection meluas.** Sekurang-kurangnya 182 fail meletakkan input dalam SQL; hanya 5 fail guna prepared statement (anggaran statik).

## Rahsia dan data peribadi
- Gitleaks 8.16.0 pada V1.65: 2 penemuan, kedua-duanya dalam `jquery-ui.min.js` (nampak false positive).
- Nombor akaun bank masih tertulis dalam `fixniaga/edit-pay.php` dan `fixniaga/edit-opay.php`. Buang sebelum import.
- Nama staf dalam kod komisen/laporan (dicatat dalam README V1.65) belum disamarkan.

## Kebersihan kod
- 859 fail PHP aplikasi (tidak kira library).
- Sekurang-kurangnya 68 fail salinan test/lama/ikut tahun; 32 fail serupa sepenuhnya.
- 17 include tidak dijumpai, antaranya `foot-pos.php` (dipanggil berkali-kali) dan `fixniaga/identity.php`.
- Kunci audit (`throw` dalam fail database) masih ada. Jangan buang untuk deploy.

## Modul lawan jadual
Bilangan fail ialah fail yang menyentuh jadual tersebut; satu fail boleh dikira dalam beberapa modul.

| Modul demo | Jadual utama | Fail PHP |
|---|---|---|
| Repair | invoice, part, payment, kembali, tukar, fup, invUp | 165 |
| Jualan / POS | pos_bare, bare, pos_item, pos_transaksi, pos_operation | 143 |
| Inventori / Stok | stock_barang, stock_req, move_item, part_rosak, part_co, part_history, category, color | 206 |
| Pembelian & Pembekal (**tiada dalam demo**) | pembekal, stok_item, stok_transaksi, beli, pv | 184 |
| Pelanggan / CRM | customer, point_history, redeem_item, potongan, borangaeon, sms | 18 |
| Waranti | part, bare | 119 |
| Staf & HR | maklumat_staff, gaji, cuti, overtime, advance, loan, jadual, holiday | 219 |
| Kewangan | cashflow, cdm, petty_cash, tally, bank, pay_sup, pay_wup, fbads | 31 |
| Tetapan & akses | user, person, admin, branch | 61 |

## Cadangan turutan migrasi
1. Bina semula **login dan kebenaran pengguna** dahulu (password di-hash, setiap tindakan disemak).
2. **Repair** sebagai modul pertama, bersama stok alat ganti dan bayaran yang berkait.
3. POS, Inventori, Pembelian.
4. Staf, gaji, komisen (perlu ujian banding angka lama dan baru).
5. Kewangan dan laporan.

Elakkan menyalin kod lama terus; guna ia sebagai rujukan peraturan perniagaan.
