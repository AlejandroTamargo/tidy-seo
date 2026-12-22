/**
 * Tidy SEO · Schema.
 *
 * Un panel por cada .seos-schema-app (la pantalla y la caja del editor):
 * pide el escaneo de su ruta y pinta los bloques, cada uno con su editor.
 * Todo lo que viene de la página se pinta como texto, nunca como HTML.
 */
( function () {
	'use strict';

	var cfg = window.seosSchema;
	if ( ! cfg ) return;
	var t = cfg.t;

	/* ── Utilidades ─────────────────────────────────────────── */

	function el( tag, attrs, kids ) {
		var n = document.createElement( tag );
		Object.keys( attrs || {} ).forEach( function ( k ) {
			var v = attrs[ k ];
			if ( v === null || v === undefined || v === false ) return;
			if ( k === 'text' ) n.textContent = v;
			else if ( k === 'class' ) n.className = v;
			else if ( k.indexOf( 'on' ) === 0 ) n.addEventListener( k.slice( 2 ), v );
			else n.setAttribute( k, v === true ? '' : v );
		} );
		( kids || [] ).forEach( function ( c ) {
			if ( c === null || c === undefined || c === false ) return;
			n.appendChild( typeof c === 'string' ? document.createTextNode( c ) : c );
		} );
		return n;
	}

	function post( action, data ) {
		var body = new FormData();
		body.append( 'action', action );
		body.append( 'nonce', cfg.nonce );
		Object.keys( data ).forEach( function ( k ) { body.append( k, data[ k ] ); } );
		return fetch( cfg.ajax, { method: 'POST', credentials: 'same-origin', body: body } )
			.then( function ( r ) {
				return r.text().then( function ( txt ) {
					try { return JSON.parse( txt ); } catch ( e ) { throw new Error( 'HTTP ' + r.status ); }
				} );
			} );
	}

	/* «Unexpected token } in JSON at position 120» → línea y columna. */
	function jsonError( txt ) {
		try {
			JSON.parse( txt );
			return null;
		} catch ( e ) {
			var msg = e.message;
			var m = /position (\d+)/.exec( msg );
			if ( m && ! /line \d+/.test( msg ) ) {
				var pos = parseInt( m[ 1 ], 10 );
				var antes = txt.slice( 0, pos ).split( '\n' );
				msg += ' (línea ' + antes.length + ', columna ' + ( antes[ antes.length - 1 ].length + 1 ) + ')';
			}
			return msg;
		}
	}

	function chips( types ) {
		return ( types || [] ).map( function ( ty ) { return el( 'span', { 'class': 'seos-schema-chip', text: ty } ); } );
	}

	function issuesList( issues ) {
		if ( ! issues || ! issues.length ) return el( 'p', { 'class': 'seos-schema-ok', text: '✓ ' + t.sinProblemas } );
		return el( 'ul', { 'class': 'seos-schema-avisos' }, issues.map( function ( i ) {
			return el( 'li', { 'class': i.nivel === 'error' ? 'is-error' : 'is-aviso', text: i.msg } );
		} ) );
	}

	/* ── El panel de una ruta ───────────────────────────────── */

	function Panel( root ) {
		this.root = root;
		this.url  = root.getAttribute( 'data-url' );
		this.post = root.getAttribute( 'data-post' ) || 0;
		this.box  = root.classList.contains( 'is-box' );
		this.load();
	}

	Panel.prototype.load = function ( flash ) {
		var self = this;
		this.root.replaceChildren( el( 'p', { 'class': 'seos-schema-cargando' }, [ el( 'span', { 'class': 'spinner is-active' } ), t.cargando ] ) );
		post( 'seos_schema_scan', { url: this.url, post_id: this.post } ).then( function ( res ) {
			if ( res && res.success ) self.render( res.data, flash );
			else self.fail( res && res.data && res.data.msg ? res.data.msg : '' );
		} ).catch( function ( e ) { self.fail( e.message ); } );
	};

	Panel.prototype.fail = function ( msg ) {
		var self = this;
		this.root.replaceChildren( el( 'div', { 'class': 'notice notice-error inline' }, [
			el( 'p', {}, [ el( 'strong', { text: t.error } ), msg ? ': ' + msg : '' ] ),
			el( 'p', {}, [ el( 'button', { type: 'button', 'class': 'button', text: t.reintentar, onclick: function () { self.load(); } } ) ] ),
		] ) );
	};

	Panel.prototype.save = function ( data ) {
		var self = this;
		data.url = this.url;
		data.post_id = this.post;
		return post( 'seos_schema_save', data ).then( function ( res ) {
			if ( ! res || ! res.success ) throw new Error( res && res.data && res.data.msg ? res.data.msg : 'Error' );
			self.render( res.data, t.guardado );
			return res;
		} );
	};

	Panel.prototype.render = function ( d, flash ) {
		var self = this;
		this.data = d;
		var enc = encodeURIComponent( d.url );

		var acciones = [
			el( 'button', { type: 'button', 'class': 'button button-small', text: t.reintentar, onclick: function () { self.load(); } } ),
			el( 'a', { 'class': 'button button-small', href: d.url, target: '_blank', rel: 'noopener', text: t.verPagina } ),
			el( 'a', { 'class': 'button button-small', href: 'https://search.google.com/test/rich-results?url=' + enc, target: '_blank', rel: 'noopener', text: t.google } ),
			el( 'a', { 'class': 'button button-small', href: 'https://validator.schema.org/#url=' + enc, target: '_blank', rel: 'noopener', text: t.validador } ),
		];
		if ( this.box ) acciones.push( el( 'a', { 'class': 'button button-small', href: cfg.page + '&url=' + encodeURIComponent( d.path ), text: t.abrirPanel } ) );

		var meta = [];
		if ( d.template ) meta.push( t.plantilla + ': ' + d.template );
		meta.push( 'HTTP ' + d.code );

		var kids = [
			el( 'div', { 'class': 'seos-schema-cab' }, [
				el( 'div', { 'class': 'seos-schema-cab-tit' }, [
					this.box ? null : el( 'h2', { text: d.path } ),
					el( 'span', { 'class': 'seos-schema-gris', text: meta.join( ' · ' ) } ),
				] ),
				el( 'div', { 'class': 'seos-schema-cab-acc' }, acciones ),
			] ),
		];
		if ( flash ) kids.push( el( 'div', { 'class': 'notice notice-success inline seos-schema-flash' }, [ el( 'p', { text: flash } ) ] ) );
		if ( d.page_issues && d.page_issues.length ) {
			kids.push( el( 'div', { 'class': 'seos-schema-pagina' }, [ el( 'strong', { text: t.avisosPagina } ), issuesList( d.page_issues ) ] ) );
		}
		if ( ! d.blocks.length ) kids.push( el( 'p', { 'class': 'seos-schema-gris', text: t.ninguno } ) );

		d.blocks.forEach( function ( b ) { kids.push( self.card( b ) ); } );

		var nuevo = el( 'div', { 'class': 'seos-schema-nuevo' } );
		nuevo.appendChild( el( 'button', { type: 'button', 'class': 'button', text: '+ ' + t.añadir, onclick: function () {
			nuevo.replaceChildren( self.editor( null, nuevo ) );
		} } ) );
		kids.push( nuevo );

		this.root.replaceChildren.apply( this.root, kids );
	};

	Panel.prototype.card = function ( b ) {
		var self = this;
		var editado = b.status === 'editado' || b.status === 'editado-global';
		var quitado = b.status === 'desactivado' || b.status === 'desactivado-global';
		var global  = b.pages >= 2;
		var card = el( 'div', { 'class': 'seos-schema-bloque is-' + b.status } );
		var dondeTxt = b.where === 'head' ? t.enHead : ( b.where === 'body' ? t.enBody : '' );

		var cab = el( 'div', { 'class': 'seos-schema-bloque-cab' }, [
			el( 'div', { 'class': 'seos-schema-tipos' }, chips( editado ? b.edit_types : b.types ).concat( b.types && b.types.length ? [] : [ el( 'span', { 'class': 'seos-schema-chip is-vacio', text: b.key } ) ] ) ),
			el( 'span', { 'class': 'seos-schema-estado is-' + b.status, text: t[ b.status ] || b.status } ),
		] );
		/* Global (sale igual en varias páginas) o de esta página. */
		if ( b.status !== 'global' && b.status !== 'añadido' && b.status !== 'huerfano' ) {
			cab.firstChild.appendChild( el( 'span', { 'class': 'seos-schema-alcance' + ( global ? ' is-global' : '' ), text: global ? t.enPaginas.replace( '%d', b.pages ) : t.soloPagina } ) );
		}
		card.appendChild( cab );

		var datos = [];
		if ( dondeTxt ) datos.push( dondeTxt );
		if ( b.source ) datos.push( t.fuente + ' ' + b.source );
		if ( datos.length ) card.appendChild( el( 'p', { 'class': 'seos-schema-gris seos-schema-fuente', text: datos.join( ' · ' ) } ) );

		if ( b.stale ) card.appendChild( el( 'p', { 'class': 'seos-schema-desfasado', text: '⚠ ' + t.desfasado } ) );
		if ( b.status === 'huerfano' ) card.appendChild( el( 'p', { 'class': 'seos-schema-desfasado', text: t.huerfanoTxt } ) );
		if ( b.status === 'editado-global' ) card.appendChild( el( 'p', { 'class': 'seos-schema-gris', text: t.editadoTodasTxt } ) );
		if ( b.status === 'global' ) card.appendChild( el( 'p', { 'class': 'seos-schema-gris', text: t.globalTxt.replace( '%s', b.scope || '' ) } ) );

		var resumen = editado ? b.edit_summary : b.summary;
		if ( resumen && resumen.length && ! quitado ) {
			card.appendChild( el( 'ul', { 'class': 'seos-schema-resumen' }, resumen.map( function ( s ) {
				return el( 'li', {}, [ el( 'strong', { text: s.type } ), s.text ? ' · ' + s.text : '' ] );
			} ) ) );
		}
		if ( ! quitado && b.status !== 'huerfano' ) card.appendChild( issuesList( editado ? b.edit_issues : b.issues ) );

		var zona = el( 'div', { 'class': 'seos-schema-zona' } );
		var acc  = el( 'div', { 'class': 'seos-schema-acciones' } );
		var boton = function ( txt, fn, primario ) {
			return el( 'button', { type: 'button', 'class': 'button' + ( primario ? ' button-primary' : '' ), text: txt, onclick: fn } );
		};
		var abrir = function () {
			acc.hidden = true;
			zona.replaceChildren( self.editor( b, zona, function () { zona.replaceChildren(); acc.hidden = false; } ) );
		};
		var hacer = function ( pregunta, data ) {
			return function () {
				if ( pregunta && ! window.confirm( pregunta ) ) return;
				self.save( data ).catch( function ( e ) { window.alert( e.message ); } );
			};
		};

		if ( b.status === 'tema' && global ) {
			acc.append( boton( t.editar, abrir, true ),
				boton( t.desactivarAqui, hacer( t.confirmaDes, { 'do': 'remove', key: b.key, hash: b.hash } ) ),
				boton( t.desactivarTodas, hacer( t.confirmaDesTodas, { 'do': 'remove', key: b.key, hash: b.hash, global: 1 } ) ) );
		} else if ( b.status === 'tema' ) {
			acc.append( boton( t.editar, abrir, true ), boton( t.desactivar, hacer( t.confirmaDes, { 'do': 'remove', key: b.key, hash: b.hash } ) ) );
		} else if ( b.status === 'editado-global' ) {
			acc.append( boton( t.editar, abrir, true ), boton( t.restaurarTodas, hacer( t.confirmaResTodas, { 'do': 'reset', key: b.key, hash: b.hash, global: 1 } ) ) );
		} else if ( b.status === 'desactivado-global' ) {
			acc.append( boton( t.reactivarTodas, hacer( null, { 'do': 'reset', key: b.key, hash: b.hash, global: 1 } ), true ) );
		} else if ( b.status === 'global' ) {
			acc.append( el( 'a', { 'class': 'button', href: cfg.page + '&tab=globales', text: t.irGlobales } ) );
		} else if ( editado ) {
			acc.append( boton( t.editar, abrir, true ), boton( t.restaurar, hacer( t.confirmaRes, { 'do': 'reset', key: b.key } ) ) );
		} else if ( b.status === 'desactivado' ) {
			acc.append( boton( t.reactivar, hacer( null, { 'do': 'reset', key: b.key } ), true ) );
		} else if ( b.status === 'añadido' ) {
			acc.append( boton( t.editar, abrir, true ), boton( t.borrar, hacer( t.confirmaBor, { 'do': 'remove', key: b.key } ) ) );
		} else if ( b.status === 'huerfano' ) {
			acc.append( boton( t.olvidar, hacer( null, { 'do': 'reset', key: b.key } ) ) );
		}
		card.append( acc, zona );
		return card;
	};

	/* El editor de un bloque (b) o de uno nuevo (b = null). */
	Panel.prototype.editor = function ( b, contenedor, cerrar ) {
		var self  = this;
		var nuevo = ! b || b.status === 'añadido';
		var inicial = b ? ( b.json || b.original || '' ) : '{\n  "@context": "https://schema.org",\n  "@type": ""\n}';
		var wrap  = el( 'div', { 'class': 'seos-schema-editor' } );
		var area  = el( 'textarea', { 'class': 'large-text code', rows: 18, spellcheck: 'false' } );
		area.value = inicial;
		var estado = el( 'p', { 'class': 'seos-schema-json', 'aria-live': 'polite' } );
		var cm = null;

		/* Alcance: un bloque que sale en varias páginas se puede cambiar solo
		 * aquí o en todas; uno ya editado en todas, sigue en todas. */
		var enTodas = !! ( b && b.status === 'editado-global' );
		var alcance = null;
		if ( b && b.pages >= 2 && ( b.status === 'tema' || b.status === 'editado' ) ) {
			var nombre = 'seos-alcance-' + Math.random().toString( 36 ).slice( 2 );
			var radio = function ( valorR, txt, marcado ) {
				var i = el( 'input', { type: 'radio', name: nombre, value: valorR, onchange: function () { enTodas = valorR === '1'; } } );
				i.checked = !! marcado;
				return el( 'label', {}, [ i, ' ' + txt ] );
			};
			alcance = el( 'fieldset', { 'class': 'seos-schema-alcance-elegir' }, [
				el( 'legend', { text: t.alcance } ),
				radio( '0', t.aquiSolo, true ),
				radio( '1', t.enTodas.replace( '%d', b.pages ), false ),
			] );
		}

		var valor = function () { return cm ? cm.getValue() : area.value; };
		var poner = function ( v ) { if ( cm ) cm.setValue( v ); else area.value = v; comprobar(); };
		var comprobar = function () {
			var err = jsonError( valor() );
			estado.className = 'seos-schema-json ' + ( err ? 'is-mal' : 'is-ok' );
			estado.textContent = err ? '✗ ' + t.jsonMal + ': ' + err : '✓ ' + t.jsonOk;
			guardar.disabled = !! err;
			return ! err;
		};

		var guardar = el( 'button', { type: 'button', 'class': 'button button-primary', text: nuevo && ! b ? t.guardarNuevo : t.guardar, onclick: function () {
			if ( ! comprobar() ) return;
			guardar.disabled = true;
			guardar.textContent = t.guardando;
			var datosG = { 'do': nuevo ? 'add' : 'replace', key: b ? b.key : '', json: valor(), hash: b && b.hash ? b.hash : '' };
			if ( enTodas && ! nuevo ) datosG.global = 1;
			self.save( datosG ).catch( function ( e ) {
				guardar.disabled = false;
				guardar.textContent = t.guardar;
				estado.className = 'seos-schema-json is-mal';
				estado.textContent = e.message;
			} );
		} } );

		wrap.appendChild( el( 'p', { 'class': 'description', text: nuevo && ! b ? t.nuevoAqui : ( enTodas ? t.editadoTodasTxt : t.editaAqui ) } ) );
		if ( alcance ) wrap.appendChild( alcance );
		if ( b && b.original && b.status !== 'añadido' ) {
			wrap.appendChild( el( 'details', { 'class': 'seos-schema-original' }, [
				el( 'summary', { text: t.verOriginal } ),
				el( 'pre', { text: b.original } ),
				b.json ? el( 'button', { type: 'button', 'class': 'button button-small', text: t.traerOriginal, onclick: function () { poner( b.original ); } } ) : null,
			] ) );
		}
		wrap.appendChild( el( 'label', { 'class': 'seos-schema-label', text: t.tuVersion } ) );
		wrap.appendChild( area );
		wrap.appendChild( estado );
		wrap.appendChild( el( 'div', { 'class': 'seos-schema-acciones' }, [
			guardar,
			el( 'button', { type: 'button', 'class': 'button', text: t.formatear, onclick: function () {
				try { poner( JSON.stringify( JSON.parse( valor() ), null, 2 ) ); } catch ( e ) { comprobar(); }
			} } ),
			el( 'button', { type: 'button', 'class': 'button-link', text: t.cancelar, onclick: function () {
				if ( cerrar ) cerrar();
				else self.render( self.data );
			} } ),
		] ) );

		/* CodeMirror de WordPress (números de línea y marcas de error), si
		 * el usuario no lo tiene desactivado en su perfil. */
		setTimeout( function () {
			if ( cfg.editor && window.wp && wp.codeEditor ) {
				cm = wp.codeEditor.initialize( area, cfg.editor ).codemirror;
				cm.on( 'change', comprobar );
				cm.refresh();
				cm.focus();
			} else {
				area.addEventListener( 'input', comprobar );
				area.focus();
				area.setSelectionRange( 0, 0 );
				area.scrollTop = 0;
			}
			comprobar();
		}, 0 );
		return wrap;
	};

	/* ── La lista de URLs ───────────────────────────────────── */

	function celdaProblemas( s ) {
		if ( ! s ) return el( 'span', { 'class': 'seos-schema-gris', text: '—' } );
		if ( s.code !== 200 ) return el( 'span', { 'class': 'seos-schema-err', text: 'HTTP ' + s.code } );
		if ( ! s.err && ! s.warn ) return el( 'span', { 'class': 'seos-schema-ok', text: t.sinProblemas } );
		var p = el( 'span' );
		if ( s.err ) p.appendChild( el( 'span', { 'class': 'seos-schema-err', text: s.err + ' ' + t.errores } ) );
		if ( s.err && s.warn ) p.appendChild( document.createTextNode( ' · ' ) );
		if ( s.warn ) p.appendChild( el( 'span', { 'class': 'seos-schema-warn', text: s.warn + ' ' + t.avisos } ) );
		return p;
	}

	function lista( tabla ) {
		var filas = Array.prototype.slice.call( tabla.querySelectorAll( 'tbody tr' ) );
		var boton = document.querySelector( '[data-seos-scan-all]' );
		var prog  = document.querySelector( '.seos-schema-progreso' );
		var filtro = document.querySelector( '.seos-schema-filtro' );

		if ( filtro ) filtro.addEventListener( 'input', function () {
			var q = filtro.value.toLowerCase();
			filas.forEach( function ( f ) { f.hidden = q !== '' && f.textContent.toLowerCase().indexOf( q ) === -1; } );
		} );

		if ( ! boton ) return;
		boton.addEventListener( 'click', function () {
			var cola = filas.filter( function ( f ) { return ! f.hidden; } );
			var total = cola.length, hechas = 0;
			boton.disabled = true;
			var una = function () {
				var f = cola.shift();
				if ( ! f ) {
					if ( hechas === total ) { prog.textContent = t.hecho + ' · ' + total; boton.disabled = false; }
					return Promise.resolve();
				}
				f.classList.add( 'is-escaneando' );
				return post( 'seos_schema_scan', { url: f.getAttribute( 'data-path' ) } ).then( function ( res ) {
					var s = res && res.success ? res.data.resumen : null;
					var c = function ( k ) { return f.querySelector( '[data-col="' + k + '"]' ); };
					if ( s ) {
						c( 'types' ).replaceChildren.apply( c( 'types' ), chips( s.types ) );
						c( 'issues' ).replaceChildren( celdaProblemas( s ) );
						c( 'edits' ).textContent = s.edits ? s.edits : '—';
						c( 'when' ).textContent = t.ahora;
					} else {
						c( 'issues' ).replaceChildren( el( 'span', { 'class': 'seos-schema-err', text: res && res.data && res.data.msg ? res.data.msg : t.error } ) );
					}
				} ).catch( function () {} ).then( function () {
					f.classList.remove( 'is-escaneando' );
					hechas++;
					prog.textContent = t.escaneando + ' ' + hechas + ' / ' + total;
					return una();
				} );
			};
			/* Tres a la vez: la web se pide a sí misma, sin agobiarla. */
			una(); una(); una();
		} );
	}

	/* ── Pestaña «Globales» ──────────────────────────────────── */

	function globales( caja ) {
		var scopes = JSON.parse( caja.querySelector( '[data-seos-scopes]' ).textContent );

		function editor( json, scope, alGuardar, alCancelar ) {
			var wrap   = el( 'div', { 'class': 'seos-schema-editor' } );
			var area   = el( 'textarea', { 'class': 'large-text code', rows: 16, spellcheck: 'false' } );
			var estado = el( 'p', { 'class': 'seos-schema-json', 'aria-live': 'polite' } );
			var sel    = el( 'select', {}, Object.keys( scopes ).map( function ( k ) {
				return el( 'option', { value: k, selected: k === scope ? 'selected' : null, text: scopes[ k ] } );
			} ) );
			var cm = null;
			area.value = json;
			var valor = function () { return cm ? cm.getValue() : area.value; };
			var guardar = el( 'button', { type: 'button', 'class': 'button button-primary', text: t.guardar, onclick: function () {
				if ( ! comprobar() ) return;
				guardar.disabled = true;
				guardar.textContent = t.guardando;
				alGuardar( valor(), sel.value ).catch( function ( e ) {
					guardar.disabled = false;
					guardar.textContent = t.guardar;
					estado.className = 'seos-schema-json is-mal';
					estado.textContent = e.message;
				} );
			} } );
			/* Las variables van dentro de cadenas, así que el JSON ya es
			 * válido tal cual se escribe. */
			var comprobar = function () {
				var err = jsonError( valor() );
				estado.className = 'seos-schema-json ' + ( err ? 'is-mal' : 'is-ok' );
				estado.textContent = err ? '✗ ' + t.jsonMal + ': ' + err : '✓ ' + t.jsonOk;
				guardar.disabled = !! err;
				return ! err;
			};
			wrap.append(
				el( 'p', { 'class': 'description', text: t.nuevoGlobal } ),
				el( 'label', { 'class': 'seos-schema-label' }, [ t.dondeSale + ' ', sel ] ),
				area, estado,
				el( 'div', { 'class': 'seos-schema-acciones' }, [
					guardar,
					el( 'button', { type: 'button', 'class': 'button', text: t.formatear, onclick: function () {
						try { var v = JSON.stringify( JSON.parse( valor() ), null, 2 ); if ( cm ) cm.setValue( v ); else area.value = v; } catch ( e ) {}
						comprobar();
					} } ),
					el( 'button', { type: 'button', 'class': 'button-link', text: t.cancelar, onclick: alCancelar } ),
				] )
			);
			setTimeout( function () {
				if ( cfg.editor && window.wp && wp.codeEditor ) {
					cm = wp.codeEditor.initialize( area, cfg.editor ).codemirror;
					cm.on( 'change', comprobar );
					cm.refresh();
				} else {
					area.addEventListener( 'input', comprobar );
				}
				comprobar();
			}, 0 );
			return wrap;
		}

		function guardar( data ) {
			return post( 'seos_schema_global_save', data ).then( function ( res ) {
				if ( ! res || ! res.success ) throw new Error( res && res.data && res.data.msg ? res.data.msg : 'Error' );
				window.location.reload();
			} );
		}

		caja.querySelectorAll( '[data-seos-global]' ).forEach( function ( fila ) {
			var key  = fila.getAttribute( 'data-key' );
			var zona = fila.querySelector( '.seos-schema-zona' );
			var acc  = fila.querySelector( '.seos-schema-acciones' );
			fila.querySelector( '[data-seos-global-editar]' ).addEventListener( 'click', function () {
				acc.hidden = true;
				zona.replaceChildren( editor( fila.querySelector( '[data-seos-global-json]' ).value, fila.getAttribute( 'data-scope' ), function ( json, scope ) {
					return guardar( { 'do': 'save', key: key, json: json, scope: scope } );
				}, function () { zona.replaceChildren(); acc.hidden = false; } ) );
			} );
			fila.querySelector( '[data-seos-global-borrar]' ).addEventListener( 'click', function () {
				if ( window.confirm( t.confirmaBorGlobal ) ) guardar( { 'do': 'delete', key: key } ).catch( function ( e ) { window.alert( e.message ); } );
			} );
		} );

		var nuevo = caja.querySelector( '[data-seos-global-nuevo]' );
		nuevo.querySelector( '[data-seos-global-crear]' ).addEventListener( 'click', function () {
			var plantilla = '{\n  "@context": "https://schema.org",\n  "@type": "Organization",\n  "name": "%sitename%",\n  "url": "%home%"\n}';
			nuevo.replaceChildren( editor( plantilla, 'all', function ( json, scope ) {
				return guardar( { 'do': 'save', key: '', json: json, scope: scope } );
			}, function () { window.location.reload(); } ) );
		} );

		/* «Olvidar» un cambio global cuyo bloque ya no sale. */
		document.querySelectorAll( '[data-seos-global-olvidar]' ).forEach( function ( b ) {
			b.addEventListener( 'click', function () {
				post( 'seos_schema_save', { url: '/', 'do': 'reset', key: '', hash: b.getAttribute( 'data-seos-global-olvidar' ), global: 1 } )
					.then( function () { window.location.reload(); } );
			} );
		} );
	}

	function init() {
		var g = document.querySelector( '[data-seos-globales]' );
		if ( g ) globales( g );
		document.querySelectorAll( '.seos-schema-app' ).forEach( function ( r ) { new Panel( r ); } );
		var tabla = document.querySelector( '.seos-schema-tabla' );
		if ( tabla ) lista( tabla );
	}
	if ( document.readyState === 'loading' ) document.addEventListener( 'DOMContentLoaded', init );
	else init();
}() );
