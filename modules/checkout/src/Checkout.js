// Checkout settings: phone check, and which form fields to show and in what order.

import { useRef, useState } from '@wordpress/element';
import {
	ErrorState,
	Icon,
	Select,
	Sheet,
	Skeleton,
	Toggle,
	t,
	toast,
	useApp,
	useSettings,
} from '@storecockpit/app';
import { RuleBlock } from './RuleBlock';

const SHORTCODE = '[storecockpit_checkout]';
const DESIGNS = [ 'side', 'single', 'summary' ];

/** A picture of the checkout in each layout (assets/img/checkout-*.webp), so the choice can be seen. */
function Sketch( { design } ) {
	return (
		<img
			className="stcp-rpdesigns__img"
			src={ window.STCP.assets + 'img/checkout-' + design + '.webp' }
			alt=""
			loading="lazy"
		/>
	);
}

function DesignCard( { value, onPick, onSave, saving } ) {
	return (
		<>
			<h2 className="stcp-section-title">{ t( 'coDesignTitle' ) }</h2>
			<section className="stcp-card stcp-form">
				<div
					className="stcp-rpdesigns"
					role="radiogroup"
					aria-label={ t( 'coDesignTitle' ) }
				>
					{ DESIGNS.map( ( design ) => {
						const key =
							design.charAt( 0 ).toUpperCase() +
							design.slice( 1 );
						return (
							<button
								key={ design }
								type="button"
								role="radio"
								aria-checked={ value === design }
								aria-label={ t( 'coDesign' + key ) }
								className={
									'stcp-rpdesigns__item' +
									( value === design ? ' is-active' : '' )
								}
								onClick={ () => onPick( design ) }
							>
								<Sketch design={ design } />
							</button>
						);
					} ) }
				</div>
				<p className="stcp-help">{ t( 'coDesignHelp' ) }</p>
				<div className="stcp-actionrow stcp-actionrow--end stcp-actionrow--compact">
					<button
						type="button"
						className="stcp-btn stcp-btn--primary"
						disabled={ saving }
						onClick={ onSave }
					>
						{ t( 'coSave' ) }
					</button>
				</div>
			</section>
		</>
	);
}

/** The shortcode to put on the checkout page, with a Copy button (also works on plain-http sites). */
function ShortcodeCard() {
	const field = useRef( null );
	const copy = () => {
		const input = field.current;
		const done =
			window.navigator.clipboard && window.isSecureContext
				? window.navigator.clipboard.writeText( SHORTCODE )
				: new Promise( ( resolve, reject ) => {
						input.select();
						return document.execCommand( 'copy' )
							? resolve()
							: reject();
					} );
		done.then( () => toast( t( 'coScCopied' ) ) ).catch( () =>
			toast( t( 'coScFail' ), 'error' )
		);
	};

	return (
		<>
			<h2 className="stcp-section-title">{ t( 'coScTitle' ) }</h2>
			<section className="stcp-card stcp-form">
				<div className="stcp-copyfield__row">
					<input
						ref={ field }
						className="stcp-input"
						type="text"
						value={ SHORTCODE }
						readOnly
						aria-label={ t( 'coScTitle' ) }
						onFocus={ ( event ) => event.target.select() }
					/>
					<button
						type="button"
						className="stcp-btn stcp-btn--secondary stcp-copyfield__btn"
						onClick={ copy }
					>
						{ t( 'coScCopy' ) }
					</button>
				</div>
				<p className="stcp-help">{ t( 'coScHelp' ) }</p>
			</section>
		</>
	);
}

/** A tick when on, a dash when off (with the words for a screen reader). */
function Mark( { on } ) {
	return (
		<span
			className={ 'stcp-mark' + ( on ? ' is-on' : '' ) }
			role="img"
			aria-label={ on ? t( 'coYes' ) : t( 'coNo' ) }
		>
			{ on ? '✓' : '–' }
		</span>
	);
}

