<?php
/** test.php ve onyuz.php'nin ortak yardımcıları (HTTP, DB dökümü, dosya özeti). */
if ( 'cli' !== PHP_SAPI ) { exit; }
error_reporting( E_ALL );
ini_set( 'memory_limit', '1G' );
mysqli_report( MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT );

$KOK  = getenv( 'KOK' ) ?: '/tmp/qrms-dk-test';
$SITE = 'http://127.0.0.1:' . ( getenv( 'PORT' ) ?: '8099' );
$ADM  = "$SITE/wp-admin/";
$T    = json_decode( file_get_contents( "$KOK/tohum.json" ), true );
$DB   = new mysqli( 'localhost', 'root', '', 'wp', 0, "$KOK/db.sock" );
$DB->set_charset( 'utf8mb4' );
$HATA = 0;

function bolum( $ad ) { echo "\n== $ad\n"; }
function denetle( $kosul, $ad, $ayrinti = '' ) {
	global $HATA;
	if ( ! $kosul ) { ++$HATA; }
	echo ( $kosul ? '  GEÇTİ ' : '  KALDI ' ) . $ad . ( '' !== $ayrinti && ( ! $kosul || strlen( $ayrinti ) < 160 ) ? " — $ayrinti" : '' ) . "\n";
	return $kosul;
}

/* ---------------- HTTP ---------------- */

/** İstekler: [ url, ad=>deger çiftleri|null, dosyalar, başlıklar, izle ] ; sonuç aynı anahtarlarla. */
function gonder( array $istekler, $cerez, $es = 8 ) {
	$mh = curl_multi_init(); $sonuc = array(); $acik = array(); $sira = array_keys( $istekler );
	$ekle = function () use ( &$sira, &$istekler, &$acik, $mh, $cerez ) {
		$k = array_shift( $sira ); $i = $istekler[ $k ];
		$ch = curl_init( $i['url'] );
		$b  = $i['baslik'] ?? array();
		$b[] = 'Cookie: ' . $cerez; $b[] = 'Expect:';
		if ( isset( $i['post'] ) || ! empty( $i['dosya'] ) ) {
			if ( ! empty( $i['dosya'] ) ) {
				$s = 'dk' . md5( $k ); $g = '';
				foreach ( $i['post'] as $p ) { $g .= "--$s\r\nContent-Disposition: form-data; name=\"$p[0]\"\r\n\r\n$p[1]\r\n"; }
				foreach ( $i['dosya'] as $ad => $f ) { $g .= "--$s\r\nContent-Disposition: form-data; name=\"$ad\"; filename=\"$f[0]\"\r\nContent-Type: $f[1]\r\n\r\n$f[2]\r\n"; }
				$b[] = "Content-Type: multipart/form-data; boundary=$s"; $g .= "--$s--\r\n";
			} else {
				$g = implode( '&', array_map( function ( $p ) { return rawurlencode( $p[0] ) . '=' . rawurlencode( $p[1] ); }, $i['post'] ) );
			}
			curl_setopt( $ch, CURLOPT_POSTFIELDS, $g );
		}
		if ( isset( $i['yontem'] ) ) { curl_setopt( $ch, CURLOPT_CUSTOMREQUEST, $i['yontem'] ); if ( isset( $i['govde'] ) ) { curl_setopt( $ch, CURLOPT_POSTFIELDS, $i['govde'] ); } }
		curl_setopt_array( $ch, array( CURLOPT_RETURNTRANSFER => true, CURLOPT_HEADER => true, CURLOPT_HTTPHEADER => $b, CURLOPT_FOLLOWLOCATION => ! empty( $i['izle'] ), CURLOPT_MAXREDIRS => 5, CURLOPT_TIMEOUT => 60, CURLOPT_PROXY => '' ) );
		curl_multi_add_handle( $mh, $ch ); $acik[ (int) $ch ] = array( $k, $ch );
	};
	while ( $sira || $acik ) {
		while ( $sira && count( $acik ) < $es ) { $ekle(); }
		curl_multi_exec( $mh, $c ); curl_multi_select( $mh, 0.2 );
		while ( $m = curl_multi_info_read( $mh ) ) {
			$ch = $m['handle']; $k = $acik[ (int) $ch ][0]; unset( $acik[ (int) $ch ] );
			$h  = curl_getinfo( $ch ); $ham = (string) curl_multi_getcontent( $ch );
			preg_match_all( '/^Location:\s*(\S+)/mi', substr( $ham, 0, $h['header_size'] ), $e );
			$sonuc[ $k ] = array( 'kod' => $h['http_code'], 'url' => $h['url'], 'konum' => $e[1] ? end( $e[1] ) : '', 'govde' => substr( $ham, $h['header_size'] ), 'ust' => substr( $ham, 0, $h['header_size'] ) );
			curl_multi_remove_handle( $mh, $ch ); curl_close( $ch );
		}
	}
	$sirali = array();
	foreach ( $istekler as $k => $_ ) { $sirali[ $k ] = $sonuc[ $k ]; }
	return $sirali;
}
function tek( $istek, $cerez ) { return gonder( array( $istek ), $cerez )[0]; }

