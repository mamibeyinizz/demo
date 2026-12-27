<?php
/** onyuz.php'nin parçası: örnek veri (doldur/temizle, 45 gün, panel sayfası, servis listesi). */

function sayilar() {
	global $DB;
	$q = array(
		'kategori'  => "SELECT COUNT(*) FROM wp_term_taxonomy WHERE taxonomy='rma_category'",
		'urun'      => "SELECT COUNT(*) FROM wp_posts WHERE post_type='rma_menu_item'",
		'masa'      => 'SELECT COUNT(*) FROM wp_qrm_tables',
		'onayli'    => 'SELECT COUNT(*) FROM wp_qrm_reviews WHERE status=1',
		'bekleyen'  => 'SELECT COUNT(*) FROM wp_qrm_reviews WHERE status=0',
		'kampanya'  => 'SELECT COUNT(*) FROM wp_rma_price_campaigns',
		'galeri'    => "SELECT COUNT(*) FROM wp_posts WHERE post_type='qrmgm_image'",
		'gonderim'  => 'SELECT COUNT(*) FROM wp_qrm_custom_form_submissions',
		'odul'      => 'SELECT COUNT(*) FROM wp_qrm_reward_codes',
		'sohbet'    => 'SELECT COUNT(*) FROM wp_qmo_chatbot_mesajlar',
		'analiz'    => 'SELECT COUNT(*) FROM wp_rma_analytics',
		'isaretsiz' => "SELECT COUNT(*) FROM wp_rma_analytics WHERE session_id IS NULL OR session_id NOT LIKE 'qrmsdk-%'",
	);
	foreach ( $q as $k => $sql ) { $q[ $k ] = (int) $DB->query( $sql )->fetch_row()[0]; }
	return $q;
}
function artis( $a, $b ) { foreach ( $b as $k => $v ) { $b[ $k ] = $v - $a[ $k ]; } return $b; }

demo_site( true );
// Taze site: önceki bölümlerin sahte Firebase'i ve izleri kalmasın.
wp_php( "delete_option( 'qmo_firebase_sa' );" );
transient_sil();

bolum( '8) Sabit kapalıyken örnek veri yok' );
demo_site( false );
$once = dokum();
$o = wp( 'qrms-demo doldur', $kod );
denetle( 0 !== $kod && false !== strpos( $o, 'QRMS_DK_DEMO_SITE' ) && ! fark( $once, dokum() ), 'doldur reddediliyor, DB farkı 0', $o );
denetle( false === strpos( tek( array( 'url' => "{$ADM}tools.php?page=qrms-dk-ornek" ), $yon )['govde'], 'name="islem"' ), 'kapalıyken "Demo verisi" sayfası yok' );
demo_site( true );

bolum( '9) doldur → doldur → temizle' );
wp( 'cron event run --due-now' );
$once    = dokum();
$dosya   = dosyalar();
$s0      = sayilar();
$o1      = wp( 'qrms-demo doldur', $k1 );
$s1      = sayilar();
$d1      = dokum();
$o2      = wp( 'qrms-demo doldur', $k2 );
$s2      = sayilar();
$ikinci  = fark( $d1, dokum() );
$a       = artis( $s0, $s1 );
denetle( 0 === $k1 && 0 === $k2, 'iki doldur da başarılı', "$o1 | $o2" );
echo '  eklenen: ' . json_encode( $a, JSON_UNESCAPED_UNICODE ) . "\n";
denetle( 25 === $a['urun'] && 20 === $a['onayli'] + $a['bekleyen'] && $a['onayli'] > 0 && $a['bekleyen'] > 0 && 1 === $a['kampanya'] && 6 === $a['galeri'] && 5 === $a['sohbet'] && $a['gonderim'] > 0 && $a['odul'] > 0 && $a['analiz'] > 2000, 'spec sayıları' );
denetle( 10 === $s1['masa'], '10 masa (var olan Masa 1-2 korunur, 8 eklenir)', (string) $s1['masa'] );
denetle( $s1 === $s2 && ! $ikinci, 'ikinci doldur hiçbir şey eklemiyor', kisalt( $ikinci ) );
$gercek = (int) $DB->query( "SELECT COUNT(*) FROM wp_qrm_reviews WHERE (customer_phone NOT LIKE '0500 000 00 %' AND customer_name LIKE '%(demo)')" )->fetch_row()[0];
$eposta = (int) $DB->query( "SELECT COUNT(*) FROM wp_qrm_reward_codes WHERE code LIKE 'DEMO-%' AND email NOT LIKE '%@example.com'" )->fetch_row()[0];
denetle( 0 === $gercek && 0 === $eposta, 'telefon 0500 000 00 XX, e-posta @example.com' );

