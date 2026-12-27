<?php
/**
 * Kilit: demo oturumunu tanır, okuma isteklerine geçici yetki verir, gerisini kapatır.
 *
 * Oturum bazlı kancalar yalnız demo kullanıcısı belirlendiğinde bağlanır; diğer
 * kullanıcıların isteğinde ne `query` ne `user_has_cap` süzgeci vardır.
 *
 * @package QRMS_Demo_Kilidi
 */

defined( 'ABSPATH' ) || exit;

/**
 * Demo oturumu kilidi.
 */
class QRMS_DK_Kilit {

	const MESAJ = 'Demo hesabı yalnızca görüntüleme içindir; değişiklik kaydedilmez.';

	/** Okuma isteğinde verilen yetkiler. */
	const YETKILER = array(
		'manage_options',
		'qrms_servis_panel', // manage_options olmadan verilirse QRMS_SP_Rol kullanıcıyı servis paneline hapseder.
		'qrm_manage_rewards',
		'manage_categories',
		'edit_posts',
		'edit_others_posts',
		'edit_published_posts',
		'edit_private_posts',
	);

	/** @var int İsteğin sahibi demo kullanıcısı (yoksa 0). */
	private static $demo_id = 0;

	/** @var bool Oturumun sahibi belirlendi mi? */
	private static $sahip_belli = false;

	/** @var bool İstek demo oturumuyla açıldıysa kullanıcı değişse bile kilit kalkmaz. */
	private static $kalici = false;

	/** @var int[] Silinmekte olan session_tokens satırları. */
	private static $meta_ids = array();

	/** @var bool Bu istekte dış HTTP çağrısı kesildi mi? */
	private static $http_kesildi = false;

	/**
	 * @return void
	 */
	public static function kur() {
		add_action( 'set_current_user', array( __CLASS__, 'kullanici_belirlendi' ), -PHP_INT_MAX );
		add_filter( 'login_redirect', array( __CLASS__, 'giris_yonlendir' ), PHP_INT_MAX, 3 );

		// Hesabın kendisini koruyan, oturumdan bağımsız kilitler.
		add_filter( 'authenticate', array( __CLASS__, 'xmlrpc_girisi' ), PHP_INT_MAX );
		add_filter( 'wp_is_application_passwords_available_for_user', array( __CLASS__, 'uygulama_parolasi' ), PHP_INT_MAX, 2 );
		add_filter( 'allow_password_reset', array( __CLASS__, 'parola_sifirlama' ), PHP_INT_MAX, 2 );
		add_action( 'validate_password_reset', array( __CLASS__, 'sifirlama_anahtari' ), PHP_INT_MAX, 2 );
	}

	/**
	 * Kullanıcı nesnesi demo rolünü taşıyor mu? Veritabanına gitmez.
	 *
	 * @param mixed $kullanici WP_User.
	 * @return bool
	 */
	public static function demo_mu( $kullanici ) {
		return $kullanici instanceof WP_User && ! empty( $kullanici->caps[ QRMS_DK_ROL ] );
	}

	/**
	 * Kilit şu an geçerli mi?
	 *
	 * wp_get_current_user() çağrılmaz: `query` süzgeci içinden özyinelemeye girerdi.
	 *
	 * @return bool
	 */
	private static function aktif() {
		global $current_user;

		return self::$kalici || self::demo_mu( $current_user );
	}

