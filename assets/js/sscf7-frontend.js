/**
 * Supple Spam Shield for CF7 — Frontend script.
 *
 * Sets the timestamp, clears the honeypot field on page load,
 * and optionally disables the submit button during form processing.
 *
 * @package Supple_Spam_Shield_CF7
 * @since   1.0.0
 */
( function () {
	'use strict';

	var pageLoadTime = Math.floor( Date.now() / 1000 );

	function initForm( form ) {
		var tsField = form.querySelector( 'input[name="sscf7_ts"]' );
		if ( tsField && ! tsField.value ) {
			tsField.value = pageLoadTime;
		}

		var trapField = form.querySelector( 'input[name="sscf7_hp_field"]' );
		if ( trapField ) {
			trapField.value = '';
		}
	}

	function initForms() {
		var forms = document.querySelectorAll( '.wpcf7-form' );
		forms.forEach( initForm );
	}

	// Watch for dynamically added CF7 forms (popups, modals, AJAX-loaded).
	var observer = new MutationObserver( function ( mutations ) {
		mutations.forEach( function ( mutation ) {
			mutation.addedNodes.forEach( function ( node ) {
				if ( 1 !== node.nodeType ) {
					return;
				}
				if ( node.classList && node.classList.contains( 'wpcf7-form' ) ) {
					initForm( node );
				}
				var nested = node.querySelectorAll
					? node.querySelectorAll( '.wpcf7-form' )
					: [];
				nested.forEach( initForm );
			} );
		} );
	} );

	// Set timestamp on page load.
	if ( 'loading' === document.readyState ) {
		document.addEventListener( 'DOMContentLoaded', function () {
			initForms();
			observer.observe( document.body, { childList: true, subtree: true } );
		} );
	} else {
		initForms();
		observer.observe( document.body, { childList: true, subtree: true } );
	}

	// Also set timestamp on any form submit as a fallback.
	document.addEventListener( 'submit', function ( e ) {
		if ( ! e.target.classList.contains( 'wpcf7-form' ) ) {
			return;
		}
		var tsField = e.target.querySelector( 'input[name="sscf7_ts"]' );
		if ( tsField && ! tsField.value ) {
			tsField.value = pageLoadTime;
		}
	}, true );

	// Disable submit button after CF7 picks up the click.
	document.addEventListener( 'click', function ( e ) {
		var btn = e.target.closest( '.wpcf7-submit' );
		if ( ! btn || btn.disabled ) {
			return;
		}
		btn.dataset.sscf7OriginalValue = btn.value || btn.textContent;
		// Defer disable so CF7's submit handler can still read the button.
		setTimeout( function () {
			if ( ! btn.disabled ) {
				btn.disabled = true;
				if ( 'INPUT' === btn.tagName ) {
					btn.value = btn.dataset.sscf7OriginalValue + '\u2026';
				}
			}
		}, 100 );
	} );

	// Re-enable on validation error so the user can fix and resubmit.
	document.addEventListener( 'wpcf7invalid', re_enable );
	document.addEventListener( 'wpcf7spam', re_enable );
	document.addEventListener( 'wpcf7mailfailed', re_enable );

	function re_enable( e ) {
		var btn = e.target.querySelector( '.wpcf7-submit' );
		if ( btn ) {
			btn.disabled = false;
			if ( 'INPUT' === btn.tagName && btn.dataset.sscf7OriginalValue ) {
				btn.value = btn.dataset.sscf7OriginalValue;
			}
			delete btn.dataset.sscf7OriginalValue;
		}
	}
} )();
