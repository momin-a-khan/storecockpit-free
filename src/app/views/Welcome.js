// The first-run welcome: store currency, which tools to turn on, the delivery charge, then a short finish.

import { useEffect, useState } from '@wordpress/element';
import { api } from '../api';
import { format, t } from '../i18n';
import { navigate } from '../router';
import { useApp } from '../context';
import {
	ErrorState,
	Icon,
	Select,
	Skeleton,
	TextField,
	Toggle,
	toast,
} from '../components';

const STEPS = [ 'store', 'tools', 'delivery', 'done' ];

function StoreStep( { info, onChanged } ) {
	const [ busy, setBusy ] = useState( false );

	const choose = async ( currency ) => {
		setBusy( true );
		try {
			onChanged( await api.post( '/welcome/store', { currency } ) );
			toast( t( 'saved' ) );
		} catch ( error ) {
			toast( error.message, 'error' );
		} finally {
			setBusy( false );
		}
	};

	return (
		<>
			<h2 className="stcp-welcome__title">{ t( 'wlStoreTitle' ) }</h2>
			<div className="stcp-field">
				<label className="stcp-label" htmlFor="stcp-wl-currency">
					{ t( 'wlCurrency' ) }
				</label>
				<Select
					block
					id="stcp-wl-currency"
					value={ info.currency }
					options={ info.currencies }
					disabled={ busy }
					onChange={ choose }
				/>
			</div>
			<p className="stcp-muted">
				{ format( 'wlCountry', info.country ) }
			</p>
		</>
	);
}

