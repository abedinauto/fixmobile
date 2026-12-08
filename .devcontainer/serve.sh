#!/usr/bin/env bash
# Server ujian di port 8000. Port forwarding Codespaces menyambung ke "localhost",
# yang boleh jadi IPv6 (::1), jadi dengar pada [::] (IPv4 + IPv6) dahulu.
cd "$(dirname "$0")/.."
export XDEBUG_MODE=off
php -S '[::]:8000' -t public public/index.php || php -S 0.0.0.0:8000 -t public public/index.php