	/**
	 * Demo kullanıcısı belirlenir belirlenmez kancaları bağlar.
	 *
	 * @return void
	 */
	public static function kullanici_belirlendi() {
		global $current_user;

		$demo = self::demo_mu( $current_user );

		if ( ! self::$sahip_belli ) {
			self::$sahip_belli = true;
			self::$kalici      = $demo;
		}

		if ( ! $demo || self::$demo_id ) {
			return;
		}

		self::$demo_id = (int) $current_user->ID;

		// WP yükleme işlevlerini kullanmadan $_FILES okuyan modüller (taşıma aracı) için.
		if ( $_FILES ) { // phpcs:ignore WordPress.Security.NonceVerification
			QRMS_DK_Istek::guvenli_istek(); // Karar, dosyalar görünürken verilir ve saklanır.
			$_FILES = array();
		}

		add_filter( 'user_has_cap', array( __CLASS__, 'yetkiler' ), PHP_INT_MAX, 4 );
		add_filter( 'query', array( __CLASS__, 'sorgu' ), PHP_INT_MAX );
		add_filter( 'pre_update_option', array( __CLASS__, 'secenek' ), PHP_INT_MAX, 3 );
		add_action( 'delete_user_meta', array( __CLASS__, 'oturum_satirlari' ), PHP_INT_MAX, 3 );
		add_action( 'init', array( __CLASS__, 'kapi' ), -9999 );
		add_action( 'admin_footer', array( __CLASS__, 'bildirim' ) );
		QRMS_DK_Arayuz::kur();

		add_filter( 'pre_wp_mail', array( __CLASS__, 'eposta' ), PHP_INT_MAX );
		add_filter( 'pre_http_request', array( __CLASS__, 'http' ), PHP_INT_MAX, 3 );
		add_filter( 'wp_handle_upload_prefilter', array( __CLASS__, 'yukleme' ), PHP_INT_MAX );
		add_filter( 'wp_handle_sideload_prefilter', array( __CLASS__, 'yukleme' ), PHP_INT_MAX );
		add_filter( 'wp_upload_bits', array( __CLASS__, 'yukleme_bits' ), PHP_INT_MAX );
		add_filter( 'rest_pre_dispatch', array( __CLASS__, 'rest' ), PHP_INT_MAX, 3 );
		add_filter( 'xmlrpc_enabled', array( __CLASS__, 'xmlrpc' ), PHP_INT_MAX );

		// Dış istek kesileceği için bu denetimler yalnızca "az önce bakıldı"
		// damgası bırakır ve yöneticinin güncelleme bildirimini geciktirirdi.
		remove_action( 'admin_init', '_maybe_update_core' );
		remove_action( 'admin_init', '_maybe_update_plugins' );
		remove_action( 'admin_init', '_maybe_update_themes' );
	}

	/**
	 * Okuma isteğinde panel yetkilerini verir; diğer her durumda `read`e indirger.
	 *
	 * @param bool[]  $hepsi     Kullanıcının yetkileri.
	 * @param array   $gereken   Kullanılmaz.
	 * @param array   $arg       Kullanılmaz.
	 * @param WP_User $kullanici Denetlenen kullanıcı.
	 * @return bool[]
	 */
	public static function yetkiler( $hepsi, $gereken, $arg, $kullanici ) {
		global $current_user;

		if ( ! self::demo_mu( $kullanici ) ) {
			return $hepsi;
		}

		$hepsi = array_intersect_key( $hepsi, array_flip( array( 'read', 'exist', QRMS_DK_ROL ) ) );

		if ( ! $current_user instanceof WP_User || $current_user->ID !== $kullanici->ID || ! QRMS_DK_Istek::yetki_verilebilir() ) {
			return $hepsi;
		}

		foreach ( self::YETKILER as $yetki ) {
			$hepsi[ $yetki ] = true;
		}

		// İçerik türleri ileride kendi yetki adlarını kullanırsa düzenleme ekranları açılmaya devam etsin.
		foreach ( QRMS_DK_Istek::YAZI_TURLERI as $tur ) {
			$nesne = get_post_type_object( $tur );

			foreach ( $nesne ? (array) $nesne->cap : array() as $yetki ) {
				if ( 0 === strpos( $yetki, 'edit_' ) ) {
					$hepsi[ $yetki ] = true;
				}
			}
		}

		return $hepsi;
	}

	/**
	 * Yönetim kapısı: listede olmayan istek daha hiçbir modül çalışmadan kesilir.
	 *
	 * @return void
	 */
	public static function kapi() {
		if ( ! self::aktif() ) {
			return;
		}

		// wp-cron.php demo çereziyle çağrılabilir. Yazma kesildiği için olaylar kuyruktan
		// düşmez; lisans denetimi gibi dış istekler her çağrıda yinelenirdi.
		if ( wp_doing_cron() ) {
			exit;
		}

		// Stok yedek kontrolü "yapıldı" işaretini koyar ama yazamaz; ziyaretçinin turunu yerdi.
		remove_action( 'init', array( 'RMA_Urunum_Yok_Cron', 'sayfa_yuku_yedek_kontrol' ), 20 );

		if ( ! is_admin() || QRMS_DK_Istek::guvenli_istek() ) {
			return;
		}

		if ( wp_doing_ajax() ) {
			if ( QRMS_DK_Istek::herkese_acik_ajax() ) {
				return; // Ziyaretçi ucu; panel yetkisi verilmez.
			}

			$metin = array_fill_keys( array( 'message', 'mesaj', 'msg' ), self::MESAJ );
			self::isaretle();

			// Modüllerin kimi yanıtın kökünü, kimi `data` altını okur.
			wp_send_json( array( 'success' => false, 'data' => $metin ) + $metin, 403 );
		}

		$yontem = isset( $_SERVER['REQUEST_METHOD'] ) ? $_SERVER['REQUEST_METHOD'] : ''; // phpcs:ignore WordPress.Security

		if ( 'GET' === $yontem || 'HEAD' === $yontem ) {
			wp_safe_redirect( admin_url( 'admin.php?page=qrms-overview&demo=1' ) );
			exit;
		}

		wp_die( esc_html( self::MESAJ ), 'Demo hesabı', array( 'response' => 403, 'back_link' => true ) );
	}

