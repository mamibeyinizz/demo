/* QRMS Demo Kilidi — demo sitesinde "gönderilmedi" bildirimi (ziyaretçi). */
( function ( w, d ) {
	'use strict';

	var ayar = w.qrmsDkOn || {};
	var kutu = null;
	var zaman = 0;

	function kapat() {
		if ( kutu ) {
			kutu.style.display = 'none';
		}
	}

	function goster() {
		if ( ! d.body ) {
			d.addEventListener( 'DOMContentLoaded', goster );
			return;
		}
		if ( ! kutu ) {
			kutu = d.createElement( 'div' );
			kutu.className = 'qrms-dk-onyuz';
			kutu.setAttribute( 'role', 'status' );
			kutu.style.cssText = 'position:fixed;left:12px;right:12px;top:12px;max-width:420px;margin:0 auto;z-index:2147483647;' +
				'display:flex;gap:12px;align-items:center;justify-content:space-between;padding:10px 14px;border-radius:8px;' +
				'background:#1d2327;color:#fff;font:14px/1.4 system-ui,sans-serif;box-shadow:0 6px 24px rgba(0,0,0,.3)';
			var metin = d.createElement( 'span' );
			var dugme = d.createElement( 'button' );
			dugme.type = 'button';
			dugme.textContent = '×';
			dugme.setAttribute( 'aria-label', 'Kapat' );
			dugme.style.cssText = 'background:none;border:0;color:inherit;font-size:20px;line-height:1;cursor:pointer;padding:4px 8px';
			dugme.addEventListener( 'click', kapat );
			kutu.appendChild( metin );
			kutu.appendChild( dugme );
			d.body.appendChild( kutu );
		}
		kutu.style.display = 'flex';
		kutu.firstChild.textContent = ayar.mesaj;
		w.clearTimeout( zaman );
		zaman = w.setTimeout( kapat, 6000 );
	}

	var asil = w.fetch;
	if ( asil ) {
		w.fetch = function () {
			return asil.apply( this, arguments ).then( function ( yanit ) {
				if ( yanit.headers.get( 'X-QRMS-DK-Demo' ) ) {
					goster();
				}
				return yanit;
			} );
		};
	}

	if ( ayar.hemen ) {
		goster();
	}
}( window, document ) );
