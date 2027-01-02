# Fix Mobile: approved testing PHP releases

Owner authorizes automatic testing-only deployments of reviewed changes. Production remains locked. Keep the existing nested dev root `/home/fixmobil/public_html/dev-fixmobile`, HTTPS and hostname-denial rules (Directory Privacy is no longer required, see "Runner without Basic Auth" below); never place private code or credentials in it. This is not full physical isolation from the production hosting account. Use synthetic testing accounts/data only. Before enabling Cron, verify incognito authentication, login and logout, direct access denial for non-owner staff, and access via the main/alternate domains including origin-host routing with GBNetwork if needed. A 403 from curl alone may be a firewall response and does not prove all aliases are isolated.

The installed runner is a fixed, separately reviewed copy of `scripts/sync-testing-php.sh`. It fetches main but does not pull or execute a remote runner. It reads `docs/testing-php-approved-commit.txt` and checks the full SHA is an ancestor of fetched main. Stage the eight runtime public/private files and three unit-test files outside webroot; reject new runtime file sets and any change to SQL compared to the initial schema. Run lint, unit tests and a read-only testing database preflight before publishing. Four public PHP entry points dispatch to an immutable release through a local pointer; `style.css` is copied separately. Local config and sessions remain in the existing repository private directory, never in a release or backup. Initial entrypoint/CSS transition is not globally atomic; do first activation during testing with no concurrent users. Rollback is attempted on detected publish/postflight failures; browser/authenticated functional checks are still required. No automatic database migration, no production, no secrets, no server config changes.

Install only the pinned reviewed runner outside webroot (mode 700), execute `--check`, then `--apply` once after security checks, test browser login and staff permissions. Only then schedule every five minutes in cPanel:

```
/bin/bash /home/fixmobil/fixmobile-deploy/sync-php.sh --apply >> /home/fixmobil/fixmobile-deploy/php-sync.log 2>&1
```

Keep the old HTML Cron disabled. The log distinguishes `DEPLOY PHP TESTING OK`, `CHECK OK: already current`, `SKIP`, and `STOP`. A deployment log is not evidence of browser login. Retain backups outside webroot, inspect logs and storage periodically. If a release fails functionally, disable the PHP Cron, use its backup/pointer record to restore the last known good release and verify browser. Never restore diagnostics or expose secrets. New modules/routes or SQL migrations need an updated reviewed runner or separate manual migration, plus tests before approval. Do not automatically install a changed runner. Future content changes: reviewed content commit first, separate full-SHA pin commit second; confirm the hosting log and browser separately.

Local tests: PHP 8.4 lint and the three unit scripts; Bash syntax; simulated local Git release, mocked HTTP/DB probes, check-only, failed postflight rollback, apply, idempotence, no secret copying and unsafe access rejection. GBNetwork execution and real browser/DB verification remain pending at initial installation.

## V2.05 Repair runner update (pending owner review)

The repository runner now also allows `public/repair.php`, `private/repair.php`, `private/repair-pages.php` and `tests/repair.php`, accepts SQL only when `sql/testing-auth.sql` and `sql/testing-repair.sql` match reviewed SHA-256 hashes (it never runs SQL), checks the Repair tables and `fm_v2_users.branch_id` in the read-only DB preflight, and tolerates `repair.php` being absent before its first deploy (rollback removes it again). Order: import `sql/testing-repair.sql` manually with the testing schema administrator, add testing branches and admin `branch_id`, review and reinstall this runner by hand (mode 700), run `--check`, then `--apply`, then browser-test Repair. The installed runner is never replaced automatically.

## V2.07 Repair flow runner update (pending owner review)

Adds `sql/testing-repair-flow.sql` to the reviewed SQL hashes (`c0851e68…e495c`; never run by the runner), allows the CLI-only `private/add-passcode-key.php` (not deployed to the web), and extends the read-only DB preflight to check `fm_v2_service_packages`, `fm_v2_passcode_views`, the new `fm_v2_repairs` columns and `fm_v2_repair_parts.deducted`. Order: import the SQL manually, run `add-passcode-key.php` once, review and reinstall the runner by hand, `--check`, `--apply`, then browser-test Repair.

## V2.08 Inventori runner update (pending owner review)

Allows `public/inventory.php` (may be absent before first deploy), `private/inventory.php`, `private/inventory-pages.php` and `tests/inventory.php`; adds `sql/testing-inventory.sql` to the reviewed hashes (`85c18a2d…30b2`, never run by the runner); preflight also checks `fm_v2_transfers`, `fm_v2_transfer_items` and the new `fm_v2_parts` columns. Import the SQL manually first, then reinstall the runner by hand.

## V2.10 Staf & HR runner update (pending owner review)

No new runtime files. Adds `sql/testing-staff-profiles.sql` to the reviewed hashes (`c34c3d1a…e7a4`, never run by the runner); preflight also checks `fm_v2_staff_profiles`. Import the SQL manually first, then reinstall the runner by hand, `--check`, `--apply`. IC and bank account numbers are sealed with the existing `passcode_key` (sodium).

## V2.14.2 fm.js (auto RM/bulan) runner update (pending owner review)

Adds static `public/fm.js` (to `public` and `files`; installed next to `style.css`, may be absent before first deploy). CSP now allows `script-src 'self'` (own files only; no inline JS). No SQL. Reinstall the runner by hand, `--check`, `--apply`.

## V2.14.1 Runner fix: advance.php release file

V2.14 added the `advance.php` wrapper but not `public/advance.php` to the release file list, so the page returned HTTP 500. The runner now copies it and stops if any entry wrapper lacks its release file. No SQL change. Reinstall the runner by hand, `--check`, `--apply`.

## V2.14 Advance & pinjaman runner update (pending owner review)

Adds ONE new public entry `advance.php` (to `public` and `entries`; may be absent before first deploy) and `sql/testing-staff-requests.sql` (`0ee02d9b…ff27a`, never run by the runner; creates `fm_v2_staff_requests`). Preflight checks the new table. Import the SQL manually first, then reinstall the runner by hand, `--check`, `--apply`.