	/**
	 * Tarayıcı betiği kilidin verdiği 403'ü diğer hatalardan bu başlıkla ayırır.
	 *
	 * @return void
	 */
	private static function isaretle() {
		if ( ! headers_sent() ) {
			header( 'X-QRMS-DK: 1' );
		}
	}

	/**
	 * Demo şeridi ve tek bildirim kutusu. Kapıdan dönen istekte kutu açık gelir,
	 * diğer durumlarda assets/demo.js açar.
	 *
	 * admin_notices kullanılmaz: suite kendi ekranlarında yabancı bildirimleri kaldırır.
	 *
	 * @return void
	 */
	public static function bildirim() {
		if ( ! self::aktif() ) {
			return;
		}

		// phpcs:ignore WordPress.Security.NonceVerification
		$acik = isset( $_GET['demo'] );

		echo '<div class="qrms-dk-serit">' . esc_html__( 'Demo modu: tüm ekranları gezebilirsiniz, değişiklikler kaydedilmez.', 'qrms-demo-kilidi' ) . '</div>';
		echo '<div class="qrms-dk-bolge" role="status" aria-live="polite">';
		echo '<div class="qrms-dk-bildirim"' . ( $acik ? '' : ' hidden' ) . '>';
		echo '<span class="qrms-dk-metin">' . ( $acik ? esc_html( self::MESAJ ) : '' ) . '</span>';
		echo '<button type="button" class="qrms-dk-kapat" aria-label="' . esc_attr__( 'Bildirimi kapat', 'qrms-demo-kilidi' ) . '">&times;</button>';
		echo '</div></div>';
	}

	/**
	 * Son ağ: yazan sorguyu boş dizgeye çevirir, wpdb çalıştırmadan false döner.
	 *
	 * @param string $sorgu SQL.
	 * @return string
	 */
	public static function sorgu( $sorgu ) {
		if ( ! self::aktif() ) {
			return $sorgu;
		}

		// Dış istek kesildiyse eldeki sonuç yanlıştır; önbelleğe yazılıp başkalarına gösterilmesin.
		return QRMS_DK_SQL::izinli( $sorgu, self::$demo_id, self::$meta_ids, ! self::$http_kesildi ) ? $sorgu : '';
	}

	/**
	 * SQL ağından bağımsız ikinci katman: ayar güncellemesi eski değerle eşitlenir, yazma başlamaz.
	 *
	 * @param mixed  $yeni  Yazılmak istenen değer.
	 * @param string $ad    Seçenek adı.
	 * @param mixed  $eski  Kayıtlı değer.
	 * @return mixed
	 */
	public static function secenek( $yeni, $ad, $eski ) {
		return ! self::aktif() || 0 === strpos( $ad, '_transient_' ) || 0 === strpos( $ad, '_site_transient_' ) ? $yeni : $eski;
	}

	/**
	 * Çıkışta silinecek session_tokens satırlarını SQL ağına bildirir.
	 *
	 * @param int[]  $meta_ids  Satırlar.
	 * @param int    $kullanici Kullanıcı.
	 * @param string $anahtar   Meta anahtarı.
	 * @return void
	 */
	public static function oturum_satirlari( $meta_ids, $kullanici, $anahtar ) {
		if ( 'session_tokens' === $anahtar && self::$demo_id === (int) $kullanici ) {
			self::$meta_ids = array_map( 'intval', (array) $meta_ids );
		}
	}

	/**
	 * @param mixed $sonuc Önceki süzgecin sonucu.
	 * @return mixed
	 */
	public static function eposta( $sonuc ) {
		return self::aktif() ? false : $sonuc;
	}

	/**
	 * Panel isteklerinde dışarı yazan HTTP çağrılarını keser.
	 *
	 * @param mixed  $sonuc Önceki süzgecin sonucu.
	 * @param array  $arg   İstek seçenekleri.
	 * @param string $url   Adres.
	 * @return mixed
	 */
	public static function http( $sonuc, $arg, $url ) {
		$yontem = isset( $arg['method'] ) ? strtoupper( (string) $arg['method'] ) : 'GET';

		if ( ! self::aktif() || ! is_admin() || in_array( $yontem, array( 'GET', 'HEAD' ), true ) || self::http_okuma( $url ) ) {
			return $sonuc;
		}

		self::$http_kesildi = true;

		return new WP_Error( 'qrms_dk_http', self::MESAJ );
	}

