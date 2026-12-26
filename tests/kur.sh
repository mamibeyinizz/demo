#!/usr/bin/env bash
# Tek kullanımlık test sitesi: MariaDB + WordPress + QR Menu Suite (depodaki zip) + QRMS Demo Kilidi.
# Ortam: WP_SURUM (7.2), KOK (/tmp/qrms-dk-test), PORT (8099). Gerekenler: php-cli (mysqli), mariadb-server, curl, unzip.
set -euo pipefail
WP_SURUM="${WP_SURUM:-7.2}"; KOK="${KOK:-/tmp/qrms-dk-test}"; PORT="${PORT:-8099}"
BURASI="$(cd "$(dirname "$0")" && pwd)"; DEPO="$(dirname "$BURASI")"
ONBELLEK="${ONBELLEK:-/tmp/qrms-dk-onbellek}"; SOK="$KOK/db.sock"

"$BURASI/durdur.sh" >/dev/null 2>&1 || true
[ -e "$KOK" ] && { [ -f "$KOK/.qrms-dk-test" ] || { echo "$KOK bu betiğe ait değil"; exit 1; }; rm -rf "$KOK"; }
mkdir -p "$KOK/db" "$KOK/zip" "$ONBELLEK"; touch "$KOK/.qrms-dk-test"

[ -s "$ONBELLEK/wp-$WP_SURUM.zip" ] || curl -fsS -o "$ONBELLEK/wp-$WP_SURUM.zip" "https://downloads.wordpress.org/release/wordpress-$WP_SURUM.zip"
[ -s "$ONBELLEK/wp-cli.phar" ] || curl -fsSL -o "$ONBELLEK/wp-cli.phar" https://raw.githubusercontent.com/wp-cli/builds/gh-pages/phar/wp-cli.phar
unzip -q "$ONBELLEK/wp-$WP_SURUM.zip" -d "$KOK"
unzip -q "$DEPO"/qr-menu-suite*.zip -d "$KOK/zip"
W="$KOK/wordpress"
mv "$KOK"/zip/*/ "$W/wp-content/plugins/qr-menu-suite"
cp -r "$DEPO/qrms-demo-kilidi" "$W/wp-content/plugins/"
mkdir -p "$W/wp-content/mu-plugins"; cp "$BURASI/muavin.php" "$W/wp-content/mu-plugins/"

mariadb-install-db --user="$(id -un)" --datadir="$KOK/db" --auth-root-authentication-method=normal --skip-test-db >/dev/null 2>&1
nohup mariadbd --no-defaults --user="$(id -un)" --datadir="$KOK/db" --socket="$SOK" --skip-networking --pid-file="$KOK/db.pid" \
  --innodb-flush-log-at-trx-commit=0 >"$KOK/db.log" 2>&1 &
for _ in $(seq 60); do mariadb-admin -uroot -S "$SOK" ping >/dev/null 2>&1 && break; sleep .5; done
mariadb -uroot -S "$SOK" -e "CREATE DATABASE wp CHARACTER SET utf8mb4; CREATE DATABASE yedek CHARACTER SET utf8mb4;"

wp() { php -d memory_limit=512M "$ONBELLEK/wp-cli.phar" --allow-root --path="$W" "$@"; }
# WP_HTTP_BLOCK_EXTERNAL: testler gerçek lisans sunucusuna istek atmasın.
wp config create --dbname=wp --dbuser=root --dbpass= --dbhost="localhost:$SOK" --skip-check --extra-php <<'PHP' >/dev/null
define( 'WP_DEBUG', true );
define( 'WP_DEBUG_LOG', true );
define( 'WP_DEBUG_DISPLAY', false );
define( 'DISABLE_WP_CRON', true );
define( 'AUTOMATIC_UPDATER_DISABLED', true );
define( 'WP_HTTP_BLOCK_EXTERNAL', true );
define( 'QRMS_DK_TEST', true );
PHP
wp core install --url="http://127.0.0.1:$PORT" --title=Demo --admin_user=yonetici --admin_password=yonetici-parola --admin_email=y@example.com --skip-email >/dev/null
wp option update qrms_active_modules --format=json '["restoran-menu","yorum-feedback","qr-masa","qr-analiz","qr-galeri","qr-ceviri","qr-chatbot","qr-calisma-saatleri","qr-masa-oturum-guvenligi","qr-acilis-ekrani","header-footer-builder","qr-servis-paneli","qr-menu-muhendisligi","qr-paket-siparis"]' >/dev/null
wp option update qrms_last_status active >/dev/null
wp option update qrms_valid_until "$(( $(date +%s) + 31536000 ))" >/dev/null
wp option update qrms_api_key SIZINTI-lisans-anahtari >/dev/null
wp plugin activate qr-menu-suite qrms-demo-kilidi 2>/dev/null

# https_proxy: suite'in doğrudan curl kullanan ucu da dışarı çıkamasın.
cd "$W"
PHP_CLI_SERVER_WORKERS=8 https_proxy=http://127.0.0.1:9 KOK="$KOK" nohup php -d memory_limit=512M -d max_input_vars=10000 -d request_order=GP -S "127.0.0.1:$PORT" -t "$W" >"$KOK/web.log" 2>&1 &
echo $! > "$KOK/web.pid"
for _ in $(seq 40); do curl -s -o /dev/null "http://127.0.0.1:$PORT/" && break; sleep .25; done

wp --user=yonetici eval-file "$BURASI/tohum.php" "$KOK"
echo "Hazır: WordPress $WP_SURUM, $(php -r 'echo PHP_VERSION;'), $(mariadbd --version | grep -o 'Ver [^ ]*'), http://127.0.0.1:$PORT"