## V2.13 Rekod staf penuh runner update (pending owner review)

No new runtime files. Adds `sql/testing-staff-record.sql` (`931d9657…f03ea`, never run by the runner; `ALTER TABLE fm_v2_staff_profiles ADD COLUMN IF NOT EXISTS` postcode, state, appointed_date, allowance_sen, attendance_allowance_sen) and preflight checks those columns. Import the SQL manually first, then reinstall the runner by hand, `--check`, `--apply`.

## V2.11 Jawatan staf runner update (pending owner review)

No new runtime files. Adds `sql/testing-staff-positions.sql` (`b03a9ca3…c2d9`, never run by the runner; seeds the five original job titles with the same codes) and preflight checks `fm_v2_positions`. Import the SQL manually first (after `testing-staff-profiles.sql`), then reinstall the runner by hand, `--check`, `--apply`.

## V2.16 Waranti runner update

No new runtime files. Adds `sql/testing-warranty.sql` (never run by the runner; new `fm_v2_repairs` columns kind, parent_id, warranty_days, warranty_extra_days, warranty_extra_sen, collected_at and table `fm_v2_repair_assignments`). Import the SQL manually first, then reinstall the runner by hand, `--check`, `--apply`. (Preflight checks for these were added in V2.17.)

## V2.17 POS runner update (pending owner review)

Adds ONE new public entry `pos.php` (to `public`, `entries` and `files`; may be absent before first deploy), `private/pos.php`, `tests/pos.php`, and `sql/testing-pos.sql` (never run by the runner; creates `fm_v2_sales`, `fm_v2_sale_items`, `fm_v2_sale_payments`). Preflight also checks the V2.16 warranty columns/table and the POS tables. Import the SQL manually first, then reinstall the runner by hand, `--check`, `--apply`.

## V2.18 Item baru (borang ADD ITEM lama) runner update

No new public files. Adds `sql/testing-items.sql` (never run by the runner; new `fm_v2_parts` columns brand, colour, point, pointshop, warranty_months, promo_sen, image) and preflight checks those columns. Import the SQL manually first (after `testing-inventory.sql`), then reinstall the runner by hand and confirm `grep -c testing-items.sql ~/fixmobile-deploy/sync-php.sh` prints 1. Item pictures are stored OUTSIDE public in `<runtime>/uploads/items` (dir 0700, files 0600, random names, JPG/PNG/WEBP up to 2 MB, real type checked) and served only through `inventory.php?img=ID` to users who can see that item. CSP now adds `img-src 'self'`. `inventory.php` now loads `fm.js` (margin % and jumlah stok).

## V2.19 Item induk (satu item satu baris) runner update

No new public files. Adds `sql/testing-item-master.sql` (never run by the runner). It creates `fm_v2_items` (one row per item: sku, barcode, name, category, cost/price/promo, brand, colour, point, pointshop, warranty_months, image, active), fills it from existing `fm_v2_parts` (one item per SKU, details from the lowest-id row), links every branch stock row through new `fm_v2_parts.item_id`, and renames the old duplicated columns on `fm_v2_parts` to `old_*` (data kept, no longer read). `fm_v2_parts` ids are unchanged, so repair parts, Opay sales, transfers and stock movements keep pointing at the same rows. Preflight now checks `fm_v2_items` and `fm_v2_parts.item_id`.

Order: stop cron, import the SQL via phpMyAdmin (runtime user lacks ALTER), reinstall the runner by hand and confirm `grep -c testing-item-master.sql ~/fixmobile-deploy/sync-php.sh` prints 1, then `--check`, `--apply`, restore cron. Old code cannot read the migrated table, so do not import the SQL while cron could still deploy an older release, and do `--apply` straight after importing.

## V2.19.4 Stok defect runner update

No new public files. Adds `sql/testing-defect.sql` (never run by the runner): one column `fm_v2_parts.defect_qty` (unit rosak per cawangan). Preflight now checks it. Import via phpMyAdmin with cron stopped, reinstall the runner and confirm `grep -c testing-defect.sql ~/fixmobile-deploy/sync-php.sh` prints 1, then `bash ~/fixmobile-deploy/sync-php.sh --check` and `--apply`, restore cron. Code before this release ignores the extra column, so importing first is safe.

## V2.19.5 Stor Utama runner update

No new public files. Adds `sql/testing-store.sql` (never run by the runner): inserts the branch `Stor Utama` (only if missing) and a qty-0 stock row for every existing item there. Safe to run twice. Import via phpMyAdmin after `testing-item-master.sql` and `testing-defect.sql`, then reinstall the runner (`grep -c testing-store.sql ~/fixmobile-deploy/sync-php.sh` = 1), `--check`, `--apply`, restore cron.

## V2.28 Waranti item pada tiket runner update

