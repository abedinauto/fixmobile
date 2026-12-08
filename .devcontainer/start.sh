#!/usr/bin/env bash
# Mulakan server ujian di port 8000 (latar belakang).
cd "$(dirname "$0")/.."
pkill -f "php -S 0.0.0.0:8000" 2>/dev/null || true
nohup php -S 0.0.0.0:8000 -t public public/index.php > /tmp/fixmobile-server.log 2>&1 &
echo "Fix Mobile ujian berjalan di port 8000."
