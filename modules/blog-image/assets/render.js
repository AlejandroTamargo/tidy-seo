/**
 * SEO Suite · Imagen del blog: el dibujo, compartido por el editor de
 * plantillas, la caja del post y la exportación. Todo en coordenadas de la
 * plantilla (px reales de la imagen final); el canvas siempre mide eso y la
 * pantalla lo escala con CSS.
 *
 *   SeosBimg.cargarFuentes( fuentes )            → Promise
 *   SeosBimg.cargarFondo( url )                  → Promise<HTMLImageElement|null>
 *   SeosBimg.imagenesDe( plantilla, valores, recursos ) → Promise<{ idCapa: img }>
 *   SeosBimg.dibujar( canvas, plantilla, textos, fondo, imagenes ) → cajas de cada capa
 *   SeosBimg.exportar( canvas, formato )         → Promise<Blob>
 *
 * Las capas se pintan en su orden (la primera queda debajo). Las de imagen
 * llevan un recurso de la biblioteca: el elegido en el post o el de la
 * plantilla.
 *
 * Texto: \n fuerza un salto de línea y lo que va entre *asteriscos* sale en
 * el color de resaltado.
 */
( function () {
	'use strict';

	var cargadas = {};

	function cargarFuentes( fuentes ) {
		if ( ! window.FontFace || ! document.fonts ) return Promise.resolve();
		var promesas = [];
		( fuentes || [] ).forEach( function ( f ) {
			( f.archivos || [] ).forEach( function ( a ) {
				var clave = f.familia + '|' + a.url;
				if ( cargadas[ clave ] ) { promesas.push( cargadas[ clave ] ); return; }
				var opts = { weight: a.peso || '400' };
				if ( a.rango ) opts.unicodeRange = a.rango;
				try {
					var ff = new FontFace( f.familia, 'url(' + JSON.stringify( a.url ) + ')', opts );
					document.fonts.add( ff );
					cargadas[ clave ] = ff.load().catch( function () {} );
					promesas.push( cargadas[ clave ] );
				} catch ( e ) {}
			} );
		} );
		return Promise.all( promesas );
	}

	var imgs = {};
	function cargarFondo( url ) {
		if ( ! url ) return Promise.resolve( null );
		if ( imgs[ url ] ) return imgs[ url ];
		imgs[ url ] = new Promise( function ( ok ) {
			var img = new Image();
			img.onload = function () { ok( img ); };
			img.onerror = function () { ok( null ); };
			img.src = url;
		} );
		return imgs[ url ];
	}

	/* El recurso de cada capa de imagen: el elegido en el post (si la capa se
	 * elige en cada post) o el de la plantilla. */
	function recursoDe( c, valores ) {
		if ( c.origen === 'manual' && valores && valores[ c.id ] ) return valores[ c.id ];
		return c.recurso;
	}

	function imagenesDe( plantilla, valores, recursos ) {
		var porId = {};
		( recursos || [] ).forEach( function ( r ) { porId[ r.id ] = r; } );
		var out = {};
		var p = ( plantilla.capas || [] ).filter( function ( c ) { return c.tipo === 'imagen'; } ).map( function ( c ) {
			var r = porId[ recursoDe( c, valores ) ];
			return cargarFondo( r ? r.url : '' ).then( function ( img ) { out[ c.id ] = img; } );
		} );
		return Promise.all( p ).then( function () { return out; } );
	}

	function rectRedondo( ctx, x, y, w, h, rad ) {
		rad = Math.max( 0, Math.min( rad, w / 2, h / 2 ) );
		ctx.beginPath();
		ctx.moveTo( x + rad, y );
		ctx.arcTo( x + w, y, x + w, y + h, rad );
		ctx.arcTo( x + w, y + h, x, y + h, rad );
		ctx.arcTo( x, y + h, x, y, rad );
		ctx.arcTo( x, y, x + w, y, rad );
		ctx.closePath();
	}

	/* Una capa de imagen dentro de su caja: entera (contain), llenándola (cover)
	 * o estirada; con opacidad, sombra y esquinas redondeadas. Con «placa», la
	 * caja lleva detrás un fondo de color (con la sombra y las esquinas) y la
	 * imagen va dentro con su margen: así una ilustración pensada para fondo
	 * claro se ve igual sobre cualquier fondo. */
	function dibujarImagen( ctx, c, img ) {
		if ( c.placa ) {
			ctx.save();
			ctx.globalAlpha = c.opacidad === undefined ? 1 : c.opacidad;
			if ( c.sombra ) {
				ctx.shadowColor = 'rgba(26, 21, 48, 0.35)';
				ctx.shadowBlur = Math.round( Math.min( c.ancho, c.alto ) * 0.12 );
				ctx.shadowOffsetY = Math.round( Math.min( c.ancho, c.alto ) * 0.06 );
			}
			ctx.fillStyle = c.placa;
			rectRedondo( ctx, c.x, c.y, c.ancho, c.alto, c.radio || 0 );
			ctx.fill();
			ctx.restore();
			var m = c.relleno || 0;
			c = Object.assign( {}, c, { x: c.x + m, y: c.y + m, ancho: Math.max( 1, c.ancho - 2 * m ), alto: Math.max( 1, c.alto - 2 * m ), sombra: false, placa: '', radio: Math.max( 0, ( c.radio || 0 ) - m ) } );
		}
		if ( ! img ) return;
		var iw = img.naturalWidth || c.ancho, ih = img.naturalHeight || c.alto;
		var x = c.x, y = c.y, w = c.ancho, h = c.alto;
		var dx = x, dy = y, dw = w, dh = h;
		if ( c.ajuste !== 'stretch' ) {
			var s = c.ajuste === 'cover' ? Math.max( w / iw, h / ih ) : Math.min( w / iw, h / ih );
			dw = iw * s; dh = ih * s;
			dx = x + ( w - dw ) / 2; dy = y + ( h - dh ) / 2;
		}
		ctx.save();
		ctx.globalAlpha = c.opacidad === undefined ? 1 : c.opacidad;
		if ( c.sombra ) {
			ctx.shadowColor = 'rgba(26, 21, 48, 0.35)';
			ctx.shadowBlur = Math.round( Math.min( w, h ) * 0.12 );
			ctx.shadowOffsetY = Math.round( Math.min( w, h ) * 0.06 );
		}
		if ( c.radio || c.ajuste === 'cover' ) {
			/* Recorte a la caja (cover) o a las esquinas: la sombra se pinta antes,
			 * con un rectángulo del mismo tamaño, porque el recorte la cortaría. */
			var bx = c.ajuste === 'cover' ? x : dx, by = c.ajuste === 'cover' ? y : dy;
			var bw = c.ajuste === 'cover' ? w : dw, bh = c.ajuste === 'cover' ? h : dh;
			if ( c.sombra ) {
				ctx.fillStyle = 'rgba(0,0,0,0.01)';
				rectRedondo( ctx, bx, by, bw, bh, c.radio || 0 );
				ctx.fill();
				ctx.shadowColor = 'transparent';
			}
			rectRedondo( ctx, bx, by, bw, bh, c.radio || 0 );
			ctx.clip();
		}
		ctx.drawImage( img, dx, dy, dw, dh );
		ctx.restore();
	}

	/* Fuerza la descarga de las tipografías que usan las capas antes de
	 * dibujar (si no, el primer dibujo sale con la de sistema). */
	function asegurarFuentes( plantilla ) {
		if ( ! document.fonts || ! document.fonts.load ) return Promise.resolve();
		var p = ( plantilla.capas || [] ).filter( function ( c ) { return c.tipo !== 'imagen'; } ).map( function ( c ) {
			return document.fonts.load( fuente( c, c.tam ), 'AÁÑaáñ' ).catch( function () {} );
		} );
		return Promise.all( p );
	}

	function fuente( c, tam ) {
		return ( c.peso || 400 ) + ' ' + tam + 'px "' + c.familia + '", system-ui, sans-serif';
	}

	/* Texto → párrafos → palabras → trozos { t, r } (r = resaltado). */
	function trocear( texto, mayus ) {
		texto = String( texto || '' );
		if ( mayus ) texto = texto.toLocaleUpperCase( 'es' );
		var resalt = false;
		return texto.split( /\r?\n/ ).map( function ( linea ) {
			var palabras = [];
			var actual = [];
			var trozo = '';
			var cerrar = function () { if ( trozo ) { actual.push( { t: trozo, r: resalt } ); trozo = ''; } };
			for ( var i = 0; i < linea.length; i++ ) {
				var ch = linea[ i ];
				if ( ch === '*' ) { cerrar(); resalt = ! resalt; continue; }
				if ( ch === ' ' ) { cerrar(); if ( actual.length ) { palabras.push( actual ); actual = []; } continue; }
				trozo += ch;
			}
			cerrar();
			if ( actual.length ) palabras.push( actual );
			return palabras;
		} );
	}

	function medirPalabra( ctx, p ) {
		var w = 0;
		p.forEach( function ( s ) { w += ctx.measureText( s.t ).width; } );
		return w;
	}

	/* Reparte las palabras en líneas que no pasen de maxW. */
	function partir( ctx, parrafos, maxW, espacio ) {
		var lineas = [];
		parrafos.forEach( function ( palabras ) {
			var linea = [], w = 0;
			if ( ! palabras.length ) { lineas.push( { palabras: [], w: 0 } ); return; }
			palabras.forEach( function ( p ) {
				var pw = medirPalabra( ctx, p );
				var nuevo = linea.length ? w + espacio + pw : pw;
				if ( linea.length && nuevo > maxW ) {
					lineas.push( { palabras: linea, w: w } );
					linea = [ p ]; w = pw;
				} else {
					linea.push( p ); w = nuevo;
				}
			} );
			lineas.push( { palabras: linea, w: w } );
		} );
		return lineas;
	}

	/* Las líneas de una capa a un tamaño dado (con «equilibrar»: el ancho más
	 * estrecho que mantiene el mismo número de líneas, para que no quede una
	 * palabra sola abajo). */
	function maquetar( ctx, c, parrafos, tam ) {
		ctx.font = fuente( c, tam );
		if ( 'letterSpacing' in ctx ) ctx.letterSpacing = ( c.espaciado || 0 ) + 'px';
		var espacio = ctx.measureText( ' ' ).width;
		var lineas = partir( ctx, parrafos, c.ancho, espacio );
		if ( c.equilibrar && lineas.length > 1 ) {
			var n = lineas.length, lo = c.ancho * 0.4, hi = c.ancho;
			for ( var i = 0; i < 12; i++ ) {
				var mid = ( lo + hi ) / 2;
				if ( partir( ctx, parrafos, mid, espacio ).length > n ) lo = mid; else hi = mid;
			}
			lineas = partir( ctx, parrafos, hi, espacio );
		}
		return { lineas: lineas, espacio: espacio, tam: tam };
	}

	function dibujar( canvas, plantilla, textos, fondo, imagenes ) {
		var W = plantilla.ancho, H = plantilla.alto;
		imagenes = imagenes || {};
		if ( canvas.width !== W ) canvas.width = W;
		if ( canvas.height !== H ) canvas.height = H;
		var ctx = canvas.getContext( '2d' );
		ctx.clearRect( 0, 0, W, H );

		/* Color de fondo (vacío = transparente; en JPG sale blanco). */
		if ( plantilla.fondo_color ) {
			ctx.fillStyle = plantilla.fondo_color;
			ctx.fillRect( 0, 0, W, H );
		}

		/* Imagen de fondo: cubre todo el lienzo, centrada (como background-size: cover). */
		if ( fondo ) {
			var iw = fondo.naturalWidth, ih = fondo.naturalHeight;
			if ( iw && ih ) {
				var s = Math.max( W / iw, H / ih );
				ctx.drawImage( fondo, ( W - iw * s ) / 2, ( H - ih * s ) / 2, iw * s, ih * s );
			} else {
				ctx.drawImage( fondo, 0, 0, W, H );
			}
		}

		var cajas = {};
		( plantilla.capas || [] ).forEach( function ( c ) {
			if ( c.tipo === 'imagen' ) {
				dibujarImagen( ctx, c, imagenes[ c.id ] );
				cajas[ c.id ] = { x: c.x, y: c.y, w: c.ancho, h: c.alto, imagen: true };
				return;
			}
			var parrafos = trocear( textos[ c.id ], c.mayus );
			var m, tam = c.tam;
			/* Del tamaño elegido hacia abajo hasta que quepa en las líneas máximas
			 * (siempre se maqueta al menos una vez). */
			do {
				m = maquetar( ctx, c, parrafos, tam );
				if ( m.lineas.length <= c.lineas_max ) break;
				tam -= 1;
			} while ( tam >= c.tam_min );
			var lineas = m.lineas.slice( 0, c.lineas_max );
			if ( m.lineas.length > c.lineas_max && lineas.length ) {
				var ult = lineas[ lineas.length - 1 ].palabras;
				if ( ult.length ) ult[ ult.length - 1 ] = ult[ ult.length - 1 ].concat( [ { t: '…', r: false } ] );
			}
			var lh = m.tam * c.interlineado;
			var alto = lineas.length * lh;

			var top;
			if ( c.tras && cajas[ c.tras ] ) {
				top = cajas[ c.tras ].y + cajas[ c.tras ].h + ( c.separacion || 0 );
			} else {
				top = c.ancla === 'centro' ? c.y - alto / 2 : c.ancla === 'abajo' ? c.y - alto : c.y;
			}

			ctx.font = fuente( c, m.tam );
			if ( 'letterSpacing' in ctx ) ctx.letterSpacing = ( c.espaciado || 0 ) + 'px';
			ctx.textBaseline = 'middle';
			ctx.textAlign = 'left';
			lineas.forEach( function ( l, i ) {
				var lw = 0;
				l.palabras.forEach( function ( p, j ) { lw += medirPalabra( ctx, p ) + ( j ? m.espacio : 0 ); } );
				var x = c.alin === 'center' ? c.x + ( c.ancho - lw ) / 2 : c.alin === 'right' ? c.x + c.ancho - lw : c.x;
				var y = top + i * lh + lh / 2;
				l.palabras.forEach( function ( p, j ) {
					if ( j ) x += m.espacio;
					p.forEach( function ( s ) {
						ctx.fillStyle = s.r ? c.color_resalt : c.color;
						ctx.fillText( s.t, x, y );
						x += ctx.measureText( s.t ).width;
					} );
				} );
			} );
			cajas[ c.id ] = { x: c.x, y: top, w: c.ancho, h: Math.max( alto, m.tam ), tam: m.tam };
		} );
		return cajas;
	}

	function exportar( canvas, formato ) {
		var mime = formato === 'png' ? 'image/png' : formato === 'jpeg' ? 'image/jpeg' : 'image/webp';
		var origen = canvas;
		if ( mime === 'image/jpeg' ) {
			/* JPG no tiene transparencia: lo transparente sale blanco, no negro. */
			origen = document.createElement( 'canvas' );
			origen.width = canvas.width;
			origen.height = canvas.height;
			var x = origen.getContext( '2d' );
			x.fillStyle = '#ffffff';
			x.fillRect( 0, 0, origen.width, origen.height );
			x.drawImage( canvas, 0, 0 );
		}
		return new Promise( function ( ok, ko ) {
			origen.toBlob( function ( b ) { b ? ok( b ) : ko( new Error( 'blob' ) ); }, mime, 0.9 );
		} );
	}

	/* Los textos de cada capa: los del post si los hay; si no, el título (capa
	 * «título»), el texto fijo o el valor por defecto. */
	function textosDe( plantilla, valores, titulo ) {
		var t = {};
		( plantilla.capas || [] ).forEach( function ( c ) {
			if ( c.tipo === 'imagen' ) return;
			if ( c.origen === 'fijo' ) t[ c.id ] = c.texto;
			else if ( valores && valores[ c.id ] !== undefined && valores[ c.id ] !== '' ) t[ c.id ] = valores[ c.id ];
			else t[ c.id ] = c.origen === 'titulo' ? ( titulo || c.texto ) : c.texto;
		} );
		return t;
	}

	window.SeosBimg = {
		cargarFuentes: cargarFuentes,
		cargarFondo: cargarFondo,
		imagenesDe: imagenesDe,
		recursoDe: recursoDe,
		asegurarFuentes: asegurarFuentes,
		dibujar: dibujar,
		exportar: exportar,
		textosDe: textosDe
	};
} )();
