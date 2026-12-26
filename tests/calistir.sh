#!/usr/bin/env bash
# Kur + birim test + uçtan uca test + kapat. Çıktı: tests/sonuc-wp<sürüm>.txt. Örnek: WP_SURUM=6.0 PORT=8100 KOK=/tmp/qrms-dk-60 tests/calistir.sh
set -uo pipefail
cd "$(dirname "$0")"
export WP_SURUM="${WP_SURUM:-7.2}" KOK="${KOK:-/tmp/qrms-dk-test}" PORT="${PORT:-8099}"
{
	./kur.sh && php sql-birim.php && php test.php
	K=$?; echo "ÇIKIŞ KODU: $K"
	[ -n "${ACIK_KALSIN:-}" ] || ./durdur.sh
	exit $K
} 2>&1 | tee "sonuc-wp$WP_SURUM.txt"
exit "${PIPESTATUS[0]}"
