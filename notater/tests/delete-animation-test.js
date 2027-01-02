const assert = require( 'node:assert/strict' );
const fs = require( 'node:fs' );
const path = require( 'node:path' );
const test = require( 'node:test' );
const vm = require( 'node:vm' );

class Element {
	constructor( rect = { left: 0, top: 0, width: 100, height: 100 } ) {
		this.rect = rect;
		this.children = {};
		this.listeners = {};
		this.style = { setProperty( name, value ) { this[ name ] = value; } };
		this.dataset = {};
		this.appended = [];
		const classes = new Set();
		this.classList = {
			add: ( value ) => classes.add( value ),
			remove: ( value ) => classes.delete( value ),
			toggle: ( value, enabled ) => enabled ? classes.add( value ) : classes.delete( value ),
			contains: ( value ) => classes.has( value ),
		};
		this.hidden = false;
		this.disabled = false;
	}

	querySelector( selector ) { return this.children[ selector ] || null; }
	addEventListener( type, callback ) {
		const previous = this.listeners[ type ];
		this.listeners[ type ] = previous ? ( event ) => { previous( event ); return callback( event ); } : callback;
	}
	getBoundingClientRect() { return { ...this.rect, right: this.rect.left + this.rect.width, bottom: this.rect.top + this.rect.height }; }
	focus() {}
	remove() { this.removed = true; }
	showModal() { this.open = true; }
	close() { this.open = false; if ( this.listeners.close ) { this.listeners.close(); } }
	appendChild( child ) { this.appended.push( child ); }
	replaceChildren() { this.appended = []; }
	setAttribute( name, value ) { this[ name ] = value; }
}