// Paneller: yönetici ve demo hesabı örnek veriyi görüyor mu?
foreach ( array( 'yönetici' => $yon, 'demo' => $demo ) as $kim => $c ) {
	$r = tek( array( 'url' => "{$ADM}admin.php?page=qrm-dashboard" ), $c );
	if ( false === strpos( $r['govde'], '(demo)' ) ) { $r = tek( array( 'url' => "{$ADM}admin.php?page=qrms-yf-yorumlar" ), $c ); }
	echo "  yorum ekranı ($kim): HTTP {$r['kod']}, '(demo)' " . substr_count( $r['govde'], '(demo)' ) . " kez\n";
}
function analiz_ozeti( $adm, $cerez ) {
	$j = json_decode( tek( array( 'url' => "{$adm}admin-ajax.php", 'post' => form_cift( array( 'action' => 'qrms_analitik_genel', 'security' => 'x', 'donem' => '30' ) ), 'baslik' => array( 'X-DK-Nonce: 1' ) ), $cerez )['govde'], true );
	$sayi = 0;
	$v    = $j['data']['ozet'] ?? array();
	array_walk_recursive( $v, function ( $x ) use ( &$sayi ) { if ( is_numeric( $x ) && $x > 0 ) { ++$sayi; } } );
	return array( $sayi, $j['data']['ozet'] ?? null );
}
list( $n0, $ozet ) = analiz_ozeti( $ADM, $demo );
denetle( $n0 > 3, 'analiz özeti dolu (demo hesabı)', substr( json_encode( $ozet ), 0, 150 ) );

$o = wp( 'qrms-demo temizle', $k3 );
wp( 'cron event run --due-now' );
$f = fark( $once, dokum() );
denetle( 0 === $k3, 'temizle başarılı', $o );
denetle( sayilar() === $s0, 'sayılar ilk duruma döndü', json_encode( artis( $s0, sayilar() ) ) );
denetle( dosyalar() === $dosya, 'uploads ilk duruma döndü' );
echo '  temizle sonrası satır farkı: ' . count( $f ) . kisalt( $f, 40 ) . "\n";
// Ana eklentinin kendi sayaç/önbellek sürümü seçenekleri dışında fark olmamalı.
$kalan = preg_grep( '/^[-+] wp_options .*(_version|_surum|_ver"|_epoch|rewrite_rules|qrmgm_cache|_last_|_son_|_children|qrms_sp_rol|qmo_)/', $f, PREG_GREP_INVERT );
denetle( ! $kalan, 'sürüm/önbellek seçenekleri dışında fark yok', kisalt( $kalan, 20 ) );

bolum( '10) Saat 45 gün ileri' );
$fz = 'faketime -f +45d ';
exec( 'command -v faketime', $x, $yok );
if ( $yok ) {
	denetle( false, 'faketime yok: 45 gün testi ÇALIŞTIRILAMADI (apt install faketime)' );
} else {
	wp( 'qrms-demo doldur' );
	yedekle();
	$s1   = sayilar();
	// Yalnız işaretli olaylar kaydırılır; kurulumdaki işaretsiz satırlar yerinde kalır.
	$s1['analiz'] -= $s1['isaretsiz'];
	$port = (int) ( getenv( 'PORT' ) ?: 8099 ) + 500;
	denetle( ! @fsockopen( '127.0.0.1', $port ), "45 gün sunucusu için $port boş" );
	// exec: $! doğrudan sunucunun kimliği olsun (sonda kapatılabilsin).
	$pid  = (int) exec( 'cd ' . escapeshellarg( $W ) . " || exit; KOK=" . escapeshellarg( $KOK ) . " https_proxy=http://127.0.0.1:9 setsid nohup {$fz}php -d memory_limit=512M -d request_order=GP -S 127.0.0.1:$port -t . >" . escapeshellarg( "$KOK/web45.log" ) . ' 2>&1 & echo $!' );
	sleep( 2 );
	// Giriş, sitenin adresine yönlendirmeden yalnız çerez için yapılır.
	$r = tek( array( 'url' => "http://127.0.0.1:$port/wp-login.php", 'post' => array( array( 'log', 'yonetici' ), array( 'pwd', 'yonetici-parola' ), array( 'wp-submit', '1' ) ), 'baslik' => array( 'Cookie: wordpress_test_cookie=1' ) ), 'wordpress_test_cookie=WP%20Cookie%20check' );
	$c45 = cerezler( $r );
	list( $bos ) = analiz_ozeti( "http://127.0.0.1:$port/wp-admin/", $c45 );
	$kontrol = wp( 'eval ' . escapeshellarg( 'global $wpdb; echo (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->prefix}rma_analytics WHERE created_at >= %s", gmdate( "Y-m-d", current_time( "timestamp" ) - 29 * DAY_IN_SECONDS ) ) );' ), $k, $fz );
	denetle( '0' === trim( $kontrol ), 'kontrol: kaydırma olmadan son 30 gün boş', $kontrol );
	// Gerçek senaryo: ana eklentinin temizlik görevleri dahil vadesi gelen her cron.
	$o = wp( 'cron event run --due-now', $k, $fz );
	foreach ( array( 'qrms_analitik_temizlik', 'qmo_chatbot_gecmis_temizle', 'qrm_privacy_saklama_temizligi' ) as $kanca ) {
		wp( "cron event run $kanca", $k, $fz );
	}
	$s45 = sayilar();
	$s45['analiz'] -= $s45['isaretsiz'];
	$son = wp( 'eval ' . escapeshellarg( 'global $wpdb; echo (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->prefix}rma_analytics WHERE created_at >= %s", gmdate( "Y-m-d", current_time( "timestamp" ) - 29 * DAY_IN_SECONDS ) ) );' ), $k, $fz );
	denetle( (int) trim( $son ) === $s1['analiz'], 'kaydırma sonrası tüm olaylar son 30 günde', trim( $son ) . " / {$s1['analiz']}" );
	foreach ( array( 'analiz', 'onayli', 'bekleyen', 'gonderim', 'odul', 'sohbet' ) as $k ) {
		denetle( $s45[ $k ] === $s1[ $k ], "temizlik görevleri sonrası $k eksilmedi", "{$s45[$k]} / {$s1[$k]}" );
	}
	transient_sil();
	list( $n45, $ozet45 ) = analiz_ozeti( "http://127.0.0.1:$port/wp-admin/", $c45 );
	denetle( $n45 > 3, "analiz ekranı 45 gün sonra dolu (kaydırma öncesi dolu alan: $bos)", substr( json_encode( $ozet45 ), 0, 150 ) );
	exec( "kill -- -$pid" ); // faketime alt süreç açar: grubun tamamı.
	usleep( 500000 );
	denetle( ! @fsockopen( '127.0.0.1', $port ), '45 gün sunucusu kapatıldı' );
	wp( 'qrms-demo temizle' );
}

