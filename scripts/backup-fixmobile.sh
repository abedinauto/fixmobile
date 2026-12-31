#!/usr/bin/env bash
# Backup automatik: pangkalan data + gambar (selfie, resit). Dijalankan oleh Cron, TIDAK oleh runner deploy.
# Tidak diubah oleh runner dan tidak masuk allowlist; salin secara manual ke ~/fixmobile-deploy/backup.sh.
# Backup disimpan di ~/fixmobile-backups (mode 0700), di luar public_html. Jangan commit/muat naik isinya.
set -euo pipefail
umask 077
export PATH=/usr/local/bin:/usr/bin:/bin
home=${FM_HOME:-$HOME}
keep_days=${FM_KEEP_DAYS:-30}
private="$home/repositories/fixmobile/app/v2.03/private"
cfg="$private/config.local.json"
out="$home/fixmobile-backups"
stamp=$(date +%Y%m%d-%H%M%S)
log="$out/backup.log"
say(){ printf '%s %s\n' "$(date '+%F %T')" "$*" | tee -a "$log" >&2; }
fail(){ say "GAGAL: $*"; exit 1; }
mkdir -p "$out/db" "$out/uploads"
chmod 700 "$out" "$out/db" "$out/uploads"
exec 9>"$out/backup.lock"
flock -n 9 || { echo 'SKIP: backup lain sedang berjalan'; exit 0; }
[[ -f "$cfg" && ! -L "$cfg" ]] || fail 'config.local.json tiada'
php=/opt/cpanel/ea-php84/root/usr/bin/php
[[ -x "$php" ]] || php=$(command -v php) || fail 'php tiada'
dump=$(command -v mysqldump || command -v mariadb-dump) || fail 'mysqldump tiada'
# Kata laluan tidak diletak pada argv: guna fail defaults sementara (mode 0600).
defaults=$(mktemp "$out/.my.XXXXXX")
trap 'rm -f "$defaults" "$out/db/.partial"' EXIT
db=$("$php" -r '$c=json_decode(file_get_contents($argv[1]),true,16,JSON_THROW_ON_ERROR);
  $q=fn($s)=>"\"".addcslashes((string)$s,"\"\\")."\"";
  file_put_contents($argv[2],"[client]\nuser=".$q($c["username"])."\npassword=".$q($c["password"])."\nhost=localhost\n");
  echo $c["database"];' "$cfg" "$defaults") || fail 'gagal baca config'
[[ "$db" =~ ^[A-Za-z0-9_]+$ ]] || fail 'nama database tidak sah'
file="$out/db/db-$db-$stamp.sql.gz"
"$dump" --defaults-extra-file="$defaults" --single-transaction --quick --skip-lock-tables --no-tablespaces \
  --default-character-set=utf8mb4 "$db" 2>>"$log" | gzip -9 > "$out/db/.partial" || fail "mysqldump gagal: $(tail -n 3 "$log" | tr '\n' ' ')"
gzip -t "$out/db/.partial" || fail 'fail dump rosak'
zcat "$out/db/.partial" | tail -n 3 | grep -q 'Dump completed' || fail 'dump tidak lengkap'
size=$(stat -c %s "$out/db/.partial")
(( size > ${FM_MIN_BYTES:-1024} )) || fail "dump terlalu kecil ($size bait)"
mv "$out/db/.partial" "$file"
say "DB OK $(basename "$file") $size bait"
# Gambar: cermin tambahan (tanpa --delete, jadi fail yang dipadam di server masih tersimpan di salinan).
src="$private/uploads"
if [[ -d "$src" ]]; then
  # Guna rsync jika ada; jika tiada, cp -a -u (salin yang baharu sahaja). Kedua-duanya tidak memadam fail di salinan.
  if command -v rsync >/dev/null 2>&1; then
    rsync -a --no-owner --no-group "$src/" "$out/uploads/" 2>>"$log" || fail "rsync gagal: $(tail -n 3 "$log" | tr '\n' ' ')"
  else
    cp -a -u "$src/." "$out/uploads/" 2>>"$log" || fail "cp gambar gagal: $(tail -n 3 "$log" | tr '\n' ' ')"
  fi
  n=$(find "$src" -type f | wc -l); m=$(find "$out/uploads" -type f | wc -l)
  (( m >= n )) || fail "gambar tidak lengkap ($m < $n)"
  say "GAMBAR OK sumber=$n salinan=$m"
else
  say 'GAMBAR: tiada folder uploads lagi (dilangkau)'
fi
# Tetapan alamat resit (kecil, bukan rahsia). config.local.json SENGAJA tidak disalin: simpan berasingan oleh owner (lihat docs/backup.md).
mkdir -p "$out/config"; chmod 700 "$out/config"
if [[ -f "$private/receipt-address.json" ]]; then
  cp -p "$private/receipt-address.json" "$out/config/receipt-address-$(date +%Y%m%d).json" 2>>"$log" || fail 'salin receipt-address.json gagal'
  find "$out/config" -name 'receipt-address-*.json' -mtime +"$keep_days" -delete
fi
# Salinan luar server (Google Drive, disulitkan) jika sudah disambung oleh setup-offsite.sh. Kegagalan di sini tidak membatalkan backup tempatan.
offsite=0
rc="$home/bin/rclone"; rconf="$home/fixmobile-deploy/rclone.conf"
if [[ -x "$rc" && -f "$rconf" ]]; then
  r(){ timeout 1500 "$rc" --config "$rconf" "$@"; }
  if r copy "$file" fmcrypt:db/ 2>>"$log" \
     && { [[ ! -d "$src" ]] || r copy "$out/uploads" fmcrypt:uploads/ 2>>"$log"; } \
     && r lsf fmcrypt:db/ 2>>"$log" | grep -Fxq "$(basename "$file")" \
     && r delete fmcrypt:db --min-age "${keep_days}d" 2>>"$log"; then
    say "DRIVE OK $(basename "$file")"; date '+%F %T' > "$out/last-offsite.txt"
  else
    offsite=1; say "DRIVE GAGAL: $(tail -n 3 "$log" | tr '\n' ' ')"
  fi
else
  say 'DRIVE: belum disambungkan (dilangkau)'
fi
find "$out/db" -name 'db-*.sql.gz' -mtime +"$keep_days" -delete
printf '%s db=%s gambar=%s\n' "$(date '+%F %T')" "$(basename "$file")" "$(find "$out/uploads" -type f | wc -l)" > "$out/last-ok.txt"
say "SELESAI. Dump disimpan ${keep_days} hari: $(ls "$out/db" | wc -l) fail"
(( offsite == 0 )) || exit 3
