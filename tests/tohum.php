<?php
/** Örnek veri (wp eval-file). $args[0] = KOK. Kimlikleri KOK/tohum.json'a yazar. */

global $wpdb;
$p   = $wpdb->prefix;
$ok  = function ( $kosul, $ad ) { if ( ! $kosul ) { WP_CLI::error( "tohum: $ad" ); } };
$url = home_url();

// Şemaların tümü admin_init'te kurulur: panel bir kez yönetici ile açılır.
$token = WP_Session_Tokens::get_instance( 1 )->create( time() + 3600 );
$c     = array(
	AUTH_COOKIE      => wp_generate_auth_cookie( 1, time() + 3600, 'auth', $token ),
	LOGGED_IN_COOKIE => wp_generate_auth_cookie( 1, time() + 3600, 'logged_in', $token ),
);
foreach ( array( 'qrms-overview', 'qrms-yf-odul', 'qrms-acil-durum' ) as $s ) {
	$r = wp_remote_get( "$url/wp-admin/admin.php?page=$s", array( 'cookies' => $c, 'timeout' => 60 ) );
	$ok( 200 === wp_remote_retrieve_response_code( $r ), "panel $s" );
}

$ok( wp_create_user( 'demo', 'demo-parola', 'demo@example.com' ) === 2, 'demo' );
( new WP_User( 2 ) )->set_role( 'qrms_demo' );
wp_create_user( 'garson', 'garson-parola', 'garson@example.com' );
( new WP_User( 3 ) )->set_role( 'qrms_servis' );

$gorsel = function ( $ad ) {
	$im = imagecreatetruecolor( 1200, 800 );
	imagefill( $im, 0, 0, imagecolorallocate( $im, 180, 60, 40 ) );
	ob_start();
	imagejpeg( $im );
	$y  = wp_upload_bits( "$ad.jpg", null, ob_get_clean() );
	$id = wp_insert_attachment( array( 'post_title' => $ad, 'post_mime_type' => 'image/jpeg', 'post_status' => 'inherit' ), $y['file'] );
	require_once ABSPATH . 'wp-admin/includes/image.php';
	wp_update_attachment_metadata( $id, wp_generate_attachment_metadata( $id, $y['file'] ) );
	return $id;
};
$ek  = $gorsel( 'kebap' );
$ek2 = $gorsel( 'galeri' );

$t = array();
foreach ( array( 'rma_category' => array( 'Kebaplar', 'Çorbalar' ), 'rma_allergen' => array( 'Test Alerjen' ), 'rma_ingredient' => array( 'Domates' ) ) as $tax => $adlar ) {
	foreach ( $adlar as $ad ) {
		$x = wp_insert_term( $ad, $tax );
		$ok( ! is_wp_error( $x ), "terim $ad" );
		$t[ $tax ][] = $x['term_id'];
	}
}
$urun = array();
foreach ( array( 'Adana Kebap' => 0, 'Mercimek Çorbası' => 1, 'Tükenen Kebap' => 0 ) as $ad => $k ) {
	$id = wp_insert_post( array( 'post_type' => 'rma_menu_item', 'post_title' => $ad, 'post_status' => 'publish', 'post_content' => 'Açıklama', 'post_author' => 1 ) );
	update_post_meta( $id, 'rma_price', '250' );
	set_post_thumbnail( $id, $ek );
	wp_set_object_terms( $id, $t['rma_category'][ $k ], 'rma_category' );
	wp_set_object_terms( $id, $t['rma_ingredient'][0], 'rma_ingredient' );
	$urun[] = $id;
}
$slayt  = wp_insert_post( array( 'post_type' => 'qmo_slide', 'post_title' => 'Slayt', 'post_status' => 'publish' ) );
$banner = wp_insert_post( array( 'post_type' => 'qmo_banner_slide', 'post_title' => 'Banner', 'post_status' => 'publish' ) );
set_post_thumbnail( $banner, $ek );
set_post_thumbnail( wp_insert_post( array( 'post_type' => 'qmo_banner_slide', 'post_title' => 'Banner 2', 'post_status' => 'publish' ) ), $ek );
$bolum = wp_insert_post( array( 'post_type' => 'qrmgm_section', 'post_title' => 'Mekân', 'post_status' => 'publish' ) );
wp_insert_post( array( 'post_type' => 'qrmgm_section', 'post_title' => 'Mutfak', 'post_status' => 'publish', 'menu_order' => 1 ) );
$resim = wp_insert_post( array( 'post_type' => 'qrmgm_image', 'post_title' => 'Salon', 'post_status' => 'publish', 'post_parent' => $bolum ) );
update_post_meta( $resim, '_qrmgm_attachment_id', $ek2 );
// İkinci görsel: görsel sıralaması denenebilsin.
update_post_meta( wp_insert_post( array( 'post_type' => 'qrmgm_image', 'post_title' => 'Bahçe', 'post_status' => 'publish', 'post_parent' => $bolum, 'menu_order' => 1 ) ), '_qrmgm_attachment_id', $ek );

