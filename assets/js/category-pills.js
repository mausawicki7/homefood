( function () {
	'use strict';

	var params = new URLSearchParams( window.location.search );

	// "Ordenar por": WooCommerce le pone un aria-label en inglés traducido raro.
	var sorting = document.querySelector( '.woocommerce-ordering select.orderby' );
	if ( sorting ) {
		sorting.setAttribute( 'aria-label', 'Ordenar productos' );
	}

	var wrap = document.querySelector( '[data-hf-cat-pills]' );
	if ( ! wrap ) return;

	var current = params.get( 'product_cat' ) || '';
	var orderby = params.get( 'orderby' );

	wrap.querySelectorAll( '.hf-cat-pill' ).forEach( function ( pill ) {
		pill.classList.toggle( 'is-active', pill.getAttribute( 'data-cat' ) === current );

		// Al cambiar de categoría se mantiene el orden elegido.
		if ( orderby ) {
			var url = new URL( pill.href, window.location.href );
			url.searchParams.set( 'orderby', orderby );
			pill.href = url.toString();
		}
	} );
} )();
