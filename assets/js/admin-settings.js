/**
 * AMW Form - settings page scripts.
 * Enqueued only on the AMW Form panel (AMW menu). Translated strings, presets and
 * config arrive from PHP via wp_localize_script as window.amwFormAdmin.
 */
( function( $ ) {
	'use strict';

	var L = window.amwFormAdmin || { presets: {} };

	$( function() {

		// ── Colour fields: WordPress Iris picker (type or paste a hex; clear = preset default) ──
		// A failure here must never stop the field editor below from working.
		try {
			$( '.amw-color-field' ).wpColorPicker();
		} catch ( err ) {
			window.console && window.console.error( 'AMW Form: colour picker failed', err );
		}

		// ── Field editor ──
		var $list     = $( '#amw-fields-list' );
		var template  = document.getElementById( 'amw-field-template' );
		var nextIndex = 1000; // Above any server-rendered index.

		function rowCount() { return $list.children( '.amw-field-row' ).length; }

		function newRow( data ) {
			var html = template.innerHTML.replace( /__i__/g, String( nextIndex++ ) );
			var $row = $( $.parseHTML( $.trim( html ) ) ).filter( '.amw-field-row' ).first();
			if ( data ) {
				$row.find( '.amw-f-id' ).val( data.id || '' );
				$row.find( '.amw-f-label' ).val( data.label || '' );
				$row.find( '.amw-f-type' ).val( data.type || 'text' );
				$row.find( '.amw-f-placeholder' ).val( data.placeholder || '' );
				$row.find( '.amw-f-required' ).prop( 'checked', data.required === '1' );
				$row.find( '.amw-f-options' ).val( data.options || '' );
				$row.find( '.amw-f-subject' ).prop( 'checked', data.subject === '1' );
				$row.attr( 'data-type', data.type || 'text' );
			}
			return $row;
		}

		// Show the options box only for dropdowns.
		$list.on( 'change', '.amw-f-type', function() {
			$( this ).closest( '.amw-field-row' ).attr( 'data-type', $( this ).val() );
		} );

		// Only one field can be the email subject.
		$list.on( 'change', '.amw-f-subject', function() {
			if ( this.checked ) {
				$list.find( '.amw-f-subject' ).not( this ).prop( 'checked', false );
			}
		} );

		$list.on( 'click', '.amw-f-remove', function( e ) {
			e.preventDefault();
			$( this ).closest( '.amw-field-row' ).remove();
		} );
		$list.on( 'click', '.amw-f-up', function( e ) {
			e.preventDefault();
			var $row = $( this ).closest( '.amw-field-row' );
			$row.prev( '.amw-field-row' ).before( $row );
		} );
		$list.on( 'click', '.amw-f-down', function( e ) {
			e.preventDefault();
			var $row = $( this ).closest( '.amw-field-row' );
			$row.next( '.amw-field-row' ).after( $row );
		} );

		$( '#amw-field-add' ).on( 'click', function( e ) {
			e.preventDefault();
			if ( rowCount() >= L.maxFields ) {
				window.alert( L.maxReached );
				return;
			}
			var $row = newRow();
			$list.append( $row );
			$row.find( '.amw-f-label' ).trigger( 'focus' );
		} );

		// ── Form switcher and "New form" in the save bar ──
		$( '#amw-form-switch' ).on( 'change', function() {
			window.location.href = this.value;
		} );
		$( '.amw-formbar__toggle' ).on( 'click', function() {
			var $create = $( '.amw-formbar__create' ), open = $create.prop( 'hidden' );
			$create.prop( 'hidden', ! open );
			$( this ).attr( 'aria-expanded', open ? 'true' : 'false' );
			if ( open ) { $create.find( 'input' ).trigger( 'focus' ); }
		} );

		// ── Copy a shortcode ──
		$( '.amw-copy' ).on( 'click', function( e ) {
			e.preventDefault();
			var $btn = $( this ), text = $btn.data( 'copy' ), label = $btn.text();
			var done = function() {
				$btn.text( $btn.data( 'done' ) );
				window.setTimeout( function() { $btn.text( label ); }, 1500 );
			};
			if ( window.navigator.clipboard && window.navigator.clipboard.writeText ) {
				window.navigator.clipboard.writeText( text ).then( done );
				return;
			}
			var $tmp = $( '<textarea readonly>' ).val( text ).css( { position: 'fixed', opacity: 0 } ).appendTo( 'body' );
			$tmp[0].select();
			try { document.execCommand( 'copy' ); done(); } catch ( err ) { /* nothing to do */ }
			$tmp.remove();
		} );

		// ── Field presets: replace the editor rows (saved only when the user saves) ──
		// The preset travels in the button itself (data-fields). Confirmation is inline instead of a
		// native dialog, so a browser that blocks dialogs cannot make the buttons look dead.
		var armed = null, armTimer = null;
		function disarm() {
			armed = null;
			window.clearTimeout( armTimer );
			var $note = $( '.amw-preset-note' );
			$note.text( $note.data( 'default' ) ).css( 'color', '' );
		}
		$( document ).on( 'click', '.amw-field-preset', function( e ) {
			e.preventDefault();
			var $btn   = $( this );
			var fields = $btn.data( 'fields' );
			if ( ! fields || 'object' !== typeof fields ) {
				fields = ( L.presets || {} )[ $btn.data( 'preset' ) ];
			}
			if ( ! fields ) {
				window.console && window.console.error( 'AMW Form: preset data missing', $btn.data( 'preset' ) );
				return;
			}
			if ( rowCount() && armed !== this ) {
				disarm();
				armed = this;
				$( '.amw-preset-note' ).text( L.confirmPreset ).css( 'color', '#b32d2e' );
				armTimer = window.setTimeout( disarm, 7000 );
				return;
			}
			disarm();
			$list.empty();
			$.each( fields, function( _, f ) { $list.append( newRow( f ) ); } );
		} );
	} );

}( jQuery ) );