function createBoard( response, reducedMotion = false, withTrash = false, options = {} ) {
	const board = new Element();
	const dialog = new Element();
	const trash = new Element( { left: 200, top: 300, width: 40, height: 40 } );
	const icon = new Element( { left: 200, top: 300, width: 40, height: 40 } );
	const note = new Element( { left: 20, top: 40, width: options.rectWidth || 100, height: options.rectHeight || 80 } );
	const handle = new Element();
	const moveButton = new Element();
	const form = new Element();
	const status = new Element();
	const moveAnnouncement = new Element();
	const settings = new Element();
	const list = new Element();
	const surface = new Element( { left: 0, top: 0, width: 400, height: 400 } );
	const animations = [];
	const trashDialog = new Element();
	const trashStatus = new Element();
	const trashList = new Element();
	const trashClose = new Element();
	const requests = [];
	const windowListeners = {};
	let reloaded = false;
	settings.dataset = { ajaxUrl: '/ajax', deleted: 'Slettet', empty: 'Tom', uncertain: 'Kontrollér', lifted: 'Løftet', cancelled: 'Annulleret', moveNonce: 'move-nonce', moveReady: 'Flyt', moveAnnouncement: 'Placeringen er gemt.', moveUncertain: 'Usikker placering', moveNoSpace: 'Ingen plads', moveBusy: 'Vent', deleteLocked: 'Låst', deleteLive: 'Automatisk' };
	trash.children.span = icon;
	note.children = { '.notater-note__move': moveButton };
	if ( ! options.locked ) {
		note.children[ '.notater-note__delete' ] = form;
		note.children[ '.notater-note__drag' ] = handle;
	}
	note.dataset = { notaterId: options.id || '7', layer: options.layer || '0', ...( options.live ? { notaterLive: '1' } : {} ), ...( options.eventStart !== undefined ? { eventStart: String( options.eventStart ) } : {} ), ...options.position };
	note.offsetLeft = 20;
	note.offsetTop = 40;
	note.offsetWidth = 100;
	note.offsetHeight = 80;
	list.clientWidth = options.boardWidth || 400;
	note.parentElement = list;
	const others = ( options.others || [] ).map( ( data ) => {
		const item = new Element( { left: data.left, top: data.top, width: data.rectWidth || data.width, height: data.rectHeight || data.height } );
		item.offsetLeft = data.left;
		item.offsetTop = data.top;
		item.offsetWidth = data.width;
		item.offsetHeight = data.height;
		item.dataset = { notaterId: data.id, layer: data.layer || '0', ...( data.eventStart !== undefined ? { eventStart: String( data.eventStart ) } : {} ), ...data.position };
		item.children[ '.notater-note__move' ] = new Element();
		item.parentElement = list;
		return item;
	} );
	const notes = options.primaryLast ? [ ...others, note ] : [ note, ...others ];
	list.children = notes;
	list.querySelector = () => note.removed ? null : note;
	list.before = () => {};
	note.animate = ( frames ) => {
		animations.push( frames );
		return { finished: Promise.resolve() };
	};
	dialog.children[ '.notater-dialog__close' ] = new Element();
	const packButton = new Element();
	board.children = { '.notater-pack': packButton, '.notater-dialog': dialog, '.notater-delete-settings': settings, '.notater-trash': trash, '.notater-live-status': status, '.notater-move-announcement': moveAnnouncement, '.notater-notes': list, '.notater-surface': surface };
	if ( withTrash ) {
		trashDialog.dataset = { nonce: 'nonce', loading: 'Henter', empty: 'Tom', restore: 'Gendan', locked: 'Låst', uncertain: 'Kontrollér', readError: 'Fejl' };
		trashDialog.children = { '.notater-trash-dialog__status': trashStatus, '.notater-trash-dialog__list': trashList, '.notater-trash-dialog__close': trashClose };
		board.children[ '.notater-trash-dialog' ] = trashDialog;
	}
	board.querySelectorAll = () => notes;
	const document = { querySelectorAll: () => [ board ], createElement: () => new Element() };
	class FormDataStub {
		constructor() { this.values = {}; }
		set( key, value ) { this.values[ key ] = value; }
	}
	const window = {
		FormData: FormDataStub,
		fetch: async ( url, options ) => {
			requests.push( options.body.values );
			const result = typeof response === 'function' ? response( options.body.values ) : response;
			return { json: async () => result };
		},
		confirm: () => { throw new Error( 'Deletion must not ask for confirmation.' ); },
		location: { reload: () => { reloaded = true; } },
		matchMedia: () => ( { matches: reducedMotion } ),
		getComputedStyle: () => ( { transform: 'matrix(1, 0, 0, 1, 0, 0)' } ),
		scrollX: 0,
		scrollY: 0,
		requestAnimationFrame: () => 1,
		cancelAnimationFrame() {},
		addEventListener( name, callback ) { windowListeners[ name ] = callback; },
	};
	const script = fs.readFileSync( path.join( __dirname, '..', 'assets', 'js', 'notater.js' ), 'utf8' );
	vm.runInNewContext( script, { document, window, FormData: FormDataStub } );
	return { note, others, packButton, handle, moveButton, trash, status, moveAnnouncement, list, windowListeners, animations, trashDialog, trashStatus, trashList, requests, wasReloaded: () => reloaded };
}

test( 'the note travels to the bin without confirmation while crumpling', async () => {
	const { note, handle, trash, animations, status } = createBoard( { success: true } );
	handle.listeners.click();
	await trash.listeners.click();
	await new Promise( setImmediate );
	assert.equal( animations.length, 1 );
	assert.match( animations[ 0 ][ 2 ].transform, /translate\(150px, 240px\)/ );
	assert.equal( animations[ 0 ][ 2 ].opacity, 0 );
	assert.equal( note.removed, true );
	assert.equal( status.textContent, 'Slettet' );
} );

test( 'the bin lists notes safely and restores an authorized note', async () => {
	const board = createBoard( ( data ) => data.action === 'notater_trash'
		? { success: true, data: { notes: [
			{ id: 8, title: '<img src=x>', can_restore: true },
			{ id: 9, title: 'Låst notat', can_restore: false },
		] } }
		: { success: true }, false, true );
	board.trash.listeners.click();
	await new Promise( setImmediate );
	assert.equal( board.trashDialog.open, true );
	assert.equal( board.trashList.appended.length, 2 );
	assert.equal( board.trashList.appended[ 0 ].appended[ 0 ].textContent, '<img src=x>' );
	assert.equal( board.trashList.appended[ 1 ].appended[ 1 ].textContent, 'Låst' );
	board.trashList.appended[ 0 ].appended[ 1 ].listeners.click();
	await new Promise( setImmediate );
	assert.equal( board.requests[ 1 ].action, 'notater_restore' );
	assert.equal( board.requests[ 1 ].notater_id, '8' );
	assert.equal( board.requests[ 1 ].notater_trash_nonce, 'nonce' );
	assert.equal( board.wasReloaded(), true );
} );

