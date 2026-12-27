<?php
/**
 * Güvenlik denetimi düzeltmeleri: ziyaretçi analiz kotası, sohbet maliyeti, demo çereziyle stok kontrolü ve wp-cron.
 * Önce kur.sh çalışmış olmalı (taze site). php guvenlik.php
 */
require __DIR__ . '/ortak.php';

$W   = "$KOK/wordpress";
$ONB = getenv( 'ONBELLEK' ) ?: '/tmp/qrms-dk-onbellek';

function wp_php( $kodu ) {
	global $KOK, $W, $ONB;
	file_put_contents( "$KOK/parca.php", "<?php\n$kodu" );
	return trim( (string) shell_exec( 'php -d memory_limit=512M ' . escapeshellarg( "$ONB/wp-cli.phar" ) . ' --allow-root --path=' . escapeshellarg( $W ) . ' eval-file ' . escapeshellarg( "$KOK/parca.php" ) . ' 2>&1' ) );
}
function demo_site( $acik ) {
	global $KOK;
	$acik ? touch( "$KOK/demo-site" ) : @unlink( "$KOK/demo-site" );
	clearstatcache();
}
function ajax_istek( array $v, array $baslik = array() ) {
	global $ADM;
	$c = array();
	foreach ( $v as $k => $d ) { $c[] = array( $k, (string) $d ); }
	return array( 'url' => "{$ADM}admin-ajax.php", 'post' => $c, 'baslik' => $baslik );
}
function satir() { global $DB; return (int) $DB->query( 'SELECT COUNT(*) FROM wp_rma_analytics' )->fetch_row()[0]; }
function transient_sil() { global $DB; $DB->query( "DELETE FROM wp_options WHERE option_name LIKE '\\_transient\\_%' OR option_name LIKE '\\_site\\_transient\\_%'" ); }
function dis() { global $KOK; return is_file( "$KOK/dis.log" ) ? file( "$KOK/dis.log", FILE_IGNORE_NEW_LINES ) : array(); }

$demo = giris( 'demo' )[0];
$yon  = giris( 'yonetici' )[0];
$urun = $T['urun'][0];
$na   = wp_php( 'echo wp_create_nonce( "qrms_analitik_onyuz" );' );

/** $n adet ürün detayı olayı (istek başına 2 satır): [ eklenen satır, yanıt kodları ]. */
function olay( $n, $cerez = '' ) {
	global $na, $urun;
	$once = satir();
	$s    = gonder( array_fill( 0, $n, ajax_istek( array( 'action' => 'qrms_analitik_onyuz', 'nonce' => $na, 'tip' => 'item_detail_open', 'item_id' => $urun, 'tik' => 1 ), $cerez ? array( 'X-DK-Nonce: 1' ) : array() ) ), $cerez );
	return array( satir() - $once, array_values( array_unique( array_column( $s, 'kod' ) ) ) );
}

bolum( '1) Analiz kotası: herkese açık uçtan sınırsız satır yazılamaz' );
demo_site( false );
transient_sil();
list( $n ) = olay( 200 );
denetle( 400 === $n, 'kontrol: sabit kapalıyken 200 istek 400 satır', "$n" );
demo_site( true );
transient_sil();
$gunluk_boy = (int) @filesize( "$W/wp-content/debug.log" );
list( $n, $kod ) = olay( 200 );
denetle( 300 === $n && array( 200 ) === $kod, 'sabit açık: IP başına saatte 300 satır, yanıtlar 200', "$n " . json_encode( $kod ) );
clearstatcache();
denetle( false === strpos( (string) @file_get_contents( "$W/wp-content/debug.log", false, null, $gunluk_boy ), 'Analytics insert failed' ), 'kota dolunca hata günlüğü şişmiyor' );
list( $n ) = olay( 20, $yon );
denetle( 40 === $n, 'yönetici kotaya girmiyor', "$n" );
$once = satir();
wp_php( 'QRMS_Analitik::kaydet( array( "event_type" => "menu_view" ) );' );
denetle( satir() === $once + 1, 'WP-CLI (örnek veri) kotaya girmiyor' );
transient_sil();
wp_php( 'set_transient( "qrms_dk_an_gun", array( "n" => 5000, "t" => time() ), DAY_IN_SECONDS );' );
list( $n ) = olay( 5 );
denetle( 0 === $n, 'site genelinde günlük 5000 sınırı', "$n" );
transient_sil();

