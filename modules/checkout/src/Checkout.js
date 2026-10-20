// Checkout settings: phone check, and which form fields to show and in what order.

import {
	ErrorState,
	Icon,
	Skeleton,
	Toggle,
	t,
	useApp,
	useSettings,
} from '@storecockpit/app';

function FieldRow( { name, index, total, locked, hidden, onShow, onMove } ) {
	return (
		<div className={ 'stcp-field-row' + ( hidden ? ' is-hidden' : '' ) }>
			<div className="stcp-row__main">
				<div className="stcp-row__title">{ t( 'fld_' + name ) }</div>
			</div>
			{ locked ? (
				<span className="stcp-muted">{ t( 'coLocked' ) }</span>
			) : (
				<Toggle
					checked={ ! hidden }
					label={ t( 'fld_' + name ) }
					onToggle={ onShow }
				/>
			) }
			<button
				type="button"
				className="stcp-iconbtn"
				aria-label={ t( 'coUp' ) + ': ' + t( 'fld_' + name ) }
				disabled={ index === 0 }
				onClick={ () => onMove( -1 ) }
			>
				<Icon name="up" size={ 20 } />
			</button>
			<button
				type="button"
				className="stcp-iconbtn"
				aria-label={ t( 'coDown' ) + ': ' + t( 'fld_' + name ) }
				disabled={ index === total - 1 }
				onClick={ () => onMove( 1 ) }
			>
				<Icon name="down" size={ 20 } />
			</button>
		</div>
	);
}

export function Checkout() {
	const { modules } = useApp();
	const meta = ( modules.find( ( m ) => m.id === 'checkout' ) || {} )
		.data || {
		locked: [],
		short: [],
		default_order: [],
	};
	const form = useSettings( 'checkout' );

	if ( form.error ) {
		return <ErrorState message={ form.error } onRetry={ form.reload } />;
	}
	if ( form.loading ) {
		return <Skeleton />;
	}

	const { values, set } = form;
	const order = values.field_order;

	const move = ( key, delta ) => {
		const index = order.indexOf( key );
		const target = index + delta;
		if ( index < 0 || target < 0 || target >= order.length ) {
			return;
		}
		const next = [ ...order ];
		[ next[ index ], next[ target ] ] = [ next[ target ], next[ index ] ];
		set( 'field_order', next );
	};

	const show = ( key, visible ) =>
		set(
			'field_hidden',
			visible
				? values.field_hidden.filter( ( k ) => k !== key )
				: [ ...values.field_hidden.filter( ( k ) => k !== key ), key ]
		);

	return (
		<>
			<h2 className="stcp-section-title">{ t( 'coPhoneTitle' ) }</h2>
			<section className="stcp-card stcp-form">
				<div className="stcp-between">
					<span className="stcp-label">{ t( 'coPhoneOn' ) }</span>
					<Toggle
						checked={ !! values.bd_phone_validation }
						label={ t( 'coPhoneOn' ) }
						onToggle={ ( next ) =>
							set( 'bd_phone_validation', next )
						}
					/>
				</div>
				<p className="stcp-help">{ t( 'coPhoneHelp' ) }</p>
			</section>

			<h2 className="stcp-section-title">{ t( 'coFieldsTitle' ) }</h2>
			<section className="stcp-card stcp-form">
				<div className="stcp-between">
					<span className="stcp-label">{ t( 'coFieldsOn' ) }</span>
					<Toggle
						checked={ !! values.customize_fields }
						label={ t( 'coFieldsOn' ) }
						onToggle={ ( next ) => set( 'customize_fields', next ) }
					/>
				</div>
				<p className="stcp-help">{ t( 'coFieldsHelp' ) }</p>
				<div className="stcp-actionrow">
					<button
						type="button"
						className="stcp-btn stcp-btn--secondary"
						onClick={ () =>
							form.setValues( {
								...values,
								customize_fields: true,
								field_hidden: meta.short.filter(
									( key ) => ! meta.locked.includes( key )
								),
							} )
						}
					>
						{ t( 'coShort' ) }
					</button>
					<button
						type="button"
						className="stcp-btn stcp-btn--secondary"
						onClick={ () =>
							form.setValues( {
								...values,
								field_order: meta.default_order.length
									? [ ...meta.default_order ]
									: order,
								field_hidden: [],
							} )
						}
					>
						{ t( 'coReset' ) }
					</button>
				</div>
				<p className="stcp-help">{ t( 'coShortHelp' ) }</p>
			</section>

			<div className="stcp-card stcp-list">
				{ order.map( ( key, index ) => {
					const locked = meta.locked.includes( key );
					return (
						<FieldRow
							key={ key }
							name={ key }
							index={ index }
							total={ order.length }
							locked={ locked }
							hidden={
								! locked && values.field_hidden.includes( key )
							}
							onShow={ ( visible ) => show( key, visible ) }
							onMove={ ( delta ) => move( key, delta ) }
						/>
					);
				} ) }
			</div>
			<p className="stcp-help stcp-gap">{ t( 'coClassicNote' ) }</p>
			<button
				type="button"
				className="stcp-btn stcp-btn--primary stcp-btn--block"
				disabled={ form.saving }
				onClick={ () => form.save().catch( () => {} ) }
			>
				{ t( 'coSave' ) }
			</button>
		</>
	);
}
