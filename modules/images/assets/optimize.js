/**
 * Tidy SEO · Imágenes · Optimizar.
 *
 *   · Flujo: se descargan seguidas todas las copias (un ZIP por tanda, para
 *     que cada uno quepa al restaurar), se confirma una vez que están
 *     guardadas y se convierten todas, una imagen por petición. Si la
 *     primera comprobación dice que las 301 no llegan, se para y pregunta.
 *   · Vista estilo Squoosh: antes y después con un divisor, calidad y lado,
 *     y «Aplicar» (el mismo flujo con una sola imagen).
 *   · Restaurar: subir el ZIP, ver qué hará y confirmar.
 */
( function () {
	'use strict';
	var cfg = window.seosImg;
	var opt = window.seosOpt;
	if ( ! cfg || ! opt ) return;
	var T = opt.t;

	function post( data, archivo ) {
		var body = new FormData();
		body.append( 'nonce', cfg.nonce );
		Object.keys( data ).forEach( function ( k ) {
			if ( Array.isArray( data[ k ] ) ) data[ k ].forEach( function ( v ) { body.append( k + '[]', v ); } );
			else body.append( k, data[ k ] );
		} );
		if ( archivo ) body.append( 'zip', archivo );
		return fetch( cfg.ajax, { method: 'POST', credentials: 'same-origin', body: body } )
			.then( function ( r ) { return r.json(); } )
			.then( function ( res ) {
				if ( ! res || ! res.success ) throw new Error( ( res && res.data && res.data.msg ) || T.errorRed );
				return res.data;
			} );
	}

	function fmt( s ) {
		var args = Array.prototype.slice.call( arguments, 1 );
		var i = 0;
		return s.replace( /%(\d+\$)?[ds]/g, function ( m, pos ) {
			var v = pos ? args[ parseInt( pos, 10 ) - 1 ] : args[ i++ ];
			return v === undefined ? m : String( v );
		} ).replace( '%%', '%' );
	}

	function el( tag, attrs, texto ) {
		var e = document.createElement( tag );
		Object.keys( attrs || {} ).forEach( function ( k ) { e.setAttribute( k, attrs[ k ] ); } );
		if ( texto !== undefined ) e.textContent = texto;
		return e;
	}

	function kb( bytes ) {
		return bytes >= 1048576 ? ( bytes / 1048576 ).toFixed( 1 ).replace( '.', ',' ) + ' MB' : Math.max( 1, Math.round( bytes / 1024 ) ) + ' KB';
	}

	/* ── Copias y conversión ──────────────────────────────── */

	/* ids: imágenes · caja: dónde se pinta · extra: calidad/lado (Squoosh) */
	function flujo( ids, caja, extra, alAcabar ) {
		extra = extra || {};
		caja.hidden = false;
		caja.innerHTML = '';
		var estado = el( 'p', { 'aria-live': 'polite' }, T.preparando );
		var cuerpo = el( 'div' );
		var log    = el( 'ul', { 'class': 'seos-opt-log' } );
		caja.appendChild( estado );
		caja.appendChild( cuerpo );
		caja.appendChild( log );

		var tot = { antes: 0, despues: 0, hecha: 0, no_llega: 0, omitida: 0, fallida: 0 };
		var conservar = false;
		var comprobado = false; // ya se ha probado que las 301 llegan
		var tandas = [];
		var grandes = [];
		var cola = []; // { id, tanda }: lo que ya tiene copia descargada

		function nombre( id ) {
			var n = document.querySelector( '[data-seos-opt-nombre="' + id + '"]' );
			var b = document.querySelector( '[data-seos-img-squoosh="' + id + '"]' );
			return n ? n.textContent : ( b && b.getAttribute( 'data-nombre' ) ) || '#' + id;
		}

		function apuntar( id, r ) {
			tot[ r.estado ] = ( tot[ r.estado ] || 0 ) + 1;
			tot.antes   += r.antes || 0;
			tot.despues += r.estado === 'fallida' ? ( r.antes || 0 ) : ( r.despues || 0 );
			var li = el( 'li', { 'class': 'is-' + r.estado } );
			li.appendChild( el( 'strong', {}, nombre( id ) ) );
			li.appendChild( document.createTextNode( ' · ' + ( T.estados[ r.estado ] || r.estado ) + ( r.estado === 'hecha' || r.estado === 'no_llega' ? ' · ' + r.antes_txt + ' → ' + r.despues_txt : '' ) ) );
			( r.avisos || [] ).forEach( function ( a ) { li.appendChild( el( 'div', { 'class': 'seos-img-gris' }, a ) ); } );
			log.appendChild( li );
		}

		function fin() {
			cuerpo.innerHTML = '';
			estado.textContent = fmt( T.resumen, tot.hecha + tot.no_llega, kb( tot.antes ), kb( tot.despues ) );
			cuerpo.appendChild( el( 'p', { 'class': 'seos-img-gris' }, fmt( T.cuenta, tot.hecha, tot.no_llega, tot.omitida, tot.fallida ) ) );
			var a = el( 'a', { 'class': 'button', href: window.location.href }, T.recargar );
			cuerpo.appendChild( a );
			if ( alAcabar ) alAcabar( tot );
		}

		function error( e ) {
			cuerpo.innerHTML = '';
			estado.textContent = e.message || T.errorRed;
			estado.className = 'seos-opt-error';
			cuerpo.appendChild( el( 'a', { 'class': 'button', href: window.location.href }, T.recargar ) );
		}

		/* Descarga la copia entera antes de guardarla: si llega cortada, aquí
		 * se para y no se ha cambiado nada. */
		function bajar( z ) {
			var nombreZip = 'tidy-seo-copia-' + z.tanda + '.zip';
			return fetch( z.url, { credentials: 'same-origin' } ).then( function ( r ) {
				if ( ! r.ok ) throw new Error( T.copiaMal );
				var m = /filename="([^"]+)"/.exec( r.headers.get( 'Content-Disposition' ) || '' );
				if ( m ) nombreZip = m[ 1 ];
				return r.blob();
			} ).then( function ( b ) {
				if ( b.size !== z.bytes ) throw new Error( T.copiaMal );
				var url = URL.createObjectURL( b );
				var a = el( 'a', { href: url, download: nombreZip } );
				document.body.appendChild( a );
				a.click();
				a.remove();
				setTimeout( function () { URL.revokeObjectURL( url ); }, 60000 );
			} );
		}

		function copia( n ) {
			if ( n >= tandas.length ) return confirmar();
			estado.textContent = fmt( T.copia, n + 1, tandas.length );
			post( { action: 'seos_img_zip_tanda', ids: tandas[ n ] } ).then( function ( z ) {
				return bajar( z ).then( function () {
					tandas[ n ].forEach( function ( id ) { cola.push( { id: id, tanda: z.tanda } ); } );
					copia( n + 1 );
				} );
			} ).catch( error );
		}

		/* El navegador no dice si ha guardado los archivos (puede bloquear las
		 * descargas múltiples): lo confirma la persona, una sola vez. */
		function confirmar() {
			cuerpo.innerHTML = '';
			estado.textContent = fmt( T.copiasListas, tandas.length );
			if ( grandes.length ) cuerpo.appendChild( el( 'p', { 'class': 'seos-opt-aviso' }, fmt( T.grande, grandes.map( nombre ).join( ', ' ) ) ) );
			var fila = el( 'div', { 'class': 'seos-opt-copia' } );
			var lab = el( 'label' );
			var chk = el( 'input', { type: 'checkbox' } );
			lab.appendChild( chk );
			lab.appendChild( document.createTextNode( ' ' + T.tengoCopia ) );
			var seguir = el( 'button', { type: 'button', 'class': 'button button-primary', disabled: 'disabled' }, fmt( T.compactar, cola.length ) );
			chk.addEventListener( 'change', function () { seguir.disabled = ! chk.checked; } );
			seguir.addEventListener( 'click', function () {
				cuerpo.innerHTML = '';
				convertir( 0 );
			} );
			fila.appendChild( lab );
			fila.appendChild( seguir );
			cuerpo.appendChild( fila );
		}

		/* Una imagen por petición, hasta acabar la cola. */
		function convertir( k ) {
			if ( k >= cola.length ) return fin();
			estado.textContent = fmt( T.convirtiendo, k + 1, cola.length );
			var datos = { action: 'seos_img_convertir_una', id: cola[ k ].id, tanda: cola[ k ].tanda, comprobar: ( comprobado || conservar ) ? 0 : 1, conservar: conservar ? 1 : 0 };
			if ( extra.calidad ) datos.calidad = extra.calidad;
			if ( extra.lado ) datos.lado = extra.lado;
			post( datos ).then( function ( r ) {
				apuntar( cola[ k ].id, r );
				if ( r.comprobacion ) comprobado = true;
				if ( r.comprobacion && r.comprobacion !== 'ok' && ! conservar ) {
					cuerpo.innerHTML = '';
					cuerpo.appendChild( el( 'p', { 'class': 'seos-opt-aviso' }, r.comprobacion === 'no' ? T.no301 : T.no301dudoso ) );
					var si = el( 'button', { type: 'button', 'class': 'button button-primary' }, T.conservar );
					var no = el( 'button', { type: 'button', 'class': 'button' }, T.parar );
					si.addEventListener( 'click', function () {
						conservar = true;
						cuerpo.innerHTML = '';
						convertir( k + 1 );
					} );
					no.addEventListener( 'click', fin );
					cuerpo.appendChild( si );
					cuerpo.appendChild( document.createTextNode( ' ' ) );
					cuerpo.appendChild( no );
					return;
				}
				convertir( k + 1 );
			} ).catch( error );
		}

		post( { action: 'seos_img_preparar', ids: ids } ).then( function ( d ) {
			tandas = d.tandas || [];
			grandes = d.grandes || [];
			cuerpo.appendChild( el( 'p', { 'class': 'seos-img-gris' }, T.permiteVarias ) );
			copia( 0 );
		} ).catch( error );
	}

	/* ── Pestaña Optimizar: selección y compactar ─────────── */

	var todas = document.querySelector( '[data-seos-opt-todas]' );
	var cuenta = document.querySelector( '[data-seos-opt-cuenta]' );
	function marcadas() {
		return Array.prototype.slice.call( document.querySelectorAll( '[data-seos-opt-id]:checked' ) ).map( function ( c ) { return parseInt( c.value, 10 ); } );
	}
	function contar() { if ( cuenta ) cuenta.textContent = fmt( T.seleccion, marcadas().length ); }
	if ( todas ) {
		todas.addEventListener( 'change', function () {
			document.querySelectorAll( '[data-seos-opt-id]' ).forEach( function ( c ) { c.checked = todas.checked; } );
			contar();
		} );
		document.querySelectorAll( '[data-seos-opt-id]' ).forEach( function ( c ) { c.addEventListener( 'change', contar ); } );
		contar();
	}

	var compactar = document.querySelector( '[data-seos-opt-compactar]' );
	if ( compactar ) {
		compactar.addEventListener( 'click', function () {
			var ids = marcadas();
			if ( ! ids.length ) { window.alert( T.nada ); return; }
			compactar.disabled = true;
			document.querySelectorAll( '[data-seos-opt-id], [data-seos-opt-todas]' ).forEach( function ( c ) { c.disabled = true; } );
			var caja = document.querySelector( '[data-seos-opt-flujo]' );
			flujo( ids, caja );
			caja.scrollIntoView( { behavior: 'smooth', block: 'start' } );
		} );
	}

	/* ── Vista estilo Squoosh ─────────────────────────────── */

	var sq = document.querySelector( '[data-seos-sq]' );
	if ( sq ) {
		var q = function ( s ) { return sq.querySelector( s ); };
		var comparar = q( '[data-seos-sq-comparar]' );
		var antes = q( '[data-seos-sq-antes]' );
		var despues = q( '[data-seos-sq-despues]' );
		var linea = q( '[data-seos-sq-linea]' );
		var divisor = q( '[data-seos-sq-divisor]' );
		var calidad = q( '[data-seos-sq-calidad]' );
		var lado = q( '[data-seos-sq-lado]' );
		var zoom = q( '[data-seos-sq-zoom]' );
		var aplicar = q( '[data-seos-sq-aplicar]' );
		var caja = q( '[data-seos-sq-flujo]' );
		var actual = 0;
		var espera = null;
		var pedida = 0;
		var ladoMax = parseInt( lado.max, 10 );

		var dividir = function () {
			var v = divisor.value;
			despues.style.clipPath = 'inset(0 0 0 ' + v + '%)';
			linea.style.left = v + '%';
		};
		divisor.addEventListener( 'input', dividir );

		var previa = function () {
			clearTimeout( espera );
			q( '[data-seos-sq-calidad-v]' ).textContent = calidad.value;
			q( '[data-seos-sq-lado-v]' ).textContent = lado.value;
			q( '[data-seos-sq-estado]' ).textContent = T.calculando;
			espera = setTimeout( function () {
				var n = ++pedida;
				post( { action: 'seos_img_previa', id: actual, calidad: calidad.value, lado: lado.value } ).then( function ( d ) {
					if ( n !== pedida ) return; // llegó tarde: ya hay otra pedida
					despues.src = d.url;
					q( '[data-seos-sq-p-antes]' ).textContent = d.antes_txt;
					q( '[data-seos-sq-p-despues]' ).textContent = d.despues_txt;
					var ah = q( '[data-seos-sq-ahorro]' );
					ah.textContent = d.ahorro >= 0 ? fmt( T.ahorro, d.ahorro ) : fmt( T.mas, -d.ahorro );
					ah.className = d.ahorro > 0 ? 'is-ok' : 'is-mal';
					q( '[data-seos-sq-estado]' ).textContent = '';
				} ).catch( function ( e ) {
					if ( n === pedida ) q( '[data-seos-sq-estado]' ).textContent = e.message;
				} );
			}, 400 );
		};
		calidad.addEventListener( 'input', previa );
		lado.addEventListener( 'input', previa );
		zoom.addEventListener( 'change', function () { comparar.classList.toggle( 'is-zoom', zoom.checked ); } );

		var cerrar = function () {
			sq.hidden = true;
			document.body.classList.remove( 'seos-sq-abierto' );
		};
		q( '[data-seos-sq-cerrar]' ).addEventListener( 'click', cerrar );
		sq.addEventListener( 'click', function ( e ) { if ( e.target === sq && caja.hidden ) cerrar(); } );
		document.addEventListener( 'keydown', function ( e ) { if ( e.key === 'Escape' && ! sq.hidden && caja.hidden ) cerrar(); } );

		document.addEventListener( 'click', function ( e ) {
			var b = e.target.closest && e.target.closest( '[data-seos-img-squoosh]' );
			if ( ! b ) return;
			actual = parseInt( b.getAttribute( 'data-seos-img-squoosh' ), 10 );
			var fila = b.closest( 'tr' );
			var tit = fila && fila.querySelector( '.seos-img-archivo strong' );
			b.setAttribute( 'data-nombre', tit ? tit.textContent : '#' + actual );
			q( '[data-seos-sq-tit]' ).textContent = b.getAttribute( 'data-nombre' );
			var original = parseInt( b.getAttribute( 'data-lado' ), 10 ) || ladoMax;
			lado.max = Math.max( original, 400 );
			lado.value = Math.min( original, ladoMax );
			antes.src = b.getAttribute( 'data-url' );
			despues.removeAttribute( 'src' );
			divisor.value = 50;
			dividir();
			zoom.checked = false;
			comparar.classList.remove( 'is-zoom' );
			caja.hidden = true;
			caja.innerHTML = '';
			aplicar.disabled = false;
			q( '[data-seos-sq-p-antes]' ).textContent = '—';
			q( '[data-seos-sq-p-despues]' ).textContent = '—';
			q( '[data-seos-sq-ahorro]' ).textContent = '';
			sq.hidden = false;
			document.body.classList.add( 'seos-sq-abierto' );
			previa();
		} );

		aplicar.addEventListener( 'click', function () {
			aplicar.disabled = true;
			flujo( [ actual ], caja, { calidad: calidad.value, lado: lado.value } );
		} );
	}

	/* ── Restaurar una copia ──────────────────────────────── */

	var rest = document.querySelector( '[data-seos-opt-restaurar]' );
	if ( rest ) {
		var input = rest.querySelector( '[data-seos-opt-zip]' );
		var ver = rest.querySelector( '[data-seos-opt-ver-zip]' );
		var out = rest.querySelector( '[data-seos-opt-zip-res]' );

		var lista = function ( ids, nombres, motivos ) {
			var ul = el( 'ul', { 'class': 'seos-opt-log' } );
			ids.forEach( function ( id ) {
				var li = el( 'li', {}, nombres[ id ] || '#' + id );
				if ( motivos && motivos[ id ] ) li.appendChild( el( 'div', { 'class': 'seos-img-gris' }, motivos[ id ] ) );
				ul.appendChild( li );
			} );
			return ul;
		};

		ver.addEventListener( 'click', function () {
			if ( ! input.files || ! input.files[ 0 ] ) { out.textContent = T.sinZip; return; }
			out.textContent = T.leyendo;
			ver.disabled = true;
			post( { action: 'seos_img_restaurar' }, input.files[ 0 ] ).then( function ( d ) {
				ver.disabled = false;
				out.innerHTML = '';
				var saltadas = Object.keys( d.saltadas || {} );
				if ( ! d.restauradas.length ) {
					out.appendChild( el( 'p', {}, T.nadaRest ) );
					if ( saltadas.length ) out.appendChild( lista( saltadas, d.nombres, d.saltadas ) );
					return;
				}
				var forzar = null;
				if ( ! d.dominio_ok ) {
					out.appendChild( el( 'p', { 'class': 'seos-opt-aviso' }, fmt( T.otraWeb, d.web ) ) );
					var lab = el( 'label' );
					forzar = el( 'input', { type: 'checkbox' } );
					lab.appendChild( forzar );
					lab.appendChild( document.createTextNode( ' ' + T.forzar ) );
					out.appendChild( lab );
				}
				out.appendChild( el( 'p', {}, fmt( T.restaurara, d.restauradas.length, ( d.fecha || '' ).slice( 0, 10 ) ) ) );
				out.appendChild( lista( d.restauradas, d.nombres ) );
				if ( saltadas.length ) {
					out.appendChild( el( 'p', {}, T.saltara ) );
					out.appendChild( lista( saltadas, d.nombres, d.saltadas ) );
				}
				var boton = el( 'button', { type: 'button', 'class': 'button button-primary' }, T.restaurar );
				if ( forzar ) {
					boton.disabled = true;
					forzar.addEventListener( 'change', function () { boton.disabled = ! forzar.checked; } );
				}
				boton.addEventListener( 'click', function () {
					boton.disabled = true;
					var progreso = el( 'p', { 'aria-live': 'polite' }, T.leyendo );
					out.appendChild( progreso );
					/* Una imagen por petición: ninguna espera a las demás ni se
					 * queda a medias si el hosting corta una petición larga. */
					var ids = d.restauradas.slice();
					var hechas = [];
					var saltadas = {};
					var nombres = d.nombres || {};
					var acabar = function ( error ) {
						post( { action: 'seos_img_restaurar', terminar: 1 } ).catch( function () {} );
						out.innerHTML = '';
						if ( error ) out.appendChild( el( 'p', { 'class': 'seos-opt-error' }, error ) );
						out.appendChild( el( 'p', { 'class': 'seos-opt-ok' }, fmt( T.restauradas, hechas.length ) ) );
						var sk = Object.keys( saltadas );
						if ( sk.length ) {
							out.appendChild( el( 'p', {}, T.saltara ) );
							out.appendChild( lista( sk, nombres, saltadas ) );
						}
						out.appendChild( el( 'a', { 'class': 'button', href: window.location.href }, T.recargar ) );
					};
					var siguiente = function ( k ) {
						if ( k >= ids.length ) return acabar();
						progreso.textContent = fmt( T.restaurando, k + 1, ids.length );
						post( { action: 'seos_img_restaurar', aplicar: 1, id: ids[ k ], forzar: forzar && forzar.checked ? 1 : 0 } ).then( function ( r ) {
							hechas = hechas.concat( r.restauradas || [] );
							Object.keys( r.saltadas || {} ).forEach( function ( s ) { saltadas[ s ] = r.saltadas[ s ]; } );
							Object.keys( r.nombres || {} ).forEach( function ( s ) { nombres[ s ] = r.nombres[ s ]; } );
							siguiente( k + 1 );
						} ).catch( function ( e ) { acabar( e.message ); } );
					};
					siguiente( 0 );
				} );
				out.appendChild( boton );
			} ).catch( function ( e ) {
				ver.disabled = false;
				out.textContent = e.message;
			} );
		} );
	}
} )();
