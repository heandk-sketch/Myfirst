const assert = require( 'node:assert/strict' );
const fs = require( 'node:fs' );
const path = require( 'node:path' );
const test = require( 'node:test' );
const vm = require( 'node:vm' );

const script = fs.readFileSync( path.join( __dirname, '..', 'assets', 'js', 'calendar.js' ), 'utf8' );

function openCalendar( { scrollToday = true, hasToday = true, hash = '' } = {} ) {
	const scrollCalls = [];
	const today = { getBoundingClientRect: () => ( { top: 900 } ) };
	const calendar = {
		style: { paddingBottom: '' },
		querySelector: () => hasToday ? today : null,
	};
	const document = {
		readyState: 'complete',
		documentElement: { scrollHeight: 1000 },
		querySelectorAll: () => [],
		querySelector: () => scrollToday ? calendar : null,
	};
	const window = {
		location: { hash },
		scrollY: 0,
		innerHeight: 500,
		getComputedStyle: () => ( { paddingBottom: '0px' } ),
		scrollTo: ( x, y ) => scrollCalls.push( [ x, y ] ),
		addEventListener: () => {},
	};
	vm.runInNewContext( script, { document, window } );
	return { scrollCalls, calendar };
}

test( 'opening the current month scrolls to today even near the bottom', () => {
	const { scrollCalls, calendar } = openCalendar();
	assert.deepEqual( scrollCalls, [ [ 0, 888 ] ] );
	assert.equal( calendar.style.paddingBottom, '388px' );
} );

test( 'a different month does not scroll', () => {
	assert.deepEqual( openCalendar( { scrollToday: false, hasToday: false } ).scrollCalls, [] );
} );

test( 'an explicit return anchor takes precedence over scrolling to today', () => {
	assert.deepEqual( openCalendar( { hash: '#cm-date-2026-03-01' } ).scrollCalls, [] );
} );

test( 'selecting dates falls back to the inline form without dialog support', () => {
	const fields = {
		'[name="cm_start_date"]': { value: '' },
		'[name="cm_end_date"]': { value: '' },
		'[name="cm_all_day"]': { checked: false },
		'[name="cm_title"]': { value: 'Draft title' },
		summary: { focus: () => { focused = true; } },
	};
	let focused = false;
	let scrolled = false;
	let prevented = false;
	let layouts = 0;
	const list = { dispatchEvent: () => { layouts++; } };
	const details = {
		open: false,
		hidden: true,
		querySelector: ( selector ) => fields[ selector ],
		scrollIntoView: () => { scrolled = true; },
	};
	const calendar = { querySelector: () => details };
	const days = [ {}, {} ].map( ( day ) => Object.assign( day, {
		appendChild: ( child ) => { details.parent = day; assert.equal( child, details ); },
		closest: () => list,
	} ) );
	const links = days.map( ( day, index ) => ( {
		dataset: { cmCreateDate: index ? '2026-03-16' : '2026-03-15' },
		closest: ( selector ) => '.cm-mail' === selector ? calendar : day,
		addEventListener( name, callback ) { this.click = callback; },
	} ) );
	const document = {
		readyState: 'complete',
		querySelectorAll: ( selector ) => selector.includes( 'data-cm-create-date' ) ? links : [],
		querySelector: () => null,
	};
	const window = { location: { hash: '' }, addEventListener: () => {} };
	vm.runInNewContext( script, { document, window, Event: class Event {} } );
	links[0].click( { button: 0, preventDefault: () => { prevented = true; } } );
	assert.equal( prevented, true );
	assert.equal( details.parent, days[0] );
	assert.equal( fields['[name="cm_start_date"]'].value, '2026-03-15' );
	assert.equal( fields['[name="cm_end_date"]'].value, '2026-03-15' );
	assert.equal( fields['[name="cm_all_day"]'].checked, true );
	assert.equal( details.open, true );
	assert.equal( details.hidden, false );
	assert.equal( scrolled && focused, true );
	links[1].click( { button: 0, preventDefault: () => {} } );
	assert.equal( details.parent, days[1] );
	assert.equal( fields['[name="cm_start_date"]'].value, '2026-03-16' );
	assert.equal( fields['[name="cm_end_date"]'].value, '2026-03-16' );
	assert.equal( fields['[name="cm_title"]'].value, 'Draft title' );
	assert.equal( layouts, 2 );
} );

