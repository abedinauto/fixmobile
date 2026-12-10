# Fix Mobile V2.04 — PHP staff login (directory v2.03)

Testing only. This is a separate application candidate; the HTML prototype and the installed demo Cron runner remain unchanged. Do not deploy PHP using the old HTML release pin or runner.

## Layout and deployment gate

- `public/index.php`: login; `public/dashboard.php`: session-protected role-specific module landing; `public/logout.php`: POST-only logout.
- `private/auth.php`: PDO MySQL/MariaDB connection, prepared statements, CSRF, persistent attempt limits, session expiry and active/role/version checks.
- `private/create-user.php`: CLI-only account provisioning; no default credentials.
- `sql/testing-auth.sql`: two new InnoDB tables in the existing testing database only. No migration of legacy accounts or production data.
- `public/style.css`: black/yellow responsive interface. The existing interactive HTML dashboard remains an independent prototype; its operational modules and metrics are not integrated in this PHP candidate.

Before deployment, get GBNetwork to isolate the PHP application docroot from all other sites and point only dev.fixmobile.my to the application's `public/` directory. Keep `private/` and `sql/` outside every webroot, keep Directory Privacy and HTTPS, disable the HTML Cron job, and move diagnostic files and HTML index files outside the old webroot (with backup). Do not change production configuration. Confirm unauthenticated/alternate-host access is denied, public directory index resolves to index.php, PHP 8.4 has pdo_mysql and PHP errors are not displayed. The app deliberately rejects requests outside the exact HTTPS dev hostname; if the hosting proxy does not set HTTPS correctly, ask the host to fix it rather than trusting user-supplied forwarded headers.

In the isolated application root create `private/sessions/` with mode 0700 and `private/config.local.json` with mode 0600. The local JSON needs keys `database`, `username`, `password`; database must be `fixmobil_ai_test` and username must be `fixmobil_ai_user`. Enter only a fresh testing database password locally; never commit or send it in chat. Verify the database user can access only the test database. Import `sql/testing-auth.sql` using a testing schema administrator (not the runtime account); verify table definitions and privileges. Do not add CREATE/ALTER rights to the runtime user.

Use PHP 8.4 CLI and provision synthetic accounts with `private/create-user.php <testing-id> <owner|admin|staff>`; pass a unique password (minimum 12 characters for owner/admin, 8 for staff; maximum 72 bytes) via hidden terminal input on stdin, not argv or shell history. There are no seeded passwords. To deactivate a testing account, set active=0 and increment session_version using an authorized test-only admin operation; check each request is rejected. Owner-only staff account management is available at public/staff.php after login. It creates staff accounts, resets passwords and enables/disables staff only. Staff creation/reset also requires at least 12 characters. Admin and staff receive 403. Operational module endpoints are not integrated. Attempt limits use REMOTE_ADDR rather than untrusted forwarded headers; shared proxy IPs may share a limit. Only failed attempts count: a successful login gives back its IP attempt and clears the account's failures (limits: 20 failures per IP, 10 per account, 15 minutes). Expired limit rows are pruned on each attempt. Review proxy behavior before wider use.

## Tests and limitations

Run `php tests/unit.php` without local config, and `php -l` on each PHP file. The integration gate includes real MariaDB tests (valid/invalid login, SQL injection resistance, account lockout, role/active/version changes, session fixation, CSRF, logout, idle/absolute expiration, two concurrent attempts), browser testing and isolation tests. No database connection or schema execution was done while authoring this candidate. Do not promote to production. Only enable an explicitly reviewed PHP deployment runner after these gates pass.

## Staff acceptance test

After the existing isolation and database gates pass, provision a synthetic owner using the CLI. Log in as owner, open Urus akaun staff, create a synthetic staff ID, then log out and log in as staff. Verify repair/POS/inventory menu, direct staff.php denial, incorrect password rejection, reset invalidation of old sessions, disable rejection and logout. Do not use live credentials. No extra SQL migration beyond testing-auth.sql.

## V2.05 navigation update