function ToolRow( { module } ) {
	const { setModules } = useApp();

	const onToggle = async ( next ) => {
		try {
			const data = await api.post( '/modules/' + module.id, {
				enabled: next,
			} );
			setModules( data.modules );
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

function ToolsStep() {
	const { modules } = useApp();

	return (
		<>
			<h2 className="stcp-welcome__title">{ t( 'wlToolsTitle' ) }</h2>
			<p className="stcp-muted">{ t( 'wlToolsHelp' ) }</p>
			<div className="stcp-list stcp-welcome__tools">
				{ modules
					.filter( ( module ) => ! module.locked )
					.map( ( module ) => (
						<ToolRow key={ module.id } module={ module } />
					) ) }
			</div>
		</>
	);
}

function DeliveryStep( { onSaved } ) {
	const { modules } = useApp();
	const on = modules.some( ( m ) => m.id === 'shipping' && m.enabled );
	const [ rates, setRates ] = useState( null );
	const [ error, setError ] = useState( '' );
	const [ charge, setCharge ] = useState( '' );
	const [ free, setFree ] = useState( '' );
	const [ busy, setBusy ] = useState( false );

	useEffect( () => {
		if ( ! on ) {
			return;
		}
		api.get( '/shipping/rates' ).then(
			( data ) => {
				setRates( data.rates );
				setCharge( String( data.rates.default_charge ) );
				setFree( String( data.rates.free_over ) );
			},
			( e ) => setError( e.message )
		);
	}, [ on ] );

	if ( ! on ) {
		return (
			<>
				<h2 className="stcp-welcome__title">
					{ t( 'wlDeliveryTitle' ) }
				</h2>
				<p className="stcp-muted">{ t( 'wlDeliveryOff' ) }</p>
			</>
		);
	}
	if ( error ) {
		return <ErrorState message={ error } />;
	}
	if ( ! rates ) {
		return <Skeleton rows={ 2 } />;
	}

	const save = async () => {
		setBusy( true );
		try {
			await api.post( '/shipping/rates', {
				...rates,
				default_charge: charge,
				free_over: free,
			} );
			await api.post( '/shipping/setup', {} ).catch( () => {} );
			toast( t( 'saved' ) );
			onSaved();
		} catch ( e ) {
			toast( e.message, 'error' );
		} finally {
			setBusy( false );
		}
	};

	return (
		<>
			<h2 className="stcp-welcome__title">{ t( 'wlDeliveryTitle' ) }</h2>
			<p className="stcp-muted">{ t( 'wlDeliveryHelp' ) }</p>
			<div className="stcp-fieldgrid stcp-fieldgrid--stack">
				<TextField
					id="stcp-wl-charge"
					label={ t( 'wlDefaultCharge' ) }
					inputMode="decimal"
					value={ charge }
					onChange={ setCharge }
				/>
				<TextField
					id="stcp-wl-free"
					label={ t( 'wlFreeOver' ) }
					inputMode="decimal"
					value={ free }
					onChange={ setFree }
				/>
			</div>
			<div className="stcp-actionrow stcp-actionrow--end">
				<button
					type="button"
					className="stcp-btn stcp-btn--secondary"
					disabled={ busy }
					onClick={ save }
				>
					{ t( 'wlSaveCharge' ) }
				</button>
			</div>
		</>
	);
}

export function Welcome() {
	const [ info, setInfo ] = useState( null );
	const [ error, setError ] = useState( '' );
	const [ step, setStep ] = useState( 0 );

	useEffect( () => {
		api.get( '/welcome' ).then( setInfo, ( e ) => setError( e.message ) );
	}, [] );

	const leave = async () => {
		try {
			await api.post( '/welcome/done', { done: true } );
		} catch ( e ) {
			toast( e.message, 'error' );
		}
		window.STCP.welcome = false;
		navigate( '/home' );
	};

	if ( error ) {
		return <ErrorState message={ error } />;
	}
	if ( ! info ) {
		return <Skeleton rows={ 3 } />;
	}

	const last = step === STEPS.length - 1;
	let body;
	if ( STEPS[ step ] === 'store' ) {
		body = <StoreStep info={ info } onChanged={ setInfo } />;
	} else if ( STEPS[ step ] === 'tools' ) {
		body = <ToolsStep />;
	} else if ( STEPS[ step ] === 'delivery' ) {
		body = <DeliveryStep onSaved={ () => setStep( step + 1 ) } />;
	} else {
		body = (
			<>
				<h2 className="stcp-welcome__title">{ t( 'wlDoneTitle' ) }</h2>
				<p className="stcp-muted">{ t( 'wlDoneText' ) }</p>
			</>
		);
	}

	return (
		<section className="stcp-card stcp-welcome">
			<div className="stcp-welcome__head">
				<div className="stcp-welcome__hello">{ t( 'wlTitle' ) }</div>
				<div className="stcp-muted">
					{ format( 'wlStep', step + 1, STEPS.length ) }
				</div>
				<div className="stcp-welcome__dots" aria-hidden="true">
					{ STEPS.map( ( name, index ) => (
						<span
							key={ name }
							className={
								'stcp-welcome__dot' +
								( index <= step ? ' is-on' : '' )
							}
						/>
					) ) }
				</div>
			</div>
			<div className="stcp-welcome__body">{ body }</div>
			<div className="stcp-welcome__foot">
				{ last ? (
					<button
						type="button"
						className="stcp-btn stcp-btn--primary"
						onClick={ leave }
					>
						{ t( 'wlStart' ) }
					</button>
				) : (
					<>
						<button
							type="button"
							className="stcp-linkbtn"
							onClick={ leave }
						>
							{ t( 'wlSkip' ) }
						</button>
						<div className="stcp-welcome__nav">
							{ step > 0 && (
								<button
									type="button"
									className="stcp-btn stcp-btn--secondary"
									onClick={ () => setStep( step - 1 ) }
								>
									{ t( 'back' ) }
								</button>
							) }
							<button
								type="button"
								className="stcp-btn stcp-btn--primary"
								onClick={ () => setStep( step + 1 ) }
							>
								{ t( 'wlNext' ) }
							</button>
						</div>
					</>
				) }
			</div>
		</section>
	);
}
