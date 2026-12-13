// Delivery: charge by district (a WooCommerce shipping method), and where it is switched on.

import { useEffect, useMemo, useRef, useState } from '@wordpress/element';
import {
	ConfirmSheet,
	ErrorState,
	Extension,
	Icon,
	ParcelStats,
	Select,
	Sheet,
	Skeleton,
	TextField,
	Toggle,
	api,
	format,
	t,
	toast,
	useApi,
} from '@storecockpit/app';

let nextKey = 0;

/** The form's copy of the saved rates; each area gets a local key so React can tell rows apart. */
function toForm( rates ) {
	return {
		country: rates.country,
		title: rates.title,
		default_charge: rates.default_charge,
		free_over: rates.free_over,
		rules: rates.rules.map( ( rule ) => ( {
			key: ++nextKey,
			name: rule.name,
			charge: rule.charge,
			districts: [ ...rule.districts ],
			open: false,
		} ) ),
	};
}

function ZoneStatus( { data, onSetUp } ) {
	const [ confirming, setConfirming ] = useState( false );
	const active = data.zones.filter( ( z ) => z.enabled );

	const setUp = async () => {
		try {
			const reply = await api.post( '/shipping/setup', {} );
			onSetUp( reply );
			toast( format( 'dlZoneDone', reply.setup.zone ) );
			if ( reply.setup.other_methods.length ) {
				toast(
					format(
						'dlZoneOthers',
						reply.setup.other_methods.join( ', ' )
					),
					'info'
				);
			}
		} catch ( error ) {
			toast( error.message, 'error' );
			throw error;
		}
	};

	return (
		<section className="stcp-card stcp-form">
			<div className="stcp-statushead">
				<span
					className={
						'stcp-statushead__icon' +
						( data.configured && active.length
							? ' is-ok'
							: ' is-warn' )
					}
					aria-hidden="true"
				>
					<Icon
						name={
							data.configured && active.length ? 'check' : 'alert'
						}
						size={ 22 }
					/>
				</span>
				<div className="stcp-row__title">{ t( 'dlSetupTitle' ) }</div>
			</div>
			{ ! data.configured && (
				<div className="stcp-notice stcp-notice--danger">
					{ t( 'dlNotConfigured' ) }
				</div>
			) }
			{ active.length ? (
				<div>
					{ format(
						'dlZoneOn',
						active.map( ( z ) => z.name ).join( ', ' )
					) }
				</div>
			) : (
				<>
					<div className="stcp-notice stcp-notice--danger">
						{ t( 'dlZoneOff' ) }
					</div>
					<button
						type="button"
						className="stcp-btn stcp-btn--primary"
						onClick={ () => setConfirming( true ) }
					>
						{ format( 'dlZoneButton', data.country.name ) }
					</button>
				</>
			) }
			<p className="stcp-help">
				{ format( 'dlOnlyCountry', data.country.name ) }
			</p>
			{ confirming && (
				<ConfirmSheet
					title={ format( 'dlZoneConfirmTitle', data.country.name ) }
					text={ format( 'dlZoneConfirmText', data.country.name ) }
					confirmLabel={ t( 'dlZoneConfirm' ) }
					tone="primary"
					onConfirm={ setUp }
					onClose={ () => setConfirming( false ) }
				/>
			) }
		</section>
	);
}

/** Tick the districts that belong to an area. Districts used by another area are shown but locked. */
function DistrictPicker( { districts, rule, rules, onDone, onClose } ) {
	const [ picked, setPicked ] = useState( rule.districts );
	const [ query, setQuery ] = useState( '' );

	const takenBy = useMemo( () => {
		const map = {};
		rules.forEach( ( other ) => {
			if ( other.key !== rule.key ) {
				other.districts.forEach( ( code ) => {
					map[ code ] = other.name || t( 'dlNewArea' );
				} );
			}
		} );
		return map;
	}, [ rules, rule.key ] );

	const q = query.trim().toLowerCase();

	return (
		<Sheet title={ t( 'dlChoose' ) } onClose={ onClose }>
			<input
				className="stcp-input"
				type="search"
				aria-label={ t( 'dlSearch' ) }
				placeholder={ t( 'dlSearch' ) }
				value={ query }
				onChange={ ( event ) => setQuery( event.target.value ) }
			/>
			<div className="stcp-picklist">
				{ districts.map( ( district ) => {
					const taken = takenBy[ district.code ];
					const id = 'stcp-d-' + district.code;
					return (
						<label
							key={ district.code }
							className={
								'stcp-pick' + ( taken ? ' is-taken' : '' )
							}
							htmlFor={ id }
							hidden={
								q !== '' &&
								! district.name.toLowerCase().includes( q )
							}
						>
							<input
								type="checkbox"
								id={ id }
								checked={ picked.includes( district.code ) }
								disabled={ !! taken }
								onChange={ ( event ) =>
									setPicked( ( list ) =>
										event.target.checked
											? [ ...list, district.code ]
											: list.filter(
													( c ) => c !== district.code
												)
									)
								}
							/>
							<span>{ district.name }</span>
							{ taken && (
								<span className="stcp-pick__note">
									{ format( 'dlTakenBy', taken ) }
								</span>
							) }
						</label>
					);
				} ) }
			</div>
			<div className="stcp-gap" />
			<button
				type="button"
				className="stcp-btn stcp-btn--primary stcp-btn--block"
				onClick={ () => {
					onDone( picked );
					onClose();
				} }
			>
				{ t( 'dlDone' ) }
			</button>
		</Sheet>
	);
}

