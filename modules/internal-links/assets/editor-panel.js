/**
 * Suggestions metabox: insert / dismiss / refresh via admin-ajax.
 * Vanilla JS on purpose — no jQuery dependency, works in both editors.
 */
( function () {
	'use strict';

	var panel = document.querySelector( '.ilc-panel' );
	if ( ! panel || typeof window.ilcPanel === 'undefined' ) {
		return;
	}

	var cfg = window.ilcPanel;
	var msg = panel.querySelector( '.ilc-panel-msg' );

	function say( text, isError ) {
		if ( msg ) {
			msg.textContent = text;
			msg.classList.toggle( 'ilc-error', !! isError );
		}
	}

	function post( action, data ) {
		var body = new window.FormData();
		body.append( 'action', action );
		body.append( 'nonce', cfg.nonce );
		Object.keys( data ).forEach( function ( key ) {
			body.append( key, data[ key ] );
		} );
		return window
			.fetch( cfg.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: body } )
			.then( function ( res ) {
				return res.json();
			} );
	}

	panel.addEventListener( 'click', function ( event ) {
		var button = event.target.closest( 'button' );
		if ( ! button ) {
			return;
		}

		var item = button.closest( '.ilc-suggestion' );

		if ( button.classList.contains( 'ilc-insert' ) && item ) {
			button.disabled = true;
			post( 'seos_ilc_insert_link', { suggestion_id: item.dataset.id } ).then( function ( res ) {
				if ( res.success ) {
					item.classList.add( 'ilc-done' );
					item.querySelector( '.ilc-suggestion-actions' ).remove();
					say( cfg.i18n.inserted );
				} else {
					button.disabled = false;
					say( ( res.data && res.data.message ) || cfg.i18n.genericError, true );
				}
			} );
		}

		if ( button.classList.contains( 'ilc-dismiss' ) && item ) {
			button.disabled = true;
			post( 'seos_ilc_dismiss_suggestion', { suggestion_id: item.dataset.id } ).then( function ( res ) {
				if ( res.success ) {
					item.remove();
					say( cfg.i18n.dismissed );
				} else {
					button.disabled = false;
					say( ( res.data && res.data.message ) || cfg.i18n.genericError, true );
				}
			} );
		}

		if ( button.classList.contains( 'ilc-refresh' ) ) {
			button.disabled = true;
			post( 'seos_ilc_refresh_suggestions', { post_id: panel.dataset.postId } ).then( function ( res ) {
				button.disabled = false;
				if ( res.success ) {
					say( cfg.i18n.refreshed );
				} else {
					say( ( res.data && res.data.message ) || cfg.i18n.genericError, true );
				}
			} );
		}
	} );
} )();
