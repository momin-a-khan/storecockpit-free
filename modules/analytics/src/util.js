// Number helpers for the charts, in the panel's language.

export function lang() {
	return document.documentElement.lang || 'en';
}

/** 1,284 / 12.9K / 4.2M */
export function compact( number ) {
	try {
		return new Intl.NumberFormat( lang(), {
			notation: 'compact',
			maximumFractionDigits: 1,
		} ).format( number );
	} catch {
		return String( Math.round( number ) );
	}
}

/** 1,284.50 */
export function full( number ) {
	try {
		return new Intl.NumberFormat( lang(), {
			maximumFractionDigits: 2,
		} ).format( number );
	} catch {
		return String( number );
	}
}

/**
 * Clean axis steps (1, 2 or 5 x 10^n, about four of them) that cover `min` to `max`. Figures can go below zero (a day
 * with more refunds than sales), so the axis may start under the zero line.
 *
 * @param {number} max Largest figure (0 or more).
 * @param {number} min Smallest figure (0 or less).
 * @return {number[]} The tick values, lowest first.
 */
export function niceTicks( max, min = 0 ) {
	const span = max - Math.min( min, 0 );
	if ( span <= 0 ) {
		return [ 0, 1 ];
	}
	const raw = span / 4;
	const power = Math.pow( 10, Math.floor( Math.log10( raw ) ) );
	const step = [ 1, 2, 5, 10 ]
		.map( ( m ) => m * power )
		.find( ( s ) => s >= raw );
	const ticks = [];
	const first = Math.floor( Math.min( min, 0 ) / step ) * step;
	for ( let v = first; v <= max + step * 0.001; v += step ) {
		// Rounded to the step's own precision: 0.2 x 3 must read 0.6, not 0.6000000000000001.
		ticks.push( Number( ( Math.round( v / step ) * step ).toFixed( 10 ) ) );
	}
	if ( ticks[ ticks.length - 1 ] < max ) {
		ticks.push(
			Number( ( ticks[ ticks.length - 1 ] + step ).toFixed( 10 ) )
		);
	}
	return ticks;
}

/** "Sep 9 – Oct 8, 2026" for two Y-m-d dates, in the panel's language. */
export function rangeLabel( from, to ) {
	const parse = ( value ) => {
		const [ y, m, d ] = String( value ).split( '-' ).map( Number );
		return new Date( y, m - 1, d );
	};
	try {
		const f = new Intl.DateTimeFormat( lang(), {
			month: 'short',
			day: 'numeric',
			year: 'numeric',
		} );
		return f.format( parse( from ) ) + ' – ' + f.format( parse( to ) );
	} catch {
		return from + ' – ' + to;
	}
}

const r2 = ( n ) => Math.round( n * 100 ) / 100;

/**
 * A smooth line through the points (monotone cubic, so it never swings above a peak or under a dip):
 * `M x,y C …`. Points are `[ x, y ]` with x rising.
 */
export function smoothPath( points ) {
	const n = points.length;
	if ( ! n ) {
		return '';
	}
	if ( n === 1 ) {
		return 'M' + r2( points[ 0 ][ 0 ] ) + ',' + r2( points[ 0 ][ 1 ] );
	}
	const slope = [];
	for ( let i = 0; i < n - 1; i++ ) {
		slope.push(
			( points[ i + 1 ][ 1 ] - points[ i ][ 1 ] ) /
				( points[ i + 1 ][ 0 ] - points[ i ][ 0 ] || 1 )
		);
	}
	// The end points use a three-point slope, kept from overshooting (a line that has just fallen to zero must not
	// go on below it).
	const end = ( m0, m1, h0, h1 ) => {
		let t = ( ( 2 * h0 + h1 ) * m0 - h0 * m1 ) / ( h0 + h1 );
		if ( t * m0 <= 0 ) {
			t = 0;
		} else if ( m0 * m1 <= 0 && Math.abs( t ) > 3 * Math.abs( m0 ) ) {
			t = 3 * m0;
		}
		return t;
	};
	const gap = ( i ) => points[ i + 1 ][ 0 ] - points[ i ][ 0 ] || 1;
	const tan = [
		n > 2 ? end( slope[ 0 ], slope[ 1 ], gap( 0 ), gap( 1 ) ) : slope[ 0 ],
	];
	for ( let i = 1; i < n - 1; i++ ) {
		tan.push(
			slope[ i - 1 ] * slope[ i ] <= 0
				? 0
				: ( slope[ i - 1 ] + slope[ i ] ) / 2
		);
	}
	tan.push(
		n > 2
			? end( slope[ n - 2 ], slope[ n - 3 ], gap( n - 2 ), gap( n - 3 ) )
			: slope[ n - 2 ]
	);
	for ( let i = 0; i < n - 1; i++ ) {
		if ( slope[ i ] === 0 ) {
			tan[ i ] = 0;
			tan[ i + 1 ] = 0;
		} else {
			const a = tan[ i ] / slope[ i ];
			const b = tan[ i + 1 ] / slope[ i ];
			const sum = a * a + b * b;
			if ( sum > 9 ) {
				const k = 3 / Math.sqrt( sum );
				tan[ i ] = k * a * slope[ i ];
				tan[ i + 1 ] = k * b * slope[ i ];
			}
		}
	}
	let d = 'M' + r2( points[ 0 ][ 0 ] ) + ',' + r2( points[ 0 ][ 1 ] );
	for ( let i = 0; i < n - 1; i++ ) {
		const h = points[ i + 1 ][ 0 ] - points[ i ][ 0 ];
		d +=
			' C' +
			r2( points[ i ][ 0 ] + h / 3 ) +
			',' +
			r2( points[ i ][ 1 ] + ( tan[ i ] * h ) / 3 ) +
			' ' +
			r2( points[ i + 1 ][ 0 ] - h / 3 ) +
			',' +
			r2( points[ i + 1 ][ 1 ] - ( tan[ i + 1 ] * h ) / 3 ) +
			' ' +
			r2( points[ i + 1 ][ 0 ] ) +
			',' +
			r2( points[ i + 1 ][ 1 ] );
	}
	return d;
}
