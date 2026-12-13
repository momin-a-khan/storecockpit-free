import { useEffect, useState } from '@wordpress/element';
import { api } from '../api';
import { t } from '../i18n';
import { navigate } from '../router';
import { useApp } from '../context';
import { ErrorState, Icon, Skeleton, Toggle, toast } from '../components';

/** A paid module, shown in the free edition: its name and a line, and a note that it is in Pro. No switch. */
function LockedRow( { module } ) {
	const upgrade = window.STCP.upgrade;

	return (
		<div className="stcp-row stcp-row--locked">
			<Icon name={ module.icon } size={ 22 } />
			<div className="stcp-row__main">
				<div className="stcp-row__title">
					{ module.title }{ ' ' }
					<span className="stcp-badge">{ t( 'pro' ) }</span>
				</div>
				<div className="stcp-muted">{ module.description }</div>
			</div>
			{ upgrade ? (
				<a
					className="stcp-btn stcp-btn--secondary"
					href={ upgrade }
					target="_blank"
					rel="noreferrer"
				>
					{ t( 'upgradeToPro' ) }
				</a>
			) : (
				<span className="stcp-muted">{ t( 'availableInPro' ) }</span>
			) }
		</div>
	);
}

function ModuleRow( { module } ) {
	const { setModules } = useApp();

	const onToggle = async ( next ) => {
		try {
			const data = await api.post( '/modules/' + module.id, {
				enabled: next,
			} );
			setModules( data.modules );
			toast( t( 'saved' ) );
		} catch ( error ) {
			toast( error.message, 'error' );
			throw error;
		}
	};

	return (
		<div className="stcp-row">
			<Icon name={ module.icon } size={ 22 } />
			<div className="stcp-row__main">
				<div className="stcp-row__title">{ module.title }</div>
				<div className="stcp-muted">{ module.description }</div>
				{ module.blocked && (
					// Another plugin already does this job: the switch stays off and we say why.
					<div
						className="stcp-notice stcp-notice--danger"
						role="status"
					>
						{ module.blocked }
					</div>
				) }
			</div>
			<Toggle
				checked={ module.enabled }
				label={ module.title }
				disabled={ !! module.blocked }
				onToggle={ onToggle }
			/>
		</div>
	);
}

export function Modules() {
	const { modules, setModules } = useApp();
	// Both are already known from when the panel opened, so the screen draws at once; the server is asked in the
	// background in case another tab changed something.
	const [ general, setGeneral ] = useState( window.STCP.general || null );
	const [ error, setError ] = useState( '' );
	const [ round, setRound ] = useState( 0 );

	useEffect( () => {
		setError( '' );
		Promise.all( [
			api.get( '/modules' ),
			api.get( '/settings/general' ),
		] ).then(
			( [ modulesData, generalData ] ) => {
				if (
					JSON.stringify( modulesData.modules ) !==
					JSON.stringify( window.STCP.modules )
				) {
					setModules( modulesData.modules );
				}
				window.STCP.general = generalData.settings;
				setGeneral( generalData.settings );
			},
			( e ) => setError( e.message )
		);
	}, [ round, setModules ] );

	if ( error && ! general ) {
		return (
			<ErrorState
				message={ error }
				onRetry={ () => setRound( ( n ) => n + 1 ) }
			/>
		);
	}
	if ( ! general ) {
		return <Skeleton />;
	}

	const saveGeneral = async ( next ) => {
		try {
			await api.post( '/settings/general', {
				values: { delete_data_on_uninstall: next },
			} );
			window.STCP.general = {
				...window.STCP.general,
				delete_data_on_uninstall: next,
			};
			toast( t( 'saved' ) );
		} catch ( e ) {
			toast( e.message, 'error' );
			throw e;
		}
	};

	return (
		<>
			<p className="stcp-muted">{ t( 'modulesIntro' ) }</p>
			<section className="stcp-card stcp-list">
				{ modules.map( ( module ) =>
					module.locked ? (
						<LockedRow key={ module.id } module={ module } />
					) : (
						<ModuleRow key={ module.id } module={ module } />
					)
				) }
			</section>
			{ window.STCP.isAdmin && (
				<p>
					<button
						type="button"
						className="stcp-linkbtn"
						onClick={ async () => {
							try {
								await api.post( '/welcome/done', {
									done: false,
								} );
								navigate( '/welcome' );
							} catch ( e ) {
								toast( e.message, 'error' );
							}
						} }
					>
						{ t( 'wlRunAgain' ) }
					</button>
				</p>
			) }
			<h2 className="stcp-section-title">{ t( 'generalTitle' ) }</h2>
			<section className="stcp-card stcp-list">
				<div className="stcp-row">
					<div className="stcp-row__main">
						<div className="stcp-row__title">
							{ t( 'deleteOnUninstall' ) }
						</div>
						<div className="stcp-muted">
							{ t( 'deleteOnUninstallHelp' ) }
						</div>
					</div>
					<Toggle
						checked={ !! general.delete_data_on_uninstall }
						label={ t( 'deleteOnUninstall' ) }
						onToggle={ saveGeneral }
					/>
				</div>
			</section>
		</>
	);
}