test( 'new event popup opens for a date, preserves drafts and restores the form on close', () => {
	let focusCount = 0;
	let prevented = false;
	const fields = {
		'[name="cm_start_date"]': { value: '' },
		'[name="cm_end_date"]': { value: '' },
		'[name="cm_all_day"]': { checked: false },
		'[name="cm_title"]': { value: 'Draft title' },
	};
	const summary = {
		textContent: 'Tilføj begivenhed',
		focus: () => { focusCount++; },
		addEventListener( name, callback ) { this[ name ] = callback; },
	};
	const close = { hidden: true, addEventListener( name, callback ) { this[ name ] = callback; } };
	const placeholder = {
		parentNode: { insertBefore: ( child ) => { child.parent = 'original'; } },
		nextSibling: null,
	};
	const calendar = {
		querySelector: () => details,
		appendChild: ( child ) => { child.parent = calendar; },
	};
	const details = {
		open: false,
		hidden: true,
		parent: 'original',
		before: () => {},
		closest: () => calendar,
		querySelector: ( selector ) => 'summary' === selector ? summary : '.cm-calendar__create-close' === selector ? close : fields[ selector ],
	};
	const dialog = {
		open: false,
		setAttribute( name, value ) { this[ name ] = value; },
		addEventListener( name, callback ) { this[ name ] = callback; },
		appendChild: ( child ) => { child.parent = dialog; },
		showModal() { this.open = true; },
		close() { this.open = false; this['close-handler'](); },
	};
	dialog.addEventListener = function ( name, callback ) { this[ name + '-handler' ] = callback; };
	const link = {
		dataset: { cmCreateDate: '2026-03-15' },
		closest: ( selector ) => '.cm-mail' === selector ? calendar : {},
		addEventListener( name, callback ) { this[ name ] = callback; },
	};
	const document = {
		readyState: 'complete',
		querySelectorAll: ( selector ) => '.cm-mail .cm-calendar__create' === selector ? [ details ] : selector.includes( 'data-cm-create-date' ) ? [ link ] : [],
		querySelector: () => null,
		createElement: () => dialog,
		createComment: () => placeholder,
	};
	const window = { location: { hash: '' }, addEventListener: () => {} };
	vm.runInNewContext( script, { document, window } );
	link.click( { button: 0, preventDefault: () => { prevented = true; } } );
	assert.equal( prevented, true );
	assert.equal( dialog.open, true );
	assert.equal( dialog['aria-label'], 'Tilføj begivenhed' );
	assert.equal( details.parent, dialog );
	assert.equal( details.open, true );
	assert.equal( details.hidden, false );
	assert.equal( close.hidden, false );
	assert.equal( fields['[name="cm_start_date"]'].value, '2026-03-15' );
	assert.equal( fields['[name="cm_end_date"]'].value, '2026-03-15' );
	assert.equal( fields['[name="cm_all_day"]'].checked, true );
	close.click();
	assert.equal( details.parent, 'original' );
	assert.equal( details.open, false );
	assert.equal( details.hidden, true );
	assert.equal( close.hidden, true );
	summary.click( { preventDefault: () => {} } );
	assert.equal( dialog.open, true );
	assert.equal( details.hidden, false );
	assert.equal( fields['[name="cm_title"]'].value, 'Draft title' );
	assert.equal( focusCount, 2 );
	dialog.close();
	assert.equal( details.parent, 'original' );
} );

