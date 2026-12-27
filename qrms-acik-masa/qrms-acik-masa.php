<?php
/**
 * Plugin Name:       QRMS Açık Masa (yalnız test.qrmenuofficial.com)
 * Description:       QR okutmadan gelen ziyaretçiye "Demo" masasının oturumunu açar; sepet, garson çağırma ve asistan kullanılabilir olur. Devre dışı bırakınca engeller geri gelir.
 * Version:           1.0.0
 * Requires PHP:      7.4
 * Author:            QR Menu Official
 */

defined( 'ABSPATH' ) || exit;

/** Başka bir siteye yanlışlıkla kurulursa hiçbir şey yapmaz. */
const QRMS_ACIK_MASA_ALAN = 'test.qrmenuofficial.com';

/** Panelde açılmış olması gereken masanın kısa adı. */
const QRMS_ACIK_MASA_SLUG = 'demo';

add_action( 'init', 'qrms_acik_masa_oturum', 0 ); // Ana eklentinin qmo_oturum_init'i (1) öncesi.

/**
 * @return void
 */
function qrms_acik_masa_oturum() {
	if ( wp_doing_cron() || ( is_admin() && ! wp_doing_ajax() ) ) {
		return;
	}

	if ( QRMS_ACIK_MASA_ALAN !== wp_parse_url( home_url(), PHP_URL_HOST ) ) {
		return;
	}

	if ( ! class_exists( 'QMO_Oturum' ) || ! function_exists( 'qmo_oturum' )
		|| ! function_exists( 'qmo_cookie_yaz' ) || ! function_exists( 'qmo_masa_gecerli_mi' ) ) {
		return;
	}

	// Gerçek QR (?masa=) ya da süren oturum varsa dokunma.
	if ( ! empty( $_GET['masa'] ) || qmo_oturum() ) { // phpcs:ignore WordPress.Security.NonceVerification
		return;
	}

	if ( qmo_masa_gecerli_mi( QRMS_ACIK_MASA_SLUG ) ) {
		qmo_cookie_yaz( QMO_Oturum::token_uret( QRMS_ACIK_MASA_SLUG ) );
	}
}