/** The shop's shipping zones, and a form to add one. */
function ZonesSection( { data, onRates } ) {
	// The zones come with the rates, so the page needs one call, not two in a row.
	const list = { zones: data.zone_list };
	const [ editing, setEditing ] = useState( null ); // null | 'new' | a zone
	const [ deleting, setDeleting ] = useState( null );
	const [ moving, setMoving ] = useState( false );
	const movable = list.zones.filter( ( z ) => z.id !== 0 );

	// Swap a zone with its neighbour and save the whole order.
	const move = async ( zone, by ) => {
		const ids = movable.map( ( z ) => z.id );
		const from = ids.indexOf( zone.id );
		ids.splice( from + by, 0, ids.splice( from, 1 )[ 0 ] );
		setMoving( true );
		try {
			const reply = await api.post( '/shipping/zones/order', { ids } );
			onRates( reply.rates );
			toast( t( 'dlZoneOrdered' ) );
		} catch ( e ) {
			toast( e.message, 'error' );
		} finally {
			setMoving( false );
		}
	};

	const added = ( reply, wasNew ) => {
		onRates( reply.rates );
		toast( t( wasNew ? 'dlZoneAdded' : 'dlZoneUpdated' ) );
		if ( reply.zone.delivery && ! reply.delivery_applies ) {
			toast( format( 'dlZoneNotCovered', data.country.name ), 'info' );
		}
	};

	const remove = async () => {
		try {
			const reply = await api.delete( '/shipping/zones/' + deleting.id );
			onRates( reply.rates );
			toast( t( 'dlZoneDeleted' ) );
		} catch ( e ) {
			toast( e.message, 'error' );
			throw e;
		}
	};

	return (
		<>
			<h2 className="stcp-section-title">{ t( 'dlZonesTitle' ) }</h2>
			<p className="stcp-help">
				{ t( 'dlZonesHelp' ) + ' ' + t( 'dlZoneOrderHelp' ) }
			</p>
			<div className="stcp-card stcp-list">
				{ list.zones.map( ( zone ) => (
					<div key={ zone.id } className="stcp-row stcp-zonerow">
						<span className="stcp-area__icon" aria-hidden="true">
							<Icon name="truck" size={ 18 } />
						</span>
						<div className="stcp-row__main">
							<div className="stcp-row__title">{ zone.name }</div>
							{ zone.where && (
								<div className="stcp-muted">{ zone.where }</div>
							) }
							<div className="stcp-tags stcp-zonerow__methods">
								{ zone.methods.length ? (
									zone.methods.map( ( m, i ) => (
										<span
											key={ i }
											className={
												'stcp-tag' +
												( m.enabled
													? ''
													: ' stcp-tag--more' )
											}
										>
											{ m.title }
										</span>
									) )
								) : (
									<span className="stcp-muted">
										{ t( 'dlZoneNoMethods' ) }
									</span>
								) }
							</div>
						</div>
						{ zone.id !== 0 && movable.length > 1 && (
							<span className="stcp-zonerow__order">
								<button
									type="button"
									className="stcp-iconbtn"
									aria-label={
										t( 'dlZoneUp' ) + ': ' + zone.name
									}
									title={ t( 'dlZoneUp' ) }
									disabled={
										moving || movable[ 0 ].id === zone.id
									}
									onClick={ () => move( zone, -1 ) }
								>
									<Icon name="up" size={ 18 } />
								</button>
								<button
									type="button"
									className="stcp-iconbtn"
									aria-label={
										t( 'dlZoneDown' ) + ': ' + zone.name
									}
									title={ t( 'dlZoneDown' ) }
									disabled={
										moving ||
										movable[ movable.length - 1 ].id ===
											zone.id
									}
									onClick={ () => move( zone, 1 ) }
								>
									<Icon name="down" size={ 18 } />
								</button>
							</span>
						) }
						<button
							type="button"
							className="stcp-iconbtn"
							aria-label={ t( 'dlZoneEdit' ) + ': ' + zone.name }
							title={ t( 'dlZoneEdit' ) }
							onClick={ () => setEditing( zone ) }
						>
							<Icon name="edit" size={ 20 } />
						</button>
						{ zone.id !== 0 && (
							<button
								type="button"
								className="stcp-iconbtn stcp-area__remove"
								aria-label={
									t( 'dlZoneDelete' ) + ': ' + zone.name
								}
								title={ t( 'dlZoneDelete' ) }
								onClick={ () => setDeleting( zone ) }
							>
								<Icon name="trash" size={ 20 } />
							</button>
						) }
					</div>
				) ) }
			</div>
			<div className="stcp-actionrow stcp-gap">
				<button
					type="button"
					className="stcp-btn stcp-btn--secondary stcp-btn--dashed"
					onClick={ () => setEditing( 'new' ) }
				>
					{ t( 'dlZoneAdd' ) }
				</button>
			</div>
			<p className="stcp-help">
				<a className="stcp-link" href={ data.wc_url }>
					{ t( 'dlWcLink' ) }
				</a>
			</p>
			{ editing && (
				<ZoneSheet
					zone={ editing === 'new' ? null : editing }
					onDone={ added }
					onClose={ () => setEditing( null ) }
				/>
			) }
			{ deleting && (
				<ConfirmSheet
					title={ t( 'dlZoneDeleteTitle' ) }
					text={ deleting.name + '\n' + t( 'dlZoneDeleteText' ) }
					confirmLabel={ t( 'dlZoneDelete' ) }
					onConfirm={ remove }
					onClose={ () => setDeleting( null ) }
				/>
			) }
		</>
	);
}

/**
 * "Zone regions", as in WooCommerce: one box to search continents, countries and the regions inside countries;
 * what is chosen shows as removable tags.
 */
