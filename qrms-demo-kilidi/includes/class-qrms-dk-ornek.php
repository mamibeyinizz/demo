<?php
/**
 * Demo sitesi örnek verisi: doldur / temizle / tarih kaydırma.
 *
 * Her kayıt `qrms_dk_ornek` seçeneğinde (analiz satırları `qrmsdk-` oturum
 * önekiyle) işaretlidir; temizleme yalnız işaretlileri siler. Tamamı kurgusaldır.
 * Yalnız QRMS_DK_DEMO_SITE açıkken çalışır.
 *
 * @package QRMS_Demo_Kilidi
 */

defined( 'ABSPATH' ) || exit;

/**
 * Örnek veri.
 */
final class QRMS_DK_Ornek {

	const KAYIT  = 'qrms_dk_ornek';
	const CIPA   = 'qrms_dk_ornek_cipa';
	const CRON   = 'qrms_dk_ornek_kaydir';
	const ONEK   = 'qrmsdk-';
	const SAYFA  = 'qrms-dk-ornek';

	/** Ana eklentinin tarihe göre silen/durum değiştiren günlük görevleri. */
	const TEMIZLIK_KANCALARI = array(
		'qrms_analitik_temizlik',
		'qmo_chatbot_gecmis_temizle',
		'qrm_privacy_saklama_temizligi',
		'qrm_reward_expire_codes_daily',
	);

	/** Kaydırılacak tarih sütunları (tablo son eki => sütunlar). */
	const TARIHLI = array(
		'qrm_reviews'             => array( 'created_at', 'consent_at' ),
		'qrm_custom_form_submissions'    => array( 'created_at', 'consent_at' ),
		'qrm_reward_codes'        => array( 'created_at', 'expires_at', 'used_at' ),
		'qmo_chatbot_mesajlar'    => array( 'created_at' ),
		'qmo_chatbot_bilinmeyen'  => array( 'first_seen', 'last_seen' ),
	);

	/**
	 * @return void
	 */
	public static function kur() {
		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			WP_CLI::add_command( 'qrms-demo doldur', array( __CLASS__, 'cli_doldur' ) );
			WP_CLI::add_command( 'qrms-demo temizle', array( __CLASS__, 'cli_temizle' ) );
		}

