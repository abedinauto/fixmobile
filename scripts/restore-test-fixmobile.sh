#!/usr/bin/env bash
# Ujian pulih: import dump terbaharu ke pangkalan data SCRATCH (kosong, berasingan) dan bandingkan dengan data langsung.
# Tidak menyentuh pangkalan data langsung (hanya baca). Guna: bash restore-test.sh <scratch_db> <scratch_user>
set -euo pipefail
umask 077
export PATH=/usr/local/bin:/usr/bin:/bin
home=${FM_HOME:-$HOME}
[[ $# -eq 2 ]] || { echo 'Guna: restore-test.sh <db_scratch> <user_scratch>'; exit 2; }
scratch=$1; suser=$2
[[ "$scratch" =~ ^[A-Za-z0-9_]+$ && "$suser" =~ ^[A-Za-z0-9_]+$ ]] || { echo 'nama tidak sah'; exit 2; }
private="$home/repositories/fixmobile/app/v2.03/private"
out="$home/fixmobile-backups"
php=/opt/cpanel/ea-php84/root/usr/bin/php; [[ -x "$php" ]] || php=$(command -v php)
cli=$(command -v mysql || command -v mariadb)
live=$("$php" -r '$c=json_decode(file_get_contents($argv[1]),true);echo $c["database"];' "$private/config.local.json")
[[ "$scratch" != "$live" ]] || { echo 'STOP: db scratch sama dengan db langsung'; exit 1; }
dumpf=$(ls -1t "$out"/db/db-*.sql.gz | head -n1); [[ -n "$dumpf" ]] || { echo 'Tiada dump'; exit 1; }
echo "Dump diuji: $dumpf"
read -r -s -p "Kata laluan user scratch ($suser): " spw; echo
tmp=$(mktemp "$out/.my.XXXXXX"); trap 'rm -f "$tmp"' EXIT
printf '[client]\nuser=%s\npassword="%s"\nhost=localhost\n' "$suser" "$(printf '%s' "$spw" | sed 's/[\\"]/\\&/g')" > "$tmp"
unset spw
m(){ "$cli" --defaults-extra-file="$tmp" "$@"; }
have=$(m -N -e 'SHOW TABLES' "$scratch" | wc -l)
[[ "$have" -eq 0 ]] || { echo "STOP: $scratch tidak kosong ($have jadual)"; exit 1; }
zcat "$dumpf" | m "$scratch"
expect=$(zcat "$dumpf" | grep -c '^CREATE TABLE')
got=$(m -N -e 'SHOW TABLES' "$scratch" | wc -l)
echo "Jadual dalam dump: $expect, selepas pulih: $got"
[[ "$expect" -eq "$got" && "$got" -gt 0 ]] || { echo 'GAGAL: bilangan jadual tidak sama'; exit 1; }
bad=0
for t in fm_v2_users fm_v2_staff_profiles; do
  r=$(m -N -e "SELECT COUNT(*) FROM $t" "$scratch" 2>/dev/null || echo '-')
  echo "  $t: $r baris (pulih)"; [[ "$r" != 0 && "$r" != - ]] || bad=1
done
if [[ -d "$private/uploads" ]]; then
  echo "Gambar: sumber=$(find "$private/uploads" -type f | wc -l) salinan=$(find "$out/uploads" -type f | wc -l)"
fi
drops=$(m -N -e "SELECT CONCAT('DROP TABLE \`',table_name,'\`;') FROM information_schema.tables WHERE table_schema='$scratch'")
{ echo 'SET FOREIGN_KEY_CHECKS=0;'; echo "$drops"; } | m "$scratch"
[[ $bad -eq 0 ]] && echo 'PULIH BERJAYA (scratch dikosongkan semula)' || { echo 'GAGAL: jadual penting kosong'; exit 1; }
