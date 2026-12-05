( function () {
	'use strict';

	var localizedData = window.eclData || {};
	var canvas = document.getElementById( 'ecl-chart' );
	var canvasPoints = null;
	if ( canvas && canvas.getAttribute( 'data-points' ) ) {
		canvasPoints = JSON.parse( canvas.getAttribute( 'data-points' ) );
	}
	var fallbackI18n = {
		reading: 'Læser billedet… (første gang kan tage lidt tid)',
		savingPhoto: 'Gemmer billedet …',
		photoSaved: 'Billedet er gemt. De tre nyeste billeder beholdes.',
		photoSaveFailed: 'Billedet kunne ikke gemmes på serveren. OCR prøver stadig at læse det.',
		done: 'Tjek de fundne værdier, ret dem om nødvendigt, og gem.',
		notFound: 'Kunne ikke finde alle værdier. Udfyld dem manuelt.',
		failed: 'Billedet kunne ikke læses. Udfyld værdierne manuelt.',
		noData: 'Ingen data endnu.',
		winter: 'Vinter',
		spring: 'Forår',
		summer: 'Sommer',
		autumn: 'Efterår',
		axisLabel: 'Batterikapacitet (kWh)'
	};
	var today = new Date();
	var localToday = today.getFullYear() + '-' +
		String( today.getMonth() + 1 ).padStart( 2, '0' ) + '-' +
		String( today.getDate() ).padStart( 2, '0' );
	var i18n = {};
	var data = {
		points: Array.isArray( canvasPoints ) ? canvasPoints :
			( Array.isArray( localizedData.points ) ? localizedData.points : [] ),
		today: canvas && canvas.getAttribute( 'data-today' ) ?
			canvas.getAttribute( 'data-today' ) :
			( typeof localizedData.today === 'string' ? localizedData.today : localToday ),
		ajaxUrl: typeof localizedData.ajaxUrl === 'string' ? localizedData.ajaxUrl : '',
		photoNonce: typeof localizedData.photoNonce === 'string' ? localizedData.photoNonce : '',
		tesseractUrl: typeof localizedData.tesseractUrl === 'string' && localizedData.tesseractUrl ?
			localizedData.tesseractUrl :
			'https://cdn.jsdelivr.net/npm/tesseract.js@5/dist/tesseract.min.js'
	};
	Object.keys( fallbackI18n ).forEach( function ( key ) {
		i18n[ key ] = localizedData.i18n && localizedData.i18n[ key ] ?
			localizedData.i18n[ key ] :
			fallbackI18n[ key ];
	} );

	var percentInput = document.getElementById( 'ecl-percent' );
	var kwhInput = document.getElementById( 'ecl-kwh' );
	var preview = document.getElementById( 'ecl-capacity-preview' );
	var statusEl = document.getElementById( 'ecl-ocr-status' );
	var photoSaveStatusEl = document.getElementById( 'ecl-photo-save-status' );
	var photoInput = document.getElementById( 'ecl-photo' );
	var savedPhotos = document.getElementById( 'ecl-saved-photos' );
	var photoDialog = document.getElementById( 'ecl-photo-dialog' );
	var photoDialogImage = photoDialog ? photoDialog.querySelector( 'img' ) : null;
	var chargeSubmitButton = document.querySelector( '#ecl-charge-form button[type="submit"]' );

	function toNumber( value ) {
		var n = parseFloat( String( value ).replace( ',', '.' ) );
		return isNaN( n ) ? 0 : n;
	}

	function updatePreview() {
		if ( ! preview || ! percentInput || ! kwhInput ) {
			return;
		}
		var percent = toNumber( percentInput.value );
		var kwh = toNumber( kwhInput.value );
		preview.textContent = percent > 0 && kwh > 0 ?
			'= ' + ( kwh / ( percent / 100 ) ).toFixed( 2 ) + ' kWh' :
			'';
	}

	function loadTesseract() {
		return new Promise( function ( resolve, reject ) {
			if ( window.Tesseract ) {
				resolve( window.Tesseract );
				return;
			}
			var script = document.createElement( 'script' );
			script.src = data.tesseractUrl;
			script.onload = function () {
				resolve( window.Tesseract );
			};
			script.onerror = reject;
			document.head.appendChild( script );
		} );
	}

	function parseText( text ) {
		var rangeMatch = text.match( /(\d{1,3})\s*%?\s*[^\d\s%]{1,3}\s*(\d{1,3})\s*%/ );
		var percentMatch = text.match( /(\d{1,3}(?:[.,]\d+)?)\s*%/ );
		var kwhMatch = text.match( /(\d{1,3}(?:[.,]\d+)?)\s*k\s*w\s*[hn]/i );
		var from = '';
		var to = '';
		var percent = '';

		if ( rangeMatch && parseInt( rangeMatch[ 2 ], 10 ) > parseInt( rangeMatch[ 1 ], 10 ) ) {
			from = rangeMatch[ 1 ];
			to = rangeMatch[ 2 ];
			percent = String( parseInt( to, 10 ) - parseInt( from, 10 ) );
		} else if ( percentMatch ) {
			percent = percentMatch[ 1 ].replace( ',', '.' );
		}

		return {
			percent: percent,
			from: from,
			to: to,
			kwh: kwhMatch ? kwhMatch[ 1 ].replace( ',', '.' ) : ''
		};
	}

	function showResult( found ) {
		var ok = found.percent && found.kwh;
		var lines = [];
		lines.push( ( found.kwh ? '✔ ' : '✘ ' ) + 'Opladet energi: ' + ( found.kwh ? found.kwh + ' kWh' : 'ikke fundet' ) );
		if ( found.from ) {
			lines.push( '✔ SOC: ' + found.from + '% → ' + found.to + '% (= ' + found.percent + '% opladet)' );
		} else {
			lines.push( ( found.percent ? '✔ ' : '✘ ' ) + 'SOC: ' + ( found.percent ? found.percent + '% opladet' : 'ikke fundet' ) );
		}
		lines.push( ok ? i18n.done : i18n.notFound );
		statusEl.textContent = lines.join( '\n' );
		statusEl.style.whiteSpace = 'pre-line';
		statusEl.style.fontWeight = '600';
		statusEl.style.color = ok ? '#1a7f37' : '#b42318';
	}

	function processPhoto( source ) {
		statusEl.textContent = i18n.reading;

		loadTesseract()
			.then( function ( Tesseract ) {
				return Tesseract.recognize( source, 'eng' );
			} )
			.then( function ( result ) {
				var found = parseText( result.data.text || '' );
				if ( found.percent ) {
					percentInput.value = found.percent;
				}
				if ( found.kwh ) {
					kwhInput.value = found.kwh;
				}
				updatePreview();
				showResult( found );
			} )
			.catch( function () {
				statusEl.textContent = i18n.failed;
				statusEl.style.color = '#b42318';
			} );
	}

	function addSavedPhoto( photo ) {
		if ( ! savedPhotos ) {
			return;
		}

		var item = document.createElement( 'div' );
		item.className = 'ecl-saved-item';

		var button = document.createElement( 'button' );
		button.type = 'button';
		button.className = 'ecl-saved-photo';
		button.setAttribute( 'data-photo-id', String( photo.id ) );

		var image = document.createElement( 'img' );
		image.src = photo.imageUrl;
		image.alt = 'Gemt billede fra ' + photo.createdAt;

		var caption = document.createElement( 'span' );
		caption.textContent = photo.createdAt;
		button.appendChild( image );
		button.appendChild( caption );

		var actions = document.createElement( 'div' );
		actions.className = 'ecl-photo-actions';

		var copyButton = document.createElement( 'button' );
		copyButton.type = 'button';
		copyButton.className = 'ecl-photo-copy';
		copyButton.textContent = 'Kopiér';

		var download = document.createElement( 'a' );
		download.className = 'ecl-photo-download';
		download.href = photo.imageUrl;
		download.setAttribute( 'download', 'ev-charge-' + photo.id + '.jpg' );
		download.textContent = 'Gem';

		actions.appendChild( copyButton );
		actions.appendChild( download );

		var deleteButton = document.createElement( 'button' );
		deleteButton.type = 'button';
		deleteButton.className = 'ecl-photo-delete';
		deleteButton.setAttribute( 'aria-label', 'Slet billede' );
		deleteButton.textContent = '🗑';
		actions.appendChild( deleteButton );
		item.appendChild( button );
		item.appendChild( actions );
		savedPhotos.insertBefore( item, savedPhotos.firstChild );

		while ( savedPhotos.children.length > 3 ) {
			savedPhotos.removeChild( savedPhotos.lastChild );
		}
	}

	// Shrinks large camera photos so the upload stays well below server limits.
	function resizeForUpload( file ) {
		var maxSide = 1600;

		return new Promise( function ( resolve ) {
			var url = URL.createObjectURL( file );
			var img = new Image();

			img.onload = function () {
				URL.revokeObjectURL( url );
				var scale = Math.min( 1, maxSide / Math.max( img.naturalWidth, img.naturalHeight ) );
				var width = Math.max( 1, Math.round( img.naturalWidth * scale ) );
				var height = Math.max( 1, Math.round( img.naturalHeight * scale ) );
				var tmp = document.createElement( 'canvas' );
				tmp.width = width;
				tmp.height = height;
				tmp.getContext( '2d' ).drawImage( img, 0, 0, width, height );
				tmp.toBlob( function ( blob ) {
					resolve( blob || file );
				}, 'image/jpeg', 0.85 );
			};
			img.onerror = function () {
				URL.revokeObjectURL( url );
				resolve( file );
			};
			img.src = url;
		} );
	}

	function savePhoto( file ) {
		return resizeForUpload( file ).then( function ( blob ) {
			var formData = new FormData();
			formData.append( 'action', 'ecl_save_photo' );
			formData.append( 'nonce', data.photoNonce );
			formData.append( 'ecl_photo', blob, 'photo.jpg' );

			return fetch( data.ajaxUrl, {
				method: 'POST',
				body: formData,
				credentials: 'same-origin'
			} );
		} ).then( function ( response ) {
			return response.text().then( function ( text ) {
				var result = null;
				try {
					result = JSON.parse( text );
				} catch ( e ) {
					throw new Error( i18n.photoSaveFailed + ' (serverfejl ' + response.status + ')' );
				}
				if ( ! response.ok || ! result.success ) {
					throw new Error( result.data && result.data.message ? result.data.message : i18n.photoSaveFailed );
				}
				return result.data;
			} );
		} );
	}

	if ( photoInput ) {
		photoInput.addEventListener( 'change', function () {
			var file = photoInput.files && photoInput.files[ 0 ];
			if ( ! file ) {
				return;
			}

			photoSaveStatusEl.textContent = i18n.savingPhoto;
			photoSaveStatusEl.style.color = '';
			if ( chargeSubmitButton ) {
				chargeSubmitButton.disabled = true;
			}
			savePhoto( file )
				.then( function ( photo ) {
					addSavedPhoto( photo );
					photoSaveStatusEl.textContent = i18n.photoSaved;
					photoSaveStatusEl.style.color = '#1a7f37';
				} )
				.catch( function ( error ) {
					photoSaveStatusEl.textContent = error.message || i18n.photoSaveFailed;
					photoSaveStatusEl.style.color = '#b42318';
				} )
				.finally( function () {
					if ( chargeSubmitButton ) {
						chargeSubmitButton.disabled = false;
					}
				} );

			processPhoto( file );
		} );
	}

	// The clipboard only accepts PNG images, so the saved JPEG is converted first.
	function copyImageToClipboard( src ) {
		if ( ! navigator.clipboard || ! window.ClipboardItem ) {
			return Promise.reject( new Error( 'unsupported' ) );
		}

		return fetch( src, { credentials: 'same-origin' } )
			.then( function ( response ) {
				if ( ! response.ok ) {
					throw new Error( 'fetch' );
				}
				return response.blob();
			} )
			.then( function ( blob ) {
				return createImageBitmap( blob );
			} )
			.then( function ( bitmap ) {
				var tmp = document.createElement( 'canvas' );
				tmp.width = bitmap.width;
				tmp.height = bitmap.height;
				tmp.getContext( '2d' ).drawImage( bitmap, 0, 0 );
				return new Promise( function ( resolve, reject ) {
					tmp.toBlob( function ( png ) {
						return png ? resolve( png ) : reject( new Error( 'png' ) );
					}, 'image/png' );
				} );
			} )
			.then( function ( png ) {
				return navigator.clipboard.write( [ new ClipboardItem( { 'image/png': png } ) ] );
			} );
	}

	function deletePhoto( item ) {
		var button = item.querySelector( '.ecl-saved-photo' );
		var formData = new FormData();
		formData.append( 'action', 'ecl_delete_photo' );
		formData.append( 'nonce', data.photoNonce );
		formData.append( 'id', button.getAttribute( 'data-photo-id' ) );

		return fetch( data.ajaxUrl, { method: 'POST', body: formData, credentials: 'same-origin' } )
			.then( function ( response ) {
				return response.json();
			} )
			.then( function ( result ) {
				if ( ! result.success ) {
					throw new Error( result.data && result.data.message ? result.data.message : 'Billedet kunne ikke slettes.' );
				}
				item.remove();
			} );
	}

	function readSavedPhoto( imageUrl ) {
		fetch( imageUrl, { credentials: 'same-origin' } )
			.then( function ( response ) {
				if ( ! response.ok ) {
					throw new Error( 'Kunne ikke hente det gemte billede.' );
				}
				return response.blob();
			} )
			.then( processPhoto )
			.catch( function () {
				statusEl.textContent = i18n.failed;
				statusEl.style.color = '#b42318';
			} );
	}

	if ( photoDialog ) {
		photoDialog.querySelector( '.ecl-photo-dialog-close' ).addEventListener( 'click', function () {
			photoDialog.close();
		} );
		photoDialog.addEventListener( 'click', function ( event ) {
			if ( event.target === photoDialog ) {
				photoDialog.close();
			}
		} );
		photoDialog.querySelector( '.ecl-photo-dialog-read' ).addEventListener( 'click', function () {
			photoDialog.close();
			readSavedPhoto( photoDialogImage.src );
		} );
	}

	if ( savedPhotos ) {
		savedPhotos.addEventListener( 'click', function ( event ) {
			var deleteButton = event.target.closest( '.ecl-photo-delete' );
			if ( deleteButton ) {
				if ( ! window.confirm( 'Vil du slette dette billede?' ) ) {
					return;
				}
				deleteButton.disabled = true;
				deletePhoto( deleteButton.closest( '.ecl-saved-item' ) ).catch( function ( error ) {
					deleteButton.disabled = false;
					photoSaveStatusEl.textContent = error.message || 'Billedet kunne ikke slettes.';
					photoSaveStatusEl.style.color = '#b42318';
				} );
				return;
			}

			var copyButton = event.target.closest( '.ecl-photo-copy' );
			if ( copyButton ) {
				var copyImage = copyButton.closest( '.ecl-saved-item' ).querySelector( 'img' );
				copyButton.textContent = '…';
				copyImageToClipboard( copyImage.src )
					.then( function () {
						copyButton.textContent = 'Kopieret ✔';
					} )
					.catch( function () {
						copyButton.textContent = 'Højreklik på billedet';
					} )
					.finally( function () {
						setTimeout( function () {
							copyButton.textContent = 'Kopiér';
						}, 2500 );
					} );
				return;
			}

			var button = event.target.closest( '.ecl-saved-photo' );
			if ( ! button ) {
				return;
			}

			var image = button.querySelector( 'img' );
			if ( ! image ) {
				return;
			}

			if ( photoDialog && photoDialogImage && typeof photoDialog.showModal === 'function' ) {
				photoDialogImage.src = image.src;
				photoDialogImage.alt = image.alt;
				photoDialog.showModal();
				return;
			}

			readSavedPhoto( image.src );
		} );
	}

	if ( percentInput && kwhInput ) {
		percentInput.addEventListener( 'input', updatePreview );
		kwhInput.addEventListener( 'input', updatePreview );
	}

	var MONTHS = [ 'Jan', 'Feb', 'Mar', 'Apr', 'Maj', 'Jun', 'Jul', 'Aug', 'Sep', 'Okt', 'Nov', 'Dec' ];

	function seasonOf( month ) {
		if ( month === 11 || month <= 1 ) {
			return 'winter';
		}
		if ( month <= 4 ) {
			return 'spring';
		}
		if ( month <= 7 ) {
			return 'summer';
		}
		return 'autumn';
	}

	var SEASON_COLORS = {
		winter: '#ffffff',
		spring: '#d9f2d0',
		summer: '#fff3b0',
		autumn: '#ffd9b3'
	};

	function parseDate( str ) {
		if ( typeof str !== 'string' || ! /^\d{4}-\d{2}-\d{2}$/.test( str ) ) {
			return NaN;
		}
		var p = str.split( '-' );
		return Date.UTC( parseInt( p[ 0 ], 10 ), parseInt( p[ 1 ], 10 ) - 1, parseInt( p[ 2 ], 10 ) );
	}

	function monthStart( t ) {
		var d = new Date( t );
		return new Date( Date.UTC( d.getUTCFullYear(), d.getUTCMonth(), 1 ) );
	}

	function drawChart() {
		if ( ! canvas || ! canvas.getContext ) {
			return;
		}

		var dpr = window.devicePixelRatio || 1;
		var width = canvas.clientWidth || 600;
		var height = 320;
		canvas.width = width * dpr;
		canvas.height = height * dpr;
		canvas.style.height = height + 'px';

		var ctx = canvas.getContext( '2d' );
		ctx.setTransform( dpr, 0, 0, dpr, 0, 0 );
		ctx.clearRect( 0, 0, width, height );
		ctx.font = '12px sans-serif';

		var m = { l: 48, r: 12, t: 12, b: 56 };
		var plotW = width - m.l - m.r;
		var plotH = height - m.t - m.b;

		var end = parseDate( data.today );
		var endDate = new Date( end );
		var start = Date.UTC( endDate.getUTCFullYear() - 2, endDate.getUTCMonth(), endDate.getUTCDate() );

		function x( t ) {
			return m.l + ( ( t - start ) / ( end - start ) ) * plotW;
		}

		// Season bands, one segment per month.
		var cursor = monthStart( start );
		while ( cursor.getTime() < end ) {
			var segStart = Math.max( cursor.getTime(), start );
			var next = new Date( Date.UTC( cursor.getUTCFullYear(), cursor.getUTCMonth() + 1, 1 ) );
			var segEnd = Math.min( next.getTime(), end );
			ctx.fillStyle = SEASON_COLORS[ seasonOf( cursor.getUTCMonth() ) ];
			ctx.fillRect( x( segStart ), m.t, x( segEnd ) - x( segStart ), plotH );
			cursor = next;
		}

		ctx.strokeStyle = '#999';
		ctx.strokeRect( m.l, m.t, plotW, plotH );

		var points = ( data.points || [] ).map( function ( p ) {
			return { t: parseDate( p.date ), v: p.capacity };
		} );

		// Quarter labels on the x axis.
		ctx.fillStyle = '#333';
		ctx.textAlign = 'center';
		var tick = monthStart( start );
		while ( tick.getTime() <= end ) {
			if ( tick.getTime() >= start && tick.getUTCMonth() % 3 === 0 ) {
				var tx = x( tick.getTime() );
				ctx.strokeStyle = '#bbb';
				ctx.beginPath();
				ctx.moveTo( tx, m.t + plotH );
				ctx.lineTo( tx, m.t + plotH + 4 );
				ctx.stroke();
				ctx.fillText( MONTHS[ tick.getUTCMonth() ] + ' ' + String( tick.getUTCFullYear() ).slice( 2 ), tx, m.t + plotH + 18 );
			}
			tick = new Date( Date.UTC( tick.getUTCFullYear(), tick.getUTCMonth() + 1, 1 ) );
		}

		// Legend.
		var legend = [ 'winter', 'spring', 'summer', 'autumn' ];
		var lx = m.l;
		var ly = height - 18;
		ctx.textAlign = 'left';
		legend.forEach( function ( key ) {
			ctx.fillStyle = SEASON_COLORS[ key ];
			ctx.fillRect( lx, ly - 10, 14, 14 );
			ctx.strokeStyle = '#999';
			ctx.strokeRect( lx, ly - 10, 14, 14 );
			ctx.fillStyle = '#333';
			ctx.fillText( i18n[ key ] || key, lx + 20, ly + 1 );
			lx += 32 + ctx.measureText( i18n[ key ] || key ).width + 12;
		} );

		if ( ! points.length ) {
			ctx.fillStyle = '#555';
			ctx.textAlign = 'center';
			ctx.fillText( i18n.noData, m.l + plotW / 2, m.t + plotH / 2 );
			return;
		}

		var values = points.map( function ( p ) {
			return p.v;
		} );
		var min = Math.min.apply( null, values );
		var max = Math.max.apply( null, values );
		if ( min === max ) {
			min -= 1;
			max += 1;
		}
		var pad = ( max - min ) * 0.1;
		min -= pad;
		max += pad;

		function y( v ) {
			return m.t + plotH - ( ( v - min ) / ( max - min ) ) * plotH;
		}

		// Y axis ticks.
		ctx.textAlign = 'right';
		for ( var i = 0; i <= 4; i++ ) {
			var value = min + ( ( max - min ) * i ) / 4;
			var ty = y( value );
			ctx.strokeStyle = 'rgba(0,0,0,0.12)';
			ctx.beginPath();
			ctx.moveTo( m.l, ty );
			ctx.lineTo( m.l + plotW, ty );
			ctx.stroke();
			ctx.fillStyle = '#333';
			ctx.fillText( value.toFixed( 1 ), m.l - 6, ty + 4 );
		}

		ctx.strokeStyle = '#0d6efd';
		ctx.lineWidth = 2;
		ctx.beginPath();
		points.forEach( function ( p, index ) {
			if ( index === 0 ) {
				ctx.moveTo( x( p.t ), y( p.v ) );
			} else {
				ctx.lineTo( x( p.t ), y( p.v ) );
			}
		} );
		ctx.stroke();
		ctx.lineWidth = 1;

		ctx.fillStyle = '#0d6efd';
		points.forEach( function ( p ) {
			ctx.beginPath();
			ctx.arc( x( p.t ), y( p.v ), 3, 0, Math.PI * 2 );
			ctx.fill();
		} );

		ctx.save();
		ctx.translate( 12, m.t + plotH / 2 );
		ctx.rotate( -Math.PI / 2 );
		ctx.textAlign = 'center';
		ctx.fillStyle = '#333';
		ctx.fillText( i18n.axisLabel || '', 0, 0 );
		ctx.restore();
	}

	drawChart();
	window.addEventListener( 'resize', drawChart );
}() );