function PlaceField( { picked, onChange } ) {
	const [ query, setQuery ] = useState( '' );
	const [ options, setOptions ] = useState( [] );
	const [ open, setOpen ] = useState( false );
	const list = useRef( null );

	// Keep the list in view when it opens near the bottom of the sheet.
	useEffect( () => {
		if ( open && list.current && list.current.scrollIntoView ) {
			list.current.scrollIntoView( { block: 'nearest' } );
		}
	}, [ open, options ] );

	useEffect( () => {
		if ( ! open ) {
			return undefined;
		}
		let live = true;
		const timer = setTimeout( () => {
			api.get( '/shipping/places?q=' + encodeURIComponent( query ) ).then(
				( reply ) => live && setOptions( reply.places ),
				() => live && setOptions( [] )
			);
		}, 200 );
		return () => {
			live = false;
			clearTimeout( timer );
		};
	}, [ query, open ] );

	const have = new Set( picked.map( ( p ) => p.value ) );
	const choices = options.filter( ( o ) => ! have.has( o.value ) );
	// "Everywhere" stands for all places at once: it replaces the rest, and picking anything else drops it.
	const add = ( option ) => {
		onChange(
			option.kind === 'everywhere'
				? [ option ]
				: [
						...picked.filter( ( p ) => p.kind !== 'everywhere' ),
						option,
					]
		);
		setQuery( '' );
	};

	return (
		<div className="stcp-field stcp-places">
			<label className="stcp-label" htmlFor="stcp-zone-places">
				{ t( 'dlZoneRegions' ) }
			</label>
			<div className="stcp-places__box">
				{ picked.map( ( p ) => (
					<span key={ p.value } className="stcp-tag stcp-tag--pick">
						{ p.label }
						<button
							type="button"
							className="stcp-tag__x"
							aria-label={ format( 'dlZoneRemove', p.label ) }
							onClick={ () =>
								onChange(
									picked.filter(
										( x ) => x.value !== p.value
									)
								)
							}
						>
							<Icon name="x" size={ 14 } />
						</button>
					</span>
				) ) }
				<input
					id="stcp-zone-places"
					className="stcp-places__input"
					type="search"
					autoComplete="off"
					placeholder={ t( 'dlZoneSearch' ) }
					value={ query }
					onFocus={ () => setOpen( true ) }
					onBlur={ () => setTimeout( () => setOpen( false ), 150 ) }
					onChange={ ( event ) => setQuery( event.target.value ) }
					onKeyDown={ ( event ) => {
						if ( event.key === 'Enter' && choices[ 0 ] ) {
							event.preventDefault();
							add( choices[ 0 ] );
						} else if ( event.key === 'Escape' && open ) {
							event.stopPropagation(); // Closes the list only, not the sheet.
							setOpen( false );
						}
					} }
				/>
			</div>
			{ open && choices.length > 0 && (
				<ul className="stcp-placelist" role="listbox" ref={ list }>
					{ choices.map( ( o ) => (
						// eslint-disable-next-line jsx-a11y/click-events-have-key-events
						<li
							key={ o.value }
							role="option"
							aria-selected="false"
							tabIndex={ -1 }
							className="stcp-placelist__item"
							onPointerDown={ ( event ) =>
								event.preventDefault()
							}
							onClick={ () => add( o ) }
						>
							<span>{ o.label }</span>
							{ o.kind === 'continent' && (
								<span className="stcp-muted">
									{ t( 'dlZoneContinent' ) }
								</span>
							) }
							{ o.kind === 'everywhere' && (
								<span className="stcp-muted">
									{ t( 'dlZoneAllCountries' ) }
								</span>
							) }
						</li>
					) ) }
				</ul>
			) }
		</div>
	);
}

function ZoneSheet( { zone, onDone, onClose } ) {
	const fresh = ! zone;
	const everywhereElse = !! zone && zone.id === 0; // Has no name or places of its own.
	const [ name, setName ] = useState( zone ? zone.name : '' );
	const [ picked, setPicked ] = useState( zone ? zone.places : [] );
	const [ postcodes, setPostcodes ] = useState(
		zone ? zone.postcodes.join( '\n' ) : ''
	);
	const [ showPostcodes, setShowPostcodes ] = useState(
		!! zone && zone.postcodes.length > 0
	);
	const [ delivery, setDelivery ] = useState( zone ? zone.delivery : true );
	const [ busy, setBusy ] = useState( false );

	const save = async () => {
		setBusy( true );
		try {
			const body = {
				name,
				places: picked.map( ( p ) => p.value ),
				postcodes: postcodes
					.split( /[\n,]+/ )
					.map( ( x ) => x.trim() )
					.filter( Boolean ),
				delivery,
			};
			const reply = fresh
				? await api.post( '/shipping/zones', body )
				: await api.post( '/shipping/zones/' + zone.id, body );
			onDone( reply, fresh );
			onClose();
		} catch ( e ) {
			toast( e.message, 'error' );
		} finally {
			setBusy( false );
		}
	};

	let title = t( 'dlZoneEdit' );
	if ( fresh ) {
		title = t( 'dlZoneAdd' );
	}

	return (
		<Sheet title={ title } onClose={ onClose }>
			<div className="stcp-form">
				{ everywhereElse ? (
					<p className="stcp-muted">{ t( 'dlZoneElseNote' ) }</p>
				) : (
					<>
						<TextField
							id="stcp-zone-name"
							label={ t( 'dlZoneName' ) }
							value={ name }
							onChange={ setName }
						/>
						<PlaceField picked={ picked } onChange={ setPicked } />
						{ showPostcodes ? (
							<TextField
								id="stcp-zone-postcodes"
								label={ t( 'dlZonePostcodes' ) }
								multiline
								rows={ 3 }
								help={ t( 'dlZonePostcodesHelp' ) }
								value={ postcodes }
								onChange={ setPostcodes }
							/>
						) : (
							<button
								type="button"
								className="stcp-link stcp-linkbtn"
								onClick={ () => setShowPostcodes( true ) }
							>
								{ t( 'dlZoneLimit' ) }
							</button>
						) }
					</>
				) }
				<label className="stcp-check" htmlFor="stcp-zone-delivery">
					<input
						type="checkbox"
						id="stcp-zone-delivery"
						checked={ delivery }
						onChange={ ( event ) =>
							setDelivery( event.target.checked )
						}
					/>
					<span>{ t( 'dlZoneDelivery' ) }</span>
				</label>
				<button
					type="button"
					className="stcp-btn stcp-btn--primary stcp-btn--block"
					disabled={ busy }
					onClick={ save }
				>
					{ fresh ? t( 'dlZoneSave' ) : t( 'dlZoneUpdate' ) }
				</button>
			</div>
		</Sheet>
	);
}

