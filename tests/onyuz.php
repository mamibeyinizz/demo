<?php
/**
 * Faz 3 sunucu testi: ön yüz kısa devreleri, ziyaretçi metni, örnek veri.
 * Önce kur.sh çalışmış olmalı (taze site). php onyuz.php
 */
require __DIR__ . '/ortak.php';

$W   = "$KOK/wordpress";
$ONB = getenv( 'ONBELLEK' ) ?: '/tmp/qrms-dk-onbellek';
function wp( $arg, &$kod = null, $on = '' ) {
	global $W, $ONB;
	$c = array();
	exec( $on . 'php -d memory_limit=512M ' . escapeshellarg( "$ONB/wp-cli.phar" ) . ' --allow-root --path=' . escapeshellarg( $W ) . " $arg 2>&1", $c, $kod );
	return implode( "\n", $c );
}
function wp_php( $kodu ) {
	global $KOK;
	file_put_contents( "$KOK/parca.php", "<?php\n$kodu" );
	return wp( 'eval-file ' . escapeshellarg( "$KOK/parca.php" ) );
}
function demo_site( $acik ) {
	global $KOK;
	$acik ? touch( "$KOK/demo-site" ) : @unlink( "$KOK/demo-site" );
	clearstatcache();
}
function transient_sil() {
	global $DB;
	$DB->query( "DELETE FROM wp_options WHERE option_name LIKE '\\_transient\\_%' OR option_name LIKE '\\_site\\_transient\\_%'" );
}
function dis_sifirla() { global $KOK; @unlink( "$KOK/dis.log" ); }
function dis() { global $KOK; return is_file( "$KOK/dis.log" ) ? file( "$KOK/dis.log", FILE_IGNORE_NEW_LINES ) : array(); }
function cerezler( $r ) {
	preg_match_all( '/^Set-Cookie:\s*([^=]+=[^;]*)/mi', $r['ust'], $e );
	return implode( '; ', array_unique( $e[1] ) );
}

/** Ön yüzün kendi nonce kaynağı (taze-anahtar): [ çerez, anahtarlar ]. */
function oturum( $masa, $cerez = '' ) {
	global $ADM;
	$r = tek( array( 'url' => "{$ADM}admin-ajax.php", 'post' => array( array( 'action', 'qmo_taze_anahtar' ), array( 'masa', $masa ) ) ), $cerez );
	$j = json_decode( $r['govde'], true );
	$c = trim( $cerez . '; ' . cerezler( $r ), '; ' );
	if ( $cerez ) {
		// Oturum çerezi yazıldıktan sonra nonce'lar aynı kullanıcı için yeniden alınır.
		$r = tek( array( 'url' => "{$ADM}admin-ajax.php", 'post' => array( array( 'action', 'qmo_taze_anahtar' ), array( 'masa', $masa ) ) ), $c );
		$j = json_decode( $r['govde'], true );
	}
	return array( $c, $j['data'] ?? array() );
}

function form_cift( array $v ) {
	$c = array();
	foreach ( $v as $k => $d ) { $c[] = array( $k, (string) $d ); }
	return $c;
}
function ajax_istek( array $v ) {
	global $ADM;
	return array( 'url' => "{$ADM}admin-ajax.php", 'post' => form_cift( $v ) );
}
function rest_istek( $rota, array $govde, $baslik = array() ) {
	global $SITE;
	return array( 'url' => "$SITE/?rest_route=$rota", 'yontem' => 'POST', 'govde' => json_encode( $govde ), 'baslik' => array_merge( array( 'Content-Type: application/json' ), $baslik ) );
}