Shared responsive sidebar uses the existing role allowlist; dashboard module URLs are checked server-side. Staff management has seven category links, with only Akses sistem currently connected to the existing account create/reset/enable/disable operations. The other categories and business modules are explicitly unfinished; no new personal data is collected. No database migration or password-policy change. Run `php tests/navigation.php` along with the existing tests. For the retained GBNetwork nested testing root, public entry points need the reviewed absolute private include path; never expose the repository or private files. Keep HTML Cron disabled and test browser access/alternate hosts before expanding usage.

## V2.05 login limit fix

Successful logins no longer count toward attempt limits, so staff sharing one shop IP are not locked out. Expired rows in `fm_v2_login_limits` are pruned. No SQL migration. Run `php tests/login-limits.php` with a testing database config (it uses and removes synthetic `zz_limits_*` accounts; it skips without config).

## V2.05 Repair (testing)

`public/repair.php` (logik dalam `private/repair.php`, paparan dalam `private/repair-pages.php`): tiket repair, status (Diterima → Diagnosis → Tunggu alat ganti / Sedang dibaiki → Siap → Sudah diambil, atau Dibatalkan dengan sebab), stok alat ganti ikut cawangan, caj upah, bayaran (deposit, bayaran, refund) dan baki. Peranti hanya boleh ditanda diambil bila baki RM 0.00. Membatalkan tiket memulangkan alat ganti ke stok. Setiap pergerakan stok dan perubahan status direkod.

Kebenaran disemak di halaman dan dalam servis: owner semua cawangan; admin cawangan sendiri termasuk batal, refund dan urus stok; staff cawangan sendiri tanpa batal, refund atau urus stok. Akaun tanpa cawangan (selain owner) tidak nampak tiket. Tiket cawangan lain dipaparkan sebagai tidak dijumpai. Owner menetapkan cawangan staff di Urus akaun staff.

**Migrasi diperlukan sebelum deploy:** import `sql/testing-repair.sql` (selepas `testing-auth.sql`) dengan akaun pentadbir skema ujian, kemudian tambah cawangan ujian, contohnya `INSERT INTO fm_v2_branches (name) VALUES ('Cawangan Ujian A');`, dan tetapkan `branch_id` untuk akaun admin. `current_user()` kini membaca `branch_id`, jadi kod ini tidak boleh dideploy sebelum migrasi. Fail runtime baru (`public/repair.php`, `private/repair.php`, `private/repair-pages.php`) dan SQL baru bermakna runner auto-deploy yang sedia ada akan STOP; ia perlu dikemas kini dan disemak semula oleh owner.

Ujian: `php tests/repair.php` (ujian kebenaran tanpa DB; ujian integrasi penuh dengan config DB testing menggunakan data rekaan "ZZ" yang dibuang semula).
## V2.07 Repair aliran baru (testing)

Tiga skrin: **Terima peranti** (cari pelanggan lama ikut telefon, butang kerosakan (LCD, Bateri, Port cas, Kamera, Software, Lain-lain) dengan catatan, satu pakej servis atau satu Special Case, password telefon, juruteknik, anggaran masa → tarikh siap, deposit, catatan pelanggan dan nota juruteknik berasingan), **Tiket aktif / Tiket saya** (senarai jadual dengan penapis Baru, Sedang dibaiki, Tunggu part, Siap, Lewat; butang Mula / Siap / Sambung) dan **Tiket** (alat ganti, nota, status, caj, *Bayar & serah* sekali tekan). Owner urus senarai di **Pakej servis**; admin boleh tukar juruteknik.

Stok alat ganti kini **ditolak semasa tiket Siap**, bukan semasa ditambah (stok tersedia tolak tempahan tiket lain). Password telefon disimpan berenkripsi (libsodium XChaCha20-Poly1305, terikat kepada id tiket) dengan kunci `passcode_key` dalam `config.local.json` di luar folder web; hanya juruteknik tiket, admin cawangan dan owner boleh lihat, setiap paparan direkod, dan password dipadam bila tiket Diambil/Dibatalkan. Tanpa kunci, medan password dimatikan (fail closed).

**Langkah owner sebelum deploy:** import `sql/testing-repair-flow.sql` (selepas `testing-repair.sql`) dengan akaun pentadbir skema ujian; jalankan sekali `php private/add-passcode-key.php` di folder runtime (kunci tidak dicetak; simpan backup config dengan selamat); semak dan pasang semula runner (`scripts/sync-testing-php.sh`) kerana fail SQL dan fail private baru ditambah. Ujian: `php tests/repair.php`.

