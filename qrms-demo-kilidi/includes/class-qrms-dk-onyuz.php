<?php
/**
 * Demo sitesinde ön yüz yazmaları: yönetici dışındaki herkes için kısa devre.
 *
 * Yalnız wp-config.php'de `define( 'QRMS_DK_DEMO_SITE', true );` varsa çalışır.
 * Sabit yoksa tek davranış yöneticiye gösterilen uyarıdır.
 *
 * @package QRMS_Demo_Kilidi
 */

defined( 'ABSPATH' ) || exit;

/**
 * Ön yüz kilidi.
 */
final class QRMS_DK_Onyuz {

	const MESAJ  = 'Demo: gönderilmedi';
	const BASLIK = 'X-QRMS-DK-Demo';

	/** Kısa devre yapılan AJAX eylemleri. */
	const AJAX = array(
		'qrm_submit_review',
		'qrm_submit_custom_form',
		'qrm_reward_request_code',
		'garson_cagir',
		'hesap_iste',
		'qrservis_call',
		'gemini_bot_siparis',
		'cagri_durum',
	);

	/** Kısa devre yapılan REST rotaları (WordPress'in kendi eşleştirmesiyle: harf duyarsız). */
	const REST = '@^/(qrservis/v1/order|qrms/v1/paket-siparis)/*\s*$@i';

	/** Herkese açık uçlardan yazılabilecek analiz satırı: IP başına saatlik ve site genelinde günlük. */
	const ANALITIK_SAATLIK = 300;
	const ANALITIK_GUNLUK  = 5000;

	/** Sohbet sınırları: IP başına saatlik soru, Gemini'ye giden geçmiş turu ve tur başı karakter. */
	const SOHBET_SAATLIK = 30;
	const SOHBET_TUR     = 8;
	const SOHBET_KARAKTER = 600;

	/**
	 * Demo sitesi mi?
	 *
	 * @return bool
	 */
	public static function acik() {
		return defined( 'QRMS_DK_DEMO_SITE' ) && true === QRMS_DK_DEMO_SITE;
	}

	/**
	 * Gerçek yönetici mi? Demo hesabı `manage_options` alsa bile sayılmaz.
	 *
	 * @return bool
	 */
	public static function yonetici_mi() {
		return ! QRMS_DK_Kilit::demo_mu( wp_get_current_user() ) && current_user_can( 'manage_options' );
	}