test( 'the bin reports read and restore failures without reloading', async () => {
	const unreadable = createBoard( { success: false, data: { message: 'Ingen adgang' } }, false, true );
	unreadable.trash.listeners.click();
	await new Promise( setImmediate );
	assert.equal( unreadable.trashStatus.textContent, 'Ingen adgang' );
	const board = createBoard( ( data ) => data.action === 'notater_trash'
		? { success: true, data: { notes: [ { id: 1, title: 'Test', can_restore: true } ] } }
		: { success: false, data: { message: 'Kan ikke gendanne' } }, false, true );
	board.trash.listeners.click();
	await new Promise( setImmediate );
	const button = board.trashList.appended[ 0 ].appended[ 1 ];
	button.listeners.click();
	await new Promise( setImmediate );
	assert.equal( board.trashStatus.textContent, 'Kan ikke gendanne' );
	assert.equal( button.disabled, false );
	assert.equal( board.wasReloaded(), false );
} );

test( 'an uncertain restoration cannot be retried without refreshing the bin', async () => {
	const board = createBoard( ( data ) => {
		if ( data.action === 'notater_trash' ) {
			return { success: true, data: { notes: [ { id: 1, title: 'Test', can_restore: true } ] } };
		}
		throw new Error( 'Network disconnected' );
	}, false, true );
	board.trash.listeners.click();
	await new Promise( setImmediate );
	const button = board.trashList.appended[ 0 ].appended[ 1 ];
	button.listeners.click();
	await new Promise( setImmediate );
	assert.equal( board.trashStatus.textContent, 'Kontrollér' );
	assert.equal( button.disabled, true );
	assert.equal( board.wasReloaded(), false );
} );

test( 'a failed deletion returns the note without animating it', async () => {
	const { note, handle, trash, animations, status } = createBoard( { success: false, data: { message: 'Ingen adgang' } } );
	note.style.translate = '10px 20px';
	handle.listeners.click();
	await trash.listeners.click();
	await new Promise( setImmediate );
	assert.equal( note.removed, undefined );
	assert.equal( note.style.translate, '' );
	assert.equal( animations.length, 0 );
	assert.equal( status.textContent, 'Ingen adgang' );
} );

test( 'reduced motion deletes without movement', async () => {
	const { note, handle, trash, animations } = createBoard( { success: true }, true );
	handle.listeners.click();
	await trash.listeners.click();
	await new Promise( setImmediate );
	assert.equal( animations.length, 0 );
	assert.equal( note.removed, true );
} );

test( 'dragging can begin anywhere on the note without triggering its click', () => {
	const { note } = createBoard( { success: true } );
	let captured = false;
	const child = { setPointerCapture: () => { captured = true; } };
	note.listeners.pointerdown( { isPrimary: true, pointerType: 'touch', pointerId: 7, clientX: 10, clientY: 20, target: child } );
	note.listeners.pointermove( { pointerId: 7, clientX: 40, clientY: 70 } );
	assert.equal( captured, true );
	assert.equal( note.style.translate, '30px 50px' );
	note.listeners.pointermove( { pointerId: 7, clientX: 500, clientY: 500 } );
	note.listeners.pointerup( { pointerId: 7 } );
	let prevented = false;
	let stopped = false;
	note.listeners.click( { preventDefault: () => { prevented = true; }, stopImmediatePropagation: () => { stopped = true; } } );
	assert.equal( prevented && stopped, true );
	assert.equal( note.style.translate, '' );
} );

test( 'packing moves notes together and up and saves the shared positions', async () => {
	const board = createBoard( { success: true }, false, false, {
		position: { positionX: '5000', positionY: '600' },
		others: [ { id: '8', left: 0, top: 900, width: 350, height: 80, position: { positionX: '0', positionY: '900' } } ],
	} );
	await board.packButton.listeners.click();
	const saved = JSON.parse( board.requests[ 0 ].notater_positions );
	assert.deepEqual( [ saved[0].id, saved[0].x, saved[0].y ], [ '7', 0, 0 ] );
	assert.equal( saved[1].id, '8' );
	assert.equal( saved[1].x, 0 );
	assert.ok( saved[1].y >= 72 && saved[1].y < 80, 'Packed notes should overlap by no more than 10%.' );
	assert.equal( board.packButton.disabled, false );
} );

