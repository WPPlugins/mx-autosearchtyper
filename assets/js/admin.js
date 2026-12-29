/* MX AutoSearchTyper settings screen: phrase set rows, the "where" choice, finding the field, deleting records. */
( function ( d ) {
	'use strict';
	var list = d.getElementById( 'mxast-sets' );
	var tpl = d.getElementById( 'mxast-set-template' );
	var add = d.getElementById( 'mxast-add-set' );
	var empty = d.querySelector( '.mxast-empty-sets' );
	var showEmpty = function () {
		if ( empty ) {
			empty.hidden = list.children.length > 0;
		}
	};
	/** The set's header: its name and where it applies (page types, then the chosen terms, pages and languages). */
	var summarize = function ( set ) {
		var name = set.querySelector( '.mxast-set-name input' ).value.trim();
		var where = [];
		Array.prototype.forEach.call( set.querySelectorAll( '.mxast-chip input:checked' ), function ( c ) {
			where.push( c.nextElementSibling.textContent );
		} );
		Array.prototype.forEach.call( set.querySelectorAll( '.mxast-rules select' ), function ( s ) {
			var chosen = Array.prototype.filter.call( s.options, function ( o ) { return o.selected; } ).map( function ( o ) { return o.textContent; } );
			if ( chosen.length ) {
				where.push( chosen.slice( 0, 3 ).join( ', ' ) + ( chosen.length > 3 ? ' +' + ( chosen.length - 3 ) : '' ) );
			}
		} );
		if ( set.querySelector( 'input[type="hidden"][name*="[rules]"]' ) ) {
			where.push( list.dataset.kept ); // Kept from before, not shown in the form (see Admin::keep()).
		}
		set.querySelector( '.mxast-set-title' ).textContent = name || list.dataset.untitled;
		set.querySelector( '.mxast-set-where' ).textContent = list.dataset.where.replace( '%s', where.length ? where.join( ' · ' ) : list.dataset.everywhere );
	};
	/** WooCommerce's searchable select where it is loaded; a plain list otherwise. */
	var enhance = function ( set ) {
		var $ = window.jQuery;
		if ( $ && $.fn.selectWoo ) {
			$( set ).find( '.mxast-rules select' ).each( function () {
				var source = this.dataset.source;
				var options = { width: '100%', placeholder: this.dataset.placeholder };
				if ( source ) {
					// Terms and pages are searched on the server: the page holds only the chosen ones.
					options.ajax = {
						url: window.ajaxurl,
						dataType: 'json',
						delay: 250,
						data: function ( p ) {
							return { action: 'mxast_options', nonce: list.dataset.nonce, source: source, q: p.term || '' };
						},
						processResults: function ( r ) {
							return { results: r && r.success ? r.data : [] };
						}
					};
				}
				var s2 = $( this ).selectWoo( options ).on( 'change', function () {
					summarize( set ); // selectWoo announces changes through jQuery only.
				} ).data( 'select2' );
				// selectWoo's search in a multiple select stops the keys its own document handler waits for: ↓, ↑ and
				// Enter would do nothing for keyboard users.
				s2.$container.find( '.select2-search__field' ).on( 'keydown', function ( e ) {
					var action = { 13: 'results:select', 38: 'results:previous', 40: 'results:next' }[ e.which ];
					if ( action && s2.isOpen() ) {
						s2.trigger( action, {} );
						e.preventDefault();
					}
				} );
			} );
		}
		summarize( set );
	};
	var append = function ( html ) {
		list.insertAdjacentHTML( 'beforeend', html );
		enhance( list.lastElementChild );
		return list.lastElementChild;
	};
	if ( list && tpl && add ) {
		Array.prototype.forEach.call( list.children, enhance );
		list.addEventListener( 'input', function ( e ) {
			summarize( e.target.closest( '.mxast-set' ) );
		} );
		list.addEventListener( 'change', function ( e ) {
			summarize( e.target.closest( '.mxast-set' ) );
		} );
		add.addEventListener( 'click', function () {
			var set = append( tpl.innerHTML.replace( /__i__/g, 'n' + Date.now() ) );
			showEmpty();
			set.querySelector( '.mxast-set-name input' ).focus();
		} );
		list.addEventListener( 'click', function ( e ) {
			if ( e.target.classList.contains( 'mxast-remove-set' ) ) {
				e.target.closest( '.mxast-set' ).remove();
				showEmpty();
				add.focus();
			}
		} );
		var examples = d.getElementById( 'mxast-add-examples' );
		if ( examples ) {
			examples.addEventListener( 'click', function () {
				var first = null;
				Array.prototype.forEach.call( d.querySelectorAll( 'template.mxast-example-set' ), function ( t, k ) {
					var set = append( t.innerHTML.replace( /__i__/g, 'e' + Date.now() + k ) );
					first = first || set;
				} );
				showEmpty();
				examples.disabled = true;
				if ( first ) {
					first.querySelector( 'summary' ).focus();
				}
			} );
		}
	}

	// Example phrases written into an empty phrase list (the live preview follows the input event).
	Array.prototype.forEach.call( d.querySelectorAll( '.mxast-use-examples' ), function ( b ) {
		b.addEventListener( 'click', function () {
			var area = d.getElementById( b.dataset.target );
			area.value = b.dataset.lines;
			area.dispatchEvent( new Event( 'input', { bubbles: true } ) );
			area.focus();
			b.closest( 'p' ).remove();
		} );
	} );

	// Import: the chosen (or dropped) file is named and only then can be imported.
	var file = d.getElementById( 'mxast-import-file' );
	var zone = file && file.closest( '.mxast-dropzone' );
	if ( zone ) {
		var label = zone.querySelector( '.mxast-dropzone-file' );
		var submit = d.getElementById( 'mxast-import-submit' );
		var chosen = function () {
			var f = file.files && file.files[ 0 ];
			var large = f && f.size > Number( file.dataset.max ); // Past PHP's post_max_size the server would answer with an empty page.
			label.textContent = f ? ( large ? label.dataset.large : f.name ) : label.dataset.none;
			zone.classList.toggle( 'has-file', !! f && ! large );
			submit.disabled = ! f || large;
		};
		file.addEventListener( 'change', chosen );
		[ 'dragenter', 'dragover' ].forEach( function ( type ) {
			zone.addEventListener( type, function ( e ) {
				e.preventDefault();
				zone.classList.add( 'is-over' );
			} );
		} );
		[ 'dragleave', 'drop' ].forEach( function ( type ) {
			zone.addEventListener( type, function () {
				zone.classList.remove( 'is-over' );
			} );
		} );
		zone.addEventListener( 'drop', function ( e ) {
			e.preventDefault();
			if ( e.dataTransfer && e.dataTransfer.files.length ) {
				file.files = e.dataTransfer.files;
				chosen();
			}
		} );
		chosen();
	}

	var recording = d.getElementById( 'mxast-analytics' );
	var notRecorded = d.getElementById( 'mxast-not-recorded' );
	if ( recording && notRecorded ) {
		var showFilters = function () {
			notRecorded.hidden = ! recording.checked;
		};
		recording.addEventListener( 'change', showFilters );
		showFilters();
	}

	var load = d.getElementById( 'mxast-load' );
	var types = d.querySelector( '.mxast-load-types' );
	if ( load && types ) {
		var toggle = function () {
			types.hidden = 'types' !== load.value;
		};
		load.addEventListener( 'change', toggle );
		toggle();
	}

	/** Search inputs of a page with a selector for each: its ID, else its name and classes. */
	var searchInputs = function ( doc ) {
		var out = [], seen = {};
		Array.prototype.forEach.call( doc.querySelectorAll( 'input' ), function ( el ) {
			var type = ( el.getAttribute( 'type' ) || '' ).toLowerCase();
			var name = el.getAttribute( 'name' ) || '';
			if ( el.closest( '#wpadminbar' ) || [ 'hidden', 'submit', 'button' ].indexOf( type ) >= 0 || ( 'search' !== type && 's' !== name && ! /search/i.test( name ) ) ) {
				return;
			}
			var id = el.getAttribute( 'id' ) || '';
			// The type stays in the selector: the same classes or no attributes at all would also match other forms' fields.
			var sel = /^[A-Za-z][\w-]*$/.test( id ) ? '#' + id : 'input' + ( 'search' === type ? '[type="search"]' : '' ) + ( /^[^"\\]+$/.test( name ) ? '[name="' + name + '"]' : '' ) +
				( el.getAttribute( 'class' ) || '' ).split( /\s+/ ).filter( function ( c ) { return /^[A-Za-z_][\w-]*$/.test( c ); } ).map( function ( c ) { return '.' + c; } ).join( '' );
			if ( 'input' === sel ) {
				return; // Nothing that tells it apart from other forms' fields.
			}
			if ( ! seen[ sel ] ) {
				seen[ sel ] = 1;
				out.push( { selector: sel, placeholder: el.getAttribute( 'placeholder' ) || '' } );
			}
		} );
		return out;
	};

	var detect = d.getElementById( 'mxast-detect' );
	var result = d.getElementById( 'mxast-detect-result' );
	if ( detect && result ) {
		var use = function ( cls, label, value ) {
			var b = d.createElement( 'button' );
			b.type = 'button';
			b.className = cls;
			b.textContent = label;
			b.addEventListener( 'click', function () {
				d.getElementById( 'mxast-selector' ).value = value;
			} );
			return b;
		};
		var show = function ( items ) {
			result.textContent = '';
			if ( ! items.length ) {
				result.textContent = detect.dataset.none;
				return;
			}
			var ul = d.createElement( 'ul' );
			items.forEach( function ( item ) {
				var li = d.createElement( 'li' );
				var code = d.createElement( 'code' );
				code.textContent = item.selector;
				li.appendChild( code );
				if ( item.placeholder ) {
					li.appendChild( d.createTextNode( ' “' + item.placeholder + '”' ) );
				}
				if ( items.length > 1 ) {
					li.appendChild( d.createTextNode( ' ' ) );
					li.appendChild( use( 'button-link', detect.dataset.one, item.selector ) );
				}
				ul.appendChild( li );
			} );
			result.appendChild( ul );
			// All of them: the page types into whichever is visible (desktop or mobile search).
			result.appendChild( use( 'button mxast-button', detect.dataset.all, items.map( function ( item ) { return item.selector; } ).join( ', ' ) ) );
		};
		detect.addEventListener( 'click', function () {
			detect.disabled = true;
			result.textContent = '…';
			fetch( detect.dataset.home, { credentials: 'same-origin' } )
				.then( function ( r ) { return r.text(); } )
				.then( function ( html ) { show( searchInputs( new DOMParser().parseFromString( html, 'text/html' ) ) ); } )
				.catch( function () { show( [] ); } )
				.then( function () { detect.disabled = false; } );
		} );
	}

	var preset = d.getElementById( 'mxast-preset' );
	if ( preset ) {
		preset.addEventListener( 'change', function () {
			if ( preset.value ) {
				d.getElementById( 'mxast-selector' ).value = preset.value;
			}
		} );
	}

	// Live preview: the front-end animation with the values on screen; tokens get example values.
	var box = d.querySelector( '.mxast-preview' );
	if ( box && window.mxastPreview ) {
		var base = JSON.parse( box.dataset.settings );
		var samples = JSON.parse( box.dataset.samples );
		var field = d.getElementById( 'mxast-preview-field' );
		var form = box.closest( 'form' );
		var running = null, wait = null;
		var val = function ( id ) {
			var el = d.getElementById( 'mxast-' + id );
			return el ? ( 'checkbox' === el.type ? el.checked : el.value ) : null;
		};
		var fill = function ( list ) {
			return list.filter( function ( p ) {
				return ! ( p.match( /\{\{([^{}]*)\}\}/g ) || [] ).some( function ( t ) {
					return ! samples[ t.slice( 2, -2 ).trim().toLowerCase() ];
				} );
			} ).map( function ( p ) {
				return p.replace( /\{\{([^{}]*)\}\}/g, function ( m, inner ) { return samples[ inner.trim().toLowerCase() ]; } );
			} );
		};
		var settings = function () {
			var c = Object.assign( {}, base, { repeat: 0, hover: false, cls: '' } );
			var phrases = val( 'phrases' );
			if ( null !== phrases ) {
				c.phrases = phrases.split( /\r?\n/ ).map( function ( p ) { return p.trim(); } ).filter( Boolean );
				if ( ! c.phrases.length ) {
					c.phrases = base.starter; // What the shop shows until phrases are written.
				}
			}
			[ [ 'typing_speed', 'typing' ], [ 'deleting_speed', 'deleting' ], [ 'pause_delay', 'pause' ], [ 'start_delay', 'start' ], [ 'loop_delay', 'loop' ] ].forEach( function ( pair ) {
				var v = val( pair[ 0 ] );
				if ( null !== v && '' !== v ) {
					c[ pair[ 1 ] ] = parseInt( v, 10 ) || 0;
				}
			} );
			[ 'cursor', 'blink', 'shuffle', 'accept' ].forEach( function ( key ) {
				var v = val( key );
				if ( null !== v ) {
					c[ key ] = v;
				}
			} );
			c.phrases = fill( c.phrases );
			return c;
		};
		var restart = function () {
			if ( running ) {
				running.finish();
			}
			running = window.mxastPreview( field, settings() );
		};
		if ( form ) {
			form.addEventListener( 'input', function () {
				clearTimeout( wait );
				wait = setTimeout( restart, 400 );
			} );
			form.addEventListener( 'change', restart );
		}
		var size = d.getElementById( 'mxast-text_size' );
		if ( size ) {
			size.addEventListener( 'change', function () {
				box.dataset.size = size.value;
			} );
		}
		restart();
	}

	// Tokens: a click in the list writes one where the cursor is; typing {{ in a phrase list suggests them.
	var PHRASES = '.mxast-textarea, .mxast-set-phrases textarea';
	var put = function ( area, from, to, text ) {
		area.focus();
		area.setRangeText( text, from, to, 'end' );
		area.dispatchEvent( new Event( 'input', { bubbles: true } ) );
	};
	d.addEventListener( 'click', function ( e ) {
		var b = e.target.closest( '.mxast-token' );
		if ( b ) {
			var area = b.closest( 'td, .mxast-set-body' ).querySelector( PHRASES );
			put( area, area.selectionStart, area.selectionEnd, b.textContent );
		}
	} );
	var suggest = { box: null, area: null, at: 0, items: [], on: 0 };
	var closeSuggest = function () {
		if ( suggest.box ) {
			suggest.box.remove();
			suggest.area.setAttribute( 'aria-expanded', 'false' );
			suggest.area.removeAttribute( 'aria-activedescendant' );
		}
		suggest.box = null;
	};
	/** Writes the token over the typed "{{…"; false (and the list closed) if the caret has left it. */
	var choose = function ( k ) {
		var area = suggest.area;
		var ok = area.selectionStart >= suggest.at + 2 && area.selectionStart === area.selectionEnd;
		if ( ok ) {
			put( area, suggest.at, area.selectionStart, suggest.items[ k ] );
		}
		closeSuggest();
		return ok;
	};
	var mark = function () {
		Array.prototype.forEach.call( suggest.box.children, function ( li, k ) {
			li.setAttribute( 'aria-selected', k === suggest.on ? 'true' : 'false' );
		} );
		suggest.area.setAttribute( 'aria-activedescendant', 'mxast-suggest-' + suggest.on );
	};
	d.addEventListener( 'input', function ( e ) {
		var area = e.target;
		if ( ! window.mxastTokens || ! area.matches || ! area.matches( PHRASES ) ) {
			return;
		}
		var m = area.value.slice( 0, area.selectionStart ).match( /\{\{([a-z_0-9]*)$/i );
		var items = m ? Object.keys( window.mxastTokens ).filter( function ( t ) { return 0 === t.indexOf( '{{' + m[ 1 ].toLowerCase() ); } ) : [];
		closeSuggest();
		if ( ! items.length ) {
			return;
		}
		suggest = { box: d.createElement( 'ul' ), area: area, at: area.selectionStart - m[ 0 ].length, items: items, on: 0 };
		suggest.box.className = 'mxast-suggest';
		suggest.box.id = 'mxast-suggest';
		suggest.box.setAttribute( 'role', 'listbox' );
		area.setAttribute( 'aria-autocomplete', 'list' );
		area.setAttribute( 'aria-controls', 'mxast-suggest' );
		area.setAttribute( 'aria-expanded', 'true' );
		items.forEach( function ( t, k ) {
			var li = d.createElement( 'li' );
			li.id = 'mxast-suggest-' + k;
			li.setAttribute( 'role', 'option' );
			li.innerHTML = '<code></code> <span></span>';
			li.firstChild.textContent = t;
			li.lastChild.textContent = window.mxastTokens[ t ];
			li.addEventListener( 'mousedown', function ( ev ) {
				ev.preventDefault(); // Keeps the focus (and the cursor) in the phrases.
				choose( k );
			} );
			suggest.box.appendChild( li );
		} );
		area.insertAdjacentElement( 'afterend', suggest.box );
		mark();
	} );
	d.addEventListener( 'keydown', function ( e ) {
		if ( ! suggest.box || e.target !== suggest.area ) {
			return;
		}
		if ( 'ArrowDown' === e.key || 'ArrowUp' === e.key ) {
			suggest.on = ( suggest.on + ( 'ArrowDown' === e.key ? 1 : suggest.items.length - 1 ) ) % suggest.items.length;
			mark();
		} else if ( 'Enter' === e.key || 'Tab' === e.key ) {
			if ( ! choose( suggest.on ) ) {
				return; // The caret has moved away: the key does what it always does.
			}
		} else if ( 'Escape' === e.key ) {
			closeSuggest();
		} else {
			if ( /^(ArrowLeft|ArrowRight|Home|End|PageUp|PageDown)$/.test( e.key ) ) {
				closeSuggest(); // The caret leaves the typed "{{…".
			}
			return;
		}
		e.preventDefault();
	} );
	d.addEventListener( 'focusout', function ( e ) {
		if ( e.target === suggest.area ) {
			closeSuggest();
		}
	} );
	d.addEventListener( 'mousedown', function ( e ) {
		if ( suggest.box && e.target === suggest.area ) {
			closeSuggest(); // A click puts the caret elsewhere.
		}
	} );

	var del = d.querySelector( 'form.mxast-delete' );
	if ( del ) {
		del.addEventListener( 'submit', function ( e ) {
			if ( ! window.confirm( del.dataset.confirm ) ) {
				e.preventDefault();
			}
		} );
	}
}( document ) );