/** A charge: a number box with the currency symbol in front of it. */
function MoneyField( { id, label, symbol, value, onChange } ) {
	return (
		<div className="stcp-field">
			<label className="stcp-label" htmlFor={ id }>
				{ label }
			</label>
			<div className="stcp-money">
				<span className="stcp-money__sym" aria-hidden="true">
					{ symbol }
				</span>
				<input
					className="stcp-input"
					id={ id }
					type="text"
					inputMode="decimal"
					value={ value ?? '' }
					onChange={ ( event ) => onChange( event.target.value ) }
				/>
			</div>
		</div>
	);
}

function AreaRow( {
	rule,
	districtName,
	symbol,
	onChange,
	onPick,
	onRemove,
	onToggle,
} ) {
	const SHOWN = 6;
	const names = rule.districts.map( ( c ) => districtName[ c ] || c );
	const body = 'stcp-area-body-' + rule.key;
	const summary = [
		rule.charge !== '' ? symbol + ' ' + rule.charge : null,
		// One region by name; several as a count.
		( rule.districts.length > 1 &&
			format( 'dlCount', rule.districts.length ) ) ||
			names[ 0 ] ||
			t( 'dlNoDistricts' ),
	]
		.filter( Boolean )
		.join( ' · ' );

	return (
		<div className={ 'stcp-area' + ( rule.open ? ' is-open' : '' ) }>
			<div className="stcp-area__head">
				<button
					type="button"
					className="stcp-area__toggle"
					aria-expanded={ rule.open }
					aria-controls={ body }
					onClick={ onToggle }
				>
					<span className="stcp-area__icon" aria-hidden="true">
						<Icon name="globe" size={ 18 } />
					</span>
					<span className="stcp-area__text">
						<strong className="stcp-area__title">
							{ rule.name || t( 'dlNewArea' ) }
						</strong>
						<span className="stcp-muted">{ summary }</span>
					</span>
					<Icon name={ rule.open ? 'up' : 'down' } size={ 18 } />
				</button>
				<button
					type="button"
					className="stcp-iconbtn stcp-area__remove"
					aria-label={ t( 'dlRemoveArea' ) + ': ' + rule.name }
					title={ t( 'dlRemoveArea' ) }
					onClick={ onRemove }
				>
					<Icon name="trash" size={ 20 } />
				</button>
			</div>
			<div className="stcp-area__body" id={ body } hidden={ ! rule.open }>
				<div className="stcp-fieldgrid">
					<TextField
						id={ 'stcp-dl-name-' + rule.key }
						label={ t( 'dlAreaName' ) }
						value={ rule.name }
						onChange={ ( value ) =>
							onChange( { ...rule, name: value } )
						}
					/>
					<MoneyField
						id={ 'stcp-dl-charge-' + rule.key }
						label={ t( 'dlAreaCharge' ) }
						symbol={ symbol }
						value={ rule.charge }
						onChange={ ( value ) =>
							onChange( { ...rule, charge: value } )
						}
					/>
				</div>
				<div className="stcp-area__regions">
					<div className="stcp-label">{ t( 'dlAreaDistricts' ) }</div>
					<div className="stcp-tags">
						{ names.length ? (
							<>
								{ names.slice( 0, SHOWN ).map( ( name ) => (
									<span key={ name } className="stcp-tag">
										{ name }
									</span>
								) ) }
								{ names.length > SHOWN && (
									<span className="stcp-tag stcp-tag--more">
										{ '+' + ( names.length - SHOWN ) }
									</span>
								) }
							</>
						) : (
							<span className="stcp-muted">
								{ t( 'dlNoDistricts' ) }
							</span>
						) }
						<button
							type="button"
							className="stcp-btn stcp-btn--secondary stcp-btn--small"
							onClick={ onPick }
						>
							{ t( 'dlChoose' ) }
						</button>
					</div>
				</div>
			</div>
		</div>
	);
}

const NO_MANAGER = {
	autoComplete: 'off',
	'data-lpignore': 'true',
	'data-1p-ignore': 'true',
	'data-bwignore': 'true',
};

/** The header of a courier card: its name, an on/off switch, and (when on) whether it is connected. */
function CourierHead( { title, on, connected, onToggle } ) {
	return (
		<div className="stcp-courier__head">
			<div className="stcp-row__title">
				{ title }
				{ on && (
					<span className="stcp-badge">
						{ connected
							? t( 'dlSfConnected' )
							: t( 'dlSfNotConnected' ) }
					</span>
				) }
			</div>
			<Toggle checked={ on } label={ title } onToggle={ onToggle } />
		</div>
	);
}

function switchCourier( courier, enabled ) {
	return api.post( '/shipping/couriers/enabled', { courier, enabled } );
}

/** Copy a value to the clipboard. Works on plain-http local sites too, where navigator.clipboard is not offered. */
function copyText( text, input ) {
	if ( window.navigator.clipboard && window.isSecureContext ) {
		return window.navigator.clipboard.writeText( text );
	}
	if ( ! input ) {
		return Promise.reject( new Error( 'no field' ) );
	}
	const type = input.type;
	input.type = 'text';
	input.select();
	const done = document.execCommand( 'copy' );
	input.type = type;
	return done ? Promise.resolve() : Promise.reject( new Error( 'copy' ) );
}

