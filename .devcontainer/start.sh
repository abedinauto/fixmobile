#!/usr/bin/env bash
# Pastikan server ujian berjalan di port 8000. Jika container sudah menjalankannya, tiada apa dibuat.
cd "$(dirname "$0")/.."
if curl -s -o /dev/null --max-time 2 http://127.0.0.1:8000/login; then
  echo "Fix Mobile ujian sudah berjalan di port 8000."
  exit 0
fi
setsid nohup bash .devcontainer/serve.sh > /tmp/fixmobile-server.log 2>&1 < /dev/null &
sleep 1
echo "Fix Mobile ujian dimulakan di port 8000."
