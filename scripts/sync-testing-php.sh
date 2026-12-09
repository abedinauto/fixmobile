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
grep -Eiq '^[[:space:]]*AuthType[[:space:]]+Basic[[:space:]]*$' "$dest/.htaccess" || stop 'missing Basic Auth'
grep -Eiq '^[[:space:]]*Require[[:space:]]+valid-user[[:space:]]*$' "$dest/.htaccess" || stop 'missing Require valid-user'
grep -Fq 'RewriteCond %{HTTP_HOST} !^dev\.fixmobile\.my$ [NC]' "$dest/.htaccess" || stop 'missing testing hostname restriction'
grep -Fq 'RewriteRule ^ - [F,L]' "$dest/.htaccess" || stop 'missing hostname denial'
public=(index.php dashboard.php staff.php logout.php style.css)
for f in "${public[@]}"; do [[ -f "$dest/$f" && ! -L "$dest/$f" ]] || stop "unsafe live file $f"; done
access_check(){
  local host f status
  for host in https://dev.fixmobile.my https://fixmobile.my/dev-fixmobile; do
    for f in index.php dashboard.php staff.php logout.php; do
      status=$(curl -sS --connect-timeout 8 --max-time 15 -o /dev/null -w '%{http_code}' "$host/$f") || return 1
      [[ "$status" == 401 || "$status" == 403 ]] || { echo "Access check $host/$f: $status" >&2; return 1; }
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
expected_private=$(printf '%s\n' auth.php staff.php layout.php create-user.php configure-testing.php | sort)
actual_private=$(git ls-tree -r --name-only "$release" "$base/private/" | sed "s|^$base/private/||" | sort)
[[ "$actual_private" == "$expected_private" ]] || stop 'private file set changed; review runner'
git diff --quiet cf10743e38bd3355c0b158ea63d80b0a328c47bd "$release" -- "$base/sql" || stop 'SQL changed; manual migration review required'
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
    for f in "${public[@]}"; do install -m 644 "$backup/$f" "$dest/$f.rollback.$$" && mv -Tf "$dest/$f.rollback.$$" "$dest/$f"; done
    echo "ROLLBACK ATTEMPTED: $backup (verify browser)" >&2
  fi
  [[ ! -d "$work" ]] || rm -rf -- "$work"
  exit "$rc"
}
trap cleanup EXIT
mkdir -p "$work/app/public" "$work/app/private" "$work/app/tests" "$work/wrappers"
files=(public/index.php public/dashboard.php public/staff.php public/logout.php public/style.css private/auth.php private/staff.php private/layout.php tests/unit.php tests/staff.php tests/navigation.php)
for f in "${files[@]}"; do
  [[ $(git ls-tree "$release" -- "$base/$f") == "100644 blob "* ]] || stop "unsafe release file $f"
  git show "$release:$base/$f" > "$work/app/$f"
  [[ -s "$work/app/$f" ]] || stop "empty release file $f"
  if [[ "$f" == *.php ]]; then "$php" -l "$work/app/$f" >/dev/null; fi
done
for f in unit staff navigation; do "$php" "$work/app/tests/$f.php"; done
# Read-only DB preflight using current local secrets; never copy them into release.
"$php" -r 'define("FM_RUNTIME_DIR", $argv[1]); require $argv[2]; try { $p=db(); $p->query("SELECT id FROM fm_v2_users LIMIT 0"); $p->query("SELECT bucket FROM fm_v2_login_limits LIMIT 0"); echo "DB PREFLIGHT OK\n"; } catch(Throwable $e){fwrite(STDERR,"DB PREFLIGHT FAILED\n");exit(1);}' "$runtime" "$work/app/private/auth.php"
for f in index.php dashboard.php staff.php logout.php; do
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
for f in index.php dashboard.php staff.php logout.php; do cmp -s "$work/wrappers/$f" "$dest/$f" || same=0; done
cmp -s "$work/app/public/style.css" "$dest/style.css" || same=0
if (( same )); then echo "CHECK OK: already current $release"; exit 0; fi
if [[ "$mode" == --check ]]; then echo "CHECK OK: approved PHP $release ready; no website changes"; exit 0; fi
backup=$(mktemp -d "$state/backups/php.XXXXXX")
for f in "${public[@]}"; do cp -- "$dest/$f" "$backup/$f"; done
printf '%s\n' "$old" > "$backup/previous-release.txt"
if [[ ! -d "$final" ]]; then mv "$work/app" "$final"; fi
# The existing PHP worker runs as the hosting user; release files stay private.
changed=1
ln -s "$final" "$work/next-link"
mv -Tf "$work/next-link" "$current"
for f in index.php dashboard.php staff.php logout.php; do
  if ! cmp -s "$work/wrappers/$f" "$dest/$f"; then
    tmp=$(mktemp "$dest/.fm-php.XXXXXX")
    install -m 644 "$work/wrappers/$f" "$tmp"
    mv -Tf "$tmp" "$dest/$f"
  fi
done
tmp=$(mktemp "$dest/.fm-css.XXXXXX")
install -m 644 "$final/public/style.css" "$tmp"
mv -Tf "$tmp" "$dest/style.css"
access_check || stop 'post-deploy access check failed'
changed=0
echo "$(date -Is) DEPLOY PHP TESTING OK $release backup=$backup"