foreach ( array( 'Masa 1', 'Masa 2' ) as $m ) {
	$ok( true === QMO_Masalar::ekle( $m ), $m );
}
$yorum = array();
foreach ( array( 1 => 'Onaylı yorum metni', 0 => 'Bekleyen yorum metni' ) as $durum => $metin ) {
	$ok( $wpdb->insert( "{$p}qrm_reviews", array( 'customer_name' => "Müşteri $durum", 'customer_phone' => '5550000000', 'table_no' => 'Masa 1', 'rating' => 5, 'comment' => $metin, 'status' => $durum, 'consent_marketing' => 1, 'consent_at' => current_time( 'mysql' ) ) ), 'yorum' );
	$yorum[ $durum ] = $wpdb->insert_id;
}
$form = qrm_cf_save_form( array( 'title' => 'İletişim', 'status' => 'active' ) );
qrm_cf_replace_fields( $form, array(
	array( 'field_key' => 'ad', 'label' => 'Ad', 'field_type' => 'text', 'is_required' => 1 ),
	array( 'field_key' => 'puan', 'label' => 'Puan', 'field_type' => 'rating_group', 'is_required' => 0 ),
	array( 'field_key' => 'mesaj', 'label' => 'Mesaj', 'field_type' => 'textarea', 'is_required' => 0 ),
) );
$gonderim = qrm_cf_insert_submission( $form, array( 'ad' => 'Form Kişisi', 'rating_1' => 4, 'mesaj' => 'Form gönderimi metni' ) );
$ok( $gonderim > 0, 'gönderim' );
$kampanya = RMA_Kampanya_DB::kaydet( 0, RMA_Kampanya_DB::ayarlari_temizle( array( 'title' => 'Yaz İndirimi', 'direction' => 'decrease', 'amount' => '10' ) ) );
$ok( $kampanya > 0, 'kampanya' );
$odul = qrm_reward_create_code( array( 'email' => 'musteri@example.com' ) );
if ( is_wp_error( $odul ) ) {
	$kod = 'DKTEST123';
	$ok( $wpdb->insert( qrm_reward_table(), array( 'created_at' => current_time( 'mysql' ), 'email' => 'musteri@example.com', 'code' => $kod, 'template_id' => 'x', 'discount_label' => '%10', 'status' => 'active' ) ), 'ödül: ' . $odul->get_error_message() );
} else {
	$kod = $odul['code'];
}

// AI asistan geçmişi, canlı sohbet, bilinmeyen soru, öneri kuralı.
QMO_Chatbot_DB::sema_kontrol();
$n = current_time( 'mysql' );
foreach ( $wpdb->get_col( "SHOW TABLES LIKE '{$p}qmo%'" ) as $tablo ) {
	$s = $wpdb->get_col( "SHOW COLUMNS FROM $tablo" );
	if ( in_array( 'soru', $s, true ) && in_array( 'cevap', $s, true ) ) {
		$wpdb->insert( $tablo, array( 'oturum_id' => 'oturum1', 'masa_no' => 'masa-1', 'soru' => 'Acı mı?', 'cevap' => 'Hayır', 'created_at' => $n ) );
	} elseif ( in_array( 'soru_norm', $s, true ) ) {
		$wpdb->insert( $tablo, array( 'soru' => 'Otopark var mı?', 'soru_norm' => 'otopark', 'first_seen' => $n, 'last_seen' => $n ) );
	} elseif ( in_array( 'kaynak_urun', $s, true ) ) {
		$wpdb->insert( $tablo, array( 'kaynak_urun' => $urun[0], 'hedef_urun' => $urun[1], 'created_at' => $n ) );
	} elseif ( in_array( 'son_musteri_mesaj', $s, true ) ) {
		$wpdb->insert( $tablo, array( 'oturum_id' => 'oturum1', 'masa_no' => 'masa-1', 'son_musteri_mesaj' => 'Yardım', 'son_bot_cevap' => '-', 'son_aktivite' => $n, 'created_at' => $n ) );
	}
}

// Sızıntı taraması için işaretli sırlar.
update_option( 'gemini_api_key', 'SIZINTI-gemini-anahtari', false );
$smtp = get_option( 'qrms_smtp', array() );
update_option( 'qrms_smtp', array_merge( (array) $smtp, array( 'host' => 'smtp.example.com', 'kullanici' => 'SIZINTI-smtp-kullanici', 'parola' => 'SIZINTI-smtp-parola' ) ), false );

// Yorumlar tabloya doğrudan yazıldı; panel kurulurken alınan "0 yorum" özeti bayat.
delete_transient( 'qrm_pro_review_stats' );

file_put_contents( $args[0] . '/tohum.json', wp_json_encode( compact( 'ek', 'urun', 'slayt', 'banner', 'bolum', 'resim', 'yorum', 'form', 'gonderim', 'kampanya', 'kod' ) + array( 'terim' => $t ) ) );
WP_CLI::log( 'Tohum tamam.' );
