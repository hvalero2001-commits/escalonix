/* Precios por Cantidad — avisos sobre el carrito en bloques, desde cart.extensions.precios_por_cantidad (Store API). Adaptado de TierCart (GPLv2+). */
( function () {
	'use strict';
	var last = null;
	function ext() {
		try {
			var c = window.wp.data.select( 'wc/store/cart' ).getCartData();
			return c && c.extensions ? c.extensions.precios_por_cantidad : null;
		} catch ( e ) { return null; }
	}
	function render( box, x ) {
		box.textContent = '';
		if ( ! x ) { return; }
		( x.nudges || [] ).forEach( function ( n ) {
			var d = document.createElement( 'div' ); d.className = 'ppc-nudge'; d.setAttribute( 'role', 'status' ); d.textContent = n.message; box.appendChild( d );
		} );
		if ( x.savings ) { var s = document.createElement( 'div' ); s.className = 'ppc-savings'; s.textContent = x.savings; box.appendChild( s ); }
	}
	function update() {
		var x = ext(), k = JSON.stringify( x );
		if ( k === last ) { return; }
		last = k;
		document.querySelectorAll( '.ppc-blocks-nudge' ).forEach( function ( b ) { render( b, x ); } );
	}
	function boot() {
		if ( ! document.querySelector( '.ppc-blocks-nudge' ) || ! window.wp || ! window.wp.data ) { return; }
		window.wp.data.subscribe( update ); update();
	}
	if ( 'loading' === document.readyState ) { document.addEventListener( 'DOMContentLoaded', boot ); } else { boot(); }
}() );