function FieldRow( {
	name,
	type,
	index,
	total,
	hidden,
	required,
	label,
	hint,
	onMove,
	onEdit,
} ) {
	const title = t( 'fld_' + name );

	return (
		<div className={ 'stcp-field-row' + ( hidden ? ' is-hidden' : '' ) }>
			<div className="stcp-field-row__move">
				<button
					type="button"
					className="stcp-iconbtn"
					aria-label={ t( 'coUp' ) + ': ' + title }
					disabled={ index === 0 }
					onClick={ () => onMove( -1 ) }
				>
					<Icon name="up" size={ 20 } />
				</button>
				<button
					type="button"
					className="stcp-iconbtn"
					aria-label={ t( 'coDown' ) + ': ' + title }
					disabled={ index === total - 1 }
					onClick={ () => onMove( 1 ) }
				>
					<Icon name="down" size={ 20 } />
				</button>
			</div>
			<div className="stcp-field-row__name">
				<div className="stcp-row__title">{ title }</div>
				<code className="stcp-field-row__key">{ name }</code>
			</div>
			<span className="stcp-field-row__type stcp-muted">{ type }</span>
			<span className="stcp-field-row__text">
				{ label || <span className="stcp-muted">{ title }</span> }
			</span>
			<span className="stcp-field-row__text">
				{ hint || <span className="stcp-muted">—</span> }
			</span>
			<div className="stcp-field-row__cell">
				<span className="stcp-field-row__cap stcp-muted">
					{ t( 'coRequired' ) }
				</span>
				<Mark on={ required && ! hidden } />
			</div>
			<div className="stcp-field-row__cell">
				<span className="stcp-field-row__cap stcp-muted">
					{ t( 'coEnabled' ) }
				</span>
				<Mark on={ ! hidden } />
			</div>
			<button
				type="button"
				className="stcp-btn stcp-btn--secondary stcp-field-row__edit"
				aria-label={ t( 'coEdit' ) + ': ' + title }
				onClick={ onEdit }
			>
				{ t( 'coEdit' ) }
			</button>
		</div>
	);
}