function eventPopupCalendar( { hash = '', supported = true } = {} ) {
	const dialogs = [];
	const calendar = { appendChild: ( dialog ) => dialogs.push( dialog ) };
	const events = [ 'Trip', 'Meeting' ].map( ( name, index ) => {
		const summary = { addEventListener( type, callback ) { this[ type ] = callback; } };
		const title = { textContent: name };
		const header = { hidden: true, textContent: 'Begivenhedsdetaljer Luk' };
		const close = { addEventListener( type, callback ) { this[ type ] = callback; } };
		const confirmation = { checked: false };
		const deletion = {
			open: false,
			querySelector: () => confirmation,
			addEventListener( name, callback ) { this[ name ] = callback; },
		};
		const content = { owner: { value: 'user-1' }, querySelector: ( selector ) => '.cm-calendar__event-delete' === selector ? deletion : null };
		const card = {
			style: { borderLeftColor: index ? '#b12233' : '#c6def9' },
			classList: { contains: () => !! index },
		};
		const details = {
			open: false,
			classList: { contains: ( value ) => 'cm-calendar__event-details' === value },
			closest: ( selector ) => '.cm-mail' === selector ? calendar : card,
			querySelector: ( selector ) => ( {
				'.cm-calendar__event-summary': summary,
				'.cm-calendar__event-title': title,
				'.cm-calendar__event-content': content,
				'.cm-calendar__event-popup-header': header,
				'.cm-calendar__event-popup-close': close,
			} )[ selector ],
			appendChild: ( child ) => { child.parent = details; },
		};
		content.parent = details;
		return { details, summary, header, close, content, deletion, confirmation };
	} );
	const document = {
		readyState: 'complete',
		querySelectorAll: ( selector ) => '.cm-mail .cm-calendar__event-details' === selector ? events.map( ( event ) => event.details ) : [],
		querySelector: () => null,
		getElementById: () => events[0].details,
		createElement: () => {
			const dialog = {
				open: false,
				style: {},
				classList: { toggle( name, value ) { this[ name ] = value; } },
				setAttribute( name, value ) { this[ name ] = value; },
				addEventListener( name, callback ) { this[ name + 'Handler' ] = callback; },
				appendChild( child ) { child.parent = this; },
				close() { this.open = false; this.closeHandler(); },
			};
			if ( supported ) {
				dialog.showModal = function () { this.open = true; };
			}
			return dialog;
		},
	};
	const window = { location: { hash }, addEventListener: () => {} };
	vm.runInNewContext( script, { document, window } );
	return { events, dialogs };
}

test( 'event details open in a shared popup and return to their cards', () => {
	const { events, dialogs } = eventPopupCalendar();
	let prevented = false;
	events[0].summary.click( { preventDefault: () => { prevented = true; } } );
	assert.equal( prevented, true );
	assert.equal( dialogs.length, 1 );
	assert.equal( dialogs[0].open, true );
	assert.equal( dialogs[0]['aria-label'], 'Trip' );
	assert.equal( events[0].details.open, false );
	assert.equal( events[0].content.parent, dialogs[0] );
	assert.equal( events[0].header.hidden, false );
	events[0].deletion.open = true;
	events[0].confirmation.checked = true;
	events[0].close.click();
	assert.equal( events[0].content.parent, events[0].details );
	assert.equal( events[0].header.hidden, true );
	assert.equal( events[0].deletion.open, false );
	assert.equal( events[0].confirmation.checked, false );
	assert.equal( events[0].content.owner.value, 'user-1' );
	events[1].summary.click( { preventDefault: () => {} } );
	assert.equal( events[1].content.parent, dialogs[0] );
	assert.equal( dialogs[0]['aria-label'], 'Meeting' );
	assert.equal( dialogs[0].style.borderLeftColor, '#b12233' );
	assert.equal( dialogs[0].classList['cm-calendar__event-dialog--assigned'], true );
	dialogs[0].close();
	assert.equal( events[1].content.parent, events[1].details );
} );

test( 'event return links reopen the popup and unsupported dialogs retain inline details', () => {
	const hash = '#cm-event-' + 'a'.repeat( 64 ) + '-2026-03-15-123';
	const enhanced = eventPopupCalendar( { hash } );
	assert.equal( enhanced.dialogs[0].open, true );
	assert.equal( enhanced.events[0].content.parent, enhanced.dialogs[0] );
	const fallback = eventPopupCalendar( { hash, supported: false } );
	assert.equal( fallback.dialogs.length, 0 );
	assert.equal( fallback.events[0].details.open, true );
	assert.equal( fallback.events[0].header.hidden, true );
	assert.equal( fallback.events[0].summary.click, undefined );
} );

