/**
 * QRMS Demo Kilidi — yazma girişimini tarayıcıda karşılar.
 *
 * Koruma sunucudadır; bu dosya yalnız deneyim içindir ve yalnız demo
 * kullanıcısına yüklenir. Head'de çalışır, sayfa betiklerinden önce.
 */
( function () {
	'use strict';

	var cfg = window.qrmsDk || { mesaj: '', duzenlenebilir: [] };

	// Kullanıcının başlatmadığı, reddedildiğinde sessiz kalacak istekler.
	var ARKA_PLAN = [
		'heartbeat', 'wp-remove-post-lock', 'closed-postboxes', 'meta-box-order', 'hidden-columns',
		'dismiss-wp-pointer', 'wp-compression-test', 'rest-nonce', 'update-welcome-panel',
		'ajax-tag-search', 'get-tagcloud', 'sample-permalink', 'oembed-cache'
	];

	var OKUMA_DOSYALARI = [ 'admin.php', 'edit.php', 'post.php', 'edit-tags.php', 'term.php' ];

	var SIRALAMA = [ 'rma_save_category_order', 'qmo_banner_sira_kaydet', 'qrmgm_reorder_sections', 'qrmgm_reorder_images' ];

	var sonHareket = { zaman: 0 };
	var uyariSus = false;

	/* ------------------------------------------------------------------ Bildirim */

	function kutu() {
		return document.querySelector( '.qrms-dk-bildirim' );
	}

	function goster() {
		var k = kutu();

		if ( ! k ) {
			return;
		}

		var metin = k.querySelector( '.qrms-dk-metin' );
		k.hidden = false;
		// Boşaltıp yeniden yazmak ekran okuyucunun aynı metni tekrar duyurmasını sağlar.
		metin.textContent = '';
		window.setTimeout( function () {
			metin.textContent = cfg.mesaj;
		}, 30 );
	}

	function kapat() {
		var k = kutu();

		if ( k ) {
			k.hidden = true;
		}
	}

	function durdur( e ) {
		e.preventDefault();
		e.stopImmediatePropagation();
		goster();
	}

	/* ------------------------------------------------------------------ Yazma sayılan adres ve formlar */

	// QRMS_DK_Istek::eylem_yok() ile aynı kural.
	function yazanSorgu( parametreler ) {
		var yazar = false;

		parametreler.forEach( function ( deger, ad ) {
			ad = String( ad ).toLowerCase();

			if ( 'filter_action' === ad ) {
				return;
			}
			if ( 'action' === ad || 'action2' === ad ) {
				yazar = yazar || [ '', '-1', 'edit' ].indexOf( String( deger ) ) === -1;
			} else if ( 'action' === ad.slice( -6 ) || 'bulk_edit' === ad || 0 === ad.indexOf( 'delete_all' ) ) {
				yazar = true;
			}
		} );

		return yazar;
	}

	function yazanAdres( adres ) {
		var u;

		try {
			u = new URL( adres, window.location.href );
		} catch ( hata ) {
			return false;
		}

		if ( u.origin !== window.location.origin || u.pathname.indexOf( '/wp-admin/' ) === -1 ) {
			return false;
		}

		// Varsayılan RED: admin-post, admin-ajax (CSV indirme dahil), post-new, user-new… hepsi kapalı.
		var dosya = u.pathname.split( '/' ).pop();

		if ( OKUMA_DOSYALARI.indexOf( dosya ) === -1 || yazanSorgu( u.searchParams ) ) {
			return true;
		}

		// Panelin sıradan WP sayfalarına verdiği düzenleme bağlantıları.
		var kimlik = u.searchParams.get( 'post' );

		return 'post.php' === dosya && null !== kimlik && cfg.duzenlenebilir.indexOf( Number( kimlik ) ) === -1;
	}

	function yazanForm( form, dugme ) {
		var yontem = String( ( dugme && dugme.getAttribute( 'formmethod' ) ) || form.getAttribute( 'method' ) || 'get' ).toLowerCase();

		if ( 'dialog' === yontem ) {
			return false;
		}
		if ( 'post' === yontem ) {
			return true;
		}

		// WP 7.x "Uygula" düğmesi name="bulk_action" taşır; "Toplu düzenle" yalnız paneli açar, sayfa gitmez.
		if ( dugme && /^doaction2?$/.test( dugme.id ) && window.inlineEditPost ) {
			var secim = form.elements[ 'doaction' === dugme.id ? 'action' : 'action2' ];

			if ( secim && 'edit' === secim.value ) {
				return false;
			}
		}

		var veri = new URLSearchParams( new FormData( form ) );

		if ( dugme && dugme.name ) {
			veri.append( dugme.name, dugme.value );
		}

		return /admin-(post|ajax)\.php/.test( form.getAttribute( 'action' ) || '' ) || yazanSorgu( veri );
	}

	window.addEventListener( 'click', function ( e ) {
		var hedef = e.target.closest ? e.target : e.target.parentElement;

		if ( ! hedef ) {
			return;
		}

		if ( hedef.closest( '.qrms-dk-kapat' ) ) {
			kapat();
			return;
		}

		// "Önizle" önce taslağı kaydeder; çekirdek dönen göstergeyi açmadan durdurulur.
		if ( hedef.closest( '#post-preview' ) ) {
			durdur( e );
			return;
		}

		var baglanti = hedef.closest( 'a[href]' );

		if ( baglanti && '#' !== baglanti.getAttribute( 'href' ).charAt( 0 ) && yazanAdres( baglanti.href ) ) {
			durdur( e );
			return;
		}

		var dugme = hedef.closest( 'button, input[type="submit"], input[type="image"]' );

		if ( dugme && dugme.form && ( 'submit' === dugme.type || 'image' === dugme.type ) && yazanForm( dugme.form, dugme ) ) {
			durdur( e );
		}
	}, true );

	window.addEventListener( 'submit', function ( e ) {
		if ( yazanForm( e.target, e.submitter ) ) {
			durdur( e );
		}
	}, true );

	// form.submit() submit olayı üretmez.
	var gonder = HTMLFormElement.prototype.submit;
	HTMLFormElement.prototype.submit = function () {
		if ( yazanForm( this, null ) ) {
			goster();
			return;
		}
		gonder.call( this );
	};

	window.addEventListener( 'keydown', function ( e ) {
		var k = kutu();

		if ( 'Escape' === e.key && k && ! k.hidden ) {
			kapat();
		}
	}, true );

	/* ------------------------------------------------------------------ Onay ve ayrılma uyarıları */

	// Hiçbir şey kaydedilmediği için onay sorusunun anlamı yok; yazma zaten engellenir.
	window.confirm = function () {
		return true;
	};

	window.addEventListener( 'beforeunload', function ( e ) {
		e.stopImmediatePropagation();
	}, true );

	document.addEventListener( 'DOMContentLoaded', function () {
		// Hızlı Ayarlar kendi onay penceresi yerine confirm()'e düşsün.
		var onay = document.getElementById( 'qhz-onay' );

		if ( onay ) {
			onay.showModal = null;
		}
	} );

	/* ------------------------------------------------------------------ AJAX: 403 → bildirim + eski hâl */

	function siraKaydi( hedef ) {
		var liste = hedef && hedef.closest ? hedef.closest( '.ui-sortable, [data-banner-sira]' ) : null;

		return liste ? { liste: liste, sira: Array.prototype.slice.call( liste.children ) } : null;
	}

	[ 'pointerdown', 'keydown', 'click', 'change', 'input', 'drop' ].forEach( function ( tur ) {
		window.addEventListener( tur, function ( e ) {
			if ( ! e.isTrusted ) {
				return;
			}

			var yeni = { zaman: Date.now(), tur: tur, hedef: e.target, sira: sonHareket.sira };

			// Sıra, sürükleme ya da ok düğmesi listeyi oynatmadan önce alınır.
			if ( 'pointerdown' === tur || 'keydown' === tur ) {
				yeni.sira = siraKaydi( e.target );
			}

			sonHareket = yeni;
		}, true );
	} );

	function parametreler( adres, govde ) {
		var p = new URL( adres, window.location.href ).searchParams;
		var ek = null;

		if ( 'string' === typeof govde && '{' !== govde.charAt( 0 ) ) {
			ek = new URLSearchParams( govde );
		} else if ( window.URLSearchParams && govde instanceof URLSearchParams ) {
			ek = govde;
		} else if ( window.FormData && govde instanceof FormData ) {
			ek = govde;
		}

		if ( ek ) {
			ek.forEach( function ( deger, ad ) {
				p.set( ad, deger );
			} );
		}

		return p;
	}

	// Demo'da hiçbir şey kaydedilmediği için "eski hâl", sayfanın bastığı varsayılan değerdir.
	function varsayilana( alan ) {
		if ( ! alan || ! alan.tagName ) {
			return;
		}

		if ( 'checkbox' === alan.type || 'radio' === alan.type ) {
			alan.checked = alan.defaultChecked;
		} else if ( 'SELECT' === alan.tagName ) {
			var secili = Array.prototype.filter.call( alan.options, function ( o ) {
				return o.defaultSelected;
			} )[ 0 ];
			alan.selectedIndex = secili ? secili.index : 0;
		} else if ( 'INPUT' === alan.tagName && 'file' !== alan.type || 'TEXTAREA' === alan.tagName ) {
			alan.value = alan.defaultValue;
		}
	}

	function geriAl( eylem, p, hareket ) {
		if ( 'change' === hareket.tur || 'input' === hareket.tur ) {
			varsayilana( hareket.hedef );
		}

		if ( SIRALAMA.indexOf( eylem ) !== -1 && hareket.sira ) {
			hareket.sira.sira.forEach( function ( oge ) {
				hareket.sira.liste.appendChild( oge );
			} );

			// Kampanya banner listesinin sıra etiketi ve ok düğmeleri.
			var adet = hareket.sira.sira.length;
			hareket.sira.sira.forEach( function ( oge, i ) {
				var etiket = oge.querySelector( '[data-sira-etiket]' );
				if ( etiket ) {
					etiket.textContent = 'Sıra: ' + ( i + 1 );
					oge.querySelector( '[data-yon="up"]' ).disabled = 0 === i;
					oge.querySelector( '[data-yon="down"]' ).disabled = i === adet - 1;
				}
			} );
		}

		// Menü mühendisliği maliyeti odak kaybında kaydeder; son hareket başka bir öğededir.
		if ( 'qrms_mm_maliyet' === eylem ) {
			var alan = document.querySelector( 'tr[data-urun="' + Number( p.get( 'urun' ) ) + '"] .qrms-mm-maliyet-alan' );

			if ( alan && alan.value !== alan.defaultValue ) {
				alan.value = alan.defaultValue;
				// Modülün "son gönderilen" değeri de tazelensin; aynı tutar yeniden yazılırsa yine uyarılsın.
				alan.dispatchEvent( new FocusEvent( 'blur' ) );
			}
		}

		// Başarı olmayınca dönen göstergeyi kapatmayan ekranlar (öneriler, WP hızlı düzenle).
		var oneri = document.getElementById( 'rma-save-spinner' );
		if ( oneri ) {
			oneri.style.display = 'none';
		}
		Array.prototype.forEach.call( document.querySelectorAll( '.spinner.is-active, .inline-edit-save .spinner' ), function ( s ) {
			s.classList.remove( 'is-active' );
		} );
	}

	function reddedildi( adres, govde, hareket ) {
		var p = parametreler( adres, govde );
		var eylem = p.get( 'action' ) || '';

		if ( ARKA_PLAN.indexOf( eylem ) !== -1 || ! hareket.zaman || Date.now() - hareket.zaman > 15000 ) {
			return;
		}

		// Modüllerin kendi "kaydedilemedi" alert() kutusu yerine tek bildirim.
		uyariSus = true;
		window.setTimeout( function () {
			uyariSus = false;
		}, 300 );

		goster();

		// Ekranın kendi hata dalı çalıştıktan sonra.
		window.setTimeout( function () {
			geriAl( eylem, p, hareket );
		}, 150 );
	}

	var uyar = window.alert;
	window.alert = function ( metin ) {
		if ( ! uyariSus ) {
			uyar.call( window, metin );
		}
	};

	var ac = XMLHttpRequest.prototype.open;
	var yolla = XMLHttpRequest.prototype.send;

	XMLHttpRequest.prototype.open = function ( yontem, adres ) {
		this.qrmsDkAdres = String( adres );
		return ac.apply( this, arguments );
	};

	XMLHttpRequest.prototype.send = function ( govde ) {
		var istek = this;
		var hareket = sonHareket;

		istek.addEventListener( 'readystatechange', function () {
			if ( 4 === istek.readyState && 403 === istek.status && istek.getResponseHeader( 'X-QRMS-DK' ) ) {
				reddedildi( istek.qrmsDkAdres, govde, hareket );
			}
		} );

		return yolla.apply( this, arguments );
	};

	if ( window.fetch ) {
		var getir = window.fetch;

		window.fetch = function ( girdi, secenek ) {
			var hareket = sonHareket;

			return getir.apply( this, arguments ).then( function ( yanit ) {
				if ( 403 === yanit.status && yanit.headers.get( 'X-QRMS-DK' ) ) {
					reddedildi( String( girdi && girdi.url ? girdi.url : girdi ), secenek && secenek.body, hareket );
				}
				return yanit;
			} );
		};
	}
}() );
