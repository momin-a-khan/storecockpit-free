// The order list as a table, on every screen size (on a phone it scrolls sideways): invoice number, time, customer,
// payment method, amount, status, delivery, a status drop-down and the print and open icons. Columns with an arrow
// sort the orders shown.

import { useMemo, useState } from '@wordpress/element';
import { OrderInvoice } from './OrderInvoice';
import {
	Badge,
	ConfirmSheet,
	FormSheet,
	Icon,
	Select,
	Sheet,
	api,
	t,
	toast,
} from '@storecockpit/app';

const COLUMNS = [
	[ 'number', 'otInvoice' ],
	[ 'date', 'otTime' ],
	[ 'customer', 'otCustomer' ],
	[ 'method', 'otMethod' ],
	[ 'amount', 'otAmount' ],
	[ 'status', 'otStatus' ],
];

function ariaSort( sort, key ) {
	if ( sort.key !== key ) {
		return 'none';
	}
	return sort.down ? 'descending' : 'ascending';
}

function arrow( sort, key ) {
	if ( sort.key !== key ) {
		return ' ↕';
	}
	return sort.down ? ' ↓' : ' ↑';
}

/** What an order is sorted by, for each sortable column. */
function sortValue( order, key ) {
	switch ( key ) {
		case 'number':
			return parseInt( order.number, 10 ) || order.id;
		case 'date':
			return order.id; // A newer order always has the larger id.
		case 'amount':
			return order.amount;
		default:
			return String( order[ key ] || '' ).toLowerCase();
	}
}

function Delivery( { order, onUnassign, onAssign } ) {
	const delivery = order.delivery;

	if ( ! delivery ) {
		return <span className="stcp-muted">{ '—' }</span>;
	}
	if ( delivery.assigned ) {
		return (
			<span className="stcp-otable__delivery">
				<strong>{ delivery.courier }</strong>
				{ delivery.tracking && (
					<code className="stcp-otable__code">
						{ delivery.tracking }
					</code>
				) }
				<button
					type="button"
					className="stcp-linkbtn stcp-otable__unassign"
					onClick={ () => onUnassign( order ) }
				>
					<Icon name="trash" size={ 14 } />
					{ t( 'otUnassign' ) }
				</button>
			</span>
		);
	}
	if ( ( delivery.options || [] ).length > 0 ) {
		return (
			<button
				type="button"
				className="stcp-linkbtn stcp-otable__assign"
				onClick={ () => onAssign( order ) }
			>
				<Icon name="truck" size={ 14 } />
				{ t( 'otAssign' ) }
			</button>
		);
	}
	return <span className="stcp-muted">{ '—' }</span>;
}