## V2.08 Inventori 5 cawangan (testing)

`public/inventory.php` (logik `private/repair.php` FmParts + `private/inventory.php` FmTransfers, paparan `private/inventory-pages.php`). Satu katalog ikut SKU, stok ikut cawangan: kategori (Alat ganti, Aksesori, Telefon, Lain-lain), barcode, stok minimum dan status OK/Rendah/Habis. Stok tersedia = stok tolak tempahan tiket repair. Owner nampak **Matriks cawangan** (item × cawangan) dan semua cawangan; admin/staf cawangan sendiri. Stok masuk (pembekal, no. invois), pelarasan bersebab dan sejarah pergerakan setiap item (termasuk pautan tiket repair).

**Pindah stok**: cawangan minta → cawangan pengirim hantar (stok keluar, "Dalam perjalanan") → cawangan penerima sahkan kuantiti diterima (stok masuk; item SKU sama dicipta jika tiada). Beza kuantiti wajib ada nota dan ditanda "Beza". Pengirim boleh tolak, peminta boleh batal sebelum dihantar (sebab wajib). Staf: minta & terima; admin: + hantar/tolak; owner: semua.

**Langkah owner sebelum deploy:** import `sql/testing-inventory.sql` (selepas `testing-repair-flow.sql`), semak dan pasang semula runner. Ujian: `php tests/inventory.php`.

## V2.10 Staf & HR (testing)

`public/staff.php` (owner sahaja): senarai staf/admin cawangan (carian, tapis cawangan/jawatan), **Staf baru** (akaun login + profil asas serentak; staf min 8 aksara, admin 12) dan profil bertab: Maklumat peribadi, pekerjaan, kontak & alamat, Bank & gaji, pendidikan, Dokumen (belum tersedia) dan Akses sistem (tukar cawangan, sekat/aktif, reset kata laluan). Data dalam `fm_v2_staff_profiles` (`FmStaffProfiles`, `private/staff.php`); No. IC dan no. akaun bank encrypted dengan `passcode_key`. Testing: data rekaan sahaja.

**Jawatan (V2.11):** owner urus senarai jawatan (tambah, tukar nama, susunan, aktif/tidak) di *Staf → Urus jawatan*; jadual `fm_v2_positions` (`sql/testing-staff-positions.sql`).

**Advance & pinjaman (V2.14):** `public/advance.php`. Staf/admin mohon untuk diri sendiri (nama, tarikh, masa auto; bank diisi dari profil; pinjaman: tempoh 1-36 bulan, RM/bulan dikira, sebab). Owner nampak semua, lulus/tolak (sebab wajib), kemudian tanda dibayar (tunai/pindahan). Jadual `fm_v2_staff_requests` (`sql/testing-staff-requests.sql`); no. akaun encrypted. Potongan gaji belum automatik.

**Rekod staf penuh (V2.13):** poskod, negeri, elaun, elaun kehadiran, tarikh lantikan (`sql/testing-staff-record.sql`, import selepas `testing-staff-profiles.sql`); umur dikira dari tarikh lahir atau No. IC; *Cetak rekod* (`staff.php?u=…&print=1`) untuk cetak/PDF. Owner sahaja.

**Langkah owner sebelum deploy:** import `sql/testing-staff-profiles.sql`, semak dan pasang semula runner. Ujian: `php tests/staff.php`.

## V2.06 dashboard interface (draft)

The menu stays in the sidebar. The dashboard home is a company overview draft: summary cards, monthly sales chart (inline SVG, no JS, CSP-safe), revenue-vs-target gauge, top branches, recent activity, sales sources and latest transactions. All figures come from `fm_dashboard_demo()` and are fictional sample data, clearly labelled "DRAF" on the page; replace each block with module queries when Repair/POS/Inventory are connected. Blocks are scoped by the existing role allowlist (staff: sales/repair; admin: no finance). No database reads, new files, routes or SQL. Run `php tests/navigation.php` for scoping checks.
