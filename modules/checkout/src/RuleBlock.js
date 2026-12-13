// One block of display rules for a checkout field: "Show field if all of the conditions below are met" and a row for
// each condition. kind 'cart' looks at the role, the cart and the products; kind 'fields' at what the customer
// typed in other boxes.

import { Icon, Select, t } from '@storecockpit/app';

const FIELD_OPS = [ 'is', 'not', 'empty', 'filled', 'contains' ];
const OP_KEYS = {
	is: 'coOpIs',
	not: 'coOpNot',
	empty: 'coOpEmpty',
	filled: 'coOpFilled',
	contains: 'coOpContains',
};

/** The cart conditions, in the order of the list: [ id, rule type, operator ]. */
const CONDS = [
	[ 'cart_contains', 'cart', 'contains' ],
	[ 'cart_not_contains', 'cart', 'not' ],
	[ 'cart_only_contains', 'cart', 'only' ],
	[ 'cart_subtotal_eq', 'subtotal', 'eq' ],
	[ 'cart_subtotal_gt', 'subtotal', 'gt' ],
	[ 'cart_subtotal_lt', 'subtotal', 'lt' ],
	[ 'cart_total_eq', 'total', 'eq' ],
	[ 'cart_total_gt', 'total', 'gt' ],
	[ 'cart_total_lt', 'total', 'lt' ],
	[ 'shipping_weight_eq', 'weight', 'eq' ],
	[ 'shipping_weight_gt', 'weight', 'gt' ],
	[ 'shipping_weight_lt', 'weight', 'lt' ],
	[ 'user_role_eq', 'role', 'is' ],
	[ 'user_role_ne', 'role', 'not' ],
];

/** The condition a saved rule stands for ('' when none is chosen yet; the older product spelling counts as cart). */
function condOf( row ) {
	const type = row.type === 'product' ? 'cart' : row.type;
	const op = row.type === 'product' && row.op === 'is' ? 'contains' : row.op;
	const found = CONDS.find( ( c ) => c[ 1 ] === type && c[ 2 ] === op );
	return found ? found[ 0 ] : '';
}

const BLANK = {
	cart: { type: '', op: '', value: '' },
	fields: { field: '', op: '', value: '' },
};

/**
 * Rules are groups: the AND button adds a condition to the same group (all must be met), the OR button starts a new
 * group (any group met is enough). A row with nothing chosen yet is ignored by the server.
 */
