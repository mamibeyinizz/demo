#!/usr/bin/env bash
# Kur + birim test + uçtan uca test + tarayıcı testi + kapat. Çıktı: tests/sonuc-wp<sürüm>-php<sürüm>.txt. Örnek: WP_SURUM=6.0 PORT=8100 KOK=/tmp/qrms-dk-60 tests/calistir.sh
set -uo pipefail
cd "$(dirname "$0")"
export WP_SURUM="${WP_SURUM:-7.2}" KOK="${KOK:-/tmp/qrms-dk-test}" PORT="${PORT:-8099}"
{
	./kur.sh && php sql-birim.php && php test.php && php uclar.php && ./zip.sh && ./kur.sh && php guvenlik.php
	K=$?
	# Tarayıcı testi (Node + Playwright). Sunucu testi kaldıysa atlanır.
	if [ "$K" -eq 0 ]; then
		if NODE_PATH="${NODE_PATH:-$(npm root -g 2>/dev/null)}" node -e "require('playwright')" 2>/dev/null; then
			./kur.sh && NODE_PATH="${NODE_PATH:-$(npm root -g)}" node arayuz.js \
				&& ./kur.sh && php onyuz.php && NODE_PATH="${NODE_PATH:-$(npm root -g)}" node arayuz-onyuz.js; K=$?
		else
			echo "ARAYÜZ TESTİ ÇALIŞTIRILMADI: node veya playwright yok"; K=1
		fi
	fi
	echo "ÇIKIŞ KODU: $K"
	[ -n "${ACIK_KALSIN:-}" ] || ./durdur.sh
	exit $K
} 2>&1 | tee "sonuc-wp$WP_SURUM-php$(php -r 'echo PHP_MAJOR_VERSION,".",PHP_MINOR_VERSION;').txt"
exit "${PIPESTATUS[0]}"
