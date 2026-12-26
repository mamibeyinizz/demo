<?php
/**
 * SQL ağı: demo oturumunda veritabanına yazan sorguları eler.
 *
 * Karar kelime aranarak verilmez; sorgu belirteçlerine ayrılıp hedef tablo ve
 * anahtar okunur. Kabul edilen yazma biçimleri WordPress'in ürettikleriyle
 * sınırlıdır, çözülemeyen her yazma reddedilir.
 *
 * @package QRMS_Demo_Kilidi
 */

defined( 'ABSPATH' ) || exit;

/**
 * Sorgu denetimi.
 */
class QRMS_DK_SQL {

	/** Belirteç türleri. */
	const AD     = 'ad';     // Çıplak kelime ya da `ters tırnaklı` ad.
	const DEGER  = 'deger';  // 'dizge' ya da sayı.
	const ISARET = 'isaret'; // Noktalama.

	/**
	 * Sorgu çalıştırılabilir mi?
	 *
	 * @param string $sorgu     SQL.
	 * @param int    $kullanici Oturumun sahibi (session_tokens yalnız ona ait satırda).
	 * @param int[]  $meta_ids  Silinmesine izin verilen session_tokens satırları.
	 * @param bool   $transient Transient yazımı serbest mi?
	 * @return bool
	 */
	public static function izinli( $sorgu, $kullanici, array $meta_ids = array(), $transient = true ) {
		// Baştaki sıradan yorumlar atlanır; çalıştırılabilir olanlar (/*! /*M!) atlanmaz.
		$sorgu = preg_replace( '~^(?:[\s(]+|/\*(?!M?!).*?\*/)+~s', '', (string) $sorgu );

		if ( ! is_string( $sorgu ) || ! preg_match( '/^[a-z]+/i', $sorgu, $e ) ) {
			return false;
		}

		switch ( strtoupper( $e[0] ) ) {
			case 'SELECT':
				return ! self::dosyaya_yazar( $sorgu );

			case 'WITH':
				return ! self::dosyaya_yazar( $sorgu ) && self::with_okur( $sorgu );

			case 'SHOW':
				return true;

			case 'DESC':
			case 'DESCRIBE':
			case 'EXPLAIN':
				// EXPLAIN ANALYZE sorguyu gerçekten çalıştırır.
				return ! preg_match( '/\bANALYZE\b/i', $sorgu ) && ! self::dosyaya_yazar( $sorgu );

			case 'SET':
				// MariaDB: SET STATEMENT … FOR DELETE …; ayrıca sunucu geneli değişkenler ve parolalar.
				return ! preg_match( '/\b(STATEMENT|GLOBAL|PERSIST|PERSIST_ONLY|PASSWORD|ROLE)\b/i', $sorgu );

			case 'INSERT':
			case 'REPLACE':
				return self::ekleme_izinli( $sorgu, $kullanici, $transient );

			case 'UPDATE':
				return self::guncelleme_izinli( $sorgu, $kullanici, $transient );

			case 'DELETE':
				return self::silme_izinli( $sorgu, $kullanici, $meta_ids, $transient );
		}

		return false;
	}

	/**
	 * @param string $sorgu SQL.
	 * @return bool
	 */
	private static function dosyaya_yazar( $sorgu ) {
		return false !== stripos( $sorgu, 'OUTFILE' ) || false !== stripos( $sorgu, 'DUMPFILE' );
	}

	/**
	 * CTE'lerden sonraki asıl deyim SELECT mi?
	 *
	 * @param string $sorgu SQL.
	 * @return bool
	 */
	private static function with_okur( $sorgu ) {
		$b = self::belirtecler( $sorgu );

		if ( null === $b ) {
			return false;
		}

		$derinlik = 0;

		foreach ( $b as $t ) {
			if ( self::ISARET === $t[0] ) {
				$derinlik += '(' === $t[1] ? 1 : ( ')' === $t[1] ? -1 : 0 );
			} elseif ( 0 === $derinlik && self::AD === $t[0] && ! $t[2]
				&& in_array( strtoupper( $t[1] ), array( 'SELECT', 'INSERT', 'UPDATE', 'DELETE', 'REPLACE' ), true ) ) {
				return 'SELECT' === strtoupper( $t[1] );
			}
		}

		return false;
	}