/** A listesindeki uçlar. Anahtar => [ masa oturumu gerekir mi, istek üretici, beklenen JSON denetimi ]. */
function uclar() {
	global $T;
	$msg  = 'Demo: gönderilmedi';
	$aj   = function ( $j ) use ( $msg ) { return ! empty( $j['success'] ) && $msg === ( $j['message'] ?? '' ); };
	$cag  = function ( $j ) use ( $msg ) { return ! empty( $j['success'] ) && $msg === ( $j['data']['msg'] ?? '' ) && empty( $j['data']['cagriId'] ) && $j['data']['cooldown'] > 0; };
	return array(
		'qrm_submit_review' => array( true, function ( $n ) {
			return ajax_istek( array( 'action' => 'qrm_submit_review', 'qrm_review_nonce' => $n['yorumNonce'], 'qrm_ts' => $n['yorumTs'], 'rating_1' => 5, 'rating_2' => 5, 'rating_3' => 5, 'rating_4' => 5, 'rating_5' => 5, 'comment' => 'DKON-yorum', 'customer_name' => 'DKON-ad' ) );
		}, $aj ),
		'qrm_submit_custom_form' => array( true, function ( $n ) use ( $T ) {
			return ajax_istek( array( 'action' => 'qrm_submit_custom_form', 'qrm_cf_nonce' => $n['formNonce'], 'qrm_ts' => $n['yorumTs'], 'form_id' => $T['form'], 'ad' => 'DKON-form', 'mesaj' => 'DKON-mesaj', 'rating_1' => 5 ) );
		}, $aj ),
		'qrm_reward_request_code' => array( true, function ( $n ) {
			return ajax_istek( array( 'action' => 'qrm_reward_request_code', 'nonce' => $n['odul'], 'email' => 'dkon-odul@example.com', 'review_id' => $n['review_id'] ?? 1, 'claim' => $n['claim'] ?? 'x' ) );
		}, function ( $j ) use ( $msg ) { return ! empty( $j['success'] ) && $msg === $j['discount_label'] && 'DEMO' === $j['code']; } ),
		'garson_cagir' => array( true, function ( $n ) { return ajax_istek( array( 'action' => 'garson_cagir', 'nonce' => $n['qmo'] ) ); }, $cag ),
		'hesap_iste' => array( true, function ( $n ) { return ajax_istek( array( 'action' => 'hesap_iste', 'nonce' => $n['qmo'] ) ); }, $cag ),
		'qrservis_call' => array( true, function ( $n ) { return ajax_istek( array( 'action' => 'qrservis_call', 'nonce' => $n['qmo'], 'tip' => 'garson' ) ); }, $cag ),
		// idempotency_key yok: ana eklenti (1.5.2) anahtarlı siparişi flock altında işlerken 32 şeritten
		// birini yeniden kilitler; 1/32 olasılıkla süreç kendini kilitler ve test takılır.
		'gemini_bot_siparis' => array( true, function ( $n ) use ( $T ) {
			return ajax_istek( array( 'action' => 'gemini_bot_siparis', 'nonce' => $n['qmo'], 'items' => json_encode( array( array( 'urunAdi' => 'Adana Kebap', 'adet' => 1, 'itemId' => $T['urun'][0] ) ) ) ) );
		}, function ( $j ) use ( $msg ) { return ! empty( $j['success'] ) && $msg === ( $j['data']['mesaj'] ?? '' ); } ),
		'rest:order' => array( true, function ( $n ) use ( $T ) {
			return rest_istek( '/qrservis/v1/order', array( 'dil' => 'tr', 'items' => array( array( 'urunAdi' => 'Adana Kebap', 'adet' => 1, 'itemId' => $T['urun'][0] ) ) ), array( 'X-WP-Nonce: ' . $n['rest'] ) );
		}, function ( $j ) use ( $msg ) { return ! empty( $j['success'] ) && $msg === ( $j['msg'] ?? '' ); } ),
		'rest:paket' => array( false, function ( $n ) use ( $T ) {
			return rest_istek( '/qrms/v1/paket-siparis', array( 'nonce' => $n['paket'] ?? '', 'sid' => 'dkontest1', 'web' => '', 'kalemler' => array( array( 'id' => $T['urun'][0], 'adet' => 2 ) ), 'ad' => 'DKON-paket', 'telefon' => '05000000000', 'adres' => 'DKON adres satiri 1', 'odeme' => 'nakit', 'kvkk' => 1 ) );
		}, function ( $j ) use ( $msg ) { return $msg === ( $j['mesaj'] ?? '' ) && ! isset( $j['url'] ); } ),
	);
}

