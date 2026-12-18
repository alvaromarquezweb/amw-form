/**
 * AMW Form - front-end script.
 * Sends the form via fetch (admin-ajax) and shows the result in place.
 * Without JavaScript the form falls back to a normal admin-post submission.
 * Strings arrive from PHP via wp_localize_script as window.amwForm.
 */
( function () {
	'use strict';

	var cfg  = window.amwForm || { ajaxUrl: '', i18n: {} };
	var i18n = cfg.i18n || {};

	// Where the visitor came from. Kept in sessionStorage (no cookie, gone when the tab closes) and sent
	// with the form so it can be added to the email. Only runs when the setting is on.
	var UTM_KEYS = [ 'utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content' ];

	function readOrigin() {
		var key   = 'amw_form_origin';
		var store = {};
		try { store = JSON.parse( window.sessionStorage.getItem( key ) || '{}' ) || {}; } catch ( e ) { store = {}; }

		// First page of the visit: its address (without query string) and the referring site.
		if ( ! store.landing ) {
			store.landing = window.location.protocol + '//' + window.location.host + window.location.pathname;
			try {
				var host = document.referrer ? new window.URL( document.referrer ).hostname : '';
				if ( host && host !== window.location.hostname ) { store.ref = host; }
			} catch ( e ) { /* unreadable referrer */ }
		}

		// A new campaign replaces the previous one.
		if ( window.URLSearchParams ) {
			var params = new window.URLSearchParams( window.location.search );
			var fresh  = UTM_KEYS.some( function ( k ) { return !! params.get( k ); } );
			if ( fresh ) {
				UTM_KEYS.forEach( function ( k ) {
					var v = params.get( k );
					if ( v ) { store[ k ] = v.slice( 0, 100 ); } else { delete store[ k ]; }
				} );
			}
		}

		try { window.sessionStorage.setItem( key, JSON.stringify( store ) ); } catch ( e ) { /* storage blocked */ }
		return store;
	}

	function addOrigin( form ) {
		if ( ! cfg.origin ) { return; }
		var data = readOrigin();
		Object.keys( data ).forEach( function ( k ) {
			var input = document.createElement( 'input' );
			input.type  = 'hidden';
			input.name  = 'amw_o[' + k + ']';
			input.value = data[ k ];
			form.appendChild( input );
		} );
	}

	function init( form ) {
		addOrigin( form );
		var root     = form.closest( '.amw-form' );
		var status   = root.querySelector( '.amw-form__status' );
		var button   = form.querySelector( '.amw-form__submit' );
		var timeField = form.querySelector( 'input[name="amw_t"]' );
		var loadedAt = Date.now();
		var label    = button ? button.textContent : '';

		function clearErrors() {
			form.querySelectorAll( '[data-amw-error]' ).forEach( function ( el ) { el.textContent = ''; } );
			form.querySelectorAll( '[aria-invalid]' ).forEach( function ( el ) { el.removeAttribute( 'aria-invalid' ); } );
		}

		function setStatus( type, text ) {
			status.className = 'amw-form__status' + ( type ? ' is-' + type : '' );
			status.textContent = text || '';
		}

		function resetTurnstile() {
			var widget = form.querySelector( '.cf-turnstile' );
			if ( widget && window.turnstile ) {
				try { window.turnstile.reset( widget ); } catch ( e ) { /* widget not ready */ }
			}
		}

		function showFieldErrors( errors ) {
			var first = null;
			Object.keys( errors ).forEach( function ( id ) {
				var holder = form.querySelector( '[data-amw-error="' + id + '"]' );
				if ( holder ) { holder.textContent = errors[ id ]; }
				var input = id === 'consent'
					? form.querySelector( '[name="amw_consent"]' )
					: ( id === 'math'
						? form.querySelector( '[name="amw_math"]' )
						: form.querySelector( '[name="amw_f[' + id + ']"]' ) );
				if ( input ) {
					input.setAttribute( 'aria-invalid', 'true' );
					if ( ! first ) { first = input; }
				}
			} );
			if ( first ) { first.focus(); }
		}

		// Character counter for textareas (shown only once the visitor types).
		form.querySelectorAll( 'textarea[maxlength]' ).forEach( function ( ta ) {
			var counter = ta.parentNode.querySelector( '[data-amw-count]' );
			if ( ! counter ) { return; }
			var update = function () {
				counter.textContent = ta.value.length ? ta.value.length + ' / ' + ta.maxLength : '';
			};
			ta.addEventListener( 'input', update );
		} );

		form.addEventListener( 'submit', function ( e ) {
			// Browser validation first (required, email, etc.).
			if ( ! form.checkValidity() ) {
				e.preventDefault();
				form.reportValidity();
				return;
			}
			if ( ! window.fetch || ! window.FormData || ! cfg.ajaxUrl ) {
				return; // Let the browser do a normal submission.
			}
			e.preventDefault();

			clearErrors();
			if ( timeField ) { timeField.value = String( Date.now() - loadedAt ); }

			button.disabled = true;
			button.setAttribute( 'aria-busy', 'true' );
			button.textContent = i18n.sending || label;
			setStatus( '', '' );

			fetch( cfg.ajaxUrl, {
				method: 'POST',
				credentials: 'same-origin',
				body: new FormData( form )
			} )
				.then( function ( r ) { return r.json(); } )
				.then( function ( res ) {
					if ( res && res.ok ) {
						form.hidden = true;
						setStatus( 'ok', res.message );
						status.focus();
						// Hooks for analytics: a DOM event and a dataLayer push (Google Tag Manager).
						document.dispatchEvent( new CustomEvent( 'amw_form_sent', { detail: { id: root.id } } ) );
						window.dataLayer = window.dataLayer || [];
						window.dataLayer.push( { event: 'amw_form_sent' } );
						if ( res.redirect && /^https?:\/\//i.test( res.redirect ) ) {
							setTimeout( function () { window.location.assign( res.redirect ); }, 400 );
						}
						return;
					}
					if ( res && res.challenge ) {
						// New sum after a wrong or expired answer.
						var ml = form.querySelector( '[data-amw-math-label]' );
						var mt = form.querySelector( 'input[name="amw_math_token"]' );
						var mi = form.querySelector( 'input[name="amw_math"]' );
						if ( ml ) { ml.textContent = res.challenge.label; }
						if ( mt ) { mt.value = res.challenge.token; }
						if ( mi ) { mi.value = ''; }
					}
					setStatus( 'error', ( res && res.message ) || i18n.network );
					if ( res && res.errors ) { showFieldErrors( res.errors ); }
					else { status.focus(); }
					resetTurnstile();
				} )
				.catch( function () {
					setStatus( 'error', i18n.network );
					status.focus();
				} )
				.then( function () {
					button.disabled = false;
					button.removeAttribute( 'aria-busy' );
					button.textContent = label;
				} );
		} );
	}

	function boot() {
		document.querySelectorAll( '[data-amw-form]' ).forEach( init );
	}

	if ( 'loading' === document.readyState ) {
		document.addEventListener( 'DOMContentLoaded', boot );
	} else {
		boot();
	}
}() );
