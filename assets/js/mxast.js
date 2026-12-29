/**
 * MX AutoSearchTyper: types example searches into the search field's placeholder.
 * The field's value is never written: nothing reaches a search unless the visitor types or accepts it.
 */
( function ( w, d ) {
	'use strict';

	var CURSORS = { bar: '|', block: '█', underline: '_', none: '' };
	var GA_NAMES = { focus: 'ast_focus', submit: 'ast_submit', phrase_click: 'ast_phrase_click', zero: 'ast_zero_results' };
	var HINT = '  \u2192'; // Shown after the suggested phrase in a focused field: it can be accepted (← in right-to-left).
	var tabbed = false; // The last key was Tab: a focus that follows is the visitor's, not the theme's.
	var pressed = null; // What the visitor last pressed with a pointer.
	var entered = false; // The visitor has been in a field: no animation again on this page, also in a field the theme puts in its place.
	var typers = []; // Of the fields on the page.
	/** The visitor went into a field: the others stop at once, this one when it is left (its suggestion stays until then). */
	function enter( t ) {
		entered = true;
		typers.forEach( function ( o ) {
			if ( o !== t ) {
				o.finish();
			}
		} );
	}
	var EMAIL = /\S@\S+\.\S/;

	/** Local storage, or none: blocked cookies and sandboxed frames throw on merely reading window.localStorage. */
	function store() {
		var storage = null;
		try {
			storage = w.localStorage;
		} catch ( e ) {}
		return {
			get: function ( k ) { try { return storage.getItem( 'mxast:' + k ); } catch ( e ) { return null; } },
			set: function ( k, v ) { try { storage.setItem( 'mxast:' + k, String( v ) ); } catch ( e ) {} }
		};
	}

	/** The visitor's date (YYYY-MM-DD): "every new day" starts at their midnight. */
	function localDay( n ) {
		var two = function ( x ) { return ( x < 10 ? '0' : '' ) + x; };
		return n.getFullYear() + '-' + two( n.getMonth() + 1 ) + '-' + two( n.getDate() );
	}

	function shuffled( list, random ) {
		var a = list.slice(), i, j, t;
		for ( i = a.length - 1; i > 0; i-- ) {
			j = Math.floor( random() * ( i + 1 ) );
			t = a[ i ]; a[ i ] = a[ j ]; a[ j ] = t;
		}
		return a;
	}

	/** Loops already shown to this browser, after the configured reset. */
	function loopsDone( c, s, today ) {
		if ( ! ( c.repeat > 0 ) ) {
			return 0;
		}
		if ( 'daily' === c.reset && s.get( 'day' ) !== today ) {
			s.set( 'day', today );
			s.set( 'loops', 0 );
		} else if ( 'save' === c.reset && String( c.savedAt ) !== s.get( 'saved' ) ) {
			s.set( 'saved', c.savedAt );
			s.set( 'loops', 0 );
		}
		return parseInt( s.get( 'loops' ) || '0', 10 ) || 0;
	}

	/**
	 * The animation on one input. env: { setTimeout, clearTimeout, store, reduce, random, today }.
	 * Returns controls for the event handlers (and the tests).
	 */
	function typer( input, c, env ) {
		var order = c.phrases.map( function ( x, i ) { return i; } );
		order = c.shuffle ? shuffled( order, env.random ) : order;
		var phrases = order.map( function ( i ) { return c.phrases[ i ]; } );
		// What accepting each phrase searches: its token values, or '' for a prompt that is only shown.
		var terms = order.map( function ( i ) { return c.terms ? c.terms[ i ] : c.phrases[ i ]; } );
		var original = input.getAttribute( 'placeholder' );
		var cursor = env.reduce ? '' : ( CURSORS[ c.cursor ] || '' );
		var loops = loopsDone( c, env.store, env.today );
		var p = 0, ch = 0, deleting = false, timer = null, blinkTimer = null, cursorOn = true;
		var paused = 0, done = false, shown = false;

		function show( text ) {
			input.setAttribute( 'placeholder', text + ( cursor && cursorOn ? cursor : '' ) );
		}
		function restore() {
			if ( null === original ) {
				input.removeAttribute( 'placeholder' );
			} else {
				input.setAttribute( 'placeholder', original );
			}
		}
		function later( fn, ms ) {
			env.clearTimeout( timer );
			timer = env.setTimeout( fn, ms );
		}
		function finish() {
			done = true;
			env.clearTimeout( timer );
			env.clearTimeout( blinkTimer );
			restore();
			if ( c.cls ) {
				input.classList.remove( c.cls );
			}
		}
		/** After the last phrase of a loop: says whether another follows. Counted in storage only when rounds are limited. */
		function nextLoop() {
			if ( ! ( c.repeat > 0 ) ) {
				return true;
			}
			loops++;
			env.store.set( 'loops', loops );
			return loops < c.repeat;
		}
		function blink() {
			if ( done ) {
				return;
			}
			cursorOn = ! cursorOn;
			if ( ! paused && ch === phrases[ p ].length ) { // The whole phrase waits (deleting starts after the pause).
				show( phrases[ p ] );
			}
			blinkTimer = env.setTimeout( blink, 530 );
		}
		function step() {
			if ( paused || done ) {
				return;
			}
			if ( false === input.isConnected ) { // The theme replaced the field: this typer ends, the new field gets one.
				finish();
				if ( env.gone ) {
					env.gone();
				}
				return;
			}
			var phrase = phrases[ p ];
			if ( env.reduce ) {
				// Reduced motion: one whole phrase that stays (nothing on screen changes by itself); a page view is one round.
				show( phrase );
				if ( ! shown ) {
					shown = true;
					nextLoop();
				}
				return;
			}
			if ( ! deleting ) {
				ch++;
				cursorOn = true;
				show( phrase.slice( 0, ch ) );
				if ( ch >= phrase.length ) {
					deleting = true;
					later( step, c.pause );
					return;
				}
				later( step, c.typing );
				return;
			}
			ch--;
			show( phrase.slice( 0, ch ) );
			if ( ch > 0 ) {
				later( step, c.deleting );
				return;
			}
			deleting = false;
			p = ( p + 1 ) % phrases.length;
			if ( 0 === p ) {
				if ( ! nextLoop() ) {
					finish();
					return;
				}
				later( step, c.loop );
				return;
			}
			later( step, c.typing );
		}

		/** Pauses stack (hover, hidden tab, focus): typing resumes when all are lifted. */
		function pause() {
			paused++;
			env.clearTimeout( timer );
		}
		function resume( delay ) {
			paused = Math.max( 0, paused - 1 );
			if ( ! paused && ! done ) {
				later( step, delay || 0 );
			}
		}

		if ( ! phrases.length || ( c.repeat > 0 && loops >= c.repeat ) ) {
			return null;
		}
		if ( c.cls ) {
			input.classList.add( c.cls );
		}
		if ( c.blink && cursor ) {
			blinkTimer = env.setTimeout( blink, 530 );
		}
		later( step, c.start );

		return {
			pause: pause,
			resume: resume,
			finish: finish,
			/**
			 * Focus: typing pauses until the field is left empty. With suggest the current phrase stays, whole and still,
			 * as a suggestion that can be accepted; otherwise the field shows its own placeholder.
			 */
			focus: function ( suggest ) {
				pause();
				if ( done ) {
					return;
				}
				if ( suggest ) {
					input.setAttribute( 'placeholder', phrases[ p ] + ( terms[ p ] ? ( env.rtl ? '  \u2190' : HINT ) : '' ) );
				} else {
					restore();
				}
			},
			/** What a focused empty field offers to accept ('' for a prompt, or once the rounds are over). */
			suggestion: function () { return done ? '' : terms[ p ]; },
			/** The phrase on show ('' once the animation is over). */
			phrase: function () { return done ? '' : phrases[ p ]; },
			done: function () { return done; }
		};
	}

	/** Search events to GA4 (gtag) or Google Tag Manager (dataLayer), and to the built-in statistics. */
	function reporter( c ) {
		return function ( type, data ) {
			data = data || {};
			if ( c.ga && GA_NAMES[ type ] ) {
				var params = { phrase: data.phrase && ! EMAIL.test( data.phrase ) ? data.phrase : '', set: c.set || '', language: c.lang || '' };
				if ( data.term && ! EMAIL.test( data.term ) ) {
					params.search_term = data.term;
				}
				if ( 'function' === typeof w.gtag ) {
					w.gtag( 'event', GA_NAMES[ type ], params );
				} else if ( w.dataLayer && 'function' === typeof w.dataLayer.push ) {
					params.event = GA_NAMES[ type ];
					w.dataLayer.push( params );
				}
			}
			if ( c.track && c.endpoint && 'zero' !== type ) {
				var body = new w.URLSearchParams( {
					type: type,
					term: data.term || data.phrase || '',
					set: c.set || '',
					lang: c.lang || '',
					page: w.location.pathname
				} );
				if ( 'search' === type ) {
					body.set( 'hits', String( data.hits ) );
					body.set( 'sig', data.sig || '' );
				}
				var sent = false;
				try {
					sent = !! ( w.navigator.sendBeacon && w.navigator.sendBeacon( c.endpoint, body ) );
				} catch ( e ) {}
				if ( ! sent && w.fetch ) {
					w.fetch( c.endpoint, { method: 'POST', body: body, keepalive: true, credentials: 'omit' } ).catch( function () {} );
				}
			}
		};
	}

	/** Whether a visitor can see the field: themes keep hidden copies (mobile menu, full-screen search overlay). */
	function visible( el ) {
		if ( el.checkVisibility ) {
			return el.checkVisibility( { opacityProperty: true, visibilityProperty: true, checkOpacity: true, checkVisibilityCSS: true } ); // Newer and older option names.
		}
		return el.getClientRects().length > 0 && 'hidden' !== w.getComputedStyle( el ).visibility;
	}

	/** A search field of the page: a text field that can be typed into, not the admin bar's own search. */
	function own( el ) {
		return el instanceof w.HTMLInputElement && ( 'search' === el.type || 'text' === el.type ) && ! el.disabled && ! el.readOnly && ! el.closest( '#wpadminbar' );
	}

	/** The first match of the selector a visitor can see, or null: a hidden copy would animate unseen. */
	function findInput( sel ) {
		var list = d.querySelectorAll( sel );
		for ( var i = 0; i < list.length; i++ ) {
			if ( own( list[ i ] ) && visible( list[ i ] ) ) {
				return list[ i ];
			}
		}
		return null;
	}

	/**
	 * No field visible yet: themes open it with a search icon (mobile headers), show it in an overlay or add it
	 * later. The first match that becomes visible, or that gets focus, is used.
	 */
	function whenVisible( sel, use ) {
		var queued = false;
		var mo;
		var done = function ( input ) {
			mo.disconnect();
			d.removeEventListener( 'transitionend', schedule, true );
			d.removeEventListener( 'animationend', schedule, true );
			d.removeEventListener( 'focusin', focusin, true );
			use( input );
		};
		var check = function () {
			queued = false;
			var input = findInput( sel );
			if ( input ) {
				done( input );
			}
		};
		var schedule = function () {
			if ( ! queued ) {
				queued = true;
				w.requestAnimationFrame( check );
			}
		};
		var focusin = function ( e ) {
			if ( e.target.matches && e.target.matches( sel ) && own( e.target ) ) {
				done( e.target );
			}
		};
		mo = new w.MutationObserver( schedule );
		mo.observe( d.documentElement, { childList: true, subtree: true, attributes: true, attributeFilter: [ 'class', 'style', 'hidden', 'open' ] } );
		d.addEventListener( 'transitionend', schedule, true ); // Fade-ins finish after the class change.
		d.addEventListener( 'animationend', schedule, true );
		d.addEventListener( 'focusin', focusin, true );
	}

	/** Rounds used up for today: nothing is typed, the field is still counted and watched. */
	var idle = function () { return ''; };
	var IDLE = { pause: idle, resume: idle, finish: idle, focus: idle, suggestion: idle, phrase: idle };

	/** Types into the field; returns its typer (null when it is typed into already). */
	var attached = w.WeakSet ? new w.WeakSet() : null;
	var current = null; // The field the visitor went into last.
	function attach( input, c, report, gone ) {
		var offs = [];
		var on = function ( target, type, fn, capture ) {
			target.addEventListener( type, fn, capture );
			offs.push( function () {
				target.removeEventListener( type, fn, capture );
			} );
		};
		var ended = false;
		var end = function () { // The theme replaced the field: its listeners go, the new field gets its own.
			if ( ended ) {
				return;
			}
			ended = true;
			offs.forEach( function ( off ) {
				off();
			} );
			if ( current === input ) {
				current = null;
			}
			if ( attached ) {
				attached.delete( input ); // The theme may put this field back later.
			}
			typers.splice( typers.indexOf( t ), 1 );
			input.removeAttribute( 'data-mxast' );
			if ( gone ) {
				gone();
			}
		};
		// Marked in memory, not by the attribute: a copy of the field the theme makes later (sticky header) carries it too.
		if ( attached ? attached.has( input ) : input.getAttribute( 'data-mxast' ) ) {
			return null;
		}
		if ( attached ) {
			attached.add( input );
		}
		input.setAttribute( 'data-mxast', '1' );
		// The placeholder colour while the field is not focused, kept for the focused field (see the plugin's inline style).
		// Unknown when the field is typed into from its focus, or where the browser reports the field's own text colour.
		var ph = w.getComputedStyle( input, '::placeholder' ).color;
		if ( ph && ph !== w.getComputedStyle( input ).color && ! /^transparent$|^rgba\(.*,\s*0\)$/.test( ph ) ) {
			input.style.setProperty( '--mxast-ph', ph );
		}
		// A stable name for screen readers: the changing placeholder is never what names the field.
		if ( ! input.getAttribute( 'aria-label' ) && ! input.getAttribute( 'aria-labelledby' ) && ! ( input.labels && input.labels.length ) ) {
			input.setAttribute( 'aria-label', input.getAttribute( 'placeholder' ) || c.label );
		}
		var reduce = !! ( w.matchMedia && w.matchMedia( '(prefers-reduced-motion: reduce)' ).matches );
		var rtl = 'rtl' === w.getComputedStyle( input ).direction;
		// A field that comes after the visitor was in one does not type: counted and watched only.
		var t = entered ? IDLE : typer( input, c, {
			setTimeout: w.setTimeout.bind( w ),
			clearTimeout: w.clearTimeout.bind( w ),
			store: store(),
			reduce: reduce,
			random: Math.random,
			today: localDay( new Date() ),
			gone: end,
			rtl: rtl
		} ) || IDLE;
		typers.push( t );
		// A field that stands still (stopped, reduced motion) is not stepped, so its replacement is watched for here too.
		if ( w.MutationObserver ) {
			var queued = false;
			var mo = new w.MutationObserver( function () {
				if ( ! queued ) {
					queued = true;
					w.requestAnimationFrame( function () {
						queued = false;
						if ( ! input.isConnected ) {
							t.finish();
							end();
						}
					} );
				}
			} );
			mo.observe( d.documentElement, { childList: true, subtree: true } );
			offs.push( function () {
				mo.disconnect();
			} );
		}
		var focused = false;
		var viaPointer = false;
		var used = false;
		// The phrase on show when the visitor went into the field: the searches sent from it are counted under it, also
		// one typed by the visitor and sent after the field lost the focus.
		var seen = '';
		// Typing stops at the current phrase only when the visitor goes into the field (click, tap, Tab). A field the
		// theme focuses itself (search opened by its icon, autofocus) keeps typing: it is all the visitor sees of it.
		var stopped = false;
		var stop = function () {
			stopped = true;
			seen = seen || t.phrase();
			enter( t );
			t.focus( c.accept );
		};

		on( input, 'focus', function () {
			current = input;
			if ( ! focused ) {
				focused = true;
				report( 'focus', { phrase: t.phrase() } );
			}
			if ( ! stopped && ( viaPointer || tabbed ) ) {
				stop();
			}
		} );
		if ( input.form ) {
			on( input.form, 'submit', function () {
				report( 'submit', { phrase: seen || t.phrase() } );
			} );
		}
		// A product or category picked in a live-search plugin's dropdown opens no results page: counted as a search sent
		// from the field (the one last focused, so copies of the field do not count it again).
		on( d, 'click', function ( e ) {
			if ( c.live && current === input && '' !== input.value && input.matches( c.live.field ) && e.target.closest && e.target.closest( c.live.pick ) ) {
				report( 'submit', { phrase: seen || t.phrase() } );
			}
		}, true );
		if ( d.activeElement === input ) {
			current = input;
			focused = true;
			report( 'focus', { phrase: t.phrase() } );
			if ( tabbed || pressed === input ) {
				stop(); // Taken over from its own focus: the visitor's Tab or tap came before.
			}
		}
		on( input, 'blur', function () {
			if ( d.activeElement === input ) {
				return; // The window lost focus (another app or tab), not the field: the visitor's stop stays.
			}
			viaPointer = false;
			if ( stopped || used || '' !== input.value ) {
				t.finish(); // The visitor has been in the field: the animation does not come back on this page.
			}
			stopped = false;
		} );
		on( input, 'input', function () {
			used = true; // Typed into (also a field the theme focused), even if cleared again.
			seen = seen || t.phrase();
			enter( t );
		} );

		// Accepting the suggestion: Enter (the phone keyboard's Search key too), → or a second click or tap on the field;
		// Tab always moves on. The phrase is written into the field, counted, and searched.
		var offered = function () {
			return c.accept && '' === input.value && t.suggestion();
		};
		// Live-search plugins react to typing; some (Ajax Search Lite) only to keys.
		var typed = function () {
			input.dispatchEvent( new w.Event( 'input', { bubbles: true } ) );
			input.dispatchEvent( new w.KeyboardEvent( 'keyup', { bubbles: true } ) );
		};
		var accept = function ( key ) {
			// The input's own value setter: fields run by a script framework (YITH) see only values set through it.
			Object.getOwnPropertyDescriptor( w.HTMLInputElement.prototype, 'value' ).set.call( input, t.suggestion() );
			typed();
			if ( key ) { // The accepting key's own release would read to them as moving in their list: typed once more after it.
				input.addEventListener( 'keyup', function released( e ) {
					if ( key === e.key ) {
						input.removeEventListener( 'keyup', released );
						typed();
					}
				} );
			}
			report( 'phrase_click', { phrase: seen } ); // Counted under the phrase shown, as its focus and submit; the search is for its value.
			t.finish();
			if ( c.acceptSubmit && input.form && ! ( c.acceptLive && c.live && input.matches( c.live.field ) ) ) { // Live search: their suggestions instead.
				if ( input.form.requestSubmit ) {
					input.form.requestSubmit();
				} else {
					input.form.submit();
				}
			}
		};
		// Only a click accepts: a right click, a long press or a touch that turns into a scroll fires no click.
		var armed = false;
		on( input, 'pointerdown', function ( e ) {
			viaPointer = true;
			armed = d.activeElement === input && stopped && 0 === e.button;
			if ( d.activeElement === input && ! stopped ) {
				stop(); // The first tap into a field the theme focused shows the suggestion; only a second one accepts.
			}
		} );
		on( input, 'pointercancel', function () {
			armed = false; // The touch turned into a scroll.
		} );
		on( input, 'click', function () {
			if ( armed && offered() ) {
				accept();
				input.setSelectionRange( input.value.length, input.value.length );
			}
			armed = false;
		} );
		on( input, 'keydown', function ( e ) {
			if ( offered() && ! e.isComposing && ( ( rtl ? 'ArrowLeft' : 'ArrowRight' ) === e.key || 'Enter' === e.key ) ) {
				e.preventDefault();
				if ( e.repeat ) {
					return; // A held key: showing and accepting are two presses.
				}
				if ( stopped ) {
					accept( e.key );
				} else {
					stop(); // A field the theme focused: the first key shows the whole phrase, only the next one accepts it.
				}
			}
		} );
		if ( c.hover ) {
			// A mouse only: a tap fires an enter with no leave until the next tap elsewhere.
			var over = false;
			on( input, 'pointerenter', function ( e ) {
				if ( 'mouse' === e.pointerType && ! over ) {
					over = true;
					t.pause();
				}
			} );
			on( input, 'pointerleave', function () {
				if ( over ) {
					over = false;
					t.resume();
				}
			} );
		}
		var hidden = !! d.hidden; // Opened in a background tab: waits until it is seen, so no round goes by unseen.
		if ( hidden ) {
			t.pause();
		}
		on( d, 'visibilitychange', function () {
			if ( d.hidden && ! hidden ) {
				hidden = true;
				t.pause();
			} else if ( ! d.hidden && hidden ) {
				hidden = false;
				t.resume();
			}
		} );
		return t;
	}

	function run() {
		var c = w.mxastConfig;
		if ( ! c ) {
			return;
		}
		var report = reporter( c );
		// A search counts once per browser session: reloading, going back or sorting its results is not a new search.
		var again = false;
		var sends = ( c.track && c.endpoint ) || ( c.ga && ( 'function' === typeof w.gtag || !! ( w.dataLayer && w.dataLayer.push ) ) );
		if ( c.search && sends ) {
			try {
				var key = 'mxast:s:' + c.search.sig;
				again = '1' === w.sessionStorage.getItem( key );
				w.sessionStorage.setItem( key, '1' );
			} catch ( e ) {}
		}
		if ( c.search && ! again ) {
			report( 'search', { term: c.search.q, hits: c.search.hits, sig: c.search.sig } );
			if ( 0 === c.search.hits ) {
				report( 'zero', { term: c.search.q } );
			}
		}
		var narrow = w.innerWidth < c.mobileWidth;
		if ( ! c.phrases.length || ( narrow && c.disableMobile ) ) {
			return;
		}
		d.addEventListener( 'keydown', function ( e ) {
			tabbed = 'Tab' === e.key;
		}, true );
		d.addEventListener( 'pointerdown', function ( e ) {
			tabbed = false;
			pressed = e.target;
		}, true );
		try {
			d.querySelector( c.sel );
		} catch ( e ) {
			return; // Invalid selector.
		}
		var placed = []; // [ field, typer, paused because hidden ]
		var watching = false;
		var use = function ( input ) {
			watching = false;
			var entry = [ input, null, false ];
			entry[1] = attach( input, c, report, function () {
				placed.splice( placed.indexOf( entry ), 1 );
				place();
			} );
			if ( entry[1] ) {
				placed.push( entry );
			}
		};
		var place = function () {
			var input = findInput( c.sel );
			if ( input ) {
				use( input );
			} else if ( ! watching ) {
				watching = true;
				whenVisible( c.sel, use );
			}
		};
		place();
		// A resize or a turned device can swap the theme's desktop and mobile search: the typing goes to the field in
		// sight, and a field that went out of sight waits.
		var wait = null;
		w.addEventListener( 'resize', function () {
			w.clearTimeout( wait );
			wait = w.setTimeout( function () {
				var shown = false;
				placed.forEach( function ( p ) {
					var seen = visible( p[0] );
					if ( seen === p[2] ) {
						p[2] = ! seen;
						p[1][ seen ? 'resume' : 'pause' ]();
					}
					shown = shown || seen;
				} );
				if ( ! shown ) {
					place();
				}
			}, 250 );
		} );
	}

	if ( 'object' === typeof module && module.exports ) {
		module.exports = { typer: typer, reporter: reporter, shuffled: shuffled, loopsDone: loopsDone };
		return;
	}
	/** Live preview on the settings screen: the same animation, without counting rounds or statistics. */
	w.mxastPreview = function ( input, c ) {
		return typer( input, c, {
			setTimeout: w.setTimeout.bind( w ),
			clearTimeout: w.clearTimeout.bind( w ),
			store: { get: function () { return null; }, set: function () {} },
			reduce: !! ( w.matchMedia && w.matchMedia( '(prefers-reduced-motion: reduce)' ).matches ),
			random: Math.random,
			today: ''
		} );
	};
	if ( 'loading' === d.readyState ) {
		d.addEventListener( 'DOMContentLoaded', run );
	} else {
		run();
	}
}( typeof window !== 'undefined' ? window : globalThis, typeof document !== 'undefined' ? document : null ) );
