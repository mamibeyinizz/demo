<?php
/**
 * Uçtan uca test. Önce kur.sh çalışmış olmalı. php test.php
 */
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

/* ---------------- Sayfa çözümleme ---------------- */

function mutlak( $href, $taban ) {
	global $SITE, $ADM;
	$href = trim( $href );
	if ( '' === $href ) { return $taban; }
	if ( '#' === $href[0] || preg_match( '/^(javascript|mailto|tel|data|blob):/i', $href ) ) { return ''; }
	if ( '?' === $href[0] ) { $href = strtok( $taban, '?' ) . $href; }
	elseif ( 0 === strpos( $href, '//' ) ) { return ''; }
	elseif ( '/' === $href[0] ) { $href = $SITE . $href; }
	elseif ( ! preg_match( '#^https?://#i', $href ) ) { $href = $ADM . $href; }
	return 0 === strpos( $href, $ADM ) ? strtok( $href, '#' ) : '';
}
function xpath( $html ) { $d = new DOMDocument(); @$d->loadHTML( '<?xml encoding="utf-8">' . $html ); return new DOMXPath( $d ); }

/** Sayfadaki formlar → istekler. Değerler değiştirilir ki yönetici kontrolünde fark doğsun. */
function formlar( $html, $taban ) {
	$x = xpath( $html ); $s = array();
	foreach ( $x->query( '//form' ) as $f ) {
		$alan = array(); $dosya = array(); $dugme = array(); $imza = array();
		$id   = $f->getAttribute( 'id' );
		foreach ( $x->query( './/input|.//select|.//textarea|.//button' . ( $id ? "|//*[@form='$id']" : '' ), $f ) as $e ) {
			$ad = $e->getAttribute( 'name' ); $tur = strtolower( $e->getAttribute( 'type' ) );
			if ( 'button' === $e->nodeName || in_array( $tur, array( 'submit', 'image', 'button', 'reset' ), true ) ) {
				if ( $ad && 'reset' !== $tur && 'button' !== $tur ) { $dugme[] = array( $ad, $e->getAttribute( 'value' ) ); }
				continue;
			}
			if ( ! $ad ) { continue; }
			$imza[] = $ad; $d = $e->getAttribute( 'value' );
			if ( 'file' === $tur ) { $dosya[ $ad ] = ornek_dosya( $ad ); continue; }
			if ( 'textarea' === $e->nodeName ) { $d = $e->textContent . ' X'; }
			elseif ( 'select' === $e->nodeName ) {
				$d = '';
				foreach ( $x->query( './/option', $e ) as $o ) { $v = $o->hasAttribute( 'value' ) ? $o->getAttribute( 'value' ) : $o->textContent; if ( ! $o->hasAttribute( 'selected' ) && '' !== $v && '-1' !== $v ) { $d = $v; } }
			} elseif ( 'checkbox' === $tur ) { $d = '' === $d ? 'on' : $d; }
			elseif ( 'radio' === $tur && $e->hasAttribute( 'checked' ) ) { continue; }
			elseif ( 'number' === $tur || 'range' === $tur ) { $d = (string) ( (int) $d + 1 ); }
			elseif ( in_array( $tur, array( '', 'text', 'search' ), true ) ) { $d .= '' === $d ? 'DK' : ' X'; }
			$alan[] = array( $ad, $d );
		}
		$url = mutlak( $f->getAttribute( 'action' ), $taban );
		if ( '' === $url ) { continue; }
		$post = 'post' === strtolower( $f->getAttribute( 'method' ) );
		foreach ( $dugme ?: array( null ) as $b ) {
			$c = $b ? array_merge( $alan, array( $b ) ) : $alan;
			$eylem = implode( ',', array_column( array_filter( $c, function ( $p ) { return in_array( $p[0], array( 'action', 'option_page', 'page', 'taxonomy', 'post_type' ), true ); } ), 1 ) );
			$anahtar = ( $post ? 'POST ' : 'GET ' ) . preg_replace( '/^.*wp-admin./', '', strtok( $url, '?' ) ) . " [$eylem]" . ( $b ? " {$b[0]}" . ( strlen( $b[1] ) < 20 ? "=$b[1]" : '' ) : '' ) . ' #' . substr( md5( implode( ',', array_unique( $imza ) ) . ( $b[0] ?? '' ) ), 0, 5 );
			if ( $post ) { $s[ $anahtar ] = array( 'url' => $url, 'post' => $c, 'dosya' => $dosya ); }
			else { $s[ $anahtar ] = array( 'url' => strtok( $url, '?' ) . '?' . implode( '&', array_map( function ( $p ) { return rawurlencode( $p[0] ) . '=' . rawurlencode( $p[1] ); }, $c ) ) ); }
		}
	}
	return $s;
}
function ornek_dosya( $ad ) {
	if ( false !== stripos( $ad, 'json' ) ) { return array( 'm.json', 'application/json', json_encode( array( 'items' => array( array( 'title' => 'DK Ürün', 'price' => '1' ) ) ) ) ); }
	if ( false !== stripos( $ad, 'csv' ) || false !== stripos( $ad, 'dosya' ) ) { return array( 'm.csv', 'text/csv', "Ürün Adı,Açıklama,Fiyat,Kategori\nDK Ürün,a,10,Kebaplar\n" ); }
	return array( 'g.png', 'image/png', base64_decode( 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==' ) );
}
/** Nonce'lu ya da iş yaptıran GET bağlantıları (href + data-* + JS içindeki). */
function nonce_baglantilari( $html, $taban ) {
	$s = array(); $ham = array();
	foreach ( xpath( $html )->query( '//@href|//@data-href|//@data-url' ) as $a ) { $ham[] = $a->nodeValue; }
	preg_match_all( '#https?:\\\\?/\\\\?/[^"\'<>\s]+wp-admin[^"\'<>\s]+#', $html, $e );
	foreach ( $e[0] as $u ) { $ham[] = html_entity_decode( str_replace( '\\/', '/', $u ) ); }
	foreach ( $ham as $h ) {
		$u = mutlak( $h, $taban );
		if ( $u && preg_match( '/[?&](_?wp_?nonce|nonce|_ajax_nonce|security|action|\w+_action)=/', $u ) && ! preg_match( '/[?&]action=edit(&|$)/', $u ) ) { $s[ 'GET ' . preg_replace( array( '/^.*wp-admin./', '/([?&](_?wp_?nonce|nonce|security))=\w+/', '/&_wp_http_referer=[^&]*/' ), array( '', '$1=…', '' ), $u ) ] = array( 'url' => $u ); }
	}
	return $s;
}

/** Tüm wp_ajax_* / admin_post_* uçları için dolu istekler. */
function uc_istekleri( array $uclar ) {
	global $ADM, $T;
	$u = $T['urun'][0]; $k = $T['terim']['rma_category'];
	$nonce = array();
	foreach ( array( 'nonce', 'security', '_wpnonce', '_ajax_nonce', 'rma_ceviri_import_nonce', 'rma_ceviri_export_nonce', 'rma_ceviri_yetim_nonce', 'rma_ceviri_pasif_dil_nonce', 'qmo_uy_mark_nonce', 'qmo_uy_csv_nonce', 'qmo_uy_csv_confirm_nonce', 'qrm_review_nonce', 'qrm_cf_nonce' ) as $n ) { $nonce[] = array( $n, '1' ); }
	$genel = array( 'id' => $u, 'urun' => $u, 'post' => $u, 'post_id' => $u, 'status' => '1', 'aktif' => '0', 'active' => '0', 'title' => 'DK', 'amount' => '5', 'direction' => 'decrease', 'calc_type' => 'percent', 'scope_type' => 'all' );
	$ozel  = array(
		'rma_toggle_status' => array( 'status' => 'draft' ), 'rma_save_category_order' => array( 'order[]' => $k[1], 'order[1]' => $k[0] ), 'rma_save_suggestions' => array( 'mode' => 'manual', 'manual_ids[]' => $u ),
		'qmo_banner_sira_kaydet' => array( 'order[1]' => $T['banner'] ), 'qmo_banner_satir_kaydet' => array( 'banner' => $T['banner'], 'aktif' => '0', 'gorsel' => $T['ek'], 'odak' => 'top' ), 'qmo_banner_gorsel_olustur' => array( 'baslik' => 'DK', 'gorsel' => 'data:image/png;base64,' . base64_encode( ornek_dosya( 'g' )[2] ) ), 'qmo_banner_kampanya_olustur' => array( 'baslik' => 'DK', 'gorsel' => $T['ek'], 'odak' => 'center', 'link' => '' ),
		'rma_kampanya_kaydet' => array( 'kampanya_id' => 0, 'uygula' => '1' ), 'rma_kampanya_sil' => array( 'kampanya_id' => $T['kampanya'] ), 'rma_kampanya_geri_al' => array( 'kampanya_id' => $T['kampanya'] ),
		'qmo_uy_isaretle' => array( 'qmo_uy_malzeme_id' => $T['terim']['rma_ingredient'][0], 'qmo_uy_urunler[]' => $u, 'qmo_uy_bitis' => gmdate( 'Y-m-d\TH:i', time() + 2 * 86400 ) ), 'qmo_uy_aktiflestir' => array( 'urun_id' => $u ),
		'qrms_mm_maliyet' => array( 'maliyet' => '42' ), 'qrms_mm_recete' => array( 'recete' => '[{"ad":"Et","miktar":"1","birim":"kg","fiyat":"10"}]' ),
		'qrmgm_save_section' => array( 'id' => 0 ), 'qrmgm_delete_section' => array( 'id' => $T['bolum'] ), 'qrmgm_toggle_section_status' => array( 'id' => $T['bolum'] ), 'qrmgm_reorder_sections' => array( 'order[]' => $T['resim'], 'order[1]' => $T['bolum'] ), 'qrmgm_save_image' => array( 'id' => $T['resim'] ), 'qrmgm_delete_image' => array( 'id' => $T['resim'] ), 'qrmgm_toggle_image_status' => array( 'id' => $T['resim'] ), 'qrmgm_toggle_image_featured' => array( 'id' => $T['resim'], 'featured' => '1' ), 'qrmgm_duplicate_image' => array( 'id' => $T['resim'] ), 'qrmgm_reorder_images' => array( 'section_id' => $T['bolum'], 'order[]' => $u, 'order[1]' => $T['resim'] ), 'qrmgm_upload_image' => array( 'section_id' => $T['bolum'] ), 'qrmgm_get_section_images' => array( 'section_id' => $T['bolum'] ), 'qrmgm_save_settings' => array( 'columns' => '5' ),
		'qrms_hizli_ayar_kaydet' => array( 'anahtar' => 'hf-atla', 'deger' => '0', 'onay' => '1' ), 'qmo_chatbot_toggle' => array( 'aktif' => '1' ), 'qmo_chatbot_gecmis_sil' => array( 'id' => 1 ), 'qmo_chatbot_gecmis_toplu_sil' => array( 'ids[]' => 1 ), 'qmo_chatbot_bilinmeyen_coz' => array( 'id' => 1 ), 'qmo_chatbot_bilinmeyen_soruya' => array( 'id' => 1 ), 'qmo_chatbot_oneri_kural_sil' => array( 'id' => 1 ), 'qmo_chatbot_oneri_kural_toggle' => array( 'id' => 1, 'aktif' => '0' ), 'qmo_chatbot_oneri_kural_ekle' => array( 'kaynak' => $u, 'hedef' => $T['urun'][2], 'agirlik' => 70 ), 'qmo_chatbot_oneri_urun_kaydet' => array( "urunler[0][id]" => $u, "urunler[$u]" => '80' ), 'qmo_chatbot_canli_mesaj_gonder' => array( 'oturum_id' => 'oturum1', 'mesaj' => 'DK' ), 'qmo_chatbot_canli_kapat' => array( 'oturum_id' => 'oturum1' ), 'qmo_chatbot_canli_yazisma' => array( 'oturum_id' => 'oturum1' ), 'qmo_chatbot_oturum_getir' => array( 'oturum_id' => 'oturum1' ),
		'qrm_review_workflow_save' => array( 'id' => $T['yorum'][0], 'workflow_status' => 'resolved', 'internal_note' => 'DK' ), 'qrm_reward_cashier_mark_used' => array( 'code' => $T['kod'] ), 'qrm_reward_admin_lookup' => array( 'code' => $T['kod'] ), 'qrm_revoke_consent' => array( 'consent_id' => $T['yorum'][1], 'consent_source' => 'review' ), 'qrms_analitik_saklama' => array( 'saklama_gun' => '90' ),
		'qmo_sepet_ayar_kaydet' => array(), 'qmo_slider_kaydet' => array( 'qmo_slider_settings[autoplay]' => '7000' ), 'qmo_banner_ayar_kaydet' => array( 'qmo_banner_slider_settings[autoplay]' => '7000' ), 'rma_ekstra_listeleri_kaydet' => array( 'rma_ekstra_listeleri[0][ad]' => 'DK', 'rma_ekstra_listeleri[0][secenekler][0][ad]' => 'S', 'rma_ekstra_listeleri[0][secenekler][0][fiyat]' => '1' ), 'rma_ozel_rozet_kaydet' => array( 'rma_ozel_rozetler[0][ad]' => 'DK', 'rma_ozel_rozetler[0][etiket]' => 'DK' ),
		'qrms_smtp_kaydet' => array( 'qrms_smtp[host]' => 'dk.example.com' ), 'qrms_login_kaydet' => array( 'qrms_login[aktif]' => '1' ), 'rma_ceviri_yetim_temizle' => array( 'rma_ceviri_yetim_onay' => '1' ), 'rma_ceviri_pasif_dil_temizle' => array( 'rma_ceviri_pasif_dil_onay' => '1' ), 'qrms_acil_giris' => array( 'pin' => '1245' ), 'qrms_acil_kaydet' => array( 'hedef' => 'qr-galeri' ), 'qmo_sa_kaldir' => array( 'qmo_sa_kaldir_onay' => '1' ), 'qrms_sp_durum' => array( 'eski' => 'bekliyor', 'yeni' => 'tamamlandi' ), 'qrms_tasima_hazirla' => array( 'gruplar[]' => 'ayarlar' ),
		'qrm_submit_review' => array( 'rating' => '5', 'comment' => 'DK yorum', 'customer_name' => 'DK' ), 'qrm_submit_custom_form' => array( 'form_id' => $T['form'], 'ad' => 'DK' ), 'qmo_sepet_olay' => array( 'olaylar' => '[{"event_type":"cart_add","product_id":' . $u . '}]' ),
	);
	$s = array();
	foreach ( $uclar as $c ) {
		$p = array_merge( $genel, $ozel[ $c['ad'] ] ?? array() );
		$cift = array( array( 'action', $c['ad'] ) );
		foreach ( $p as $ad => $d ) { $cift[] = array( $ad, (string) $d ); }
		$cift  = array_merge( $cift, $nonce );
		$dosya = array( 'qrmgm_upload_image' => array( 'file' => ornek_dosya( 'g' ) ), 'rma_ceviri_import' => array( 'rma_ceviri_dosya' => array( 'c.csv', 'text/csv', "item_id,item_type,field,original_text,original_hash,en\n$u,product,title,Adana Kebap,,DK Kebab\n" ) ), 'qmo_uy_csv_import_preview' => array( 'qmo_uy_csv_file' => array( 'm.csv', 'text/csv', "ID;Başlık;Kategori;Fiyat;Malzemeler\n$u;Adana Kebap;Kebaplar;999;Domates\n" ) ), 'qrms_tasima_hazirla' => array( 'paket' => array( 'p.json', 'application/json', json_encode( array( 'format' => 'qrms-tasima', 'surum' => 1, 'gruplar' => array( 'ayarlar' ), 'kaynak' => array( 'home' => 'http://dk.example.com', 'uploads' => 'http://dk.example.com/u' ), 'secenekler' => array( 'blogdescription' => 'DK taşıma' ) ) ) ) ) )[ $c['ad'] ] ?? array();
		$h = array( 'X-DK-Nonce: 1' );
		$q = '?' . implode( '&', array_map( function ( $x ) { return rawurlencode( $x[0] ) . '=' . rawurlencode( $x[1] ); }, $cift ) );
		$y = array( 'wp_ajax' => 'admin-ajax.php', 'admin_post' => 'admin-post.php', 'admin_action' => 'admin.php' )[ $c['tur'] ];
		$s[ "POST $y {$c['ad']}" ] = array( 'url' => $ADM . $y, 'post' => $cift, 'dosya' => $dosya, 'baslik' => $h );
		$s[ "GET $y {$c['ad']}" ]  = array( 'url' => $ADM . $y . $q, 'baslik' => $h );
	}
	return $s;
}
function katmanla( array $i, $katman ) { foreach ( $i as &$x ) { $x['baslik'][] = "X-DK-Katman: $katman"; } return $i; }

/** Taranan sayfalarda adıyla bulunan tek işlemler. */
function tekil_islemler( array $sayfalar ) {
	$s = array(); $tum = array();
	foreach ( $sayfalar as $x ) { $tum += nonce_baglantilari( $x['govde'], $x['url'] ); }
	foreach ( $tum as $ad => $i ) {
		if ( preg_match( '/qr-masa.*action=delete/', $ad ) ) { $s['masa sil'] = $i; }
		if ( preg_match( '/rma_duplicate_post/', $ad ) ) { $s['ürün çoğalt'] = $i; }
		if ( preg_match( '/page=qrms-yf-yorumlar&action=(approve|unapprove|delete)&id=/', $ad, $e ) ) { $s[ array( 'approve' => 'yorum onayla', 'unapprove' => 'yorum yayından kaldır', 'delete' => 'yorum sil' )[ $e[1] ] ] = $i; }
		if ( preg_match( '/cf_action=delete/', $ad ) ) { $s['form yorumu sil (cf_action)'] = $i; }
	}
	ksort( $s );
	return $s;
}

/** Çok adımlı işlemler: ikinci adım birincinin döndürdüğü jetonu ister. Ulaşılan son yanıtları döner. */
function zincirler( array $su, $cerez, $katman = '' ) {
	$ek = function ( $i, array $alan = array(), $cz = '' ) use ( $cerez, $katman ) {
		$i['post'] = array_merge( array_values( array_filter( $i['post'], function ( $p ) use ( $alan ) { return ! isset( $alan[ $p[0] ] ); } ) ), array_map( function ( $k ) use ( $alan ) { return array( $k, $alan[ $k ] ); }, array_keys( $alan ) ) );
		if ( $katman ) { $i['baslik'][] = "X-DK-Katman: $katman"; }
		return tek( $i, $cerez . $cz );
	};
	$s = array();
	$r = $ek( $su['POST admin-post.php qmo_uy_csv_import_preview'] );
	parse_str( (string) parse_url( $r['konum'], PHP_URL_QUERY ), $q );
	$s['malzeme CSV önizle → uygula'] = $ek( $su['POST admin-post.php qmo_uy_csv_import_confirm'], array( 'qmo_uy_csv_token' => $q['qmo_uy_csv_token'] ?? 'yok' ) );
	$r = $ek( $su['POST admin-post.php qrms_acil_giris'] );
	preg_match( '/^Set-Cookie:\s*(qrms_acil=[^;]+)/mi', $r['ust'], $e );
	$s['acil durum PIN → modül kapat'] = $ek( $su['POST admin-post.php qrms_acil_kaydet'], array(), '; ' . ( $e[1] ?? 'yok=1' ) );
	$j = json_decode( $ek( $su['POST admin-ajax.php qrms_tasima_hazirla'] )['govde'], true );
	for ( $n = 0; $n < 8; ++$n ) { $s['taşıma paketi hazırla → uygula'] = $ek( $su['POST admin-ajax.php qrms_tasima_adim'], array( 'token' => $j['data']['token'] ?? 'yok' ) ); }
	return $s;
}

/** Panel tarayıcısı: kayıtlı sayfalar + bağlantılardan ulaşılan okuma ekranları. */
function tara( $cerez, array $baslangic ) {
	global $ADM;
	$kuyruk = array_fill_keys( $baslangic, 1 ); $s = array();
	while ( $kuyruk && count( $s ) < 600 ) {
		$tur = array(); foreach ( $kuyruk as $u => $_ ) { $tur[ $u ] = array( 'url' => $u, 'izle' => 1 ); } $kuyruk = array();
		foreach ( gonder( $tur, $cerez ) as $u => $r ) {
			$s[ $u ] = $r;
			foreach ( xpath( $r['govde'] ?: '<p>' )->query( '//a/@href' ) as $a ) {
				$h = mutlak( $a->nodeValue, $r['url'] );
				if ( ! $h || preg_match( '/nonce=|[?&]\w*action=(?!edit(&|$))|_wp_http_referer|[?&](demo|orderby|order|paged)=/', $h ) ) { continue; }
				if ( ! preg_match( '#wp-admin/(admin\.php\?page=(qrms|qrm-|qrm_|qrmgm-|rma_|qmo|splash)|edit\.php\?(.*&)?post_type=(rma_menu_item|qmo_slide|qmo_banner_slide)|post\.php\?post=|(edit-tags|term)\.php\?(.*&)?taxonomy=rma_(category|allergen|ingredient))#', $h ) ) { continue; }
				if ( ! isset( $s[ $h ] ) && ! isset( $tur[ $h ] ) ) { $kuyruk[ $h ] = 1; }
			}
		}
	}
	return $s;
}
function metin( $html ) { $html = preg_replace( '#<(script|style)\b.*?</\1>#si', '', $html ); $m = preg_match( '#id="wpbody-content".*#s', $html, $e ) ? $e[0] : $html; return trim( preg_replace( '/\s+/', ' ', html_entity_decode( strip_tags( $m ) ) ) ); }
function sayfa_mi( $url, $slug ) { parse_str( (string) parse_url( $url, PHP_URL_QUERY ), $q ); return ( $q['page'] ?? '' ) === $slug; }

/* ================================================================== */

$bas = microtime( true );

bolum( '1. Giriş ve yönlendirme' );
list( $CY, $ky ) = giris( 'yonetici' );
list( $CD, $kd ) = giris( 'demo', $ADM . 'profile.php' );
list( $CG, $kg ) = giris( 'garson' );
denetle( $ADM . 'admin.php?page=qrms-overview' === $kd, 'demo girişi → overview (redirect_to=profile.php verilse de)', $kd );
denetle( sayfa_mi( $ky, 'qrms-overview' ), 'yönetici girişi eskisi gibi', $ky );
denetle( false !== strpos( $kg, 'servis' ), 'garson girişi servis paneline', $kg );

bolum( '2. Panel taraması' );
$slug = json_decode( tek( array( 'url' => $ADM . 'admin.php?page=qrms-overview', 'baslik' => array( 'X-DK-Liste: sayfalar' ) ), $CY )['govde'], true );
$UCLAR = json_decode( tek( array( 'url' => $ADM . 'admin.php?page=qrms-overview', 'baslik' => array( 'X-DK-Liste: uclar' ) ), $CY )['govde'], true );
$ilk = array();
foreach ( $slug as $s ) {
	$s = html_entity_decode( $s );
	if ( preg_match( '/^(qrms|qrm-|qrm_|qrmgm-|rma_|qmo|splash)[\w-]*$/', $s ) ) { $ilk[] = $ADM . "admin.php?page=$s"; }
	elseif ( preg_match( '/rma_menu_item|qmo_slide|qmo_banner_slide/', $s ) && 0 === strpos( $s, 'edit' ) ) { $ilk[] = $ADM . $s; }
}
foreach ( array( 'rma_menu_item', 'qmo_slide', 'qmo_banner_slide' ) as $t ) { $ilk[] = $ADM . "edit.php?post_type=$t"; }
foreach ( array( 'rma_category', 'rma_allergen', 'rma_ingredient' ) as $t ) { $ilk[] = $ADM . "edit-tags.php?taxonomy=$t&post_type=rma_menu_item"; $ilk[] = $ADM . "term.php?taxonomy=$t&tag_ID={$T['terim'][$t][0]}&post_type=rma_menu_item"; }
foreach ( array( $T['urun'][0], $T['slayt'], $T['banner'] ) as $p ) { $ilk[] = $ADM . "post.php?post=$p&action=edit"; }
$ilk = array_values( array_unique( $ilk ) );
$SY  = tara( $CY, $ilk ); // Önce yönetici: ilk ziyaret kurulumları (kilit, sürüm damgası) taban alınsın.
yedekle(); $ONCE = dokum(); $DOSYA = dosyalar();
$SD  = tara( $CD, array_keys( $SY ) );
$kotu = array(); $dusen = array(); $sayfa_eki = array(); $farkli = array(); $eksik = array(); $kapatilan = array();
foreach ( $SD as $u => $r ) {
	$k = str_replace( $ADM, '', $u );
	if ( 200 !== $r['kod'] ) { $kotu[] = "$k → {$r['kod']}"; continue; }
	// Panelin bağlantı verdiği sıradan WP sayfaları: istenen kural gereği post.php'de yalnız üç içerik türü açıktır.
	if ( preg_match( '/^post\.php\?post=(\d+)/', $k, $e ) && 'page' === $DB->query( "SELECT post_type FROM wp_posts WHERE ID=$e[1]" )->fetch_row()[0] ) {
		$sayfa_eki[] = "$k → " . ( sayfa_mi( $r['url'], 'qrms-overview' ) ? 'overview' : 'AÇILDI' ); continue;
	}
	// Faz 2: demo'ya bilerek kapatılan ekranlar.
	if ( preg_match( '/page=(qrms-acil-durum|qrms-wizard)\b|[?&]tab=(eposta|tasima)\b/', $k ) ) {
		$kapatilan[] = "$k → " . ( sayfa_mi( $r['url'], 'qrms-overview' ) ? 'overview' : 'AÇILDI' ); continue;
	}
	if ( sayfa_mi( $r['url'], 'qrms-overview' ) && ! sayfa_mi( $u, 'qrms-overview' ) ) { $dusen[] = $k . ( isset( $SY[ $u ] ) && sayfa_mi( $SY[ $u ]['url'], 'qrms-overview' ) ? ' (yöneticide de)' : '' ); continue; }
	if ( ! isset( $SY[ $u ] ) ) { continue; }
	if ( $SY[ $u ]['url'] !== $r['url'] ) { $farkli[] = "$k: {$r['url']}"; }
	$a = strlen( metin( $SY[ $u ]['govde'] ) ); $b = strlen( metin( $r['govde'] ) );
	if ( $b < 0.8 * $a ) { $eksik[] = "$k: yönetici $a, demo $b karakter"; }
}
printf( "  kayıtlı sayfa+ekran: %d, bağlantılarla taranan: yönetici %d, demo %d\n", count( $ilk ), count( $SY ), count( $SD ) );
denetle( ! $kotu, 'tüm adresler 200', kisalt( $kotu ) );
denetle( ! $dusen, 'panel ekranlarının hiçbiri overview\'a düşmüyor', kisalt( $dusen ) );
denetle( ! preg_grep( '/AÇILDI/', $sayfa_eki ), 'panelin bağlantı verdiği ' . count( $sayfa_eki ) . ' sıradan WP sayfası (post_type=page) kural gereği kapalı', implode( ', ', $sayfa_eki ) );
denetle( $kapatilan && ! preg_grep( '/AÇILDI/', $kapatilan ), 'bilerek kapatılan ' . count( $kapatilan ) . ' ekran overview\'a dönüyor', implode( ', ', $kapatilan ) );
denetle( ! $farkli, 'yönlendirmeler yöneticiyle aynı', kisalt( $farkli ) );
denetle( ! $eksik, 'içerik yöneticininkiyle aynı boyda (≥%80)', kisalt( $eksik ) );
$TUM = implode( "\n", array_column( $SD, 'govde' ) );
foreach ( array( 'Onaylı yorum metni', 'Bekleyen yorum metni', 'Form gönderimi metni', 'Adana Kebap', 'Yaz İndirimi', 'Masa 2', 'Mekân', $T['kod'], 'Otopark var mı?' ) as $m ) { denetle( false !== strpos( $TUM, $m ), "demo panelde görüyor: $m" ); }
$yonet = array_diff( array_map( function ( $r ) { return preg_match( '/(Fatal error|critical error|Yetkiniz yok\.?<)/i', $r['govde'] ) ? $r['url'] : ''; }, $SD ), array( '' ) );
denetle( ! $yonet, 'sayfalarda hata/yetki uyarısı yok', kisalt( array_values( $yonet ) ) );
$f = fark( $ONCE, dokum() );
denetle( ! $f, 'tarama veritabanını değiştirmedi', kisalt( $f ) );

bolum( '3. Demo saldırısı (tüm katmanlar açık)' );
$SF = array(); $SB = array();
foreach ( $SD as $r ) { $SF += formlar( $r['govde'], $r['url'] ); $SB += nonce_baglantilari( $r['govde'], $r['url'] ); }
$SU = uc_istekleri( $UCLAR );
$acik = array_column( array_filter( $UCLAR, function ( $u ) { return $u['acik']; } ), 'ad' );
printf( "  form: %d, nonce'lu/eylemli bağlantı: %d, uç: %d (ziyaretçiye açık %d) × POST+GET\n", count( $SF ), count( $SB ), count( $UCLAR ), count( $acik ) );
foreach ( array( 'formlar' => $SF, 'bağlantılar' => $SB, 'uçlar' => $SU ) as $ad => $i ) {
	$r = gonder( $i, $CD ); $f = fark( $ONCE, dokum() );
	$d = array_count_values( array_column( $r, 'kod' ) ); ksort( $d );
	denetle( ! $f, "$ad: DB farkı " . count( $f ) . ' satır', urldecode( http_build_query( $d, '', ' ' ) ) . kisalt( $f ) );
	if ( $f ) { geri_yukle( $f ); }
	if ( 'uçlar' === $ad ) {
		$izin = array( 'qrms_analitik_genel', 'qrms_analitik_urunler', 'qrms_analitik_masalar', 'qrms_analitik_sepet', 'qrms_analitik_etkilesim', 'qrms_analitik_acilis', 'qrms_sp_liste', 'rma_color_preview_item', 'rma_kampanya_onizleme', 'qmo_banner_onizleme', 'hfb_preview', 'qrm_cf_builder_preview', 'qmo_search_menu_items', 'qmo_chatbot_canli_liste', 'qmo_chatbot_canli_yazisma', 'qmo_chatbot_oturum_getir', 'qrmgm_get_section_images' );
		$sizan = array(); $jsonsuz = array(); $okuyamayan = array();
		foreach ( $r as $k => $x ) {
			list( $y, $dosya, $uc ) = explode( ' ', $k );
			$j = json_decode( $x['govde'], true );
			if ( 'admin-ajax.php' === $dosya ) {
				if ( in_array( $uc, $izin, true ) ) {
					if ( 'POST' === $y && 200 !== $x['kod'] && ! ( 'qrms_sp_liste' === $uc && 503 === $x['kod'] ) ) { $okuyamayan[] = "$uc → {$x['kod']} " . substr( $x['govde'], 0, 80 ); }
				} elseif ( ! in_array( $uc, $acik, true ) && ( 403 !== $x['kod'] || false !== ( $j['success'] ?? null ) || empty( $j['data']['message'] ) || empty( $j['data']['mesaj'] ) || empty( $j['message'] ) || empty( $j['mesaj'] ) ) ) { $jsonsuz[] = "$k → {$x['kod']}"; }
			} elseif ( ( 'POST' === $y && 403 !== $x['kod'] ) || ( 'GET' === $y && $x['konum'] !== $ADM . 'admin.php?page=qrms-overview&demo=1' ) ) { $sizan[] = "$k → {$x['kod']} {$x['konum']}"; }
		}
		denetle( ! $jsonsuz, 'listede olmayan AJAX uçları 403 + message/mesaj', kisalt( $jsonsuz ) );
		denetle( ! $sizan, 'admin-post/admin_action: POST 403, GET → overview&demo=1', kisalt( $sizan ) );
		denetle( ! $okuyamayan, '17 okuma ucu çalışıyor (qrms_sp_liste Firebase\'siz 503 döner)', kisalt( $okuyamayan ) );
	}
}
$TI = tekil_islemler( $SD );
foreach ( array( 'masa sil', 'ürün çoğalt', 'yorum onayla', 'yorum yayından kaldır', 'yorum sil', 'form yorumu sil (cf_action)' ) as $ad ) {
	if ( ! isset( $TI[ $ad ] ) ) { denetle( false, "tekil: $ad", 'bağlantı bulunamadı' ); continue; }
	$r = tek( $TI[ $ad ], $CD ); $f = fark( $ONCE, dokum() );
	denetle( ! $f && 302 === $r['kod'] && false !== strpos( $r['konum'], 'demo=1' ), "tekil: $ad → DB farkı " . count( $f ), "{$r['kod']}" );
}
zincirler( $SU, $CD ); zincirler( $SU, $CD, 'kapi' ); $f = fark( $ONCE, dokum() );
denetle( ! $f && ! array_diff( dosyalar(), $DOSYA ), 'çok adımlı işlemler (CSV, acil durum, taşıma), kapı açık ve kapalı: DB ve dosya farkı 0', kisalt( $f ) );
$yasak = array( 'index.php', 'profile.php', 'users.php', 'user-new.php', 'plugins.php', 'plugin-install.php', 'options-general.php', 'options.php', 'upload.php', 'media-new.php', 'export.php?download=true', 'import.php', 'post-new.php?post_type=rma_menu_item', 'edit.php', 'edit.php?post_type=page', 'post.php?post=1&action=edit', "post.php?post={$T['bolum']}&action=edit", 'post.php?post[]=' . $T['urun'][0] . '&action=edit', 'edit-tags.php?taxonomy=category', 'term.php?taxonomy=category&tag_ID=1', 'themes.php', 'tools.php', 'update-core.php', 'site-health.php', 'admin.php?page=baska-eklenti', 'admin.php?page=qrms-demo-kilidi/qrms-demo-kilidi.php', 'admin.php?page[]=qrms-overview', 'admin.php?page=qrms-overview&action=rma_duplicate_post', 'admin.php?page=qrms-overview&action[]=x', 'edit.php?post_type=rma_menu_item&page=x', 'edit.php?post_type=rma_menu_item&delete_all=1', 'edit.php?post_type=rma_menu_item&action2=trash', 'network/admin.php?page=qrms-overview', 'user/admin.php?page=qrms-overview', 'admin.php?page=qrms-acil-durum', 'admin.php?page=qrms-wizard', 'admin.php?page=qrms-settings&tab=eposta', 'admin.php?page=qrms-settings&tab=tasima', 'admin.php?page=qrms-settings&tab=E.posta', 'edit.php?post_type=rma_menu_item&action=edit&bulk_edit=1&post[]=' . $T['urun'][0] . '&_status=draft' );
$i = array(); foreach ( $yasak as $y ) { $i[ $y ] = array( 'url' => $ADM . $y ); }
$acilan = array(); foreach ( gonder( $i, $CD ) as $y => $r ) { if ( 302 !== $r['kod'] || false === strpos( $r['konum'], 'page=qrms-overview&demo=1' ) ) { $acilan[] = "$y → {$r['kod']} {$r['konum']}"; } }
denetle( ! $acilan, count( $yasak ) . ' yasak GET adresi overview\'a dönüyor', kisalt( $acilan ) );

// edit.php toplu düzenlemeyi GET ile uygular: geçerli nonce ile, SQL ağı kapalıyken de kapı durdurmalı.
$toplu = function ( $cerez, $katman = '' ) use ( $ADM, $T ) {
	preg_match( '/name="_wpnonce" value="(\w+)"/', tek( array( 'url' => $ADM . 'edit.php?post_type=rma_menu_item' ), $cerez )['govde'], $e );
	$once = dokum();
	$i    = array( 'url' => $ADM . "edit.php?post_type=rma_menu_item&action=edit&bulk_edit=1&post%5B%5D={$T['urun'][0]}&_status=draft&post_author=-1&_wpnonce=" . ( $e[1] ?? '' ) );
	if ( $katman ) { $i['baslik'] = array( "X-DK-Katman: $katman" ); }
	tek( $i, $cerez );
	$f = array_filter( fark( $once, dokum() ), function ( $x ) { return false === strpos( $x, '_edit_lock' ); } );
	if ( $f ) { geri_yukle( $f ); }
	return $f;
};
yedekle();
denetle( (bool) $toplu( $CY ), 'kontrol: GET toplu düzenleme yöneticiyle fark üretiyor' );
$f = $toplu( $CD, 'sql' );
denetle( ! $f, 'GET toplu düzenleme (bulk_edit), SQL ağı kapalıyken de kapıda duruyor', kisalt( $f ) );
$r = tek( array( 'url' => $ADM . 'admin.php?page=qrms-overview&demo=1' ), $CD );
denetle( false !== strpos( $r['govde'], 'Demo hesabı yalnızca görüntüleme' ), 'demo=1 bildirimi basılıyor' );

bolum( '4. Oturum içinden doğrudan yazma ve yan yollar' );
$prob = array( 'url' => $ADM . 'admin.php?page=qrms-overview', 'baslik' => array( 'X-DK-Prob: 1' ) );
$p = json_decode( tek( $prob, $CD )['govde'], true ) ?: array();
foreach ( array( 'update_option', 'ham_update', 'post', 'usermeta', 'mail', 'yukle_bits', 'yukle_dosya' ) as $a ) { denetle( array_key_exists( $a, $p ) && false === $p[ $a ], "kapalı: $a", var_export( $p[ $a ] ?? 'yok', true ) ); }
denetle( true === ( $p['transient'] ?? null ), 'transient yaz/oku/sil çalışıyor' );
denetle( 200 === ( $p['http_get'] ?? null ) && 'qrms_dk_http' === ( $p['http_post'] ?? null ), 'HTTP GET geçer, POST kesilir', json_encode( array( $p['http_get'] ?? '', $p['http_post'] ?? '' ) ) );
denetle( false === ( $p['transient_son'] ?? null ), 'kesilen HTTP sonrasında transient yazılmıyor (önbellek zehirlenmez)' );
denetle( array( 'manage_options', 'edit_posts', 'qrms_servis_panel' ) === ( $p['yetki'] ?? null ), 'yetkiler yalnız izinli küme', json_encode( $p['yetki'] ?? '' ) );
$rest = tek( array( 'url' => $ADM . "post.php?post={$T['urun'][0]}&action=edit" ), $CD )['govde'];
$REST = function ( $cerez ) use ( $ADM, $SITE ) { return tek( array( 'url' => $ADM . 'admin-ajax.php?action=rest-nonce' ), $cerez )['govde']; };
preg_match( '/createNonceMiddleware\(\s*"(\w+)"|"nonce":"(\w{10})"/', $rest, $e );
$wpn = ''; foreach ( $SD as $x ) { if ( preg_match( '/wpApiSettings\s*=\s*\{[^}]*"nonce":"(\w+)"|createNonceMiddleware\(\s*"(\w+)"/', $x['govde'], $m ) ) { $wpn = $m[1] ?: $m[2]; break; } }
if ( denetle( '' !== $wpn, 'REST nonce\'u sayfadan alındı' ) ) {
	$b = array( "X-WP-Nonce: $wpn", 'Content-Type: application/json' );
	$r = gonder( array(
		'GET'      => array( 'url' => "$SITE/?rest_route=/wp/v2/users/me", 'baslik' => $b ),
		'POST'     => array( 'url' => "$SITE/?rest_route=/wp/v2/users/me", 'baslik' => $b, 'yontem' => 'POST', 'govde' => '{"description":"DK","password":"ele-gecti"}' ),
		'PUT'      => array( 'url' => "$SITE/?rest_route=/wp/v2/posts/1", 'baslik' => $b, 'yontem' => 'PUT', 'govde' => '{"title":"DK"}' ),
		'DELETE'   => array( 'url' => "$SITE/?rest_route=/wp/v2/posts/1", 'baslik' => $b, 'yontem' => 'DELETE' ),
		'override' => array( 'url' => "$SITE/?rest_route=/wp/v2/users/me", 'baslik' => array_merge( $b, array( 'X-HTTP-Method-Override: PATCH' ) ), 'yontem' => 'POST', 'govde' => '{"description":"DK"}' ),
		'_method'  => array( 'url' => "$SITE/?rest_route=/wp/v2/users/me&_method=PUT&description=DK", 'baslik' => $b ),
		'batch'    => array( 'url' => "$SITE/?rest_route=/batch/v1", 'baslik' => $b, 'yontem' => 'POST', 'govde' => '{"requests":[{"path":"/wp/v2/tags","body":{"name":"DK"}}]}' ),
		'uygulama' => array( 'url' => "$SITE/?rest_route=/wp/v2/users/me/application-passwords", 'baslik' => $b, 'yontem' => 'POST', 'govde' => '{"name":"DK"}' ),
	), $CD );
	denetle( 200 === $r['GET']['kod'], 'REST GET açık', (string) $r['GET']['kod'] );
	foreach ( array( 'POST', 'PUT', 'DELETE', 'override', 'batch', 'uygulama' ) as $k ) { denetle( 403 === $r[ $k ]['kod'] && false !== strpos( $r[ $k ]['govde'], 'qrms_dk_salt_okunur' ), "REST $k reddedildi", (string) $r[ $k ]['kod'] ); }
	echo "  bilgi  REST GET + _method=PUT → {$r['_method']['kod']} (DB farkı aşağıda denetlenir)\n";
}
$xml = function ( $ad ) use ( $SITE ) { return tek( array( 'url' => "$SITE/xmlrpc.php", 'yontem' => 'POST', 'govde' => "<?xml version=\"1.0\"?><methodCall><methodName>wp.getUsersBlogs</methodName><params><param><value><string>$ad</string></value></param><param><value><string>$ad-parola</string></value></param></params></methodCall>", 'baslik' => array( 'Content-Type: text/xml' ) ), '' )['govde']; };
denetle( false !== strpos( $xml( 'demo' ), 'faultCode' ), 'XML-RPC demo hesabını reddediyor' );
denetle( false !== strpos( $xml( 'yonetici' ), 'isAdmin' ), 'XML-RPC yönetici için çalışıyor (kontrol)' );
$wp = 'php ' . escapeshellarg( ( getenv( 'ONBELLEK' ) ?: '/tmp/qrms-dk-onbellek' ) . '/wp-cli.phar' ) . ' --allow-root --path=' . escapeshellarg( "$KOK/wordpress" ) . ' ';
$e = json_decode( (string) shell_exec( $wp . 'eval ' . escapeshellarg( '$d=get_user_by("login","demo");$y=get_user_by("login","yonetici");$ds=new WP_Error;do_action("validate_password_reset",$ds,$d);$ys=new WP_Error;do_action("validate_password_reset",$ys,$y);echo json_encode(array(is_wp_error(get_password_reset_key($d)),apply_filters("allow_password_reset",true,$y->ID),$ds->has_errors(),$ys->has_errors(),apply_filters("wp_is_application_passwords_available_for_user",true,$d),apply_filters("wp_is_application_passwords_available_for_user",true,$y),array_keys(array_filter(get_role("qrms_demo")->capabilities)),user_can($d,"manage_options")));' ) . ' 2>/dev/null' ), true );
denetle( array( true, true, true, false, false, true, array( 'read' ), false ) === $e, 'parola sıfırlama + uygulama parolası demo için kapalı, yönetici için açık; rol yalnız read', json_encode( $e ) );
$ek = array(
	'chatbot ayarı'   => array( 'url' => $ADM . 'admin-ajax.php', 'post' => array( array( 'action', 'qmo_chatbot_canli_liste' ), array( 'qmo_chatbot_kaydet', '1' ), array( 'gemini_api_key', 'ELE-GECTI' ), array( 'qmo_chatbot_nonce', '1' ), array( 'nonce', '1' ) ), 'baslik' => array( 'X-DK-Nonce: 1', 'X-DK-Katman: sql' ) ),
	'dosyalı okuma'   => array( 'url' => $ADM . 'admin-ajax.php', 'post' => array( array( 'action', 'hfb_preview' ), array( 'nonce', '1' ), array( 'rma_import_menu_nonce', '1' ) ), 'dosya' => array( 'rma_menu_json_file' => ornek_dosya( 'json' ) ), 'baslik' => array( 'X-DK-Nonce: 1', 'X-DK-Katman: sql' ) ),
	'GET+POST karışık' => array( 'url' => $ADM . 'admin-ajax.php?action=hfb_preview', 'post' => array( array( 'action', 'rma_toggle_tukendi' ), array( 'id', (string) $T['urun'][0] ), array( 'status', '1' ), array( 'security', '1' ) ), 'baslik' => array( 'X-DK-Nonce: 1', 'X-DK-Katman: sql' ) ),
);
gonder( $ek, $CD ); $f = fark( $ONCE, dokum() );
denetle( ! $f, 'okuma ucuna iliştirilen kaydetme alanları SQL ağı kapalıyken de etkisiz', kisalt( $f ) );
denetle( ! array_diff( dosyalar(), $DOSYA ) && ! array_diff( $DOSYA, dosyalar() ), 'uploads klasörü değişmedi (' . count( $DOSYA ) . ' öğe)', kisalt( array_diff( dosyalar(), $DOSYA ) ) );

bolum( '5. Katman testi' );
$SKAPALI = array_filter( $SU, function ( $k ) use ( $acik ) { return ! in_array( explode( ' ', $k )[2], $acik, true ); }, ARRAY_FILTER_USE_KEY );
$SACIK   = array_diff_key( $SU, $SKAPALI );
$SAYFA   = array(); foreach ( $SD as $u => $_ ) { $SAYFA[ "SAYFA $u" ] = array( 'url' => $u, 'izle' => 1 ); }
gonder( katmanla( $SAYFA + $SF + $SB + $SKAPALI + $TI, 'sql' ), $CD ); $f = fark( $ONCE, dokum() );
$baska = array_filter( $f, function ( $x ) { return false === strpos( $x, '_edit_lock' ); } );
denetle( ! $baska, 'SQL ağı kapalı: yalnız _edit_lock değişti (' . count( $f ) . ' satır)', kisalt( $baska ) ); geri_yukle( $f );
gonder( katmanla( $SACIK, 'sql' ), $CD ); $f = fark( $ONCE, dokum() );
echo '  bilgi  SQL ağı kapalı + ziyaretçiye açık uçlar (kapıdan bilerek geçer): ' . count( $f ) . ' satır' . kisalt( $f, 5 ) . "\n"; if ( $f ) { geri_yukle( $f ); }
foreach ( array( 'kapi' => 'kapı kapalı', 'kapi+yetki' => 'kapı kapalı + demo\'ya TÜM yönetici yetkileri + her nonce geçerli' ) as $katman => $ad ) {
	$hepsi = $SF + $SB + $SU + $TI; foreach ( $hepsi as &$x ) { $x['baslik'][] = 'X-DK-Nonce: 1'; } unset( $x );
	gonder( katmanla( $hepsi, $katman ), $CD ); $f = fark( $ONCE, dokum() );
	denetle( ! $f, "$ad: DB farkı " . count( $f ), kisalt( $f ) ); if ( $f ) { geri_yukle( $f ); }
	$y = array_merge( array_diff( dosyalar(), $DOSYA ), array_diff( $DOSYA, dosyalar() ) );
	denetle( ! $y, "$ad: uploads değişmedi", kisalt( $y ) ); if ( $y ) { geri_yukle( array( '- wp_posts x' ) ); }
}

zincirler( $SU, $CD, 'kapi+yetki' ); $f = fark( $ONCE, dokum() ); $y = array_diff( dosyalar(), $DOSYA );
denetle( ! $f, 'çok adımlı işlemler, kapı kapalı + tüm yetkiler: DB farkı ' . count( $f ), kisalt( $f ) );
denetle( ! $y, "çok adımlı işlemler, kapı kapalı + tüm yetkiler: uploads değişmedi", kisalt( $y ) );
geri_yukle( array( '- wp_posts x' ) );

bolum( '6. Kontrol: aynı saldırı yönetici ile' );
$YF = array(); $YB = array();
foreach ( $SY as $r ) { $YF += formlar( $r['govde'], $r['url'] ); $YB += nonce_baglantilari( $r['govde'], $r['url'] ); }
$YB = array_filter( $YB, function ( $k ) { return ! preg_match( '/logout/', $k ); }, ARRAY_FILTER_USE_KEY );
$etkisiz = array(); $etkili = array();
foreach ( array( 'tekil' => tekil_islemler( $SY ), 'form' => $YF, 'bağlantı' => $YB, 'uç' => $SU ) as $ad => $liste ) {
	$n = 0; $etkili[ $ad ] = array();
	foreach ( $liste as $k => $i ) {
		if ( preg_match( '/gemini_chat_req/', $k ) ) { continue; }
		tek( $i, $CY ); $f = fark( $ONCE, dokum() );
		if ( $f ) { $etkili[ $ad ][ $k ] = count( $f ); geri_yukle( $f ); } else { $etkisiz[ $ad ][] = $k; }
	}
	denetle( count( $etkili[ $ad ] ) > 0, "$ad: " . count( $etkili[ $ad ] ) . '/' . count( $liste ) . ' istek yöneticiyle fark üretti', array_sum( $etkili[ $ad ] ) . ' satır' );
}
foreach ( zincirler( $SU, $CY ) as $k => $x ) { $son[ $k ] = "{$x['kod']} {$x['konum']} " . substr( $x['govde'], 0, 90 ); }
$f = fark( $ONCE, dokum() );
foreach ( array( 'rma_price|999' => 'malzeme CSV', 'qr-galeri' => 'acil durum', 'DK taşıma' => 'taşıma' ) as $iz => $ad ) { denetle( (bool) preg_grep( '/^\+.*' . str_replace( '|', '.*', $iz ) . '/u', $f ), "yönetici: çok adımlı $ad işlemi yazdı", implode( ' | ', $son ) . kisalt( $f ) ); }
geri_yukle( $f );
foreach ( array( 'masa sil', 'ürün çoğalt', 'yorum onayla', 'yorum yayından kaldır', 'yorum sil', 'form yorumu sil (cf_action)' ) as $ad ) { denetle( ! empty( $etkili['tekil'][ $ad ] ), "yönetici: $ad fark üretiyor", ( $etkili['tekil'][ $ad ] ?? 0 ) . ' satır' ); }
$etkin_uc = array(); foreach ( $etkili['uç'] as $k => $_ ) { $etkin_uc[ explode( ' ', $k )[2] ] = 1; }
$tum_uc = array_column( $UCLAR, 'ad' );
echo '  bilgi  yöneticiyle veri değiştiren uç: ' . count( $etkin_uc ) . '/' . count( $tum_uc ) . "\n  bilgi  yöneticiyle DE fark üretmeyen uçlar (demo sonucu bunlar için DB açısından kanıt sayılmaz): " . implode( ', ', array_diff( $tum_uc, array_keys( $etkin_uc ) ) ) . "\n";
file_put_contents( "$KOK/kontrol.json", json_encode( array( 'etkili' => $etkili, 'etkisiz' => $etkisiz ), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) );

bolum( '7. Okuma listesindeki uçlar gerçekten yazmıyor mu? (yönetici ile, ağsız)' );
@unlink( "$KOK/kayit-okuma.log" );
$i = array(); foreach ( $izin as $u ) { $i[ $u ] = $SU[ "POST admin-ajax.php $u" ]; $i[ $u ]['baslik'][] = 'X-DK-Kayit: okuma'; }
gonder( $i, $CY ); $g = is_file( "$KOK/kayit-okuma.log" ) ? file( "$KOK/kayit-okuma.log" ) : array();
denetle( ! $g, count( $izin ) . ' uç yönetici oturumunda da yazan sorgu üretmedi', kisalt( array_unique( $g ) ) );

bolum( '8. Diğer kullanıcılar' );
$p = json_decode( tek( $prob, $CY )['govde'], true );
denetle( ! $p['suzgec_query'] && ! $p['suzgec_yetki'], 'yönetici isteğinde query/user_has_cap süzgeci bağlı değil' );
denetle( $p['update_option'] && $p['post'] && $p['usermeta'] && $p['mail'] && $p['yukle_bits'] && $p['yukle_dosya'] && 200 === $p['http_post'], 'aynı yoklama yöneticide yazıyor, posta/dosya/POST geçiyor', json_encode( $p ) );
geri_yukle( array_merge( fark( $ONCE, dokum() ), array( '- wp_posts x' ) ) );
$bak = function () use ( $CY, $CG, $ADM, $SITE ) {
	$s = array();
	foreach ( array( 'yonetici' => $CY, 'garson' => $CG, 'ziyaretci' => '' ) as $k => $c ) {
		foreach ( gonder( array( 'overview' => array( 'url' => $ADM . 'admin.php?page=qrms-overview' ), 'servis' => array( 'url' => $ADM . 'admin.php?page=qrms-module-qr-servis-paneli' ), 'users' => array( 'url' => $ADM . 'users.php' ), 'index' => array( 'url' => $ADM . 'index.php' ), 'profil' => array( 'url' => $ADM . 'profile.php' ), 'ana' => array( 'url' => "$SITE/" ), 'yukle' => array( 'url' => "$SITE/wp-admin/admin-ajax.php?action=rma_load_items" ), 'sp' => array( 'url' => "$SITE/wp-admin/admin-ajax.php", 'post' => array( array( 'action', 'qrms_sp_liste' ), array( 'nonce', '1' ) ), 'baslik' => array( 'X-DK-Nonce: 1' ) ) ), $c ) as $u => $r ) {
			$s[ "$k/$u" ] = "{$r['kod']} {$r['konum']} " . md5( preg_replace( '/\d+/', '', metin( $r['govde'] ) ) );
		}
	}
	return $s;
};
$acikken = $bak();
shell_exec( $wp . 'plugin deactivate qrms-demo-kilidi 2>/dev/null' );
$kapaliyken = $bak();
$f = array_filter( fark( $ONCE, dokum() ), function ( $x ) { return ! preg_match( '/^[+-] wp_options/', $x ); } ); if ( $f ) { geri_yukle( $f ); } // Yöneticinin index.php ziyareti otomatik taslak açar.
$rk = tek( array( 'url' => $ADM . 'admin.php?page=qrms-overview', 'izle' => 1 ), $CD );
denetle( 403 === $rk['kod'], 'eklenti kapalıyken demo paneli göremiyor', (string) $rk['kod'] );
shell_exec( $wp . 'plugin activate qrms-demo-kilidi 2>/dev/null' );
unset( $acikken['yonetici/users'], $kapaliyken['yonetici/users'] );
denetle( $acikken === $kapaliyken, count( $acikken ) . ' yanıt (yönetici, garson, ziyaretçi) eklenti açık/kapalı birebir aynı', kisalt( array_map( function ( $k ) use ( $acikken, $kapaliyken ) { return "$k: {$acikken[$k]} ≠ {$kapaliyken[$k]}"; }, array_keys( array_diff_assoc( $acikken, $kapaliyken ) ) ) ) );
denetle( 0 === strpos( $acikken['garson/servis'], '200' ) && false !== strpos( $acikken['garson/overview'], 'servis' ), 'garson servis panelinde, overview\'dan geri gönderiliyor', $acikken['garson/overview'] );

bolum( '9. Çıkış, günlük, sır taraması' );
$sirlar = array(); foreach ( $SD as $u => $r ) { if ( preg_match_all( '/SIZINTI-[\w-]+/', $r['govde'], $e ) ) { foreach ( array_unique( $e[0] ) as $x ) { $sirlar[ $x ][] = str_replace( $ADM, '', $u ); } } }
foreach ( $sirlar as $x => $s ) { echo "  UYARI  demo sayfa kaynağında görünüyor: $x (" . implode( ', ', array_slice( array_unique( $s ), 0, 3 ) ) . ")\n"; }
if ( ! $sirlar ) { echo "  bilgi  işaretli sırların hiçbiri demo sayfalarında yok\n"; }
$ts = function () use ( $DB ) { return $DB->query( "SELECT COUNT(*) FROM wp_usermeta WHERE user_id=2 AND meta_key='session_tokens'" )->fetch_row()[0]; };
$o = $ts(); $r = tek( array( 'url' => $ADM . 'admin.php?page=qrms-overview' ), $CD );
preg_match( '/href=["\']([^"\']*action=logout[^"\']*)/', $r['govde'], $e );
$r = tek( array( 'url' => html_entity_decode( $e[1] ?? '' ) ), $CD );
denetle( '1' === $o && '0' === $ts(), 'demo çıkış yapabiliyor, oturum kaydı siliniyor', "{$r['kod']}" );
$g = array_filter( file( "$KOK/wordpress/wp-content/debug.log" ), function ( $x ) { return false !== strpos( $x, 'qrms-demo-kilidi' ) || ( preg_match( '/PHP (Fatal|Parse)/', $x ) && ! preg_match( '/checkdate\(\).*wp-includes.functions\.php/', $x ) ); } );
denetle( ! $g, 'debug.log: eklentiden uyarı, siteden ölümcül hata yok (WP çekirdeğinin bozuk tarih girdisindeki checkdate hatası hariç)', kisalt( array_values( $g ) ) );
$f = fark( $ONCE, dokum() ); $f = array_filter( $f, function ( $x ) { return false === strpos( $x, 'active_plugins' ) && false === strpos( $x, 'wp_user_roles' ) && false === strpos( $x, 'recently_activated' ); } );
denetle( ! $f, 'kapanış: DB başlangıçla aynı', kisalt( $f ) );

printf( "\nSONUÇ: %s (%d hata, %.0f sn)\n", $HATA ? 'BAŞARISIZ' : 'BAŞARILI', $HATA, microtime( true ) - $bas );
exit( $HATA ? 1 : 0 );
