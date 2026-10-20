// Screens moved to React register here: window.stcp.registerView( 'orders', OrdersScreen ). A module's script is
// loaded only when one of its screens is first opened, so switched-off or unused modules cost nothing.

const views = new Map();
const waiting = new Map();
const scripts = new Map();

export function registerView( name, component ) {
	views.set( name, component );
	( waiting.get( name ) || [] ).forEach( ( resolve ) =>
		resolve( component )
	);
	waiting.delete( name );
}

function loadScript( url ) {
	if ( ! scripts.has( url ) ) {
		scripts.set(
			url,
			new Promise( ( resolve, reject ) => {
				const tag = document.createElement( 'script' );
				tag.src = url;
				tag.async = true;
				tag.onload = resolve;
				tag.onerror = () => {
					scripts.delete( url );
					reject( new Error( 'script' ) );
				};
				document.head.appendChild( tag );
			} )
		);
	}
	return scripts.get( url );
}

/**
 * The component registered as `name`, loading `script` first if it is not there yet.
 */
export async function getView( name, script ) {
	if ( views.has( name ) ) {
		return views.get( name );
	}
	const registered = new Promise( ( resolve ) => {
		waiting.set( name, [ ...( waiting.get( name ) || [] ), resolve ] );
	} );
	if ( script ) {
		await loadScript( script );
	}
	return registered;
}
