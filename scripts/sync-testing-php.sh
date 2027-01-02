#!/usr/bin/env bash
# Reviewed local runner. Never execute a replacement runner from a fetched release.
set -euo pipefail
umask 077
export PATH=/usr/local/bin:/usr/bin:/bin
mode=${1:---check}
[[ $# -le 1 && ( "$mode" == --check || "$mode" == --apply ) ]] || exit 2
stop(){ echo "STOP: $*" >&2; exit 1; }
[[ "$HOME" == /home/fixmobil ]] || stop 'unexpected hosting account'
repo="$HOME/repositories/fixmobile"
dest="$HOME/public_html/dev-fixmobile"
state="$HOME/fixmobile-deploy"
runtime="$repo/app/v2.03/private"
for d in "$repo" "$dest" "$state" "$runtime" "$runtime/sessions"; do
  [[ -d "$d" && $(realpath "$d") == "$d" ]] || stop "unsafe directory $d"
done
[[ $(stat -c %a "$state") == 700 ]] || stop 'unsafe deployment state permissions'
[[ -f "$runtime/config.local.json" && ! -L "$runtime/config.local.json" ]] || stop 'missing private configuration'
[[ $(stat -c %a "$runtime/config.local.json") == 600 && $(stat -c %a "$runtime/sessions") == 700 ]] || stop 'unsafe runtime permissions'
[[ ! -L "$state/php.lock" ]] || stop 'unsafe lock'
exec 9>"$state/php.lock"
flock -n 9 || { echo 'SKIP: another PHP sync is running'; exit 0; }
# The deleted HTML job must not return.
if crontab -l 2>/dev/null | grep -Fq 'fixmobile-deploy/sync.sh'; then stop 'old HTML Cron still active'; fi
[[ -f "$dest/.htaccess" && ! -L "$dest/.htaccess" ]] || stop 'missing access rules'
# V2.61: Directory Privacy (Basic Auth) is no longer required (owner removed it; iPhone kept prompting). The application login is the only
# access control; the hostname restriction below and the unauthenticated access check stay mandatory.
grep -Fq 'RewriteCond %{HTTP_HOST} !^dev\.fixmobile\.my$ [NC]' "$dest/.htaccess" || stop 'missing testing hostname restriction'
grep -Fq 'RewriteRule ^ - [F,L]' "$dest/.htaccess" || stop 'missing hostname denial'
public=(index.php dashboard.php staff.php logout.php repair.php inventory.php advance.php pos.php claim.php complaint.php leave.php attendance.php setup.php akaun.php point.php quotation.php style.css fm.js leaflet.js leaflet.css fm-map.js)
entries=(index.php dashboard.php staff.php logout.php repair.php inventory.php advance.php pos.php claim.php complaint.php leave.php attendance.php setup.php akaun.php point.php quotation.php)
# repair.php (V2.05), inventory.php (V2.08), advance.php (V2.14), fm.js (V2.14.2), pos.php (V2.17) claim.php (V2.60) and complaint.php (V2.70) and leave.php (V2.151) may be absent before their first deploy, but never a link.
for f in "${public[@]}"; do
  if [[ ( "$f" == repair.php || "$f" == inventory.php || "$f" == advance.php || "$f" == fm.js || "$f" == pos.php || "$f" == claim.php || "$f" == complaint.php || "$f" == leave.php || "$f" == attendance.php || "$f" == setup.php || "$f" == akaun.php || "$f" == point.php || "$f" == quotation.php || "$f" == leaflet.js || "$f" == leaflet.css || "$f" == fm-map.js ) && ! -e "$dest/$f" && ! -L "$dest/$f" ]]; then continue; fi
  [[ -f "$dest/$f" && ! -L "$dest/$f" ]] || stop "unsafe live file $f"
done
access_check(){
  local host f status ok
  for host in https://dev.fixmobile.my https://fixmobile.my/dev-fixmobile; do
    for f in "${entries[@]}"; do
      status=$(curl -sS --connect-timeout 8 --max-time 15 -o /dev/null -w '%{http_code}' "$host/$f") || return 1
      # Without a session only the login pages (index.php staff, akaun.php customer) may answer 200; every other entry must redirect to login or deny.
      if [[ "$f" == index.php || "$f" == akaun.php ]]; then ok='^(200|301|302|303|401|403)$'; else ok='^(301|302|303|401|403|405)$'; fi
      [[ "$status" =~ $ok ]] || { echo "Access check $host/$f: $status" >&2; return 1; }
    done
  done
}
access_check || stop 'unauthenticated access check failed'
php=/opt/cpanel/ea-php84/root/usr/bin/php
[[ -x "$php" ]] || php=$(command -v php)
"$php" -r 'exit(PHP_VERSION_ID >= 80400 && PHP_VERSION_ID < 80500 && extension_loaded("pdo_mysql") ? 0 : 1);' || stop 'PHP 8.4 CLI with pdo_mysql required'
cd "$repo"
[[ $(git remote get-url origin) == git@github-fixmobile:abedinauto/fixmobile.git ]] || stop 'unexpected repository'
GIT_SSH_COMMAND='ssh -o BatchMode=yes -o StrictHostKeyChecking=yes' git fetch --no-tags --quiet origin main
head=$(git rev-parse FETCH_HEAD)
release=$(git show "$head:docs/testing-php-approved-commit.txt")
[[ "$release" =~ ^[0-9a-f]{40}$ ]] || stop 'invalid release pin'
git merge-base --is-ancestor "$release" "$head" || stop 'release not in main history'
base=app/v2.03
# No automatic schema changes or new routes. A new allowlist needs a reviewed runner.
expected_public=$(printf '%s\n' "${public[@]}" | sort)
actual_public=$(git ls-tree -r --name-only "$release" "$base/public/" | sed "s|^$base/public/||" | sort)
[[ "$actual_public" == "$expected_public" ]] || stop 'public file set changed; review runner'
expected_private=$(printf '%s\n' auth.php staff.php layout.php create-user.php configure-testing.php add-passcode-key.php repair.php repair-pages.php inventory.php inventory-pages.php pos.php account-setup.php attendance.php attendance-pages.php points.php quotation.php | sort)
actual_private=$(git ls-tree -r --name-only "$release" "$base/private/" | sed "s|^$base/private/||" | sort)
[[ "$actual_private" == "$expected_private" ]] || stop 'private file set changed; review runner'
# SQL is never run by this runner. Only these reviewed files (applied manually) are accepted.
expected_sql=$(printf '%s\n' "50d4aa8a82b77f01f0406643941444122faab0a0f4922cecefd97832945d6582  testing-auth.sql" "c13025d7ee11ebcc9d071beb3c97f2590d2571820c8016aa28e924e36bcf92c5  testing-defect.sql" "85c18a2de63164f5c67c2005ed2e6ca1188cbe68d69007189d7a77829a9130b2  testing-inventory.sql" "f9044ff1bab3c25a30163f5bf7e23d385009a44a628c0a1d6b47d212c2569627  testing-item-master.sql" "6003a85aaf05a74c80a823fe0033d71ffc239b4cc2f641ab9579023aa3637e16  testing-items.sql" "f68c4a26b4d0687bfc0f2a9c4f9f3e989ed33757d64b52b1400376d3c95aa66c  testing-pos.sql" "c0851e68f815b7819d2458eae9ffe39ff3d7848dddde5fabf39a51e7d10e495c  testing-repair-flow.sql" "d0692141765cf239d3792c3857e172c099282beff9f1ff168f8635ce7d630e8a  testing-repair.sql" "b03a9ca3129c95cc16034e76cac129452afc6af60fe3369725e2d78f4aa0c2d9  testing-staff-positions.sql" "c34c3d1a4015ac73737b4903722d02c9a68c5af3fe6e7af14341125d5d14e7a4  testing-staff-profiles.sql" "931d9657093d8dcb1f01465c510960346af02cbd3cc40c92e28f462de49f03ea  testing-staff-record.sql" "0ee02d9b8ede28c08259dbc3830698dbaf8c20ba5e61cadd1cc9a36e971ff27a  testing-staff-requests.sql" "461a5e1b22ae168d6e4d8528976c36dc7ff7746b0d341a6cef575116388179af  testing-store.sql" "2dec681d6b03a03f433dbec8e839325ce416a2fcad071e23e85dc82460942fdd  testing-warranty.sql")
actual_sql=$(for s in $(git ls-tree -r --name-only "$release" "$base/sql/" | sort); do printf '%s  %s\n' "$(git show "$release:$s" | sha256sum | cut -d' ' -f1)" "${s##*/}"; done)
# Permit the previous approved schema for rollback, or exactly the reviewed stock-intake schema.
expected_intake_sql=$(printf '%s\n' "$expected_sql" "6fc2039c5a6f49a739f5ff2380f7f16b106a3cf4e5d3e954e667a74d49652dc9  testing-purchase-invoices.sql" | sort -k2)
expected_supplier_sql=$(printf '%s\n' "$expected_intake_sql" "c263b69e48fba9af25046e55e6600fa2dd770785875ca525924fd7290b615782  testing-suppliers.sql" | sort -k2)
expected_partwarranty_sql=$(printf '%s\n' "$expected_supplier_sql" "2eaca187847ac88c317f5674e08e8c7986437317bfe35f7968271ac9c9a6a0f5  testing-part-warranty.sql" | sort -k2)
expected_branchprofile_sql=$(printf '%s\n' "$expected_partwarranty_sql" "2276ad2b7ce2f9143eb4096bffa6a0fe2921b1a809278d7981f667642ea47975  testing-branch-profile.sql" | sort -k2)
expected_purchasecost_sql=$(printf '%s\n' "$expected_branchprofile_sql" "4221bdb58760d12e99f21e63952a1f2c9a1a5f042f859c2561013f19c0bdaf3d  testing-purchase-cost.sql" | sort -k2)
expected_purchasenote_sql=$(printf '%s\n' "$expected_purchasecost_sql" "7c704ccdc62527c10e6dda893a474b97ae61f1ce19816b82823ab41215c43473  testing-purchase-note.sql" | sort -k2)
expected_claims_sql=$(printf '%s\n' "$expected_purchasenote_sql" "61aa63501d51c49de6f5cf2584bf828950e085d649eef6566c7292e439439e82  testing-staff-claims.sql" | sort -k2)
expected_receipt_sql=$(printf '%s\n' "$expected_claims_sql" "0d95c93b1795bfc2c574dbd203e8fe47141f38370cceb085dbefdb607ab395c7  testing-staff-claimreceipt.sql" | sort -k2)
expected_cashier_sql=$(printf '%s\n' "$expected_receipt_sql" "0cd5ba953a80cb57e561b4ff2a5731251ed8211e5bd771b03a55ffab0aa48c13  testing-sale-cashier.sql" | sort -k2)
expected_itemrefund_sql=$(printf '%s\n' "$expected_cashier_sql" "669c6b477d9bbddd610616de51e592fff8cb5de82eef200b4fad464bf1a45d31  testing-sale-itemrefund.sql" | sort -k2)
expected_bankreceipt_sql=$(printf '%s\n' "$expected_itemrefund_sql" "6cfe391cbd7884e041ebddc2a9120be049b589fd466e9952158d1789f75c2748  testing-repair-bankreceipt.sql" | sort -k2)
expected_setup_sql=$(printf '%s\n' "$expected_bankreceipt_sql" "477e4644f7ad6c841c35cc3c9b18ed658ee3ac728691070e9160481286cec736  testing-account-setup.sql" | sort -k2)
expected_complaints_sql=$(printf '%s\n' "$expected_setup_sql" "95581a97a9d5b49793de4e7eb69edc78be2ee0bfea53a2a8450aab0f5e04db7e  testing-complaints.sql" | sort -k2)
expected_names_sql=$(printf '%s\n' "$expected_complaints_sql" "13d160e66f7a601d6436a6854943bbe363250fc6ca1eb223c8ed2e58b9377c5f  testing-staff-names.sql" | sort -k2)
expected_leaves_sql=$(printf '%s\n' "$expected_names_sql" "86fc5e6ac564c561c9c869875242645334ecb2b0c05e62b0404dcb2e8c8f63b5  testing-leaves.sql" | sort -k2)
expected_expenses_sql=$(printf '%s\n' "$expected_leaves_sql" "25f94c09f405f79bb85478b2c382cbce56ac922d1ac46edb011162b0f8ca4bca  testing-expenses.sql" | sort -k2)
expected_pv_sql=$(printf '%s\n' "$expected_expenses_sql" "7cf6506550bf1527cda3e662e16f1c0d2bb48167b687c7774f400746f056d735  testing-expenses-pv.sql" | sort -k2)
expected_cashdep_sql=$(printf '%s\n' "$expected_pv_sql" "16b793b84f0ebd9bbc7647fdc06b15434ccdac02a2b0d23afaf2d44b4edc7436  testing-cash-deposit.sql" | sort -k2)
expected_attendance_sql=$(printf '%s\n' "$expected_cashdep_sql" "3d10547d6f766dde6dfc3b00e73e73db8882bd4a6cad346daa3939d08e2fc203  testing-attendance.sql" | sort -k2)
expected_clock_sql=$(printf '%s\n' "$expected_attendance_sql" "5c37ef3f866a52db0b5bbdee4a4310e147602c69936c9abb1bcbc0c0223883bf  testing-attendance-clock.sql" | sort -k2)
expected_pro_sql=$(printf '%s\n' "$expected_clock_sql" "19eb03b0521fab8f80b6728c97d01e269cb7a2e923799e2fdc0c8bf4860d8b1b  testing-attendance-pro.sql" | sort -k2)
expected_comm_sql=$(printf '%s\n' "$expected_pro_sql" "5930b8c5cde54b0965539433a8265d81c54ea96c8b5421f55e87d03b02ad8ed5  testing-attendance-comm.sql" | sort -k2)
expected_loc_sql=$(printf '%s\n' "$expected_comm_sql" "0f68e4d6ec7238bce613ec13bab841ce08df5e69375208710de115a2ae7a23eb  testing-attendance-loc.sql" | sort -k2)
expected_hr_sql=$(printf '%s\n' "$expected_loc_sql" "db88c8ff0717f92997e104b22355e5658b66b4281c24b1fed063bb15c262c351  testing-staff-hr.sql" "056fd6a0c08bb7599390cbbc07b3250c373f4ae07d28ad3142b55952aab57d87  testing-staff-letters.sql" | sort -k2)
expected_rot_sql=$(printf '%s\n' "$expected_hr_sql" "0acc2674b3b90d0de6a5d144150da4d8da78e1ddeec70ee3980318958201e6bb  testing-attendance-rot.sql" | sort -k2)
expected_points_sql=$(printf '%s\n' "$expected_rot_sql" "21a1bf1ffcd1fe20314fc1dd0d9d605fe06106b67a8c33fd3345b227a4897e6a  testing-points.sql" | sort -k2)
expected_profile_sql=$(printf '%s\n' "$expected_points_sql" "22eaacfa6ad9e3d54850295245093576554f54ee676feff9f1ee84720218fe2b  testing-profile.sql" | sort -k2)
expected_audit_sql=$(printf '%s\n' "$expected_profile_sql" "5a7bda965a80b62ef8e46abf2a9e55c2556504e3143a775f1762d88af897bf53  testing-audit.sql" | sort -k2)
expected_quote_sql=$(printf '%s\n' "$expected_audit_sql" "4bf6e0680e2b6c6ea97bff9928f49b29458cc3470ed1cd0e84c4ce919d36597a  testing-quotation.sql" | sort -k2)
intake_schema=0
supplier_schema=0
partwarranty_schema=0
branchprofile_schema=0
purchasecost_schema=0
purchasenote_schema=0
claims_schema=0
receipt_schema=0
cashier_schema=0
itemrefund_schema=0
bankreceipt_schema=0
setup_schema=0
complaints_schema=0
names_schema=0
leaves_schema=0
expenses_schema=0
pv_schema=0
cashdep_schema=0
attendance_schema=0
clock_schema=0
pro_schema=0
comm_schema=0
loc_schema=0
rot_schema=0
hr_schema=0
points_schema=0
profile_schema=0
audit_schema=0
quote_schema=0
if [[ "$actual_sql" == "$expected_quote_sql" ]]; then
  quote_schema=1
fi
if [[ "$actual_sql" == "$expected_audit_sql" || "$actual_sql" == "$expected_quote_sql" ]]; then
  audit_schema=1
fi
if [[ "$actual_sql" == "$expected_profile_sql" || "$actual_sql" == "$expected_audit_sql" || "$actual_sql" == "$expected_quote_sql" ]]; then
  profile_schema=1
fi
if [[ "$actual_sql" == "$expected_points_sql" || "$actual_sql" == "$expected_profile_sql" || "$actual_sql" == "$expected_audit_sql" || "$actual_sql" == "$expected_quote_sql" ]]; then
  points_schema=1
  rot_schema=1
  hr_schema=1
  loc_schema=1
  comm_schema=1
  pro_schema=1
  clock_schema=1
  attendance_schema=1
  cashdep_schema=1
  pv_schema=1
  expenses_schema=1
  leaves_schema=1
  names_schema=1
  complaints_schema=1
  setup_schema=1
  bankreceipt_schema=1
  itemrefund_schema=1
  cashier_schema=1
  receipt_schema=1
  claims_schema=1
  purchasenote_schema=1
  purchasecost_schema=1
  branchprofile_schema=1
  partwarranty_schema=1
  supplier_schema=1
  intake_schema=1
elif [[ "$actual_sql" == "$expected_rot_sql" ]]; then
  rot_schema=1
  hr_schema=1
  loc_schema=1
  comm_schema=1
  pro_schema=1
  clock_schema=1
  attendance_schema=1
  cashdep_schema=1
  pv_schema=1
  expenses_schema=1
  leaves_schema=1
  names_schema=1
  complaints_schema=1
  setup_schema=1
  bankreceipt_schema=1
  itemrefund_schema=1
  cashier_schema=1
  receipt_schema=1
  claims_schema=1
  purchasenote_schema=1
  purchasecost_schema=1
  branchprofile_schema=1
  partwarranty_schema=1
  supplier_schema=1
  intake_schema=1
elif [[ "$actual_sql" == "$expected_hr_sql" ]]; then
  hr_schema=1
  loc_schema=1
  comm_schema=1
  pro_schema=1
  clock_schema=1
  attendance_schema=1
  cashdep_schema=1
  pv_schema=1
  expenses_schema=1
  leaves_schema=1
  names_schema=1
  complaints_schema=1
  setup_schema=1
  bankreceipt_schema=1
  itemrefund_schema=1
  cashier_schema=1
  receipt_schema=1
  claims_schema=1
  purchasenote_schema=1
  purchasecost_schema=1
  branchprofile_schema=1
  partwarranty_schema=1
  supplier_schema=1
  intake_schema=1
elif [[ "$actual_sql" == "$expected_loc_sql" ]]; then
  loc_schema=1
  comm_schema=1
  pro_schema=1
  clock_schema=1
  attendance_schema=1
  cashdep_schema=1
  pv_schema=1
  expenses_schema=1
  leaves_schema=1
  names_schema=1
  complaints_schema=1
  setup_schema=1
  bankreceipt_schema=1
  itemrefund_schema=1
  cashier_schema=1
  receipt_schema=1
  claims_schema=1
  purchasenote_schema=1
  purchasecost_schema=1
  branchprofile_schema=1
  partwarranty_schema=1
  supplier_schema=1
  intake_schema=1
elif [[ "$actual_sql" == "$expected_comm_sql" ]]; then
  comm_schema=1
  pro_schema=1
  clock_schema=1
  attendance_schema=1
  cashdep_schema=1
  pv_schema=1
  expenses_schema=1
  leaves_schema=1
  names_schema=1
  complaints_schema=1
  setup_schema=1
  bankreceipt_schema=1
  itemrefund_schema=1
  cashier_schema=1
  receipt_schema=1
  claims_schema=1
  purchasenote_schema=1
  purchasecost_schema=1
  branchprofile_schema=1
  partwarranty_schema=1
  supplier_schema=1
  intake_schema=1
elif [[ "$actual_sql" == "$expected_clock_sql" ]]; then
  clock_schema=1
  attendance_schema=1
  cashdep_schema=1
  pv_schema=1
  expenses_schema=1
  leaves_schema=1
  names_schema=1
  complaints_schema=1
  setup_schema=1
  bankreceipt_schema=1
  itemrefund_schema=1
  cashier_schema=1
  receipt_schema=1
  claims_schema=1
  purchasenote_schema=1
  purchasecost_schema=1
  branchprofile_schema=1
  partwarranty_schema=1
  supplier_schema=1
  intake_schema=1
elif [[ "$actual_sql" == "$expected_attendance_sql" ]]; then
  attendance_schema=1
  cashdep_schema=1
  pv_schema=1
  expenses_schema=1
  leaves_schema=1
  names_schema=1
  complaints_schema=1
  setup_schema=1
  bankreceipt_schema=1
  itemrefund_schema=1
  cashier_schema=1
  receipt_schema=1
  claims_schema=1
  purchasenote_schema=1
  purchasecost_schema=1
  branchprofile_schema=1
  partwarranty_schema=1
  supplier_schema=1
  intake_schema=1
elif [[ "$actual_sql" == "$expected_cashdep_sql" ]]; then
  cashdep_schema=1
  pv_schema=1
  expenses_schema=1
  leaves_schema=1
  names_schema=1
  complaints_schema=1
  setup_schema=1
  bankreceipt_schema=1
  itemrefund_schema=1
  cashier_schema=1
  receipt_schema=1
  claims_schema=1
  purchasenote_schema=1
  purchasecost_schema=1
  branchprofile_schema=1
  partwarranty_schema=1
  supplier_schema=1
  intake_schema=1
elif [[ "$actual_sql" == "$expected_pv_sql" ]]; then
  pv_schema=1
  expenses_schema=1
  leaves_schema=1
  names_schema=1
  complaints_schema=1
  setup_schema=1
  bankreceipt_schema=1
  itemrefund_schema=1
  cashier_schema=1
  receipt_schema=1
  claims_schema=1
  purchasenote_schema=1
  purchasecost_schema=1
  branchprofile_schema=1
  partwarranty_schema=1
  supplier_schema=1
  intake_schema=1
elif [[ "$actual_sql" == "$expected_expenses_sql" ]]; then
  expenses_schema=1
  leaves_schema=1
  names_schema=1
  complaints_schema=1
  setup_schema=1
  bankreceipt_schema=1
  itemrefund_schema=1
  cashier_schema=1
  receipt_schema=1
  claims_schema=1
  purchasenote_schema=1
  purchasecost_schema=1
  branchprofile_schema=1
  partwarranty_schema=1
  supplier_schema=1
  intake_schema=1
elif [[ "$actual_sql" == "$expected_leaves_sql" ]]; then
  leaves_schema=1
  names_schema=1
  complaints_schema=1
  setup_schema=1
  bankreceipt_schema=1
  itemrefund_schema=1
  cashier_schema=1
  receipt_schema=1
  claims_schema=1
  purchasenote_schema=1
  purchasecost_schema=1
  branchprofile_schema=1
  partwarranty_schema=1
  supplier_schema=1
  intake_schema=1
elif [[ "$actual_sql" == "$expected_names_sql" ]]; then
  names_schema=1
  complaints_schema=1
  setup_schema=1
  bankreceipt_schema=1
  itemrefund_schema=1
  cashier_schema=1
  receipt_schema=1
  claims_schema=1
  purchasenote_schema=1
  purchasecost_schema=1
  branchprofile_schema=1
  partwarranty_schema=1
  supplier_schema=1
  intake_schema=1
elif [[ "$actual_sql" == "$expected_complaints_sql" ]]; then
  intake_schema=1
  supplier_schema=1
  partwarranty_schema=1
  branchprofile_schema=1
  purchasecost_schema=1
  purchasenote_schema=1
  claims_schema=1
  receipt_schema=1
  cashier_schema=1
  itemrefund_schema=1
  bankreceipt_schema=1
  setup_schema=1
  complaints_schema=1
elif [[ "$actual_sql" == "$expected_setup_sql" ]]; then
  intake_schema=1
  supplier_schema=1
  partwarranty_schema=1
  branchprofile_schema=1
  purchasecost_schema=1
  purchasenote_schema=1
  claims_schema=1
  receipt_schema=1
  cashier_schema=1
  itemrefund_schema=1
  bankreceipt_schema=1
  setup_schema=1
elif [[ "$actual_sql" == "$expected_bankreceipt_sql" ]]; then
  intake_schema=1
  supplier_schema=1
  partwarranty_schema=1
  branchprofile_schema=1
  purchasecost_schema=1
  purchasenote_schema=1
  claims_schema=1
  receipt_schema=1
  cashier_schema=1
  itemrefund_schema=1
  bankreceipt_schema=1
elif [[ "$actual_sql" == "$expected_itemrefund_sql" ]]; then
  intake_schema=1
  supplier_schema=1
  partwarranty_schema=1
  branchprofile_schema=1
  purchasecost_schema=1
  purchasenote_schema=1
  claims_schema=1
  receipt_schema=1
  cashier_schema=1
  itemrefund_schema=1
elif [[ "$actual_sql" == "$expected_cashier_sql" ]]; then
  intake_schema=1
  supplier_schema=1
  partwarranty_schema=1
  branchprofile_schema=1
  purchasecost_schema=1
  purchasenote_schema=1
  claims_schema=1
  receipt_schema=1
  cashier_schema=1
elif [[ "$actual_sql" == "$expected_receipt_sql" ]]; then
  intake_schema=1
  supplier_schema=1
  partwarranty_schema=1
  branchprofile_schema=1
  purchasecost_schema=1
  purchasenote_schema=1
  claims_schema=1
  receipt_schema=1
elif [[ "$actual_sql" == "$expected_claims_sql" ]]; then
  intake_schema=1
  supplier_schema=1
  partwarranty_schema=1
  branchprofile_schema=1
  purchasecost_schema=1
  purchasenote_schema=1
  claims_schema=1
elif [[ "$actual_sql" == "$expected_purchasenote_sql" ]]; then
  intake_schema=1
  supplier_schema=1
  partwarranty_schema=1
  branchprofile_schema=1
  purchasecost_schema=1
  purchasenote_schema=1
elif [[ "$actual_sql" == "$expected_purchasecost_sql" ]]; then
  intake_schema=1
  supplier_schema=1
  partwarranty_schema=1
  branchprofile_schema=1
  purchasecost_schema=1
elif [[ "$actual_sql" == "$expected_branchprofile_sql" ]]; then
  intake_schema=1
  supplier_schema=1
  partwarranty_schema=1
  branchprofile_schema=1
elif [[ "$actual_sql" == "$expected_partwarranty_sql" ]]; then
  intake_schema=1
  supplier_schema=1
  partwarranty_schema=1
elif [[ "$actual_sql" == "$expected_supplier_sql" ]]; then
  intake_schema=1
  supplier_schema=1
elif [[ "$actual_sql" == "$expected_intake_sql" ]]; then
  intake_schema=1
elif [[ "$actual_sql" != "$expected_sql" ]]; then
  stop 'SQL changed; manual migration review required'
fi
mkdir -p "$state/php-releases" "$state/backups"
for d in "$state/php-releases" "$state/backups"; do [[ $(realpath "$d") == "$d" ]] || stop 'unsafe state directory'; chmod 700 "$d"; done
work=$(mktemp -d "$state/php-releases/stage.XXXXXX")
backup=''
changed=0
old=''
cleanup(){
  local rc=$?
  trap - EXIT
  if (( rc != 0 && changed == 1 )); then
    set +e
    if [[ -n "$old" ]]; then ln -s "$old" "$work/rollback-link" && mv -Tf "$work/rollback-link" "$state/php-current"; else rm -f "$state/php-current"; fi
    for f in "${public[@]}"; do if [[ -e "$backup/$f.absent" ]]; then rm -f -- "$dest/$f"; else install -m 644 "$backup/$f" "$dest/$f.rollback.$$" && mv -Tf "$dest/$f.rollback.$$" "$dest/$f"; fi; done
    echo "ROLLBACK ATTEMPTED: $backup (verify browser)" >&2
  fi
  [[ ! -d "$work" ]] || rm -rf -- "$work"
  exit "$rc"
}
trap cleanup EXIT
mkdir -p "$work/app/public" "$work/app/private" "$work/app/tests" "$work/wrappers"
files=(public/index.php public/dashboard.php public/staff.php public/logout.php public/repair.php public/inventory.php public/advance.php public/pos.php public/claim.php public/complaint.php public/leave.php public/attendance.php public/setup.php public/akaun.php public/point.php public/quotation.php public/style.css public/fm.js public/leaflet.js public/leaflet.css public/fm-map.js private/auth.php private/staff.php private/layout.php private/repair.php private/repair-pages.php private/inventory.php private/inventory-pages.php private/pos.php private/account-setup.php private/attendance.php private/attendance-pages.php private/points.php private/quotation.php tests/unit.php tests/staff.php tests/navigation.php tests/repair.php tests/inventory.php tests/pos.php tests/setup.php tests/attendance-pro.php tests/points.php tests/audit.php tests/quotation.php)
# Every public entry wrapper must have its release file, or the page fails with HTTP 500.
for f in "${entries[@]}"; do [[ " ${files[*]} " == *" public/$f "* ]] || stop "release file list missing public/$f"; done
for f in "${files[@]}"; do
  [[ $(git ls-tree "$release" -- "$base/$f") == "100644 blob "* ]] || stop "unsafe release file $f"
  git show "$release:$base/$f" > "$work/app/$f"
  [[ -s "$work/app/$f" ]] || stop "empty release file $f"
  if [[ "$f" == *.php ]]; then "$php" -l "$work/app/$f" >/dev/null; fi
done
for f in unit staff navigation repair inventory pos setup attendance-pro points audit quotation; do "$php" "$work/app/tests/$f.php"; done
# Read-only DB preflight using current local secrets; never copy them into release.
"$php" -r 'define("FM_RUNTIME_DIR", $argv[1]); require $argv[2]; try { $p=db(); $p->query("SELECT id FROM fm_v2_users LIMIT 0"); $p->query("SELECT bucket FROM fm_v2_login_limits LIMIT 0"); $p->query("SELECT branch_id FROM fm_v2_users LIMIT 0"); foreach (["fm_v2_branches","fm_v2_repairs","fm_v2_repair_history","fm_v2_parts","fm_v2_part_movements","fm_v2_repair_parts","fm_v2_repair_payments","fm_v2_service_packages","fm_v2_passcode_views","fm_v2_transfers","fm_v2_transfer_items","fm_v2_staff_profiles","fm_v2_positions","fm_v2_staff_requests","fm_v2_repair_assignments","fm_v2_sales","fm_v2_sale_items","fm_v2_sale_payments","fm_v2_items"] as $t) $p->query("SELECT 1 FROM $t LIMIT 0"); $p->query("SELECT package_id, assigned_to, due_at, customer_note, tech_notes, passcode_type, passcode_enc FROM fm_v2_repairs LIMIT 0"); $p->query("SELECT deducted FROM fm_v2_repair_parts LIMIT 0"); $p->query("SELECT kind, parent_id, warranty_days, warranty_extra_days, warranty_extra_sen, collected_at FROM fm_v2_repairs LIMIT 0"); $p->query("SELECT item_id, min_qty, defect_qty FROM fm_v2_parts LIMIT 0"); $p->query("SELECT sku, barcode, name, category, cost_sen, price_sen, brand, colour, point, pointshop, warranty_months, promo_sen, image, active FROM fm_v2_items LIMIT 0"); $p->query("SELECT postcode, state, appointed_date, allowance_sen, attendance_allowance_sen FROM fm_v2_staff_profiles LIMIT 0"); echo "DB PREFLIGHT OK\n"; } catch(Throwable $e){fwrite(STDERR,"DB PREFLIGHT FAILED\n");exit(1);}' "$runtime" "$work/app/private/auth.php"
# The new schema is checked read-only; never import or alter it from the runner.
if (( intake_schema )); then
  "$php" -r 'define("FM_RUNTIME_DIR", $argv[1]); require $argv[2]; try { $p=db(); $p->query("SELECT id,branch_id,supplier,invoice_no,invoice_date,dedupe_key,units,created_by,created_at,received_by,received_at FROM fm_v2_purchase_invoices LIMIT 0"); $p->query("SELECT id,invoice_id,part_id,item_id,sku,name,qty,movement_id FROM fm_v2_purchase_lines LIMIT 0"); foreach (["fm_v2_purchase_invoices","fm_v2_purchase_lines"] as $t) { $s=$p->prepare("SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?"); $s->execute([$t]); if (strcasecmp((string)$s->fetchColumn(),"InnoDB")!==0) throw new RuntimeException("engine"); } foreach ([["fm_v2_purchase_invoices","uq_fm_purchase_dedupe","dedupe_key"],["fm_v2_purchase_lines","uq_fm_purchase_movement","movement_id"],["fm_v2_purchase_lines","uq_fm_purchase_line","invoice_id,part_id"]] as [$t,$k,$cols]) { $s=$p->prepare("SELECT GROUP_CONCAT(COLUMN_NAME ORDER BY SEQ_IN_INDEX) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? AND INDEX_NAME=? AND NON_UNIQUE=0"); $s->execute([$t,$k]); if ($s->fetchColumn()!==$cols) throw new RuntimeException("unique key"); } echo "STOCK INTAKE DB PREFLIGHT OK\n"; } catch(Throwable $e){fwrite(STDERR,"STOCK INTAKE DB PREFLIGHT FAILED\n");exit(1);}' "$runtime" "$work/app/private/auth.php"
fi
# Supplier migration must already be applied manually; validate without modifying data.
if (( supplier_schema )); then
  "$php" -r 'define("FM_RUNTIME_DIR", $argv[1]); require $argv[2]; try { $p=db(); $p->query("SELECT id,name,name_key,contact_name,phone,email,address,created_by,created_at FROM fm_v2_suppliers LIMIT 0"); $s=$p->query("SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=\"fm_v2_suppliers\""); if(strcasecmp((string)$s->fetchColumn(),"InnoDB")!==0) throw new RuntimeException("engine"); $s=$p->query("SELECT GROUP_CONCAT(COLUMN_NAME ORDER BY SEQ_IN_INDEX) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=\"fm_v2_suppliers\" AND INDEX_NAME=\"uq_fm_supplier_name\" AND NON_UNIQUE=0"); if($s->fetchColumn()!=="name_key") throw new RuntimeException("unique key"); echo "SUPPLIER DB PREFLIGHT OK\n"; } catch(Throwable $e){fwrite(STDERR,"SUPPLIER DB PREFLIGHT FAILED\n");exit(1);}' "$runtime" "$work/app/private/auth.php"
fi
# Part-line warranty column must already be applied manually; validate without modifying data.
if (( partwarranty_schema )); then
  "$php" -r 'define("FM_RUNTIME_DIR", $argv[1]); require $argv[2]; try { $p=db(); $p->query("SELECT warranty_months FROM fm_v2_repair_parts LIMIT 0"); echo "PART WARRANTY DB PREFLIGHT OK\n"; } catch(Throwable $e){fwrite(STDERR,"PART WARRANTY DB PREFLIGHT FAILED\n");exit(1);}' "$runtime" "$work/app/private/auth.php"
fi
# Branch address/phone and Reg No columns must already be applied manually; validate without modifying data.
if (( branchprofile_schema )); then
  "$php" -r 'define("FM_RUNTIME_DIR", $argv[1]); require $argv[2]; try { $p=db(); $p->query("SELECT address, phone FROM fm_v2_branches LIMIT 0"); $p->query("SELECT name, value FROM fm_v2_settings LIMIT 0"); echo "BRANCH PROFILE DB PREFLIGHT OK\n"; } catch(Throwable $e){fwrite(STDERR,"BRANCH PROFILE DB PREFLIGHT FAILED\n");exit(1);}' "$runtime" "$work/app/private/auth.php"
fi
# Purchase-line cost columns must already be applied manually; validate without modifying data.
if (( purchasecost_schema )); then
  "$php" -r 'define("FM_RUNTIME_DIR", $argv[1]); require $argv[2]; try { $p=db(); $p->query("SELECT invoice_cost_sen, cost_mode, cost_before_sen, cost_after_sen, price_before_sen, price_after_sen FROM fm_v2_purchase_lines LIMIT 0"); echo "PURCHASE COST DB PREFLIGHT OK\n"; } catch(Throwable $e){fwrite(STDERR,"PURCHASE COST DB PREFLIGHT FAILED\n");exit(1);}' "$runtime" "$work/app/private/auth.php"
fi
# Invoice note column must already be applied manually; validate without modifying data.
if (( purchasenote_schema )); then
  "$php" -r 'define("FM_RUNTIME_DIR", $argv[1]); require $argv[2]; try { $p=db(); $p->query("SELECT note FROM fm_v2_purchase_invoices LIMIT 0"); echo "PURCHASE NOTE DB PREFLIGHT OK\n"; } catch(Throwable $e){fwrite(STDERR,"PURCHASE NOTE DB PREFLIGHT FAILED\n");exit(1);}' "$runtime" "$work/app/private/auth.php"
fi
# Overtime & claim table must already be applied manually; validate without modifying data.
if (( claims_schema )); then
  "$php" -r 'define("FM_RUNTIME_DIR", $argv[1]); require $argv[2]; try { $p=db(); $p->query("SELECT id,user_id,category,claim_date,start_time,end_time,minutes,amount_sen,reason,location,pay_method,status,decided_by,decided_at,decision_note,paid_by,paid_at,created_at FROM fm_v2_claims LIMIT 0"); $s=$p->query("SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=\"fm_v2_claims\""); if(strcasecmp((string)$s->fetchColumn(),"InnoDB")!==0) throw new RuntimeException("engine"); echo "CLAIMS DB PREFLIGHT OK\n"; } catch(Throwable $e){fwrite(STDERR,"CLAIMS DB PREFLIGHT FAILED\n");exit(1);}' "$runtime" "$work/app/private/auth.php"
fi
# Claim receipt column must already be applied manually; validate without modifying data.
if (( receipt_schema )); then
  "$php" -r 'define("FM_RUNTIME_DIR", $argv[1]); require $argv[2]; try { $p=db(); $p->query("SELECT receipt FROM fm_v2_claims LIMIT 0"); echo "CLAIM RECEIPT DB PREFLIGHT OK\n"; } catch(Throwable $e){fwrite(STDERR,"CLAIM RECEIPT DB PREFLIGHT FAILED\n");exit(1);}' "$runtime" "$work/app/private/auth.php"
fi
# Sale cashier column must already be applied manually; validate without modifying data.
if (( cashier_schema )); then
  "$php" -r 'define("FM_RUNTIME_DIR", $argv[1]); require $argv[2]; try { $p=db(); $p->query("SELECT cashier_id FROM fm_v2_sales LIMIT 0"); echo "SALE CASHIER DB PREFLIGHT OK\n"; } catch(Throwable $e){fwrite(STDERR,"SALE CASHIER DB PREFLIGHT FAILED\n");exit(1);}' "$runtime" "$work/app/private/auth.php" || stop 'sale cashier schema missing; import testing-sale-cashier.sql manually'
fi
# Sale item refunded_qty column must already be applied manually; validate without modifying data.
if (( itemrefund_schema )); then
  "$php" -r 'define("FM_RUNTIME_DIR", $argv[1]); require $argv[2]; try { $p=db(); $p->query("SELECT refunded_qty FROM fm_v2_sale_items LIMIT 0"); echo "SALE ITEM REFUND DB PREFLIGHT OK\n"; } catch(Throwable $e){fwrite(STDERR,"SALE ITEM REFUND DB PREFLIGHT FAILED\n");exit(1);}' "$runtime" "$work/app/private/auth.php" || stop 'sale item refund schema missing; import testing-sale-itemrefund.sql manually'
fi
# Repair bank_receipt column must already be applied manually; validate without modifying data.
if (( bankreceipt_schema )); then
  "$php" -r 'define("FM_RUNTIME_DIR", $argv[1]); require $argv[2]; try { $p=db(); $p->query("SELECT bank_receipt FROM fm_v2_repairs LIMIT 0"); $p->query("SELECT bank_receipt FROM fm_v2_sales LIMIT 0"); echo "BANK RECEIPT DB PREFLIGHT OK\n"; } catch(Throwable $e){fwrite(STDERR,"BANK RECEIPT DB PREFLIGHT FAILED\n");exit(1);}' "$runtime" "$work/app/private/auth.php" || stop 'bank receipt schema missing; import testing-repair-bankreceipt.sql manually'
fi
# Account-setup table must already be applied manually; validate without modifying data.
if (( setup_schema )); then
  "$php" -r 'define("FM_RUNTIME_DIR", $argv[1]); require $argv[2]; try { $p=db(); $p->query("SELECT user_id, token_hash, expires_at, requested_at, done_at FROM fm_v2_account_setup LIMIT 0"); echo "ACCOUNT SETUP DB PREFLIGHT OK\n"; } catch(Throwable $e){fwrite(STDERR,"ACCOUNT SETUP DB PREFLIGHT FAILED\n");exit(1);}' "$runtime" "$work/app/private/auth.php" || stop 'account setup schema not applied'
fi
# Staff first/last name columns must already be applied manually; validate without modifying data.
if (( names_schema )); then
  "$php" -r 'define("FM_RUNTIME_DIR", $argv[1]); require $argv[2]; try { $p=db(); $p->query("SELECT first_name, last_name FROM fm_v2_staff_profiles LIMIT 0"); echo "STAFF NAMES DB PREFLIGHT OK\n"; } catch(Throwable $e){fwrite(STDERR,"STAFF NAMES DB PREFLIGHT FAILED\n");exit(1);}' "$runtime" "$work/app/private/auth.php"
fi
# Complaints table must already be applied manually; validate without modifying data.
if (( complaints_schema )); then
  "$php" -r 'define("FM_RUNTIME_DIR", $argv[1]); require $argv[2]; try { $p=db(); $p->query("SELECT user_id, subject, message, attachment, status, owner_note FROM fm_v2_complaints LIMIT 0"); echo "COMPLAINTS DB PREFLIGHT OK\n"; } catch(Throwable $e){fwrite(STDERR,"COMPLAINTS DB PREFLIGHT FAILED\n");exit(1);}' "$runtime" "$work/app/private/auth.php"
fi
# Leave table must already be applied manually; validate without modifying data.
if (( leaves_schema )); then
  "$php" -r 'define("FM_RUNTIME_DIR", $argv[1]); require $argv[2]; try { $p=db(); $p->query("SELECT id,user_id,category,start_date,end_date,days,reason,status,decided_by,decided_at,decision_note,created_at FROM fm_v2_leaves LIMIT 0"); $s=$p->query("SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=\"fm_v2_leaves\""); if(strcasecmp((string)$s->fetchColumn(),"InnoDB")!==0) throw new RuntimeException("engine"); $p->query("SELECT user_id,year,category,days,updated_by,updated_at FROM fm_v2_leave_quota LIMIT 0"); echo "LEAVES DB PREFLIGHT OK\n"; } catch(Throwable $e){fwrite(STDERR,"LEAVES DB PREFLIGHT FAILED\n");exit(1);}' "$runtime" "$work/app/private/auth.php"
fi
# Expenses table must already be applied manually; validate without modifying data.
if (( expenses_schema )); then
  "$php" -r 'define("FM_RUNTIME_DIR", $argv[1]); require $argv[2]; try { $p=db(); $p->query("SELECT id,kind,branch_id,exp_date,exp_time,ref_no,category,supplier,amount_sen,status,money_from,pay_mode,note,receipt,created_by,created_at FROM fm_v2_expenses LIMIT 0"); $s=$p->query("SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=\"fm_v2_expenses\""); if(strcasecmp((string)$s->fetchColumn(),"InnoDB")!==0) throw new RuntimeException("engine"); echo "EXPENSES DB PREFLIGHT OK\n"; } catch(Throwable $e){fwrite(STDERR,"EXPENSES DB PREFLIGHT FAILED\n");exit(1);}' "$runtime" "$work/app/private/auth.php"
fi
# PV number column must already be applied manually; validate without modifying data.
if (( pv_schema )); then
  "$php" -r 'define("FM_RUNTIME_DIR", $argv[1]); require $argv[2]; try { $p=db(); $p->query("SELECT id,pv_no FROM fm_v2_expenses LIMIT 0"); echo "EXPENSES PV DB PREFLIGHT OK\n"; } catch(Throwable $e){fwrite(STDERR,"EXPENSES PV DB PREFLIGHT FAILED\n");exit(1);}' "$runtime" "$work/app/private/auth.php"
fi
# Cash Deposit table must already be applied manually; validate without modifying data.
if (( cashdep_schema )); then
  "$php" -r 'define("FM_RUNTIME_DIR", $argv[1]); require $argv[2]; try { $p=db(); $p->query("SELECT id,branch_id,sales_date,deposit_sen,balance_sen,note,bank_receipt,cdm_receipt FROM fm_v2_cash_deposits LIMIT 0"); echo "CASH DEPOSIT DB PREFLIGHT OK\n"; } catch(Throwable $e){fwrite(STDERR,"CASH DEPOSIT DB PREFLIGHT FAILED\n");exit(1);}' "$runtime" "$work/app/private/auth.php"
fi
# Attendance table must already be applied manually; validate without modifying data.
if (( attendance_schema )); then
  "$php" -r 'define("FM_RUNTIME_DIR", $argv[1]); require $argv[2]; try { $p=db(); $p->query("SELECT id,work_date,user_id,status,reason,recorded_by FROM fm_v2_attendance LIMIT 0"); echo "ATTENDANCE DB PREFLIGHT OK\n"; } catch(Throwable $e){fwrite(STDERR,"ATTENDANCE DB PREFLIGHT FAILED\n");exit(1);}' "$runtime" "$work/app/private/auth.php"
fi
# Attendance clock table must already be applied manually; validate without modifying data.
if (( clock_schema )); then
  "$php" -r 'define("FM_RUNTIME_DIR", $argv[1]); require $argv[2]; try { $p=db(); $p->query("SELECT id,user_id,branch_id,kind,at_time,lat,lng,accuracy_m,distance_m,photo FROM fm_v2_attendance_events LIMIT 0"); echo "ATTENDANCE CLOCK DB PREFLIGHT OK\n"; } catch(Throwable $e){fwrite(STDERR,"ATTENDANCE CLOCK DB PREFLIGHT FAILED\n");exit(1);}' "$runtime" "$work/app/private/auth.php"
fi
# Attendance Pro tables must already be applied manually; validate without modifying data.
if (( pro_schema )); then
  "$php" -r 'define("FM_RUNTIME_DIR", $argv[1]); require $argv[2]; try { $p=db(); foreach (["fm_v2_att_settings","fm_v2_att_shifts","fm_v2_att_staff","fm_v2_att_roster","fm_v2_att_holidays","fm_v2_att_flags","fm_v2_att_requests","fm_v2_att_audit","fm_v2_att_pay","fm_v2_att_pings"] as $t) $p->query("SELECT * FROM $t LIMIT 0"); $p->query("SELECT manual,note,edited_by,edited_at FROM fm_v2_attendance_events LIMIT 0"); if ($p->query("SELECT id FROM fm_v2_att_settings WHERE id = 1")->fetchColumn() === false) throw new RuntimeException("settings row missing"); echo "ATTENDANCE PRO DB PREFLIGHT OK\n"; } catch(Throwable $e){fwrite(STDERR,"ATTENDANCE PRO DB PREFLIGHT FAILED\n");exit(1);}' "$runtime" "$work/app/private/auth.php"
fi
# Attendance commission table + pay columns must already be applied manually.
if (( comm_schema )); then
  "$php" -r 'define("FM_RUNTIME_DIR", $argv[1]); require $argv[2]; try { $p=db(); $p->query("SELECT id,user_id,pay_date,kind,amount_sen,basis,note,created_by,created_at FROM fm_v2_att_comm LIMIT 0"); $p->query("SELECT commission_type,commission_rate_sen FROM fm_v2_att_pay LIMIT 0"); echo "ATTENDANCE COMM DB PREFLIGHT OK\n"; } catch(Throwable $e){fwrite(STDERR,"ATTENDANCE COMM DB PREFLIGHT FAILED\n");exit(1);}' "$runtime" "$work/app/private/auth.php"
fi
# Attendance location tables must already be applied manually; validate without modifying data.
if (( loc_schema )); then
  "$php" -r 'define("FM_RUNTIME_DIR", $argv[1]); require $argv[2]; try { $p=db(); $p->query("SELECT id,name,lat,lng,radius_m,branch_id,active FROM fm_v2_att_locs LIMIT 0"); $p->query("SELECT loc_mode,loc_ids FROM fm_v2_att_staff LIMIT 0"); echo "ATTENDANCE LOC DB PREFLIGHT OK\n"; } catch(Throwable $e){fwrite(STDERR,"ATTENDANCE LOC DB PREFLIGHT FAILED\n");exit(1);}' "$runtime" "$work/app/private/auth.php"
fi
# Staff HR records and letters must already be applied manually; validate without modifying data.
if (( hr_schema )); then
  "$php" -r 'define("FM_RUNTIME_DIR", $argv[1]); require $argv[2]; try { $p=db(); $p->query("SELECT birth_place, religion, race, children, dependants, mail_address, emergency_relation, tax_no, eis_no FROM fm_v2_staff_profiles LIMIT 0"); foreach (["fm_v2_staff_exp","fm_v2_staff_timeline","fm_v2_staff_cases","fm_v2_staff_letters"] as $t) $p->query("SELECT 1 FROM $t LIMIT 0"); echo "STAFF HR DB PREFLIGHT OK\n"; } catch(Throwable $e){fwrite(STDERR,"STAFF HR DB PREFLIGHT FAILED\n");exit(1);}' "$runtime" "$work/app/private/auth.php"
fi
# Rotating-shift table and column must already be applied manually; validate without modifying data.
if (( rot_schema )); then
  "$php" -r 'define("FM_RUNTIME_DIR", $argv[1]); require $argv[2]; try { $p=db(); $p->query("SELECT pos,shift_id FROM fm_v2_att_cycle LIMIT 0"); $p->query("SELECT rot_start FROM fm_v2_att_staff LIMIT 0"); echo "ATTENDANCE ROT DB PREFLIGHT OK\n"; } catch(Throwable $e){fwrite(STDERR,"ATTENDANCE ROT DB PREFLIGHT FAILED\n");exit(1);}' "$runtime" "$work/app/private/auth.php"
fi
# Customer profile columns must already be applied manually; validate without modifying data.
if (( profile_schema )); then
  "$php" -r 'define("FM_RUNTIME_DIR", $argv[1]); require $argv[2]; try { $p=db(); $p->query("SELECT email,birth_date,address,referred_by FROM fm_v2_customers LIMIT 0"); echo "CUSTOMER PROFILE DB PREFLIGHT OK\n"; } catch(Throwable $e){fwrite(STDERR,"CUSTOMER PROFILE DB PREFLIGHT FAILED\n");exit(1);}' "$runtime" "$work/app/private/auth.php"
fi
# Audit log table must already be applied manually; validate without modifying data.
if (( audit_schema )); then
  "$php" -r 'define("FM_RUNTIME_DIR", $argv[1]); require $argv[2]; try { $p=db(); $p->query("SELECT id,at_time,actor_id,actor_name,actor_role,branch_id,module,action,ref,summary,old_json,new_json,ip FROM fm_v2_audit_log LIMIT 0"); $s=$p->query("SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=\"fm_v2_audit_log\""); if(strcasecmp((string)$s->fetchColumn(),"InnoDB")!==0) throw new RuntimeException("engine"); echo "AUDIT LOG DB PREFLIGHT OK\n"; } catch(Throwable $e){fwrite(STDERR,"AUDIT LOG DB PREFLIGHT FAILED\n");exit(1);}' "$runtime" "$work/app/private/auth.php" || stop 'audit log schema missing; import testing-audit.sql manually'
fi
# Quotation tables must already be applied manually; validate without modifying data.
if (( quote_schema )); then
  "$php" -r 'define("FM_RUNTIME_DIR", $argv[1]); require $argv[2]; try { $p=db(); $p->query("SELECT id,branch_id,customer_name,customer_phone,device,need,status,requested_by,issued_by,issued_at,valid_until,discount_sen,total_sen,note FROM fm_v2_quotations LIMIT 0"); $p->query("SELECT id,quotation_id,description,qty,unit_price_sen FROM fm_v2_quotation_items LIMIT 0"); echo "QUOTATION DB PREFLIGHT OK\n"; } catch(Throwable $e){fwrite(STDERR,"QUOTATION DB PREFLIGHT FAILED\n");exit(1);}' "$runtime" "$work/app/private/auth.php"
fi
# Customer points tables must already be applied manually; validate without modifying data.
if (( points_schema )); then
  "$php" -r 'define("FM_RUNTIME_DIR", $argv[1]); require $argv[2]; try { $p=db(); $p->query("SELECT id,phone,name,password_hash,active,legacy_id,last_login_at FROM fm_v2_customers LIMIT 0"); $p->query("SELECT id,customer_id,kind,points,source_type,source_id,branch_id,created_at FROM fm_v2_point_ledger LIMIT 0"); $p->query("SELECT id,customer_id,branch_id,item_id,points,status,expires_at FROM fm_v2_point_redemptions LIMIT 0"); $p->query("SELECT id,customer_id,kind,line_id,starts_on,ends_on FROM fm_v2_warranty_acts LIMIT 0"); foreach (["fm_v2_customers","fm_v2_point_ledger","fm_v2_point_redemptions","fm_v2_warranty_acts"] as $t) { $s=$p->prepare("SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?"); $s->execute([$t]); if (strcasecmp((string)$s->fetchColumn(),"InnoDB")!==0) throw new RuntimeException("engine"); } $s=$p->query("SELECT GROUP_CONCAT(COLUMN_NAME ORDER BY SEQ_IN_INDEX) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=\"fm_v2_customers\" AND INDEX_NAME=\"uq_fm_customers_phone\" AND NON_UNIQUE=0"); if ($s->fetchColumn()!=="phone") throw new RuntimeException("unique key"); echo "CUSTOMER POINTS DB PREFLIGHT OK\n"; } catch(Throwable $e){fwrite(STDERR,"CUSTOMER POINTS DB PREFLIGHT FAILED\n");exit(1);}' "$runtime" "$work/app/private/auth.php"
fi
for f in "${entries[@]}"; do
  cat > "$work/wrappers/$f" <<PHP
<?php
declare(strict_types=1);
if ((\$_SERVER['HTTP_HOST'] ?? '') !== 'dev.fixmobile.my' || !in_array(strtolower((string)(\$_SERVER['HTTPS'] ?? '')), ['on','1'], true)) { http_response_code(403); exit; }
define('FM_RUNTIME_DIR', '$runtime');
\$release = @readlink('$state/php-current');
if (!is_string(\$release) || !preg_match('~^$state/php-releases/[0-9a-f]{40}\$~D', \$release)) { http_response_code(503); exit('Sistem testing belum tersedia.'); }
require \$release . '/public/$f';
PHP
  "$php" -l "$work/wrappers/$f" >/dev/null
done
current="$state/php-current"
if [[ -L "$current" ]]; then
  old=$(readlink "$current")
  [[ "$old" == "$state/php-releases/"* && $(realpath "$current") == "$old" && -d "$old" ]] || stop 'unsafe active release'
elif [[ -e "$current" ]]; then stop 'invalid release pointer'; fi
final="$state/php-releases/$release"
if [[ -e "$final" || -L "$final" ]]; then
  [[ -d "$final" && $(realpath "$final") == "$final" ]] || stop 'unsafe existing release'
  for f in "${files[@]}"; do cmp -s "$work/app/$f" "$final/$f" || stop 'existing release differs'; done
fi
same=1
[[ "$old" == "$final" ]] || same=0
for f in "${entries[@]}"; do cmp -s "$work/wrappers/$f" "$dest/$f" || same=0; done
cmp -s "$work/app/public/style.css" "$dest/style.css" || same=0
cmp -s "$work/app/public/fm.js" "$dest/fm.js" || same=0
for mf in leaflet.js leaflet.css fm-map.js; do cmp -s "$work/app/public/$mf" "$dest/$mf" || same=0; done
if (( same )); then echo "CHECK OK: already current $release"; exit 0; fi
if [[ "$mode" == --check ]]; then echo "CHECK OK: approved PHP $release ready; no website changes"; exit 0; fi
backup=$(mktemp -d "$state/backups/php.XXXXXX")
for f in "${public[@]}"; do if [[ -e "$dest/$f" ]]; then cp -- "$dest/$f" "$backup/$f"; else : > "$backup/$f.absent"; fi; done
printf '%s\n' "$old" > "$backup/previous-release.txt"
if [[ ! -d "$final" ]]; then mv "$work/app" "$final"; fi
# The existing PHP worker runs as the hosting user; release files stay private.
changed=1
ln -s "$final" "$work/next-link"
mv -Tf "$work/next-link" "$current"
for f in "${entries[@]}"; do
  if ! cmp -s "$work/wrappers/$f" "$dest/$f"; then
    tmp=$(mktemp "$dest/.fm-php.XXXXXX")
    install -m 644 "$work/wrappers/$f" "$tmp"
    mv -Tf "$tmp" "$dest/$f"
  fi
done
tmp=$(mktemp "$dest/.fm-css.XXXXXX")
install -m 644 "$final/public/style.css" "$tmp"
mv -Tf "$tmp" "$dest/style.css"
tmp=$(mktemp "$dest/.fm-js.XXXXXX")
install -m 644 "$final/public/fm.js" "$tmp"
mv -Tf "$tmp" "$dest/fm.js"
for mf in leaflet.js leaflet.css fm-map.js; do
  tmp=$(mktemp "$dest/.fm-map.XXXXXX")
  install -m 644 "$final/public/$mf" "$tmp"
  mv -Tf "$tmp" "$dest/$mf"
done
access_check || stop 'post-deploy access check failed'
changed=0
echo "$(date -Is) DEPLOY PHP TESTING OK $release backup=$backup"
