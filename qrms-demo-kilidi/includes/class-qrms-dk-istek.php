<?php
/**
 * İstek sınıflandırması: hangi istek yalnızca "okuma"dır?
 *
 * Varsayılan RED'dir; burada açıkça sayılmayan her istek güvensizdir.
 *
 * @package QRMS_Demo_Kilidi
 */

defined( 'ABSPATH' ) || exit;

/**
 * Salt-okuma isteği denetimi.
 */
class QRMS_DK_Istek {

	/** Suite panel sayfaları. */
	const SAYFA_DESENI = '/^(qrms|qrm-|qrm_|qrmgm-|rma_|qmo|splash)[a-z0-9_-]*$/D';

	const YAZI_TURLERI = array( 'rma_menu_item', 'qmo_slide', 'qmo_banner_slide' );

	const TAKSONOMILER = array( 'rma_category', 'rma_allergen', 'rma_ingredient' );

	/** Demo'ya kapalı panel sayfaları. */
	const KAPALI_SAYFALAR = array( 'qrms-acil-durum', 'qrms-wizard' );

	/** Sistem Ayarları'nın açık sekmeleri; E-posta (SMTP), Taşıma ve yeni sekmeler kapalıdır. */
	const AYAR_SEKMELERI = array( 'genel', 'giris', 'marka' );

	/** Handler'ları tek tek okunmuş, veri yazmayan AJAX uçları. */
	const AJAX_OKUMA = array(
		'qrms_analitik_genel',
		'qrms_analitik_urunler',
		'qrms_analitik_masalar',
		'qrms_analitik_sepet',
		'qrms_analitik_etkilesim',
		'qrms_analitik_acilis',
		'qrms_sp_liste',
		'rma_color_preview_item',
		'rma_kampanya_onizleme',
		'qmo_banner_onizleme',
		'hfb_preview',
		'qrm_cf_builder_preview',
		'qmo_search_menu_items',
		'qmo_chatbot_canli_liste',
		'qmo_chatbot_canli_yazisma',
		'qmo_chatbot_oturum_getir',
		'qrmgm_get_section_images',
	);

	/**
	 * İstek yalnızca okuma mı? Sonuç istek boyunca değişmez.
	 *
	 * @return bool
	 */
	public static function guvenli_istek() {
		static $sonuc = null;

		if ( null === $sonuc ) {
			$sonuc = self::hesapla();
		}

		return $sonuc;
	}

	/**
	 * Bu anda panel yetkisi verilebilir mi?
	 *
	 * AJAX'ta yetki yalnız izinli handler çalışırken verilir: admin_init'e bağlı
	 * kaydediciler (menü içe aktarma, asistan ayarları…) $_POST'a bakar ve okuma
	 * ucuna eklenen fazladan alanlarla tetiklenebilir.
	 *
	 * @return bool
	 */
	public static function yetki_verilebilir() {
		if ( ! self::guvenli_istek() ) {
			return false;
		}

		return ! wp_doing_ajax() || doing_action( 'wp_ajax_' . self::ajax_eylemi() );
	}

	/**
	 * admin-ajax.php'nin çalıştıracağı eylem.
	 *
	 * $_REQUEST okunmaz: WordPress onu plugins_loaded'dan sonra yeniden kurar,
	 * öncesinde çerez değeri taşıyabilir. Öncelik çekirdekle aynı: POST, sonra GET.
	 *
	 * @return string
	 */
	public static function ajax_eylemi() {
		// phpcs:disable WordPress.Security -- yalnızca sabit listeyle karşılaştırılır.
		$ham = isset( $_POST['action'] ) ? $_POST['action'] : ( isset( $_GET['action'] ) ? $_GET['action'] : '' );
		// phpcs:enable

		return is_string( $ham ) ? $ham : '';
	}

	/**
	 * Ziyaretçiye de açık AJAX ucu mu?
	 *
	 * @return bool
	 */
	public static function herkese_acik_ajax() {
		$eylem = self::ajax_eylemi();

		return wp_doing_ajax() && '' !== $eylem && has_action( 'wp_ajax_nopriv_' . $eylem );
	}

	/**
	 * @return bool
	 */
	private static function hesapla() {
		global $pagenow;

		if ( ! is_admin() || is_network_admin() || is_user_admin() || ! empty( $_FILES ) ) {
			return false;
		}

		if ( wp_doing_ajax() ) {
			return in_array( self::ajax_eylemi(), self::AJAX_OKUMA, true );
		}

		$yontem = isset( $_SERVER['REQUEST_METHOD'] ) ? $_SERVER['REQUEST_METHOD'] : ''; // phpcs:ignore WordPress.Security

		// phpcs:ignore WordPress.Security.NonceVerification
		if ( ! in_array( $yontem, array( 'GET', 'HEAD' ), true ) || ! empty( $_POST ) || ! self::eylem_yok() ) {
			return false;
		}

		$sayfa = self::get( 'page' );

		if ( 'admin.php' === $pagenow ) {
			if ( 1 !== preg_match( self::SAYFA_DESENI, (string) $sayfa ) || in_array( $sayfa, self::KAPALI_SAYFALAR, true ) ) {
				return false;
			}

			$sekme = 'qrms-settings' === $sayfa ? self::get( 'tab' ) : null;

			return null === $sekme || in_array( $sekme, self::AYAR_SEKMELERI, true );
		}

		// Diğer çekirdek ekranlarında `page` başka bir eklentinin sayfasını yükletir.
		if ( null !== $sayfa ) {
			return false;
		}

		switch ( $pagenow ) {
			case 'edit.php':
				return in_array( self::get( 'post_type' ), self::YAZI_TURLERI, true );

			case 'post.php':
				$kimlik = (string) self::get( 'post' );
				$yazi   = ctype_digit( $kimlik ) ? get_post( (int) $kimlik ) : null;

				return $yazi && in_array( $yazi->post_type, self::YAZI_TURLERI, true );

			case 'edit-tags.php':
			case 'term.php':
				return in_array( self::get( 'taxonomy' ), self::TAKSONOMILER, true );
		}

		return false;
	}

	/**
	 * Sorgu dizesinde iş yaptıran bir parametre bulunmuyor mu?
	 *
	 * `action` dışındaki adlar da denetlenir: yorum köprüsü `cf_action`,
	 * çekirdek listeler `delete_all` ile siler; edit.php toplu düzenlemeyi
	 * GET ile `action=edit&bulk_edit=…` olarak uygular.
	 *
	 * @return bool
	 */
	private static function eylem_yok() {
		// phpcs:ignore WordPress.Security.NonceVerification
		foreach ( $_GET as $ad => $deger ) {
			$ad = strtolower( (string) $ad );

			if ( 'filter_action' === $ad ) {
				continue; // Liste ekranlarının "Filtrele" düğmesi.
			}

			if ( 'action' === $ad || 'action2' === $ad ) {
				if ( ! in_array( $deger, array( '', '-1', 'edit' ), true ) ) {
					return false;
				}
			} elseif ( 'action' === substr( $ad, -6 ) || 'bulk_edit' === $ad || 0 === strpos( $ad, 'delete_all' ) ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * @param string $ad Parametre.
	 * @return string|null Yoksa null; dizi gelirse hiçbir izinle eşleşmeyen ''.
	 */
	private static function get( $ad ) {
		// phpcs:disable WordPress.Security -- yalnızca sabit değerlerle karşılaştırılır.
		if ( ! isset( $_GET[ $ad ] ) ) {
			return null;
		}

		return is_string( $_GET[ $ad ] ) ? $_GET[ $ad ] : '';
		// phpcs:enable
	}
}