test( 'packing sorts calendar notes chronologically without backfilling ahead of an earlier event', async () => {
	const board = createBoard( { success: true }, false, false, {
		eventStart: 1798848000,
		position: { positionX: '0', positionY: '100' },
		others: [
			{ id: '8', left: 0, top: 200, width: 350, height: 80, eventStart: 1798761600, position: { positionX: '0', positionY: '200' } },
			{ id: '9', left: 0, top: 300, width: 100, height: 80, eventStart: 1798675200, position: { positionX: '0', positionY: '300' } },
		],
	} );
	await board.packButton.listeners.click();
	const saved = JSON.parse( board.requests[ 0 ].notater_positions );
	const byId = Object.fromEntries( saved.map( ( item ) => [ item.id, item ] ) );
	assert.deepEqual( [ byId['9'].x, byId['9'].y ], [ 0, 0 ] );
	assert.equal( byId['8'].x, 0 );
	assert.ok( byId['8'].y >= 72 && byId['8'].y < 80 );
	assert.equal( byId['7'].x, 0 );
	assert.ok( byId['7'].y > byId['8'].y && byId['7'].y < 160 );
} );

test( 'packing keeps non-calendar notes in their existing relative order', async () => {
	const board = createBoard( { success: true }, false, false, {
		eventStart: 1798848000,
		position: { positionX: '0', positionY: '100' },
		others: [
			{ id: '8', left: 0, top: 200, width: 100, height: 80, position: { positionX: '0', positionY: '200' } },
			{ id: '9', left: 0, top: 300, width: 100, height: 80, eventStart: 1798675200, position: { positionX: '0', positionY: '300' } },
			{ id: '10', left: 0, top: 400, width: 100, height: 80, position: { positionX: '0', positionY: '400' } },
		],
	} );
	await board.packButton.listeners.click();
	const saved = JSON.parse( board.requests[ 0 ].notater_positions );
	const byId = Object.fromEntries( saved.map( ( item ) => [ item.id, item ] ) );
	assert.deepEqual( [ byId['9'].x, byId['9'].y ], [ 0, 0 ] );
	assert.ok( byId['8'].x > byId['9'].x && byId['7'].x > byId['8'].x && byId['10'].x > byId['7'].x );
	assert.deepEqual( [ byId['8'].y, byId['7'].y, byId['10'].y ], [ 0, 0, 0 ] );
} );

test( 'packing respects ten percent for mixed sizes and rotated bounds on phone and desktop', async () => {
	for ( const boardWidth of [ 180, 400 ] ) {
		const board = createBoard( { success: true }, false, false, {
			boardWidth,
			rectWidth: 104,
			rectHeight: 84,
			others: [
				{ id: '8', left: 0, top: 200, width: 150, height: 120, rectWidth: 156, rectHeight: 126 },
				{ id: '9', left: 0, top: 400, width: 80, height: 70, rectWidth: 84, rectHeight: 74 },
				{ id: '10', left: 0, top: 600, width: 130, height: 60, rectWidth: 134, rectHeight: 64 },
			],
		} );
		await board.packButton.listeners.click();
		assert.equal( board.requests.length, 1 );
		const saved = JSON.parse( board.requests[ 0 ].notater_positions );
		const notes = [ board.note, ...board.others ];
		const rectangles = saved.map( ( position, index ) => {
			const note = notes[ index ];
			return {
				left: Math.max( 0, boardWidth - note.offsetWidth ) * position.x / 10000 + ( note.offsetWidth - note.rect.width ) / 2,
				top: position.y + ( note.offsetHeight - note.rect.height ) / 2,
				width: note.rect.width,
				height: note.rect.height,
				area: note.offsetWidth * note.offsetHeight,
			};
		} );
		let hasOverlap = false;
		for ( let i = 0; i < rectangles.length; i++ ) {
			for ( let j = 0; j < i; j++ ) {
				const a = rectangles[ i ];
				const b = rectangles[ j ];
				const width = Math.max( 0, Math.min( a.left + a.width, b.left + b.width ) - Math.max( a.left, b.left ) );
				const height = Math.max( 0, Math.min( a.top + a.height, b.top + b.height ) - Math.max( a.top, b.top ) );
				const overlap = width * height;
				hasOverlap ||= overlap > 0;
				assert.ok( overlap <= Math.min( a.area, b.area ) * 0.1, `Overlap exceeds 10% at width ${ boardWidth }` );
			}
		}
		assert.ok( hasOverlap, `Packing should allow overlap at width ${ boardWidth }` );
		const translations = notes.map( ( note ) => note.style.translate );
		board.windowListeners.resize();
		assert.deepEqual( notes.map( ( note ) => note.style.translate ), translations, 'Reconciliation must preserve a valid packed layout.' );
	}
} );