/** Gerçek giriş formundan oturum açar: [ çerez, yönlendirme ]. */
function giris( $ad, $ek = '' ) {
	global $SITE;
	$r = tek( array( 'url' => "$SITE/wp-login.php", 'post' => array( array( 'log', $ad ), array( 'pwd', "$ad-parola" ), array( 'wp-submit', '1' ), array( 'redirect_to', $ek ) ), 'baslik' => array( 'Cookie: wordpress_test_cookie=1' ) ), 'wordpress_test_cookie=WP%20Cookie%20check' );
	preg_match_all( '/^Set-Cookie:\s*([^=]+=[^;]*)/mi', $r['ust'], $e );
	return array( implode( '; ', array_unique( $e[1] ) ), $r['konum'] );
}

/* ---------------- Veritabanı ---------------- */

/** Karşılaştırma dışı: transient'ler, cron, session_tokens. */
function suz( $tablo ) {
	return 'wp_options' === $tablo ? " WHERE option_name NOT LIKE '\\_transient\\_%' AND option_name NOT LIKE '\\_site\\_transient\\_%' AND option_name <> 'cron'"
		: ( 'wp_usermeta' === $tablo ? " WHERE meta_key <> 'session_tokens'" : '' );
}
function dokum() {
	global $DB;
	$s = array();
	foreach ( $DB->query( 'SHOW TABLES' )->fetch_all() as $t ) {
		$t = $t[0];
		$s[ $t ] = array( preg_replace( '/ AUTO_INCREMENT=\d+/', '', $DB->query( "SHOW CREATE TABLE `$t`" )->fetch_row()[1] ) );
		foreach ( $DB->query( "SELECT * FROM `$t`" . suz( $t ) )->fetch_all() as $r ) { $s[ $t ][] = json_encode( $r, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE ); }
	}
	return $s;
}
/** Eklenen ve kaybolan satırlar. */
function fark( $a, $b ) {
	$f = array();
	foreach ( $a + $b as $t => $_ ) {
		foreach ( array( '-' => array( $a, $b ), '+' => array( $b, $a ) ) as $im => $c ) {
			foreach ( array_diff( $c[0][ $t ] ?? array(), $c[1][ $t ] ?? array() ) as $r ) { $f[] = "$im $t " . mb_substr( $r, 0, 170 ); }
		}
	}
	return $f;
}
function yedekle() {
	global $DB, $KOK;
	foreach ( $DB->query( 'SHOW TABLES FROM yedek' )->fetch_all() as $t ) { $DB->query( "DROP TABLE yedek.`$t[0]`" ); }
	foreach ( $DB->query( 'SHOW TABLES' )->fetch_all() as $t ) { $DB->query( "CREATE TABLE yedek.`$t[0]` LIKE `$t[0]`" ); $DB->query( "INSERT INTO yedek.`$t[0]` SELECT * FROM `$t[0]`" ); }
	exec( 'rm -rf ' . escapeshellarg( "$KOK/up" ) . ' && cp -a ' . escapeshellarg( "$KOK/wordpress/wp-content/uploads" ) . ' ' . escapeshellarg( "$KOK/up" ) );
}
function geri_yukle( array $f ) {
	global $DB, $KOK;
	foreach ( array_unique( array_map( function ( $x ) { return explode( ' ', $x )[1]; }, $f ) ) as $t ) {
		$DB->query( "DELETE FROM `$t`" . suz( $t ) );
		if ( 'wp_options' === $t ) { $DB->query( "DELETE FROM `$t` WHERE option_name <> 'cron'" ); }
		if ( $DB->query( "SHOW TABLES FROM yedek LIKE '$t'" )->num_rows ) { $DB->query( "INSERT INTO `$t` SELECT * FROM yedek.`$t`" . suz( $t ) ); }
		else { $DB->query( "DROP TABLE `$t`" ); }
	}
	exec( 'rsync -a --delete ' . escapeshellarg( "$KOK/up/" ) . ' ' . escapeshellarg( "$KOK/wordpress/wp-content/uploads/" ) . ' 2>/dev/null || { rm -rf ' . escapeshellarg( "$KOK/wordpress/wp-content/uploads" ) . ' && cp -a ' . escapeshellarg( "$KOK/up" ) . ' ' . escapeshellarg( "$KOK/wordpress/wp-content/uploads" ) . '; }' );
}
function dosyalar() {
	global $KOK;
	$d = "$KOK/wordpress/wp-content/uploads"; $s = array();
	foreach ( new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $d, FilesystemIterator::SKIP_DOTS ), RecursiveIteratorIterator::SELF_FIRST ) as $f ) { $s[] = substr( $f->getPathname(), strlen( $d ) ) . ' ' . ( $f->isDir() ? 'dizin' : md5_file( $f->getPathname() ) ); }
	sort( $s );
	return $s;
}
function kisalt( array $f, $n = 12 ) { return $f ? "\n      " . implode( "\n      ", array_slice( $f, 0, $n ) ) . ( count( $f ) > $n ? "\n      … +" . ( count( $f ) - $n ) : '' ) : ''; }