No new runtime files. Adds `sql/testing-part-warranty.sql` (never run by the runner): one nullable column `fm_v2_repair_parts.warranty_months` (NULL = follow the item's own warranty). The runner accepts exactly the previous reviewed SQL set or that set plus this file, and the preflight checks the column read-only. Order: stop cron, import the SQL via phpMyAdmin, reinstall the runner by hand and confirm `grep -c testing-part-warranty.sql ~/fixmobile-deploy/sync-php.sh` prints 1, then `--check`, `--apply`, restore cron.

## V2.46 Kos invois pada Tambah Stok runner update

No new runtime files. Adds `sql/testing-purchase-cost.sql` (never run by the runner): six nullable columns on `fm_v2_purchase_lines` (invoice_cost_sen, cost_mode, cost_before_sen, cost_after_sen, price_before_sen, price_after_sen) so every receipt line keeps its own cost history. The runner accepts exactly the previous reviewed SQL set or that set plus this file, and the preflight checks the columns read-only. Order: stop cron, import the SQL via phpMyAdmin, reinstall the runner by hand and confirm `grep -c testing-purchase-cost.sql ~/fixmobile-deploy/sync-php.sh` prints 1, then `bash ~/fixmobile-deploy/sync-php.sh --check`, `--apply`, restore cron.

## V2.53 Nota invois runner update

No new runtime files. Adds `sql/testing-purchase-note.sql` (never run by the runner): one nullable column `note VARCHAR(255)` on `fm_v2_purchase_invoices`. The runner accepts exactly the previous reviewed SQL set or that set plus this file, and the preflight checks the column read-only. Order: stop cron, import the SQL via phpMyAdmin, reinstall the runner by hand and confirm `grep -c testing-purchase-note.sql ~/fixmobile-deploy/sync-php.sh` prints 1, then `bash ~/fixmobile-deploy/sync-php.sh --check`, `--apply`, restore cron.

## V2.60 Overtime & claim staf runner update

New public page `public/claim.php` (runner `public`, `entries` and `files` lists updated; it may be absent before its first deploy, never a link). Adds `sql/testing-staff-claims.sql` (`61aa63501d51c49de6f5cf2584bf828950e085d649eef6566c7292e439439e82`, never run by the runner): one table `fm_v2_claims` (OT and expense claims; no receipt upload yet, so no new runtime directory). The runner accepts exactly the previous reviewed SQL set or that set plus this file, and the preflight checks the table read-only. Order: stop Cron, `git pull`, import the SQL in phpMyAdmin (after `testing-staff-profiles.sql`), reinstall the runner by hand, `--check`, `--apply`, restore Cron.

## V2.61 Gambar resit claim runner update

No new public files. Adds `sql/testing-staff-claimreceipt.sql` (`0d95c93b1795bfc2c574dbd203e8fe47141f38370cceb085dbefdb607ab395c7`, never run by the runner): one nullable column `fm_v2_claims.receipt`. Receipt photos are stored outside public in `<runtime>/uploads/claims` (created lazily, mode 0700, files 0600, same pattern as item images; no runner change needed for the directory) and served only through `claim.php?receipt=ID` to the owner and the claimant. The runner accepts exactly the previous reviewed SQL set or that set plus this file, and the preflight checks the column read-only. Order: stop Cron, `git pull`, import the SQL in phpMyAdmin (after `testing-staff-claims.sql`), reinstall the runner by hand and confirm `grep -c testing-staff-claimreceipt.sql ~/fixmobile-deploy/sync-php.sh` prints 1, then `--check`, `--apply`, restore Cron.

## Runner without Basic Auth (V2.57.2)

The owner removed cPanel Directory Privacy on `dev.fixmobile.my` (iPhone kept prompting), after which the runner stopped with `STOP: missing Basic Auth`. The runner no longer requires `AuthType Basic` / `Require valid-user` in `.htaccess`. **The application login is now the only access control for the dev site**: the site is reachable by anyone who knows the URL, so keep using synthetic data only and strong owner/admin passwords. Every other check is unchanged: hostname restriction rules (`RewriteCond`/`RewriteRule ... [F,L]`), `DB_ALLOWED_NAME`, fixed public/private file sets, SQL hashes and preflight, permissions, lock, old HTML Cron guard.

The unauthenticated access check now accepts: `index.php` (login) 200/301/302/303/401/403; every other entry point 301/302/303/401/403/405 (a 200 without a session still stops the deploy). It runs before and after deploy, on `https://dev.fixmobile.my` and `https://fixmobile.my/dev-fixmobile`.

Runner change only (no SQL, no new public files). Order: stop Cron, `git pull`, reinstall the runner by hand, `bash ~/fixmobile-deploy/sync-php.sh --check`, `bash ~/fixmobile-deploy/sync-php.sh --apply`, restore Cron.

## V2.80 Opay cashier (Juruwang)

No new runtime files. Adds `sql/testing-sale-cashier.sql` (never run by the runner): one nullable column `fm_v2_sales.cashier_id` (NULL = the cashier is `created_by`). The runner accepts exactly the previous reviewed SQL set plus this file (new hash line `expected_cashier_sql`) and runs a read-only `SELECT cashier_id FROM fm_v2_sales LIMIT 0` preflight (`SALE CASHIER DB PREFLIGHT OK`). Until the SQL is imported and the runner reinstalled, the cron run stops. Order: stop Cron, `git pull`, import the SQL in phpMyAdmin, reinstall the runner by hand, check `grep -c testing-sale-cashier.sql ~/fixmobile-deploy/sync-php.sh` prints 1, `bash ~/fixmobile-deploy/sync-php.sh --check`, `bash ~/fixmobile-deploy/sync-php.sh --apply`, restore Cron.

## V2.87 Opay item refund

No new runtime files. Adds `sql/testing-sale-itemrefund.sql` (never run by the runner): one column `fm_v2_sale_items.refunded_qty` (units already returned, default 0). The runner accepts exactly the previous reviewed SQL set plus this file (new hash line `expected_itemrefund_sql`, rollback to the V2.80 set still allowed) and runs a read-only `SELECT refunded_qty FROM fm_v2_sale_items LIMIT 0` preflight (`SALE ITEM REFUND DB PREFLIGHT OK`). Until the SQL is imported and the runner reinstalled, the cron run stops. Order: stop Cron, `git pull`, import the SQL in phpMyAdmin, reinstall the runner by hand, check `grep -c testing-sale-itemrefund.sql ~/fixmobile-deploy/sync-php.sh` prints 2 (hash line and the preflight stop message), `bash ~/fixmobile-deploy/sync-php.sh --check`, `bash ~/fixmobile-deploy/sync-php.sh --apply`, restore Cron.

## V2.94/V2.95 Bank Receipt (Invois dibayar dan senarai jualan Opay)

No new runtime files (uploads are stored under the runtime folder `uploads/bank-receipts`, outside `public`). Adds `sql/testing-repair-bankreceipt.sql` (never run by the runner): one nullable column on each of `fm_v2_repairs` and `fm_v2_sales`, named `bank_receipt` (stored file name). The runner accepts exactly the previous reviewed SQL set plus this file (new hash line `expected_bankreceipt_sql`, rollback to the V2.87 set still allowed) and runs a read-only `SELECT bank_receipt` preflight on both tables (`BANK RECEIPT DB PREFLIGHT OK`). Until the SQL is imported and the runner reinstalled, Cron STOPs.

## V2.95 Staf sediakan akaun kali pertama (pending owner review)

Adds `public/setup.php` and `private/account-setup.php` (a new public page must be in the runner `public`, `entries` AND `files` lists, so the runner must be reinstalled) and `tests/setup.php`. New reviewed SQL `sql/testing-account-setup.sql` (table `fm_v2_account_setup`, never run by the runner; hash added, DB preflight checks the table). Flow: staff enters the email stored in their staff profile; for active `staff` accounts that have never finished setup, a one-time link (random 256-bit token, only its SHA-256 stored, valid 30 minutes, new request cancels the old link, 2-minute cooldown per account) is emailed with PHP `mail()`. The response is identical whether or not the email exists. The link opens a form to choose the username and a password (min 8); completion is transactional, bumps `session_version`, and marks the account done so the page never opens for it again. Owner/admin accounts are excluded. Optional `mail_from` in `config.local.json` sets the sender (default `noreply@fixmobile.my`). Request attempts share the IP rate limit bucket `setup:<ip>`.

## V2.151 Cuti staf

Adds `public/leave.php` (a new public page: it is in the runner `public`, `entries` AND `files` lists, so the runner must be reinstalled; it may be absent before its first deploy, never a link). The `FmLeaves` class lives in the existing `private/staff.php`, so the private file set is unchanged. New reviewed SQL `sql/testing-leaves.sql` (`86fc5e6ac564c561c9c869875242645334ecb2b0c05e62b0404dcb2e8c8f63b5`, never run by the runner): two InnoDB tables `fm_v2_leaves` (permohonan) and `fm_v2_leave_quota` (kelayakan cuti per staf per tahun, owner tetapkan). The runner accepts the previous reviewed SQL set (rollback) or exactly that set plus this file, and runs a read-only preflight on the table. Order: stop Cron, `git pull`, import `sql/testing-leaves.sql`, reinstall the runner by hand, `bash ~/fixmobile-deploy/sync-php.sh --check`, `--apply`, restore Cron.

## V2.160 Pembelian / Perbelanjaan

Rekod kewangan (bukan stok) di `inventory.php?view=expense_new`, menu Inventori > "Pembelian & Belanja" (owner semua cawangan; admin cawangan sendiri; staf tiada akses). Tiada fail public/private baharu (kelas `FmExpenses` dalam `private/inventory.php`), jadi hanya SQL dan runner berubah. New reviewed SQL `sql/testing-expenses.sql` (table `fm_v2_expenses`, import manually, safe to repeat); the runner has one new hash step and a read-only preflight (`EXPENSES DB PREFLIGHT OK`). Resit (JPG/PNG/WEBP/PDF, maks 5 MB) disimpan di luar public: runtime `uploads/expenses`, dihidang melalui `inventory.php?expense_file=ID` dengan semakan cawangan. Order: import SQL, reinstall runner, `--check`, `--apply`.

## V2.174 Payment Voucher number

No new runtime files. Adds `sql/testing-expenses-pv.sql` (never run by the runner): one nullable column `fm_v2_expenses.pv_no` (empty = no voucher saved yet). The runner accepts exactly the previous reviewed SQL set or that set plus this file, and the preflight checks the column read-only (`EXPENSES PV DB PREFLIGHT OK`). Order: stop cron, import the SQL via phpMyAdmin, reinstall the runner by hand and confirm `grep -c testing-expenses-pv.sql ~/fixmobile-deploy/sync-php.sh` prints 1, then `--check`, `--apply`, restore cron.

## V2.180 Cash Deposit (kaunter)

No new runtime files (class `FmCashDeposits` in `private/inventory.php`, route `inventory.php?view=cash_deposit`, `cash_file` for receipts). Adds `sql/testing-cash-deposit.sql` (never run by the runner): table `fm_v2_cash_deposits` (one row per branch per sales date). Receipts (bank + CDM) are stored outside public in `<runtime>/uploads/cash-deposits`, same rules as expense receipts. Only counter accounts (`fm_is_counter`) of the own branch can open, save or read files; owner/admin/other staff get 403/404. The runner accepts exactly the previous reviewed SQL set or that set plus this file; the preflight reads the table with `LIMIT 0` (`CASH DEPOSIT DB PREFLIGHT OK`). Import the SQL first, reinstall the runner, then `--check` / `--apply`.

## V2.181 Cash Deposit owner view

No new runtime files, SQL or runner change. `inventory.php?view=cash_deposit` shows owners a table of all branches (filter branch + month, paging) with a "+ Tambah deposit" pop-up form (branch chosen by owner, sales date up to 400 days back, same receipt/CDM upload rules). Counters keep the own-branch view. Receipt files (`cash_file`) are readable by counters of the own branch and by owners only. Admin and other staff still get 403.

V2.181.1: owner Cash Deposit list shows 10 records per page with a round-number pager (FmRepairPages::roundPager) and the filter bar spans the full table width. Code and CSS only.

## V2.182 Cash Harian (owner)

`inventory.php?view=cash_daily` (owner only, menu Kewangan > Cash Harian): per-branch cash for one day (servis, waranti, Opay, refund, belanja tunai, jualan bersih) against Cash Deposit (deposit + baki). Read-only, code and CSS only: no new SQL, runner change or public file.

## V2.184 Kedatangan staf (owner)

No new runtime files (class `FmAttendance` in `private/staff.php`, route `staff.php?view=attendance`, owner only; sidebar sub-item under Staf & HR). Adds `sql/testing-attendance.sql` (never run by the runner): table `fm_v2_attendance` (one row per staff per date, unique). The runner accepts exactly the previous reviewed SQL set or that set plus this file; the preflight reads the table with `LIMIT 0` (`ATTENDANCE DB PREFLIGHT OK`). Import the SQL first, reinstall the runner, then `--check` / `--apply`.

## V2.185 Kedatangan saya (Check In/Out, Rest In/Out, selfie + GPS)

Adds `public/attendance.php` (a new public page: it is in the runner `public`, `entries` AND `files` lists, so the runner must be reinstalled; it may be absent before its first deploy, never a link). The `FmClock` class lives in the existing `private/staff.php`, so the private file set is unchanged. Staff/admin (not counter accounts) check in/out with a selfie and GPS inside the branch radius; the server re-checks sequence, distance (haversine), GPS accuracy and the photo. Branch location is stored in `fm_v2_settings` (`geo:<branch id>` = `lat,lng,radius`), set by the owner in Tetapan. Selfies are stored outside public in `<runtime>/uploads/attendance` (0600, random names) and only the owner can read them through `attendance.php?photo=ID`. Camera/GPS run in `fm.js`; the CSP blocks `fetch`, so the page submits a normal form. New reviewed SQL `sql/testing-attendance-clock.sql` (never run by the runner): table `fm_v2_attendance_events`. The runner accepts the previous reviewed SQL set or that set plus this file, and runs a read-only preflight (`ATTENDANCE CLOCK DB PREFLIGHT OK`). Order: stop Cron, `git pull`, import `sql/testing-attendance-clock.sql`, reinstall the runner, `--check`, `--apply`, restore Cron.

## V2.190 Kehadiran Pro (klon modul kehadiran Abe Din Auto, fasa 1)

No new public files (tabs live in the existing `public/attendance.php`: owner `?t=harian|lulus|tetapan`, staff `?t=rekod|tuntut`). Adds runtime files `private/attendance.php` (class `FmAttPro`), `private/attendance-pages.php` (class `FmAttPages`) and `tests/attendance-pro.php`, so the runner file lists, the private file set and the unit-test loop change and the runner must be reinstalled. Adds `sql/testing-attendance-pro.sql` (`19eb03b0521fab8f80b6728c97d01e269cb7a2e923799e2fdc0c8bf4860d8b1b`, never run by the runner, safe to run twice): ALTER on `fm_v2_attendance_events` (manual, note, edited_by, edited_at) plus tables `fm_v2_att_settings`, `_shifts`, `_staff`, `_roster`, `_holidays`, `_flags`, `_requests`, `_audit`, `_pay` and `_pings` (the last two are used by later phases). The runner accepts exactly the previous reviewed SQL set or that set plus this file, and the preflight checks the tables read-only. Order: stop Cron, `git pull`, import the SQL in phpMyAdmin (after `testing-attendance-clock.sql`), reinstall the runner by hand and confirm `grep -c testing-attendance-pro.sql ~/fixmobile-deploy/sync-php.sh` prints 1, then `--check`, `--apply`, restore Cron.

## V2.191 Kehadiran Pro fasa 2 (Papan, Kalendar, Grafik, KPI)

Code-only: no new files, no SQL, no runner change (V2.190 SQL already holds every table). New owner tabs `attendance.php?t=papan|kalendar|grafik` and a "KPI Kehadiran Saya" section on the staff `?t=rekod` tab; approved `fm_v2_leaves` rows now count as leave instead of absence. Charts are inline SVG (no `style=` attributes, CSP unchanged). The cron deploys it after the pin PR is merged.

## V2.192 Kehadiran Pro fasa 3 (Gaji, Jejak lokasi)

Code-only: no new files, no SQL (V2.190 SQL already holds `fm_v2_att_pay` and `fm_v2_att_pings`), no runner change. New owner tabs `attendance.php?t=gaji` (monthly payroll from attendance, OT, late, leave, plus advance/loan deductions read from `fm_v2_staff_requests` with status `paid`; claims are paid separately and are not included) and `?t=jejak` (latest location per working staff, out-of-area and stale flags, per-staff history). Staff phones ping `attendance.php` (POST `ping=1`, CSRF protected) from `fm.js` only after Check In and before Check Out, at the owner's interval, while the site is open and visible; the first call is a status probe without location so no browser permission prompt appears before Check In. **CSP change:** `connect-src 'self'` added in `private/auth.php` (previously `default-src 'none'` blocked fetch). Pings older than 90 days are purged at random. The cron deploys it after the pin PR is merged.

## V2.193 Kehadiran Pro: komisen + gaji mingguan manual

**New SQL** `app/v2.03/sql/testing-attendance-comm.sql` (sha256 `5930b8c5cde54b0965539433a8265d81c54ea96c8b5421f55e87d03b02ad8ed5`): adds `commission_type` and `commission_rate_sen` to `fm_v2_att_pay` and creates `fm_v2_att_comm` (manual commission and manual weekly salary rows). Safe to re-run. The runner never runs SQL: import it in phpMyAdmin (after `testing-attendance-pro.sql`), then reinstall the runner. The runner now expects the commission file in the SQL chain, adds a read-only preflight for the new table and columns, and no longer accepts the "pro only" SQL state because the pay pages need the new columns. New owner tab `attendance.php?t=mingguan` (weekly pay by payday, add commission, override the week's salary). No new runtime files.

## V2.202 Kehadiran: Papan, Harian, Kelulusan, Tetapan ikut Abe Din Auto

Code-only: no new files, no SQL, no runner change. Papan: summary tiles and staff cards, reloads itself every 60 s through `fm.js` (`data-fm-reload`) while the tab is visible and no dialog is open. Harian: one card per staff with Masuk/Rehat/Balik/Jam kerja/Lewat/OT and "Gaji setakat ini" for daily and hourly staff (monthly and weekly staff show a pointer to the Gaji tab), day total and deduction, previous/next day links. Kelulusan: editable OT minutes per row, "Lulus semua", "Maafkan" for late, and an "Isu rekod" list (absent without leave, missing Check Out). Tetapan: menu cards that jump to each section. The cron deploys it after the pin PR is merged.

## V2.203 Kehadiran: Kalendar cuti + advance, Gaji (kad, carian, CSV), punch manual

Code-only: no new files, no SQL, no runner change. Kalendar gets a leave list and a six-month advance/loan deduction table. Gaji gets four summary tiles, a name search (`fm.js`, `data-fm-search`) and a CSV download (`attendance.php?t=gaji&m=YYYY-MM&csv=1`, owner only, cells starting with `= + - @` are prefixed with an apostrophe against spreadsheet formula injection). Harian gets "+ Punch manual" (owner only, marked manual, no future times, audited).

V2.204 (same PR as V2.203): Gaji & Laporan now shows one card per staff (earnings, deductions, attendance stats, warnings) with filter chips (Semua, Perlu semak, Sedia, Harian, Mingguan, Bulanan, Sejam) handled in `fm.js` (`data-fm-chip`). Still code-only.

## V2.205 Kehadiran: lokasi punch berbilang, lokasi individu, peta

**New SQL** `app/v2.03/sql/testing-attendance-loc.sql` (sha256 `0f68e4d6ec7238bce613ec13bab841ce08df5e69375208710de115a2ae7a23eb`): creates `fm_v2_att_locs` and adds `loc_mode` and `loc_ids` to `fm_v2_att_staff`. Import it in phpMyAdmin after `testing-attendance-comm.sql`; safe to re-run. **Runner change:** SQL chain (`expected_loc_sql`), read-only preflight for the new table and columns, and three new public files `leaflet.js`, `leaflet.css` (Leaflet 1.9.4, BSD-2-Clause, licence in `docs/leaflet-LICENSE.txt`) and `fm-map.js`, added to the public file set, the release file list, the cmp check and the install step. The runner must be reinstalled.

Behaviour: `FmClock::geos()` returns the allowed punch locations of a staff member: the branch location plus active tag locations (branch-specific or global); mode `custom` uses only the chosen tag locations; mode `anywhere` skips the radius check (GPS is still recorded). Without the new tables it falls back to the branch location only, so nothing breaks before the SQL is imported. Check In and the location ping both use the nearest allowed location.

**CSP / external service:** only pages `attendance.php?t=jejak` and `?t=tetapan` add `img-src https://tile.openstreetmap.org` (defined through `FM_MAP`). The map requests map tiles from OpenStreetMap: OpenStreetMap sees the tile coordinates and zoom of the area viewed, the browser IP address and the site origin (`referrerPolicy: origin`, the site sets `no-referrer` otherwise and OpenStreetMap asks for a Referer). Staff pings and coordinates stay on the server and are only drawn in the browser. To remove the external dependency, drop the `tileLayer` line in `fm-map.js` and the `FM_MAP` CSP addition.

## V2.206 Kehadiran: pembetulan susun atur Papan

Code-only: no new files, no SQL, no runner change. The Papan wrapper reused the class `fm-board` (the four-column Repair board), which scattered the page. V2.202 had also restyled the shared classes `fm-menu` (sidebar) and `fm-dot` (dashboard). All three are renamed to attendance-only classes (`fm-abd`, `fm-amenu`, `fm-adot`). Papan now follows the Abe Din Auto layout, the attendance tabs share one bar, and spacing is fixed in the Harian and Gaji cards, the Kelulusan rows and the Tetapan form.

## V2.207 Kehadiran: Harian padat

Code-only: no new files, no SQL, no runner change. The date and branch filter, day navigation and day totals share one bar (changing the date or branch submits by itself). Staff with a punch come first in smaller cards; staff without one follow in short cards without the empty boxes.

## V2.208 Kehadiran: Papan tiga staf sebaris

Code-only: no new files, no SQL, no runner change. The Papan staff cards show three per row above 1100 px, two on tablets and one on phones.

## V2.209 Kehadiran: Kalendar padat

Code-only: no new files, no SQL, no runner change. One line per staff, the whole month fits a desktop screen, the date row and staff names stay visible while scrolling, and the month picker and legend share one bar. `data-fm-auto` in `fm.js` now also submits when a month input changes.

## V2.210 Kehadiran: Grafik nama pertama

Code-only: no new files, no SQL, no runner change. Grafik shows first names only (`FmAttPro::firstNames`): common prefixes such as Abdul or Ahmad keep the next word, and staff who would share a name get one more word. The full name is in the tooltip. Month picker and totals share one bar.

## V2.211 Kehadiran: Grafik trend dan KPI padat

Code-only: no new files, no SQL, no runner change. Trend harian and Penanda aras KPI sit side by side in shorter panels on desktop, and the data table has tighter rows. Grafik names now come from the staff record field Nama pertama (`FmAttPro::staffFirst`); an empty field falls back to the shortened full name, and two staff with the same first name get their username added.

## V2.212 Kehadiran: susun atur Kelulusan

Code-only: no new files, no SQL, no runner change. Four panels with a count bar on top. Record issues are grouped by day (latest open, first names link to that staff on Harian) and are no longer cut off at 100 rows. The late list fits without sideways scrolling.

## V2.213 Kehadiran: susun atur Tetapan

Code-only: no new files, no SQL, no runner change. The menu sits on the left and only the chosen section shows on the right (`attendance.php?t=tetapan&s=...`). Each settings form saves its own fields (`FmAttPro::saveSettingsPart`) and leaves the others as stored. The OpenStreetMap map now loads only in Lokasi tag (GPS). Staff tables have a name search.

## V2.214 Kehadiran: menu Tetapan berikon

Code-only: no new files, no SQL, no runner change. The Tetapan menu is now an icon bar directly under the attendance tabs, with the chosen section full width below it.

## V2.215 Kehadiran: Lokasi cawangan dalam Tetapan

Code-only: no new files, no SQL, no runner change. The branch Check In location form moved from the main Tetapan page (Syarikat & Cawangan) to Kehadiran > Tetapan > Lokasi tag (GPS), beside the map. Stored values (`geo:<branch id>` in fm_v2_settings) are unchanged.

## V2.216 Kehadiran: peta ikut cawangan yang dipilih

Code-only: no new files, no SQL, no runner change (fm-map.js content changes). Selecting a branch row in Lokasi tag (GPS) moves the map to that branch; "Papar semua di peta" shows all again.

## V2.217 Kehadiran: edit cuti dan ikon tindakan

Code-only: no new files, no SQL, no runner change. The holiday list (Tetapan > Lain-lain) has edit and delete icons; delete asks in a warning pop-up. Changing the date moves the record and refuses a date that already has a holiday.

## V2.218 Kehadiran: penapis Papan dan Harian

Code-only: no new files, no SQL, no runner change. Papan and Harian filter by branch, staff name and status (the summary cards / chips are the status filter). Filters live in the URL, so Papan keeps them on its one-minute refresh.

## V2.220 Kedatangan: bar tapisan padat

Code-only: no new files, no SQL, no runner change. The Kedatangan filters are one slim bar that applies by itself (date with previous/next day, branch, name, Reset), with the Hadir and Tidak hadir counts on the same line.

## V2.219 Kedatangan: satu kad setiap staf

Code-only: no new files, no SQL, no runner change. The Check In / Check Out section shows one card per staff member for the day: first Check In, last Check Out, branch, a map link and distance, the two selfies (pressing one opens the large picture), and rest or repeat punches below. Edit and delete are icons that open the existing pop-ups. The branch filter keeps a staff member's whole day when any punch was at that branch. Photos are still served to the owner only.

## V2.221 Laporan HR: gaji, OT, cuti dan KWSP + SOCSO + EIS

Code-only: no new files, no SQL, no runner change. Owner-only, read-only page `attendance.php?t=laporan` (menu Laporan > Laporan HR) with `v=gaji|ot|cuti|caruman`, CSV and print. KWSP, SOCSO and EIS share one page. Amounts are calculated live from the Gaji tab (`FmAttPay`) and the staff record (birth date, nationality); nothing is stored. Rates live in `FmStatutory` (private/attendance.php): KWSP Third Schedule from October 2025, SOCSO/EIS ceiling RM6,000, Lindung 24 Jam from June 2026. Lindung is always counted for foreign workers and only counted for citizens when the box is ticked, because opt-outs are not recorded. Update `FmStatutory` when the official tables change.

## V2.222 Kehadiran: kesan hover pada menu

Code-only (CSS): no new files, no SQL, no runner change. Tetapan icon buttons keep their normal shape; only the hovered one gets corners in the icon's colour that close into a full glowing frame; the Kehadiran and Laporan HR tab bars close a yellow frame around the tab. Respects reduced motion.

## V2.223 Semua tab atas seperti Kehadiran

Code-only (CSS): no new files, no SQL, no runner change. Every top tab bar (`fm-rtabs`, `fm-slr-tabs`, `fm-tabbar`: Repair, Waranti, Opay, Cuti, Advance, Claim, staff profile, Tetapan, item page, sales reports) uses the same pill bar and hover as the Kehadiran tabs. Status filters and date pickers keep their own style.

## V2.227 Ringkasan kewangan: butang tempoh seperti tab Kehadiran

Code-only: no new files, no SQL, no runner change. The period buttons use the shared pill bar and hover. The branch dropdown now applies by itself through `fm.js` (its inline `onchange` was blocked by the CSP).

## V2.228 Graf dan bar laporan

Code-only: no new files, no SQL, no runner change. The CSP (`style-src 'self'`) blocks `style="..."` attributes, so chart heights, bar widths and heatmap colours never showed. They are now `data-fm-style="..."`, applied by `fm.js` for a fixed list of properties. The CSP is unchanged. Do not use `style="..."` or inline `on...=` handlers in pages.

## V2.234/V2.235 Rekod HR staf dan Surat HR digital

No new public files. Adds `sql/testing-staff-hr.sql` (`db88c8ff…c351`; 9 columns on `fm_v2_staff_profiles` plus `fm_v2_staff_exp`, `fm_v2_staff_timeline`, `fm_v2_staff_cases`) and `sql/testing-staff-letters.sql` (`056fd6a0…7d87`; `fm_v2_staff_letters`), both never run by the runner. The runner accepts exactly the previous reviewed SQL set plus these two, and its read-only DB preflight checks the new columns and tables. Import the two SQL files manually first (hr, then letters), reinstall the runner by hand and confirm `grep -c testing-staff-letters.sql ~/fixmobile-deploy/sync-php.sh` prints 1, then `--check`, `--apply`. Letters are generated from templates filled from the staff profile; no AI or outside service is used.

## V2.262 Syif bergilir ikut minggu

No new public files. Adds `sql/testing-attendance-rot.sql` (`0acc2674…e6bb`; table `fm_v2_att_cycle` and column `fm_v2_att_staff.rot_start`), never run by the runner. The runner accepts exactly the previous reviewed SQL set plus this file, and its read-only DB preflight checks the table and column. Import the SQL manually first, reinstall the runner by hand and confirm `grep -c testing-attendance-rot.sql ~/fixmobile-deploy/sync-php.sh` prints 1, then `--check`, `--apply`. Code is safe before the SQL is imported (no rotation, no error).

## V2.264 Senarai gaji bulanan

No new public files and no new SQL. Adds tab `attendance.php?t=senarai` (owner only): switches for deducting KWSP/SOCSO/EIS from net pay, Point staf commission (tickets, Opay, hydrogel) added to pay with an owner override, and Sah / Buka semula (month lock). All state lives in `fm_v2_settings` (`payded`, `paycomm:YYYY-MM:uid`, `payrun:YYYY-MM:uid`), so the runner file list and SQL set are unchanged. Code-only: cron deploys after the pin.

## V2.265 OT daripada Kehadiran sahaja

Code-only, no SQL, no new files. OT with status "menunggu" is never paid (the `ot_require_approval` setting is now always in force; its checkbox is replaced by a note). Only OT approved in Kehadiran > Kelulusan counts in pay and Senarai gaji (OT column shows approved and pending minutes). New OT claims in Overtime & claim are closed (tab removed, `kind=ot` refused); existing OT claims stay visible and can still be approved, paid or rejected.

## V2.266 Kadar gaji tersalah jenis

Code-only, no SQL, no new files. `FmAttPay::suspect()` flags rates that look like a monthly salary typed under another type (daily over RM500, hourly over RM100, weekly over RM3,000). If the staff profile has a salary the pay is treated as Bulanan automatically; otherwise Senarai gaji shows a warning and Sah is blocked. Saving such a rate in the Kadar pop-up is refused.

## V2.267 Senarai gaji padat

Code-only (PHP + CSS), no SQL, no new files. Senarai gaji shows the first name from the staff record (`FmAttPro::staffFirst`), drops the branch column (kept in the name tooltip), uses icon buttons (Sah, Edit, Buka semula) and fits the screen without sideways scrolling.

## V2.268 - Senarai gaji: data di tengah, lajur Lewat, warna

Kehadiran > Senarai gaji: semua data dijajarkan di tengah, lajur Lewat baharu (tolakan lewat masuk, merah) dipisahkan daripada Potongan, nilai tolakan berwarna merah, dan butang ikon berwarna (Sah hijau, Edit kuning, Buka semula biru). Gaji yang disahkan menyimpan kunci `l` (lewat); rekod lama tanpa `l` papar Lewat kosong dan jumlah dalam Potongan. Kod sahaja, tiada SQL.

## V2.269 - Senarai gaji: pop-up pecahan potongan

Klik angka Potongan dalam Kehadiran > Senarai gaji untuk buka pop-up pecahan: tidak hadir, cuti tanpa gaji, lewat, advance, KWSP/SOCSO/Lindung/EIS pekerja (dengan status suis) dan caruman majikan. Gaji yang sudah disahkan papar angka yang dikunci sahaja. Kod sahaja, tiada SQL.

## V2.270 - Senarai gaji padat

Bahagian atas Kehadiran > Senarai gaji dipadatkan: penapis dan suis KWSP/SOCSO/EIS dalam satu bar, jumlah gaji bersih, disahkan dan Sah semua dalam satu baris. Pop-up pecahan potongan juga dipadatkan. Kod sahaja, tiada SQL.

## V2.271 - Senarai gaji: lajur Staf di kiri

Hanya nama staf dijajarkan ke kiri; semua lajur data lain kekal di tengah. CSS sahaja, tiada SQL.

## V2.272 - Senarai gaji: pop-up butiran komisen

Klik angka Komisen dalam Senarai gaji untuk lihat pecahan Point staf ikut hari (tiket dan nombor tiket, Opay, hydrogel), komisen automatik, pembetulan owner dan jumlah dalam gaji; butang Betulkan komisen terus dari pop-up. Gaji disahkan papar jumlah dikunci. Kod sahaja, tiada SQL.

## V2.273 - Slip gaji

Selepas owner menekan Sah, butang Slip gaji muncul untuk staf itu di Kehadiran > Senarai gaji (attendance.php?t=slip&m=YYYY-MM&uid=N, owner sahaja). Staf melihat slip sendiri di Kedatangan saya > Slip gaji (attendance.php?t=slip): hanya bulan yang sudah disahkan dan hanya akaun sendiri (uid diambil daripada sesi, bukan URL). Angka slip ikut gaji yang dikunci; boleh dicetak. Kod sahaja, tiada SQL.

## V2.274 - Senarai gaji: tukar gaji pokok terus di butang Edit

Butang Edit di Senarai gaji kini ada Gaji pokok bulanan (dropdown tangga gaji; nilai semasa di luar tangga ditanda "semasa, bukan dalam tangga") bersama Komisen. Disimpan ke kadar Kehadiran dan profil staf melalui FmPayRun::saveBase (guna FmAttPay::save, ada audit). Ditolak jika gaji bulan itu sudah disahkan atau jenis gaji bukan bulanan. Kod sahaja, tiada SQL.

## V2.275 - Imbuhan sasaran point repair

Senarai gaji ada butang Imbuhan sasaran: owner tetapkan sasaran point repair sebulan dan imbuhan RM bagi Tahap 1 dan Tahap 2 (disimpan dalam fm_v2_settings sebagai imb:<tahap>:t dan imb:<tahap>:rm; 0 = mati). Staf yang jumlah point tiket dibayar sebulan mencapai sasaran mendapat imbuhan tetap yang ditambah ke Komisen dalam gaji (di atas komisen automatik atau pembetulan owner). Pop-up butiran komisen menunjukkan baris imbuhan dan jumlah komisen dan imbuhan. Kod sahaja, tiada SQL.

## V2.276 - Imbuhan di kad Total Servis (Point staf)

Kad Total Servis di Point staf > butiran bulanan staf kini ada baris Imbuhan sasaran (point semasa / sasaran Tahap staf dan jumlah RM), sumber sama dengan Senarai gaji. Jumlah imbuhan sudah masuk ke Komisen dalam gaji (V2.275). Kod sahaja, tiada SQL.

## V2.340 Log audit seluruh sistem

No new runtime files (class `FmAudit` is in `private/auth.php`, the viewer is a new tab in `private/layout.php` Tetapan > Log audit, owner only). **New SQL** `app/v2.03/sql/testing-audit.sql` (sha256 `5a7bda965a80b62ef8e46abf2a9e55c2556504e3143a775f1762d88af897bf53`): creates `fm_v2_audit_log` (append only; no screen edits or deletes rows). **Runner change:** hash line `expected_audit_sql` (rollback to the previous set still allowed), read-only preflight `AUDIT LOG DB PREFLIGHT OK`, and `tests/audit.php` added to the release file list and the test list. The runner must be reinstalled. Until the SQL is imported, the site keeps working: audit writes fail silently (error_log only) and the tab shows "Jadual log audit belum sedia".

## V2.344 Sebut harga pelanggan

New public page `public/quotation.php` (added to the runner's public, entries and release-file lists) and new runtime file `private/quotation.php` (class `FmQuotations`, added to the private allowlist). **New SQL** `app/v2.03/sql/testing-quotation.sql` (sha256 `4bf6e0680e2b6c6ea97bff9928f49b29458cc3470ed1cd0e84c4ce919d36597a`): creates `fm_v2_quotations` and `fm_v2_quotation_items`; apply manually after `testing-audit.sql`. **Runner change:** `expected_quote_sql` hash line, `quote_schema` flag and read-only preflight, `tests/quotation.php` added to the test loop. Staff request from their own branch; owner and Management (admin) issue, update, close and print. Nothing here opens Repair ticket editing. Menu key `q` (Sebut harga) added to Tetapan > Menu.