test( 'dragging onto the board saves a shared position', async () => {
	const board = createBoard( { success: true } );
	const target = { setPointerCapture() {} };
	board.note.listeners.pointerdown( { isPrimary: true, pointerType: 'touch', pointerId: 1, clientX: 30, clientY: 50, target } );
	board.note.listeners.pointermove( { pointerId: 1, clientX: 130, clientY: 150 } );
	board.note.listeners.pointerup( { pointerId: 1 } );
	await new Promise( setImmediate );
	assert.equal( board.requests[ 0 ].action, 'notater_move' );
	assert.equal( board.requests[ 0 ].notater_move_nonce, 'move-nonce' );
	const position = JSON.parse( board.requests[ 0 ].notater_positions )[ 0 ];
	assert.equal( position.id, '7' );
	assert.equal( position.x, 4000 );
	assert.equal( position.y, 140 );
	assert.equal( position.old_layer, 0 );
	assert.equal( position.layer, 1 );
	assert.equal( board.note.style.translate, '100px 100px' );
	assert.equal( board.status.textContent, '' );
	assert.equal( board.moveAnnouncement.textContent, 'Placeringen er gemt.' );
} );

test( 'the existing back note moves only enough to respect ten percent of its own area', async () => {
	const board = createBoard( { success: true }, false, false, {
		primaryLast: true,
		others: [ { id: '8', left: 120, top: 40, width: 200, height: 80 } ],
	} );
	const target = { setPointerCapture() {} };
	board.note.listeners.pointerdown( { isPrimary: true, pointerType: 'touch', pointerId: 1, clientX: 30, clientY: 50, target } );
	board.note.listeners.pointermove( { pointerId: 1, clientX: 130, clientY: 50 } );
	board.note.listeners.pointerup( { pointerId: 1 } );
	await new Promise( setImmediate );
	const positions = JSON.parse( board.requests[ 0 ].notater_positions );
	const moved = positions.find( ( item ) => item.id === '7' );
	const back = positions.find( ( item ) => item.id === '8' );
	const overlap = 100 * Math.max( 0, moved.y + 80 - back.y );
	assert.equal( moved.y, 40 );
	assert.ok( overlap <= 0.1 * 200 * 80 );
	assert.ok( overlap > 0.1 * 100 * 80, 'The threshold must use the back note, not the smaller note.' );
	assert.match( board.others[ 0 ].style.translate, /px 65px$/ );
} );

test( 'dragging a back note promotes it before applying the overlap threshold', async () => {
	const board = createBoard( { success: true }, false, false, {
		others: [ { id: '8', left: 120, top: 40, width: 200, height: 80 } ],
	} );
	const target = { setPointerCapture() {} };
	board.note.listeners.pointerdown( { isPrimary: true, pointerType: 'touch', pointerId: 1, clientX: 30, clientY: 50, target } );
	board.note.listeners.pointermove( { pointerId: 1, clientX: 130, clientY: 50 } );
	board.note.listeners.pointerup( { pointerId: 1 } );
	await new Promise( setImmediate );
	const positions = JSON.parse( board.requests[ 0 ].notater_positions );
	const moved = positions.find( ( item ) => item.id === '7' );
	const back = positions.find( ( item ) => item.id === '8' );
	const overlap = 100 * Math.max( 0, 120 - back.y );
	assert.equal( moved.layer, 1 );
	assert.equal( back.layer, 0 );
	assert.ok( overlap <= 0.1 * 200 * 80 );
	assert.ok( overlap > 0.1 * 100 * 80 );
} );