/** A read-only value with a Copy button; a secret one is hidden until "show" is pressed (the copy is always the real value). */
function CopyField( { id, label, value, secret = false } ) {
	const [ shown, setShown ] = useState( ! secret );
	const field = useRef( null );

	const copy = () =>
		copyText( value, field.current )
			.then( () => toast( t( 'dlSfCopied' ) ) )
			.catch( () => toast( t( 'dlSfCopyFail' ), 'error' ) );

	return (
		<div className="stcp-copyfield">
			<label className="stcp-label" htmlFor={ id }>
				{ label }
			</label>
			<div className="stcp-copyfield__row">
				<input
					id={ id }
					ref={ field }
					className="stcp-input"
					type={ shown ? 'text' : 'password' }
					value={ value || '' }
					readOnly
					autoComplete="off"
					onFocus={ ( event ) => event.target.select() }
				/>
				{ secret && (
					<button
						type="button"
						className="stcp-btn stcp-btn--secondary stcp-copyfield__btn"
						aria-pressed={ shown }
						aria-label={ shown ? t( 'dlSfHide' ) : t( 'dlSfShow' ) }
						title={ shown ? t( 'dlSfHide' ) : t( 'dlSfShow' ) }
						onClick={ () => setShown( ! shown ) }
					>
						<Icon name="eye" size={ 18 } />
					</button>
				) }
				<button
					type="button"
					className="stcp-btn stcp-btn--secondary stcp-copyfield__btn"
					onClick={ copy }
				>
					{ t( 'dlSfCopy' ) }
				</button>
			</div>
		</div>
	);
}

/** Steadfast's own figures for your parcels (its Stats page): total booked, delivered, pending / in review, cancelled. */
function SteadfastAnalytics() {
	const [ range, setRange ] = useState( '30d' );
	const { data, error, loading, reload } = useApi(
		'/shipping/steadfast/stats?range=' + range
	);

	return (
		<section className="stcp-sf-stats">
			<div className="stcp-sf-stats__head">
				<span className="stcp-sf-stats__icon" aria-hidden="true">
					<Icon name="truck" size={ 20 } />
				</span>
				<div className="stcp-sf-stats__title">
					{ data ? data.title : 'Steadfast Analytics' }
				</div>
				<Select
					label={ t( 'dlSfRange' ) }
					value={ range }
					options={ [
						[ '7d', 'dlSfRange7' ],
						[ '30d', 'dlSfRange30' ],
						[ 'month', 'dlSfRangeMonth' ],
					].map( ( [ value, label ] ) => ( {
						value,
						label: t( label ),
					} ) ) }
					onChange={ setRange }
				/>
			</div>
			{ error && <ErrorState message={ error } onRetry={ reload } /> }
			{ ! error && ( loading || ! data ) && <Skeleton rows={ 3 } /> }
			{ ! error && ! loading && data && <ParcelStats stats={ data } /> }
		</section>
	);
}

/** Steadfast Courier: connect the account (the keys are checked before they are saved), see the balance, disconnect. */
function SteadfastCard() {
	const { data, error, loading, reload } = useApi( '/shipping/steadfast' );
	const [ apiKey, setApiKey ] = useState( '' );
	const [ secret, setSecret ] = useState( '' );
	const [ busy, setBusy ] = useState( false );
	const [ balance, setBalance ] = useState( '' );
	const [ leaving, setLeaving ] = useState( false );

	if ( error ) {
		return <ErrorState message={ error } onRetry={ reload } />;
	}
	if ( loading || ! data ) {
		return <Skeleton rows={ 2 } />;
	}

	const connect = async () => {
		setBusy( true );
		try {
			const reply = await api.post( '/shipping/steadfast', {
				api_key: apiKey,
				secret_key: secret,
			} );
			setBalance( reply.balance );
			setApiKey( '' );
			setSecret( '' );
			toast( t( 'dlSfDone' ) );
			reload();
		} catch ( e ) {
			toast( e.message, 'error' );
		} finally {
			setBusy( false );
		}
	};

	const checkBalance = async () => {
		setBusy( true );
		try {
			const reply = await api.get( '/shipping/steadfast/balance' );
			setBalance( reply.balance );
		} catch ( e ) {
			toast( e.message, 'error' );
		} finally {
			setBusy( false );
		}
	};

	const showBangladesh = async () => {
		await api.post( '/shipping/couriers/bangladesh', { show: true } );
		reload();
	};

	const disconnect = async () => {
		await api.delete( '/shipping/steadfast' );
		setBalance( '' );
		toast( t( 'dlSfGone' ) );
		reload();
	};

	if ( ! data.available ) {
		return (
			<section className="stcp-card stcp-note">
				<span className="stcp-note__icon" aria-hidden="true">
					<Icon name="truck" size={ 20 } />
				</span>
				<div>
					<p className="stcp-muted">
						{ format( 'dlBdHidden', data.country || '—' ) }
					</p>
					<button className="stcp-btn" onClick={ showBangladesh }>
						{ t( 'dlBdShow' ) }
					</button>
				</div>
			</section>
		);
	}

	return (
		<section className="stcp-card stcp-form">
			<CourierHead
				title={ t( 'dlSfTitle' ) }
				on={ data.enabled }
				connected={ data.connected }
				onToggle={ async ( on ) => {
					await switchCourier( 'steadfast', on );
					reload();
				} }
			/>
			{ data.enabled &&
				( data.connected ? (
					<>
						<p className="stcp-muted">
							{ format( 'dlSfKeyEnds', data.key_hint ) }
						</p>
						<div className="stcp-actionrow stcp-actionrow--compact">
							<button
								type="button"
								className="stcp-btn stcp-btn--secondary"
								disabled={ busy }
								onClick={ checkBalance }
							>
								{ t( 'dlSfBalance' ) }
							</button>
							<button
								type="button"
								className="stcp-btn stcp-btn--secondary"
								onClick={ () => setLeaving( true ) }
							>
								{ t( 'dlSfDisconnect' ) }
							</button>
						</div>
						{ balance && (
							<p>
								<strong>
									{ format( 'dlSfBalanceIs', balance ) }
								</strong>
							</p>
						) }
						<SteadfastAnalytics />
						<Extension name="courier-score/settings" />
						<details className="stcp-sfcard stcp-sf-hook">
							<summary className="stcp-sfcard__head">
								<span
									className="stcp-sfcard__icon"
									aria-hidden="true"
								>
									<Icon name="zap" size={ 20 } />
								</span>
								<span className="stcp-sfcard__title">
									{ t( 'dlSfHookTitle' ) }
								</span>
								<span
									className="stcp-sfcard__chev"
									aria-hidden="true"
								>
									<Icon name="down" size={ 18 } />
								</span>
							</summary>
							<p className="stcp-sfopt__help">
								{ t( 'dlSfHookHelp' ) }
							</p>
							<CopyField
								id="stcp-sf-hook-url"
								label={ t( 'dlSfHookUrl' ) }
								value={ data.webhook_url }
							/>
							<CopyField
								id="stcp-sf-hook-token"
								label={ t( 'dlSfHookToken' ) }
								value={ data.webhook_token }
								secret
							/>
						</details>
					</>
				) : (
					<>
						<p className="stcp-muted">{ t( 'dlSfHelp' ) }</p>
						<TextField
							id="stcp-sf-key"
							label={ t( 'dlSfApiKey' ) }
							type="password"
							value={ apiKey }
							onChange={ setApiKey }
							inputProps={ NO_MANAGER }
						/>
						<TextField
							id="stcp-sf-secret"
							label={ t( 'dlSfSecretKey' ) }
							type="password"
							value={ secret }
							onChange={ setSecret }
							help={ t( 'dlSfSecretNote' ) }
							inputProps={ NO_MANAGER }
						/>
						<button
							type="button"
							className="stcp-btn stcp-btn--primary"
							disabled={
								busy || ! apiKey.trim() || ! secret.trim()
							}
							onClick={ connect }
						>
							{ t( 'dlSfConnect' ) }
						</button>
					</>
				) ) }
			{ leaving && (
				<ConfirmSheet
					title={ t( 'dlSfDisconnectTitle' ) }
					text={ t( 'dlSfDisconnectText' ) }
					confirmLabel={ t( 'dlSfDisconnect' ) }
					onConfirm={ disconnect }
					onClose={ () => setLeaving( false ) }
				/>
			) }
		</section>
	);
}

