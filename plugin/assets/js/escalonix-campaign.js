/* Escalonix — formulario de campaña: muestra solo las partes que corresponden a lo elegido. */
( function () {
	'use strict';
	function sync() {
		[ 'scope', 'mode', 'who' ].forEach( function ( k ) {
			var on = document.querySelector( '[name="escalonix_c[' + k + ']"]:checked' );
			document.querySelectorAll( '[data-when-' + k + ']' ).forEach( function ( el ) {
				el.hidden = ! on || el.getAttribute( 'data-when-' + k ).split( ' ' ).indexOf( on.value ) === -1;
			} );
		} );
	}
	document.addEventListener( 'change', function ( e ) {
		if ( e.target.matches( '[name="escalonix_c[scope]"], [name="escalonix_c[mode]"], [name="escalonix_c[who]"]' ) ) { sync(); }
	} );
	sync();
}() );
