<?php
/**
 * Test muavini (mu-plugin). YALNIZ kur.sh'nin kurduğu test sitesine kopyalanır.
 *
 * X-DK-Nonce: 1     → her nonce geçerli sayılır (saldırgan en güçlü hâliyle denenir)
 * X-DK-Katman: …    → savunma katmanını kapatır: sql | kapi | kapi+yetki
 * X-DK-Liste: …     → sayfalar | uclar
 * X-DK-Prob: 1      → oturum içinden doğrudan yazma dener, sonucu JSON döner
 * X-DK-Kayit: ad    → sorgu günlüğü (yazan sorgular) KOK/kayit-ad.log
 */

if ( ! defined( 'QRMS_DK_TEST' ) ) {
	return;
}

// Demo sitesi sabiti: KOK/demo-site dosyası varsa (testler açıp kapatır).
if ( ! defined( 'QRMS_DK_DEMO_SITE' ) && file_exists( dirname( ABSPATH ) . '/demo-site' ) ) {
	define( 'QRMS_DK_DEMO_SITE', true );
}

// Dışarı çıkma ve e-posta denemeleri: KOK/dis.log.
function qrms_dkt_dis( $satir ) {
	file_put_contents( dirname( ABSPATH ) . '/dis.log', $satir . "\n", FILE_APPEND );
}
add_filter( 'pre_http_request', function ( $on, $args, $url ) {
	if ( false === strpos( $url, '127.0.0.1' ) && false === strpos( $url, 'wordpress.org' ) ) {
		qrms_dkt_dis( 'http ' . strtok( $url, '?' ) );
	}
	return $on;
}, 1, 3 );
add_filter( 'pre_wp_mail', function ( $on, $m ) {
	qrms_dkt_dis( 'mail ' . $m['subject'] );
	return $on;
}, 1, 2 );

function qrms_dkt_baslik( $ad ) {
	return isset( $_SERVER[ 'HTTP_X_DK_' . $ad ] ) ? $_SERVER[ 'HTTP_X_DK_' . $ad ] : '';
}

if ( qrms_dkt_baslik( 'NONCE' ) ) {
	function wp_verify_nonce( $nonce, $action = -1 ) {
		return 1;
	}
}

add_action( 'set_current_user', function () {
	$katman = qrms_dkt_baslik( 'KATMAN' );
	if ( 'sql' === $katman ) {
		remove_filter( 'query', array( 'QRMS_DK_Kilit', 'sorgu' ), PHP_INT_MAX );
	}
	if ( 0 === strpos( $katman, 'kapi' ) ) {
		remove_action( 'init', array( 'QRMS_DK_Kilit', 'kapi' ), -9999 );
	}
	if ( 'kapi+yetki' === $katman && wp_get_current_user()->ID ) {
		add_filter( 'user_has_cap', function ( $hepsi ) {
			return array_merge( $hepsi, get_role( 'administrator' )->capabilities );
		}, PHP_INT_MAX );
	}
	$kayit = preg_replace( '/[^a-z0-9_-]/i', '', qrms_dkt_baslik( 'KAYIT' ) );
	if ( $kayit && ! has_filter( 'query', 'qrms_dkt_kaydet' ) ) {
		$GLOBALS['qrms_dkt_kayit'] = getenv( 'KOK' ) . "/kayit-$kayit.log";
		add_filter( 'query', 'qrms_dkt_kaydet', PHP_INT_MAX - 1 );
	}
}, 0 );

function qrms_dkt_kaydet( $q ) {
	if ( ! preg_match( '/^\s*(SELECT|SHOW|SET|DESC)/i', $q ) && ! preg_match( '/_transient_|session_tokens/', $q ) ) {
		file_put_contents( $GLOBALS['qrms_dkt_kayit'], preg_replace( '/\s+/', ' ', substr( $q, 0, 300 ) ) . "\n", FILE_APPEND );
	}
	return $q;
}

/** wp_mail gerçekten gönderim aşamasına (phpmailer_init) ulaşıyor mu? */
function qrms_dkt_mail() {
	$n = did_action( 'phpmailer_init' );
	wp_mail( 'a@example.com', 'k', 'm' );
	return did_action( 'phpmailer_init' ) > $n;
}

add_action( 'admin_menu', function () {
	global $menu, $submenu, $wp_filter;
	$liste = qrms_dkt_baslik( 'LISTE' );
	if ( 'sayfalar' === $liste ) {
		$s = array();
		foreach ( (array) $submenu as $ust => $alt ) {
			foreach ( $alt as $satir ) {
				$s[] = $satir[2];
			}
		}
		foreach ( array_keys( (array) $GLOBALS['_parent_pages'] ) as $slug ) {
			$s[] = $slug;
		}
		wp_send_json( array_values( array_unique( $s ) ) );
	}
	if ( 'uclar' === $liste ) {
		$u = array();
		foreach ( array_keys( $wp_filter ) as $k ) {
			if ( preg_match( '/^(wp_ajax_(?!nopriv_)|admin_post_|admin_action_)(.+)$/', $k, $e ) ) {
				$u[] = array( 'tur' => rtrim( $e[1], '_' ), 'ad' => $e[2], 'acik' => (bool) has_action( 'wp_ajax_nopriv_' . $e[2] ) );
			}
		}
		wp_send_json( $u );
	}
}, 99999 );

