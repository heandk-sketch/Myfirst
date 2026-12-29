( function () {
	'use strict';

	function scrollToToday() {
		if ( window.location.hash ) {
			return;
		}
		const calendar = document.querySelector( '[data-cm-scroll-today]' );
		const today = calendar && calendar.querySelector( '.cm-calendar__day--today' );
		if ( today ) {
			const target = Math.max( 0, today.getBoundingClientRect().top + window.scrollY - 12 );
			const extraSpace = target - ( document.documentElement.scrollHeight - window.innerHeight );
			if ( extraSpace > 0 ) {
				calendar.style.paddingBottom = ( parseFloat( window.getComputedStyle( calendar ).paddingBottom ) + extraSpace ) + 'px';
			}
			window.scrollTo( 0, target );
		}
	}

	function initializeSpanningEvents( list, hiddenEvents ) {
		const days = Array.from( list.querySelectorAll( '.cm-calendar__day' ) ).map( function ( day ) {
			const events = day.querySelector( '.cm-calendar__events' );
			return { day: day, list: events, events: events ? Array.from( events.children ) : [] };
		} );
		const groups = new Map();
		days.forEach( function ( day ) {
			day.events.forEach( function ( event ) {
				const key = event.dataset.cmContinuation;
				if ( key !== undefined ) {
					if ( ! groups.has( key ) ) {
						groups.set( key, [] );
					}
					groups.get( key ).push( event );
				}
			} );
		} );
		const spanning = new Map( Array.from( groups ).filter( function ( group ) { return group[1].length > 1; } ) );
		if ( ! spanning.size ) {
			return;
		}

		const active = new Map();
		const cards = new Map();
		let lanes = 1;
		let sample;
		days.forEach( function ( day ) {
			const present = new Set( day.events.map( function ( event ) { return event.dataset.cmContinuation; } ).filter( function ( key ) { return spanning.has( key ); } ) );
			Array.from( active.keys() ).forEach( function ( key ) {
				if ( ! present.has( key ) ) {
					active.delete( key );
				}
			} );
			if ( ! present.size ) {
				return;
			}
			sample = sample || day.list;
			day.list.classList.add( 'cm-calendar__events--spanning' );
			const used = new Set( active.values() );
			day.events.forEach( function ( event ) {
				const key = event.dataset.cmContinuation;
				let lane = spanning.has( key ) ? active.get( key ) : undefined;
				if ( lane === undefined ) {
					lane = 0;
					while ( used.has( lane ) ) {
						lane++;
					}
					used.add( lane );
					if ( spanning.has( key ) ) {
						active.set( key, lane );
					}
				}
				lanes = Math.max( lanes, lane + 1 );
				event.style.gridColumn = String( lane + 1 );
				event.style.gridRow = '1';
				if ( ! spanning.has( key ) ) {
					return;
				}
				const placeholder = document.createElement( 'li' );
				placeholder.className = 'cm-calendar__span-placeholder';
				placeholder.setAttribute( 'aria-hidden', 'true' );
				placeholder.style.gridColumn = String( lane + 1 );
				placeholder.style.gridRow = '1';
				day.list.appendChild( placeholder );
				if ( ! cards.has( key ) ) {
					event.classList.add( 'cm-calendar__event--spanning' );
					event.style.gridColumn = '';
					event.style.gridRow = '';
					cards.set( key, { event: event, list: day.list, first: placeholder, last: day.day } );
				} else {
					const card = cards.get( key );
					card.last = day.day;
					hiddenEvents.set( event.querySelector( '.cm-calendar__event-details' ), card.event.querySelector( '.cm-calendar__event-details' ) );
					event.hidden = true;
				}
			} );
		} );
		const month = list.querySelector( '.cm-calendar__days' );
		const hint = list.previousElementSibling;
		const scrollbars = Array.from( list.querySelectorAll( '.cm-calendar__day-scroll input' ) );
		const scrollDirection = 'rtl' === window.getComputedStyle( list ).direction ? -1 : 1;
		list.classList.add( 'cm-calendar__list--spanning' );
		if ( scrollbars.length ) {
			list.classList.add( 'cm-calendar__list--day-scroll' );
		}
		month.style.setProperty( '--cm-lanes', String( lanes ) );

		const syncScrollbars = function () {
			scrollbars.forEach( function ( scrollbar ) {
				scrollbar.value = String( Math.round( list.scrollLeft * scrollDirection ) );
			} );
		};
		scrollbars.forEach( function ( scrollbar ) {
			scrollbar.addEventListener( 'input', function () {
				list.scrollLeft = Number( scrollbar.value ) * scrollDirection;
				syncScrollbars();
			} );
		} );
		list.addEventListener( 'scroll', syncScrollbars, { passive: true } );

		const positionDetails = function () {
			cards.forEach( function ( card ) {
				const details = card.event.querySelector( '.cm-calendar__event-details' );
				const bounds = card.event.getBoundingClientRect();
				const summary = details.querySelector( '.cm-calendar__event-summary' );
				const moving = details.open ? summary : details;
				const maxOffset = Math.max( 0, bounds.height - moving.getBoundingClientRect().height );
				const offset = Math.min( maxOffset, Math.max( 0, 12 - bounds.top ) );
				details.style.transform = details.open ? '' : 'translateY(' + offset + 'px)';
				summary.style.transform = details.open ? 'translateY(' + offset + 'px)' : '';
			} );
		};

		const layout = function () {
			const chrome = month.getBoundingClientRect().width - sample.getBoundingClientRect().width;
			const gap = parseFloat( window.getComputedStyle( sample ).columnGap ) || 0;
			const laneWidth = Math.min( 130, Math.max( 1, Math.floor( ( list.clientWidth - chrome - gap ) / 2 ) ) );
			month.style.setProperty( '--cm-visible-events-width', Math.max( 0, list.clientWidth - chrome ) + 'px' );
			month.style.setProperty( '--cm-lane-width', laneWidth + 'px' );
			const minWidth = Math.ceil( chrome + lanes * laneWidth + ( lanes - 1 ) * gap );
			month.style.minWidth = minWidth + 'px';
			const maxScroll = Math.max( 0, list.scrollWidth - list.clientWidth );
			scrollbars.forEach( function ( scrollbar ) {
				scrollbar.max = String( maxScroll );
				scrollbar.parentElement.hidden = maxScroll === 0;
			} );
			syncScrollbars();
			if ( hint && hint.classList.contains( 'cm-calendar__scroll-hint' ) ) {
				hint.hidden = maxScroll === 0;
			}
			cards.forEach( function ( card ) {
				const parent = card.list.getBoundingClientRect();
				const first = card.first.getBoundingClientRect();
				card.event.style.left = ( first.left - parent.left ) + 'px';
				card.event.style.top = ( first.top - parent.top ) + 'px';
				card.event.style.width = first.width + 'px';
			} );
			cards.forEach( function ( card ) {
				const details = card.event.querySelector( '.cm-calendar__event-details' );
				card.first.style.minHeight = Math.max( 44, Math.ceil( details.getBoundingClientRect().height ) ) + 'px';
			} );
			cards.forEach( function ( card ) {
				const first = card.first.getBoundingClientRect();
				const last = card.last.getBoundingClientRect();
				const bottomPadding = parseFloat( window.getComputedStyle( card.last ).paddingBottom ) || 0;
				card.event.style.height = Math.max( first.height, last.bottom - bottomPadding - first.top ) + 'px';
			} );
			positionDetails();
		};
		layout();
		if ( 'ResizeObserver' in window ) {
			new window.ResizeObserver( layout ).observe( list );
		} else {
			window.addEventListener( 'resize', layout );
		}
		list.addEventListener( 'toggle', layout, true );
		list.addEventListener( 'cm-calendar-layout', layout );
		window.addEventListener( 'scroll', positionDetails, { passive: true } );
	}

	function initializeCalendar() {
		const hiddenEvents = new Map();
		document.querySelectorAll( '.cm-calendar__list' ).forEach( function ( list ) {
			initializeSpanningEvents( list, hiddenEvents );
			list.addEventListener( 'toggle', function ( toggle ) {
				const details = toggle.target;
				if ( ! details.classList.contains( 'cm-calendar__event-details' ) ) {
					return;
				}
				const event = details.closest( '.cm-calendar__event' );
				const events = event && event.parentElement;
				if ( ! events ) {
					return;
				}
				const items = Array.from( events.children ).filter( function ( item ) {
					return item.classList.contains( 'cm-calendar__event' ) && ! item.hidden;
				} );
				let row = items.length + 1;
				items.forEach( function ( item, index ) {
					const itemDetails = item.querySelector( '.cm-calendar__event-details' );
					if ( itemDetails.open && ! item.classList.contains( 'cm-calendar__event--spanning' ) ) {
						item.style.setProperty( '--cm-event-column', item.style.gridColumn || String( index % 2 + 1 ) );
						item.style.setProperty( '--cm-open-row', String( row++ ) );
					}
				} );
				list.dispatchEvent( new Event( 'cm-calendar-layout' ) );
				const calendar = details.closest( '.cm-calendar__list' );
				if ( calendar ) {
					if ( details.open ) {
						const spanning = event.classList.contains( 'cm-calendar__event--spanning' );
						const expanded = spanning ? details : event;
						expanded.style.maxWidth = calendar.clientWidth + 'px';
						const calendarBounds = calendar.getBoundingClientRect();
						const expandedBounds = expanded.getBoundingClientRect();
						const eventBounds = event.getBoundingClientRect();
						const overflow = Math.max( 0, expandedBounds.right - calendarBounds.right );
						const availableLeft = Math.max( 0, eventBounds.left - calendarBounds.left );
						const shift = Math.min( overflow, availableLeft );
						event.style.transform = shift > 0 ? 'translateX(-' + shift + 'px)' : '';
					} else {
						event.style.maxWidth = '';
						event.style.transform = '';
						const expanded = event.classList.contains( 'cm-calendar__event--spanning' ) ? details : null;
						if ( expanded ) {
							expanded.style.maxWidth = '';
						}
					}
				}
				if ( details.open ) {
					details.scrollIntoView( { block: 'start', inline: 'nearest' } );
				}
			}, true );
		} );

		const eventPopups = new Map();
		const eventDialogs = new Map();
		document.querySelectorAll( '.cm-mail .cm-calendar__event-details' ).forEach( function ( details ) {
			const calendar = details.closest( '.cm-mail' );
			const card = details.closest( '.cm-calendar__event' );
			const summary = details.querySelector( '.cm-calendar__event-summary' );
			const title = details.querySelector( '.cm-calendar__event-title' );
			const content = details.querySelector( '.cm-calendar__event-content' );
			const header = details.querySelector( '.cm-calendar__event-popup-header' );
			const close = details.querySelector( '.cm-calendar__event-popup-close' );
			if ( ! calendar || ! card || ! summary || ! title || ! content || ! header || ! close ) {
				return;
			}
			const deletion = content.querySelector( '.cm-calendar__event-delete' );
			const confirmation = deletion && deletion.querySelector( '[name="cm_confirm_delete"]' );
			const edit = content.querySelector( '.cm-calendar__event-edit' );
			const form = edit && edit.querySelector( 'form' );
			const editButton = edit && edit.querySelector( 'summary' );
			const cancel = form && form.querySelector( '.cm-calendar__event-edit-cancel' );
			const kind = content.querySelector( '.cm-calendar__event-kind' );
			const fields = content.querySelector( '.cm-calendar__event-fields' );
			let editing = false;
			const cancelEdit = function () {
				if ( ! editing ) {
					return;
				}
				form.reset();
				form.classList.remove( 'cm-calendar__event-edit-form' );
				edit.appendChild( form );
				cancel.hidden = true;
				edit.hidden = false;
				kind.hidden = false;
				fields.hidden = false;
				if ( deletion ) {
					deletion.hidden = false;
				}
				editing = false;
			};
			if ( form && editButton && cancel && kind && fields ) {
				editButton.addEventListener( 'click', function ( event ) {
					event.preventDefault();
					content.insertBefore( form, kind );
					form.classList.add( 'cm-calendar__event-edit-form' );
					cancel.hidden = false;
					edit.hidden = true;
					kind.hidden = true;
					fields.hidden = true;
					if ( deletion ) {
						deletion.open = false;
						if ( confirmation ) {
							confirmation.checked = false;
						}
						deletion.hidden = true;
					}
					editing = true;
					form.querySelector( '[name="cm_title"]' ).focus();
				} );
				cancel.addEventListener( 'click', function () {
					cancelEdit();
					editButton.focus();
				} );
				details.addEventListener( 'toggle', function () {
					if ( ! details.open ) {
						cancelEdit();
					}
				} );
			}
			if ( deletion && confirmation ) {
				deletion.addEventListener( 'toggle', function () {
					if ( ! deletion.open ) {
						confirmation.checked = false;
					}
				} );
			}
			if ( ! eventDialogs.has( calendar ) ) {
				const dialog = document.createElement( 'dialog' );
				if ( typeof dialog.showModal !== 'function' ) {
					return;
				}
				dialog.className = 'cm-calendar__create-dialog cm-calendar__event-dialog';
				calendar.appendChild( dialog );
				const popup = { dialog: dialog, active: null };
				dialog.addEventListener( 'close', function () {
					if ( popup.active ) {
						popup.active.cancelEdit();
						if ( popup.active.deletion && popup.active.confirmation ) {
							popup.active.deletion.open = false;
							popup.active.confirmation.checked = false;
						}
						popup.active.header.hidden = true;
						popup.active.details.appendChild( popup.active.content );
						popup.active = null;
					}
				} );
				eventDialogs.set( calendar, popup );
			}
			const popup = eventDialogs.get( calendar );
			const openPopup = function () {
				if ( ! popup.dialog.open && ! popup.active ) {
					popup.active = { details: details, content: content, header: header, deletion: deletion, confirmation: confirmation, cancelEdit: cancelEdit };
					popup.dialog.setAttribute( 'aria-label', title.textContent.trim() || header.textContent.trim() );
					popup.dialog.style.borderLeftColor = card.style.borderLeftColor;
					popup.dialog.classList.toggle( 'cm-calendar__event-dialog--assigned', card.classList.contains( 'cm-calendar__event--assigned' ) );
					header.hidden = false;
					popup.dialog.appendChild( content );
					popup.dialog.showModal();
				}
			};
			eventPopups.set( details, openPopup );
			summary.addEventListener( 'click', function ( event ) {
				event.preventDefault();
				openPopup();
			} );
			close.addEventListener( 'click', function () { popup.dialog.close(); } );
		} );

		const creationPopups = new Map();
		document.querySelectorAll( '.cm-mail .cm-calendar__create' ).forEach( function ( details ) {
			const calendar = details.closest( '.cm-mail' );
			const summary = details.querySelector( 'summary' );
			const close = details.querySelector( '.cm-calendar__create-close' );
			const dialog = document.createElement( 'dialog' );
			if ( ! calendar || ! summary || ! close || typeof dialog.showModal !== 'function' ) {
				return;
			}
			const placeholder = document.createComment( 'calendar creation form' );
			details.before( placeholder );
			dialog.className = 'cm-calendar__create-dialog';
			dialog.setAttribute( 'aria-label', summary.textContent.trim() );
			calendar.appendChild( dialog );
			const openPopup = function () {
				if ( ! dialog.open ) {
					dialog.appendChild( details );
					details.hidden = false;
					details.open = true;
					close.hidden = false;
					dialog.showModal();
					summary.focus( { preventScroll: true } );
				}
			};
			creationPopups.set( details, openPopup );
			summary.addEventListener( 'click', function ( event ) {
				event.preventDefault();
				if ( dialog.open ) {
					dialog.close();
				} else {
					openPopup();
				}
			} );
			close.addEventListener( 'click', function () { dialog.close(); } );
			dialog.addEventListener( 'close', function () {
				details.open = false;
				details.hidden = true;
				close.hidden = true;
				placeholder.parentNode.insertBefore( details, placeholder.nextSibling );
			} );
			if ( details.open ) {
				openPopup();
			}
		} );

		document.querySelectorAll( '.cm-mail [data-cm-create-date]' ).forEach( function ( link ) {
			link.addEventListener( 'click', function ( event ) {
				if ( event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey ) {
					return;
				}
				const calendar = link.closest( '.cm-mail' );
				const day = link.closest( '.cm-calendar__day' );
				const details = calendar && calendar.querySelector( '.cm-calendar__create' );
				const start = details && details.querySelector( '[name="cm_start_date"]' );
				const end = details && details.querySelector( '[name="cm_end_date"]' );
				const allDay = details && details.querySelector( '[name="cm_all_day"]' );
				const summary = details && details.querySelector( 'summary' );
				if ( ! day || ! start || ! end || ! allDay || ! summary ) {
					return;
				}
				event.preventDefault();
				start.value = link.dataset.cmCreateDate;
				end.value = link.dataset.cmCreateDate;
				allDay.checked = true;
				if ( creationPopups.has( details ) ) {
					creationPopups.get( details )();
					return;
				}
				day.appendChild( details );
				details.hidden = false;
				details.open = true;
				const list = day.closest( '.cm-calendar__list' );
				if ( list ) {
					list.dispatchEvent( new Event( 'cm-calendar-layout' ) );
				}
				details.scrollIntoView( { block: 'start' } );
				summary.focus( { preventScroll: true } );
			} );
		} );

		document.querySelectorAll( '.cm-mail [data-cm-auto-submit]' ).forEach( function ( control ) {
			control.addEventListener( 'change', function () {
				const form = control.form;
				if ( ! form || form.dataset.cmSubmitting === 'true' || ! form.reportValidity() ) {
					return;
				}
				form.dataset.cmSubmitting = 'true';
				form.setAttribute( 'aria-busy', 'true' );
				const status = form.querySelector( '.cm-calendar__saving' );
				if ( status ) {
					status.textContent = form.dataset.cmSaving;
				}
				if ( typeof form.requestSubmit === 'function' ) {
					form.requestSubmit();
				} else {
					form.submit();
				}
			} );
		} );

		if ( /^#cm-event-[a-f0-9]{64}-[0-9]{4}-[0-9]{2}-[0-9]{2}--?[0-9]{1,15}$/.test( window.location.hash ) ) {
			let event = document.getElementById( window.location.hash.slice( 1 ) );
			if ( event && event.classList.contains( 'cm-calendar__event-details' ) ) {
				if ( hiddenEvents.has( event ) ) {
					event = hiddenEvents.get( event );
					event.scrollIntoView();
				}
				if ( eventPopups.has( event ) ) {
					eventPopups.get( event )();
				} else {
					event.open = true;
				}
			}
		}
		scrollToToday();
	}

	window.addEventListener( 'pageshow', function () {
		document.querySelectorAll( '.cm-mail [data-cm-saving]' ).forEach( function ( form ) {
			delete form.dataset.cmSubmitting;
			form.removeAttribute( 'aria-busy' );
			const status = form.querySelector( '.cm-calendar__saving' );
			if ( status ) {
				status.textContent = '';
			}
		} );
	} );

	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', initializeCalendar, { once: true } );
	} else {
		initializeCalendar();
	}
}() );
