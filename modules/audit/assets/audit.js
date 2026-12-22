/**
 * Tidy SEO · Auditoría: empuja la pasada en marcha (una tanda por
 * petición) y filtra las tablas.
 */
( function () {
	'use strict';
	var cfg = window.seosAudit;
	if ( ! cfg ) return;

	function fmt( s ) {
		var args = Array.prototype.slice.call( arguments, 1 );
		return s.replace( /%(\d)\$d/g, function ( m, n ) { return args[ n - 1 ]; } );
	}

	/* Filtro: oculta filas y grupos sin coincidencias. */
	var filtro = document.querySelector( '.seos-audit-filtro' );
	function filtrar() {
		var q = filtro.value.toLowerCase().trim();
		document.querySelectorAll( '[data-filtro]' ).forEach( function ( tr ) {
			tr.hidden = q !== '' && tr.textContent.toLowerCase().indexOf( q ) === -1;
		} );
		document.querySelectorAll( '.seos-audit-grupo' ).forEach( function ( g ) {
			var visibles = g.querySelectorAll( '[data-filtro]:not([hidden])' ).length;
			g.hidden = q !== '' && ! visibles;
			if ( q !== '' && visibles ) g.open = true;
		} );
	}
	if ( filtro ) {
		filtro.addEventListener( 'input', filtrar );
		if ( filtro.value ) filtrar();
	}

	/* Pasada en marcha. */
	var caja = document.querySelector( '[data-seos-audit-progress]' );
	if ( ! cfg.running || ! caja ) return;
	var barra = caja.querySelector( '.seos-audit-barra span' );
	var texto = caja.querySelector( 'p' );

	function paso() {
		var body = new FormData();
		body.append( 'action', 'seos_audit_tick' );
		body.append( 'nonce', cfg.nonce );
		fetch( cfg.ajax, { method: 'POST', credentials: 'same-origin', body: body } )
			.then( function ( r ) { return r.json(); } )
			.then( function ( res ) {
				var d = res && res.data;
				if ( ! d ) throw new Error();
				if ( d.status !== 'running' ) {
					texto.textContent = cfg.t.acabando;
					window.location.reload();
					return;
				}
				var pct = d.total ? Math.round( 100 * d.done / d.total ) : 0;
				barra.style.width = pct + '%';
				texto.textContent = fmt( cfg.t.revisando, d.done, d.total ) + ' · ' + ( d.phase === 'enlaces' ? cfg.t.enlaces : cfg.t.sitemap );
				setTimeout( paso, 300 );
			} )
			.catch( function () { setTimeout( paso, 5000 ); } );
	}
	paso();
}() );
