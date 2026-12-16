/* Escalonix — página de producto: resalta el escalón según la cantidad, recalcula precios
   al cambiar de variación, permite elegir cantidad tocando un escalón y muestra cuánto falta. Sin dependencias salvo jQuery para los eventos de variaciones de WooCommerce. */
( function ( $ ) {
	'use strict';

	function fmt( n, f ) {
		var s = Number( n ).toFixed( f.decimals ), p = s.split( '.' ), i = p[ 0 ].replace( /\B(?=(\d{3})+(?!\d))/g, f.thou );
		var dec = f.decimals > 0 ? p[ 1 ] : '';
		/* Si la tienda quita los ceros (woocommerce_price_trim_zeros), $ 1.190 en lugar de $ 1.190,00. */
		if ( f.trim && /^0+$/.test( dec ) ) { dec = ''; }
		var num = i + ( dec ? f.dec + dec : '' );
		switch ( f.pos ) {
			case 'right': return num + f.symbol;
			case 'right_space': return num + ' ' + f.symbol;
			case 'left_space': return f.symbol + ' ' + num;
			default: return f.symbol + num;
		}
	}
	function unit( base, t ) {
		if ( ! t ) { return base; }
		var v = Number( t.value ), p = base;
		if ( 'percent' === t.type ) { p = base * ( 1 - Math.min( 100, v ) / 100 ); }
		else if ( 'fixed_price' === t.type ) { p = Math.min( base, v ); }
		else if ( 'amount_off' === t.type ) { p = base - v; }
		return Math.max( 0, p );
	}
	function pct( base, t ) { return base > 0 ? ( base - unit( base, t ) ) / base * 100 : 0; }
	function pctText( x, f ) { f = f || { dec: ',', pctSep: '\u00a0' }; return ( Math.round( x * 10 ) / 10 ).toString().replace( '.', f.dec ) + ( 'string' === typeof f.pctSep ? f.pctSep : '\u00a0' ) + '%'; }

	function setup( box ) {
		var d = JSON.parse( box.getAttribute( 'data-escalonix' ) ), base = d.base;
		/* [data-escalonix-cart]: la vista previa de Ajustes, que no puede usar un <form> dentro del formulario. */
		var form = box.parentNode.querySelector( 'form.cart, [data-escalonix-cart]' ) || document.querySelector( 'form.cart' );
		var input = form ? form.querySelector( 'input.qty' ) : null;
		var tiers = box.querySelectorAll( '.escalonix__tier' ), hint = box.querySelector( '.escalonix__hint' );

		function tierFor( q ) { var f = null; d.tiers.forEach( function ( t ) { if ( q >= t.min ) { f = t; } } ); return f; }
		function next( q ) { for ( var i = 0; i < d.tiers.length; i++ ) { if ( d.tiers[ i ].min > q ) { return d.tiers[ i ]; } } return null; }

		function reprice() {
			tiers.forEach( function ( el, i ) {
				var off = false === d.regularRow ? 0 : 1, t = i - off >= 0 ? d.tiers[ i - off ] : null, pr = el.querySelector( '.escalonix__price' ), sv = el.querySelector( '.escalonix__save' );
				if ( pr ) { pr.innerHTML = '<span class="woocommerce-Price-amount amount">' + fmt( unit( base, t ), d.format ) + '</span>' + ( el.tagName === 'TR' ? '' : ' <small>' + d.eachText + '</small>' ); }
				if ( sv && t ) { sv.textContent = '−' + pctText( pct( base, t ), d.format ); }
			} );
		}
		/* Precio principal del producto: original tachado + precio de la oferta según la cantidad. */
		var scope = box.closest( '.product, .wp-block-woocommerce-single-product, main' ) || document;
		var saved = new WeakMap();
		function priceEls() {
			var main = '.summary > .price, .summary .price, .wp-block-woocommerce-product-price .wc-block-components-product-price';
			function pick( sel ) { return Array.prototype.filter.call( scope.querySelectorAll( sel ), function ( el ) { return ! box.contains( el ) && ! el.closest( '.related, .upsells, .cross-sells, li.product' ) && el.offsetParent !== null; } ).slice( 0, 1 ); }
			/* Variable: el precio de la variación si WooCommerce lo muestra; si todas valen igual no lo muestra y se usa el principal. */
			var v = d.isVariable ? pick( '.woocommerce-variation-price .price' ) : [];
			return v.length ? v : pick( main );
		}
		function paintPrice( q ) {
			if ( ! d.updatePrice ) { return; }
			var t = tierFor( q );
			priceEls().forEach( function ( el ) {
				if ( ! saved.has( el ) ) { saved.set( el, el.innerHTML ); }
				if ( ! t ) { el.innerHTML = saved.get( el ); el.classList.remove( 'escalonix-price--tier' ); return; }
				el.innerHTML = '<del aria-hidden="true"><span class="woocommerce-Price-amount amount">' + fmt( base, d.format ) + '</span></del> <ins><span class="woocommerce-Price-amount amount">' + fmt( unit( base, t ), d.format ) + '</span></ins> <span class="escalonix-price-off">\u2212' + pctText( pct( base, t ), d.format ) + '</span><span class="screen-reader-text"> ' + d.eachText + '</span>';
				el.classList.add( 'escalonix-price--tier' );
				[ '--escalonix-main', '--escalonix-accent' ].forEach( function ( v ) { el.style.setProperty( v, getComputedStyle( box ).getPropertyValue( v ) ); } );
			} );
		}
		function update() {
			var q = input ? Math.max( 1, parseInt( input.value, 10 ) || 1 ) : 1;
			paintPrice( q );
			tiers.forEach( function ( el ) {
				var min = +el.getAttribute( 'data-min' ), max = +el.getAttribute( 'data-max' ), on = q >= min && ( 0 === max || q <= max );
				el.classList.toggle( 'is-active', on );
				if ( el.hasAttribute( 'aria-pressed' ) ) { el.setAttribute( 'aria-pressed', on ? 'true' : 'false' ); }
			} );
			if ( ! hint ) { return; }
			var n = next( q ), cur = tierFor( q );
			if ( n ) {
				hint.textContent = d.hintNext.replace( '{qty}', n.min - q ).replace( '{price}', fmt( unit( base, n ), d.format ) ).replace( '{discount}', pctText( pct( base, n ), d.format ) );
			} else if ( cur ) {
				hint.textContent = d.hintBest.replace( '{price}', fmt( unit( base, cur ), d.format ) );
			} else { hint.textContent = ''; }
		}
		function pick( el ) {
			if ( ! d.clickQty || ! input ) { return; }
			input.value = el.getAttribute( 'data-min' );
			$( input ).trigger( 'change' );
			update();
		}
		tiers.forEach( function ( el ) {
			if ( ! el.hasAttribute( 'role' ) ) { return; }
			el.addEventListener( 'click', function () { pick( el ); } );
			el.addEventListener( 'keydown', function ( e ) { if ( 'Enter' === e.key || ' ' === e.key ) { e.preventDefault(); pick( el ); } } );
		} );
		if ( input ) { input.addEventListener( 'input', update ); input.addEventListener( 'change', update ); }
		if ( form ) {
			$( form ).on( 'found_variation', function ( e, v ) { if ( v && v.display_price ) { base = +v.display_price; reprice(); setTimeout( update, 30 ); } } );
			$( form ).on( 'reset_data', function () { base = d.base; reprice(); update(); } );
		}
		$( document.body ).on( 'click', '.plus, .minus', function () { setTimeout( update, 0 ); } );
		update();
	}

	function init( root ) {
		( root || document ).querySelectorAll( '.escalonix[data-escalonix]' ).forEach( function ( box ) {
			if ( box.getAttribute( 'data-escalonix-ready' ) ) { return; }
			box.setAttribute( 'data-escalonix-ready', '1' );
			setup( box );
		} );
	}
	/* Para la vista previa de Ajustes, que vuelve a dibujar el bloque. */
	window.escalonixInit = init;
	$( function () { init(); } );
}( jQuery ) );
