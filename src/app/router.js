// Hash router: #/home, #/modules, #/orders/123. Screens change without a page reload.

import { useEffect, useState } from '@wordpress/element';

export function currentPath() {
	const hash = window.location.hash.replace( /^#/, '' );
	return hash.startsWith( '/' ) ? hash : '/home';
}

export function navigate( path ) {
	window.location.hash = '#' + path;
}

/**
 * { path, segments, query } for a path like "/orders/12?status=open".
 */
export function parsePath( path ) {
	const [ pathname, query = '' ] = path.split( '?' );
	return {
		path,
		segments: pathname.split( '/' ).filter( Boolean ),
		query: new URLSearchParams( query ),
	};
}

export function firstSegment( path ) {
	return parsePath( path ).segments[ 0 ] || 'home';
}

/** The current path; the component re-renders on every route change. */
export function useRoute() {
	const [ path, setPath ] = useState( currentPath );

	useEffect( () => {
		const onChange = () => setPath( currentPath() );
		window.addEventListener( 'hashchange', onChange );
		return () => window.removeEventListener( 'hashchange', onChange );
	}, [] );

	return path;
}