test( 'exactly ten percent overlap is allowed, but a larger overlap moves the existing note', async () => {
	async function dropAt( top ) {
		const board = createBoard( { success: true }, false, false, {
			primaryLast: true,
			others: [ { id: '8', left: 120, top, width: 100, height: 80 } ],
		} );
		const target = { setPointerCapture() {} };
		board.note.listeners.pointerdown( { isPrimary: true, pointerType: 'touch', pointerId: 1, clientX: 30, clientY: 50, target } );
		board.note.listeners.pointermove( { pointerId: 1, clientX: 130, clientY: 50 } );
		board.note.listeners.pointerup( { pointerId: 1 } );
		await new Promise( setImmediate );
		return JSON.parse( board.requests[ 0 ].notater_positions ).find( ( item ) => item.id === '8' );
	}
	assert.equal( ( await dropAt( 112 ) ).y, null );
	assert.ok( ( await dropAt( 111 ) ).y >= 112 );
} );

test( 'overlapping notes cascade and a failed save restores every position', async () => {
	const board = createBoard( { success: false, data: { message: 'Kan ikke gemme' } }, false, false, {
		primaryLast: true,
		others: [
			{ id: '8', left: 120, top: 40, width: 100, height: 80 },
			{ id: '9', left: 120, top: 130, width: 100, height: 80 },
		],
	} );
	const target = { setPointerCapture() {} };
	board.note.listeners.pointerdown( { isPrimary: true, pointerType: 'touch', pointerId: 1, clientX: 30, clientY: 50, target } );
	board.note.listeners.pointermove( { pointerId: 1, clientX: 130, clientY: 50 } );
	board.note.listeners.pointerup( { pointerId: 1 } );
	await new Promise( setImmediate );
	const positions = JSON.parse( board.requests[ 0 ].notater_positions );
	const y8 = positions.find( ( item ) => item.id === '8' ).y;
	const y9 = positions.find( ( item ) => item.id === '9' ).y;
	assert.ok( y8 >= 112 );
	assert.ok( y9 >= y8 + 72 );
	assert.equal( board.note.style.translate, '' );
	assert.equal( board.note.style[ '--notater-note-layer' ], '0' );
	assert.equal( board.others[ 0 ].style.translate, '' );
	assert.equal( board.others[ 1 ].style.translate, '' );
	assert.equal( board.status.textContent, 'Kan ikke gemme' );
} );

test( 'a moved note rises above saved layers and keeps its layer after resizing', async () => {
	const board = createBoard( { success: true }, false, false, {
		layer: '2',
		others: [ { id: '8', left: 250, top: 40, width: 100, height: 80, layer: '9' } ],
	} );
	assert.equal( board.note.style[ '--notater-note-layer' ], '2' );
	const target = { setPointerCapture() {} };
	board.note.listeners.pointerdown( { isPrimary: true, pointerType: 'touch', pointerId: 1, clientX: 30, clientY: 50, target } );
	board.note.listeners.pointermove( { pointerId: 1, clientX: 80, clientY: 130 } );
	board.note.listeners.pointerup( { pointerId: 1 } );
	await new Promise( setImmediate );
	const moved = JSON.parse( board.requests[ 0 ].notater_positions ).find( ( item ) => item.id === '7' );
	assert.equal( moved.old_layer, 2 );
	assert.equal( moved.layer, 10 );
	assert.equal( board.note.style[ '--notater-note-layer' ], '10' );
	board.windowListeners.resize();
	assert.equal( board.note.style[ '--notater-note-layer' ], '10' );
} );