export function RuleBlock( { kind, block, otherFields, roles, onChange } ) {
	const current = {
		action: 'show',
		groups: [],
		...( block || {} ),
	};
	const groups = current.groups.length
		? current.groups
		: [ [ { ...BLANK[ kind ] } ] ];
	const change = ( next ) => onChange( { ...current, groups: next } );
	const setRow = ( g, r, patch ) =>
		change(
			groups.map( ( group, gi ) =>
				gi === g
					? group.map( ( row, ri ) =>
							ri === r ? { ...row, ...patch } : row
						)
					: group
			)
		);
	const addAnd = ( g, r ) =>
		change(
			groups.map( ( group, gi ) =>
				gi === g
					? [
							...group.slice( 0, r + 1 ),
							{ ...BLANK[ kind ] },
							...group.slice( r + 1 ),
						]
					: group
			)
		);
	const addOr = ( g ) =>
		change( [
			...groups.slice( 0, g + 1 ),
			[ { ...BLANK[ kind ] } ],
			...groups.slice( g + 1 ),
		] );
	const remove = ( g, r ) =>
		change(
			groups
				.map( ( group, gi ) =>
					gi === g ? group.filter( ( x, ri ) => ri !== r ) : group
				)
				.filter( ( group ) => group.length )
		);

	const valueBox = ( row, g, r ) => {
		const onValue = ( event ) =>
			setRow( g, r, { value: event.target.value } );

		if ( kind === 'cart' && row.type === 'role' ) {
			return (
				<Select
					block
					label={ t( 'coValue' ) }
					value={ row.value }
					options={ Object.keys( roles ).map( ( slug ) => ( {
						value: slug,
						label: roles[ slug ],
					} ) ) }
					onChange={ ( value ) => setRow( g, r, { value } ) }
				/>
			);
		}
		if ( kind === 'fields' && [ 'empty', 'filled' ].includes( row.op ) ) {
			return <span />;
		}
		const numeric =
			kind === 'cart' &&
			[ 'subtotal', 'total', 'weight' ].includes( row.type );
		return (
			<input
				type={ numeric ? 'number' : 'text' }
				step={ numeric ? 'any' : undefined }
				placeholder={
					kind === 'cart' &&
					[ 'cart', 'product' ].includes( row.type )
						? t( 'coProductIds' )
						: undefined
				}
				className="stcp-input"
				aria-label={ t( 'coValue' ) }
				maxLength={ 80 }
				value={ row.value }
				onChange={ onValue }
			/>
		);
	};

	return (
		<div className="stcp-ruleblock">
			<h3 className="stcp-fieldform__section">
				{ t( kind === 'cart' ? 'coRulesCart' : 'coRulesFields' ) }
			</h3>
			<div className="stcp-ruleblock__lead">
				<Select
					label={ t( 'coShowOpt' ) + ' / ' + t( 'coHideOpt' ) }
					value={ current.action }
					options={ [
						{ value: 'show', label: t( 'coShowOpt' ) },
						{ value: 'hide', label: t( 'coHideOpt' ) },
					] }
					onChange={ ( action ) =>
						onChange( { ...current, groups, action } )
					}
				/>
				<span>{ t( 'coRuleLead' ) }</span>
			</div>
			{ groups.map( ( group, g ) => (
				<div className="stcp-ruleblock__group" key={ g }>
					{ g > 0 && (
						<div className="stcp-ruleblock__or">
							{ t( 'coOr' ) }
						</div>
					) }
					{ group.map( ( row, r ) => (
						<div
							className={
								'stcp-ruleblock__row' +
								( kind === 'cart' ? ' is-cart' : '' )
							}
							key={ r }
						>
							{ kind === 'cart' ? (
								<Select
									block
									label={ t( 'coType' ) }
									value={ condOf( row ) }
									options={ [
										{
											value: '',
											label: t( 'coSelectOption' ),
										},
										...CONDS.map( ( [ id ] ) => ( {
											value: id,
											label: t( 'coCond_' + id ),
										} ) ),
									] }
									onChange={ ( id ) => {
										const c = CONDS.find(
											( x ) => x[ 0 ] === id
										);
										setRow( g, r, {
											type: c ? c[ 1 ] : '',
											op: c ? c[ 2 ] : '',
											value:
												c && c[ 1 ] === 'role'
													? 'guest'
													: '',
										} );
									} }
								/>
							) : (
								<>
									<Select
										block
										label={ t( 'coName' ) }
										value={ row.field }
										options={ [
											{
												value: '',
												label: t( 'coSelectOption' ),
											},
											...otherFields.map( ( key ) => ( {
												value: key,
												label: t( 'fld_' + key ),
											} ) ),
										] }
										onChange={ ( field ) =>
											setRow( g, r, { field } )
										}
									/>
									<Select
										block
										label={ t( 'coOpIs' ) }
										value={ row.op }
										options={ [
											{
												value: '',
												label: t( 'coSelectOperator' ),
											},
											...FIELD_OPS.map( ( op ) => ( {
												value: op,
												label: t( OP_KEYS[ op ] ),
											} ) ),
										] }
										onChange={ ( op ) =>
											setRow( g, r, { op } )
										}
									/>
								</>
							) }
							{ valueBox( row, g, r ) }
							<div className="stcp-ruleblock__actions">
								<button
									type="button"
									className="stcp-ruleblock__chip"
									onClick={ () => addAnd( g, r ) }
								>
									{ t( 'coAnd' ) }
								</button>
								<button
									type="button"
									className="stcp-ruleblock__chip"
									onClick={ () => addOr( g ) }
								>
									{ t( 'coOr' ) }
								</button>
								<button
									type="button"
									className="stcp-iconbtn stcp-ruleblock__x"
									aria-label={ t( 'coRemove' ) }
									onClick={ () => remove( g, r ) }
								>
									<Icon name="x" size={ 18 } />
								</button>
							</div>
						</div>
					) ) }
				</div>
			) ) }
		</div>
	);
}
