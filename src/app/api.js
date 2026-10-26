// The only place REST calls are made: nonce and error handling live here.

import { t } from './i18n';

export class ApiError extends Error {
	constructor( message, status, code ) {
		super( message );
		this.status = status;
		this.code = code;
	}
}

async function request( method, path, body ) {
	// With plain permalinks restUrl is "...?rest_route=/storecockpit/v1/", so query args must join with "&".
	const base = window.STCP.restUrl;
	const clean = path.replace( /^\//, '' );
	const url = base.includes( '?' )
		? base + clean.replace( '?', '&' )
		: base + clean;

	const options = {
		method,
		credentials: 'same-origin',
		headers: {
			'X-WP-Nonce': window.STCP.nonce,
			Accept: 'application/json',
		},
	};
	if ( body instanceof FormData ) {
		options.body = body; // A file upload: the browser sets the content type (with its boundary).
	} else if ( body !== undefined ) {
		options.headers[ 'Content-Type' ] = 'application/json';
		options.body = JSON.stringify( body );
	}

	let response;
	try {
		response = await fetch( url, options );
	} catch {
		throw new ApiError( t( 'networkError' ), 0, 'network' );
	}

	// WordPress sends a fresh nonce with every answer: keep it, so a panel left open for days keeps working.
	const freshNonce = response.headers.get( 'X-WP-Nonce' );
	if ( freshNonce ) {
		window.STCP.nonce = freshNonce;
	}

	let data = null;
	try {
		data = await response.json();
	} catch {
		// Non-JSON body: handled below by status.
	}

	if ( ! response.ok ) {
		throw new ApiError(
			( data && data.message ) || t( 'errorGeneric' ),
			response.status,
			data && data.code
		);
	}
	return data;
}

export const api = {
	get: ( path ) => request( 'GET', path ),
	post: ( path, body ) => request( 'POST', path, body ),
	upload: ( path, formData ) => request( 'POST', path, formData ),
	delete: ( path ) => request( 'DELETE', path ),
};
