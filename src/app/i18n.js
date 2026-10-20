// Translated strings come from the server (window.STCP.i18n), already in the person's panel language.

export function t( key ) {
	const strings = ( window.STCP && window.STCP.i18n ) || {};
	return strings[ key ] || key;
}

/**
 * Fill a string like "Order #%s" (key or text) with values. Supports "%s" and numbered "%1$s".
 * @param          template
 * @param {...any} values
 */
export function format( template, ...values ) {
	let i = 0;
	return t( template ).replace( /%(\d+)\$s|%s/g, ( match, n ) =>
		String( ( n ? values[ Number( n ) - 1 ] : values[ i++ ] ) ?? '' )
	);
}

const SMALL = new Set( [
	'a',
	'an',
	'and',
	'as',
	'at',
	'by',
	'for',
	'in',
	'of',
	'on',
	'or',
	'the',
	'to',
] );

/**
 * Tab and menu labels in English start every word with a capital ("Stock History", "Out of Stock"), leaving the
 * small joining words alone. Other languages are left as they are: capitals on every word would be wrong in
 * French or German, and scripts like Bengali have none.
 *
 * @param {string} text Label as translated.
 */
export function tabCase( text ) {
	if ( ! /^en/i.test( document.documentElement.lang || 'en' ) ) {
		return text;
	}
	return String( text )
		.split( ' ' )
		.map( ( word, i ) =>
			! word || ( i > 0 && SMALL.has( word ) )
				? word
				: word.charAt( 0 ).toUpperCase() + word.slice( 1 )
		)
		.join( ' ' );
}