test( 'event editing replaces details in place and cancel discards changes', () => {
	const listeners = () => ( { addEventListener( name, callback ) { this[ name ] = callback; } } );
	const title = Object.assign( listeners(), { focus() { this.focused = true; }, value: 'Original' } );
	const cancel = Object.assign( listeners(), { hidden: true } );
	const form = {
		classList: { add( name ) { this[ name ] = true; }, remove( name ) { this[ name ] = false; } },
		querySelector: ( selector ) => '.cm-calendar__event-edit-cancel' === selector ? cancel : title,
		reset() { title.value = 'Original'; },
	};
	const editButton = Object.assign( listeners(), { focus() { this.focused = true; } } );
	const edit = {
		hidden: false,
		querySelector: ( selector ) => 'form' === selector ? form : editButton,
		appendChild( child ) { child.parent = this; },
	};
	const kind = { hidden: false };
	const fields = { hidden: false };
	const deletion = Object.assign( listeners(), { hidden: false, open: false, querySelector: () => ( { checked: false } ) } );
	const content = {
		querySelector: ( selector ) => ( {
			'.cm-calendar__event-edit': edit,
			'.cm-calendar__event-delete': deletion,
			'.cm-calendar__event-kind': kind,
			'.cm-calendar__event-fields': fields,
		} )[ selector ],
		insertBefore( child, target ) { assert.equal( target, kind ); child.parent = this; },
	};
	const summary = listeners();
	const header = { hidden: true };
	const close = listeners();
	const calendar = { appendChild() {} };
	const card = { style: {}, classList: { contains: () => false } };
	const details = Object.assign( listeners(), {
		open: true,
		closest: ( selector ) => '.cm-mail' === selector ? calendar : card,
		querySelector: ( selector ) => ( {
			'.cm-calendar__event-summary': summary,
			'.cm-calendar__event-title': { textContent: 'Original' },
			'.cm-calendar__event-content': content,
			'.cm-calendar__event-popup-header': header,
			'.cm-calendar__event-popup-close': close,
		} )[ selector ],
	} );
	form.parent = edit;
	const document = {
		readyState: 'complete',
		querySelectorAll: ( selector ) => '.cm-mail .cm-calendar__event-details' === selector ? [ details ] : [],
		querySelector: () => null,
		createElement: () => ( {} ),
	};
	const window = { location: { hash: '' }, addEventListener() {} };
	vm.runInNewContext( script, { document, window } );
	let prevented = false;
	editButton.click( { preventDefault() { prevented = true; } } );
	assert.equal( prevented, true );
	assert.equal( form.parent, content );
	assert.equal( kind.hidden && fields.hidden && edit.hidden && deletion.hidden, true );
	assert.equal( cancel.hidden, false );
	assert.equal( title.focused, true );
	title.value = 'Draft';
	cancel.click();
	assert.equal( title.value, 'Original' );
	assert.equal( form.parent, edit );
	assert.equal( kind.hidden || fields.hidden || edit.hidden || deletion.hidden, false );
	assert.equal( cancel.hidden, true );
	assert.equal( editButton.focused, true );
	editButton.click( { preventDefault() {} } );
	title.value = 'Another draft';
	details.open = false;
	details.toggle();
	assert.equal( title.value, 'Original' );
	assert.equal( form.parent, edit );
} );