		if ( ! QRMS_DK_Onyuz::acik() ) {
			return;
		}

		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_post_' . self::SAYFA, array( __CLASS__, 'gonder' ) );
		add_action( self::CRON, array( __CLASS__, 'kaydir' ) );
		foreach ( self::TEMIZLIK_KANCALARI as $kanca ) {
			add_action( $kanca, array( __CLASS__, 'kaydir' ), 0 );
		}
		add_filter( 'qrms_analitik_saklama_gun_tip', array( __CLASS__, 'saklama' ) );
		add_action( 'wp_ajax_qrms_sp_liste', array( __CLASS__, 'servis_listesi' ), 0 );
	}

	/**
	 * Ana eklenti bu üç olayı 14 gün tutar; 30 günlük örnek yarıya inerdi.
	 *
	 * @param array $harita Tip => gün.
	 * @return array
	 */
	public static function saklama( $harita ) {
		foreach ( array( 'cart_add', 'cart_remove', 'splash_view' ) as $tip ) {
			$harita[ $tip ] = 31;
		}

		return $harita;
	}

	/* ------------------------------------------------------------------
	 * WP-CLI ve yönetici sayfası
	 * ---------------------------------------------------------------- */

	/**
	 * Örnek veriyi ekler.
	 *
	 * @return void
	 */
	public static function cli_doldur() {
		$s = self::doldur();
		is_wp_error( $s ) ? WP_CLI::error( $s->get_error_message() ) : WP_CLI::success( $s );
	}

	/**
	 * Yalnız örnek veriyi siler.
	 *
	 * @return void
	 */
	public static function cli_temizle() {
		$s = self::temizle();
		is_wp_error( $s ) ? WP_CLI::error( $s->get_error_message() ) : WP_CLI::success( $s );
	}

	/**
	 * @return void
	 */
	public static function menu() {
		if ( QRMS_DK_Onyuz::yonetici_mi() ) {
			add_management_page( 'Demo verisi', 'Demo verisi', 'manage_options', self::SAYFA, array( __CLASS__, 'sayfa' ) );
		}
	}

	/**
	 * @return void
	 */
	public static function sayfa() {
		if ( ! QRMS_DK_Onyuz::yonetici_mi() ) {
			return;
		}

		$mesaj = get_transient( self::SAYFA . '_' . get_current_user_id() );
		delete_transient( self::SAYFA . '_' . get_current_user_id() );
		?>
		<div class="wrap">
			<h1>Demo verisi</h1>
			<?php if ( $mesaj ) : ?>
				<div class="notice notice-info"><p><?php echo esc_html( $mesaj ); ?></p></div>
			<?php endif; ?>
			<p><?php echo get_option( self::KAYIT ) ? 'Örnek veri yüklü.' : 'Örnek veri yüklü değil.'; ?> Temizle yalnız bu aracın eklediği kayıtları siler.</p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="<?php echo esc_attr( self::SAYFA ); ?>">
				<?php wp_nonce_field( self::SAYFA ); ?>
				<button class="button button-primary" name="islem" value="doldur">Doldur</button>
				<button class="button" name="islem" value="temizle">Temizle</button>
			</form>
		</div>
		<?php
	}

	/**
	 * @return void
	 */
	public static function gonder() {
		if ( ! QRMS_DK_Onyuz::yonetici_mi() ) {
			wp_die( 'Yetkiniz yok.', '', array( 'response' => 403 ) );
		}
		check_admin_referer( self::SAYFA );

		$sonuc = isset( $_POST['islem'] ) && 'temizle' === $_POST['islem'] ? self::temizle() : self::doldur();
		set_transient( self::SAYFA . '_' . get_current_user_id(), is_wp_error( $sonuc ) ? $sonuc->get_error_message() : $sonuc, 60 );

		wp_safe_redirect( admin_url( 'tools.php?page=' . self::SAYFA ) );
		exit;
	}

	/* ------------------------------------------------------------------
	 * Doldur
	 * ---------------------------------------------------------------- */

	/** @var array Anahtar => [tür, kimlik]. */
	private static $kayit = array();

	/**
	 * Anahtar daha önce eklenmediyse üretir ve işaretler.
	 *
	 * @param string   $anahtar Tekil anahtar.
	 * @param string   $tur     'post' | 'ek' | 'terim:<tax>' | tablo son eki.
	 * @param callable $uret    Kimlik döndürür; 0 / WP_Error → işaretlenmez.
	 * @return int
	 */
	private static function ekle( $anahtar, $tur, $uret ) {
		if ( isset( self::$kayit[ $anahtar ] ) ) {
			return self::$kayit[ $anahtar ][1];
		}

		$id = call_user_func( $uret );
		if ( is_wp_error( $id ) || ! $id ) {
			return 0;
		}

		self::$kayit[ $anahtar ] = array( $tur, (int) $id );
		update_option( self::KAYIT, self::$kayit, false );

		return (int) $id;
	}

	/**
	 * Tabloya satır ekleyip işaretler.
	 *
	 * @param string $anahtar Tekil anahtar.
	 * @param string $tablo   Tablo son eki.
	 * @param array  $satir   Sütunlar.
	 * @return int
	 */
	private static function satir( $anahtar, $tablo, array $satir ) {
		return self::ekle(
			$anahtar,
			$tablo,
			function () use ( $tablo, $satir ) {
				global $wpdb;
				return $wpdb->insert( $wpdb->prefix . $tablo, $satir ) ? $wpdb->insert_id : 0;
			}
		);
	}

	/**
	 * Site saatiyle `$gun` gün önceki bir an (gelecek asla).
	 *
	 * @param int $gun Kaç gün önce.
	 * @return string
	 */
	private static function an( $gun ) {
		$simdi = current_time( 'timestamp' ); // phpcs:ignore WordPress.DateTime.CurrentTimeTimestamp
		$gece  = strtotime( gmdate( 'Y-m-d 00:00:00', $simdi - $gun * DAY_IN_SECONDS ) . ' UTC' );
		$t     = $gun ? $gece + mt_rand( 11 * HOUR_IN_SECONDS, 23 * HOUR_IN_SECONDS ) : mt_rand( $gece, $simdi );

		return gmdate( 'Y-m-d H:i:s', $t );
	}

	/**
	 * @return string|WP_Error
	 */
	public static function doldur() {
		global $wpdb;

		if ( ! QRMS_DK_Onyuz::acik() ) {
			return new WP_Error( 'kapali', 'QRMS_DK_DEMO_SITE kapalı; örnek veri eklenmez.' );
		}

		$eksik = array();
		foreach ( array_merge( array_keys( self::TARIHLI ), array( 'qrm_tables', 'qrm_custom_forms', 'rma_price_campaigns', 'rma_analytics' ) ) as $t ) {
			if ( ! $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $wpdb->prefix . $t ) ) ) ) {
				$eksik[] = $wpdb->prefix . $t;
			}
		}
		if ( $eksik || ! post_type_exists( 'rma_menu_item' ) || ! class_exists( 'QMO_Masalar' ) ) {
			return new WP_Error( 'eksik', 'QR Menu Suite hazır değil. Tüm modülleri açıp paneli bir kez yönetici olarak gezin. Eksik: ' . implode( ', ', $eksik ) );
		}

		wp_raise_memory_limit( 'admin' );
		mt_srand( 1453 ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- tekrarlanabilir örnek.
		self::$kayit = (array) get_option( self::KAYIT, array() );
		add_option( self::CIPA, current_time( 'Y-m-d' ), '', false );

		$urunler = self::menu_verisi();
		$masalar = self::masa_verisi();
		self::yorum_verisi( $masalar );
		self::diger_veriler();
		self::galeri_verisi();
		self::analiz_verisi( $urunler, $masalar );
		mt_srand(); // phpcs:ignore WordPress.WP.AlternativeFunctions

		if ( ! wp_next_scheduled( self::CRON ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::CRON );
		}
		self::onbellek_temizle();

		return sprintf( 'Örnek veri hazır: %d işaretli kayıt ve analiz olayları.', count( self::$kayit ) );
	}

	/**
	 * JPEG ek dosyası üretir (düz renk; telifsiz).
	 *
	 * @param string $ad  Başlık.
	 * @param array  $rgb Renk.
	 * @return int
	 */
	private static function gorsel( $ad, array $rgb ) {
		return self::ekle(
			"ek:$ad",
			'ek',
			function () use ( $ad, $rgb ) {
				if ( ! function_exists( 'imagecreatetruecolor' ) ) {
					return 0;
				}
				$r = imagecreatetruecolor( 1200, 800 );
				imagefill( $r, 0, 0, imagecolorallocate( $r, $rgb[0], $rgb[1], $rgb[2] ) );
				imagefilledellipse( $r, 600, 400, 520, 520, imagecolorallocate( $r, 245, 240, 232 ) );
				imagefilledellipse( $r, 600, 400, 340, 340, imagecolorallocate( $r, (int) ( $rgb[0] * .8 ), (int) ( $rgb[1] * .8 ), (int) ( $rgb[2] * .8 ) ) );
				ob_start();
				imagejpeg( $r, null, 82 );
				$y = wp_upload_bits( 'demo-' . sanitize_title( $ad ) . '.jpg', null, ob_get_clean() );
				if ( ! empty( $y['error'] ) ) {
					return 0;
				}
				$id = wp_insert_attachment( array( 'post_title' => "Demo $ad", 'post_mime_type' => 'image/jpeg', 'post_status' => 'inherit' ), $y['file'] );
				require_once ABSPATH . 'wp-admin/includes/image.php';
				wp_update_attachment_metadata( $id, wp_generate_attachment_metadata( $id, $y['file'] ) );
				return $id;
			}
		);
	}

	/**
	 * 5 kategori, 25 ürün.
	 *
	 * @return array[] Ürünler: id, ad, kategori, fiyat.
	 */
	private static function menu_verisi() {
		$menu = array(
			'Çorbalar'     => array( array( 180, 130, 60 ), array( 'Güneşli Mercimek' => 110, 'Köy Tarhanası' => 115, 'Yayla Bulutu' => 105, 'Fırın Domates' => 120, 'Mantar Kreması' => 135 ) ),
			'Ana Yemekler' => array( array( 160, 60, 40 ), array( 'Kayalık Kebabı' => 390, 'Zeytinli Tavuk Sote' => 310, 'Bahçe Güveci' => 280, 'Kekikli Köfte' => 340, 'Deniz Esintisi Levrek' => 450 ) ),
			'Pizzalar'     => array( array( 190, 100, 30 ), array( 'Dört Peynirli' => 320, 'Sucuklu Ocak' => 330, 'Sebze Bahçesi' => 290, 'Mantarlı Trüf' => 360, 'Margherita Ada' => 270 ) ),
			'Tatlılar'     => array( array( 120, 70, 110 ), array( 'Fıstıklı Sarma' => 210, 'Sakızlı Muhallebi' => 140, 'Sıcak Çikolata Keki' => 190, 'Ayva Tatlısı' => 160, 'Limonlu Tart' => 170 ) ),
			'İçecekler'    => array( array( 50, 110, 140 ), array( 'Ev Limonatası' => 90, 'Nar Şerbeti' => 95, 'Soğuk Demleme Kahve' => 130, 'Adaçayı' => 70, 'Köpüklü Ayran' => 60 ) ),
		);
		$alerjen = get_terms( array( 'taxonomy' => 'rma_allergen', 'hide_empty' => false, 'fields' => 'ids' ) );
		$alerjen = is_wp_error( $alerjen ) ? array() : array_values( $alerjen );
		$yazar   = get_current_user_id();
		if ( ! $yazar ) {
			$adminler = get_users( array( 'role' => 'administrator', 'number' => 1, 'fields' => 'ID' ) );
			$yazar    = $adminler ? (int) $adminler[0] : 0;
		}

		$urunler = array();
		$n       = 0;
		foreach ( $menu as $kategori => $grup ) {
			// Aynı adlı kategori zaten varsa kullanılır ama işaretlenmez.
			$var  = term_exists( $kategori, 'rma_category' );
			$term = $var ? (int) $var['term_id'] : self::ekle(
				"kat:$kategori",
				'terim:rma_category',
				function () use ( $kategori ) {
					$t = wp_insert_term( $kategori, 'rma_category' );
					return is_wp_error( $t ) ? $t : $t['term_id'];
				}
			);
			$gorsel = self::gorsel( $kategori, $grup[0] );

			foreach ( $grup[1] as $ad => $fiyat ) {
				$i  = $n++;
				$id = self::ekle(
					"urun:$ad",
					'post',
					function () use ( $ad, $fiyat, $term, $gorsel, $alerjen, $i, $kategori, $yazar ) {
						$id = wp_insert_post(
							array(
								'post_type'    => 'rma_menu_item',
								'post_title'   => $ad,
								'post_content' => 'Demo ürünü: günlük hazırlanır.',
								'post_status'  => 'publish',
								'post_author'  => $yazar,
								'menu_order'   => $i,
							),
							true
						);
						if ( is_wp_error( $id ) ) {
							return $id;
						}
						update_post_meta( $id, 'rma_price', (string) $fiyat );
						if ( $term ) {
							wp_set_object_terms( $id, array( $term ), 'rma_category' );
						}
						if ( $alerjen && 'İçecekler' !== $kategori ) {
							wp_set_object_terms( $id, array( $alerjen[ $i % count( $alerjen ) ] ), 'rma_allergen' );
						}
						if ( $gorsel ) {
							set_post_thumbnail( $id, $gorsel );
						}
						if ( 0 === $i % 3 ) {
							update_post_meta( $id, '_rma_porsiyonlar', array( array( 'ad' => 'Tam', 'fark' => 0 ), array( 'ad' => 'Büyük', 'fark' => 60 ) ) );
						}
						if ( 1 === $i % 4 ) {
							update_post_meta( $id, '_rma_ekstra_manuel', array( array( 'ad' => 'Ekstra sos', 'fiyat' => 25 ), array( 'ad' => 'Ekstra peynir', 'fiyat' => 45 ) ) );
						}
						return $id;
					}
				);
				if ( $id ) {
					$urunler[] = array( 'id' => $id, 'ad' => $ad, 'kategori' => $kategori, 'fiyat' => $fiyat );
				}
			}
		}

		return $urunler;
	}

	/**
	 * 10 masa. Aynı adlı masa varsa dokunulmaz.
	 *
	 * @return string[] Slug'lar.
	 */
	private static function masa_verisi() {
		global $wpdb;

		$slugs = array();
		for ( $i = 1; $i <= 10; $i++ ) {
			self::ekle(
				"masa:$i",
				'qrm_tables',
				function () use ( $i, $wpdb ) {
					if ( true !== QMO_Masalar::ekle( "Masa $i" ) ) {
						return 0;
					}
					return $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$wpdb->prefix}qrm_tables WHERE table_slug = %s", "masa-$i" ) );
				}
			);
			$slugs[] = "masa-$i";
		}

		return $slugs;
	}

	/**
	 * 20 yorum (14 onaylı, 6 bekleyen).
	 *
	 * @param string[] $masalar Slug'lar.
	 * @return void
	 */
	private static function yorum_verisi( array $masalar ) {
		$metinler = array( 'Servis hızlıydı, lezzet yerindeydi.', 'Tatlılar çok başarılı.', 'Porsiyonlar doyurucu.', 'Bahçe bölümü keyifli.', 'Kahve biraz daha sıcak olabilirdi.', 'Güler yüzlü ekip.', 'Fiyatlar makul.', 'Pizza hamuru güzeldi.', 'Akşam biraz kalabalıktı.', 'Tekrar geleceğiz.' );
		$adlar    = array( 'Deniz', 'Ekin', 'Umut', 'Derya', 'Özgür', 'Yağmur', 'Güneş', 'Bulut', 'Çınar', 'Irmak' );

		for ( $i = 0; $i < 20; $i++ ) {
			$gun = (int) floor( $i * 29 / 19 );
			$an  = self::an( $gun );
			self::satir(
				"yorum:$i",
				'qrm_reviews',
				array(
					'customer_name'     => $adlar[ $i % 10 ] . ' ' . chr( 65 + $i ) . '. (demo)',
					'customer_phone'    => sprintf( '0500 000 00 %02d', $i ),
					'table_no'          => 'Masa ' . ( $i % count( $masalar ) + 1 ),
					'rating'            => array( 5, 4, 5, 3, 4 )[ $i % 5 ],
					'comment'           => $metinler[ $i % 10 ],
					'status'            => $i % 10 < 7 ? 1 : 0,
					'consent_marketing' => 0,
					'created_at'        => $an,
				)
			);
		}
	}

	/**
	 * Kampanya, form, ödül kodları, sohbetler.
	 *
	 * @return void
	 */
	private static function diger_veriler() {
		global $wpdb;

		// Pasif bırakılır: etkin kampanya demo menüsünün fiyatlarını değiştirirdi.
		self::ekle(
			'kampanya',
			'rma_price_campaigns',
			function () {
				return class_exists( 'RMA_Kampanya_DB' )
					? RMA_Kampanya_DB::kaydet( 0, RMA_Kampanya_DB::ayarlari_temizle( array( 'title' => 'Demo: Hafta İçi İndirimi', 'direction' => 'decrease', 'amount' => '10' ) ) )
					: 0;
			}
		);

		$form = self::ekle(
			'form',
			'qrm_custom_forms',
			function () {
				$id = qrm_cf_save_form( array( 'title' => 'Demo İletişim', 'status' => 'active' ) );
				if ( is_wp_error( $id ) || ! $id ) {
					return 0;
				}
				qrm_cf_replace_fields(
					$id,
					array(
						array( 'field_key' => 'ad', 'label' => 'Ad', 'field_type' => 'text', 'is_required' => 1 ),
						array( 'field_key' => 'eposta', 'label' => 'E-posta', 'field_type' => 'email', 'is_required' => 0 ),
						array( 'field_key' => 'mesaj', 'label' => 'Mesaj', 'field_type' => 'textarea', 'is_required' => 0 ),
					)
				);
				return $id;
			}
		);
		foreach ( array( 'Hafta sonu için masa ayırtabilir miyim?', 'Glutensiz seçenek var mı?', 'Doğum günü pastası getirebilir miyiz?', 'Otopark bilgisi rica ederim.' ) as $i => $mesaj ) {
			if ( $form ) {
				self::satir(
					"gonderim:$i",
					'qrm_custom_form_submissions',
					array(
						'form_id'    => $form,
						'data'       => wp_json_encode( array( 'ad' => 'Demo Konuk ' . ( $i + 1 ), 'eposta' => 'konuk' . ( $i + 1 ) . '@example.com', 'mesaj' => $mesaj ) ),
						'status'     => $i ? 'read' : 'new',
						'created_at' => self::an( $i * 5 ),
					)
				);
			}
		}

		foreach ( array( 'DEMO-7K2P', 'DEMO-9QXM', 'DEMO-4HNC' ) as $i => $kod ) {
			$an = self::an( $i * 4 );
			self::satir(
				"odul:$kod",
				'qrm_reward_codes',
				array(
					'created_at'     => $an,
					'email'          => "odul$i@example.com",
					'code'           => $kod,
					'template_id'    => 'demo',
					'discount_label' => '%10 indirim',
					'status'         => 'active',
					'expires_at'     => gmdate( 'Y-m-d H:i:s', strtotime( $an . ' UTC' ) + 60 * DAY_IN_SECONDS ),
				)
			);
		}

		$sohbet = array(
			'Vejetaryen ne önerirsiniz?'  => 'Sebze Bahçesi pizza ve Bahçe Güveci iyi seçenekler.',
			'Tatlılarda fındık var mı?'   => 'Fıstıklı Sarma kuruyemiş içerir; Limonlu Tart içermez.',
			'Acısız bir çorba var mı?'    => 'Yayla Bulutu ve Mantar Kreması acısızdır.',
			'Çocuk için ne uygun?'        => 'Margherita Ada ve Köpüklü Ayran sevilir.',
			'Kahve çeşitleri neler?'      => 'Soğuk Demleme Kahve menümüzde.',
		);
		$i = 0;
		foreach ( $sohbet as $soru => $cevap ) {
			self::satir(
				"sohbet:$i",
				'qmo_chatbot_mesajlar',
				array(
					'oturum_id'  => self::ONEK . $i,
					'masa_no'    => 'masa-' . ( $i + 1 ),
					'soru'       => $soru,
					'cevap'      => $cevap,
					'created_at' => self::an( $i * 6 ),
				)
			);
			++$i;
		}
		foreach ( array( 'Canlı müzik hangi gün?', 'Evcil hayvan kabul ediyor musunuz?' ) as $i => $soru ) {
			$norm = mb_strtolower( $soru );
			// soru_norm tekildir: aynı soru zaten varsa ekleme.
			if ( ! $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$wpdb->prefix}qmo_chatbot_bilinmeyen WHERE soru_norm = %s", $norm ) ) ) {
				$an = self::an( $i * 3 + 1 );
				self::satir( "bilinmeyen:$i", 'qmo_chatbot_bilinmeyen', array( 'soru' => $soru, 'soru_norm' => $norm, 'tekrar' => 3 - $i, 'resolved' => 0, 'first_seen' => $an, 'last_seen' => $an ) );
			}
		}
	}

	/**
	 * 2 bölüm, 6 görsel.
	 *
	 * @return void
	 */
	private static function galeri_verisi() {
		$n = 0;
		foreach ( array( 'Demo Salon' => array( array( 90, 70, 50 ), array( 70, 90, 80 ), array( 120, 90, 60 ) ), 'Demo Mutfak' => array( array( 150, 80, 50 ), array( 60, 80, 110 ), array( 100, 120, 70 ) ) ) as $bolum => $renkler ) {
			$sira  = $n ? 1 : 0;
			$b_id  = self::ekle(
				"bolum:$bolum",
				'post',
				function () use ( $bolum, $sira ) {
					return wp_insert_post( array( 'post_type' => 'qrmgm_section', 'post_title' => $bolum, 'post_status' => 'publish', 'menu_order' => $sira ), true );
				}
			);
			foreach ( $renkler as $i => $rgb ) {
				$ek = self::gorsel( "$bolum " . ( $i + 1 ), $rgb );
				if ( $ek && $b_id ) {
					self::ekle(
						"resim:$bolum:$i",
						'post',
						function () use ( $bolum, $i, $b_id, $ek ) {
							$id = wp_insert_post( array( 'post_type' => 'qrmgm_image', 'post_title' => "$bolum " . ( $i + 1 ), 'post_status' => 'publish', 'post_parent' => $b_id, 'menu_order' => $i ), true );
							if ( ! is_wp_error( $id ) ) {
								update_post_meta( $id, '_qrmgm_attachment_id', $ek );
							}
							return $id;
						}
					);
				}
				++$n;
			}
		}
	}

	/**
	 * Son 30 günün analiz ve sepet olayları. Bir kez üretilir.
	 *
	 * @param array[]  $urunler Ürünler.
	 * @param string[] $masalar Slug'lar.
	 * @return void
	 */
	private static function analiz_verisi( array $urunler, array $masalar ) {
		global $wpdb;

		$tablo = $wpdb->prefix . 'rma_analytics';
		if ( ! $urunler || $wpdb->get_var( $wpdb->prepare( "SELECT 1 FROM {$tablo} WHERE session_id LIKE %s LIMIT 1", self::ONEK . '%' ) ) ) {
			return;
		}

		$sutun  = array( 'event_type', 'item_id', 'item_name', 'category_name', 'qty', 'price', 'unit_price', 'masa_no', 'order_id', 'session_id', 'created_at' );
		$satirlar = array();
		$oturum = 0;

		for ( $gun = 29; $gun >= 0; $gun-- ) {
			$ziyaret = mt_rand( 10, 22 );
			for ( $z = 0; $z < $ziyaret; $z++ ) {
				$sid  = self::ONEK . ( ++$oturum );
				$masa = $masalar[ mt_rand( 0, count( $masalar ) - 1 ) ];
				$an   = self::an( $gun );
				$ekle = function ( $tip, array $ek = array() ) use ( &$satirlar, $sid, $masa, $an, $sutun ) {
					$satirlar[] = array_merge(
						array_fill_keys( $sutun, null ),
						array( 'event_type' => $tip, 'item_id' => 0, 'item_name' => '', 'category_name' => '', 'qty' => 1, 'price' => 0, 'masa_no' => $masa, 'session_id' => $sid, 'created_at' => $an ),
						$ek
					);
				};
				$urun = function ( array $u ) {
					return array( 'item_id' => $u['id'], 'item_name' => $u['ad'], 'category_name' => $u['kategori'], 'price' => $u['fiyat'] );
				};

				$ekle( 'splash_view' );
				$ekle( 'menu_view' );
				$sepet = array();
				foreach ( range( 1, mt_rand( 1, 4 ) ) as $_ ) {
					// Baştaki ürünler daha popüler olsun.
					$u = $urunler[ min( mt_rand( 0, count( $urunler ) - 1 ), mt_rand( 0, count( $urunler ) - 1 ) ) ];
					$ekle( 'product_click', $urun( $u ) );
					$ekle( 'item_detail_open', $urun( $u ) );
					if ( mt_rand( 1, 100 ) <= 40 ) {
						$ekle( 'cart_add', $urun( $u ) );
						$sepet[] = $u;
					}
				}
				if ( $sepet && mt_rand( 1, 100 ) <= 20 ) {
					$ekle( 'cart_remove', $urun( array_pop( $sepet ) ) );
				}
				if ( $sepet && mt_rand( 1, 100 ) <= 60 ) {
					$siparis = sprintf( '%s%06d', self::ONEK, $oturum );
					foreach ( $sepet as $u ) {
						$ekle( 'order_sent', $urun( $u ) + array( 'qty' => mt_rand( 1, 2 ), 'unit_price' => $u['fiyat'], 'order_id' => $siparis ) );
					}
				}
				foreach ( array( 'waiter_call' => 18, 'bill_request' => 14, 'chatbot_message' => 15, 'gallery_view' => 12, 'review_submit' => 5, 'form_submit' => 2 ) as $tip => $yuzde ) {
					if ( mt_rand( 1, 100 ) <= $yuzde ) {
						$ekle( $tip );
					}
				}
				if ( mt_rand( 1, 100 ) <= 16 ) {
					$ekle( 'lang_switch', array( 'item_name' => array( 'en', 'de', 'ar', 'ru' )[ mt_rand( 0, 3 ) ] ) );
				}
				if ( mt_rand( 1, 100 ) <= 40 ) {
					$ekle( 'splash_action', array( 'item_name' => array( 'menu', 'atla', 'wifi' )[ mt_rand( 0, 2 ) ] ) );
				}
				if ( mt_rand( 1, 100 ) <= 12 ) {
					$ekle( 'menu_search_hit', array( 'item_name' => array( 'pizza', 'kahve', 'çorba', 'tatlı' )[ mt_rand( 0, 3 ) ] ) );
				}
				if ( mt_rand( 1, 100 ) <= 5 ) {
					$ekle( 'menu_search_miss', array( 'item_name' => array( 'sushi', 'künefe', 'smoothie' )[ mt_rand( 0, 2 ) ] ) );
				}
			}
		}

		foreach ( array_chunk( $satirlar, 500 ) as $parca ) {
			$degerler = array();
			foreach ( $parca as $s ) {
				$h = array();
				foreach ( $sutun as $k ) {
					$h[] = null === $s[ $k ] ? 'NULL' : $wpdb->prepare( '%s', $s[ $k ] );
				}
				$degerler[] = '(' . implode( ',', $h ) . ')';
			}
			// phpcs:ignore WordPress.DB.PreparedSQL -- sütunlar sabit, her değer prepare'den geçti.
			$wpdb->query( "INSERT INTO {$tablo} (" . implode( ',', $sutun ) . ') VALUES ' . implode( ',', $degerler ) );
		}
	}

	/* ------------------------------------------------------------------
	 * Temizle / kaydır
	 * ---------------------------------------------------------------- */

	/**
	 * @return string|WP_Error
	 */
	public static function temizle() {
		global $wpdb;

		if ( ! QRMS_DK_Onyuz::acik() ) {
			return new WP_Error( 'kapali', 'QRMS_DK_DEMO_SITE kapalı; hiçbir şey silinmedi.' );
		}

		$kayit = (array) get_option( self::KAYIT, array() );

		foreach ( array_reverse( $kayit ) as $k ) {
			list( $tur, $id ) = $k;
			if ( 'post' === $tur ) {
				wp_delete_post( $id, true );
			} elseif ( 'ek' === $tur ) {
				wp_delete_attachment( $id, true );
			} elseif ( 0 === strpos( $tur, 'terim:' ) ) {
				wp_delete_term( $id, substr( $tur, 6 ) );
			} else {
				if ( 'qrm_custom_forms' === $tur ) {
					$wpdb->delete( $wpdb->prefix . 'qrm_custom_form_fields', array( 'form_id' => $id ), array( '%d' ) );
				}
				if ( 'rma_price_campaigns' === $tur && class_exists( 'RMA_Kampanya_DB' ) && method_exists( 'RMA_Kampanya_DB', 'sil' ) ) {
					RMA_Kampanya_DB::sil( $id );
					continue;
				}
				$wpdb->delete( $wpdb->prefix . $tur, array( 'id' => $id ), array( '%d' ) );
			}
		}

		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->prefix}rma_analytics WHERE session_id LIKE %s", self::ONEK . '%' ) );
		delete_option( self::KAYIT );
		delete_option( self::CIPA );
		wp_clear_scheduled_hook( self::CRON );
		self::onbellek_temizle();

		return sprintf( 'Örnek veri silindi (%d işaretli kayıt).', count( $kayit ) );
	}

	/**
	 * İşaretli kayıtların tarihini, son kaydırmadan beri geçen gün kadar ileri alır.
	 *
	 * @return void
	 */
	public static function kaydir() {
		global $wpdb;

		$cipa  = get_option( self::CIPA );
		$bugun = current_time( 'Y-m-d' );
		$gun   = $cipa ? (int) round( ( strtotime( "$bugun UTC" ) - strtotime( "$cipa UTC" ) ) / DAY_IN_SECONDS ) : 0;

		// Çıpayı yalnız bir süreç ilerletebilir; iki cron aynı anda çift kaydırmasın.
		if ( $gun < 1 || ! $wpdb->update( $wpdb->options, array( 'option_value' => $bugun ), array( 'option_name' => self::CIPA, 'option_value' => $cipa ) ) ) {
			return;
		}
		wp_cache_delete( self::CIPA, 'options' );
		wp_cache_delete( 'alloptions', 'options' );

		$kimlikler = array();
		foreach ( (array) get_option( self::KAYIT, array() ) as $k ) {
			if ( isset( self::TARIHLI[ $k[0] ] ) ) {
				$kimlikler[ $k[0] ][] = (int) $k[1];
			}
		}

		foreach ( $kimlikler as $tablo => $idler ) {
			$set = array();
			foreach ( self::TARIHLI[ $tablo ] as $s ) {
				$set[] = "`$s` = DATE_ADD(`$s`, INTERVAL $gun DAY)";
			}
			// phpcs:ignore WordPress.DB.PreparedSQL -- adlar sabit, değerler int.
			$wpdb->query( "UPDATE {$wpdb->prefix}$tablo SET " . implode( ', ', $set ) . ' WHERE id IN (' . implode( ',', $idler ) . ')' );
		}
		$wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->prefix}rma_analytics SET created_at = DATE_ADD(created_at, INTERVAL %d DAY) WHERE session_id LIKE %s", $gun, self::ONEK . '%' ) );

		self::onbellek_temizle();
	}

	/**
	 * Suite'in panel/menü transient'lerini ve sayfa önbelleğini boşaltır.
	 *
	 * @return void
	 */
	private static function onbellek_temizle() {
		global $wpdb;

		$adlar = $wpdb->get_col( "SELECT option_name FROM {$wpdb->options} WHERE option_name REGEXP '^_transient_(qrm|qmo|rma|qrms|qrmgm)_'" );
		foreach ( $adlar as $ad ) {
			delete_transient( substr( $ad, strlen( '_transient_' ) ) );
		}
		wp_cache_flush();
		do_action( 'litespeed_purge_all' );
	}

	/* ------------------------------------------------------------------
	 * Servis Paneli
	 * ---------------------------------------------------------------- */

	/**
	 * Demo hesabına sabit örnek kayıtlar; Firestore'a gidilmez, hiçbir şey yazılmaz.
	 *
	 * @return void
	 */
	public static function servis_listesi() {
		if ( ! QRMS_DK_Kilit::demo_mu( wp_get_current_user() ) ) {
			return;
		}
		check_ajax_referer( 'qrms_sp', 'nonce' );

		$simdi = time();
		$kayit = array();
		$ornek = array(
			array( 'siparis', 'bekliyor', 3, 2, array( 'Sucuklu Ocak' => 1, 'Ev Limonatası' => 2 ) ),
			array( 'garson', 'bekliyor', 5, 4, array() ),
			array( 'siparis', 'hazirlaniyor', 2, 11, array( 'Kekikli Köfte' => 2 ) ),
			array( 'hesap', 'bekliyor', 7, 1, array() ),
		);
		foreach ( $ornek as $i => $o ) {
			$kalemler = array();
			foreach ( $o[4] as $ad => $adet ) {
				$kalemler[] = array( 'ad' => $ad, 'adet' => $adet, 'not' => '', 'notTr' => '', 'fiyat' => null );
			}
			$ts      = $simdi - $o[3] * MINUTE_IN_SECONDS;
			$kayit[] = array(
				'id'       => self::ONEK . $i,
				'tip'      => $o[0],
				'durum'    => $o[1],
				'masa'     => 'masa-' . $o[2],
				'masaAd'   => 'Masa ' . $o[2],
				'kalemler' => $kalemler,
				'notDili'  => '',
				'personel' => '',
				'olusma'   => gmdate( 'Y-m-d\TH:i:s\Z', $ts ),
				'olusmaTs' => $ts,
				'bitisTs'  => 0,
			);
		}

		wp_send_json_success( array( 'kayitlar' => $kayit, 'kesildi' => false, 'sunucuSaat' => $simdi, 'pencere' => HOUR_IN_SECONDS ) );
	}
}