$once = satir();
$r = tek( array( 'url' => "$SITE/", 'baslik' => array( 'X-DK-Kilit: 1' ) ), '' );
denetle( false !== strpos( $r['govde'], 'bitti' ) && satir() === $once + 200, 'ana eklentinin kilidi altında yazarken sayaç kilitlenmiyor', $r['kod'] . ' ' . ( satir() - $once ) );
transient_sil();

bolum( '2) Sohbet maliyeti: geçmiş ve IP sınırı kısaltılır' );
$gecmis = array();
for ( $i = 0; $i < 20; $i++ ) { $gecmis[] = array( 'role' => $i % 2 ? 'model' : 'user', 'parts' => array( array( 'text' => str_repeat( 'ş"\\', 1400 ) ) ) ); }
$sohbet = function ( $gecmis_alani, $cerez ) {
	$r = tek( ajax_istek( array( 'action' => 'gemini_chat_req', 'message' => 'x' ) + $gecmis_alani, array( 'X-DK-Sohbet: 1' ) ), $cerez );
	return array( $r['kod'], json_decode( $r['govde'], true ) );
};
foreach ( array( 'oturumsuz' => '', 'demo' => $demo ) as $kim => $cerez ) {
	demo_site( false );
	list( , $j ) = $sohbet( array( 'history' => json_encode( $gecmis ) ), $cerez );
	denetle( 20 === ( $j['tur'] ?? 0 ) && 400 === $j['sinir'], "$kim, sabit kapalı: geçmiş ve sınır olduğu gibi", json_encode( $j ) );
	demo_site( true );
	list( , $j ) = $sohbet( array( 'history' => json_encode( $gecmis ) ), $cerez );
	denetle( 8 === ( $j['tur'] ?? 0 ) && 4800 === $j['karakter'] && 30 === $j['sinir'], "$kim, sabit açık: 8 tur x 600 karakter, saatte 30 soru", json_encode( $j ) );
}
list( $kod, $j ) = $sohbet( array( 'history[]' => 'x' ), '' );
denetle( 200 === $kod && 0 === ( $j['tur'] ?? -1 ), 'dizi gelen geçmiş boşaltılır', "$kod " . json_encode( $j ) );

bolum( '3) Demo isteği stok yedek kontrolünün turunu harcamaz' );
demo_site( false );
$isaret = function ( $cerez ) use ( $DB, $SITE ) {
	transient_sil();
	tek( array( 'url' => "$SITE/" ), $cerez );
	return $DB->query( "SELECT 1 FROM wp_options WHERE option_name = '_transient_qmo_uy_fallback_kontrol'" )->num_rows;
};
denetle( 0 === $isaret( $demo ), 'demo isteği "kontrol edildi" işareti koymuyor' );
denetle( 1 === $isaret( '' ), 'kontrol: oturumsuz istek kontrolü çalıştırıyor' );

// En sonda: oturumsuz cron çalışması ana eklentinin lisans durumunu değiştirir.
bolum( '4) wp-cron.php demo çereziyle iş yaptırmaz' );
demo_site( false );
$vadesi_gelsin = '$y = array(); $i = 0; foreach ( _get_cron_array() as $h ) { $y[ time() - 3600 + $i++ ] = $h; } _set_cron_array( $y ); echo count( $y );';
denetle( (int) wp_php( $vadesi_gelsin ) > 3, 'vadesi gelmiş cron olayları var' );
transient_sil();
@unlink( "$KOK/dis.log" );
$d0 = dokum();
for ( $i = 0; $i < 3; $i++ ) { tek( array( 'url' => "$SITE/wp-cron.php" ), $demo ); }
denetle( ! dis() && ! fark( $d0, dokum() ), '3 demo çağrısı: dış istek 0, DB farkı 0', implode( ' | ', dis() ) );
denetle( 0 === $DB->query( "SELECT 1 FROM wp_options WHERE option_name = '_transient_doing_cron'" )->num_rows, 'cron kilidi alınmadı' );
tek( array( 'url' => "$SITE/wp-cron.php" ), '' );
sleep( 1 );
denetle( dis() && fark( $d0, dokum() ), 'kontrol: oturumsuz çağrı olayları çalıştırıyor', implode( ' | ', dis() ) );

demo_site( false );
echo "\nHATA SAYISI: $HATA\n";
exit( $HATA ? 1 : 0 );