	/**
	 * POST olduğu hâlde yazmayan istekler: sitenin kendi cron tetiği, Google
	 * erişim jetonu ve Firestore sorgusu (Servis Paneli listesi bunlarla dolar).
	 *
	 * @param string $url Adres.
	 * @return bool
	 */
	private static function http_okuma( $url ) {
		return 0 === strpos( $url, site_url( 'wp-cron.php' ) . '?' )
			|| 'https://oauth2.googleapis.com/token' === $url
			|| 1 === preg_match( '~^https://firestore\.googleapis\.com/v1/projects/[^/?#]+/databases/\(default\)/documents:runQuery$~D', $url );
	}

	/**
	 * @param array $dosya $_FILES öğesi.
	 * @return array
	 */
	public static function yukleme( $dosya ) {
		if ( self::aktif() ) {
			$dosya['error'] = self::MESAJ;
		}
		return $dosya;
	}

	/**
	 * @param mixed $bilgi wp_upload_bits() girdisi; dizge dönerse yazma durur.
	 * @return mixed
	 */
	public static function yukleme_bits( $bilgi ) {
		return self::aktif() ? self::MESAJ : $bilgi;
	}

	/**
	 * @param mixed           $sonuc  Önceki süzgecin sonucu.
	 * @param WP_REST_Server  $sunucu Kullanılmaz.
	 * @param WP_REST_Request $istek  İstek.
	 * @return mixed
	 */
	public static function rest( $sonuc, $sunucu, $istek ) {
		// Demo sitesinin iki sipariş rotası: handler çalışmaz, kısa devre yanıtı kazanır.
		$yanit = QRMS_DK_Onyuz::rest_yaniti( $istek );
		if ( $yanit ) {
			return $yanit;
		}

		if ( ! self::aktif() || in_array( $istek->get_method(), array( 'GET', 'HEAD', 'OPTIONS' ), true ) ) {
			return $sonuc;
		}
		self::isaretle();

		return new WP_Error( 'qrms_dk_salt_okunur', self::MESAJ, array( 'status' => 403 ) );
	}

	/**
	 * @param bool $acik XML-RPC açık mı?
	 * @return bool
	 */
	public static function xmlrpc( $acik ) {
		return self::aktif() ? false : $acik;
	}

	/**
	 * XML-RPC oturum açmadan parola ile çalışır; demo hesabı orada reddedilir.
	 *
	 * @param mixed $kullanici Doğrulama sonucu.
	 * @return mixed
	 */
	public static function xmlrpc_girisi( $kullanici ) {
		if ( defined( 'XMLRPC_REQUEST' ) && XMLRPC_REQUEST && self::demo_mu( $kullanici ) ) {
			return new WP_Error( 'qrms_dk_xmlrpc', self::MESAJ );
		}
		return $kullanici;
	}

	/**
	 * @param bool    $acik      Kullanılabilir mi?
	 * @param WP_User $kullanici Kullanıcı.
	 * @return bool
	 */
	public static function uygulama_parolasi( $acik, $kullanici ) {
		return self::demo_mu( $kullanici ) ? false : $acik;
	}

	/**
	 * @param bool|WP_Error $izin      İzin.
	 * @param int           $kullanici Kullanıcı kimliği.
	 * @return bool|WP_Error
	 */
	public static function parola_sifirlama( $izin, $kullanici ) {
		return self::demo_mu( get_userdata( $kullanici ) ) ? false : $izin;
	}

	/**
	 * Önceden üretilmiş bir sıfırlama anahtarı da kullanılamaz.
	 *
	 * @param WP_Error $hatalar   Hatalar.
	 * @param mixed    $kullanici WP_User ya da WP_Error.
	 * @return void
	 */
	public static function sifirlama_anahtari( $hatalar, $kullanici ) {
		if ( self::demo_mu( $kullanici ) ) {
			$hatalar->add( 'qrms_dk_parola', self::MESAJ );
		}
	}

	/**
	 * @param string $hedef     Hedef adres.
	 * @param string $istenen   Kullanılmaz.
	 * @param mixed  $kullanici WP_User ya da WP_Error.
	 * @return string
	 */
	public static function giris_yonlendir( $hedef, $istenen, $kullanici ) {
		return self::demo_mu( $kullanici ) ? admin_url( 'admin.php?page=qrms-overview' ) : $hedef;
	}
}