/** The pop-up for one field: every setting of the field in one place. Changes wait for Save on the screen. */
function FieldSheet( {
	name,
	type,
	locked,
	hidden,
	required,
	profile,
	texts,
	checks,
	rules,
	otherFields,
	roles,
	onText,
	onRules,
	onShow,
	onRequired,
	onProfile,
	onClose,
} ) {
	const [ tab, setTab ] = useState( 'basic' );
	const title = t( 'fld_' + name );
	const typed = ! [ 'country', 'state' ].includes( type );
	const box = ( kind, caption, number = false ) => (
		<div className="stcp-fieldform__row">
			<label
				className="stcp-fieldform__label"
				htmlFor={ 'stcp-fs-' + kind }
			>
				{ caption }
			</label>
			<input
				id={ 'stcp-fs-' + kind }
				type={ number ? 'number' : 'text' }
				className="stcp-input"
				maxLength={ number ? undefined : 120 }
				min={ number ? 1 : undefined }
				max={ number ? 500 : undefined }
				inputMode={ number ? 'numeric' : undefined }
				value={ texts[ kind ][ name ] || '' }
				onChange={ ( event ) => onText( kind, event.target.value ) }
			/>
		</div>
	);

	return (
		<Sheet
			title={ t( 'coEditTitle' ) + ': ' + title }
			onClose={ onClose }
			wide
		>
			<div className="stcp-fieldsheet">
				<div className="stcp-fieldsheet__nav" role="tablist">
					{ [
						[ 'basic', 'coTabBasic' ],
						[ 'rules', 'coTabRules' ],
					].map( ( [ id, label ] ) => (
						<button
							key={ id }
							type="button"
							role="tab"
							aria-selected={ tab === id }
							className={
								'stcp-fieldsheet__tab' +
								( tab === id ? ' is-active' : '' )
							}
							onClick={ () => setTab( id ) }
						>
							{ t( label ) }
						</button>
					) ) }
				</div>
				<div className="stcp-fieldform">
					{ tab === 'rules' ? (
						<>
							<>
								<RuleBlock
									kind="cart"
									block={ rules.cart }
									otherFields={ otherFields }
									roles={ roles }
									onChange={ ( block ) =>
										onRules( 'cart', block )
									}
								/>
								<RuleBlock
									kind="fields"
									block={ rules.fields }
									otherFields={ otherFields }
									roles={ roles }
									onChange={ ( block ) =>
										onRules( 'fields', block )
									}
								/>
								<p className="stcp-help stcp-help--flush">
									{ t( 'coRulesHelp' ) }
								</p>
							</>
						</>
					) : (
						<>
							<h3 className="stcp-fieldform__section">
								{ t( 'coBasic' ) }
							</h3>
							<div className="stcp-fieldform__row">
								<span className="stcp-fieldform__label">
									{ t( 'coType' ) }
								</span>
								<span>{ type }</span>
							</div>
							<div className="stcp-fieldform__row">
								<span className="stcp-fieldform__label">
									{ t( 'coName' ) }
								</span>
								<code>{ name }</code>
							</div>
							{ box( 'labels', t( 'coLabel' ) ) }
							{ box( 'descriptions', t( 'coDescription' ) ) }
							{ typed && box( 'defaults', t( 'coDefault' ) ) }
							{ box( 'placeholders', t( 'coPlaceholder' ) ) }
							{ typed &&
								box( 'minlengths', t( 'coMinLength' ), true ) }
							{ typed &&
								box( 'maxlengths', t( 'coMaxLength' ), true ) }
							{ typed && box( 'masks', t( 'coMask' ) ) }
							{ typed && (
								<p className="stcp-help stcp-help--flush">
									{ t( 'coMaskHelp' ) }
								</p>
							) }
							{ typed && (
								<div className="stcp-fieldform__row">
									<label
										className="stcp-fieldform__label"
										htmlFor="stcp-fs-validations"
									>
										{ t( 'coValidations' ) }
									</label>
									<Select
										block
										id="stcp-fs-validations"
										value={
											texts.validations[ name ] || ''
										}
										options={ [
											{
												value: '',
												label: t( 'coValNone' ),
											},
											...checks.map( ( check ) => ( {
												value: check,
												label: t(
													'coVal' +
														check
															.charAt( 0 )
															.toUpperCase() +
														check.slice( 1 )
												),
											} ) ),
										] }
										onChange={ ( value ) =>
											onText( 'validations', value )
										}
									/>
								</div>
							) }
							<div className="stcp-fieldform__row">
								<span />
								<div>
									<label
										className="stcp-check"
										htmlFor="stcp-fs-required"
									>
										<input
											id="stcp-fs-required"
											type="checkbox"
											checked={ required && ! hidden }
											disabled={ locked || hidden }
											onChange={ ( event ) =>
												onRequired(
													event.target.checked
												)
											}
										/>
										{ t( 'coRequired' ) }
									</label>
									<label
										className="stcp-check"
										htmlFor="stcp-fs-enabled"
									>
										<input
											id="stcp-fs-enabled"
											type="checkbox"
											checked={ ! hidden }
											disabled={ locked }
											onChange={ ( event ) =>
												onShow( event.target.checked )
											}
										/>
										{ t( 'coEnabled' ) }
									</label>
									{ name !== 'order_comments' && (
										<label
											className="stcp-check"
											htmlFor="stcp-fs-profile"
										>
											<input
												id="stcp-fs-profile"
												type="checkbox"
												checked={ profile }
												onChange={ ( event ) =>
													onProfile(
														event.target.checked
													)
												}
											/>
											{ t( 'coProfile' ) }
										</label>
									) }
								</div>
							</div>
							{ name !== 'order_comments' && (
								<p className="stcp-help stcp-help--flush">
									{ t( 'coProfileHelp' ) }
								</p>
							) }
						</>
					) }
					<p className="stcp-help">{ t( 'coEditHelp' ) }</p>
					<div className="stcp-fieldform__foot">
						<button
							type="button"
							className="stcp-btn stcp-btn--primary"
							onClick={ onClose }
						>
							{ t( 'coDone' ) }
						</button>
					</div>
				</div>
			</div>
		</Sheet>
	);
}

