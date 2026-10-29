( function () {
	var config = window.countingdowntoAdminSettings || {};
	var strings = config.strings || {};

	function confirmDisconnect() {
		var forms = document.querySelectorAll( 'form[data-countingdownto-confirm]' );
		Array.prototype.forEach.call( forms, function ( form ) {
			form.addEventListener( 'submit', function ( event ) {
				if ( ! window.confirm( form.getAttribute( 'data-countingdownto-confirm' ) ) ) {
					event.preventDefault();
				}
			} );
		} );
	}

	function line( ok, text ) {
		var p = document.createElement( 'p' );
		p.style.margin = '0.5em 0';
		p.textContent = ( ok ? '✓ ' : '✗ ' ) + text;
		return p;
	}

	function checkBrowserAsset( assetUrl ) {
		return new Promise( function ( resolve ) {
			var img = new Image();
			var done = false;
			function finish( ok, detail ) {
				if ( done ) {
					return;
				}
				done = true;
				resolve( { ok: ok, detail: detail || '' } );
			}
			img.onload = function () {
				finish( true, '' );
			};
			img.onerror = function () {
				finish( false, 'load error' );
			};
			setTimeout( function () {
				finish( false, 'timeout' );
			}, 8000 );
			img.src = assetUrl + ( assetUrl.indexOf( '?' ) === -1 ? '?' : '&' ) + 'countingdownto_diag=' + Date.now();
		} );
	}

	function diagnostics() {
		var button = document.getElementById( 'countingdownto-run-diagnostics' );
		var out = document.getElementById( 'countingdownto-diagnostics-results' );
		if ( ! button || ! out ) {
			return;
		}

		button.addEventListener( 'click', function () {
			button.disabled = true;
			out.textContent = '';
			out.appendChild( document.createTextNode( strings.running ) );

			var serverPromise = fetch( config.restUrl, {
				method: 'POST',
				credentials: 'same-origin',
				headers: { 'X-WP-Nonce': config.nonce }
			} ).then( function ( r ) {
				return r.json();
			} );

			Promise.all( [ serverPromise, checkBrowserAsset( config.assetUrl ) ] ).then( function ( results ) {
				var server = results[ 0 ] || {};
				var browser = results[ 1 ] || {};
				out.textContent = '';

				out.appendChild( line( !! server.ok, server.message || strings.serverFailed ) );
				if ( server.detail ) {
					var d = document.createElement( 'p' );
					d.className = 'description';
					d.textContent = String( server.detail ).slice( 0, 200 );
					out.appendChild( d );
				}

				if ( browser.ok ) {
					out.appendChild( line( true, strings.browserOk ) );
				} else {
					out.appendChild( line( false, strings.browserFailed ) );
				}
			} ).catch( function () {
				out.textContent = '';
				out.appendChild( line( false, strings.requestFailed ) );
			} ).then( function () {
				button.disabled = false;
			} );
		} );
	}

	confirmDisconnect();
	diagnostics();
} )();