	/**
	 * INSERT|REPLACE INTO tablo (sütunlar) VALUES (değerler)[, …] [ON DUPLICATE KEY UPDATE s = VALUES(s), …]
	 *
	 * @param string $sorgu     SQL.
	 * @param int    $kullanici Oturum sahibi.
	 * @param bool   $transient Transient yazımı serbest mi?
	 * @return bool
	 */
	private static function ekleme_izinli( $sorgu, $kullanici, $transient ) {
		$b = self::belirtecler( $sorgu );

		if ( null === $b ) {
			return false;
		}

		$i = 1;
		self::kelime( $b, $i, 'IGNORE' );

		if ( ! self::kelime( $b, $i, 'INTO' ) ) {
			return false;
		}

		$tablo    = self::ad( $b, $i );
		$sutunlar = self::liste( $b, $i, self::AD );

		// Birincil anahtar yazılamaz: REPLACE … (option_id, option_name) VALUES (1, '_transient_x') başka bir ayarı ezerdi.
		if ( null === $tablo || ! $sutunlar || ! self::kelime( $b, $i, 'VALUES' )
			|| array_diff( $sutunlar, array( 'option_name', 'option_value', 'autoload', 'user_id', 'meta_key', 'meta_value' ) ) ) {
			return false;
		}

		do {
			$degerler = self::liste( $b, $i, self::DEGER );

			if ( ! $degerler || count( $degerler ) !== count( $sutunlar )
				|| ! self::hedef_izinli( $tablo, array_combine( $sutunlar, $degerler ), $kullanici, $transient ) ) {
				return false;
			}
		} while ( self::isaret( $b, $i, ',' ) );

		if ( self::kelime( $b, $i, 'ON' ) ) {
			if ( ! self::kelime( $b, $i, 'DUPLICATE' ) || ! self::kelime( $b, $i, 'KEY' ) || ! self::kelime( $b, $i, 'UPDATE' ) ) {
				return false;
			}

			do {
				$sutun = self::ad( $b, $i );

				if ( null === $sutun || ! self::isaret( $b, $i, '=' ) || ! self::kelime( $b, $i, 'VALUES' )
					|| self::liste( $b, $i, self::AD ) !== array( $sutun ) ) {
					return false;
				}
			} while ( self::isaret( $b, $i, ',' ) );
		}

		return count( $b ) === $i;
	}

	/**
	 * UPDATE tablo SET s = değer[, …] WHERE s = değer [AND …]
	 *
	 * @param string $sorgu     SQL.
	 * @param int    $kullanici Oturum sahibi.
	 * @param bool   $transient Transient yazımı serbest mi?
	 * @return bool
	 */
	private static function guncelleme_izinli( $sorgu, $kullanici, $transient ) {
		$b = self::belirtecler( $sorgu );

		if ( null === $b ) {
			return false;
		}

		$i     = 1;
		$tablo = self::ad( $b, $i );

		if ( null === $tablo || ! self::kelime( $b, $i, 'SET' ) ) {
			return false;
		}

		do {
			$esitlik = self::esitlik( $b, $i );

			// Anahtar sütunu değiştirilemez: satır başka bir ayara dönüşürdü.
			if ( ! $esitlik || ! in_array( $esitlik[0], array( 'option_value', 'autoload', 'meta_value' ), true ) ) {
				return false;
			}
		} while ( self::isaret( $b, $i, ',' ) );

		$kosul = self::kosul( $b, $i );

		return $kosul && self::hedef_izinli( $tablo, $kosul, $kullanici, $transient );
	}