export function Checkout() {
	const { modules } = useApp();
	const meta = ( modules.find( ( m ) => m.id === 'checkout' ) || {} )
		.data || {
		locked: [],
		short: [],
		default_order: [],
		required: [],
		types: {},
		validations: [],
		roles: {},
	};
	const form = useSettings( 'checkout' );
	const [ editing, setEditing ] = useState( '' );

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

	const isRequired = ( key ) =>
		values.field_required.includes( key ) ||
		( meta.required.includes( key ) &&
			! values.field_optional.includes( key ) );

	// Only a choice that differs from WooCommerce's own is stored, so a field left alone follows WooCommerce.
	const setRequired = ( key, wanted ) => {
		const standard = meta.required.includes( key );
		const without = ( list ) => list.filter( ( k ) => k !== key );
		form.setValues( {
			...values,
			field_required:
				wanted && ! standard
					? [ ...without( values.field_required ), key ]
					: without( values.field_required ),
			field_optional:
				! wanted && standard
					? [ ...without( values.field_optional ), key ]
					: without( values.field_optional ),
		} );
	};

	// The owner's names and hints are kept as "field=Text" lines (one setting for each).
	const readMap = ( text ) => {
		const map = {};
		String( text || '' )
			.split( /\r?\n/ )
			.forEach( ( line ) => {
				const at = line.indexOf( '=' );
				if ( at > 0 ) {
					map[ line.slice( 0, at ).trim() ] = line.slice( at + 1 );
				}
			} );
		return map;
	};
	const SETTINGS = {
		labels: 'field_labels_multiline',
		placeholders: 'field_placeholders_multiline',
		descriptions: 'field_descriptions_multiline',
		defaults: 'field_defaults_multiline',
		maxlengths: 'field_maxlengths_multiline',
		minlengths: 'field_minlengths_multiline',
		masks: 'field_masks_multiline',
		validations: 'field_validations_multiline',
	};
	const texts = {};
	Object.keys( SETTINGS ).forEach( ( kind ) => {
		texts[ kind ] = readMap( values[ SETTINGS[ kind ] ] );
	} );
	const setText = ( kind, key, text ) => {
		const next = {
			...texts[ kind ],
			[ key ]: text.replace( /[\r\n]+/g, ' ' ),
		};
		set(
			SETTINGS[ kind ],
			Object.keys( next )
				.filter( ( k ) => next[ k ] !== '' )
				.map( ( k ) => k + '=' + next[ k ] )
				.join( '\n' )
		);
	};
	// Display rules: { field: { cart: block, fields: block } } kept as JSON text.
	let allRules = {};
	try {
		allRules = JSON.parse( values.field_rules_json || '{}' ) || {};
	} catch {
		allRules = {};
	}
	const setRules = ( key, kind, block ) => {
		const mine = { ...( allRules[ key ] || {} ) };
		if ( block && block.groups.length ) {
			mine[ kind ] = block;
		} else {
			delete mine[ kind ];
		}
		const next = { ...allRules };
		if ( Object.keys( mine ).length ) {
			next[ key ] = mine;
		} else {
			delete next[ key ];
		}
		set(
			'field_rules_json',
			Object.keys( next ).length ? JSON.stringify( next ) : ''
		);
	};
	const labels = texts.labels;
	const hints = texts.placeholders;

	const show = ( key, visible ) =>
		form.setValues( {
			...values,
			field_hidden: visible
				? values.field_hidden.filter( ( k ) => k !== key )
				: [ ...values.field_hidden.filter( ( k ) => k !== key ), key ],
		} );

	return (
		<>
			<ShortcodeCard />

			<DesignCard
				value={ values.checkout_design }
				onPick={ ( design ) => set( 'checkout_design', design ) }
				saving={ form.saving }
				onSave={ () => form.save().catch( () => {} ) }
			/>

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
				<p className="stcp-help">{ t( 'coFieldsHelp' ) }</p>
				<div className="stcp-actionrow stcp-actionrow--compact">
					<button
						type="button"
						className="stcp-btn stcp-btn--secondary"
						onClick={ () =>
							form.setValues( {
								...values,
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
								field_required: [],
								field_profile_off: [],
								field_optional: [],
								field_labels_multiline: '',
								field_placeholders_multiline: '',
								field_descriptions_multiline: '',
								field_defaults_multiline: '',
								field_maxlengths_multiline: '',
								field_minlengths_multiline: '',
								field_masks_multiline: '',
								field_validations_multiline: '',
								field_rules_json: '',
							} )
						}
					>
						{ t( 'coReset' ) }
					</button>
				</div>
				<p className="stcp-help">{ t( 'coShortHelp' ) }</p>
			</section>

			<div className="stcp-card stcp-list stcp-fieldtable">
				<div className="stcp-fieldtable__head" aria-hidden="true">
					<span>{ t( 'coMove' ) }</span>
					<span>{ t( 'coName' ) }</span>
					<span>{ t( 'coType' ) }</span>
					<span>{ t( 'coLabel' ) }</span>
					<span>{ t( 'coPlaceholder' ) }</span>
					<span>{ t( 'coRequired' ) }</span>
					<span>{ t( 'coEnabled' ) }</span>
					<span>{ t( 'coEdit' ) }</span>
				</div>
				{ order.map( ( key, index ) => {
					const locked = meta.locked.includes( key );
					return (
						<FieldRow
							key={ key }
							name={ key }
							type={ meta.types[ key ] || 'text' }
							index={ index }
							total={ order.length }
							hidden={
								! locked && values.field_hidden.includes( key )
							}
							required={ locked || isRequired( key ) }
							label={ labels[ key ] || '' }
							hint={ hints[ key ] || '' }
							onEdit={ () => setEditing( key ) }
							onMove={ ( delta ) => move( key, delta ) }
						/>
					);
				} ) }
			</div>
			{ editing && (
				<FieldSheet
					name={ editing }
					type={ meta.types[ editing ] || 'text' }
					locked={ meta.locked.includes( editing ) }
					hidden={
						! meta.locked.includes( editing ) &&
						values.field_hidden.includes( editing )
					}
					required={
						meta.locked.includes( editing ) || isRequired( editing )
					}
					profile={ ! values.field_profile_off.includes( editing ) }
					onProfile={ ( on ) =>
						form.setValues( {
							...values,
							field_profile_off: on
								? values.field_profile_off.filter(
										( k ) => k !== editing
									)
								: [
										...values.field_profile_off.filter(
											( k ) => k !== editing
										),
										editing,
									],
						} )
					}
					texts={ texts }
					checks={ meta.validations }
					rules={ allRules[ editing ] || {} }
					otherFields={ order.filter( ( k ) => k !== editing ) }
					roles={ meta.roles }
					onRules={ ( kind, block ) =>
						setRules( editing, kind, block )
					}
					onText={ ( kind, text ) => setText( kind, editing, text ) }
					onShow={ ( visible ) => show( editing, visible ) }
					onRequired={ ( wanted ) => setRequired( editing, wanted ) }
					onClose={ () => setEditing( '' ) }
				/>
			) }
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
