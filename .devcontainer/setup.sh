#!/usr/bin/env bash
# Sediakan DB ujian: .env, migrasi, data rekaan. Selamat dijalankan semula.
set -euo pipefail
cd "$(dirname "$0")/.."

if [ ! -f .env ]; then
  cat > .env <<'ENV'
APP_ENV=test
DB_DSN="mysql:host=db;dbname=fixmobil_ai_test;charset=utf8mb4"
DB_NAME=fixmobil_ai_test
DB_ALLOWED_NAME=fixmobil_ai_test
DB_USER=fixmobile_test
DB_PASS=test-only-not-secret
COOKIE_SECURE=1
SESSION_IDLE_SECONDS=1800
SESSION_ABSOLUTE_SECONDS=28800
LOGIN_MAX_ATTEMPTS=5
LOGIN_WINDOW_SECONDS=900
ENV
fi

echo "Menunggu MariaDB..."
for i in $(seq 1 60); do
  mariadb -h db -u fixmobile_test -ptest-only-not-secret -e 'SELECT 1' fixmobil_ai_test >/dev/null 2>&1 && break
  sleep 2
done

for f in migrations/*.sql; do
  echo "Migrasi $f"
  mariadb -h db -u fixmobile_test -ptest-only-not-secret fixmobil_ai_test < "$f"
done

php bin/seed-test.php
