/**
 * Tidy SEO · Enlaces por palabra clave: el botón «Enlazar».
 *
 * El enlace se añade en el servidor, sobre el texto GUARDADO. Si es la
 * página que se está editando (data-reload), antes se comprueba que no haya
 * cambios sin guardar —si los hubiera, al guardar se pisaría el enlace— y
 * después se recarga el editor para que se vea.
 */
( function () {
	'use strict';
	var cfg = window.seosKwLinks;
	if ( ! cfg ) return;

	function hayCambios() {
		try {
			return !! ( window.wp && wp.autosave && wp.autosave.server && wp.autosave.server.postChanged() );
		} catch ( e ) {
			return false;
		}
	}

	/* «Descartar»: no se vuelve a proponer ese enlace. */
	document.addEventListener( 'click', function ( e ) {
		var b = e.target.closest( '[data-seos-kw-dismiss]' );
		if ( ! b ) return;
		var item = b.closest( '.seos-kw-item' );
		b.disabled = true;
		var body = new FormData();
		body.append( 'action', 'seos_ilc_kw_dismiss' );
		body.append( 'nonce', cfg.nonce );
		body.append( 'source', b.getAttribute( 'data-source' ) );
		body.append( 'target', b.getAttribute( 'data-target' ) );
		fetch( cfg.ajax, { method: 'POST', credentials: 'same-origin', body: body } )
			.then( function ( r ) { return r.json(); } )
			.then( function ( res ) {
				if ( ! res || ! res.success ) throw new Error();
				if ( item ) item.remove();
			} )
			.catch( function () { b.disabled = false; } );
	} );

	document.addEventListener( 'click', function ( e ) {
		var b = e.target.closest( '[data-seos-kw-link]' );
		if ( ! b ) return;
		var item = b.closest( '.seos-kw-item' );
		var msg  = item ? item.querySelector( '.seos-kw-msg' ) : null;
		var recargar = b.hasAttribute( 'data-reload' );

		if ( recargar && hayCambios() ) {
			if ( msg ) { msg.textContent = cfg.t.guardaAntes; msg.className = 'seos-kw-msg is-error'; }
			return;
		}

		b.disabled = true;
		b.textContent = cfg.t.enlazando;
		var body = new FormData();
		body.append( 'action', 'seos_ilc_kw_link' );
		body.append( 'nonce', cfg.nonce );
		body.append( 'source', b.getAttribute( 'data-source' ) );
		body.append( 'target', b.getAttribute( 'data-target' ) );
		fetch( cfg.ajax, { method: 'POST', credentials: 'same-origin', body: body } )
			.then( function ( r ) { return r.json(); } )
			.then( function ( res ) {
				if ( ! res || ! res.success ) throw new Error( res && res.data && res.data.message ? res.data.message : '' );
				b.textContent = '✓ ' + cfg.t.hecho;
				if ( item ) item.classList.add( 'is-hecho' );
				if ( recargar ) {
					if ( msg ) { msg.textContent = cfg.t.recargando; msg.className = 'seos-kw-msg'; }
					/* Sin el aviso de «cambios sin guardar» de WordPress: no los hay. */
					window.onbeforeunload = null;
					if ( window.jQuery ) jQuery( window ).off( 'beforeunload' );
					setTimeout( function () { window.location.reload(); }, 600 );
				}
			} )
			.catch( function ( err ) {
				b.disabled = false;
				b.textContent = cfg.t.error;
				if ( msg ) { msg.textContent = err.message; msg.className = 'seos-kw-msg is-error'; }
			} );
	} );
}() );
