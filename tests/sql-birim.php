<?php
/** SQL ağının birim testi: WordPress gerekmez. php sql-birim.php */
if ( 'cli' !== PHP_SAPI ) { exit; }
define( 'ABSPATH', __DIR__ );
require __DIR__ . '/../qrms-demo-kilidi/includes/class-qrms-dk-sql.php';
$wpdb = (object) array( 'options' => 'wp_options', 'usermeta' => 'wp_usermeta' );

$gec = array(
	'SELECT * FROM wp_posts', " \n( SELECT 1 ) UNION ( SELECT 2 )", '/* iz */ SELECT 1', "SELECT REPLACE(a,'DELETE','x') FROM t",
	'WITH x AS (SELECT 1) SELECT * FROM x', 'WITH RECURSIVE x (n) AS (SELECT 1 UNION SELECT n+1 FROM x), y AS (SELECT 2) SELECT * FROM x,y FOR UPDATE',
	'SHOW TABLES', 'DESCRIBE wp_posts', 'EXPLAIN SELECT 1', 'SET NAMES utf8mb4', 'SET SESSION group_concat_max_len = 9999',
	"INSERT INTO `wp_options` (`option_name`, `option_value`, `autoload`) VALUES ('_transient_x', 'it\\'s; DELETE -- /* ', 'off') ON DUPLICATE KEY UPDATE `option_name` = VALUES(`option_name`), `option_value` = VALUES(`option_value`), `autoload` = VALUES(`autoload`)",
	"UPDATE `wp_options` SET `option_value` = 'a\\\\', `autoload` = 'off' WHERE `option_name` = '_site_transient_timeout_y'",
	"DELETE FROM `wp_options` WHERE `option_name` = '_transient_x'",
	"INSERT INTO `wp_usermeta` (`user_id`, `meta_key`, `meta_value`) VALUES (2, 'session_tokens', 'a:1:{}')",
	"UPDATE `wp_usermeta` SET `meta_value` = 'x' WHERE `user_id` = 2 AND `meta_key` = 'session_tokens'",
	'DELETE FROM wp_usermeta WHERE umeta_id IN( 41,42 )',
);
$red = array(
	'', 'DELETE FROM wp_posts', 'TRUNCATE wp_posts', 'DROP TABLE wp_posts', 'ALTER TABLE wp_posts ADD x int', 'CREATE TABLE x (a int)', 'COMMIT', 'CALL p()', 'DO SLEEP(1)', 'LOAD DATA INFILE "x" INTO TABLE t', 'RENAME TABLE a TO b', 'ANALYZE DELETE FROM wp_posts', '/*! DELETE FROM wp_posts */', '/*M! DELETE FROM wp_posts */', '/*!50000 SELECT 1 */',
	"SELECT * FROM wp_users INTO OUTFILE '/tmp/x'", "SELECT 1 /*!INTO DUMPFILE '/tmp/x'*/", "WITH x AS (SELECT 1) SELECT * FROM x INTO OUTFILE '/tmp/x'",
	'WITH x AS (SELECT 1) DELETE FROM wp_posts', 'WITH x AS (SELECT 1) UPDATE wp_posts SET a=1', "WITH x AS (SELECT ')') DELETE FROM wp_posts", 'WITH `select` AS (SELECT 1) DELETE FROM wp_posts', 'WITH x AS (SELECT 1) /* SELECT */ DELETE FROM wp_posts',
	'SET STATEMENT max_statement_time=1 FOR DELETE FROM wp_posts', 'SET GLOBAL general_log=1', 'SET @@global.general_log=1', "SET PASSWORD = PASSWORD('x')", 'EXPLAIN ANALYZE DELETE a FROM a JOIN b',
	// Değerin ya da koşulun içine _transient_ gömme.
	"UPDATE wp_options SET option_value='_transient_x' WHERE option_name='siteurl'", "UPDATE wp_posts SET post_title='_transient_' WHERE ID=1", "UPDATE wp_options SET option_name='siteurl' WHERE option_name='_transient_x'",
	"UPDATE wp_options SET option_value='x' WHERE option_name='_transient_x' OR 1=1", "UPDATE wp_options SET option_value='x' WHERE option_name='_transient_x' OR option_name='siteurl'", "UPDATE wp_options SET option_value='x' WHERE option_name<>'_transient_x'", "UPDATE wp_options SET option_value='x' WHERE NOT option_name='_transient_x'",
	"UPDATE wp_options SET option_value=(SELECT 1) WHERE option_name='_transient_x'", "UPDATE wp_options, wp_posts SET option_value='x' WHERE option_name='_transient_x'", "UPDATE wp_options SET option_value='x' -- ' WHERE option_name='_transient_x'",
	"UPDATE wp_options SET option_value='x' WHERE option_name='siteurl' /* AND option_name='_transient_x' */", "UPDATE wp_options SET option_value='x' WHERE option_name='siteurl' # '_transient_x'", "UPDATE wp_options SET option_value='x' WHERE option_name='x_transient_'",
	"DELETE FROM wp_options WHERE option_name LIKE '_transient_%'", "DELETE FROM wp_options WHERE option_name IN ('_transient_x')", 'DELETE FROM wp_options', "DELETE a FROM wp_options a WHERE a.option_name='_transient_x'", "DELETE FROM wp_options WHERE option_name='_transient_x' ORDER BY 1", "DELETE FROM wp_options WHERE option_name='siteurl'; DELETE FROM wp_options WHERE option_name='_transient_x'",
	"INSERT INTO wp_options (option_name, option_value) VALUES ('siteurl','_transient_')", "INSERT INTO wp_options (option_name, option_value) VALUES ('_transient_x','1'),('siteurl','1')", "INSERT INTO wp_options (option_name, option_value) VALUES ('_transient_x','1') ON DUPLICATE KEY UPDATE option_name='siteurl'", "INSERT INTO wp_options (option_name, option_value) VALUES ('_transient_x','1') ON DUPLICATE KEY UPDATE option_name=VALUES(option_value)", "INSERT INTO wp_options (option_name, option_value) SELECT '_transient_x','1'", "INSERT INTO wp_options (option_value, option_name) VALUES ('_transient_x','siteurl')", "INSERT INTO wp_options VALUES (1,'_transient_x','1','no')", "INSERT INTO wp_options SET option_name='_transient_x'",
	"REPLACE INTO wp_options (option_id, option_name, option_value) VALUES (1,'_transient_x','1')", "INSERT INTO other.wp_options (option_name, option_value) VALUES ('_transient_x','1')",
	"UPDATE wp_usermeta SET meta_value='x' WHERE user_id=1 AND meta_key='session_tokens'", "UPDATE wp_usermeta SET meta_value='x' WHERE meta_key='session_tokens'", "UPDATE wp_usermeta SET meta_value='session_tokens' WHERE user_id=2 AND meta_key='wp_capabilities'", "INSERT INTO wp_usermeta (user_id, meta_key, meta_value) VALUES (2,'wp_capabilities','session_tokens')", 'DELETE FROM wp_usermeta WHERE umeta_id IN( 41,7 )', 'DELETE FROM wp_usermeta WHERE umeta_id IN( 41 ) OR 1',
	"UPDATE wp_options SET option_value='x WHERE option_name=\\'_transient_x\\'",
);
$hata = 0;
foreach ( array( 1 => $gec, 0 => $red ) as $beklenen => $liste ) {
	foreach ( $liste as $q ) {
		if ( QRMS_DK_SQL::izinli( $q, 2, array( 41, 42 ) ) !== (bool) $beklenen ) {
			++$hata;
			echo 'HATA (' . ( $beklenen ? 'geçmeliydi' : 'reddedilmeliydi' ) . "): $q\n";
		}
	}
}
if ( QRMS_DK_SQL::izinli( $gec[13], 2, array(), false ) ) { ++$hata; echo "HATA: transient=false yok sayıldı\n"; }
$buyuk = "UPDATE `wp_options` SET `option_value` = '" . str_repeat( "a\\'b", 2000000 ) . "' WHERE `option_name` = '_transient_x'";
$t = microtime( true );
if ( ! QRMS_DK_SQL::izinli( $buyuk, 2 ) ) { ++$hata; echo "HATA: 8 MB transient reddedildi\n"; }
printf( "SQL birim: %d kabul + %d red + 2 ek denetim, hata: %d (8 MB sorgu %.0f ms)\n", count( $gec ), count( $red ), $hata, 1000 * ( microtime( true ) - $t ) );
exit( $hata ? 1 : 0 );