test( 'layer values are compacted before reaching the browser stacking limit', async () => {
	const board = createBoard( { success: true }, false, false, {
		others: [ { id: '8', left: 250, top: 40, width: 100, height: 80, layer: '2147483646' } ],
	} );
	const target = { setPointerCapture() {} };
	board.note.listeners.pointerdown( { isPrimary: true, pointerType: 'touch', pointerId: 1, clientX: 30, clientY: 50, target } );
	board.note.listeners.pointermove( { pointerId: 1, clientX: 80, clientY: 130 } );
	board.note.listeners.pointerup( { pointerId: 1 } );
	await new Promise( setImmediate );
	const positions = JSON.parse( board.requests[ 0 ].notater_positions );
	assert.equal( positions.find( ( item ) => item.id === '7' ).layer, 3 );
	assert.equal( positions.find( ( item ) => item.id === '8' ).layer, 2 );
	assert.equal( board.others[ 0 ].style[ '--notater-note-layer' ], '2' );
} );

test( 'narrow screens resolve existing overlaps without overwriting shared positions', () => {
	const board = createBoard( { success: true }, false, false, {
		position: { positionX: '0', positionY: '40' },
		others: [ { id: '8', left: 120, top: 40, width: 100, height: 80, position: { positionX: '10000', positionY: '40' } } ],
	} );
	board.list.clientWidth = 100;
	board.windowListeners.resize();
	assert.match( board.others[ 0 ].style.translate, /px 73px$/ );
	assert.equal( board.requests.length, 0 );
} );

test( 'a move is rejected without saving if displaced notes cannot fit', () => {
	const board = createBoard( { success: true }, false, false, {
		position: { positionX: '0', positionY: '9990' },
		others: [ { id: '8', left: 120, top: 40, width: 100, height: 80, position: { positionX: '4000', positionY: '9990' } } ],
	} );
	board.moveButton.listeners.click();
	for ( let i = 0; i < 3; i++ ) {
		board.moveButton.listeners.keydown( { key: 'ArrowRight', preventDefault() {} } );
	}
	board.moveButton.listeners.click();
	assert.equal( board.requests.length, 0 );
	assert.equal( board.status.textContent, 'Ingen plads' );
	assert.match( board.note.style.translate, /^-20px / );
} );

test( 'saved positions adapt to screen width and failed moves are reverted', async () => {
	const board = createBoard( { success: false, data: { message: 'Kan ikke gemme' } }, false, false, { position: { positionX: '5000', positionY: '200' } } );
	assert.equal( board.note.style.translate, '130px 160px' );
	board.list.clientWidth = 200;
	board.windowListeners.resize();
	assert.equal( board.note.style.translate, '30px 160px' );
	const target = { setPointerCapture() {} };
	board.note.listeners.pointerdown( { isPrimary: true, pointerType: 'touch', pointerId: 1, clientX: 70, clientY: 210, target } );
	board.note.listeners.pointermove( { pointerId: 1, clientX: 90, clientY: 240 } );
	board.note.listeners.pointerup( { pointerId: 1 } );
	await new Promise( setImmediate );
	assert.equal( board.note.style.translate, '30px 160px' );
	assert.equal( board.status.textContent, 'Kan ikke gemme' );
	assert.equal( board.moveButton.disabled, false );
} );

test( 'an uncertain move prevents further changes until reload', async () => {
	const board = createBoard( () => { throw new Error( 'Network disconnected' ); } );
	const target = { setPointerCapture() {} };
	board.note.listeners.pointerdown( { isPrimary: true, pointerType: 'touch', pointerId: 1, clientX: 30, clientY: 50, target } );
	board.note.listeners.pointermove( { pointerId: 1, clientX: 130, clientY: 150 } );
	board.note.listeners.pointerup( { pointerId: 1 } );
	await new Promise( setImmediate );
	assert.equal( board.status.textContent, 'Usikker placering' );
	assert.equal( board.moveButton.disabled, true );
	assert.equal( board.handle.disabled, true );
} );

test( 'a conflicting shared update restores positions and requires a reload', async () => {
	const board = createBoard( { success: false, data: { code: 'notater_move_conflict', message: 'Genindlæs tavlen' } }, false, true );
	const target = { setPointerCapture() {} };
	board.note.listeners.pointerdown( { isPrimary: true, pointerType: 'touch', pointerId: 1, clientX: 30, clientY: 50, target } );
	board.note.listeners.pointermove( { pointerId: 1, clientX: 130, clientY: 150 } );
	board.note.listeners.pointerup( { pointerId: 1 } );
	await new Promise( setImmediate );
	assert.equal( board.note.style.translate, '' );
	assert.equal( board.moveButton.disabled, true );
	board.trash.listeners.click();
	assert.equal( board.status.textContent, 'Genindlæs tavlen' );
	assert.equal( board.trashDialog.open, undefined );
} );

