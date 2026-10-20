// Number helpers for the dashboard, in the panel's language (Bengali digits when the panel is in Bengali).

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

/** Clean axis steps: 1, 2 or 5 × 10^n, about four ticks. */
export function niceTicks( max ) {
	if ( max <= 0 ) {
		return [ 0, 1 ];
	}
	const raw = max / 4;
	const power = Math.pow( 10, Math.floor( Math.log10( raw ) ) );
	const step = [ 1, 2, 5, 10 ]
		.map( ( m ) => m * power )
		.find( ( s ) => s >= raw );
	const ticks = [];
	for ( let v = 0; v <= max + step * 0.001; v += step ) {
		ticks.push( v );
	}
	if ( ticks[ ticks.length - 1 ] < max ) {
		ticks.push( ticks[ ticks.length - 1 ] + step );
	}
	return ticks;
}
