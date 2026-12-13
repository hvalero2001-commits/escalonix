/* Precios por Cantidad — Resumen: seleccionar todo y confirmar antes de quitar escalones. */
( function () {
	'use strict';
	var form = document.getElementById( 'ppc-bulk-form' ), all = document.getElementById( 'ppc-all' ), i18n = window.ppcOverview || {};
	if ( ! form ) {
		return;
	}
	if ( all ) {
		all.addEventListener( 'change', function () {
			form.querySelectorAll( '.ppc-pick' ).forEach( function ( el ) { el.checked = all.checked; } );
		} );
	}
	form.addEventListener( 'submit', function ( e ) {
		var btn = e.submitter, scope = form.querySelector( '[name="ppc_scope"]:checked' );
		if ( scope && 'selected' === scope.value && ! form.querySelector( '.ppc-pick:checked' ) ) {
			e.preventDefault();
			window.alert( i18n.noneSelected );
			return;
		}
		if ( btn && 'ppc_do_remove' === btn.name && ! window.confirm( i18n.confirmRemove ) ) {
			e.preventDefault();
		}
	} );
}() );