test( 'opening overlapping events preserves their columns and assigns separate rows', () => {
	let onToggle;
	let layouts = 0;
	let scrolls = 0;
	const list = {
		querySelectorAll: () => [],
		clientWidth: 300,
		getBoundingClientRect: () => ( { left: 0, right: 300 } ),
		addEventListener: ( name, callback ) => { if ( 'toggle' === name ) { onToggle = callback; } },
		dispatchEvent: () => { layouts++; },
	};
	const events = { children: [] };
	const items = [ 1, 2 ].map( () => {
		const properties = {};
		const item = {
			classList: { contains: ( name ) => 'cm-calendar__event' === name },
			style: { gridColumn: '', setProperty: ( name, value ) => { properties[ name ] = value; } },
			parentElement: events,
			querySelector: () => item.details,
			closest: ( selector ) => '.cm-calendar__list' === selector ? list : null,
			getBoundingClientRect() {
				const left = 150 * items.indexOf( item );
				return { left, right: left + ( item.details.open ? Math.min( 300, parseFloat( this.style.maxWidth ) || 300 ) : 150 ) };
			},
			properties,
		};
		item.details = {
			open: false,
			classList: { contains: ( name ) => 'cm-calendar__event-details' === name },
			closest: ( selector ) => '.cm-calendar__list' === selector ? list : item,
			scrollIntoView: () => { scrolls++; },
		};
		return item;
	} );
	events.children = items;
	const document = {
		readyState: 'complete',
		querySelectorAll: ( selector ) => '.cm-calendar__list' === selector ? [ list ] : [],
		querySelector: () => null,
	};
	const window = { location: { hash: '' }, addEventListener: () => {} };
	vm.runInNewContext( script, { document, window, Event: class Event {} } );
	items[1].details.open = true;
	onToggle( { target: items[1].details } );
	assert.equal( items[1].properties['--cm-event-column'], '2' );
	assert.equal( items[1].properties['--cm-open-row'], '3' );
	assert.equal( items[1].style.maxWidth, '300px' );
	assert.equal( items[1].style.transform, 'translateX(-150px)' );
	items[0].details.open = true;
	onToggle( { target: items[0].details } );
	assert.equal( items[0].properties['--cm-event-column'], '1' );
	assert.notEqual( items[0].properties['--cm-open-row'], items[1].properties['--cm-open-row'] );
	assert.equal( layouts, 2 );
	assert.equal( scrolls, 2 );
	items[1].details.open = false;
	onToggle( { target: items[1].details } );
	assert.equal( items[1].style.maxWidth, '' );
	assert.equal( items[1].style.transform, '' );
	items[0].hidden = true;
	items[1].style.gridColumn = '2';
	items[1].details.open = true;
	onToggle( { target: items[1].details } );
	assert.equal( items[1].properties['--cm-event-column'], '2' );
	assert.equal( items[1].style.transform, 'translateX(-150px)' );
} );

test( 'multi-day labels follow scrolling while expanded details remain in their card', () => {
	let scroll = 0;
	let onScroll;
	let onToggle;
	let onResize;
	const listHandlers = {};
	const scrollbars = [ 0, 1 ].map( () => ( {
		parentElement: { hidden: true },
		addEventListener( name, callback ) { this[ name ] = callback; },
	} ) );
	const summary = { style: {}, getBoundingClientRect: () => ( { height: 50 } ) };
	const details = {
		style: {},
		height: 50,
		open: false,
		classList: { contains: () => true },
		querySelector: () => summary,
		getBoundingClientRect() { return { height: this.height }; },
	};
	const events = [ 0, 1, 2 ].map( ( index ) => {
		const event = {
			dataset: { cmContinuation: 'trip' },
			style: {},
			classList: { add: () => {} },
			querySelector: () => details,
			getBoundingClientRect() {
				return { top: 150 - scroll, height: parseFloat( this.style.height ) };
			},
		};
		const list = {
			children: [ event ],
			classList: { add: () => {} },
			appendChild( child ) { child.dayIndex = index; this.children.push( child ); },
			getBoundingClientRect: () => ( { left: 100, width: 200 } ),
		};
		return {
			querySelector: () => list,
			getBoundingClientRect: () => ( { bottom: 250 + index * 100 - scroll } ),
		};
	} );
	const monthStyles = {};
	const month = {
		style: { setProperty: ( name, value ) => { monthStyles[ name ] = value; } },
		getBoundingClientRect: () => ( { width: 300 } ),
	};
	const list = {
		classList: { add: () => {} },
		clientWidth: 300,
		scrollWidth: 450,
		scrollLeft: 0,
		querySelectorAll: ( selector ) => '.cm-calendar__day' === selector ? events : scrollbars,
		querySelector: () => month,
		addEventListener: ( name, callback ) => { listHandlers[ name ] = callback; if ( 'toggle' === name && ! onToggle ) { onToggle = callback; } },
	};
	const document = {
		readyState: 'complete',
		querySelectorAll: ( selector ) => '.cm-calendar__list' === selector ? [ list ] : [],
		querySelector: () => null,
		createElement: () => ( {
			style: {},
			setAttribute: () => {},
			getBoundingClientRect() {
				return { left: 100, top: 150 + this.dayIndex * 100 - scroll, width: 130, height: parseFloat( this.style.minHeight ) || 44 };
			},
		} ),
	};
	const window = {
		location: { hash: '' },
		addEventListener: ( name, callback ) => { if ( 'scroll' === name ) { onScroll = callback; } else if ( 'resize' === name ) { onResize = callback; } },
		getComputedStyle: () => ( { columnGap: '0px', paddingBottom: '0px' } ),
	};
	vm.runInNewContext( script, { document, window } );
	assert.ok( 2 * parseFloat( monthStyles['--cm-lane-width'] ) + 100 <= list.clientWidth );
	assert.equal( monthStyles['--cm-visible-events-width'], '200px' );
	assert.equal( scrollbars[0].parentElement.hidden, false );
	assert.equal( scrollbars[0].max, '150' );
	scrollbars[0].value = '80';
	scrollbars[0].input();
	assert.equal( list.scrollLeft, 80 );
	assert.equal( scrollbars[1].value, '80' );
	list.scrollLeft = 120;
	listHandlers.scroll();
	assert.equal( scrollbars[0].value, '120' );
	assert.equal( details.style.transform, 'translateY(0px)' );
	scroll = 200;
	onScroll();
	assert.equal( details.style.transform, 'translateY(62px)' );
	scroll = 1000;
	onScroll();
	assert.equal( details.style.transform, 'translateY(250px)' );
	details.height = 160;
	details.open = true;
	onToggle( { target: details } );
	assert.equal( details.style.transform, '' );
	assert.equal( summary.style.transform, 'translateY(250px)' );
	scroll = 200;
	onScroll();
	assert.equal( details.style.transform, '' );
	assert.equal( summary.style.transform, 'translateY(62px)' );
	details.open = false;
	onToggle( { target: details } );
	assert.equal( details.style.transform, 'translateY(62px)' );
	assert.equal( summary.style.transform, '' );
	scroll = 0;
	onScroll();
	assert.equal( details.style.transform, 'translateY(0px)' );
	list.scrollWidth = 300;
	list.scrollLeft = 0;
	onResize();
	assert.equal( scrollbars[0].parentElement.hidden, true );
	assert.equal( scrollbars[1].max, '0' );
	list.clientWidth = 180;
	onResize();
	assert.ok( 2 * parseFloat( monthStyles['--cm-lane-width'] ) + 100 <= list.clientWidth );
	assert.equal( monthStyles['--cm-visible-events-width'], '80px' );
} );