/** Bir ucu temiz hız sınırlarıyla çağırır; fark, dış deneme ve yanıtı döndürür, veritabanını geri alır. */
function dene( $ad, array $u, $kullanici_cerezi ) {
	transient_sil();
	list( $cerez, $n ) = oturum( $u[0] ? 'masa-1' : '', $kullanici_cerezi );
	if ( 'qrm_reward_request_code' === $ad ) {
		sleep( 4 );
		$r = json_decode( tek( uclar()['qrm_submit_review'][1]( $n ), $cerez )['govde'], true );
		$n['review_id'] = $r['review_id'] ?? 1;
		$n['claim']     = $r['reward_claim'] ?? 'x';
	} elseif ( 0 === strpos( $ad, 'qrm_' ) ) {
		sleep( 4 ); // Zaman tuzağı: jeton en az 3 sn yaşlı olmalı.
	}
	$once = dokum(); $dosya = dosyalar(); yedekle(); dis_sifirla();
	$r    = tek( $u[1]( $n ), $cerez );
	usleep( 200000 );
	$f    = fark( $once, dokum() );
	$d    = dis();
	$ayni = $dosya === dosyalar();
	if ( $f ) { geri_yukle( $f ); }
	return array( 'r' => $r, 'j' => json_decode( $r['govde'], true ), 'fark' => $f, 'dis' => $d, 'ayni' => $ayni );
}

/** Zaman, nonce ve kimlikleri atarak yanıtı karşılaştırılabilir yapar. */
function sade( $r ) {
	// Her çağrıda rastgele üretilen ödül kodu ve talep anahtarı da atılır.
	return $r['kod'] . ' ' . preg_replace( array( '/"reward_claim":"\w*"/', '/"code":"QRM-\w+"/', '/[0-9a-f]{10,}/', '/\d+/' ), array( '"reward_claim":"X"', '"code":"X"', 'X', '0' ), $r['govde'] );
}

/* ---------------- Hazırlık ---------------- */

