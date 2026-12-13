/* Precios por Cantidad — agregar/quitar escalones en el producto (adaptado de TierCart, GPLv2+). */
( function () {
	'use strict';
	document.addEventListener( 'click', function ( e ) {
		var add = e.target.closest( '.ppc-add' ), rm = e.target.closest( '.ppc-remove' ), tb, rows, c, max = -1;
		if ( add ) {
			e.preventDefault();
			tb = add.closest( '.ppc-panel' ).querySelector( '.ppc-table tbody' );
			rows = tb.querySelectorAll( '.ppc-row' );
			tb.querySelectorAll( '[name]' ).forEach( function ( el ) { var m = el.name.match( /\[(\d+)\]\[[a-z]+\]$/ ); if ( m ) { max = Math.max( max, +m[ 1 ] ); } } );
			c = rows[ rows.length - 1 ].cloneNode( true );
			c.querySelectorAll( '[name]' ).forEach( function ( el ) {
				el.name = el.name.replace( /\[\d+\](\[[a-z]+\])$/, '[' + ( max + 1 ) + ']$1' );
				if ( 'SELECT' === el.tagName ) { el.selectedIndex = 0; } else { el.value = ''; }
			} );
			tb.appendChild( c ); c.querySelector( 'input' ).focus();
		}
		if ( rm ) {
			e.preventDefault();
			tb = rm.closest( 'tbody' );
			if ( tb.querySelectorAll( '.ppc-row' ).length > 1 ) { rm.closest( 'tr' ).remove(); } else { rm.closest( 'tr' ).querySelectorAll( 'input' ).forEach( function ( el ) { el.value = ''; } ); }
		}
	} );
}() );
