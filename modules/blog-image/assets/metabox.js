/**
 * SEO Suite · Imagen del blog: caja del editor de posts. Elegir plantilla,
 * escribir los textos (la capa «título» sigue al título del post si no se
 * cambia), ver la imagen y generarla: se sube a Medios y, si se pide, queda
 * como imagen destacada (editor clásico y de bloques).
 */
( function () {
	'use strict';
	var cfg = window.seosBimg;
	var caja = document.querySelector( '[data-seos-bimg-caja]' );
	if ( ! cfg || ! caja || ! window.SeosBimg || ! ( cfg.plantillas || [] ).length ) return;
	var R = window.SeosBimg;

	var selEl    = caja.querySelector( '[data-seos-bimg-sel]' );
	var textosEl = caja.querySelector( '[data-seos-bimg-textos]' );
	var oculto   = caja.querySelector( '[data-seos-bimg-valores]' );
	var canvas   = caja.querySelector( '[data-seos-bimg-canvas]' );
	var estado   = caja.querySelector( '[data-seos-bimg-estado]' );

	var guardado = cfg.guardado || {};
	var valores  = Object.assign( {}, guardado.valores || {} );
	var fondos   = {};
	var imagenes = {};
	var porId    = {};
	( cfg.recursos || [] ).forEach( function ( r ) { porId[ r.id ] = r; } );

	cfg.plantillas.forEach( function ( p ) {
		var o = document.createElement( 'option' );
		o.value = p.id;
		o.textContent = p.nombre;
		selEl.appendChild( o );
	} );
	if ( guardado.plantilla && cfg.plantillas.some( function ( p ) { return p.id === guardado.plantilla; } ) ) selEl.value = guardado.plantilla;

	function plantilla() {
		return cfg.plantillas.filter( function ( p ) { return p.id === selEl.value; } )[ 0 ] || cfg.plantillas[ 0 ];
	}

	/* Título del post, en el editor clásico o en el de bloques. */
	function tituloPost() {
		var t = document.getElementById( 'title' );
		if ( t ) return t.value;
		try { return window.wp.data.select( 'core/editor' ).getEditedPostAttribute( 'title' ) || ''; } catch ( e ) { return ''; }
	}

	/* Un campo por capa que se puede cambiar (las fijas no). */
	function pintarCampos() {
		textosEl.innerHTML = '';
		plantilla().capas.forEach( function ( c ) {
			if ( c.origen === 'fijo' ) return;
			if ( c.tipo === 'imagen' ) { textosEl.appendChild( selectorImagen( c ) ); return; }
			var p = document.createElement( 'p' );
			var lab = document.createElement( 'label' );
			var fuerte = document.createElement( 'strong' );
			fuerte.textContent = c.nombre;
			lab.appendChild( fuerte );
			lab.appendChild( document.createElement( 'br' ) );
			var ta = document.createElement( 'textarea' );
			ta.rows = c.origen === 'titulo' ? 2 : 2;
			ta.className = 'widefat';
			ta.value = valores[ c.id ] || '';
			ta.placeholder = c.origen === 'titulo' ? ( tituloPost() || c.texto ) : c.texto;
			ta.dataset.capa = c.id;
			lab.appendChild( ta );
			p.appendChild( lab );
			if ( c.origen === 'titulo' ) {
				var d = document.createElement( 'span' );
				d.className = 'description';
				d.textContent = ' Vacío: usa el título del post.';
				p.appendChild( d );
			}
			textosEl.appendChild( p );
		} );
		guardarOculto();
	}

	function guardarOculto() {
		var p = plantilla(), v = {};
		p.capas.forEach( function ( c ) { if ( valores[ c.id ] ) v[ c.id ] = valores[ c.id ]; } );
		oculto.value = JSON.stringify( v );
	}

	var pend = false;
	function pintar() {
		if ( pend ) return;
		pend = true;
		requestAnimationFrame( function () {
			pend = false;
			var p = plantilla();
			R.dibujar( canvas, p, R.textosDe( p, valores, tituloPost() ), fondos[ p.id ] || null, imagenes );
		} );
	}

	function preparar() {
		var p = plantilla();
		var fondo = fondos[ p.id ] !== undefined ? Promise.resolve( fondos[ p.id ] ) : R.cargarFondo( p.fondo_url ).then( function ( img ) { fondos[ p.id ] = img; return img; } );
		return Promise.all( [ fondo, recargarImagenes( true ) ] ).then( function () { return R.asegurarFuentes( p ); } ).then( pintar );
	}


	/* Las imágenes de las capas, según lo elegido en el post. */
	function recargarImagenes( sinPintar ) {
		return R.imagenesDe( plantilla(), valores, cfg.recursos ).then( function ( m ) {
			imagenes = m;
			if ( ! sinPintar ) pintar();
		} );
	}

	/* Rejilla de recursos para una capa de imagen: plegada, con la elegida
	 * en el resumen. */
	function selectorImagen( c ) {
		var det = document.createElement( 'details' );
		det.className = 'seos-bimg-elegir';
		var sum = document.createElement( 'summary' );
		var actual = function () {
			var r = porId[ R.recursoDe( c, valores ) ];
			sum.textContent = c.nombre + ': ' + ( r ? r.nombre : cfg.t.sinRecurso );
		};
		actual();
		det.appendChild( sum );
		var rej = document.createElement( 'div' );
		rej.className = 'seos-bimg-rejilla';
		( cfg.recursos || [] ).forEach( function ( r ) {
			var b = document.createElement( 'button' );
			b.type = 'button';
			b.title = r.nombre;
			b.setAttribute( 'aria-label', r.nombre );
			b.className = R.recursoDe( c, valores ) === r.id ? 'is-sel' : '';
			var img = document.createElement( 'img' );
			img.src = r.url;
			img.alt = '';
			img.loading = 'lazy';
			b.appendChild( img );
			b.addEventListener( 'click', function () {
				valores[ c.id ] = r.id;
				rej.querySelectorAll( 'button' ).forEach( function ( x ) { x.className = ''; } );
				b.className = 'is-sel';
				actual();
				guardarOculto();
				recargarImagenes();
			} );
			rej.appendChild( b );
		} );
		det.appendChild( rej );
		return det;
	}

	textosEl.addEventListener( 'input', function ( e ) {
		var id = e.target.dataset.capa;
		if ( ! id ) return;
		valores[ id ] = e.target.value;
		guardarOculto();
		pintar();
	} );
	selEl.addEventListener( 'change', function () { pintarCampos(); preparar(); } );

	/* El título se sigue en directo (clásico: el campo; bloques: la tienda). */
	var tit = document.getElementById( 'title' );
	if ( tit ) tit.addEventListener( 'input', function () { pintarCampos(); pintar(); } );
	if ( window.wp && window.wp.data && window.wp.data.subscribe ) {
		var ultimo = tituloPost();
		window.wp.data.subscribe( function () {
			var t = tituloPost();
			if ( t !== ultimo ) { ultimo = t; pintar(); }
		} );
	}

	/* ── Generar ────────────────────────────────────────────── */
	caja.addEventListener( 'click', function ( e ) {
		var btn = e.target.closest( '[data-seos-bimg-generar]' );
		if ( ! btn ) return;
		var destacar = btn.dataset.seosBimgGenerar === '1';
		var p = plantilla();
		var botones = caja.querySelectorAll( '[data-seos-bimg-generar]' );
		botones.forEach( function ( b ) { b.disabled = true; } );
		estado.textContent = cfg.t.generando;

		var textos = R.textosDe( p, valores, tituloPost() );
		var principal = p.capas.filter( function ( c ) { return c.origen === 'titulo'; } )[ 0 ] || p.capas[ 0 ];
		var alt = String( ( principal && textos[ principal.id ] ) || tituloPost() || p.nombre ).replace( /\*/g, '' ).replace( /\s+/g, ' ' ).trim();

		R.dibujar( canvas, p, textos, fondos[ p.id ] || null, imagenes );
		R.exportar( canvas, p.formato ).then( function ( blob ) {
			var body = new FormData();
			body.append( 'action', 'seos_bimg_subir' );
			body.append( 'nonce', cfg.nonce );
			body.append( 'post', cfg.post );
			body.append( 'plantilla', p.id );
			body.append( 'valores', oculto.value );
			body.append( 'alt', alt );
			body.append( 'nombre', tituloPost() || alt );
			body.append( 'destacar', destacar ? '1' : '' );
			body.append( 'imagen', blob, 'imagen' );
			return fetch( cfg.ajax, { method: 'POST', credentials: 'same-origin', body: body } );
		} )
			.then( function ( r ) { return r.json(); } )
			.then( function ( res ) {
				if ( ! res || ! res.success ) throw new Error( res && res.data && res.data.msg || cfg.t.error );
				estado.textContent = destacar ? cfg.t.destacada : cfg.t.lista;
				if ( res.data.editar ) {
					var a = document.createElement( 'a' );
					a.href = res.data.editar;
					a.target = '_blank';
					a.textContent = ' ' + cfg.t.ver;
					estado.appendChild( a );
				}
				if ( destacar ) ponerDestacada( res.data );
			} )
			.catch( function ( err ) { estado.textContent = err.message || cfg.t.error; } )
			.then( function () { botones.forEach( function ( b ) { b.disabled = false; } ); } );
	} );

	/* Refrescar la caja «Imagen destacada» sin recargar. */
	function ponerDestacada( d ) {
		var clasica = document.querySelector( '#postimagediv .inside' );
		if ( clasica && d.caja ) { clasica.innerHTML = d.caja; return; }
		try { window.wp.data.dispatch( 'core/editor' ).editPost( { featured_media: d.id } ); } catch ( e ) {}
	}

	pintarCampos();
	R.cargarFuentes( cfg.fuentes ).then( preparar );
	if ( document.fonts ) document.fonts.addEventListener( 'loadingdone', pintar );
} )();
