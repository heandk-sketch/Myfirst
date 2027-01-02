( function () {
	'use strict';

	document.querySelectorAll( '.notater-board' ).forEach( function ( board ) {
		const dialog = board.querySelector( '.notater-dialog' );
		if ( ! dialog || typeof dialog.showModal !== 'function' ) {
			return;
		}

		const paper = dialog.querySelector( '.notater-dialog__paper' );
		const front = dialog.querySelector( '.notater-dialog__front' );
		const back = dialog.querySelector( '.notater-dialog__back' );
		const frontTitle = dialog.querySelector( '.notater-dialog__front-title' );
		const frontAuthor = dialog.querySelector( '.notater-dialog__front-author' );
		const title = dialog.querySelector( '.notater-dialog__back-title' );
		const content = dialog.querySelector( '.notater-dialog__content' );
		const author = dialog.querySelector( '.notater-dialog__back-author' );
		const closeButton = dialog.querySelector( '.notater-dialog__close' );
		const reducedMotion = window.matchMedia( '(prefers-reduced-motion: reduce)' );
		let activeNote = null;
		let opening = false;
		let closing = false;
		const deleteSettings = board.querySelector( '.notater-delete-settings' );
		const trash = board.querySelector( '.notater-trash' );
		const trashDialog = board.querySelector( '.notater-trash-dialog' );
		const liveStatus = board.querySelector( '.notater-live-status' );
		const moveAnnouncement = board.querySelector( '.notater-move-announcement' );
		const noteList = board.querySelector( '.notater-notes' );
		const surface = board.querySelector( '.notater-surface' );
		const packButton = board.querySelector( '.notater-pack' );
		if ( packButton ) {
			packButton.addEventListener( 'click', packNotes );
		}
		const positions = new Map();
		const savedPositions = new Map();
		const noteLayers = new Map();
		const savedLayers = new Map();
		const draggingNotes = new Set();
		let lifted = null;
		let keyboardMove = null;
		let savingLayout = false;
		let deletingFromBoard = false;
		let layoutNeedsRefresh = false;
		let blockedMessage = '';

		function showBusy() {
			liveStatus.textContent = blockedMessage || deleteSettings.dataset.moveBusy;
		}

		function translationFor( note ) {
			const position = positions.get( note );
			if ( ! position ) {
				return { x: 0, y: 0 };
			}
			const width = Math.max( 0, noteList.clientWidth - note.offsetWidth );
			return { x: width * position.x / 10000 - note.offsetLeft, y: position.y - note.offsetTop };
		}

		function applyPosition( note ) {
			if ( ! positions.get( note ) ) {
				note.style.translate = '';
				return;
			}
			const offset = translationFor( note );
			note.style.translate = `${ offset.x }px ${ offset.y }px`;
		}

		function refreshPositions() {
			if ( ! noteList ) {
				return;
			}
			let height = 0;
			positions.forEach( function ( position, note ) {
				if ( position ) {
					height = Math.max( height, position.y + note.offsetHeight );
				}
			} );
			noteList.style.minHeight = height ? `max(12rem, ${ height }px)` : '';
			positions.forEach( function ( position, note ) {
				if ( ! draggingNotes.has( note ) ) {
					applyPosition( note );
				}
			} );
		}

		function positionFromPixels( note, x, y ) {
			const width = Math.max( 0, noteList.clientWidth - note.offsetWidth );
			const previous = positions.get( note );
			return {
				x: width ? Math.round( Math.max( 0, Math.min( width, x ) ) / width * 10000 ) : ( previous ? previous.x : 0 ),
				y: Math.round( Math.max( 0, Math.min( 10000, y ) ) ),
			};
		}

		function noteRectangle( note ) {
			const position = positions.get( note );
			const width = Math.max( 0, noteList.clientWidth - note.offsetWidth );
			const rect = note.getBoundingClientRect();
			return {
				left: ( position ? width * position.x / 10000 : note.offsetLeft ) + ( note.offsetWidth - rect.width ) / 2,
				top: ( position ? position.y : note.offsetTop ) + ( note.offsetHeight - rect.height ) / 2,
				width: rect.width,
				height: rect.height,
				area: note.offsetWidth * note.offsetHeight,
				note: note,
			};
		}

		function applyLayers() {
			noteLayers.forEach( function ( layer, note ) {
				note.style.setProperty( '--notater-note-layer', String( layer ) );
			} );
		}

		function promoteNote( note ) {
			let highest = 0;
			noteLayers.forEach( function ( layer ) {
				highest = Math.max( highest, layer );
			} );
			if ( highest >= 2147483646 ) {
				const order = new Map( Array.from( noteList.children, function ( item, index ) {
					return [ item, index ];
				} ) );
				const sorted = Array.from( noteLayers.keys() ).sort( function ( a, b ) {
					return noteLayers.get( a ) - noteLayers.get( b ) || order.get( a ) - order.get( b );
				} );
				sorted.forEach( function ( item, index ) {
					noteLayers.set( item, index + 1 );
				} );
				highest = sorted.length;
			}
			noteLayers.set( note, highest + 1 );
		}

		function separateNotes( priority ) {
			const order = new Map( Array.from( noteList.children, function ( note, index ) {
				return [ note, index ];
			} ) );
			const ordered = Array.from( positions.keys() );
			if ( priority ) {
				ordered.splice( ordered.indexOf( priority ), 1 );
				ordered.unshift( priority );
			}
			const placed = [];
			for ( const note of ordered ) {
				let rect = noteRectangle( note );
				for ( let i = 0; i < placed.length; ) {
					const other = placed[ i ];
					const overlapWidth = Math.max( 0, Math.min( rect.left + rect.width, other.left + other.width ) - Math.max( rect.left, other.left ) );
					const overlapHeight = Math.max( 0, Math.min( rect.top + rect.height, other.top + other.height ) - Math.max( rect.top, other.top ) );
					const layer = noteLayers.get( note );
					const otherLayer = noteLayers.get( other.note );
					const behind = layer < otherLayer || ( layer === otherLayer && order.get( note ) < order.get( other.note ) );
					const allowance = ( behind ? rect.area : other.area ) * 0.1;
					if ( overlapWidth * overlapHeight <= allowance ) {
						i++;
						continue;
					}
					const nextTop = other.top + other.height - allowance / overlapWidth;
					const nextY = Math.ceil( nextTop - ( note.offsetHeight - rect.height ) / 2 + 0.001 );
					if ( nextY > 10000 ) {
						return false;
					}
					const current = positions.get( note );
					const width = Math.max( 0, noteList.clientWidth - note.offsetWidth );
					const x = current ? width * current.x / 10000 : note.offsetLeft;
					positions.set( note, positionFromPixels( note, x, nextY ) );
					rect = noteRectangle( note );
					i = 0;
				}
				placed.push( rect );
			}
			return true;
		}

		function reconcileLayout() {
			if ( ! noteList ) {
				return;
			}
			if ( savingLayout || deletingFromBoard || draggingNotes.size || keyboardMove ) {
				layoutNeedsRefresh = true;
				return;
			}
			positions.forEach( function ( position, note ) {
				positions.set( note, savedPositions.get( note ) );
			} );
			refreshPositions();
			if ( ! separateNotes( null ) ) {
				liveStatus.textContent = deleteSettings.dataset.moveNoSpace;
			}
			refreshPositions();
			layoutNeedsRefresh = false;
		}

		if ( trash && deleteSettings && typeof window.fetch === 'function' && typeof window.FormData === 'function' ) {
			trash.hidden = false;
			if ( trashDialog && typeof trashDialog.showModal === 'function' ) {
				const trashStatus = trashDialog.querySelector( '.notater-trash-dialog__status' );
				const trashList = trashDialog.querySelector( '.notater-trash-dialog__list' );
				const trashClose = trashDialog.querySelector( '.notater-trash-dialog__close' );
				let loadingId = 0;
				let restoring = false;

				trashClose.addEventListener( 'click', function () {
					if ( ! restoring ) {
						trashDialog.close();
					}
				} );
				trashDialog.addEventListener( 'cancel', function ( event ) {
					if ( restoring ) {
						event.preventDefault();
					}
				} );
				trashDialog.addEventListener( 'close', function () {
					loadingId++;
				} );

				async function restoreNote( id, button ) {
					if ( restoring ) {
						return;
					}
					restoring = true;
					button.disabled = true;
					trashStatus.textContent = '';
					const data = new FormData();
					data.set( 'action', 'notater_restore' );
					data.set( 'notater_trash_nonce', trashDialog.dataset.nonce );
					data.set( 'notater_id', String( id ) );
					let result;
					try {
						const response = await window.fetch( deleteSettings.dataset.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: data } );
						result = await response.json();
					} catch ( exception ) {
						trashStatus.textContent = trashDialog.dataset.uncertain;
						restoring = false;
						return;
					}
					if ( result && result.success === true ) {
						window.location.reload();
						return;
					}
					if ( result && result.success === false && result.data && typeof result.data.message === 'string' ) {
						trashStatus.textContent = result.data.message;
						button.disabled = false;
					} else {
						trashStatus.textContent = trashDialog.dataset.uncertain;
					}
					restoring = false;
				}

				async function openTrash() {
					const requestId = ++loadingId;
					trashList.replaceChildren();
					trashStatus.textContent = trashDialog.dataset.loading;
					trashDialog.showModal();
					const data = new FormData();
					data.set( 'action', 'notater_trash' );
					data.set( 'notater_trash_nonce', trashDialog.dataset.nonce );
					let result;
					try {
						const response = await window.fetch( deleteSettings.dataset.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: data } );
						result = await response.json();
					} catch ( exception ) {
						if ( requestId === loadingId ) {
							trashStatus.textContent = trashDialog.dataset.readError;
						}
						return;
					}
					if ( requestId !== loadingId ) {
						return;
					}
					if ( ! result || result.success !== true || ! result.data || ! Array.isArray( result.data.notes ) ) {
						trashStatus.textContent = result && result.data && typeof result.data.message === 'string' ? result.data.message : trashDialog.dataset.readError;
						return;
					}
					const notes = result.data.notes;
					if ( ! notes.every( function ( note ) {
						return note && Number.isSafeInteger( note.id ) && note.id > 0 && typeof note.title === 'string' && typeof note.can_restore === 'boolean';
					} ) ) {
						trashStatus.textContent = trashDialog.dataset.readError;
						return;
					}
					trashStatus.textContent = notes.length ? '' : trashDialog.dataset.empty;
					notes.forEach( function ( note ) {
						const item = document.createElement( 'li' );
						const title = document.createElement( 'span' );
						title.textContent = note.title;
						item.appendChild( title );
						if ( note.can_restore ) {
							const button = document.createElement( 'button' );
							button.type = 'button';
							button.textContent = trashDialog.dataset.restore;
							button.setAttribute( 'aria-label', `${ trashDialog.dataset.restore }: ${ note.title }` );
							button.addEventListener( 'click', function () {
								restoreNote( note.id, button );
							} );
							item.appendChild( button );
						} else {
							const locked = document.createElement( 'small' );
							locked.textContent = trashDialog.dataset.locked;
							item.appendChild( locked );
						}
						trashList.appendChild( item );
					} );
				}

				trash.addEventListener( 'click', function () {
					if ( savingLayout || deletingFromBoard ) {
						showBusy();
						return;
					}
					if ( ! lifted ) {
						openTrash();
					}
				} );
			}
			trash.addEventListener( 'click', function () {
				if ( savingLayout || deletingFromBoard ) {
					return;
				}
				if ( lifted ) {
					const selected = lifted;
					lifted = null;
					selected.note.classList.remove( 'notater-note--lifted' );
					selected.remove();
				}
			} );
			board.addEventListener( 'keydown', function ( event ) {
				if ( event.key === 'Escape' && lifted ) {
					lifted.note.classList.remove( 'notater-note--lifted' );
					lifted.handle.focus();
					lifted = null;
					liveStatus.textContent = deleteSettings.dataset.cancelled;
					event.preventDefault();
				}
			} );
		}

		// Saves all positions; an unconfirmed or conflicting save keeps the board locked until reload.
		async function persistLayout( before, beforeLayers, finished ) {
			applyLayers();
			refreshPositions();
			liveStatus.textContent = '';
			moveAnnouncement.textContent = '';
			const data = new FormData();
			data.set( 'action', 'notater_move' );
			data.set( 'notater_move_nonce', deleteSettings.dataset.moveNonce );
			data.set( 'notater_positions', JSON.stringify( Array.from( positions, function ( entry ) {
				const item = entry[ 0 ];
				const current = entry[ 1 ];
				const saved = savedPositions.get( item );
				return { id: item.dataset.notaterId, old_x: saved ? saved.x : null, old_y: saved ? saved.y : null, x: current ? current.x : null, y: current ? current.y : null, old_layer: savedLayers.get( item ), layer: noteLayers.get( item ) };
			} ) ) );
			function finishSaving() {
				savingLayout = false;
				finished();
				if ( layoutNeedsRefresh ) {
					reconcileLayout();
				}
			}
			let result;
			try {
				const response = await window.fetch( deleteSettings.dataset.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: data } );
				result = await response.json();
			} catch ( exception ) {
				blockedMessage = deleteSettings.dataset.moveUncertain;
				liveStatus.textContent = blockedMessage;
				return;
			}
			if ( ! result || result.success !== true ) {
				if ( result && result.success === false && result.data && typeof result.data.message === 'string' ) {
					if ( result.data.code !== 'notater_move_uncertain' ) {
						before.forEach( function ( value, item ) {
							positions.set( item, value );
						} );
						beforeLayers.forEach( function ( value, item ) {
							noteLayers.set( item, value );
						} );
						applyLayers();
						refreshPositions();
					}
					liveStatus.textContent = result.data.message;
					if ( result.data.code !== 'notater_move_uncertain' && result.data.code !== 'notater_move_conflict' ) {
						finishSaving();
					} else {
						blockedMessage = result.data.message;
					}
				} else {
					blockedMessage = deleteSettings.dataset.moveUncertain;
					liveStatus.textContent = blockedMessage;
				}
				return;
			}
			positions.forEach( function ( value, item ) {
				savedPositions.set( item, value );
				savedLayers.set( item, noteLayers.get( item ) );
			} );
			moveAnnouncement.textContent = deleteSettings.dataset.moveAnnouncement;
			finishSaving();
		}

		// Moves notes to the highest, then leftmost spot with at most 10% overlap.
		async function packNotes() {
			if ( savingLayout || deletingFromBoard || draggingNotes.size ) {
				showBusy();
				return;
			}
			if ( keyboardMove ) {
				keyboardMove.cancel();
			}
			const before = new Map( positions );
			const beforeLayers = new Map( noteLayers );
			const ordered = Array.from( positions.keys(), noteRectangle ).sort( function ( a, b ) {
				return a.top - b.top || a.left - b.left;
			} );
			const hasEventStart = function ( note ) {
				return note.dataset.eventStart !== undefined && /^-?\d+$/.test( note.dataset.eventStart );
			};
			const dated = ordered.filter( function ( item ) {
				return hasEventStart( item.note );
			} ).sort( function ( a, b ) {
				return Number( a.note.dataset.eventStart ) - Number( b.note.dataset.eventStart );
			} );
			let dateIndex = 0;
			for ( let i = 0; i < ordered.length; i++ ) {
				if ( hasEventStart( ordered[ i ].note ) ) {
					ordered[ i ] = dated[ dateIndex++ ];
				}
			}
			const placed = [];
			let lastDatedSpot = null;
			for ( const item of ordered ) {
				const note = item.note;
				const isDated = hasEventStart( note );
				const width = Math.max( 0, noteList.clientWidth - note.offsetWidth );
				// Account for rounding of offset dimensions and browser translations.
				const leftOffset = ( note.offsetWidth - item.width ) / 2 - 1;
				const topOffset = ( note.offsetHeight - item.height ) / 2 - 1;
				const rectWidth = item.width + 2;
				const rectHeight = item.height + 2;
				const columns = [ 0 ].concat( placed.map( function ( other ) {
					const allowance = Math.min( item.area, other.area ) * 0.1;
					const overlap = allowance / Math.min( rectHeight, other.height );
					const left = Math.max( 0, other.left + other.width - overlap - leftOffset );
					return width ? Math.ceil( left / width * 10000 ) * width / 10000 : left;
				} ) ).filter( function ( x ) {
					return x === 0 || x <= width;
				} ).sort( function ( a, b ) {
					return a - b;
				} );
				const rows = [ 0 ].concat( placed.map( function ( other ) {
					const allowance = Math.min( item.area, other.area ) * 0.1;
					const overlap = allowance / Math.min( rectWidth, other.width );
					return Math.max( 0, Math.ceil( other.top + other.height - overlap - topOffset ) );
				} ) ).sort( function ( a, b ) {
					return a - b;
				} );
				let spot = null;
				for ( const y of rows ) {
					const x = columns.find( function ( left ) {
						if ( isDated && lastDatedSpot && ( y < lastDatedSpot.y || ( y === lastDatedSpot.y && left < lastDatedSpot.x ) ) ) {
							return false;
						}
						return placed.every( function ( other ) {
							const actualX = width * positionFromPixels( note, left, y ).x / 10000 + leftOffset;
							const actualY = y + topOffset;
							const overlapWidth = Math.max( 0, Math.min( actualX + rectWidth, other.left + other.width ) - Math.max( actualX, other.left ) );
							const overlapHeight = Math.max( 0, Math.min( actualY + rectHeight, other.top + other.height ) - Math.max( actualY, other.top ) );
							return overlapWidth * overlapHeight <= Math.min( item.area, other.area ) * 0.1;
						} );
					} );
					if ( x !== undefined ) {
						spot = { x: x, y: y };
						break;
					}
				}
				if ( ! spot || spot.y > 10000 ) {
					before.forEach( function ( value, other ) {
						positions.set( other, value );
					} );
					refreshPositions();
					liveStatus.textContent = deleteSettings.dataset.moveNoSpace;
					return;
				}
				const position = positionFromPixels( note, spot.x, spot.y );
				placed.push( { left: width * position.x / 10000 + leftOffset, top: spot.y + topOffset, width: rectWidth, height: rectHeight, area: item.area } );
				if ( isDated ) {
					lastDatedSpot = spot;
				}
				positions.set( note, position );
			}
			savingLayout = true;
			packButton.disabled = true;
			await persistLayout( before, beforeLayers, function () {
				packButton.disabled = false;
			} );
		}

		function setupMovement( note ) {
			const form = note.querySelector( '.notater-note__delete' );
			const handle = note.querySelector( '.notater-note__drag' );
			const moveButton = note.querySelector( '.notater-note__move' );
			if ( ! trash || trash.hidden || ! noteList || ! surface || ! moveButton ) {
				return;
			}
			let deleting = false;
			let savingPosition = false;
			let pointer = null;
			let moved = false;
			let suppressClick = false;
			let scrollFrame = 0;
			if ( handle ) {
				handle.hidden = false;
			}
			moveButton.hidden = false;
			note.classList.add( 'notater-note--movable' );
			const x = Number( note.dataset.positionX );
			const y = Number( note.dataset.positionY );
			const initial = note.dataset.positionX !== undefined && note.dataset.positionY !== undefined && Number.isInteger( x ) && x >= 0 && x <= 10000 && Number.isInteger( y ) && y >= 0 && y <= 10000 ? { x: x, y: y } : null;
			const layer = Number( note.dataset.layer || 0 );
			positions.set( note, initial );
			if ( packButton ) {
				packButton.hidden = false;
			}
			savedPositions.set( note, initial );
			noteLayers.set( note, layer );
			savedLayers.set( note, layer );
			applyLayers();

			async function savePosition( position, previous, focusAfter = false ) {
				if ( savingLayout || deletingFromBoard ) {
					positions.set( note, previous );
					refreshPositions();
					showBusy();
					return;
				}
				const before = new Map( positions );
				const beforeLayers = new Map( noteLayers );
				before.set( note, previous );
				positions.set( note, position );
				promoteNote( note );
				if ( ! separateNotes( note ) ) {
					before.forEach( function ( value, item ) {
						positions.set( item, value );
					} );
					beforeLayers.forEach( function ( value, item ) {
						noteLayers.set( item, value );
					} );
					if ( layoutNeedsRefresh ) {
						reconcileLayout();
					} else {
						refreshPositions();
					}
					liveStatus.textContent = deleteSettings.dataset.moveNoSpace;
					return;
				}
				savingPosition = true;
				savingLayout = true;
				moveButton.disabled = true;
				if ( handle ) {
					handle.disabled = true;
				}
				await persistLayout( before, beforeLayers, function () {
					savingPosition = false;
					moveButton.disabled = false;
					if ( handle ) {
						handle.disabled = false;
					}
					if ( focusAfter ) {
						moveButton.focus();
					}
				} );
			}

			async function removeNote() {
				if ( deleting || savingPosition || savingLayout || deletingFromBoard || ! form || ! handle ) {
					return;
				}
				deleting = true;
				deletingFromBoard = true;
				handle.disabled = true;
				note.classList.add( 'notater-note--deleting' );
				liveStatus.textContent = '';
				const data = new FormData( form );
				data.set( 'action', 'notater_delete' );
				let result;
				try {
					const response = await window.fetch( deleteSettings.dataset.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: data } );
					result = await response.json();
				} catch ( exception ) {
					applyPosition( note );
					note.classList.remove( 'notater-note--deleting' );
					blockedMessage = deleteSettings.dataset.uncertain;
					liveStatus.textContent = blockedMessage;
					return;
				}
				if ( ! result || result.success !== true ) {
					applyPosition( note );
					note.classList.remove( 'notater-note--deleting' );
					liveStatus.textContent = result && result.data && typeof result.data.message === 'string' ? result.data.message : deleteSettings.dataset.uncertain;
					if ( result && result.success === false && result.data && typeof result.data.message === 'string' ) {
						deleting = false;
						deletingFromBoard = false;
						handle.disabled = false;
						if ( layoutNeedsRefresh ) {
							reconcileLayout();
						}
					} else {
						blockedMessage = deleteSettings.dataset.uncertain;
					}
					return;
				}
				const list = note.parentElement;
				if ( ! reducedMotion.matches && typeof note.animate === 'function' ) {
					const from = note.getBoundingClientRect();
					const target = trash.querySelector( 'span' ).getBoundingClientRect();
					const x = target.left + target.width / 2 - ( from.left + from.width / 2 );
					const y = target.top + target.height / 2 - ( from.top + from.height / 2 );
					const initialTransform = window.getComputedStyle( note ).transform;
					const crumple = note.animate(
						[
							{ transform: `translate(0px, 0px) ${ initialTransform === 'none' ? 'rotate(0deg)' : initialTransform }`, clipPath: 'polygon(0 0, 100% 0, 100% 100%, 0 100%)', filter: 'brightness(1)', opacity: 1 },
							{ transform: `translate(${ x * 0.55 }px, ${ y * 0.55 }px) rotate(-8deg) scale(0.7, 0.85)`, clipPath: 'polygon(10% 5%, 94% 12%, 89% 93%, 6% 87%)', filter: 'brightness(.85)', opacity: 1, offset: 0.45 },
							{ transform: `translate(${ x }px, ${ y }px) rotate(12deg) scale(0.12)`, clipPath: 'polygon(20% 5%, 95% 22%, 78% 96%, 5% 75%)', filter: 'brightness(.7)', opacity: 0 },
						],
						{ duration: 500, easing: 'ease-in', fill: 'forwards' }
					);
					await crumple.finished.catch( function () {} );
				}
				note.remove();
				positions.delete( note );
				savedPositions.delete( note );
				noteLayers.delete( note );
				savedLayers.delete( note );
				deletingFromBoard = false;
				reconcileLayout();
				if ( ! list.querySelector( '.notater-note' ) ) {
					const empty = document.createElement( 'p' );
					empty.className = 'notater-empty';
					empty.textContent = deleteSettings.dataset.empty;
					list.before( empty );
				}
				liveStatus.textContent = deleteSettings.dataset.deleted;
				trash.focus();
			}

			function resetDrag( keepPosition = false ) {
				window.cancelAnimationFrame( scrollFrame );
				scrollFrame = 0;
				draggingNotes.delete( note );
				if ( ! keepPosition ) {
					applyPosition( note );
				}
				note.classList.remove( 'notater-note--dragging' );
				trash.classList.remove( 'notater-trash--target' );
				pointer = null;
				if ( ! keepPosition && layoutNeedsRefresh ) {
					reconcileLayout();
				}
			}

			function updateDrag() {
				const x = pointer.lastX - pointer.x + window.scrollX - pointer.scrollX;
				const y = pointer.lastY - pointer.y + window.scrollY - pointer.scrollY;
				note.style.translate = `${ pointer.baseX + x }px ${ pointer.baseY + y }px`;
				const rect = trash.getBoundingClientRect();
				trash.classList.toggle( 'notater-trash--target', pointer.lastX >= rect.left && pointer.lastX <= rect.right && pointer.lastY >= rect.top && pointer.lastY <= rect.bottom );
			}

			function scrollWhileDragging() {
				if ( ! pointer || ! moved ) {
					scrollFrame = 0;
					return;
				}
				const margin = 70;
				const delta = pointer.lastY > window.innerHeight - margin ? 12 : pointer.lastY < margin ? -12 : 0;
				if ( delta ) {
					window.scrollBy( 0, delta );
					updateDrag();
				}
				scrollFrame = window.requestAnimationFrame( scrollWhileDragging );
			}

			note.addEventListener( 'pointerdown', function ( event ) {
				if ( deleting || savingPosition || savingLayout || deletingFromBoard || ! event.isPrimary || ( event.pointerType === 'mouse' && event.button !== 0 ) ) {
					return;
				}
				if ( keyboardMove ) {
					keyboardMove.cancel();
				}
				if ( lifted ) {
					lifted.note.classList.remove( 'notater-note--lifted' );
					lifted = null;
				}
				const base = translationFor( note );
				pointer = { id: event.pointerId, x: event.clientX, y: event.clientY, lastX: event.clientX, lastY: event.clientY, scrollX: window.scrollX, scrollY: window.scrollY, baseX: base.x, baseY: base.y };
				moved = false;
				suppressClick = false;
				event.target.setPointerCapture( event.pointerId );
			} );
			note.addEventListener( 'pointermove', function ( event ) {
				if ( ! pointer || event.pointerId !== pointer.id ) {
					return;
				}
				const x = event.clientX - pointer.x;
				const y = event.clientY - pointer.y;
				pointer.lastX = event.clientX;
				pointer.lastY = event.clientY;
				if ( ! moved && Math.hypot( x, y ) < 8 ) {
					return;
				}
				moved = true;
				draggingNotes.add( note );
				note.classList.add( 'notater-note--dragging' );
				updateDrag();
				if ( ! scrollFrame ) {
					scrollFrame = window.requestAnimationFrame( scrollWhileDragging );
				}
			} );
			note.addEventListener( 'pointerup', function ( event ) {
				if ( ! pointer || event.pointerId !== pointer.id ) {
					return;
				}
				const dropped = moved && trash.classList.contains( 'notater-trash--target' );
				const bounds = surface.getBoundingClientRect();
				const onBoard = moved && pointer.lastX >= bounds.left && pointer.lastX <= bounds.right && pointer.lastY >= bounds.top && pointer.lastY <= bounds.bottom;
				const previous = positions.get( note );
				const position = positionFromPixels( note, note.offsetLeft + pointer.baseX + pointer.lastX - pointer.x + window.scrollX - pointer.scrollX, note.offsetTop + pointer.baseY + pointer.lastY - pointer.y + window.scrollY - pointer.scrollY );
				suppressClick = moved;
				resetDrag( dropped || onBoard );
				if ( dropped ) {
					if ( form && handle ) {
						removeNote();
					} else {
						applyPosition( note );
						liveStatus.textContent = note.dataset.notaterLive ? deleteSettings.dataset.deleteLive : deleteSettings.dataset.deleteLocked;
						if ( layoutNeedsRefresh ) {
							reconcileLayout();
						}
					}
				} else if ( onBoard ) {
					savePosition( position, previous );
				}
			} );
			note.addEventListener( 'pointercancel', function () {
				resetDrag();
			} );
			note.addEventListener( 'lostpointercapture', function () {
				if ( pointer ) {
					resetDrag();
				}
			} );
			note.addEventListener( 'click', function ( event ) {
				if ( suppressClick ) {
					suppressClick = false;
					event.preventDefault();
					event.stopImmediatePropagation();
				}
			}, true );
			if ( handle ) {
				handle.addEventListener( 'click', function () {
					if ( savingLayout || deletingFromBoard ) {
						showBusy();
						return;
					}
					if ( keyboardMove ) {
						keyboardMove.cancel();
					}
					if ( lifted ) {
						lifted.note.classList.remove( 'notater-note--lifted' );
					}
					lifted = { note: note, handle: handle, remove: removeNote };
					note.classList.add( 'notater-note--lifted' );
					liveStatus.textContent = deleteSettings.dataset.lifted;
					trash.focus();
				} );
			}
			moveButton.addEventListener( 'click', function () {
				if ( deleting || savingPosition || savingLayout || deletingFromBoard ) {
					return;
				}
				if ( keyboardMove && keyboardMove.note === note ) {
					if ( ! keyboardMove.changed ) {
						keyboardMove.cancel();
						return;
					}
					const previous = keyboardMove.previous;
					keyboardMove = null;
					moveButton.setAttribute( 'aria-pressed', 'false' );
					note.classList.remove( 'notater-note--lifted' );
					savePosition( positions.get( note ), previous, true );
					return;
				}
				if ( keyboardMove ) {
					keyboardMove.cancel();
				}
				if ( lifted ) {
					lifted.note.classList.remove( 'notater-note--lifted' );
					lifted = null;
				}
				const previous = positions.get( note );
				const offset = translationFor( note );
				keyboardMove = {
					note: note,
					previous: previous,
					x: note.offsetLeft + offset.x,
					y: note.offsetTop + offset.y,
					cancel: function () {
						positions.set( note, previous );
						moveButton.setAttribute( 'aria-pressed', 'false' );
						note.classList.remove( 'notater-note--lifted' );
						keyboardMove = null;
						liveStatus.textContent = deleteSettings.dataset.cancelled;
						if ( layoutNeedsRefresh ) {
							reconcileLayout();
						} else {
							refreshPositions();
						}
					},
				};
				moveButton.setAttribute( 'aria-pressed', 'true' );
				note.classList.add( 'notater-note--lifted' );
				liveStatus.textContent = deleteSettings.dataset.moveReady;
			} );
			moveButton.addEventListener( 'keydown', function ( event ) {
				if ( ! keyboardMove || keyboardMove.note !== note ) {
					return;
				}
				if ( event.key === 'Escape' ) {
					keyboardMove.cancel();
					event.preventDefault();
					return;
				}
				const steps = { ArrowLeft: [ -16, 0 ], ArrowRight: [ 16, 0 ], ArrowUp: [ 0, -16 ], ArrowDown: [ 0, 16 ] };
				if ( ! steps[ event.key ] ) {
					return;
				}
				event.preventDefault();
				keyboardMove.x = Math.max( 0, Math.min( Math.max( 0, noteList.clientWidth - note.offsetWidth ), keyboardMove.x + steps[ event.key ][ 0 ] ) );
				keyboardMove.y = Math.max( 0, Math.min( 10000, keyboardMove.y + steps[ event.key ][ 1 ] ) );
				keyboardMove.changed = true;
				positions.set( note, positionFromPixels( note, keyboardMove.x, keyboardMove.y ) );
				refreshPositions();
			} );
			moveButton.addEventListener( 'blur', function () {
				if ( keyboardMove && keyboardMove.note === note ) {
					keyboardMove.cancel();
				}
			} );
		}

		function animateMagnet( note, removing, finished ) {
			const magnet = note.querySelector( '.notater-magnet' );
			if ( reducedMotion.matches || typeof magnet.animate !== 'function' ) {
				magnet.style.visibility = removing ? 'hidden' : '';
				finished();
				return;
			}

			magnet.style.visibility = '';
			const attached = { transform: 'translate(0, 0) scale(1)', opacity: 1 };
			const removed = { transform: 'translate(28px, -38px) scale(1.3)', opacity: 0 };
			const animation = magnet.animate( removing ? [ attached, removed ] : [ removed, attached ], {
				duration: 300,
				easing: removing ? 'ease-in' : 'ease-out',
				fill: 'forwards',
			} );
			function complete() {
				magnet.style.visibility = removing ? 'hidden' : '';
				animation.cancel();
				finished();
			}
			animation.finished.then( complete, complete );
		}

		function visibleNoteRect( note ) {
			const rect = note.getBoundingClientRect();
			const left = Math.max( 0, Math.min( window.innerWidth, rect.left ) );
			const top = Math.max( 0, Math.min( window.innerHeight, rect.top ) );
			const right = Math.max( left, Math.min( window.innerWidth, rect.right ) );
			const bottom = Math.max( top, Math.min( window.innerHeight, rect.bottom ) );
			return { left: left, top: top, width: right - left, height: bottom - top };
		}

		function placeDialog( note ) {
			const noteRect = visibleNoteRect( note );
			const width = dialog.offsetWidth;
			const height = dialog.offsetHeight;
			const left = Math.max( 16, Math.min( window.innerWidth - width - 16, noteRect.left + noteRect.width / 2 - width / 2 ) );
			const top = Math.max( 16, Math.min( window.innerHeight - height - 16, noteRect.top + noteRect.height / 2 - height / 2 ) );
			dialog.style.left = `${ left }px`;
			dialog.style.top = `${ top }px`;
		}

		function animateNote( note, reverse, finished ) {
			if ( reducedMotion.matches || typeof dialog.animate !== 'function' || typeof paper.animate !== 'function' ) {
				finished();
				return;
			}

			const from = visibleNoteRect( note );
			const to = dialog.getBoundingClientRect();
			const x = from.left + from.width / 2 - ( to.left + to.width / 2 );
			const y = from.top + from.height / 2 - ( to.top + to.height / 2 );
			const start = { transform: `translate(${ x }px, ${ y }px) scale(${ Math.min( 1, from.width / to.width ) }, ${ Math.min( 1, from.height / to.height ) })` };
			const end = { transform: 'translate(0, 0) scale(1, 1)' };
			const options = {
				duration: reverse ? 260 : 450,
				easing: reverse ? 'ease-in' : 'cubic-bezier(.18,.8,.25,1)',
			};
			const movement = dialog.animate( reverse ? [ end, start ] : [ start, end ], options );
			const turn = paper.animate(
				reverse ? [ { transform: 'rotateY(180deg)' }, { transform: 'rotateY(0deg)' } ] : [ { transform: 'rotateY(0deg)' }, { transform: 'rotateY(180deg)' } ],
				options
			);
			Promise.allSettled( [ movement.finished, turn.finished ] ).then( finished );
		}

		function closeNote() {
			if ( closing || ! activeNote ) {
				return;
			}
			closing = true;
			if ( typeof dialog.getAnimations === 'function' ) {
				dialog.getAnimations().forEach( function ( animation ) {
					animation.cancel();
				} );
			}
			if ( typeof paper.getAnimations === 'function' ) {
				paper.getAnimations().forEach( function ( animation ) {
					animation.cancel();
				} );
			}
			animateNote( activeNote, true, function () {
				const note = activeNote;
				dialog.close();
				activeNote = null;
				animateMagnet( note, false, function () {
					closing = false;
				} );
			} );
		}

		function setupNote( note ) {
			setupMovement( note );
			const button = note.querySelector( '.notater-note__open' );
			if ( ! button ) {
				return;
			}
			note.querySelector( '.notater-note__details' ).hidden = true;
			button.hidden = false;
			button.addEventListener( 'click', function () {
				if ( opening || closing || activeNote ) {
					return;
				}
				opening = true;
				animateMagnet( note, true, function () {
					const noteAuthor = note.querySelector( '.notater-note__author' );
					activeNote = note;
					title.textContent = note.querySelector( '.notater-note__title' ).textContent;
					content.textContent = note.querySelector( '.notater-note__content' ).textContent;
					author.textContent = noteAuthor ? noteAuthor.textContent : '';
					frontTitle.textContent = title.textContent;
					frontAuthor.textContent = author.textContent;
					front.style.backgroundColor = window.getComputedStyle( note ).backgroundColor;
					back.style.backgroundColor = front.style.backgroundColor;
					const foreground = note.dataset.notaterForeground || '';
					dialog.style.setProperty( '--notater-dialog-foreground', foreground );
					back.style.backgroundImage = foreground ? 'none' : '';
					dialog.showModal();
					placeDialog( note );
					opening = false;
					animateNote( note, false, function () {} );
				} );
			} );
		}

		board.querySelectorAll( '.notater-note' ).forEach( setupNote );
		reconcileLayout();

		const composer = board.querySelector( '.notater-compose' );
		const composeDialog = board.querySelector( '.notater-compose-dialog' );
		if ( composer && composeDialog && typeof composeDialog.showModal === 'function' ) {
			const summary = composer.querySelector( 'summary' );
			const form = composer.querySelector( '.notater-compose__form' );
			const closeComposer = composeDialog.querySelector( '.notater-compose-dialog__close' );
			const error = form.querySelector( '.notater-compose__error' );
			const submit = form.querySelector( '[type="submit"]' );
			const status = board.querySelector( '.notater-live-status' );
			const submitLabel = submit.textContent;
			let saving = false;
			let uncertain = false;

			composeDialog.appendChild( form );
			summary.addEventListener( 'click', function ( event ) {
				event.preventDefault();
				composeDialog.showModal();
			} );
			if ( composer.open ) {
				composer.open = false;
				composeDialog.showModal();
			}
			closeComposer.addEventListener( 'click', function () {
				if ( ! saving ) {
					composeDialog.close();
				}
			} );
			composeDialog.addEventListener( 'cancel', function ( event ) {
				if ( saving ) {
					event.preventDefault();
				}
			} );

			if ( noteList && typeof window.fetch === 'function' && typeof window.FormData === 'function' ) {
				form.addEventListener( 'submit', async function ( event ) {
					event.preventDefault();
					if ( savingLayout || deletingFromBoard ) {
						error.textContent = blockedMessage || deleteSettings.dataset.moveBusy;
						error.hidden = false;
						return;
					}
					if ( saving || uncertain ) {
						return;
					}
					saving = true;
					submit.disabled = true;
					submit.textContent = composeDialog.dataset.saving;
					closeComposer.disabled = true;
					error.hidden = true;
					status.textContent = '';
					const data = new FormData( form );
					data.set( 'action', 'notater_create' );
					let result;
					try {
						const response = await window.fetch( composeDialog.dataset.ajaxUrl, {
							method: 'POST',
							credentials: 'same-origin',
							body: data,
						} );
						result = await response.json();
					} catch ( exception ) {
						uncertain = true;
						error.textContent = composeDialog.dataset.uncertain;
						error.hidden = false;
						saving = false;
						closeComposer.disabled = false;
						submit.textContent = submitLabel;
						return;
					}

					if ( result && result.success === false && result.data && typeof result.data.message === 'string' ) {
						error.textContent = result.data.message;
						error.hidden = false;
						saving = false;
						submit.disabled = false;
						submit.textContent = submitLabel;
						closeComposer.disabled = false;
						return;
					}

					const template = document.createElement( 'template' );
					if ( ! result || result.success !== true || ! result.data || typeof result.data.html !== 'string' ) {
						uncertain = true;
					} else {
						template.innerHTML = result.data.html.trim();
						uncertain = template.content.children.length !== 1 || ! template.content.firstElementChild.matches( '.notater-note' );
					}
					if ( uncertain ) {
						error.textContent = composeDialog.dataset.uncertain;
						error.hidden = false;
						saving = false;
						closeComposer.disabled = false;
						submit.textContent = submitLabel;
						return;
					}

					const note = template.content.firstElementChild;
					note.style.visibility = 'hidden';
					noteList.prepend( note );
					setupNote( note );
					reconcileLayout();
					const empty = board.querySelector( '.notater-empty' );
					if ( empty ) {
						empty.remove();
					}
					note.scrollIntoView( { block: 'nearest', inline: 'nearest' } );

					function finishCreation() {
						note.style.visibility = '';
						composeDialog.close();
						form.reset();
						form.querySelector( '[name="notater_title"]' ).value = '';
						form.querySelector( '[name="notater_content"]' ).value = '';
						form.querySelector( '[name="notater_locked"]' ).checked = false;
						const previousMessage = board.querySelector( '.notater-message' );
						if ( previousMessage ) {
							previousMessage.remove();
						}
						status.textContent = composeDialog.dataset.saved;
						saving = false;
						submit.disabled = false;
						submit.textContent = submitLabel;
						closeComposer.disabled = false;
					}

					if ( reducedMotion.matches || typeof composeDialog.animate !== 'function' ) {
						finishCreation();
						return;
					}

					const from = composeDialog.getBoundingClientRect();
					const to = note.getBoundingClientRect();
					const x = to.left + to.width / 2 - ( from.left + from.width / 2 );
					const y = to.top + to.height / 2 - ( from.top + from.height / 2 );
					const animation = composeDialog.animate(
						[
							{ transform: 'translate(0, 0) scale(1)', opacity: 1 },
							{ transform: 'translate(0, 50px) scale(0.9)', opacity: 0.85, offset: 0.3 },
							{ transform: `translate(${ x }px, ${ y }px) scale(${ to.width / from.width }, ${ to.height / from.height })`, opacity: 0.3 },
						],
						{ duration: 550, easing: 'cubic-bezier(.5,0,.7,1)' }
					);
					animation.finished.then( finishCreation, finishCreation );
				} );
			}
		}
		closeButton.addEventListener( 'click', closeNote );
		dialog.addEventListener( 'cancel', function ( event ) {
			event.preventDefault();
			closeNote();
		} );
		window.addEventListener( 'resize', function () {
			reconcileLayout();
			if ( activeNote && ! closing ) {
				placeDialog( activeNote );
			}
		} );
	} );
}() );
