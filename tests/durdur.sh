#!/usr/bin/env bash
# Yalnız kur.sh'nin başlattığı süreçleri durdurur.
KOK="${KOK:-/tmp/qrms-dk-test}"
if [ -f "$KOK/web.pid" ]; then P="$(cat "$KOK/web.pid")"; pkill -P "$P" 2>/dev/null; kill "$P" 2>/dev/null; fi
[ -f "$KOK/db.pid" ] && mariadb-admin -uroot -S "$KOK/db.sock" shutdown 2>/dev/null
exit 0
