#!/usr/bin/env bash
# Sambung salinan luar server ke Google Drive (sekali sahaja). Jalankan: bash ~/fixmobile-deploy/setup-offsite.sh
# Akses paling sempit: skop drive.file (skrip hanya nampak fail yang ia cipta sendiri). Semua fail disulitkan (rclone crypt) sebelum dihantar.
# Kata laluan, token dan kunci TIDAK dipaparkan dan TIDAK masuk GitHub.
set -euo pipefail
umask 077
export PATH=/usr/local/bin:/usr/bin:/bin
home=${FM_HOME:-$HOME}
bin="$home/bin"; state="$home/fixmobile-deploy"; conf="$state/rclone.conf"
keyfile="$home/fixmobile-kunci-offsite.txt"
mkdir -p "$bin" "$state"; chmod 700 "$bin" "$state"
[[ ! -e "$conf" || -n "${FM_FORCE:-}" ]] || { echo "STOP: $conf sudah ada. Jika mahu sambung semula, padam fail itu dahulu."; exit 1; }
if [[ ! -x "$bin/rclone" ]]; then
  command -v curl >/dev/null && command -v unzip >/dev/null || { echo 'STOP: curl atau unzip tiada di server'; exit 1; }
  t=$(mktemp -d); trap 'rm -rf "$t"' EXIT
  echo 'Memuat turun rclone dari downloads.rclone.org ...'
  curl -fsSL --max-time 180 -o "$t/r.zip" https://downloads.rclone.org/rclone-current-linux-amd64.zip || { echo 'STOP: muat turun rclone gagal'; exit 1; }
  unzip -q -j "$t/r.zip" '*/rclone' -d "$t" && install -m 700 "$t/rclone" "$bin/rclone"
fi
"$bin/rclone" version | head -n 1
read -r -p 'Client ID (dari Google Cloud): ' cid
read -r -s -p 'Client secret (tidak dipaparkan): ' csec; echo
[[ "$cid" =~ ^[A-Za-z0-9._-]+$ && "$csec" =~ ^[A-Za-z0-9._-]+$ ]] || { echo 'STOP: client id/secret tidak sah'; exit 1; }
blob=$(printf '{"client_id":"%s","client_secret":"%s","scope":"drive.file"}' "$cid" "$csec" | base64 -w0 | tr -d '=')
echo
echo 'Di KOMPUTER (Windows), buka Command Prompt dalam folder rclone dan taip arahan ini sebiji:'
echo
echo "rclone authorize \"drive\" \"$blob\""
echo
echo 'Browser akan terbuka: log masuk Google dan benarkan. Command Prompt akan cetak blok { ... } (token). Salin seluruh blok itu.'
read -r -s -p 'Tampal token di sini (tidak dipaparkan) lalu Enter: ' token; echo
tok=$(printf '%s' "$token" | tr -d '\r\n')
printf '%s' "$tok" | php -r '$j=json_decode(stream_get_contents(STDIN),true); exit(is_array($j)&&!empty($j["access_token"])&&!empty($j["refresh_token"])?0:1);' || { echo 'STOP: token tidak sah (mesti blok { ... } penuh)'; exit 1; }
p1=$(openssl rand -base64 24 | tr -d '\n'); p2=$(openssl rand -base64 24 | tr -d '\n')
o1=$(printf '%s' "$p1" | "$bin/rclone" obscure -); o2=$(printf '%s' "$p2" | "$bin/rclone" obscure -)
if [[ -n "${FM_OFFSITE_LOCAL:-}" ]]; then drive_type='type = alias
remote = '"$FM_OFFSITE_LOCAL"; else drive_type="type = drive
client_id = $cid
client_secret = $csec
scope = drive.file
use_trash = false
token = $tok"; fi
{
  echo '[fmdrive]'; echo "$drive_type"; echo
  echo '[fmcrypt]'; echo 'type = crypt'; echo 'remote = fmdrive:fixmobile-backup'
  echo "password = $o1"; echo "password2 = $o2"; echo 'filename_encryption = standard'; echo 'directory_name_encryption = true'
} > "$conf"
chmod 600 "$conf"
printf 'Kunci penyulitan salinan Google Drive Fix Mobile\nPassword : %s\nPassword2: %s\nSimpan di tempat selamat (bersama config.local.json). Tanpa kunci ini fail di Google Drive tidak boleh dibuka.\n' "$p1" "$p2" > "$keyfile"
chmod 600 "$keyfile"
unset p1 p2 tok token csec
r(){ "$bin/rclone" --config "$conf" "$@"; }
echo 'Ujian hantar dan baca semula ...'
printf 'ujian-%s' "$(date +%s)" > "$state/.offsite-test"
r copyto "$state/.offsite-test" fmcrypt:ujian.txt || { rm -f "$state/.offsite-test" "$conf"; echo 'GAGAL hantar ke Google Drive. Semak client id/secret dan token, kemudian ulang.'; exit 1; }
back=$(r cat fmcrypt:ujian.txt) && [[ "$back" == "$(cat "$state/.offsite-test")" ]] || { rm -f "$state/.offsite-test" "$conf"; echo 'GAGAL baca semula'; exit 1; }
r deletefile fmcrypt:ujian.txt; rm -f "$state/.offsite-test"
echo 'BERJAYA: sambungan Google Drive berfungsi.'
echo "PENTING: muat turun $keyfile melalui File Manager, simpan bersama config.local.json, kemudian padam: rm $keyfile"
