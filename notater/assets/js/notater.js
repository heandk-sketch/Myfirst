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
					dialog.showModal();
					placeDialog( note );
					opening = false;
					animateNote( note, false, function () {} );
				} );
			} );
		}

		board.querySelectorAll( '.notater-note' ).forEach( setupNote );

		const composer = board.querySelector( '.notater-compose' );
		const composeDialog = board.querySelector( '.notater-compose-dialog' );
		const noteList = board.querySelector( '.notater-notes' );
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
			if ( activeNote && ! closing ) {
				placeDialog( activeNote );
			}
		} );
	} );
}() );
