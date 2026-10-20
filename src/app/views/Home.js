import { useState } from '@wordpress/element';
import { t } from '../i18n';
import { navigate } from '../router';
import { useApp } from '../context';
import { EmptyState } from '../components';
import { ModuleView } from './ModuleView';

const DISMISS_KEY = 'stcp_a2hs_dismissed';

function wasDismissed() {
	try {
		return window.localStorage.getItem( DISMISS_KEY ) === '1';
	} catch {
		return false;
	}
}

/** Short "add to home screen" guidance; dismissible, and only shown in a normal browser tab. */
function HomeScreenTip() {
	const standalone =
		window.matchMedia &&
		window.matchMedia( '(display-mode: standalone)' ).matches;
	const [ hidden, setHidden ] = useState( standalone || wasDismissed() );

	if ( hidden ) {
		return null;
	}

	return (
		<section className="stcp-card stcp-tip">
			<div className="stcp-row__title">{ t( 'a2hsTitle' ) }</div>
			<p className="stcp-muted">{ t( 'a2hsAndroid' ) }</p>
			<p className="stcp-muted">{ t( 'a2hsIos' ) }</p>
			{ ! window.isSecureContext && (
				<p className="stcp-muted">{ t( 'a2hsNeedsHttps' ) }</p>
			) }
			<button
				type="button"
				className="stcp-btn stcp-btn--secondary"
				onClick={ () => {
					try {
						window.localStorage.setItem( DISMISS_KEY, '1' );
					} catch {
						// Remembering is a convenience only.
					}
					setHidden( true );
				} }
			>
				{ t( 'dismiss' ) }
			</button>
		</section>
	);
}

export function Home() {
	const { modules } = useApp();
	const provider = modules.find( ( m ) => m.enabled && m.homeComponent );

	return (
		<>
			{ provider ? (
				<ModuleView
					component={ provider.homeComponent }
					script={ provider.homeScript }
					path="/home"
				/>
			) : (
				<EmptyState
					title={ t( 'homeTitle' ) }
					text={ t( 'homeText' ) }
					actionLabel={ t( 'openModules' ) }
					onAction={ () => navigate( '/modules' ) }
				/>
			) }
			<HomeScreenTip />
			<p className="stcp-muted stcp-center">
				{ t( 'version' ) + ' ' + window.STCP.version }
			</p>
		</>
	);
}