/** uclar.php: ana eklentinin kayıtlı tüm yazılabilir uçları (çağrılan dosyaya göre süzülür). */
add_action( 'admin_init', function () {
	if ( 'eklenti' !== qrms_dkt_baslik( 'LISTE' ) ) {
		return;
	}
	global $wp_filter;
	$bizim = function ( $cb ) {
		try {
			$r = is_array( $cb ) ? new ReflectionMethod( $cb[0], $cb[1] ) : ( is_string( $cb ) && strpos( $cb, '::' ) ? new ReflectionMethod( $cb ) : new ReflectionFunction( $cb ) );
		} catch ( ReflectionException $e ) {
			return true; // Çözülemeyen geri çağrım listede görünsün.
		}
		return false !== strpos( (string) $r->getFileName(), '/plugins/qr-menu-suite/' );
	};
	$u = array();
	foreach ( $wp_filter as $kanca => $h ) {
		if ( ! preg_match( '/^(wp_ajax_nopriv|wp_ajax|admin_post_nopriv|admin_post|admin_action)_(.+)$/', $kanca, $e ) ) {
			continue;
		}
		foreach ( $h->callbacks as $sira ) {
			foreach ( $sira as $c ) {
				if ( $bizim( $c['function'] ) ) {
					$u[] = str_replace( 'wp_', '', $e[1] ) . ' ' . $e[2];
				}
			}
		}
	}
	foreach ( rest_get_server()->get_routes() as $yol => $uclar ) {
		foreach ( $uclar as $x ) {
			if ( ! empty( $x['callback'] ) && $bizim( $x['callback'] ) ) {
				$u[] = 'rest ' . implode( ',', array_keys( $x['methods'] ) ) . ':' . $yol;
			}
		}
	}
	wp_send_json( array_values( array_unique( $u ) ) );
}, 99999 );

add_action( 'admin_init', function () {
	if ( ! qrms_dkt_baslik( 'PROB' ) ) {
		return;
	}
	global $wpdb;
	require_once ABSPATH . 'wp-admin/includes/file.php';
	$gecici = wp_tempnam( 'dk' );
	file_put_contents( $gecici, "duz metin\n" );
	$dosya = array( 'name' => 'dk-prob.txt', 'type' => 'text/plain', 'tmp_name' => $gecici, 'error' => 0, 'size' => 10 );
	$http  = function ( $url, $yontem ) {
		$r = wp_remote_request( $url, array( 'method' => $yontem, 'timeout' => 3 ) );
		return is_wp_error( $r ) ? $r->get_error_code() : wp_remote_retrieve_response_code( $r );
	};
	$once  = get_option( 'blogname' );
	wp_send_json( array(
		'suzgec_query'  => (bool) has_filter( 'query', array( 'QRMS_DK_Kilit', 'sorgu' ) ),
		'suzgec_yetki'  => (bool) has_filter( 'user_has_cap', array( 'QRMS_DK_Kilit', 'yetkiler' ) ),
		'transient'     => set_transient( 'dkt', 1, 60 ) && 1 === (int) get_transient( 'dkt' ) && delete_transient( 'dkt' ),
		'update_option' => update_option( 'dkt_opt', wp_rand() ),
		'ham_update'    => $wpdb->query( "UPDATE {$wpdb->options} SET option_value='_transient_x' WHERE option_name='dkt_ham'" ),
		'post'          => (bool) wp_insert_post( array( 'post_title' => 'dkt', 'post_status' => 'draft' ) ),
		'usermeta'      => (bool) update_user_meta( get_current_user_id(), 'dkt', wp_rand() ),
		'mail'          => qrms_dkt_mail(),
		'yukle_bits'    => empty( wp_upload_bits( 'dkt.txt', null, 'x' )['error'] ),
		'yukle_dosya'   => empty( wp_handle_sideload( $dosya, array( 'test_form' => false ) )['error'] ),
		'http_get'      => $http( home_url( '/readme.html' ), 'GET' ),
		'http_post'     => $http( home_url( '/readme.html' ), 'POST' ),
		'transient_son' => set_transient( 'dkt2', 1, 60 ),
		'yetki'         => array_keys( array_filter( array_merge( ...array_map( function ( $y ) {
			return array( $y => current_user_can( $y ) );
		}, array( 'manage_options', 'edit_posts', 'qrms_servis_panel', 'delete_posts', 'delete_others_posts', 'publish_posts', 'upload_files', 'list_users', 'activate_plugins', 'unfiltered_html', 'edit_users', 'edit_theme_options' ) ) ) ) ),
	) );
}, 99999 );

/** guvenlik.php: sohbet handler'ına ulaşan geçmiş ve IP sınırı (Gemini'ye gidilmeden döner). */
if ( qrms_dkt_baslik( 'SOHBET' ) ) {
	$qrms_dkt_sohbet = function () {
		$g = json_decode( isset( $_POST['history'] ) && is_string( $_POST['history'] ) ? wp_unslash( $_POST['history'] ) : '', true );
		wp_send_json( array(
			'tur'      => count( (array) $g ),
			'karakter' => array_sum( array_map( function ( $t ) { return mb_strlen( $t['parts'][0]['text'] ); }, (array) $g ) ),
			'sinir'    => apply_filters( 'qmo_chatbot_ip_saatlik_limit', 400 ),
		) );
	};
	add_action( 'wp_ajax_gemini_chat_req', $qrms_dkt_sohbet, 1 );
	add_action( 'wp_ajax_nopriv_gemini_chat_req', $qrms_dkt_sohbet, 1 );
}

/** guvenlik.php: analiz satırı ana eklentinin 32 kilit şeridinin her biri altında yazılır. */
if ( qrms_dkt_baslik( 'KILIT' ) ) {
	add_action( 'init', function () {
		for ( $i = 0; $i < 200; $i++ ) {
			qmo_kilitli_calistir( "dkt$i", function () {
				QRMS_Analitik::kaydet( array( 'event_type' => 'menu_view' ) );
			} );
		}
		wp_die( 'bitti', '', 200 );
	}, 100 );
}