demo_site( false );
// Klasik tema: ana eklentinin kısa kodları blok temada (eklentisiz de) bozuluyor — sepet
// betiğine qmoSepet basılmıyor, satır içi "&&" HTML varlığına dönüyor.
@mkdir( "$W/wp-content/themes/dkt-klasik" );
file_put_contents( "$W/wp-content/themes/dkt-klasik/style.css", "/*\nTheme Name: DKT Klasik\n*/\nbody{margin:0;font-family:sans-serif}\n" );
file_put_contents( "$W/wp-content/themes/dkt-klasik/index.php", '<!DOCTYPE html><html <?php language_attributes(); ?>><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><?php wp_head(); ?></head><body <?php body_class(); ?>><?php wp_body_open(); while ( have_posts() ) { the_post(); the_content(); } wp_footer(); ?></body></html>' );
wp( 'theme activate dkt-klasik' );
$sa = openssl_pkey_new( array( 'private_key_bits' => 2048 ) );
openssl_pkey_export( $sa, $pem );
file_put_contents( "$KOK/sa.json", json_encode( array( 'type' => 'service_account', 'project_id' => 'dk-sahte-proje', 'client_email' => 'dk@dk-sahte-proje.iam.gserviceaccount.com', 'private_key' => $pem ) ) );
echo wp_php( "
update_option( 'qmo_firebase_sa', file_get_contents( '$KOK/sa.json' ) );
update_option( 'qrms_paket_siparis', array_merge( (array) get_option( 'qrms_paket_siparis', array() ), array( 'enabled' => true, 'wa_numara' => '905000000000' ) ) );
\$s = (array) get_option( 'qrm_settings', array() );
update_option( 'qrm_settings', array_merge( \$s, array( 'qrm_reward_enabled' => 1, 'google_review_enabled' => 1, 'google_review_url' => 'https://example.com/g', 'google_review_threshold' => 1, 'qrm_reward_google_sart' => 0 ) ) );
update_option( 'qmo_chatbot_banned_words', 'yasakkelime' );
\$p = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Demo ön yüz', 'post_name' => 'on-yuz', 'post_content' => '[restaurant_menu][qr_garson_hesap][qr_menu_reviews][qr_menu_form key=\"iletisim\"][qrmenu_gallery][gemini_chatbot][qmo_sepet]' ) );
echo \$p;
" ), "\n";
$demo  = giris( 'demo' )[0];
$yon   = giris( 'yonetici' )[0];
$kimlik = array( 'oturumsuz' => '', 'demo' => $demo );
$U     = uclar();

bolum( '1) Kontrol: sabit KAPALI — her çağrı iz bırakmalı' );
$kapali = array();
foreach ( $U as $ad => $u ) {
	$s = dene( $ad, $u, '' );
	$kapali[ $ad ] = sade( $s['r'] );
	$iz = count( $s['fark'] ) . ' satır fark, ' . count( $s['dis'] ) . ' dış deneme';
	if ( 'rest:paket' === $ad ) {
		// Bu uç hiçbir şey yazmaz (yalnız hız sınırı transient'i); kanıt yanıttır.
		denetle( isset( $s['j']['url'] ) && 0 === strpos( $s['j']['url'], 'https://wa.me/' ), "$ad kapalıyken gerçek WhatsApp bağlantısı", substr( $s['r']['govde'], 0, 150 ) );
	} else {
		denetle( $s['fark'] || $s['dis'], "$ad kapalıyken iz bırakıyor", "$iz — " . substr( $s['r']['govde'], 0, 120 ) );
	}
	denetle( false === stripos( $s['r']['ust'], 'X-QRMS-DK-Demo' ), "$ad kapalıyken demo başlığı yok" );
}

bolum( '2) Sabit kapalı = eklenti yok' );
wp( 'plugin deactivate qrms-demo-kilidi' );
foreach ( $U as $ad => $u ) {
	$s = dene( $ad, $u, '' );
	denetle( sade( $s['r'] ) === $kapali[ $ad ], "$ad yanıtı eklentisiz hâlle aynı", sade( $s['r'] ) === $kapali[ $ad ] ? '' : "\n      eklentisiz: " . substr( sade( $s['r'] ), 0, 200 ) . "\n      kapalı:     " . substr( $kapali[ $ad ], 0, 200 ) );
}
wp( 'plugin activate qrms-demo-kilidi' );
$r = tek( array( 'url' => "{$ADM}plugins.php" ), $yon );
denetle( false !== strpos( $r['govde'], 'QRMS_DK_DEMO_SITE' ), 'kapalıyken yöneticiye uyarı görünüyor', (string) $r['kod'] );
denetle( false === strpos( tek( array( 'url' => "{$ADM}admin.php?page=qrms-overview" ), $demo )['govde'], 'QRMS_DK_DEMO_SITE' ), 'uyarı demo hesabına gösterilmiyor' );
denetle( false === stripos( tek( array( 'url' => "$SITE/?pagename=on-yuz&masa=masa-1", 'izle' => true ), '' )['govde'], 'qrms-dk' ), 'kapalıyken ön sayfada eklenti izi yok' );

demo_site( true );
bolum( '3) Sabit AÇIK — oturumsuz ve demo hesabı: iz yok' );
foreach ( $kimlik as $kim => $cerez ) {
	foreach ( $U as $ad => $u ) {
		if ( 'rest:paket' === $ad && 'demo' === $kim ) {
			// Giriş yapmış kullanıcıda REST nonce'u başlıkta gider.
			$u[1] = function ( $n ) use ( $U, $ad ) { $i = $U[ $ad ][1]( $n ); $i['baslik'][] = 'X-WP-Nonce: ' . $n['rest']; return $i; };
		}
		$s = dene( $ad, $u, $cerez );
		denetle( ! $s['fark'] && ! $s['dis'] && $s['ayni'], "[$kim] $ad: DB farkı 0, uploads aynı, dış/e-posta 0", kisalt( array_merge( $s['fark'], $s['dis'] ) ) );
		denetle( 200 === $s['r']['kod'] && is_array( $s['j'] ) && $u[2]( $s['j'] ) && false !== stripos( $s['r']['ust'], 'X-QRMS-DK-Demo: 1' ), "[$kim] $ad: JS'in beklediği başarı şekli", $s['r']['kod'] . ' ' . substr( $s['r']['govde'], 0, 200 ) );
	}
}

// Dosya ekli çağrılar: kısa devre dosyayı hiç işlemez.
$resim = "$KOK/ek.jpg";
$im    = imagecreatetruecolor( 40, 40 );
imagejpeg( $im, $resim );
foreach ( array( 'qrm_submit_review' => 'qrm_review_media[0]', 'qrm_submit_custom_form' => 'qrm_cf_media[0]' ) as $ad => $alan ) {
	transient_sil();
	list( $c, $n ) = oturum( 'masa-1' );
	$v = array();
	foreach ( $U[ $ad ][1]( $n )['post'] as $cift ) { $v[ $cift[0] ] = $cift[1]; }
	$v[ $alan ] = new CURLFile( $resim, 'image/jpeg', 'ek.jpg' );
	$once = dokum(); $dosya = dosyalar(); dis_sifirla();
	$h = curl_init( "{$ADM}admin-ajax.php" );
	curl_setopt_array( $h, array( CURLOPT_POST => true, CURLOPT_POSTFIELDS => $v, CURLOPT_RETURNTRANSFER => true, CURLOPT_PROXY => '', CURLOPT_HTTPHEADER => array( "Cookie: $c", 'Expect:' ) ) );
	$g = curl_exec( $h );
	curl_close( $h );
	denetle( ! fark( $once, dokum() ) && $dosya === dosyalar() && ! dis() && false !== strpos( (string) json_decode( $g )->message, 'Demo' ), "$ad dosya ekliyken: DB ve uploads aynı", substr( (string) $g, 0, 150 ) );
}

bolum( '4) Rota yazım hileleri ve diğer yollar' );
foreach ( array( '/QRSERVIS/V1/Order', '/qrservis/v1/order/', '/qrservis/v1/order%0A', '/Qrms/v1/Paket-Siparis' ) as $rota ) {
	list( $c, $n ) = oturum( 'masa-1' );
	dis_sifirla(); $once = dokum();
	$r = tek( rest_istek( $rota, array( 'items' => array( array( 'urunAdi' => 'Adana Kebap', 'adet' => 1, 'itemId' => $T['urun'][0] ) ), 'nonce' => $n['paket'] ?? '' ), array( 'X-WP-Nonce: ' . $n['rest'] ) ), $c );
	denetle( ! fark( $once, dokum() ) && ! dis() && ( 404 === $r['kod'] || false !== stripos( $r['ust'], 'X-QRMS-DK-Demo' ) ), "$rota gerçek handler'a ulaşmıyor", $r['kod'] . ' ' . substr( $r['govde'], 0, 100 ) );
}
list( $c, $n ) = oturum( 'masa-1', $demo );
$r = tek( rest_istek( '/wp/v2/posts', array( 'title' => 'x' ), array( 'X-WP-Nonce: ' . $n['rest'] ) ), $c );
denetle( 403 === $r['kod'], 'demo için diğer REST yazmaları hâlâ 403', (string) $r['kod'] );
$r = tek( ajax_istek( array( 'action' => 'cagri_durum', 'nonce' => $n['qmo'], 'cagriId' => 'abc' ) ), $c );
dis_sifirla();
denetle( 'yok' === ( json_decode( $r['govde'], true )['data']['durum'] ?? '' ), 'cagri_durum → yok (yoklama biter)', substr( $r['govde'], 0, 100 ) );

bolum( '5) Yönetici etkilenmiyor' );
foreach ( array( 'qrm_submit_review', 'garson_cagir', 'rest:order' ) as $ad ) {
	$s = dene( $ad, $U[ $ad ], $yon );
	denetle( ( $s['fark'] || $s['dis'] ) && false === stripos( $s['r']['ust'], 'X-QRMS-DK-Demo' ), "yönetici $ad gerçek handler'dan geçiyor", count( $s['fark'] ) . ' fark, ' . count( $s['dis'] ) . ' dış — ' . substr( $s['r']['govde'], 0, 100 ) );
}

bolum( '6) Ziyaretçi serbest metni' );
foreach ( array( false, true ) as $acik ) {
	demo_site( $acik );
	$etiket = $acik ? 'açık' : 'kapalı';
	list( $c, $n ) = oturum( 'masa-1' );
	transient_sil(); $once = dokum(); yedekle();
	$r = tek( ajax_istek( array( 'action' => 'gemini_chat_req', 'nonce' => $n['qmo'], 'message' => 'DKON yasakkelime sorusu' ) ), $c );
	$f = fark( $once, dokum() );
	$iz = preg_grep( '/DKON/', $f );
	denetle( ! empty( json_decode( $r['govde'], true )['success'] ) && ( $acik ? ! $iz : (bool) $iz ), "sohbet yanıtlanıyor; geçmiş yazımı ($etiket): " . ( $acik ? 'yok' : 'var' ), substr( $r['govde'], 0, 80 ) . kisalt( $iz, 3 ) );
	if ( $f ) { geri_yukle( $f ); }

	transient_sil(); $once = dokum(); yedekle();
	$r = tek( ajax_istek( array( 'action' => 'rma_load_items', 'nonce' => $n['rma'], 'search' => 'dkonzzqy', 'sid' => 'abcdef123456' ) ), $c );
	$f = fark( $once, dokum() );
	$iz = preg_grep( '/dkonzzqy/', $f );
	denetle( 200 === $r['kod'] && ( $acik ? ! $iz : (bool) $iz ), "arama çalışıyor; kelime kaydı ($etiket): " . ( $acik ? 'yok' : 'var' ), $r['kod'] . kisalt( $iz, 2 ) );
	if ( $f ) { geri_yukle( $f ); }

	transient_sil(); sleep( 4 ); $once = dokum(); yedekle();
	$r = tek( array( 'url' => "$SITE/?pagename=on-yuz", 'post' => form_cift( array( 'qrm_review_submit' => 1, 'qrm_review_nonce' => $n['yorumNonce'], 'qrm_ts' => $n['yorumTs'], 'rating_1' => 5, 'comment' => 'DKON-klasik' ) ) ), $c );
	$f = fark( $once, dokum() );
	$iz = preg_grep( '/DKON-klasik/', $f );
	denetle( $acik ? ! $iz : (bool) $iz, "JS'siz klasik yorum POST'u ($etiket): " . ( $acik ? 'kaydedilmedi' : 'kaydedildi' ), $r['kod'] . kisalt( $iz, 2 ) );
	if ( $acik ) { denetle( false !== strpos( $r['govde'], '"hemen":"1"' ), 'klasik POST sonrası sayfa bildirimi açılıyor' ); }
	if ( $f ) { geri_yukle( $f ); }
}
demo_site( true );
// canli + bilinmeyen(update) yolları Gemini yanıtı gerektirir: süzgeç gerçek DB sınıfı üzerinde denenir.
$o = wp_php( "
\$say = function () { global \$wpdb; return \$wpdb->get_var( \"SELECT CONCAT((SELECT COUNT(*) FROM {\$wpdb->prefix}qmo_chatbot_mesajlar),'/',(SELECT SUM(tekrar) FROM {\$wpdb->prefix}qmo_chatbot_bilinmeyen),'/',(SELECT COUNT(*) FROM {\$wpdb->prefix}qmo_chatbot_canli))\" ); };
\$yaz = function () { QMO_Chatbot_DB::mesaj_yaz( 'x', 'masa-1', 's', 'c' ); QMO_Chatbot_DB::bilinmeyen_yaz( 'Otopark var mı?' ); QMO_Chatbot_DB::bilinmeyen_yaz( 'yepyeni soru' ); QMO_Chatbot_DB::canli_guncelle( 'x', 'masa-1', 's', 'c', true ); };
\$a = \$say(); add_filter( 'query', array( 'QRMS_DK_Onyuz', 'sohbet_sorgusu' ) ); \$yaz(); \$b = \$say();
remove_filter( 'query', array( 'QRMS_DK_Onyuz', 'sohbet_sorgusu' ) ); \$yaz(); echo \"\$a \$b \" . \$say();
" );
$p = explode( ' ', trim( $o ) );
denetle( 3 === count( $p ) && $p[0] === $p[1] && $p[1] !== $p[2], 'geçmiş/cevapsız/canlı yazımı süzgeçle 0, süzgeçsiz var', $o );

bolum( '7) Ziyaretçi için çalışmaya devam edenler (sabit açık)' );
list( $c, $n ) = oturum( 'masa-1' );
$dene = function ( $v ) use ( $c ) { transient_sil(); return tek( ajax_istek( $v ), $c ); };
$r = $dene( array( 'action' => 'rma_load_items', 'nonce' => $n['rma'], 'ilk_yukleme' => 1 ) );
denetle( false !== strpos( $r['govde'], 'Adana Kebap' ), 'menü listesi' );
$r = $dene( array( 'action' => 'rma_get_product_details', 'nonce' => $n['rma'], 'id' => $T['urun'][0] ) );
denetle( 200 === $r['kod'] && false !== strpos( $r['govde'], 'Adana Kebap' ), 'ürün detayı', $r['kod'] . ' ' . substr( $r['govde'], 0, 80 ) );
$r = $dene( array( 'action' => 'qmo_sepet_upsell', 'nonce' => $n['qmo'], 'pids' => $T['urun'][0] ) );
denetle( ! empty( json_decode( $r['govde'], true )['success'] ), 'sepet önerisi', substr( $r['govde'], 0, 80 ) );
$once = dokum(); $dene( array( 'action' => 'qmo_sepet_olay', 'nonce' => $n['qmo'], 'olaylar' => json_encode( array( array( 'tip' => 'cart_add', 'item_id' => $T['urun'][0] ) ) ) ) ); usleep( 200000 );
denetle( (bool) preg_grep( '/cart_add/', fark( $once, dokum() ) ), 'sepet analitik sayacı yazıyor' );
transient_sil(); $once = dokum();
tek( array_merge( ajax_istek( array( 'action' => 'qrms_analitik_onyuz', 'nonce' => $n['onyuz'], 'tip' => 'gallery_view' ) ), array( 'baslik' => array( 'User-Agent: Mozilla/5.0 (iPhone) DKTest' ) ) ), $c ); usleep( 200000 );
denetle( (bool) preg_grep( '/gallery_view/', fark( $once, dokum() ) ), 'ön yüz analitik beacon yazıyor' );
$r = tek( array( 'url' => "$SITE/?pagename=on-yuz&masa=masa-1", 'izle' => true ), '' );
denetle( 200 === $r['kod'] && false !== strpos( $r['govde'], 'qrms-dk-onyuz' ) && false !== strpos( $r['govde'], 'qmo-sepet-root' ) && false !== strpos( $r['govde'], 'var qmoSepet' ) && false !== strpos( $r['govde'], 'qrmgm' ), 'menü + galeri + sepet sayfası açılıyor, bildirim betiği yüklü', (string) $r['kod'] );
denetle( false === strpos( tek( array( 'url' => "$SITE/?pagename=on-yuz" ), $yon )['govde'], 'qrms-dk-onyuz' ), 'yöneticiye ön yüz betiği yüklenmiyor' );

require __DIR__ . '/onyuz-ornek.php';

demo_site( false );
echo "\nHATA SAYISI: $HATA\n";
exit( $HATA ? 1 : 0 );
