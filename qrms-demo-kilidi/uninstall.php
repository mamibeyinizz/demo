<?php
/**
 * Kaldırma: yalnız rol silinir, kullanıcı hesaplarına dokunulmaz.
 *
 * @package QRMS_Demo_Kilidi
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

remove_role( 'qrms_demo' );