	/**
	 * DELETE FROM tablo WHERE s = değer [AND …]  |  DELETE FROM usermeta WHERE umeta_id IN (…)
	 *
	 * @param string $sorgu     SQL.
	 * @param int    $kullanici Oturum sahibi.
	 * @param int[]  $meta_ids  İzinli umeta_id'ler.
	 * @param bool   $transient Transient yazımı serbest mi?
	 * @return bool
	 */
	private static function silme_izinli( $sorgu, $kullanici, array $meta_ids, $transient ) {
		global $wpdb;

		$b = self::belirtecler( $sorgu );
		$i = 1;

		if ( null === $b || ! self::kelime( $b, $i, 'FROM' ) ) {
			return false;
		}

		$tablo = self::ad( $b, $i );

		// delete_metadata() anahtarı değil satır kimliğini yazar.
		if ( null !== $tablo && $tablo === $wpdb->usermeta ) {
			$j = $i;

			if ( self::kelime( $b, $j, 'WHERE' ) && 'umeta_id' === self::ad( $b, $j ) && self::kelime( $b, $j, 'IN' ) ) {
				$idler = self::liste( $b, $j, self::DEGER );

				return $idler && count( $b ) === $j && ! array_diff( array_map( 'intval', $idler ), $meta_ids );
			}
		}

		$kosul = self::kosul( $b, $i );

		return null !== $tablo && $kosul && self::hedef_izinli( $tablo, $kosul, $kullanici, $transient );
	}

	/**
	 * Hedef satır bir transient ya da oturumun kendi session_tokens kaydı mı?
	 *
	 * @param string               $tablo     Tablo.
	 * @param array<string,string> $satir     Sütun => ham değer.
	 * @param int                  $kullanici Oturum sahibi.
	 * @param bool                 $transient Transient yazımı serbest mi?
	 * @return bool
	 */
	private static function hedef_izinli( $tablo, array $satir, $kullanici, $transient ) {
		global $wpdb;

		if ( $tablo === $wpdb->options ) {
			return $transient && isset( $satir['option_name'] )
				&& 1 === preg_match( '/^_(?:site_)?transient_[^\\\\\'"]+$/D', $satir['option_name'] );
		}

		if ( $tablo === $wpdb->usermeta ) {
			return isset( $satir['meta_key'], $satir['user_id'] )
				&& 'session_tokens' === $satir['meta_key'] && (string) (int) $kullanici === $satir['user_id'];
		}

		return false;
	}

	/* ---- Belirteç okuyucuları: eşleşirse $i ilerler ---- */

	/**
	 * @param array  $b      Belirteçler.
	 * @param int    $i      Konum.
	 * @param string $kelime Beklenen anahtar kelime.
	 * @return bool
	 */
	private static function kelime( array $b, &$i, $kelime ) {
		if ( isset( $b[ $i ] ) && self::AD === $b[ $i ][0] && ! $b[ $i ][2] && strtoupper( $b[ $i ][1] ) === $kelime ) {
			++$i;
			return true;
		}
		return false;
	}

	/**
	 * @param array  $b Belirteçler.
	 * @param int    $i Konum.
	 * @param string $c Beklenen noktalama.
	 * @return bool
	 */
	private static function isaret( array $b, &$i, $c ) {
		if ( isset( $b[ $i ] ) && self::ISARET === $b[ $i ][0] && $b[ $i ][1] === $c ) {
			++$i;
			return true;
		}
		return false;
	}

	/**
	 * @param array $b Belirteçler.
	 * @param int   $i Konum.
	 * @return string|null
	 */
	private static function ad( array $b, &$i ) {
		return isset( $b[ $i ] ) && self::AD === $b[ $i ][0] ? $b[ $i++ ][1] : null;
	}

	/**
	 * Parantezli, tek belirteçli öğelerden oluşan liste.
	 *
	 * @param array  $b   Belirteçler.
	 * @param int    $i   Konum.
	 * @param string $tur Öğe türü.
	 * @return string[]|null
	 */
	private static function liste( array $b, &$i, $tur ) {
		if ( ! self::isaret( $b, $i, '(' ) ) {
			return null;
		}

		$oge = array();

		do {
			if ( ! isset( $b[ $i ] ) || ! self::tur_uyar( $b[ $i ], $tur ) ) {
				return null;
			}
			$oge[] = $b[ $i++ ][1];
		} while ( self::isaret( $b, $i, ',' ) );

		return self::isaret( $b, $i, ')' ) ? $oge : null;
	}

