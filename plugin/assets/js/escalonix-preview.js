/* Escalonix — vista previa en Ajustes: al editar, pide al servidor el bloque con los valores
   del formulario (sin guardarlos) y lo vuelve a dibujar con el mismo código de la tienda. */
( function ( $ ) {
	'use strict';
	var cfg = window.escalonixPreview, box = document.getElementById( 'escalonix-preview' );
	if ( ! cfg || ! box ) { return; }
	var body = box.querySelector( '.escalonix-preview__body' ), timer = null, req = null;

	function values() {
		var out = {};
		cfg.keys.forEach( function ( k ) {
			var el = document.getElementById( cfg.prefix + k ) || document.querySelector( '[name="' + cfg.prefix + k + '"]' );
			if ( ! el ) { return; }
			out[ k ] = 'checkbox' === el.type ? ( el.checked ? 'yes' : 'no' ) : el.value;
		} );
		return out;
	}
	function refresh() {
		var q = body.querySelector( 'input.qty' ), qty = q ? q.value : '1';
		if ( req ) { req.abort(); }
		box.classList.add( 'is-loading' );
		req = $.post( cfg.ajax, { action: cfg.action, nonce: cfg.nonce, values: values() } ).done( function ( r ) {
			if ( ! r || ! r.success ) { return; }
			body.innerHTML = r.data.html;
			var nq = body.querySelector( 'input.qty' );
			if ( nq ) { nq.value = qty; }
			if ( window.escalonixInit ) { window.escalonixInit( body ); }
			if ( nq ) { nq.dispatchEvent( new Event( 'change', { bubbles: true } ) ); }
		} ).always( function () { box.classList.remove( 'is-loading' ); } );
	}
	function later() { clearTimeout( timer ); timer = setTimeout( refresh, 300 ); }

	var form = box.closest( 'form' ) || document;
	form.addEventListener( 'input', function ( e ) { if ( e.target.name && 0 === e.target.name.indexOf( cfg.prefix ) ) { later(); } } );
	form.addEventListener( 'change', function ( e ) { if ( e.target.name && 0 === e.target.name.indexOf( cfg.prefix ) ) { later(); } } );
	/* Selector de color de WooCommerce (Iris): no dispara «input». */
	$( form ).on( 'irischange', '.colorpick', function () { later(); } );
	/* El formato es un select mejorado (selectWoo) en algunas instalaciones. */
	$( form ).on( 'select2:select', 'select', function () { later(); } );
}( jQuery ) );