export function OrderTable( {
	orders,
	statuses,
	selectable,
	selected,
	onSelect,
	inTrash,
	onPatch,
	onReload,
} ) {
	const [ sort, setSort ] = useState( { key: 'date', down: true } );
	const [ asking, setAsking ] = useState( null );
	const [ assigning, setAssigning ] = useState( null ); // { order, option|null }
	const [ busy, setBusy ] = useState( 0 );
	const [ viewing, setViewing ] = useState( null );

	const rows = useMemo( () => {
		const copy = [ ...orders ];
		copy.sort( ( a, b ) => {
			const x = sortValue( a, sort.key );
			const y = sortValue( b, sort.key );
			let order = 0;
			if ( x < y ) {
				order = -1;
			} else if ( x > y ) {
				order = 1;
			}
			return sort.down ? -order : order;
		} );
		return copy;
	}, [ orders, sort ] );

	const allChecked =
		orders.length > 0 && orders.every( ( o ) => selected.includes( o.id ) );

	const changeStatus = async ( order, status ) => {
		if ( status === order.status ) {
			return;
		}
		setBusy( order.id );
		try {
			const fresh = await api.post( '/orders/' + order.id + '/status', {
				status,
			} );
			onPatch( order.id, {
				status: fresh.status,
				status_label: fresh.status_label,
			} );
		} catch ( e ) {
			toast( e.message, 'error' );
		}
		setBusy( 0 );
	};

	/** Book the parcel with the chosen courier, then refresh the list (the row's courier details come from the server). */
	const book = async ( { option }, input ) => {
		try {
			await api.post(
				option.path,
				input ? { ...option.body, input } : option.body
			);
			toast( t( 'saved' ) );
			onReload();
		} catch ( e ) {
			toast( e.message, 'error' );
			throw e;
		}
	};

	const options = Object.keys( statuses || {} ).map( ( slug ) => ( {
		value: slug,
		label: statuses[ slug ],
	} ) );

	return (
		<div className="stcp-card stcp-otable">
			<div className="stcp-otable__scroll">
				<table className="stcp-table stcp-otable__table">
					<thead>
						<tr>
							{ selectable && (
								<th className="stcp-otable__pick">
									<input
										type="checkbox"
										aria-label={ t( 'ordersSelectAll' ) }
										checked={ allChecked }
										onChange={ ( event ) =>
											onSelect(
												event.target.checked
													? orders.map(
															( o ) => o.id
														)
													: []
											)
										}
									/>
								</th>
							) }
							{ COLUMNS.map( ( [ key, label ] ) => (
								<th
									key={ key }
									aria-sort={ ariaSort( sort, key ) }
								>
									<button
										type="button"
										className="stcp-sorter"
										onClick={ () =>
											setSort( {
												key,
												down:
													sort.key === key
														? ! sort.down
														: key === 'date' ||
															key === 'amount',
											} )
										}
									>
										{ t( label ) }
										<span aria-hidden="true">
											{ arrow( sort, key ) }
										</span>
									</button>
								</th>
							) ) }
							<th>{ t( 'otDelivery' ) }</th>
							<th>{ t( 'otAction' ) }</th>
							<th>{ t( 'otInvoiceCol' ) }</th>
						</tr>
					</thead>
					<tbody>
						{ rows.map( ( order ) => (
							<tr key={ order.id }>
								{ selectable && (
									<td className="stcp-otable__pick">
										<input
											type="checkbox"
											aria-label={ '#' + order.number }
											checked={ selected.includes(
												order.id
											) }
											onChange={ ( event ) =>
												onSelect(
													event.target.checked
														? [
																...selected,
																order.id,
															]
														: selected.filter(
																( id ) =>
																	id !==
																	order.id
															)
												)
											}
										/>
									</td>
								) }
								<td>
									<a
										className="stcp-link"
										href={ '#/orders/' + order.id }
									>
										<strong>{ order.number }</strong>
									</a>
								</td>
								<td>{ order.date }</td>
								<td>
									<span className="stcp-otable__who">
										{ order.customer }
										{ order.guest && (
											<span className="stcp-otable__guest">
												{ t( 'otGuest' ) }
											</span>
										) }
									</span>
									{ ( order.tags || [] ).length > 0 && (
										<span className="stcp-tags">
											{ order.tags.map( ( tag, i ) => (
												<span
													key={ i }
													title={ tag.title }
												>
													<Badge tone={ tag.tone }>
														{ tag.label }
													</Badge>
												</span>
											) ) }
										</span>
									) }
								</td>
								<td>{ order.method || '—' }</td>
								<td>
									<strong>{ order.total }</strong>
								</td>
								<td>
									<Badge status={ order.status }>
										{ order.status_label }
									</Badge>
								</td>
								<td>
									<Delivery
										order={ order }
										onUnassign={ setAsking }
										onAssign={ ( order2 ) =>
											setAssigning( {
												order: order2,
												option:
													order2.delivery.options
														.length === 1
														? order2.delivery
																.options[ 0 ]
														: null,
											} )
										}
									/>
								</td>
								<td className="stcp-otable__action">
									{ inTrash ? (
										<span className="stcp-muted">
											{ '—' }
										</span>
									) : (
										<Select
											label={ t( 'otAction' ) }
											value={ order.status }
											options={ options }
											disabled={ busy === order.id }
											onChange={ ( value ) =>
												changeStatus( order, value )
											}
										/>
									) }
								</td>
								<td>
									<span className="stcp-otable__icons">
										<button
											type="button"
											className="stcp-iconbtn"
											aria-label={ t( 'otViewInvoice' ) }
											title={ t( 'otViewInvoice' ) }
											onClick={ () =>
												setViewing( order )
											}
										>
											<Icon name="printer" size={ 20 } />
										</button>
									</span>
								</td>
							</tr>
						) ) }
					</tbody>
				</table>
			</div>
			{ viewing && (
				<OrderInvoice
					order={ viewing }
					onClose={ () => setViewing( null ) }
				/>
			) }
			{ assigning && ! assigning.option && (
				<Sheet
					title={ t( 'otAssign' ) }
					onClose={ () => setAssigning( null ) }
				>
					<div className="stcp-choices">
						{ assigning.order.delivery.options.map( ( option ) => (
							<button
								key={ option.label }
								type="button"
								className="stcp-choice"
								onClick={ () =>
									setAssigning( {
										order: assigning.order,
										option,
									} )
								}
							>
								<Icon name="truck" size={ 18 } />
								{ option.label }
							</button>
						) ) }
					</div>
				</Sheet>
			) }
			{ assigning && assigning.option && assigning.option.fields && (
				<FormSheet
					title={ assigning.option.title || assigning.option.label }
					fields={ assigning.option.fields }
					onSubmit={ ( values ) => book( assigning, values ) }
					onClose={ () => setAssigning( null ) }
				/>
			) }
			{ assigning && assigning.option && ! assigning.option.fields && (
				<ConfirmSheet
					title={ assigning.option.confirm.title }
					text={
						'#' +
						assigning.order.number +
						'\n' +
						assigning.option.confirm.text
					}
					confirmLabel={ assigning.option.confirm.label }
					tone="primary"
					onConfirm={ () => book( assigning ) }
					onClose={ () => setAssigning( null ) }
				/>
			) }
			{ asking && (
				<ConfirmSheet
					title={ t( 'otUnassignTitle' ) }
					text={
						'#' +
						asking.number +
						' · ' +
						asking.delivery.courier +
						'\n' +
						t( 'otUnassignText' )
					}
					confirmLabel={ t( 'otUnassign' ) }
					onConfirm={ async () => {
						try {
							await api.post( asking.delivery.cancel, {} );
							onReload();
						} catch ( e ) {
							toast( e.message, 'error' );
							throw e;
						}
					} }
					onClose={ () => setAsking( null ) }
				/>
			) }
		</div>
	);
}
