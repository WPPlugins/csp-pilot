/**
 * CSP Pilot admin page: small progressive enhancements. The page works without this script.
 */
( function () {
	'use strict';

	document.addEventListener( 'DOMContentLoaded', function () {
		var template = document.getElementById( 'cspp-template' );
		var analyticsRow = document.getElementById( 'cspp-analytics-row' );
		var confirmBox = document.getElementById( 'cspp-confirm-enforce' );
		var modes = document.querySelectorAll( 'input[type="radio"][name$="[mode]"]' );
		var initialMode = '';
		var i;

		// Show the analytics host field only for the matching template.
		function updateTemplate() {
			if ( template && analyticsRow ) {
				analyticsRow.style.display = template.value === 'basis_analytics' ? '' : 'none';
			}
		}

		// Show the confirmation only when switching to "enforce".
		function updateMode() {
			var selected = '';
			for ( i = 0; i < modes.length; i++ ) {
				if ( modes[ i ].checked ) {
					selected = modes[ i ].value;
				}
			}
			if ( confirmBox ) {
				confirmBox.style.display = selected === 'enforce' && initialMode !== 'enforce' ? '' : 'none';
			}
		}

		for ( i = 0; i < modes.length; i++ ) {
			if ( modes[ i ].checked ) {
				initialMode = modes[ i ].value;
			}
			modes[ i ].addEventListener( 'change', updateMode );
		}
		if ( template ) {
			template.addEventListener( 'change', updateTemplate );
		}
		updateTemplate();
		updateMode();

		// Copy button for the command line examples. Without the script the text can still be selected.
		var copyBlocks = document.querySelectorAll( '[data-cspp-copy]' );
		var strings = window.csppAdmin || { copy: 'Copy', copied: 'Copied' };
		function addCopyButton( block ) {
			var button = document.createElement( 'button' );
			var text = block.getAttribute( 'data-cspp-copy' );
			button.type = 'button';
			button.className = 'button button-small cspp-copy-button';
			button.textContent = strings.copy;
			button.addEventListener( 'click', function () {
				if ( ! navigator.clipboard || ! navigator.clipboard.writeText ) {
					var range = document.createRange();
					range.selectNodeContents( block.firstChild );
					window.getSelection().removeAllRanges();
					window.getSelection().addRange( range );
					return;
				}
				navigator.clipboard.writeText( text ).then( function () {
					button.textContent = strings.copied;
					window.setTimeout( function () {
						button.textContent = strings.copy;
					}, 2000 );
				} );
			} );
			block.appendChild( button );
		}
		for ( i = 0; i < copyBlocks.length; i++ ) {
			addCopyButton( copyBlocks[ i ] );
		}

		// A link to a step (progress bar, other tabs) opens that step.
		function openStepFromHash() {
			var target = window.location.hash ? document.querySelector( window.location.hash ) : null;
			var details = target && target.querySelector ? target.querySelector( 'details.cspp-step-details' ) : null;
			if ( details ) {
				details.open = true;
			}
		}
		window.addEventListener( 'hashchange', openStepFromHash );
		openStepFromHash();

		// Site scan: the scan runs in the request of the form, which takes a while. Until the answer
		// arrives, show that it runs and how far it is (the progress is polled from the server).
		function format( text, values ) {
			return text.replace( /%(\d)\$[sd]/g, function ( match, position ) {
				return String( values[ position - 1 ] );
			} );
		}
		function startScanProgress( form ) {
			var box = document.createElement( 'div' );
			var bar = document.createElement( 'progress' );
			var label = document.createElement( 'p' );
			var spinner = document.createElement( 'span' );
			var timer;

			box.className = 'cspp-scan-progress';
			box.setAttribute( 'role', 'status' );
			box.setAttribute( 'aria-live', 'polite' );
			spinner.className = 'spinner is-active';
			bar.max = 1;
			bar.removeAttribute( 'value' );
			label.textContent = strings.scanRunning;
			box.appendChild( spinner );
			box.appendChild( bar );
			box.appendChild( label );
			form.appendChild( box );

			function poll() {
				var body = new window.FormData();
				body.append( 'action', 'cspp_scan_progress' );
				body.append( '_ajax_nonce', strings.scanNonce );
				window.fetch( strings.ajaxUrl, { method: 'POST', body: body, credentials: 'same-origin' } )
					.then( function ( response ) {
						return response.ok ? response.json() : null;
					} )
					.then( function ( answer ) {
						var progress = answer && answer.success ? answer.data : null;
						if ( ! progress || ! progress.total ) {
							return;
						}
						bar.max = progress.total;
						bar.value = progress.done;
						label.textContent = progress.done >= progress.total
							? strings.scanFinish
							: strings.scanRunning + ' ' + format( strings.scanProgress, [ progress.done, progress.total, progress.path ] );
					} )
					.catch( function () {} );
			}
			if ( window.fetch && window.FormData && strings.ajaxUrl ) {
				timer = window.setInterval( poll, 1000 );
				window.addEventListener( 'pagehide', function () {
					window.clearInterval( timer );
				} );
			}
		}
		var scanForms = document.querySelectorAll( 'form.cspp-scan-form, form.cspp-scan-start' );
		for ( i = 0; i < scanForms.length; i++ ) {
			scanForms[ i ].addEventListener( 'submit', function ( event ) {
				var form = event.currentTarget;
				var buttons = form.querySelectorAll( 'button, input[type="submit"]' );
				var j;
				// A second click would only be refused by the server ("one scan at a time").
				if ( form.getAttribute( 'data-cspp-running' ) ) {
					event.preventDefault();
					return;
				}
				form.setAttribute( 'data-cspp-running', '1' );
				// Not "disabled": a disabled submit button would not send its value (the scan target).
				for ( j = 0; j < buttons.length; j++ ) {
					buttons[ j ].setAttribute( 'aria-disabled', 'true' );
					buttons[ j ].classList.add( 'disabled' );
				}
				startScanProgress( form );
			} );
		}
	} );
}() );