test( 'moving vertically on a narrow board preserves the shared horizontal position', async () => {
	const board = createBoard( { success: true }, false, false, { position: { positionX: '7500', positionY: '200' } } );
	board.list.clientWidth = 100;
	board.windowListeners.resize();
	board.moveButton.listeners.click();
	board.moveButton.listeners.keydown( { key: 'ArrowDown', preventDefault() {} } );
	board.moveButton.listeners.click();
	await new Promise( setImmediate );
	const position = JSON.parse( board.requests[ 0 ].notater_positions )[ 0 ];
	assert.equal( position.x, 7500 );
	assert.equal( position.y, 216 );
} );

test( 'keyboard movement can be saved or cancelled', async () => {
	const board = createBoard( { success: true } );
	board.moveButton.listeners.click();
	board.moveButton.listeners.keydown( { key: 'ArrowDown', preventDefault() {} } );
	board.moveButton.listeners.click();
	await new Promise( setImmediate );
	assert.equal( JSON.parse( board.requests[ 0 ].notater_positions )[ 0 ].y, 56 );
	assert.equal( board.status.textContent, '' );
	assert.equal( board.moveAnnouncement.textContent, 'Placeringen er gemt.' );
	board.moveButton.listeners.click();
	board.moveButton.listeners.keydown( { key: 'ArrowDown', preventDefault() {} } );
	board.moveButton.listeners.keydown( { key: 'Escape', preventDefault() {} } );
	assert.ok( Math.abs( parseFloat( board.note.style.translate ) ) < 0.1 );
	assert.match( board.note.style.translate, / 16px$/ );
	assert.equal( board.requests.length, 1 );
} );

test( 'a locked note can move but cannot be dropped into the bin by another user', async () => {
	const board = createBoard( { success: true }, false, false, { locked: true } );
	const target = { setPointerCapture() {} };
	board.note.listeners.pointerdown( { isPrimary: true, pointerType: 'touch', pointerId: 1, clientX: 30, clientY: 50, target } );
	board.note.listeners.pointermove( { pointerId: 1, clientX: 210, clientY: 310 } );
	board.note.listeners.pointerup( { pointerId: 1 } );
	assert.equal( board.requests.length, 0 );
	assert.equal( board.status.textContent, 'Låst' );
	assert.equal( board.note.style.translate, '' );
	board.note.listeners.pointerdown( { isPrimary: true, pointerType: 'touch', pointerId: 2, clientX: 30, clientY: 50, target } );
	board.note.listeners.pointermove( { pointerId: 2, clientX: 100, clientY: 120 } );
	board.note.listeners.pointerup( { pointerId: 2 } );
	await new Promise( setImmediate );
	assert.equal( board.requests[ 0 ].action, 'notater_move' );
} );

test( 'a live calendar note moves but cannot be deleted', async () => {
	const id = 'e' + 'a'.repeat( 64 );
	const board = createBoard( { success: true }, false, false, { locked: true, live: true, id } );
	const target = { setPointerCapture() {} };
	board.note.listeners.pointerdown( { isPrimary: true, pointerType: 'touch', pointerId: 1, clientX: 30, clientY: 50, target } );
	board.note.listeners.pointermove( { pointerId: 1, clientX: 210, clientY: 310 } );
	board.note.listeners.pointerup( { pointerId: 1 } );
	assert.equal( board.requests.length, 0 );
	assert.equal( board.status.textContent, 'Automatisk' );
	board.note.listeners.pointerdown( { isPrimary: true, pointerType: 'touch', pointerId: 2, clientX: 30, clientY: 50, target } );
	board.note.listeners.pointermove( { pointerId: 2, clientX: 100, clientY: 120 } );
	board.note.listeners.pointerup( { pointerId: 2 } );
	await new Promise( setImmediate );
	assert.equal( JSON.parse( board.requests[ 0 ].notater_positions )[ 0 ].id, id );
	assert.equal( board.requests[ 0 ].action, 'notater_move' );
} );
