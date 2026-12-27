<?php
/**
 * Demo oturumunun arayüzü: betik/stil, gizlenen öğeler, rol etiketi.
 *
 * Yalnız demo kullanıcısı belirlendiğinde bağlanır. Buradaki hiçbir şey koruma
 * katmanı değildir; kilit QRMS_DK_Istek ve QRMS_DK_Kilit'tedir.
 *
 * @package QRMS_Demo_Kilidi
 */

defined( 'ABSPATH' ) || exit;

/**
 * Demo arayüzü.
 */
class QRMS_DK_Arayuz {

	/** Gizlenen ekranlara giden adresler. */
	const KAPALI_ADRES = '/(page=(qrms-acil-durum|qrms-wizard)\b|[?&]tab=(eposta|tasima)\b)/';

	/**
	 * @return void
	 */
	public static function kur() {
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'varliklar' ), PHP_INT_MAX );
		add_action( 'admin_menu', array( __CLASS__, 'wp_menusu' ), PHP_INT_MAX );
		add_action( 'admin_bar_menu', array( __CLASS__, 'admin_cubugu' ), PHP_INT_MAX );
		add_filter( 'gettext_qrms', array( __CLASS__, 'rol_etiketi' ), 10, 2 );
		add_filter( 'qrms_premium_shell_nav', array( __CLASS__, 'kabuk_menusu' ), PHP_INT_MAX );
		add_filter( 'qrms_ozellik_arama_dizini', array( __CLASS__, 'arama_dizini' ), PHP_INT_MAX );
	}

	/**
	 * @return void
	 */
	public static function varliklar() {
		$kok = dirname( __DIR__ ) . '/qrms-demo-kilidi.php';
		$yol = dirname( __DIR__ ) . '/assets/';

		wp_enqueue_style( 'qrms-dk', plugins_url( 'assets/demo.css', $kok ), array(), (string) filemtime( $yol . 'demo.css' ) );

		// Head'de: beforeunload ve confirm kancaları sayfa betiklerinden önce kurulmalı.
		wp_enqueue_script( 'qrms-dk', plugins_url( 'assets/demo.js', $kok ), array(), (string) filemtime( $yol . 'demo.js' ), false );

		// post.php bağlantılarından yalnız bunlar açılır (QRMS_DK_Istek ile aynı kural).
		$duzenlenebilir = get_posts(
			array(
				'post_type'   => QRMS_DK_Istek::YAZI_TURLERI,
				'post_status' => 'any',
				'numberposts' => -1,
				'fields'      => 'ids',
			)
		);

		wp_localize_script(
			'qrms-dk',
			'qrmsDk',
			array(
				'mesaj'          => QRMS_DK_Kilit::MESAJ,
				'duzenlenebilir' => array_map( 'intval', $duzenlenebilir ),
			)
		);

		/*
		 * Heartbeat demo oturumunda her seferinde 403 alır (kapı çalışırken
		 * çekirdek nopriv karşılığını henüz bağlamamıştır) ve otomatik kayıt
		 * zaten yazamaz. Boş kayıt, bağımlı betiklerin yüklenmesini sürdürür.
		 * Tarayıcı yedeği de "kaydedildi" izlenimi vermesin diye autosave kapanır.
		 */
		foreach ( array( 'heartbeat', 'autosave' ) as $betik ) {
			wp_deregister_script( $betik );
			wp_register_script( $betik, false, array( 'jquery' ), '1', true );
		}
	}

	/**
	 * Kapalı ekranları WP'nin (kabuk ekranlarında görünmeyen) menüsünden de çıkarır.
	 *
	 * @return void
	 */
	public static function wp_menusu() {
		global $submenu;

		foreach ( (array) $submenu as $ust => $ogeler ) {
			foreach ( $ogeler as $oge ) {
				if ( in_array( $oge[2], QRMS_DK_Istek::KAPALI_SAYFALAR, true ) ) {
					remove_submenu_page( $ust, $oge[2] );
				}
			}
		}
	}

	/**
	 * Yeni, güncelleme ve profil öğeleri; çıkış bağlantısı kalır.
	 *
	 * @param WP_Admin_Bar $cubuk Admin çubuğu.
	 * @return void
	 */
	public static function admin_cubugu( $cubuk ) {
		foreach ( array( 'new-content', 'updates', 'comments', 'edit-profile', 'user-info', 'qrms-acil' ) as $oge ) {
			$cubuk->remove_node( $oge );
		}

		$hesap = $cubuk->get_node( 'my-account' );

		if ( $hesap ) {
			$hesap->href = false;
			$cubuk->add_node( (array) $hesap );
		}
	}

	/**
	 * Kabuktaki "Yönetici" rol etiketi.
	 *
	 * @param string $ceviri Çeviri.
	 * @param string $asil   Asıl metin.
	 * @return string
	 */
	public static function rol_etiketi( $ceviri, $asil ) {
		return 'Yönetici' === $asil ? 'Demo' : $ceviri;
	}

	/**
	 * @param array $satirlar Kabuk menü satırları.
	 * @return array
	 */
	public static function kabuk_menusu( $satirlar ) {
		return array_values(
			array_filter(
				(array) $satirlar,
				function ( $satir ) {
					return empty( $satir['url'] ) || ! preg_match( self::KAPALI_ADRES, $satir['url'] );
				}
			)
		);
	}

	/**
	 * @param array $dizin Özellik araması kayıtları.
	 * @return array
	 */
	public static function arama_dizini( $dizin ) {
		return array_values(
			array_filter(
				(array) $dizin,
				function ( $kayit ) {
					return empty( $kayit['u'] ) || ! preg_match( self::KAPALI_ADRES, $kayit['u'] );
				}
			)
		);
	}
}