/** Pathao Courier: log in once (the password is not kept), pick the pickup store, disconnect. */
function PathaoCard() {
	const { data, error, loading, reload } = useApi( '/shipping/pathao' );
	const [ form, setForm ] = useState( {
		client_id: '',
		client_secret: '',
		username: '',
		password: '',
		sandbox: false,
	} );
	const [ busy, setBusy ] = useState( false );
	const [ leaving, setLeaving ] = useState( false );

	if ( error ) {
		return <ErrorState message={ error } onRetry={ reload } />;
	}
	if ( loading || ! data ) {
		return <Skeleton rows={ 2 } />;
	}
	if ( ! data.available ) {
		return null;
	}

	const set = ( key ) => ( value ) => setForm( { ...form, [ key ]: value } );

	const connect = async () => {
		setBusy( true );
		try {
			await api.post( '/shipping/pathao', form );
			setForm( {
				client_id: '',
				client_secret: '',
				username: '',
				password: '',
				sandbox: false,
			} );
			toast( t( 'dlPaDone' ) );
			reload();
		} catch ( e ) {
			toast( e.message, 'error' );
		} finally {
			setBusy( false );
		}
	};

	const chooseStore = async ( storeId ) => {
		try {
			await api.post( '/shipping/pathao/store', { store_id: storeId } );
			toast( t( 'dlPaStoreSaved' ) );
			reload();
		} catch ( e ) {
			toast( e.message, 'error' );
		}
	};

	const disconnect = async () => {
		await api.delete( '/shipping/pathao' );
		toast( t( 'dlPaGone' ) );
		reload();
	};

	const ready =
		form.client_id.trim() &&
		form.client_secret.trim() &&
		form.username.trim() &&
		form.password;

	return (
		<section className="stcp-card stcp-form">
			<CourierHead
				title={ t( 'dlPaTitle' ) }
				on={ data.enabled }
				connected={ data.connected }
				onToggle={ async ( on ) => {
					await switchCourier( 'pathao', on );
					reload();
				} }
			/>
			{ data.enabled &&
				( data.connected ? (
					<>
						<p className="stcp-muted">
							{ format( 'dlSfKeyEnds', data.key_hint ) }
							{ data.sandbox ? ' · ' + t( 'dlPaTestMode' ) : '' }
						</p>
						{ data.stores.length ? (
							<>
								<label
									className="stcp-label"
									htmlFor="stcp-pa-store"
								>
									{ t( 'dlPaStore' ) }
								</label>
								<Select
									block
									id="stcp-pa-store"
									value={ data.store_id }
									options={ [
										...( data.store_id
											? []
											: [
													{
														value: '',
														label: t(
															'dlPaStoreChoose'
														),
													},
												] ),
										...data.stores.map( ( store ) => ( {
											value: store.id,
											label: store.name,
										} ) ),
									] }
									onChange={ chooseStore }
								/>
							</>
						) : (
							<p className="stcp-muted">
								{ t( 'dlPaStoreNone' ) }
							</p>
						) }
						<div className="stcp-actionrow stcp-actionrow--compact">
							<button
								type="button"
								className="stcp-btn stcp-btn--secondary"
								onClick={ () => setLeaving( true ) }
							>
								{ t( 'dlSfDisconnect' ) }
							</button>
						</div>
					</>
				) : (
					<>
						<p className="stcp-muted">{ t( 'dlPaHelp' ) }</p>
						<TextField
							id="stcp-pa-id"
							label={ t( 'dlPaClientId' ) }
							type="password"
							value={ form.client_id }
							onChange={ set( 'client_id' ) }
							inputProps={ NO_MANAGER }
						/>
						<TextField
							id="stcp-pa-secret"
							label={ t( 'dlPaClientSecret' ) }
							type="password"
							value={ form.client_secret }
							onChange={ set( 'client_secret' ) }
							inputProps={ NO_MANAGER }
						/>
						<TextField
							id="stcp-pa-user"
							label={ t( 'dlPaEmail' ) }
							value={ form.username }
							onChange={ set( 'username' ) }
							inputProps={ NO_MANAGER }
						/>
						<TextField
							id="stcp-pa-pass"
							label={ t( 'dlPaPassword' ) }
							type="password"
							value={ form.password }
							onChange={ set( 'password' ) }
							inputProps={ NO_MANAGER }
						/>
						<label className="stcp-check" htmlFor="stcp-pa-sandbox">
							<input
								id="stcp-pa-sandbox"
								type="checkbox"
								checked={ form.sandbox }
								onChange={ ( event ) =>
									set( 'sandbox' )( event.target.checked )
								}
							/>
							<span>{ t( 'dlPaSandbox' ) }</span>
						</label>
						<button
							type="button"
							className="stcp-btn stcp-btn--primary"
							disabled={ busy || ! ready }
							onClick={ connect }
						>
							{ t( 'dlSfConnect' ) }
						</button>
					</>
				) ) }
			{ leaving && (
				<ConfirmSheet
					title={ t( 'dlPaDisconnectTitle' ) }
					text={ t( 'dlSfDisconnectText' ) }
					confirmLabel={ t( 'dlSfDisconnect' ) }
					onConfirm={ disconnect }
					onClose={ () => setLeaving( false ) }
				/>
			) }
		</section>
	);
}

