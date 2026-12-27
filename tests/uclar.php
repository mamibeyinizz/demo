<?php
/**
 * Ana eklentide sınıflandırılmamış yeni wp_ajax_/admin_post_/REST ucu var mı?
 *
 * Ana eklentinin yeni zip'ini depo köküne koyun, sonra: tests/kur.sh && php tests/uclar.php
 * Listeyi (tests/uclar.txt) elle gözden geçirip güncellemek için: php tests/uclar.php --yaz
 *
 * İki kaynak birleştirilir: çalışan WordPress'teki kayıtlı kancalar (döngüyle üretilenleri
 * yakalar) ve kaynak taraması (koşula bağlı kaydedilenleri yakalar).
 */
require __DIR__ . '/ortak.php';

$LISTE  = __DIR__ . '/uclar.txt';
$EKLENTI = "$KOK/wordpress/wp-content/plugins/qr-menu-suite";

// Koşula bağlı kayıt: kullanıcı açma ucu yalnız "ana site"de kaydolur.
$DB->query( "REPLACE INTO wp_options (option_name, option_value, autoload) VALUES ('qmo_ana_site', '1', 'yes')" );
$r = tek( array( 'url' => "{$ADM}admin-ajax.php", 'post' => array( array( 'action', 'qrms_dk_uclar' ) ), 'baslik' => array( 'X-DK-Liste: eklenti' ) ), giris( 'yonetici' )[0] );
$DB->query( "DELETE FROM wp_options WHERE option_name = 'qmo_ana_site'" );
$canli = json_decode( $r['govde'], true );
if ( ! is_array( $canli ) || count( $canli ) < 50 ) {
	echo "Uç listesi alınamadı (HTTP {$r['kod']}). Önce tests/kur.sh çalıştırın.\n";
	exit( 2 );
}

// Kaynak taraması: sabit adlar.
$kaynak = array();
foreach ( new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $EKLENTI, FilesystemIterator::SKIP_DOTS ) ) as $f ) {
	if ( 'php' !== $f->getExtension() || false !== strpos( $f->getPathname(), '/tests/' ) ) {
		continue;
	}
	$kod = file_get_contents( $f->getPathname() );
	preg_match_all( '/add_action\(\s*[\'"](wp_ajax_nopriv|wp_ajax|admin_post_nopriv|admin_post|admin_action)_([a-zA-Z0-9_-]+)[\'"]\s*,/', $kod, $e, PREG_SET_ORDER );
	foreach ( $e as $x ) {
		$kaynak[] = str_replace( 'wp_', '', $x[1] ) . ' ' . $x[2];
	}
}
$uclar = array_unique( array_merge( $canli, $kaynak ) );
sort( $uclar );

$liste = array();
foreach ( is_file( $LISTE ) ? file( $LISTE, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES ) : array() as $satir ) {
	if ( '#' !== $satir[0] ) {
		list( $tur, $ad, $karar ) = preg_split( '/\s+/', $satir );
		$liste[ "$tur $ad" ] = $karar;
	}
}

if ( in_array( '--yaz', $argv, true ) ) {
	// Karar, eklentinin kendi sabitlerinden türetilir; yeni satırları elle okuyup onaylayın.
	define( 'ABSPATH', __DIR__ );
	$d = dirname( __DIR__ ) . '/qrms-demo-kilidi/includes/';
	require $d . 'class-qrms-dk-istek.php';
	require $d . 'class-qrms-dk-onyuz.php';
	$out = "# tür ad karar — kisa: demo sitede kısa devre; serbest: ziyaretçiye açık; okuma: demo hesabına açık; red: demo hesabına kapalı\n";
	foreach ( $uclar as $u ) {
		list( $tur, $ad ) = explode( ' ', $u, 2 );
		if ( 'rest' === $tur ) {
			$karar = preg_match( '#:/(qrservis/v1/order|qrms/v1/paket-siparis)$#', $ad ) ? 'kisa' : ( 0 === strpos( $ad, 'GET:' ) ? 'serbest' : 'red' );
		} elseif ( 'ajax_nopriv' === $tur ) {
			$karar = in_array( $ad, QRMS_DK_Onyuz::AJAX, true ) ? 'kisa' : 'serbest';
		} else {
			$karar = in_array( $ad, QRMS_DK_Istek::AJAX_OKUMA, true ) ? 'okuma' : 'red';
		}
		$out .= "$u $karar\n";
	}
	file_put_contents( $LISTE, $out );
	echo count( $uclar ) . " uç yazıldı: $LISTE\n";
	exit( 0 );
}

$yeni = array_diff( $uclar, array_keys( $liste ) );
$yok  = array_diff( array_keys( $liste ), $uclar );
echo count( $uclar ) . ' uç bulundu, ' . count( $liste ) . " uç sınıflandırılmış.\n";
foreach ( $yeni as $u ) {
	echo "SINIFLANDIRILMAMIŞ: $u\n";
}
foreach ( $yok as $u ) {
	echo "bilgi: listede var, eklentide yok: $u\n";
}
exit( $yeni ? 1 : 0 );