bolum( '11) "Demo verisi" sayfası' );
transient_sil();
// 45 gün ileri saatte çalışan WP eski oturumları "süresi dolmuş" sayıp atar.
$demo = giris( 'demo' )[0];
$yon  = giris( 'yonetici' )[0];
$sayfa = tek( array( 'url' => "{$ADM}tools.php?page=qrms-dk-ornek" ), $yon );
preg_match( '/name="_wpnonce" value="([a-f0-9]+)"/', $sayfa['govde'], $m );
denetle( 200 === $sayfa['kod'] && ! empty( $m[1] ), 'gerçek yönetici sayfayı görüyor', (string) $sayfa['kod'] );
$once = dokum();
$r = tek( array( 'url' => "{$ADM}admin-post.php", 'post' => form_cift( array( 'action' => 'qrms-dk-ornek', '_wpnonce' => 'yanlis', 'islem' => 'doldur' ) ) ), $yon );
denetle( 403 === $r['kod'] && ! fark( $once, dokum() ), 'yanlış nonce reddediliyor', (string) $r['kod'] );
$r = tek( array( 'url' => "{$ADM}tools.php?page=qrms-dk-ornek" ), $demo );
denetle( false === strpos( $r['govde'], 'name="islem"' ), 'demo hesabı sayfayı göremiyor', $r['kod'] . ' ' . $r['konum'] );
$r = tek( array( 'url' => "{$ADM}admin-post.php", 'post' => form_cift( array( 'action' => 'qrms-dk-ornek', '_wpnonce' => 'x', 'islem' => 'doldur' ) ), 'baslik' => array( 'X-DK-Nonce: 1' ) ), $demo );
denetle( 403 === $r['kod'] && ! fark( $once, dokum() ), 'demo hesabı nonce geçerli sayılsa da dolduramıyor', (string) $r['kod'] );
tek( array( 'url' => "{$ADM}admin-post.php", 'post' => form_cift( array( 'action' => 'qrms-dk-ornek', '_wpnonce' => $m[1] ?? '', 'islem' => 'doldur' ) ) ), $yon );
denetle( sayilar()['urun'] === $s0['urun'] + 25, 'sayfadan doldur çalışıyor' );

bolum( '12) Servis Paneli örneği' );
$once = dokum(); dis_sifirla();
$istek = array_merge( ajax_istek( array( 'action' => 'qrms_sp_liste', 'nonce' => 'x' ) ), array( 'baslik' => array( 'X-DK-Nonce: 1' ) ) );
$j = json_decode( tek( $istek, $demo )['govde'], true );
denetle( ! empty( $j['success'] ) && 4 === count( $j['data']['kayitlar'] ) && ! dis() && ! fark( $once, dokum() ), 'demo: 4 örnek kayıt, dış istek 0, DB farkı 0' );
$j = json_decode( tek( $istek, $yon )['govde'], true );
denetle( empty( $j['success'] ), 'yönetici gerçek handler yanıtını alıyor (Firebase yok)' );
$r = tek( array( 'url' => "{$ADM}admin.php?page=qrms-module-qr-servis-paneli" ), $demo );
$takili = false !== strpos( $r['govde'], 'Firebase' ) && false === strpos( $r['govde'], 'qrms-sp-panel.js' ) && false === strpos( $r['govde'], 'id="qrms-sp-liste"' );
echo "  BİLGİ: Servis Paneli sayfası Firebase'siz " . ( $takili ? 'yapılandırma uyarısında TAKILIYOR (örnek liste ekrana gelmez)' : 'uyarıda takılmıyor' ) . " — HTTP {$r['kod']}\n";
wp( 'qrms-demo temizle' );
