/**
 * SEO Suite · Imagen del blog: editor de plantillas. La barra (nombre,
 * medidas, guardar), las capas (en la lista, la de arriba es la que queda
 * delante), el lienzo (arrastrar para mover, tirador para el ancho, flechas
 * para afinar, Supr para quitar, Esc para soltar) y el inspector: la
 * plantilla si no hay capa elegida, o las propiedades de la capa. Todo se
 * dibuja con SeosBimg.dibujar, igual que al exportar.
 */
( function () {
	'use strict';
	var cfg = window.seosBimg;
	var raiz = document.querySelector( '[data-seos-bimg-editor]' );
	if ( ! cfg || ! raiz || ! window.SeosBimg ) return;
	var R = window.SeosBimg;

	var $ = function ( s, el ) { return ( el || raiz ).querySelector( s ); };
	var $$ = function ( s, el ) { return Array.prototype.slice.call( ( el || raiz ).querySelectorAll( s ) ); };

	var canvas     = $( '[data-seos-bimg-canvas]' );
	var lienzo     = $( '[data-seos-bimg-lienzo]' );
	var mesa       = $( '[data-sbe-mesa]' );
	var ui         = $( '[data-seos-bimg-ui]' );
	var estado     = $( '[data-seos-bimg-estado]' );
	var props      = $( '[data-seos-bimg-props]' );
	var panelPlant = $( '[data-seos-bimg-plantilla-panel]' );
	var listaCapas = $( '[data-seos-bimg-lista-capas]' );
	var btnGuardar = $( '[data-seos-bimg-guardar]' );

	var familias = ( cfg.fuentes || [] ).map( function ( f ) { return f.familia; } );
	var recursosPorId = {};
	( cfg.recursos || [] ).forEach( function ( r ) { recursosPorId[ r.id ] = r; } );

	var P = cfg.plantilla ? JSON.parse( JSON.stringify( cfg.plantilla ) ) : {
		id: '', nombre: '', ancho: 1200, alto: 630, formato: 'webp',
		fondo_url: '', fondo_id: 0, fondo_tipo: '', fondo_color: '', capas: []
	};
	if ( P.fondo_color === undefined ) P.fondo_color = '';
	if ( ! P.capas.length && ! cfg.plantilla ) {
		P.capas.push( nuevaCapa( {
			nombre: 'Título', origen: 'titulo', x: 80, y: Math.round( P.alto / 2 ), ancla: 'centro',
			ancho: 560, peso: 700, tam: 56, tam_min: 34, lineas_max: 3
		} ) );
	}
	var sel = '';
	var fondo = null;
	var imagenes = {};
	var sucio = false;

	function nuevaCapa( extra ) {
		var c = Object.assign( {}, cfg.base, extra || {} );
		c.id = 'c' + Math.random().toString( 36 ).slice( 2, 8 );
		if ( ! extra || ! extra.familia ) c.familia = familias[ 0 ] || 'Arial';
		if ( ! c.nombre ) c.nombre = ( c.tipo === 'imagen' ? cfg.t.imagen : cfg.t.texto ) + ' ' + ( P.capas.length + 1 );
		return c;
	}
	function capa( id ) { return P.capas.filter( function ( c ) { return c.id === id; } )[ 0 ]; }
	function marcar() {
		sucio = true;
		btnGuardar.classList.add( 'is-sucio' );
		estado.textContent = '';
	}

	/* ── Dibujo ─────────────────────────────────────────────── */

	/* Texto de prueba de cada capa (en el post saldrá el de verdad). */
	function textosPrueba() {
		var t = {};
		P.capas.forEach( function ( c ) {
			if ( c.tipo === 'imagen' ) return;
			if ( c.origen === 'titulo' ) t[ c.id ] = c.texto || cfg.t.ejemplo;
			else t[ c.id ] = c.texto || c.nombre;
		} );
		return t;
	}

	var pendiente = false;
	function pintar() {
		if ( pendiente ) return;
		pendiente = true;
		requestAnimationFrame( function () {
			pendiente = false;
			pintarCajas( R.dibujar( canvas, P, textosPrueba(), fondo, imagenes ) );
		} );
	}

	/* Un marco por capa encima del canvas, en % para que siga al escalado. */
	function pintarCajas( cajas ) {
		ui.innerHTML = '';
		P.capas.forEach( function ( c ) {
			var k = cajas[ c.id ];
			if ( ! k ) return;
			var d = document.createElement( 'div' );
			d.className = 'seos-bimg-marco' + ( c.id === sel ? ' is-sel' : '' ) + ( c.tras ? ' is-flujo' : '' );
			d.tabIndex = 0;
			d.setAttribute( 'role', 'button' );
			d.setAttribute( 'aria-label', c.nombre );
			d.dataset.id = c.id;
			d.style.left = ( k.x / P.ancho * 100 ) + '%';
			d.style.top = ( k.y / P.alto * 100 ) + '%';
			d.style.width = ( k.w / P.ancho * 100 ) + '%';
			d.style.height = ( k.h / P.alto * 100 ) + '%';
			var etq = document.createElement( 'span' );
			etq.className = 'seos-bimg-marco-etq';
			etq.textContent = c.nombre + ( k.imagen ? '  ' + c.ancho + ' × ' + c.alto : '  ' + k.tam + ' px' );
			d.appendChild( etq );
			var tir = document.createElement( 'span' );
			tir.className = 'seos-bimg-tirador';
			tir.dataset.tirador = '1';
			d.appendChild( tir );
			ui.appendChild( d );
		} );
	}

	/* El lienzo cabe entero en la mesa (de ancho y de alto) y se indica el zoom. */
	function ajustarLienzo() {
		var ratio = P.ancho / P.alto;
		var anchoLibre = mesa.clientWidth - 80;
		var altoLibre = mesa.clientHeight - 96;
		var w = Math.max( 120, Math.min( anchoLibre, altoLibre * ratio ) );
		lienzo.style.width = Math.round( w ) + 'px';
		lienzo.style.aspectRatio = P.ancho + ' / ' + P.alto;
		$( '[data-sbe-zoom]' ).textContent = Math.round( w / P.ancho * 100 ) + ' %';
		$( '[data-sbe-medida]' ).textContent = P.ancho + ' × ' + P.alto + '  ' + ( { webp: 'WebP', jpeg: 'JPG', png: 'PNG' }[ P.formato ] || '' );
		$$( '[data-medida]' ).forEach( function ( b ) { b.classList.toggle( 'is-sel', b.dataset.medida === P.ancho + '×' + P.alto ); } );
	}
	window.addEventListener( 'resize', ajustarLienzo );

	/* ── Arrastrar, ancho, teclado y deseleccionar ──────────── */

	var arr = null;
	ui.addEventListener( 'pointerdown', function ( e ) {
		var m = e.target.closest( '.seos-bimg-marco' );
		if ( ! m ) { seleccionar( '' ); return; }
		e.preventDefault();
		seleccionar( m.dataset.id );
		var c = capa( m.dataset.id );
		arr = { c: c, x0: e.clientX, y0: e.clientY, cx: c.x, cy: c.y, ancho: c.ancho, alto: c.alto, tirador: !! e.target.dataset.tirador };
		ui.setPointerCapture( e.pointerId );
	} );
	ui.addEventListener( 'pointermove', function ( e ) {
		if ( ! arr ) return;
		var esc = P.ancho / lienzo.clientWidth;
		var dx = Math.round( ( e.clientX - arr.x0 ) * esc );
		var dy = Math.round( ( e.clientY - arr.y0 ) * esc );
		if ( arr.tirador && arr.c.tipo === 'imagen' ) {
			/* Imagen: el tirador cambia el tamaño sin deformarla. */
			arr.c.ancho = Math.max( 10, arr.ancho + dx );
			arr.c.alto = Math.max( 10, Math.round( arr.alto * arr.c.ancho / arr.ancho ) );
		} else if ( arr.tirador ) {
			arr.c.ancho = Math.max( 20, Math.min( P.ancho, arr.ancho + dx ) );
		} else {
			arr.c.x = arr.cx + dx;
			if ( ! arr.c.tras ) arr.c.y = arr.cy + dy; // las que van debajo de otra solo se mueven en horizontal
		}
		marcar();
		rellenarProps();
		pintar();
	} );
	ui.addEventListener( 'pointerup', function () { arr = null; } );
	mesa.addEventListener( 'pointerdown', function ( e ) { if ( e.target === mesa ) seleccionar( '' ); } );

	ui.addEventListener( 'keydown', function ( e ) {
		var c = capa( sel );
		if ( ! c ) return;
		if ( e.key === 'Delete' || e.key === 'Backspace' ) { e.preventDefault(); borrarCapa(); return; }
		if ( ! /^Arrow/.test( e.key ) ) return;
		e.preventDefault();
		var paso = e.shiftKey ? 10 : 1;
		if ( e.key === 'ArrowLeft' ) c.x -= paso;
		if ( e.key === 'ArrowRight' ) c.x += paso;
		if ( ! c.tras && e.key === 'ArrowUp' ) c.y -= paso;
		if ( ! c.tras && e.key === 'ArrowDown' ) c.y += paso;
		marcar();
		rellenarProps();
		pintar();
		requestAnimationFrame( function () { var m = ui.querySelector( '[data-id="' + c.id + '"]' ); if ( m ) m.focus(); } );
	} );
	document.addEventListener( 'keydown', function ( e ) {
		if ( e.key !== 'Escape' || ! sel ) return;
		if ( /^(INPUT|TEXTAREA|SELECT)$/.test( document.activeElement.tagName ) ) { document.activeElement.blur(); return; }
		seleccionar( '' );
	} );

	/* ── Capas ──────────────────────────────────────────────── */

	function seleccionar( id ) {
		sel = id;
		pintarLista();
		rellenarProps();
		pintar();
	}

	function origenTexto( c ) {
		if ( c.tipo === 'imagen' ) {
			var r = recursosPorId[ c.recurso ];
			return ( c.origen === 'manual' ? 'Se elige en cada post' : 'Fija' ) + ( r ? ' · ' + r.nombre : '' );
		}
		return { titulo: 'Título del post', manual: 'Se escribe en cada post', fijo: 'Texto fijo' }[ c.origen ] || '';
	}

	/* La lista va al revés que el dibujo: arriba, la capa que queda delante. */
	function pintarLista() {
		listaCapas.innerHTML = '';
		for ( var i = P.capas.length - 1; i >= 0; i-- ) {
			( function ( c, i ) {
				var li = document.createElement( 'li' );
				var fila = document.createElement( 'div' );
				fila.className = 'sbe-capa' + ( c.id === sel ? ' is-sel' : '' );
				fila.tabIndex = 0;
				fila.setAttribute( 'role', 'button' );
				fila.setAttribute( 'aria-pressed', c.id === sel ? 'true' : 'false' );
				fila.innerHTML = '<span class="dashicons ' + ( c.tipo === 'imagen' ? 'dashicons-format-image' : 'dashicons-editor-textcolor' ) + '" aria-hidden="true"></span>'
					+ '<span class="sbe-capa-txt"><b></b><small></small></span><span class="sbe-capa-acc"></span>';
				fila.querySelector( 'b' ).textContent = c.nombre;
				fila.querySelector( 'small' ).textContent = origenTexto( c );
				fila.addEventListener( 'click', function () { seleccionar( c.id ); } );
				fila.addEventListener( 'keydown', function ( e ) { if ( e.key === 'Enter' || e.key === ' ' ) { e.preventDefault(); seleccionar( c.id ); } } );
				var acc = fila.querySelector( '.sbe-capa-acc' );
				[ [ 'dashicons-arrow-up-alt2', 1, 'Traer adelante' ], [ 'dashicons-arrow-down-alt2', -1, 'Enviar atrás' ] ].forEach( function ( par ) {
					var b = document.createElement( 'button' );
					b.type = 'button';
					b.className = 'sbe-icono';
					b.title = par[ 2 ];
					b.setAttribute( 'aria-label', par[ 2 ] + ': ' + c.nombre );
					b.innerHTML = '<span class="dashicons ' + par[ 0 ] + '" aria-hidden="true"></span>';
					b.disabled = ( par[ 1 ] > 0 && i === P.capas.length - 1 ) || ( par[ 1 ] < 0 && i === 0 );
					b.addEventListener( 'click', function ( e ) { e.stopPropagation(); mover( i, i + par[ 1 ] ); } );
					acc.appendChild( b );
				} );
				li.appendChild( fila );
				listaCapas.appendChild( li );
			} )( P.capas[ i ], i );
		}
	}

	/* Cambiar el orden: si una capa queda por encima de la que la sigue
	 * («va debajo de»), deja de seguirla. */
	function mover( de, a ) {
		var c = P.capas.splice( de, 1 )[ 0 ];
		P.capas.splice( a, 0, c );
		P.capas.forEach( function ( x, i ) {
			if ( x.tras && P.capas.slice( 0, i ).every( function ( y ) { return y.id !== x.tras; } ) ) x.tras = '';
		} );
		marcar();
		seleccionar( sel );
	}

	function borrarCapa() {
		if ( ! sel || ! window.confirm( cfg.t.borrarCapa ) ) return;
		P.capas = P.capas.filter( function ( c ) { return c.id !== sel; } );
		P.capas.forEach( function ( c ) { if ( c.tras === sel ) c.tras = ''; } );
		marcar();
		seleccionar( '' );
	}

	$$( '[data-seos-bimg-nueva-capa]' ).forEach( function ( btn ) {
		btn.addEventListener( 'click', function () {
			var c;
			if ( btn.dataset.seosBimgNuevaCapa === 'imagen' ) {
				var w = Math.min( 430, Math.round( P.ancho * 0.4 ) ), h = Math.round( w * 330 / 430 );
				c = nuevaCapa( { tipo: 'imagen', origen: 'manual', recurso: ( cfg.recursos[ 0 ] || {} ).id || '', ancho: w, alto: h,
					x: P.ancho - w - 40, y: Math.round( ( P.alto - h ) / 2 ), sombra: true } );
			} else {
				var ult = P.capas.filter( function ( x ) { return x.tipo !== 'imagen'; } ).pop();
				c = nuevaCapa( ult ? { tras: ult.id, x: ult.x, ancho: ult.ancho, familia: ult.familia, tam: 28, tam_min: 20, lineas_max: 2, peso: 400 } : {} );
			}
			P.capas.push( c );
			marcar();
			seleccionar( c.id );
			if ( c.tipo === 'imagen' ) recargarImagenes();
		} );
	} );
	$( '[data-seos-bimg-borrar-capa]' ).addEventListener( 'click', borrarCapa );

	/* ── Inspector ──────────────────────────────────────────── */

	function hexDe( input ) {
		var out = input.parentNode.querySelector( 'output' );
		if ( out ) out.textContent = input.disabled ? '—' : input.value.toUpperCase();
	}

	function rellenarProps() {
		var c = capa( sel );
		props.hidden = ! c;
		panelPlant.hidden = !! c;
		if ( ! c ) return;

		$( '[data-sbe-capa-icono]' ).className = 'sbe-capa-tipo dashicons ' + ( c.tipo === 'imagen' ? 'dashicons-format-image' : 'dashicons-editor-textcolor' );

		/* «Va debajo de»: solo capas anteriores. */
		var tras = $( '[data-c="tras"]' );
		tras.innerHTML = '';
		var opt = document.createElement( 'option' );
		opt.value = '';
		opt.textContent = 'Ninguna (posición libre)';
		tras.appendChild( opt );
		P.capas.slice( 0, P.capas.indexOf( c ) ).forEach( function ( x ) {
			var o = document.createElement( 'option' );
			o.value = x.id;
			o.textContent = x.nombre;
			tras.appendChild( o );
		} );

		$$( '[data-solo]', props ).forEach( function ( el ) {
			var mio = el.dataset.solo === ( c.tipo || 'texto' );
			el.hidden = ! mio;
			$$( 'input, select, textarea', el ).forEach( function ( x ) { x.disabled = ! mio; } );
		} );
		$$( '[data-c]', props ).forEach( function ( el ) {
			var k = el.dataset.c;
			if ( el === document.activeElement ) return;
			if ( el.type === 'checkbox' ) el.checked = !! c[ k ];
			else if ( el.type === 'radio' ) el.checked = String( c[ k ] ) === el.value;
			else el.value = c[ k ] === undefined ? '' : c[ k ];
		} );

		if ( c.tipo === 'imagen' ) {
			$( '[data-etq-recurso]' ).textContent = c.origen === 'manual' ? 'Por defecto (se cambia en cada post)' : 'Imagen';
			var r = recursosPorId[ c.recurso ];
			var mini = $( '[data-sbe-recurso-mini]' );
			if ( r ) mini.src = r.url; else mini.removeAttribute( 'src' );
			var on = $( '[data-sbe-placa-on]' ), col = $( '[data-placa-color]' );
			on.checked = !! c.placa;
			col.value = c.placa || '#ffffff';
			col.disabled = ! c.placa;
			$( '[data-solo="imagen"] [data-c="relleno"]' ).disabled = ! c.placa;
			$( '[data-sbe-opacidad]' ).textContent = Math.round( ( c.opacidad === undefined ? 1 : c.opacidad ) * 100 ) + ' %';
		} else {
			$( '[data-etq-texto]' ).textContent = c.origen === 'titulo' ? 'Texto de prueba (en cada post, su título)' : c.origen === 'manual' ? 'Texto por defecto (se cambia en cada post)' : 'Texto';
			$( '[data-solo="texto"] [data-c="y"]' ).disabled = !! c.tras;
			$$( '[data-solo="texto"] [data-c="ancla"]' ).forEach( function ( x ) { x.disabled = !! c.tras; } );
			$( '[data-solo="texto"] [data-c="separacion"]' ).disabled = ! c.tras;
		}
		$$( 'input[type="color"]', props ).forEach( hexDe );
	}

	props.addEventListener( 'input', function ( e ) {
		var el = e.target, c = capa( sel );
		if ( ! c || ! el.dataset.c ) return;
		var k = el.dataset.c, v;
		if ( el.type === 'checkbox' ) v = el.checked;
		else if ( el.type === 'number' || el.type === 'range' ) v = el.value === '' ? 0 : parseFloat( el.value );
		else if ( k === 'peso' ) v = parseInt( el.value, 10 );
		else v = el.value;
		c[ k ] = v;
		marcar();
		if ( el.type === 'color' ) hexDe( el );
		if ( k === 'opacidad' ) $( '[data-sbe-opacidad]' ).textContent = Math.round( v * 100 ) + ' %';
		if ( k === 'nombre' || k === 'origen' || k === 'tras' || k === 'recurso' ) { pintarLista(); rellenarProps(); }
		if ( c.tipo === 'imagen' && ( k === 'recurso' || k === 'origen' ) ) { recargarImagenes(); return; }
		pintar();
	} );

	/* Placa detrás de una capa de imagen. */
	$( '[data-sbe-placa-on]' ).addEventListener( 'change', function ( e ) {
		var c = capa( sel );
		if ( ! c ) return;
		var col = $( '[data-placa-color]' );
		c.placa = e.target.checked ? col.value : '';
		if ( e.target.checked && ! c.relleno ) c.relleno = 16;
		marcar();
		rellenarProps();
		pintar();
	} );
	$( '[data-placa-color]' ).addEventListener( 'input', function ( e ) {
		var c = capa( sel );
		if ( ! c ) return;
		c.placa = e.target.value;
		hexDe( e.target );
		marcar();
		pintar();
	} );

	/* Lista de recursos para el selector. */
	( function () {
		var selR = $( '[data-c="recurso"]' );
		var o = document.createElement( 'option' );
		o.value = '';
		o.textContent = cfg.t.sinRecurso;
		selR.appendChild( o );
		( cfg.recursos || [] ).forEach( function ( r ) {
			var op = document.createElement( 'option' );
			op.value = r.id;
			op.textContent = r.nombre;
			selR.appendChild( op );
		} );
	} )();

	function recargarImagenes() {
		return R.imagenesDe( P, {}, cfg.recursos ).then( function ( m ) { imagenes = m; pintar(); } );
	}

	/* ── Plantilla: nombre, medidas, formato y fondo ────────── */

	$$( '[data-p]' ).forEach( function ( el ) {
		el.value = P[ el.dataset.p ];
		el.addEventListener( 'input', function () {
			var k = el.dataset.p;
			if ( el.type === 'number' ) {
				var n = parseInt( el.value, 10 );
				if ( ! n ) return;
				P[ k ] = Math.max( 100, Math.min( 4000, n ) );
			} else {
				P[ k ] = el.value;
			}
			marcar();
			ajustarLienzo();
			pintar();
		} );
	} );
	$$( '[data-p-radio]' ).forEach( function ( el ) {
		el.checked = el.value === P[ el.dataset.pRadio ];
		el.addEventListener( 'change', function () { P[ el.dataset.pRadio ] = el.value; marcar(); ajustarLienzo(); } );
	} );
	$$( '[data-medida]' ).forEach( function ( b ) {
		b.addEventListener( 'click', function () { medidas.apply( null, b.dataset.medida.split( '×' ).map( Number ) ); } );
	} );
	function medidas( w, h ) {
		P.ancho = w;
		P.alto = h;
		$( '[data-p="ancho"]' ).value = w;
		$( '[data-p="alto"]' ).value = h;
		marcar();
		ajustarLienzo();
		pintar();
	}

	var fondoEstado = $( '[data-seos-bimg-fondo-estado]' );
	var fondoMini = $( '[data-sbe-fondo-mini]' );
	var quitarFondo = $( '[data-seos-bimg-quitar-fondo]' );
	function verFondo() {
		quitarFondo.hidden = ! P.fondo_url;
		fondoEstado.textContent = P.fondo_url ? decodeURIComponent( P.fondo_url.split( '/' ).pop().split( '?' )[ 0 ] ) : 'Sin imagen de fondo';
		fondoMini.style.backgroundImage = P.fondo_url ? 'url("' + P.fondo_url.replace( /"/g, '' ) + '")' : '';
	}
	$( '[data-seos-bimg-fondo]' ).addEventListener( 'change', function ( e ) {
		var f = e.target.files[ 0 ];
		if ( ! f ) return;
		fondoEstado.textContent = cfg.t.subiendo;
		var body = new FormData();
		body.append( 'action', 'seos_bimg_fondo' );
		body.append( 'nonce', cfg.nonce );
		body.append( 'archivo', f );
		fetch( cfg.ajax, { method: 'POST', credentials: 'same-origin', body: body } )
			.then( function ( r ) { return r.json(); } )
			.then( function ( res ) {
				if ( ! res || ! res.success ) throw new Error( res && res.data && res.data.msg || cfg.t.error );
				P.fondo_url = res.data.url;
				P.fondo_id = res.data.id;
				P.fondo_tipo = res.data.tipo;
				marcar();
				verFondo();
				var w = res.data.ancho, h = res.data.alto;
				if ( w && h && ( w !== P.ancho || h !== P.alto ) && window.confirm( '¿Usar las medidas del fondo, ' + w + ' × ' + h + ' px?' ) ) medidas( w, h );
				return R.cargarFondo( P.fondo_url ).then( function ( img ) { fondo = img; pintar(); } );
			} )
			.catch( function ( err ) { fondoEstado.textContent = err.message || cfg.t.error; } )
			.then( function () { e.target.value = ''; } );
	} );
	quitarFondo.addEventListener( 'click', function () {
		P.fondo_url = '';
		P.fondo_id = 0;
		P.fondo_tipo = '';
		fondo = null;
		verFondo();
		marcar();
		pintar();
	} );

	var colorFondo = $( '[data-seos-bimg-color-fondo]' );
	var colorFondoOn = $( '[data-sbe-color-fondo-on]' );
	colorFondo.value = P.fondo_color || '#ffffff';
	colorFondoOn.checked = !! P.fondo_color;
	colorFondo.disabled = ! P.fondo_color;
	hexDe( colorFondo );
	colorFondo.addEventListener( 'input', function () { P.fondo_color = colorFondo.value; hexDe( colorFondo ); marcar(); pintar(); } );
	colorFondoOn.addEventListener( 'change', function () {
		colorFondo.disabled = ! colorFondoOn.checked;
		P.fondo_color = colorFondoOn.checked ? colorFondo.value : '';
		hexDe( colorFondo );
		marcar();
		pintar();
	} );

	/* ── Guardar y probar ───────────────────────────────────── */

	btnGuardar.addEventListener( 'click', function () {
		btnGuardar.disabled = true;
		estado.textContent = cfg.t.guardando;
		var body = new FormData();
		body.append( 'action', 'seos_bimg_guardar' );
		body.append( 'nonce', cfg.nonce );
		body.append( 'plantilla', JSON.stringify( P ) );
		fetch( cfg.ajax, { method: 'POST', credentials: 'same-origin', body: body } )
			.then( function ( r ) { return r.json(); } )
			.then( function ( res ) {
				if ( ! res || ! res.success ) throw new Error();
				P.id = res.data.plantilla.id;
				sucio = false;
				btnGuardar.classList.remove( 'is-sucio' );
				estado.textContent = cfg.t.guardada;
				var url = new URL( window.location.href );
				url.searchParams.set( 'editar', P.id );
				window.history.replaceState( null, '', url );
			} )
			.catch( function () { estado.textContent = cfg.t.error; } )
			.then( function () { btnGuardar.disabled = false; } );
	} );

	$( '[data-seos-bimg-probar]' ).addEventListener( 'click', function () {
		R.dibujar( canvas, P, textosPrueba(), fondo, imagenes );
		R.exportar( canvas, P.formato ).then( function ( blob ) {
			var a = document.createElement( 'a' );
			a.href = URL.createObjectURL( blob );
			a.download = ( P.nombre || 'plantilla' ).toLowerCase().normalize( 'NFD' ).replace( /[̀-ͯ]/g, '' ).replace( /[^a-z0-9]+/g, '-' ) + '.' + ( P.formato === 'jpeg' ? 'jpg' : P.formato );
			document.body.appendChild( a );
			a.click();
			setTimeout( function () { URL.revokeObjectURL( a.href ); a.remove(); }, 1000 );
			pintar();
		} );
	} );

	window.addEventListener( 'beforeunload', function ( e ) {
		if ( ! sucio ) return;
		e.preventDefault();
		e.returnValue = cfg.t.cambios;
	} );

	/* ── Arranque ───────────────────────────────────────────── */
	ajustarLienzo();
	verFondo();
	pintarLista();
	rellenarProps();
	Promise.all( [ R.cargarFuentes( cfg.fuentes ), R.cargarFondo( P.fondo_url ), R.imagenesDe( P, {}, cfg.recursos ) ] )
		.then( function ( r ) { fondo = r[ 1 ]; imagenes = r[ 2 ]; return R.asegurarFuentes( P ); } )
		.then( pintar );
	if ( document.fonts ) document.fonts.addEventListener( 'loadingdone', pintar );
	if ( window.ResizeObserver ) new ResizeObserver( ajustarLienzo ).observe( mesa );
} )();