test( 'connectors join only matching multi-day occurrences and redraw on changes', () => {
	const paths = [];
	let redraw;
	const svg = {
		setAttribute: () => {},
		replaceChildren: () => { paths.length = 0; },
		appendChild: ( path ) => paths.push( path.attributes ),
	};
	const item = ( key, top, bottom ) => ( {
		dataset: { cmContinuation: key },
		getBoundingClientRect: () => ( { left: 100, top, bottom } ),
	} );
	const events = [ item( '0', 20, 40 ), item( '1', 50, 70 ), item( '0', 100, 120 ), item( '1', 130, 150 ), item( '2', 160, 180 ) ];
	const list = {
		getBoundingClientRect: () => ( { left: 0, top: 0, width: 300, height: 200 } ),
		querySelector: () => svg,
		querySelectorAll: () => events,
		addEventListener: ( name, callback ) => { if ( 'toggle' === name ) { redraw = callback; } },
	};
	const document = {
		readyState: 'complete',
		querySelectorAll: ( selector ) => '.cm-calendar__list' === selector ? [ list ] : [],
		querySelector: () => null,
		createElementNS: () => ( {
			attributes: {},
			setAttribute( name, value ) { this.attributes[ name ] = value; },
		} ),
	};
	const window = {
		location: { hash: '' },
		addEventListener: () => {},
		getComputedStyle: () => ( { borderLeftColor: 'rgb(18, 52, 86)' } ),
	};
	vm.runInNewContext( script, { document, window } );
	assert.equal( paths.length, 2 );
	assert.equal( paths[0].d, 'M 100 40 L 96 40 L 96 100 L 100 100' );
	assert.equal( paths[0].stroke, 'rgb(18, 52, 86)' );
	assert.equal( paths[1].d, 'M 100 70 L 96 70 L 96 130 L 100 130' );
	redraw();
	assert.equal( paths.length, 2 );
} );