/** RedX: save the API access token (tested when RedX allows it), disconnect. */
function RedxCard() {
	const { data, error, loading, reload } = useApi( '/shipping/redx' );
	const [ token, setToken ] = useState( '' );
	const [ busy, setBusy ] = useState( false );
	const [ leaving, setLeaving ] = useState( false );

	if ( error ) {
		return <ErrorState message={ error } onRetry={ reload } />;
	}
	if ( loading || ! data ) {
		return <Skeleton rows={ 2 } />;
	}
	if ( ! data.available ) {
		return null;
	}

	const connect = async () => {
		setBusy( true );
		try {
			const reply = await api.post( '/shipping/redx', { token } );
			setToken( '' );
			toast( t( reply.tested ? 'dlRxDone' : 'dlRxDoneUntested' ) );
			reload();
		} catch ( e ) {
			toast( e.message, 'error' );
		} finally {
			setBusy( false );
		}
	};

	const disconnect = async () => {
		await api.delete( '/shipping/redx' );
		toast( t( 'dlRxGone' ) );
		reload();
	};

	return (
		<section className="stcp-card stcp-form">
			<CourierHead
				title={ t( 'dlRxTitle' ) }
				on={ data.enabled }
				connected={ data.connected }
				onToggle={ async ( on ) => {
					await switchCourier( 'redx', on );
					reload();
				} }
			/>
			{ data.enabled &&
				( data.connected ? (
					<>
						<p className="stcp-muted">
							{ format( 'dlSfKeyEnds', data.key_hint ) }
						</p>
						<div className="stcp-actionrow stcp-actionrow--compact">
							<button
								type="button"
								className="stcp-btn stcp-btn--secondary"
								onClick={ () => setLeaving( true ) }
							>
								{ t( 'dlSfDisconnect' ) }
							</button>
						</div>
					</>
				) : (
					<>
						<p className="stcp-muted">{ t( 'dlRxHelp' ) }</p>
						<TextField
							id="stcp-rx-token"
							label={ t( 'dlRxToken' ) }
							type="password"
							value={ token }
							onChange={ setToken }
							help={ t( 'dlSfSecretNote' ) }
							inputProps={ NO_MANAGER }
						/>
						<button
							type="button"
							className="stcp-btn stcp-btn--primary"
							disabled={ busy || ! token.trim() }
							onClick={ connect }
						>
							{ t( 'dlSfConnect' ) }
						</button>
					</>
				) ) }
			{ leaving && (
				<ConfirmSheet
					title={ t( 'dlRxDisconnectTitle' ) }
					text={ t( 'dlSfDisconnectText' ) }
					confirmLabel={ t( 'dlSfDisconnect' ) }
					onConfirm={ disconnect }
					onClose={ () => setLeaving( false ) }
				/>
			) }
		</section>
	);
}