	/**
	 * @param array $b Belirteçler.
	 * @param int   $i Konum.
	 * @return array{0:string,1:string}|null Sütun ve değer.
	 */
	private static function esitlik( array $b, &$i ) {
		$sutun = self::ad( $b, $i );

		if ( null === $sutun || ! self::isaret( $b, $i, '=' ) || ! isset( $b[ $i ] ) || ! self::tur_uyar( $b[ $i ], self::DEGER ) ) {
			return null;
		}

		return array( $sutun, $b[ $i++ ][1] );
	}

	/**
	 * Sorgu sonuna kadar yalnız AND ile bağlı eşitlikler.
	 *
	 * @param array $b Belirteçler.
	 * @param int   $i Konum.
	 * @return array<string,string>|null
	 */
	private static function kosul( array $b, &$i ) {
		if ( ! self::kelime( $b, $i, 'WHERE' ) ) {
			return null;
		}

		$kosul = array();

		do {
			$esitlik = self::esitlik( $b, $i );

			if ( ! $esitlik ) {
				return null;
			}
			$kosul[ $esitlik[0] ] = $esitlik[1];
		} while ( self::kelime( $b, $i, 'AND' ) );

		return count( $b ) === $i ? $kosul : null;
	}

	/**
	 * @param array  $t   Belirteç.
	 * @param string $tur Beklenen tür.
	 * @return bool
	 */
	private static function tur_uyar( array $t, $tur ) {
		return $t[0] === $tur || ( self::DEGER === $tur && self::AD === $t[0] && ! $t[2] && 'NULL' === strtoupper( $t[1] ) );
	}

	/**
	 * SQL'i belirteçlere ayırır: [ tür, metin, tırnaklı mı ].
	 *
	 * Düzenli ifade yerine elle taranır: çok büyük transient değerleri PCRE
	 * sınırlarına takılmasın. Yorum, kapanmamış dizge ya da `;` görülürse null.
	 *
	 * @param string $sorgu SQL.
	 * @return array[]|null
	 */
	private static function belirtecler( $sorgu ) {
		$sorgu = rtrim( $sorgu, "; \t\r\n" );
		$uz    = strlen( $sorgu );
		$b     = array();
		$i     = 0;

		while ( $i < $uz ) {
			$i += strspn( $sorgu, " \t\r\n", $i );
			$c  = $sorgu[ $i ];

			if ( "'" === $c || '"' === $c || '`' === $c ) {
				$bas   = ++$i;
				$durak = '`' === $c ? '`' : $c . '\\';

				while ( true ) {
					$i += strcspn( $sorgu, $durak, $i );

					if ( $i >= $uz ) {
						return null;
					}
					if ( '\\' === $sorgu[ $i ] || ( $i + 1 < $uz && $sorgu[ $i + 1 ] === $c ) ) {
						$i += 2; // Kaçışlı karakter ya da ikilenmiş tırnak.
						continue;
					}
					break;
				}

				$b[] = array( '`' === $c ? self::AD : self::DEGER, substr( $sorgu, $bas, $i - $bas ), true );
				++$i;
				continue;
			}

			$ikili = substr( $sorgu, $i, 2 );

			if ( '#' === $c || ';' === $c || '--' === $ikili || '/*' === $ikili ) {
				return null;
			}

			$n = strspn( $sorgu, 'abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789_$', $i );

			if ( $n ) {
				$metin = substr( $sorgu, $i, $n );
				$b[]   = array( ctype_digit( $metin ) ? self::DEGER : self::AD, $metin, false );
				$i    += $n;
				continue;
			}

			$b[] = array( self::ISARET, $c, false );
			++$i;
		}

		return $b;
	}
}