	/**
	 * @return void
	 */
	public static function kur() {
		if ( ! self::acik() ) {
			add_action( 'admin_notices', array( __CLASS__, 'uyari' ) );
			return;
		}

		foreach ( self::AJAX as $eylem ) {
			add_action( 'wp_ajax_' . $eylem, array( __CLASS__, 'ajax' ), 0 );
			add_action( 'wp_ajax_nopriv_' . $eylem, array( __CLASS__, 'ajax' ), 0 );
		}

		add_action( 'wp_ajax_gemini_chat_req', array( __CLASS__, 'sohbet' ), 0 );
		add_action( 'wp_ajax_nopriv_gemini_chat_req', array( __CLASS__, 'sohbet' ), 0 );
		add_filter( 'rest_pre_dispatch', array( __CLASS__, 'rest' ), PHP_INT_MAX, 3 );

		add_action( 'init', array( __CLASS__, 'ziyaretci_hazirla' ), 99 );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'betik' ), 1 );
		add_filter( 'qmo_js_verisi', array( __CLASS__, 'metinler' ), PHP_INT_MAX );
		add_action( 'wp_footer', array( __CLASS__, 'sepet_metinleri' ), 1 );
		add_filter( 'comments_open', array( __CLASS__, 'yorum_kapat' ), PHP_INT_MAX );
		add_filter( 'pings_open', array( __CLASS__, 'yorum_kapat' ), PHP_INT_MAX );
	}

	/**
	 * Sabit yokken yöneticiye uyarı.
	 *
	 * @return void
	 */
	public static function uyari() {
		if ( ! self::yonetici_mi() ) {
			return;
		}
		echo '<div class="notice notice-warning"><p><strong>QRMS Demo Kilidi:</strong> '
			. 'ön yüz koruması ve demo verisi <strong>kapalı</strong>. Burası demo sitesiyse wp-config.php dosyasına '
			. '<code>define( \'QRMS_DK_DEMO_SITE\', true );</code> ekleyin. Canlı sitede eklemeyin.</p></div>';
	}

	/* ------------------------------------------------------------------
	 * Sunucu kısa devreleri
	 * ---------------------------------------------------------------- */

	/**
	 * İlgili JS'in beklediği başarı şekliyle yanıtla; handler'a hiç ulaşılmaz.
	 *
	 * @return void
	 */
	public static function ajax() {
		if ( self::yonetici_mi() ) {
			return;
		}

		$eylem = substr( current_action(), 0 === strpos( current_action(), 'wp_ajax_nopriv_' ) ? 15 : 8 );
		self::basliklar();

		switch ( $eylem ) {
			case 'qrm_submit_review':
			case 'qrm_submit_custom_form':
				// form-script.php ve forms/render.php: success + message.
				wp_send_json(
					array(
						'success'      => true,
						'message'      => self::MESAJ,
						'status'       => 'pending',
						'avg'          => 0,
						'show_google'  => false,
						'google_url'   => '',
						'show_reward'  => false,
						'review_id'    => 0,
						'reward_claim' => '',
					)
				);
				break;
			case 'qrm_reward_request_code':
				// popup-render.php stateSuccess(): code, discount_label, emailed.
				wp_send_json(
					array(
						'success'        => true,
						'code'           => 'DEMO',
						'discount_label' => self::MESAJ,
						'emailed'        => false,
						'message'        => self::MESAJ,
					)
				);
				break;
			case 'cagri_durum':
				// cagri-durum.js: 'yok' → yoklama biter. Firestore'a gidilmez.
				wp_send_json_success( array( 'durum' => 'yok', 'cagriId' => '' ) );
				break;
			case 'gemini_bot_siparis':
				wp_send_json_success( array( 'mesaj' => self::MESAJ ) );
				break;
			default:
				// buttons.js: cagriId yoksa yoklama yapmaz, yalnız bekleme süresi uygular.
				$hesap = 'hesap_iste' === $eylem || ( isset( $_POST['tip'] ) && 'hesap' === $_POST['tip'] ); // phpcs:ignore WordPress.Security.NonceVerification
				wp_send_json_success(
					array(
						'msg'      => self::MESAJ,
						'mesaj'    => self::MESAJ,
						'cooldown' => $hesap ? 180 : 60,
					)
				);
		}
	}

	/**
	 * @return void
	 */
	private static function basliklar() {
		nocache_headers();
		header( self::BASLIK . ': 1' );
	}

	/**
	 * İki sipariş rotasının yanıtı. Başka rotada null.
	 *
	 * @param WP_REST_Request $istek İstek.
	 * @return WP_REST_Response|null
	 */
	public static function rest_yaniti( $istek ) {
		if ( ! self::acik() || 'POST' !== $istek->get_method()
			|| ! preg_match( self::REST, $istek->get_route(), $m ) || self::yonetici_mi() ) {
			return null;
		}

		// sepet.js: success. onyuz.js: başarı yönlendirmedir ve mesaj taşıyamaz,
		// bu yüzden `url` verilmez; `mesaj` formun genel alanında görünür.
		$govde = 'qrservis/v1/order' === strtolower( $m[1] )
			? array( 'success' => true, 'msg' => self::MESAJ )
			: array( 'kod' => 'demo', 'mesaj' => self::MESAJ );

		$yanit = new WP_REST_Response( $govde, 200 );
		$yanit->header( self::BASLIK, '1' );
		$yanit->header( 'Cache-Control', 'no-store' );

		return $yanit;
	}

	/**
	 * @param mixed           $sonuc  Önceki sonuç.
	 * @param WP_REST_Server  $sunucu Sunucu.
	 * @param WP_REST_Request $istek  İstek.
	 * @return mixed
	 */
	public static function rest( $sonuc, $sunucu, $istek ) {
		$yanit = self::rest_yaniti( $istek );

		return $yanit ? $yanit : $sonuc;
	}

	/**
	 * Sohbet yanıtlanır ama ziyaretçinin yazdığı hiçbir tabloya girmez.
	 * Günlük/saatlik sınırlar transient sayaçlarıdır, bundan etkilenmez.
	 *
	 * @return void
	 */
	public static function sohbet() {
		if ( self::yonetici_mi() ) {
			return;
		}

		add_filter( 'query', array( __CLASS__, 'sohbet_sorgusu' ) );
		add_filter( 'qmo_chatbot_ip_saatlik_limit', array( __CLASS__, 'sohbet_siniri' ), PHP_INT_MAX );

		// Geçmişi istemci gönderir ve her turu Gemini faturasına yazılır (ana eklentinin tavanı 20 x 4000).
		// phpcs:ignore WordPress.Security -- yalnız kısaltılır; temizliği handler yapar.
		if ( isset( $_POST['history'] ) ) {
			$_POST['history'] = wp_slash( self::gecmis_kisalt( wp_unslash( $_POST['history'] ) ) );
		}
	}

	/**
	 * @param mixed $sinir Ana eklentinin sınırı (0 = sınırsız).
	 * @return int
	 */
	public static function sohbet_siniri( $sinir ) {
		return (int) $sinir > 0 ? min( (int) $sinir, self::SOHBET_SAATLIK ) : self::SOHBET_SAATLIK;
	}

	/**
	 * @param mixed $ham JSON geçmiş.
	 * @return string
	 */
	private static function gecmis_kisalt( $ham ) {
		$gecmis = is_string( $ham ) ? json_decode( $ham, true ) : null;
		$kisa   = array();

		foreach ( is_array( $gecmis ) ? array_slice( $gecmis, -self::SOHBET_TUR ) : array() as $tur ) {
			$metin  = isset( $tur['parts'][0]['text'] ) && is_string( $tur['parts'][0]['text'] ) ? $tur['parts'][0]['text'] : '';
			$kisa[] = array(
				'role'  => isset( $tur['role'] ) && 'model' === $tur['role'] ? 'model' : 'user',
				'parts' => array( array( 'text' => mb_substr( $metin, 0, self::SOHBET_KARAKTER ) ) ),
			);
		}

		return (string) wp_json_encode( $kisa );
	}

	/**
	 * Sabit pencereli sayaç. Ana eklentinin qmo_sayac_arttir'ı kullanılmaz: sipariş yolu analiz
	 * satırını onun kilidi altında yazar (iç içe flock kendini kilitler) ve aynı istekteki ikinci
	 * artış önbellekten okuyup eşzamanlı artışları ezer.
	 *
	 * @param string $anahtar Transient adı.
	 * @param int    $sure    Pencere (saniye).
	 * @return int
	 */
	private static function say( $anahtar, $sure ) {
		if ( wp_using_ext_object_cache() ) {
			wp_cache_add( $anahtar, 0, 'qrms_dk', $sure );
			return (int) wp_cache_incr( $anahtar, 1, 'qrms_dk' );
		}

		$kilit = @fopen( get_temp_dir() . 'qrms-dk-analiz.lock', 'c' );
		if ( $kilit ) {
			flock( $kilit, LOCK_EX );
		}

		wp_cache_delete( '_transient_' . $anahtar, 'options' );
		wp_cache_delete( '_transient_timeout_' . $anahtar, 'options' );

		$k = get_transient( $anahtar );
		if ( ! isset( $k['n'], $k['t'] ) || time() - $k['t'] >= $sure ) {
			$k = array( 'n' => 0, 't' => time() );
		}
		++$k['n'];
		set_transient( $anahtar, $k, max( 1, $sure - ( time() - $k['t'] ) ) );

		if ( $kilit ) {
			fclose( $kilit );
		}

		return $k['n'];
	}

	/**
	 * Analiz satırı kotası. Kota dolunca ekleme etkisiz bir sorguya döner: uç yanıt vermeyi
	 * sürdürür, ana eklenti de her satır için hata günlüğü yazmaz.
	 *
	 * @param string $sql Sorgu.
	 * @return string
	 */
	public static function analitik_kotasi( $sql ) {
		global $wpdb;

		if ( ! is_string( $sql ) || 0 !== strncasecmp( ltrim( $sql ), 'INSERT', 6 )
			|| ! preg_match( '/^\s*INSERT(?:\s+IGNORE)?\s+INTO\s+`?' . preg_quote( $wpdb->prefix, '/' ) . 'rma_analytics`?(?![a-z0-9_])/i', $sql )
			|| ! function_exists( 'qmo_ip_hash' ) ) {
			return $sql;
		}

		if ( self::say( 'qrms_dk_an_' . qmo_ip_hash(), HOUR_IN_SECONDS ) > self::ANALITIK_SAATLIK
			|| self::say( 'qrms_dk_an_gun', DAY_IN_SECONDS ) > self::ANALITIK_GUNLUK ) {
			return 'SELECT 0 FROM DUAL WHERE 0';
		}

		return $sql;
	}

	/**
	 * @param string $sql Sorgu.
	 * @return string
	 */
	public static function sohbet_sorgusu( $sql ) {
		global $wpdb;

		$desen = '/^\s*(?:INSERT(?:\s+IGNORE)?\s+INTO|REPLACE\s+INTO|UPDATE)\s+`?'
			. preg_quote( $wpdb->prefix, '/' ) . 'qmo_chatbot_(?:mesajlar|bilinmeyen|canli)`?(?![a-z0-9_])/i';

		return preg_match( $desen, $sql ) ? '' : $sql;
	}

	/**
	 * Arama kelimeleri analize yazılmaz; JS'siz klasik yorum gönderimi işlenmez.
	 *
	 * @return void
	 */
	public static function ziyaretci_hazirla() {
		if ( self::yonetici_mi() ) {
			return;
		}

		// Cron ve WP-CLI ziyaretçi değildir (örnek veri binlerce satır ekler).
		if ( ! wp_doing_cron() && ! ( defined( 'WP_CLI' ) && WP_CLI ) ) {
			add_filter( 'query', array( __CLASS__, 'analitik_kotasi' ) );
		}

		remove_all_actions( 'rma_arama_bulunamadi' );
		remove_all_actions( 'rma_arama_bulundu' );

		// phpcs:ignore WordPress.Security.NonceVerification
		if ( isset( $_POST['qrm_review_submit'] ) ) {
			unset( $_POST['qrm_review_submit'] );
			add_filter( 'qrms_dk_onyuz_bildir', '__return_true' );
		}
	}

	/* ------------------------------------------------------------------
	 * Arayüz
	 * ---------------------------------------------------------------- */

	/**
	 * @return void
	 */
	public static function betik() {
		if ( self::yonetici_mi() ) {
			return;
		}

		$yol = dirname( __DIR__ ) . '/assets/onyuz.js';
		wp_enqueue_script( 'qrms-dk-onyuz', plugins_url( 'assets/onyuz.js', __DIR__ ), array(), (string) filemtime( $yol ), false );
		wp_localize_script(
			'qrms-dk-onyuz',
			'qrmsDkOn',
			array(
				'mesaj' => self::MESAJ,
				'hemen' => (bool) apply_filters( 'qrms_dk_onyuz_bildir', false ),
			)
		);
	}

	/**
	 * buttons.js ve chatbot.js sunucu mesajını okumaz, kendi "iletildi"
	 * metnini basar; o metinler ana eklentinin kendi filtresiyle değiştirilir.
	 *
	 * @param array $veri qmoData.
	 * @return array
	 */
	public static function metinler( $veri ) {
		if ( self::yonetici_mi() || empty( $veri['i18n'] ) ) {
			return $veri;
		}

		foreach ( array( 'garsonIletildi', 'hesapIletildi', 'garsonCagrildi', 'hesapIstendi' ) as $anahtar ) {
			$veri['i18n'][ $anahtar ] = self::MESAJ;
		}
		// Dar alt çubuk butonu: uzun metin 320 px'te taşar.
		$veri['i18n']['garsonCagrildiBtn'] = '✓ Demo';
		$veri['i18n']['hesapIstendiBtn']   = '✓ Demo';

		return $veri;
	}

	/**
	 * Sepetin "Siparişiniz mutfağa iletildi" metinleri.
	 *
	 * @return void
	 */
	public static function sepet_metinleri() {
		if ( self::yonetici_mi() || ! wp_script_is( 'qmo-sepet', 'enqueued' ) ) {
			return;
		}

		wp_add_inline_script(
			'qmo-sepet',
			'if(window.qmoSepet){qmoSepet.i18n=Object.assign({},qmoSepet.i18n,'
				. wp_json_encode(
					array(
						'gonderildi' => self::MESAJ,
						'alindi'     => self::MESAJ,
						'alindiAlt'  => 'Demo sitesinde sipariş mutfağa gitmez.',
					)
				) . ');}',
			'before'
		);
	}

	/**
	 * WordPress yazı yorumları da ziyaretçi metnidir.
	 *
	 * @param bool $acik Mevcut durum.
	 * @return bool
	 */
	public static function yorum_kapat( $acik ) {
		return self::yonetici_mi() ? $acik : false;
	}
}
