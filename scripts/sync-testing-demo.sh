#!/usr/bin/env bash
# Testing only. Install a reviewed copy outside public_html; never execute updates from GitHub.
set -euo pipefail
umask 077
mode=${1:---check}
[[ $# -le 1 && ( "$mode" == --check || "$mode" == --apply ) ]] || exit 2
repo="$HOME/repositories/fixmobile"
dest="$HOME/public_html/dev-fixmobile"
state="$HOME/fixmobile-deploy"
mkdir -p "$state"
[[ ! -L "$state" && $(realpath "$state") == "$state" ]] || exit 1
chmod 700 "$state"
exec 9>"$state/sync.lock"
flock -n 9 || exit 0
[[ -d "$dest" && $(realpath "$dest") == "$dest" ]] || exit 1
cd "$repo"
[[ $(git remote get-url origin) == git@github-fixmobile:abedinauto/fixmobile.git ]] || { echo 'STOP: unexpected origin'; exit 1; }
for f in index.html login.html; do
  [[ -f "$dest/$f" && ! -L "$dest/$f" ]] || { echo "STOP: missing or unsafe $f"; exit 1; }
done
[[ -f "$dest/.htaccess" && ! -L "$dest/.htaccess" ]] || exit 1
grep -Eiq '^[[:space:]]*AuthType[[:space:]]+Basic[[:space:]]*$' "$dest/.htaccess" || { echo 'STOP: Basic Auth configuration not found'; exit 1; }
for host in https://dev.fixmobile.my https://fixmobile.my/dev-fixmobile; do
  for f in index.html login.html; do
    status=$(curl -sS --connect-timeout 10 --max-time 20 -o /dev/null -w '%{http_code}' "$host/$f")
    [[ "$status" == 401 || "$status" == 403 ]] || { echo "STOP: unauthenticated $host/$f returned $status"; exit 1; }
  done
done
GIT_SSH_COMMAND='ssh -o BatchMode=yes -o StrictHostKeyChecking=yes' git fetch --no-tags --quiet origin main
head=$(git rev-parse FETCH_HEAD)
release=$(git show "$head:docs/testing-approved-commit.txt")
[[ "$release" =~ ^[0-9a-f]{40}$ ]] || { echo 'STOP: invalid approval pin'; exit 1; }
git merge-base --is-ancestor "$release" "$head" || { echo 'STOP: approval not in main history'; exit 1; }
work=$(mktemp -d "$state/check.XXXXXX")
tmp_index= tmp_login=
cleanup(){ rm -rf -- "$work"; [[ -z "$tmp_index" ]] || rm -f -- "$tmp_index"; [[ -z "$tmp_login" ]] || rm -f -- "$tmp_login"; }
trap cleanup EXIT
for f in index.html login.html; do
  path="prototypes/v2.00/$f"
  [[ $(git ls-tree "$release" -- "$path") == "100644 blob "* ]] || { echo "STOP: invalid file $f"; exit 1; }
  git show "$release:$path" > "$work/$f"
  [[ -s "$work/$f" ]] || exit 1
done
if cmp -s "$work/index.html" "$dest/index.html" && cmp -s "$work/login.html" "$dest/login.html"; then
  [[ "$mode" != --check ]] || echo "CHECK OK: already current $release"
  exit 0
fi
if [[ "$mode" == --check ]]; then echo "CHECK OK: approved update $release available; nothing changed"; exit 0; fi
backup=$(mktemp -d "$state/backup.XXXXXX")
cp -- "$dest/index.html" "$dest/login.html" "$backup/"
printf '%s\n' "$release" > "$backup/target-commit.txt"
tmp_index=$(mktemp "$dest/.index-demo.XXXXXX")
tmp_login=$(mktemp "$dest/.login-demo.XXXXXX")
install -m 644 "$work/index.html" "$tmp_index"
install -m 644 "$work/login.html" "$tmp_login"
mv -T -- "$tmp_login" "$dest/login.html"
mv -T -- "$tmp_index" "$dest/index.html"
cmp "$work/index.html" "$dest/index.html"
cmp "$work/login.html" "$dest/login.html"
echo "$(date -Is) DEPLOY TESTING OK $release backup=$backup"
