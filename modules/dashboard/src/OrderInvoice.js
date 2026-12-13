// The order's details in a window over the order list, laid out like an invoice: who, the products, how it was paid
// and how the total is made up, then the notes.

import {
	ErrorState,
	Icon,
	Sheet,
	Skeleton,
	t,
	useApi,
} from '@storecockpit/app';

function Block( { title, children } ) {
	return (
		<div className="stcp-invoice__block">
			<div className="stcp-invoice__label">{ title }</div>
			<div className="stcp-invoice__text">{ children }</div>
		</div>
	);
}

function Body( { id, printUrl } ) {
	const { data, error, loading, reload } = useApi( '/orders/' + id );

	if ( error ) {
		return <ErrorState message={ error } onRetry={ reload } />;
	}
	if ( loading || ! data ) {
		return <Skeleton />;
	}

	const inv = data.invoice;
	const oneLine = ( text ) => ( text || '' ).replace( /\n+/g, ', ' );
	const store = inv.store;
	const totals = [
		[ t( 'ivSubtotal' ), inv.subtotal ],
		[ t( 'ivDiscount' ), inv.discount ],
		[ t( 'ivTax' ), inv.tax ],
		[ t( 'ivShipping' ), inv.shipping_total ],
		inv.refunded ? [ t( 'ivRefunded' ), inv.refunded ] : null,
	].filter( Boolean );

	return (
		<div
			className={
				'stcp-invoice stcp-invoice--' + ( inv.design || 'classic' )
			}
		>
			<header className="stcp-invoice__head">
				<div className="stcp-invoice__brand">
					{ store.logo && (
						<img
							className="stcp-invoice__logo"
							src={ store.logo }
							alt=""
						/>
					) }
					<div>
						<div className="stcp-invoice__shop">{ store.name }</div>
						<div className="stcp-invoice__small">
							{ [ store.address, store.phone, store.email ]
								.filter( Boolean )
								.join( '\n' ) }
						</div>
					</div>
				</div>
				<div className="stcp-invoice__title">
					<div className="stcp-invoice__word">
						{ t( 'ivInvoice' ) }
					</div>
					<div className="stcp-invoice__no">{ '#' + inv.number }</div>
					<div className="stcp-invoice__small">{ inv.date }</div>
					<div className="stcp-invoice__pills">
						<span className="stcp-pill stcp-pill--neutral">
							{ inv.status_label }
						</span>
						<span
							className={
								'stcp-pill stcp-pill--' +
								( inv.paid ? 'success' : 'warning' )
							}
						>
							{ inv.paid ? t( 'ivPaid' ) : t( 'ivUnpaid' ) }
						</span>
					</div>
				</div>
			</header>

			<div className="stcp-invoice__parties">
				<Block title={ t( 'ivBilledTo' ) }>
					<strong>{ inv.customer }</strong>
					{ '\n' +
						[ inv.phone, inv.email, oneLine( inv.address ) ]
							.filter( Boolean )
							.join( '\n' ) }
				</Block>
				<Block title={ t( 'ivShipTo' ) }>
					{ oneLine( inv.ship_address ) || '--' }
				</Block>
				<Block title={ t( 'ivMode' ) }>
					{ inv.payment.method || '--' }
					{ inv.payment.date &&
						'\n' + t( 'ivDate' ) + ': ' + inv.payment.date }
					{ inv.payment.reference &&
						'\n' +
							t( 'ivReference' ) +
							': ' +
							inv.payment.reference }
				</Block>
			</div>

			<div className="stcp-invoice__scroll">
				<table className="stcp-invoice__table">
					<thead>
						<tr>
							<th>{ '#' }</th>
							<th>{ t( 'ivProduct' ) }</th>
							<th className="is-num">{ t( 'ivQty' ) }</th>
							<th className="is-num">{ t( 'ivUnitPrice' ) }</th>
							<th className="is-num">{ t( 'ivDiscount' ) }</th>
							<th className="is-num">{ t( 'ivTax' ) }</th>
							<th className="is-num">{ t( 'ivSubtotal' ) }</th>
						</tr>
					</thead>
					<tbody>
						{ inv.lines.map( ( line, i ) => (
							<tr key={ i }>
								<td>{ i + 1 }</td>
								<td className="stcp-invoice__wrap">
									{ line.name }
									{ line.sku && (
										<span className="stcp-muted">
											{ ' · ' + line.sku }
										</span>
									) }
								</td>
								<td className="is-num">{ line.qty }</td>
								<td className="is-num">{ line.unit }</td>
								<td className="is-num">{ line.discount }</td>
								<td className="is-num">{ line.tax }</td>
								<td className="is-num">
									<strong>{ line.total }</strong>
								</td>
							</tr>
						) ) }
					</tbody>
				</table>
			</div>

			<div className="stcp-invoice__sum">
				{ inv.customer_note ? (
					<div className="stcp-invoice__note">
						<div className="stcp-invoice__label">
							{ t( 'ivCustomerNote' ) }
						</div>
						{ inv.customer_note }
					</div>
				) : (
					<span />
				) }
				<div className="stcp-invoice__totals">
					{ totals.map( ( [ label, value ] ) => (
						<div key={ label } className="stcp-invoice__line">
							<span>{ label }</span>
							<span>{ value }</span>
						</div>
					) ) }
					<div className="stcp-invoice__line stcp-invoice__grand">
						<span>{ t( 'ivTotal' ) }</span>
						<span>{ inv.total }</span>
					</div>
					<div className="stcp-invoice__line">
						<span>{ t( 'ivPaidTotal' ) }</span>
						<span>{ inv.paid_total }</span>
					</div>
					<div className="stcp-invoice__line">
						<span>{ t( 'ivDue' ) }</span>
						<strong>{ inv.due }</strong>
					</div>
				</div>
			</div>

			{ store.footer && (
				<p className="stcp-invoice__thanks">{ store.footer }</p>
			) }

			{ printUrl && (
				<p className="stcp-invoice__actions">
					<a
						className="stcp-btn stcp-btn--secondary"
						href={ printUrl }
						target="_blank"
						rel="noreferrer"
					>
						<Icon name="printer" size={ 18 } />
						{ t( 'otPrint' ) }
					</a>
				</p>
			) }
		</div>
	);
}

export function OrderInvoice( { order, onClose } ) {
	return (
		<Sheet
			wide
			title={ t( 'ivTitle' ) + ' #' + order.number }
			onClose={ onClose }
		>
			<Body id={ order.id } printUrl={ order.print_url } />
		</Sheet>
	);
}
