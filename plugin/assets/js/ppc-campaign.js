/* Precios por Cantidad — formulario de campaña: muestra solo las partes que corresponden a lo elegido. */
( function () {
	'use strict';
	function sync() {
		[ 'scope', 'mode', 'who' ].forEach( function ( k ) {
			var on = document.querySelector( '[name="ppc_c[' + k + ']"]:checked' );
			document.querySelectorAll( '[data-when-' + k + ']' ).forEach( function ( el ) {
				el.hidden = ! on || el.getAttribute( 'data-when-' + k ).split( ' ' ).indexOf( on.value ) === -1;
			} );
		} );
	}
	document.addEventListener( 'change', function ( e ) {
		if ( e.target.matches( '[name="ppc_c[scope]"], [name="ppc_c[mode]"], [name="ppc_c[who]"]' ) ) { sync(); }
	} );
	sync();
}() );
