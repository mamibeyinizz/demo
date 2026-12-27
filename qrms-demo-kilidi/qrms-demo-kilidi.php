<?php
/**
 * Plugin Name:       QRMS Demo Kilidi
 * Description:       "QRMS Demo" rolündeki kullanıcı QR Menu Suite panelini gezer, hiçbir şeyi değiştiremez.
 * Version:           1.1.0
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            QR Menu Official
 * Text Domain:       qrms-demo-kilidi
 * License:           GPL-2.0-or-later
 *
 * @package QRMS_Demo_Kilidi
 */

defined( 'ABSPATH' ) || exit;

define( 'QRMS_DK_ROL', 'qrms_demo' );

require_once __DIR__ . '/includes/class-qrms-dk-istek.php';
require_once __DIR__ . '/includes/class-qrms-dk-sql.php';
require_once __DIR__ . '/includes/class-qrms-dk-arayuz.php';
require_once __DIR__ . '/includes/class-qrms-dk-kilit.php';

/**
 * Rolü yalnız `read` ile (yeniden) kurar. Panel yetkisi role yazılmaz: eklenti
 * kapanırsa demo hesabı sıradan bir abone olur.
 *
 * @return void
 */
function qrms_dk_etkinlestir() {
	remove_role( QRMS_DK_ROL );
	add_role( QRMS_DK_ROL, 'QRMS Demo', array( 'read' => true ) );
}
register_activation_hook( __FILE__, 'qrms_dk_etkinlestir' );

QRMS_DK_Kilit::kur();
