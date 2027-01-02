const assert = require( 'node:assert/strict' );
const fs = require( 'node:fs' );
const path = require( 'node:path' );
const test = require( 'node:test' );
const vm = require( 'node:vm' );

class TestAnimation {
	constructor( frames ) {
		this.frames = frames;
		this.playState = 'running';
		this.finished = new Promise( ( resolve, reject ) => {
			this.resolve = resolve;
			this.reject = reject;
		} );
	}

	finish() {
		this.playState = 'finished';
		this.resolve();
	}

	cancel() {
		if ( this.playState === 'running' ) {
			this.playState = 'idle';
			this.reject( new Error( 'Animation cancelled' ) );
		}
	}
}

class TestElement {
	constructor() {
		this.style = { setProperty( name, value ) { this[ name ] = value; } };
		this.dataset = {};
		this.children = {};
		this.listeners = {};
		this.animations = [];
		this.textContent = '';
		this.offsetWidth = 300;
		this.offsetHeight = 350;
		this.open = false;
	}

	querySelector( selector ) {
		return this.children[ selector ] || null;
	}

	addEventListener( event, callback ) {
		this.listeners[ event ] = callback;
	}

	animate( frames ) {
		const animation = new TestAnimation( frames );
		this.animations.push( animation );
		return animation;
	}

	getAnimations() {
		return this.animations.filter( ( animation ) => animation.playState === 'running' );
	}

	getBoundingClientRect() {
		return { left: 20, top: 20, right: 140, bottom: 140, width: 120, height: 120 };
	}

	showModal() {
		this.open = true;
	}

	close() {
		this.open = false;
	}
}

function createBoard( reducedMotion ) {
	const board = new TestElement();
	const note = new TestElement();
	const dialog = new TestElement();
	const paper = new TestElement();
	const front = new TestElement();
	const back = new TestElement();
	const magnet = new TestElement();
	const button = new TestElement();
	const closeButton = new TestElement();
	const noteTitle = new TestElement();
	const noteContent = new TestElement();
	const noteAuthor = new TestElement();
	const details = new TestElement();
	noteTitle.textContent = 'Indkøb';
	noteContent.textContent = 'Mælk';
	noteAuthor.textContent = 'Anna';
	note.children = {
		'.notater-note__open': button,
		'.notater-note__details': details,
		'.notater-magnet': magnet,
		'.notater-note__title': noteTitle,
		'.notater-note__content': noteContent,
		'.notater-note__author': noteAuthor,
	};
	dialog.children = {
		'.notater-dialog__paper': paper,
		'.notater-dialog__front': front,
		'.notater-dialog__back': back,
		'.notater-dialog__front-title': new TestElement(),
		'.notater-dialog__front-author': new TestElement(),
		'.notater-dialog__back-title': new TestElement(),
		'.notater-dialog__content': new TestElement(),
		'.notater-dialog__back-author': new TestElement(),
		'.notater-dialog__close': closeButton,
	};
	board.children[ '.notater-dialog' ] = dialog;
	board.querySelectorAll = () => [ note ];
	const document = { querySelectorAll: () => [ board ] };
	const window = {
		innerWidth: 375,
		innerHeight: 812,
		matchMedia: () => ( { matches: reducedMotion } ),
		getComputedStyle: () => ( { backgroundColor: 'yellow' } ),
		addEventListener: () => {},
	};
	const script = fs.readFileSync( path.join( __dirname, '..', 'assets', 'js', 'notater.js' ), 'utf8' );
	vm.runInNewContext( script, { document, window } );
	return { note, button, closeButton, dialog, front, back, magnet, paper };
}

test( 'calendar foreground and background follow the note and reset for other notes', () => {
	const { note, button, closeButton, dialog, front, back } = createBoard( true );
	note.dataset.notaterForeground = '#ffffff';
	button.listeners.click();
	assert.equal( front.style.backgroundColor, 'yellow' );
	assert.equal( back.style.backgroundColor, 'yellow' );
	assert.equal( dialog.style[ '--notater-dialog-foreground' ], '#ffffff' );
	assert.equal( back.style.backgroundImage, 'none' );
	closeButton.listeners.click();
	delete note.dataset.notaterForeground;
	button.listeners.click();
	assert.equal( dialog.style[ '--notater-dialog-foreground' ], '' );
	assert.equal( back.style.backgroundImage, '' );
} );

test( 'magnet is removed before the note turns and returns after it turns back', async () => {
	const { button, closeButton, dialog, magnet, paper } = createBoard( false );
	button.listeners.click();
	button.listeners.click();
	assert.equal( magnet.animations.length, 1 );
	assert.equal( dialog.open, false );

	magnet.animations[ 0 ].finish();
	await Promise.resolve();
	assert.equal( magnet.style.visibility, 'hidden' );
	assert.equal( dialog.open, true );
	assert.equal( dialog.children[ '.notater-dialog__content' ].textContent, 'Mælk' );
	assert.equal( dialog.children[ '.notater-dialog__front-title' ].textContent, 'Indkøb' );
	assert.equal( paper.animations[ 0 ].frames[ 0 ].transform, 'rotateY(0deg)' );
	assert.equal( paper.animations[ 0 ].frames[ 1 ].transform, 'rotateY(180deg)' );
	dialog.animations[ 0 ].finish();
	paper.animations[ 0 ].finish();
	await new Promise( setImmediate );

	closeButton.listeners.click();
	assert.equal( paper.animations[ 1 ].frames[ 0 ].transform, 'rotateY(180deg)' );
	assert.equal( paper.animations[ 1 ].frames[ 1 ].transform, 'rotateY(0deg)' );
	dialog.animations[ 1 ].finish();
	paper.animations[ 1 ].finish();
	await new Promise( setImmediate );
	assert.equal( dialog.open, false );
	assert.equal( magnet.animations.length, 2 );
	magnet.animations[ 1 ].finish();
	await Promise.resolve();
	assert.equal( magnet.style.visibility, '' );
	button.listeners.click();
	assert.equal( magnet.animations.length, 3 );
} );

test( 'reduced motion opens and closes without animation', () => {
	const { button, closeButton, dialog, magnet, paper } = createBoard( true );
	button.listeners.click();
	assert.equal( dialog.open, true );
	assert.equal( magnet.style.visibility, 'hidden' );
	assert.equal( magnet.animations.length, 0 );
	closeButton.listeners.click();
	assert.equal( dialog.open, false );
	assert.equal( magnet.style.visibility, '' );
	assert.equal( dialog.animations.length, 0 );
	assert.equal( paper.animations.length, 0 );
} );

test( 'closing during the opening turn still restores the magnet', async () => {
	const { button, closeButton, dialog, magnet, paper } = createBoard( false );
	button.listeners.click();
	magnet.animations[ 0 ].finish();
	await Promise.resolve();
	closeButton.listeners.click();
	dialog.animations[ 1 ].finish();
	paper.animations[ 1 ].finish();
	await new Promise( setImmediate );
	assert.equal( dialog.open, false );
	magnet.animations[ 1 ].finish();
	await Promise.resolve();
	assert.equal( magnet.style.visibility, '' );
} );
