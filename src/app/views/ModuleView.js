// A module's screen: a React component from the registry, loading the module's script the first time.

import { useEffect, useState } from '@wordpress/element';
import { t } from '../i18n';
import { getView } from '../registry';
import { useApp } from '../context';
import { ErrorState, Skeleton } from '../components';

function ReactView( { component, script, ...props } ) {
	const app = useApp();
	const [ View, setView ] = useState( null );
	const [ failed, setFailed ] = useState( false );
	const [ round, setRound ] = useState( 0 );

	useEffect( () => {
		let live = true;
		setFailed( false );
		getView( component, script ).then(
			( found ) => live && setView( () => found ),
			() => live && setFailed( true )
		);
		return () => {
			live = false;
		};
	}, [ component, script, round ] );

	if ( failed ) {
		return (
			<ErrorState
				message={ t( 'loadFailed' ) }
				onRetry={ () => setRound( ( n ) => n + 1 ) }
			/>
		);
	}
	return View ? <View { ...props } app={ app } /> : <Skeleton />;
}

export function ModuleView( { component, script, ...props } ) {
	return <ReactView component={ component } script={ script } { ...props } />;
}
