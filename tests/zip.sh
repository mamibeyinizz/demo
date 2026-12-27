#!/usr/bin/env bash
# Zip'i üretir ve ana eklenti OLMAYAN temiz bir WP'ye, sonra ana eklentili test sitesine kurar.
# Beklenen: eklentiden PHP uyarısı/hatası yok. Önce kur.sh çalışmış olmalı (MariaDB açık).
set -euo pipefail
WP_SURUM="${WP_SURUM:-7.2}"; KOK="${KOK:-/tmp/qrms-dk-test}"; PORT="${PORT:-8099}"
BURASI="$(cd "$(dirname "$0")" && pwd)"; DEPO="$(dirname "$BURASI")"
ONBELLEK="${ONBELLEK:-/tmp/qrms-dk-onbellek}"; SOK="$KOK/db.sock"; T="$KOK/temiz"; TPORT=$((PORT + 700))
ZIP="$DEPO/$("$DEPO/build/build-zip.sh")"
echo "== zip: $ZIP"
unzip -Z1 "$ZIP"
[ "$(unzip -Z1 "$ZIP" | grep -vc '^qrms-demo-kilidi/')" = 0 ] || { echo "KALDI kök klasör"; exit 1; }
unzip -Z1 "$ZIP" | grep -qi 'test' && { echo "KALDI zip'te test dosyası"; exit 1; }

rm -rf "$T"; mkdir -p "$T"; unzip -q "$ONBELLEK/wp-$WP_SURUM.zip" -d "$T"; W="$T/wordpress"
wp() { php -d memory_limit=512M "$ONBELLEK/wp-cli.phar" --allow-root --path="$W" "$@"; }
mariadb -uroot -S "$SOK" -e "DROP DATABASE IF EXISTS temiz; CREATE DATABASE temiz CHARACTER SET utf8mb4"
wp config create --dbname=temiz --dbuser=root --dbpass= --dbhost="localhost:$SOK" --skip-check --extra-php <<'PHP' >/dev/null
define( 'WP_DEBUG', true );
define( 'WP_DEBUG_LOG', true );
define( 'WP_DEBUG_DISPLAY', false );
define( 'DISABLE_WP_CRON', true );
define( 'WP_HTTP_BLOCK_EXTERNAL', true );
PHP
wp core install --url="http://127.0.0.1:$TPORT" --title=Temiz --admin_user=yonetici --admin_password=yonetici-parola --admin_email=y@example.com --skip-email >/dev/null
https_proxy=http://127.0.0.1:9 php -d memory_limit=512M -S "127.0.0.1:$TPORT" -t "$W" >"$T/web.log" 2>&1 &
SUNUCU=$!
trap 'kill $SUNUCU 2>/dev/null || true' EXIT
sleep 2

HATA=0
bekle() { # ad beklenen gelen
	if [ "$2" = "$3" ]; then echo "  GEÇTİ $1 → $3"; else echo "  KALDI $1 → $3 (beklenen $2)"; HATA=1; fi
}
kod() { curl -s -o /dev/null -w '%{http_code}' "$@"; }
gez() { # etiket, "Demo verisi" sayfasının beklenen kodu, uyarı beklenen sayısı
	local c="$T/c.txt" u="http://127.0.0.1:$TPORT"; rm -f "$c"
	curl -s -o /dev/null -c "$c" -b 'wordpress_test_cookie=WP%20Cookie%20check' -d 'log=yonetici&pwd=yonetici-parola&wp-submit=1' "$u/wp-login.php"
	bekle "$1 oturumsuz /" 200 "$(kod "$u/")"
	bekle "$1 /wp-admin/" 200 "$(kod -b "$c" "$u/wp-admin/")"
	bekle "$1 eklentiler" 200 "$(kod -b "$c" "$u/wp-admin/plugins.php")"
	# Kayıtlı olmayan sayfa: WP 6.0 403, yeni sürümler 404 döner.
	bekle "$1 Demo verisi sayfası" "$2" "$(kod -b "$c" "$u/wp-admin/tools.php?page=qrms-dk-ornek" | sed 's/^403$/404/')"
	bekle "$1 yönetici uyarısı" "$3" "$(curl -s -b "$c" "$u/wp-admin/plugins.php" | grep -c 'QRMS_DK_DEMO_SITE' || true)"
}
echo "== temiz WP (ana eklenti yok)"
wp plugin install "$ZIP" --activate
gez "sabit kapalı" 404 1
wp config set QRMS_DK_DEMO_SITE true --raw >/dev/null
sleep 3 # php -S opcache wp-config.php'yi 2 sn tutar.
gez "sabit açık" 200 0
echo "  doldur: $(wp qrms-demo doldur 2>&1 || true)"
wp plugin deactivate qrms-demo-kilidi >/dev/null && wp plugin uninstall qrms-demo-kilidi >/dev/null && echo "  devre dışı + kaldır tamam"

echo "== ana eklentili test sitesi: klasörü zip ile değiştir"
A="$KOK/wordpress"
awp() { php -d memory_limit=512M "$ONBELLEK/wp-cli.phar" --allow-root --path="$A" "$@"; }
: > "$A/wp-content/debug.log"
awp plugin install "$ZIP" --force --activate >/dev/null && echo "  kuruldu"
for yol in / /wp-login.php; do echo "  $yol → $(curl -s -o /dev/null -w '%{http_code}' "http://127.0.0.1:$PORT$yol")"; done
awp eval 'do_action("admin_init"); echo "  sürüm: ".get_plugin_data(WP_PLUGIN_DIR."/qrms-demo-kilidi/qrms-demo-kilidi.php")["Version"]."\n";' 2>/dev/null

echo "== PHP kayıtları"
KOTU="$(cat "$W/wp-content/debug.log" "$A/wp-content/debug.log" "$T/web.log" 2>/dev/null | grep -E 'PHP (Fatal|Parse|Warning|Notice|Deprecated)' | grep -i 'qrms-demo\|qrms_dk\|Fatal\|Parse' || true)"
if [ -n "$KOTU" ]; then echo "$KOTU" | head -20; echo "KALDI"; exit 1; fi
echo "GEÇTİ eklentiden PHP uyarısı yok, ölümcül hata yok"
[ "$HATA" = 0 ] || exit 1
echo "  temiz sitedeki diğer satır sayısı: $(grep -c 'PHP ' "$W/wp-content/debug.log" 2>/dev/null || true)"
