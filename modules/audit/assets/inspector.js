/**
 * Tidy SEO · Inspector de la barra de admin.
 *
 * Pinta un panel lateral con lo que decidió la suite para esta página (va
 * en la propia página como JSON) y, al abrirlo, pide la comprobación en
 * vivo. Todo se pinta como texto.
 */
( function () {
	'use strict';
	var cfg = window.seosInspector;
	if ( ! cfg ) return;
	var t = cfg.t;
	var d = null;
	var panel = null;
	var vivo  = null;

	/* Los datos y la barra de admin pueden ir después de este script en el
	 * HTML (depende del tema y de la versión de WordPress): se leen al
	 * abrir, no al cargar. */
	function datos() {
		if ( d ) return d;
		var json = document.getElementById( 'seos-insp-data' );
		if ( json ) d = JSON.parse( json.textContent );
		return d;
	}

	function el( tag, attrs, kids ) {
		var n = document.createElement( tag );
		Object.keys( attrs || {} ).forEach( function ( k ) {
			var v = attrs[ k ];
			if ( v === null || v === undefined || v === false ) return;
			if ( k === 'text' ) n.textContent = v;
			else if ( k === 'class' ) n.className = v;
			else if ( k.indexOf( 'on' ) === 0 ) n.addEventListener( k.slice( 2 ), v );
			else n.setAttribute( k, v );
		} );
		( kids || [] ).forEach( function ( c ) {
			if ( c === null || c === undefined || c === false ) return;
			n.appendChild( typeof c === 'string' ? document.createTextNode( c ) : c );
		} );
		return n;
	}

	function issues( list ) {
		if ( ! list || ! list.length ) return el( 'p', { 'class': 'seos-insp-ok', text: '✓ ' + t.sinProblemas } );
		return el( 'ul', { 'class': 'seos-insp-issues' }, list.map( function ( i ) {
			return el( 'li', { 'class': i.nivel === 'error' ? 'is-error' : 'is-aviso', text: i.msg } );
		} ) );
	}

	function seccion( titulo, kids ) {
		return el( 'section', { 'class': 'seos-insp-sec' }, [ el( 'h3', { text: titulo } ) ].concat( kids ) );
	}

	function fila( label, valor, nota, clase ) {
		return el( 'div', { 'class': 'seos-insp-fila' + ( clase ? ' ' + clase : '' ) }, [
			el( 'div', { 'class': 'seos-insp-label', text: label } ),
			el( 'div', { 'class': 'seos-insp-valor' }, [ valor === '' ? el( 'em', { text: t.vacio } ) : valor ] ),
			nota ? el( 'div', { 'class': 'seos-insp-nota', text: nota } ) : null,
		] );
	}

	function construir() {
		var pills = [];
		d.meta.forEach( function ( m ) { if ( m.noindex ) pills.push( el( 'span', { 'class': 'seos-insp-pill is-mal', text: t.noindex } ) ); } );
		if ( d.sitemap !== null ) pills.push( el( 'span', { 'class': 'seos-insp-pill ' + ( d.sitemap ? 'is-bien' : '' ), text: d.sitemap ? t.enSitemap : t.noSitemap } ) );
		if ( d.audit ) pills.push( el( 'span', { 'class': 'seos-insp-pill', text: t.ultima.replace( '%s', d.audit.when ) } ) );

		var decide = d.meta.map( function ( m ) {
			var nota = [];
			if ( m.src ) nota.push( t.fuente + ' ' + m.src );
			if ( m.len ) nota.push( m.len + ' ' + t.car );
			if ( m.self === true ) nota.push( '✓ ' + t.esta );
			if ( m.self === false ) nota.push( '⚠ ' + t.otra );
			return fila( m.label, m.v, nota.join( ' · ' ), m.self === false ? 'is-aviso' : '' );
		} );

		var redes = [ fila( 'og:title', d.og.title ), fila( 'og:description', d.og.desc ) ];
		if ( d.og.image ) redes.push( el( 'img', { 'class': 'seos-insp-og', src: d.og.image, alt: '' } ) );
		else redes.push( fila( 'og:image', '' ) );

		vivo = el( 'div', { 'class': 'seos-insp-vivo' } );

		var acciones = el( 'div', { 'class': 'seos-insp-acciones' }, Object.keys( d.links ).map( function ( k ) {
			var fuera = k === 'google' || k === 'pagespeed';
			return el( 'a', { href: d.links[ k ], target: fuera ? '_blank' : null, rel: fuera ? 'noopener' : null, text: t.acciones[ k ] || k } );
		} ) );

		var kids = [
			el( 'header', { 'class': 'seos-insp-cab' }, [
				el( 'div', {}, [ el( 'strong', { text: t.titulo } ), el( 'div', { 'class': 'seos-insp-ruta', text: d.path + ' · ' + d.context } ) ] ),
				el( 'button', { type: 'button', 'class': 'seos-insp-cerrar', 'aria-label': t.cerrar, text: '×', onclick: cerrar } ),
			] ),
			pills.length ? el( 'div', { 'class': 'seos-insp-pills' }, pills ) : null,
			d.standby ? el( 'p', { 'class': 'seos-insp-standby', text: t.standby } ) : null,
			acciones,
			seccion( t.google, [ vivo ] ),
			seccion( t.decide, decide ),
			seccion( t.redes, redes ),
		];

		panel = el( 'aside', { 'class': 'seos-insp', role: 'dialog', 'aria-label': t.titulo }, kids );
		document.body.appendChild( panel );
	}

	function comprobar() {
		vivo.replaceChildren( el( 'p', { 'class': 'seos-insp-gris', text: t.comprobando } ) );
		var body = new FormData();
		body.append( 'action', 'seos_audit_url' );
		body.append( 'nonce', cfg.nonce );
		body.append( 'url', d.url );
		fetch( cfg.ajax, { method: 'POST', credentials: 'same-origin', body: body } )
			.then( function ( r ) { return r.json(); } )
			.then( function ( res ) {
				if ( ! res || ! res.success ) throw new Error( res && res.data && res.data.msg ? res.data.msg : '' );
				pintarVivo( res.data );
			} )
			.catch( function ( e ) {
				vivo.replaceChildren( el( 'p', { 'class': 'seos-insp-mal', text: t.error + ( e.message ? ': ' + e.message : '' ) } ) );
			} );
	}

	function cuenta( lista, nombre ) {
		var n = ( lista || [] ).length;
		return el( 'li', { 'class': n === 1 ? '' : 'is-aviso' }, [ el( 'b', { text: String( n ) } ), ' ' + nombre ] );
	}

	function pintarVivo( v ) {
		var kids = [
			el( 'p', { 'class': 'seos-insp-http ' + ( v.code === 200 ? 'is-bien' : 'is-mal' ) }, [
				el( 'b', { text: v.code ? 'HTTP ' + v.code : ( v.error || '—' ) } ),
				v.location ? ' → ' + v.location : '',
				' · ' + v.ms + ' ms',
			] ),
		];
		if ( v.code === 200 ) {
			kids.push( el( 'ul', { 'class': 'seos-insp-tags', 'aria-label': t.etiquetas }, [
				cuenta( v.titles, '<title>' ),
				cuenta( v.descs, 'meta description' ),
				cuenta( v.robots, 'meta robots' + ( v.robots.length ? ' (' + v.robots.join( ' | ' ) + ')' : '' ) ),
				cuenta( v.canonicals, 'canonical' ),
				cuenta( v.h1, 'H1' + ( v.h1.length ? ' (' + v.h1[ 0 ] + ')' : '' ) ),
				el( 'li', {}, [ el( 'b', { text: String( v.schema ? v.schema.n : 0 ) } ), ' ' + t.bloques + ( v.schema && v.schema.types.length ? ' (' + v.schema.types.join( ', ' ) + ')' : '' ) ] ),
				el( 'li', {}, [ el( 'b', { text: String( v.links ) } ), ' ' + t.enlacesInt ] ),
			] ) );
			if ( v.xrobots ) kids.push( el( 'p', { 'class': 'seos-insp-gris', text: 'X-Robots-Tag: ' + v.xrobots } ) );
		}
		kids.push( issues( v.issues ) );
		kids.push( el( 'button', { type: 'button', 'class': 'seos-insp-btn', text: t.repetir, onclick: comprobar } ) );
		vivo.replaceChildren.apply( vivo, kids );
	}

	function abrir() {
		if ( ! datos() ) return;
		if ( ! panel ) { construir(); comprobar(); }
		panel.hidden = false;
		document.documentElement.classList.add( 'seos-insp-abierto' );
	}
	function cerrar() {
		if ( panel ) panel.hidden = true;
		document.documentElement.classList.remove( 'seos-insp-abierto' );
		if ( window.location.hash === '#seos-inspect' ) history.replaceState( null, '', window.location.pathname + window.location.search );
	}

	/* Delegado en el documento: vale aunque la barra se pinte después. */
	document.addEventListener( 'click', function ( e ) {
		if ( ! e.target.closest || ! e.target.closest( '#wp-admin-bar-seos-inspector > a' ) ) return;
		e.preventDefault();
		if ( panel && ! panel.hidden ) cerrar(); else abrir();
	} );
	document.addEventListener( 'keydown', function ( e ) { if ( e.key === 'Escape' && panel && ! panel.hidden ) cerrar(); } );
	window.addEventListener( 'hashchange', function () { if ( window.location.hash === '#seos-inspect' ) abrir(); } );
	function alCargar() { if ( window.location.hash === '#seos-inspect' ) abrir(); }
	if ( document.readyState === 'loading' ) document.addEventListener( 'DOMContentLoaded', alCargar );
	else alCargar();
}() );