export function Delivery() {
	const {
		data: loaded,
		error,
		loading,
		reload,
	} = useApi( '/shipping/rates' );
	const [ data, setData ] = useState( null );
	const [ form, setForm ] = useState( null );
	const [ picking, setPicking ] = useState( null );
	const [ saving, setSaving ] = useState( false );
	const [ regions, setRegions ] = useState( [] );
	const [ chargesOpen, setChargesOpen ] = useState( false );

	useEffect( () => {
		if ( loaded ) {
			setData( loaded );
			setForm( toForm( loaded.rates ) );
			setRegions( loaded.districts );
		}
	}, [ loaded ] );

	const districtName = useMemo(
		() => Object.fromEntries( regions.map( ( d ) => [ d.code, d.name ] ) ),
		[ regions ]
	);

	if ( error ) {
		return <ErrorState message={ error } onRetry={ reload } />;
	}
	if ( loading || ! data || ! form ) {
		return <Skeleton />;
	}

	const set = ( key, value ) => setForm( { ...form, [ key ]: value } );
	const setRules = ( rules ) => setForm( { ...form, rules } );
	const addRule = ( rule ) =>
		setRules( [ ...form.rules, { key: ++nextKey, open: true, ...rule } ] );
	const hasRegions = regions.length > 0;

	// Another country has other regions: fetch them, and clear the old ones from the areas.
	const changeCountry = async ( code ) => {
		try {
			const reply = await api.get( '/shipping/regions?country=' + code );
			const hadAny = form.rules.some( ( r ) => r.districts.length );
			setRegions( reply.regions );
			setForm( {
				...form,
				country: code,
				rules: reply.regions.length
					? form.rules.map( ( r ) => ( { ...r, districts: [] } ) )
					: [],
			} );
			if ( hadAny ) {
				toast( t( 'dlRegionsCleared' ), 'info' );
			}
		} catch ( e ) {
			toast( e.message, 'error' );
		}
	};

	const save = async () => {
		setSaving( true );
		try {
			const reply = await api.post( '/shipping/rates', {
				...form,
				rules: form.rules.map( ( { name, charge, districts } ) => ( {
					name,
					charge,
					districts,
				} ) ),
			} );
			setData( reply );
			setRegions( reply.districts );
			setForm( toForm( reply.rates ) ); // Show what the server stored (cleaned numbers, empty areas dropped).
			toast( t( 'saved' ) );
		} catch ( e ) {
			toast( e.message, 'error' );
		} finally {
			setSaving( false );
		}
	};

	const pickingRule =
		picking && form.rules.find( ( r ) => r.key === picking );

	return (
		<>
			<ZoneStatus
				data={ data }
				onSetUp={ ( reply ) => setData( { ...data, ...reply } ) }
			/>
			<ZonesSection data={ data } onRates={ setData } />
			<h2 className="stcp-section-title">{ t( 'dlChargesTitle' ) }</h2>
			<section className="stcp-card stcp-charges">
				<button
					type="button"
					className="stcp-charges__toggle"
					aria-expanded={ chargesOpen }
					aria-controls="stcp-charges-body"
					onClick={ () => setChargesOpen( ! chargesOpen ) }
				>
					<span className="stcp-area__icon" aria-hidden="true">
						<Icon name="cash" size={ 18 } />
					</span>
					<span className="stcp-area__text">
						<strong className="stcp-area__title">
							{ data.country.name }
						</strong>
						<span className="stcp-muted">
							{ [
								form.title,
								data.currency + ' ' + form.default_charge,
								Number( form.free_over ) > 0
									? format(
											'dlFreeFrom',
											data.currency + ' ' + form.free_over
										)
									: null,
							]
								.filter( Boolean )
								.join( ' · ' ) }
						</span>
					</span>
					<Icon name={ chargesOpen ? 'up' : 'down' } size={ 18 } />
				</button>
				<div
					className="stcp-form stcp-charges__body"
					id="stcp-charges-body"
					hidden={ ! chargesOpen }
				>
					<div className="stcp-fieldgrid">
						<div className="stcp-field">
							<label
								className="stcp-label"
								htmlFor="stcp-dl-country"
							>
								{ t( 'dlCountry' ) }
							</label>
							<Select
								block
								id="stcp-dl-country"
								value={ form.country }
								options={ data.countries.map( ( c ) => ( {
									value: c.code,
									label: c.name,
								} ) ) }
								onChange={ changeCountry }
							/>
							<p className="stcp-help">
								{ t( 'dlCountryHelp' ) }
							</p>
						</div>
						<TextField
							id="stcp-dl-title"
							label={ t( 'dlLabel' ) }
							value={ form.title }
							onChange={ ( value ) => set( 'title', value ) }
						/>
					</div>
					<div className="stcp-fieldgrid">
						<MoneyField
							id="stcp-dl-default_charge"
							label={ t( 'dlDefault' ) }
							symbol={ data.currency }
							value={ form.default_charge }
							onChange={ ( value ) =>
								set( 'default_charge', value )
							}
						/>
						<MoneyField
							id="stcp-dl-free_over"
							label={ t( 'dlFreeOver' ) }
							symbol={ data.currency }
							value={ form.free_over }
							onChange={ ( value ) => set( 'free_over', value ) }
						/>
					</div>
				</div>
			</section>
			{ hasRegions ? (
				<>
					<h2 className="stcp-section-title">
						{ t( 'dlAreasTitle' ) }
					</h2>
					<p className="stcp-help">{ t( 'dlAreasHelp' ) }</p>
					{ form.rules.length > 0 && (
						<div className="stcp-card stcp-list">
							{ form.rules.map( ( rule ) => (
								<AreaRow
									key={ rule.key }
									rule={ rule }
									districtName={ districtName }
									symbol={ data.currency }
									onToggle={ () =>
										setRules(
											form.rules.map( ( r ) =>
												r.key === rule.key
													? { ...r, open: ! r.open }
													: r
											)
										)
									}
									onChange={ ( next ) =>
										setRules(
											form.rules.map( ( r ) =>
												r.key === rule.key ? next : r
											)
										)
									}
									onPick={ () => setPicking( rule.key ) }
									onRemove={ () =>
										setRules(
											form.rules.filter(
												( r ) => r.key !== rule.key
											)
										)
									}
								/>
							) ) }
						</div>
					) }
					<div className="stcp-actionrow stcp-gap">
						<button
							type="button"
							className="stcp-btn stcp-btn--secondary stcp-btn--dashed"
							onClick={ () =>
								addRule( {
									name: '',
									charge: '',
									districts: [],
								} )
							}
						>
							{ t( 'dlAddArea' ) }
						</button>
					</div>
				</>
			) : (
				<p className="stcp-muted">{ t( 'dlNoRegions' ) }</p>
			) }
			<div className="stcp-savebar">
				<button
					type="button"
					className="stcp-btn stcp-btn--primary"
					disabled={ saving }
					onClick={ save }
				>
					{ t( 'dlSave' ) }
				</button>
			</div>
			<h2 className="stcp-section-title">{ t( 'dlCouriersTitle' ) }</h2>
			<section className="stcp-card stcp-note">
				<span className="stcp-note__icon" aria-hidden="true">
					<Icon name="truck" size={ 20 } />
				</span>
				<p className="stcp-muted">{ t( 'dlCouriersHelp' ) }</p>
			</section>
			<SteadfastCard />
			<PathaoCard />
			<RedxCard />
			{ pickingRule && (
				<DistrictPicker
					districts={ regions }
					rule={ pickingRule }
					rules={ form.rules }
					onDone={ ( codes ) =>
						setRules(
							form.rules.map( ( r ) =>
								r.key === pickingRule.key
									? { ...r, districts: codes }
									: r
							)
						)
					}
					onClose={ () => setPicking( null ) }
				/>
			) }
		</>
	);
}
