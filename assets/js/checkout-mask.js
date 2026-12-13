/*
 * StoreCockpit checkout input masks: while the customer types, the box is shaped by its pattern.
 * The pattern sits on the box as data-stcp-mask: 9 = a digit, A = a letter, * = a letter or a digit, anything else is
 * written as it is. Bengali digits are turned into 0-9. The server checks the value again when the order is placed.
 */
( function () {
	'use strict';

	var BENGALI = '০১২৩৪৫৬৭৮৯';

	function normalize( text ) {
		return String( text ).replace( /[০-৯]/g, function ( c ) {
			return String( BENGALI.indexOf( c ) );
		} );
	}

	function slot( c ) {
		return c === '9' || c === 'A' || c === '*' ? c : '';
	}

	function fits( type, c ) {
		if ( type === '9' ) {
			return /[0-9]/.test( c );
		}
		if ( type === 'A' ) {
			return /[A-Za-zÀ-ɏঀ-৿]/.test( c );
		}
		return /[0-9A-Za-zÀ-ɏঀ-৿]/.test( c );
	}

	// The text shaped by the mask. "kept" is how many typed characters (the ones that fit a slot) were used.
	function shape( mask, typed, stopAt ) {
		var raw = normalize( typed );
		var out = '';
		var i = 0;
		var m;
		var c;
		var type;
		var caret = -1;

		for ( m = 0; m < mask.length; m++ ) {
			c = mask.charAt( m );
			type = slot( c );

			if ( stopAt !== undefined && i >= stopAt && caret < 0 ) {
				caret = out.length;
			}

			if ( ! type ) {
				if ( i >= raw.length ) {
					break;
				}
				out += c;
				if ( raw.charAt( i ) === c ) {
					i++;
				}
				continue;
			}

			while ( i < raw.length && ! fits( type, raw.charAt( i ) ) ) {
				i++;
			}
			if ( i >= raw.length ) {
				break;
			}
			out += raw.charAt( i );
			i++;
		}

		return { text: out, caret: caret < 0 ? out.length : caret };
	}

	function apply( box ) {
		var mask = box.getAttribute( 'data-stcp-mask' );
		var before;
		var result;
		var atEnd;

		if ( ! mask || typeof box.value !== 'string' ) {
			return;
		}

		atEnd = box.selectionStart === null || box.selectionStart >= box.value.length;
		before = atEnd ? undefined : box.selectionStart;
		result = shape( mask, box.value, before );

		if ( result.text === box.value ) {
			return;
		}

		box.value = result.text;

		if ( ! atEnd && box.setSelectionRange ) {
			box.setSelectionRange( result.caret, result.caret );
		}
	}

	document.addEventListener( 'input', function ( event ) {
		var box = event.target;

		if ( box && box.getAttribute && box.getAttribute( 'data-stcp-mask' ) && event.inputType !== 'deleteContentBackward' ) {
			apply( box );
		}
	} );

	function start() {
		Array.prototype.forEach.call( document.querySelectorAll( '[data-stcp-mask]' ), apply );
	}

	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', start );
	} else {
		start();
	}
}() );
