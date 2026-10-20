// Pieces that one module adds to the screens of another (the Pro products module adds the import screen, the export
// button and the variations form to the Products section). The owner module's script is loaded the first time one
// of them is wanted; in the free edition nobody owns them, so the slot stays empty.

import { useEffect, useState } from '@wordpress/element';
import { useApp } from './context';
import { getView } from './registry';
import { t } from './i18n';
import { EmptyState, Skeleton } from './components';

/**
 * Looks for the module that provides the piece called `name`.
 *
 * @param {string} name e.g. 'products-pro/import'.
 * @return {{available: boolean, view: *}} Whether some enabled module has it, and what it registered (null while the script loads).
 */
export function useExtension( name ) {
	const { modules } = useApp();
	const owner = modules.find(
		( module ) =>
			module.enabled && ( module.extensions || [] ).includes( name )
	);
	const script = owner ? owner.script : '';
	const [ view, setView ] = useState( null );

	useEffect( () => {
		if ( ! script ) {
			setView( null );
			return undefined;
		}
		let live = true;
		getView( name, script ).then( ( found ) => {
			if ( live ) {
				setView( () => found );
			}
		} );
		return () => {
			live = false;
		};
	}, [ name, script ] );

	return { available: !! owner, view };
}

/**
 * Draws the piece called `name` with the given props, or `fallback` when no enabled module provides it.
 *
 * @param {Object} props          Component props; the rest go to the piece.
 * @param {string} props.name     Name of the piece.
 * @param {*}      props.fallback What to draw when it is not available.
 */
export function Extension( { name, fallback = null, ...props } ) {
	const { available, view: View } = useExtension( name );

	if ( ! available ) {
		return fallback;
	}
	if ( ! View ) {
		return <Skeleton />;
	}
	return <View { ...props } />;
}

/** What a free-edition site sees when it opens the address of a Pro screen. */
export function ProOnly() {
	const upgrade = window.STCP.upgrade;

	return (
		<>
			<EmptyState icon="lock" text={ t( 'proOnly' ) } />
			{ upgrade && (
				<p className="stcp-center">
					<a
						className="stcp-btn stcp-btn--primary"
						href={ upgrade }
						target="_blank"
						rel="noreferrer"
					>
						{ t( 'upgradeToPro' ) }
					</a>
				</p>
			) }
		</>
	);
}
