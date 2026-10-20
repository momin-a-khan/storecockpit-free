// Dashboard: a greeting band with what needs attention, KPI tiles (value, change vs yesterday, 7-day sparkline),
// the 7-day sales chart, orders to handle, stock alerts and recent orders.

import {
	Badge,
	ErrorState,
	Icon,
	Skeleton,
	format,
	navigate,
	t,
	useApi,
	useApp,
} from '@storecockpit/app';
import { SalesChart } from './SalesChart';
import { OrderRow } from './OrderRow';
import { compact, lang } from './util';

/** Where "stock alerts" lead: the Stock screen, else the low-stock filter of Products, else nowhere. */
function useStockTarget() {
	const { modules } = useApp();
	const enabled = ( id ) => modules.some( ( m ) => m.id === id && m.enabled );
	if ( enabled( 'stock' ) ) {
		return '#/stock';
	}
	return enabled( 'products' ) ? '#/products?stock=low' : null;
}

/** Greeting, date, the two things that most often need action, and the quick buttons. */
function Hero( { data } ) {
	const stockTarget = useStockTarget();
	const hour = new Date().getHours();
	const name = ( window.STCP.user && window.STCP.user.name ) || '';
	let key = 'dashEvening';
	if ( hour < 12 ) {
		key = 'dashMorning';
	} else if ( hour < 17 ) {
		key = 'dashAfternoon';
	}
	let today = '';
	try {
		today = new Date().toLocaleDateString( lang(), {
			weekday: 'long',
			day: 'numeric',
			month: 'long',
		} );
	} catch {
		today = '';
	}
	const alerts = data.out_of_stock + data.low_stock;

	return (
		<section className="stcp-hero">
			<div className="stcp-hero__text">
				<h2 className="stcp-hero__hello">
					{ name ? format( key, name ) : t( 'dashHello' ) }
				</h2>
				<p className="stcp-hero__date">
					{ [ today, format( 'dashUpdated', data.updated ) ]
						.filter( Boolean )
						.join( ' · ' ) }
				</p>
				<div className="stcp-hero__chips">
					<a className="stcp-hero__chip" href="#/orders?status=open">
						<Icon name="clock" size={ 16 } />
						<strong>{ data.pending }</strong>
						{ t( 'dashPending' ) }
					</a>
					{ stockTarget && (
						<a className="stcp-hero__chip" href={ stockTarget }>
							<Icon name="box" size={ 16 } />
							<strong>{ alerts }</strong>
							{ t( 'dashStockTitle' ) }
						</a>
					) }
				</div>
			</div>
			<div className="stcp-hero__actions">
				<a className="stcp-btn stcp-btn--secondary" href="#/orders">
					{ t( 'dashViewOrders' ) }
				</a>
			</div>
		</section>
	);
}

/** Change vs yesterday: arrow + number + words, so it never relies on colour. Up is good for every KPI here. */
function Delta( { current, previous, formatValue } ) {
	if ( previous === 0 && current === 0 ) {
		return (
			<span className="stcp-delta stcp-delta--flat">
				{ t( 'dashSame' ) }
			</span>
		);
	}
	if ( previous === 0 ) {
		return (
			<span className="stcp-delta stcp-delta--up">
				{ '▲ ' + t( 'dashUpFromZero' ) }
			</span>
		);
	}
	const pct = ( ( current - previous ) / previous ) * 100;
	if ( Math.abs( pct ) < 0.5 ) {
		return (
			<span className="stcp-delta stcp-delta--flat">
				{ t( 'dashSame' ) }
			</span>
		);
	}
	const up = pct > 0;
	return (
		<span
			className={ 'stcp-delta stcp-delta--' + ( up ? 'up' : 'down' ) }
			title={ t( 'dashVsYesterday' ) + ': ' + formatValue( previous ) }
		>
			{ ( up ? '▲ ' : '▼ ' ) + compact( Math.abs( pct ) ) + '%' }
			<span className="stcp-delta__note">
				{ ' ' + t( 'dashVsYesterday' ) }
			</span>
		</span>
	);
}

/**
 * 7-point sparkline in the tile's own tint: a soft area under the line, today as a dot.
 * Decorative: the tile states the value and the change in words.
 */
function Sparkline( { values, id } ) {
	const w = 112;
	const hgt = 40;
	const pad = 5;
	const max = Math.max( ...values, 0 );
	const x = ( i ) => pad + ( i * ( w - pad * 2 ) ) / ( values.length - 1 );
	const y = ( v ) =>
		max > 0 ? hgt - pad - ( v / max ) * ( hgt - pad * 2 ) : hgt - pad;
	const points = values.map(
		( v, i ) => x( i ).toFixed( 1 ) + ',' + y( v ).toFixed( 1 )
	);
	const last = values.length - 1;
	const area = `M${ points[ 0 ] } L${ points.join( ' L' ) } L${ x( last ).toFixed( 1 ) },${ hgt } L${ x( 0 ).toFixed( 1 ) },${ hgt } Z`;

	return (
		<svg
			className="stcp-spark"
			viewBox={ `0 0 ${ w } ${ hgt }` }
			width={ w }
			height={ hgt }
			aria-hidden="true"
			focusable="false"
		>
			<defs>
				<linearGradient id={ id } x1="0" y1="0" x2="0" y2="1">
					<stop offset="0" className="stcp-spark__stop-a" />
					<stop offset="1" className="stcp-spark__stop-b" />
				</linearGradient>
			</defs>
			<path d={ area } fill={ `url(#${ id })` } />
			<polyline
				points={ points.join( ' ' ) }
				fill="none"
				className="stcp-spark__line"
			/>
			<circle
				cx={ x( last ) }
				cy={ y( values[ last ] ) }
				r="4"
				className="stcp-spark__dot"
			/>
		</svg>
	);
}

function Kpi( { tint, label, icon, value, sub, trend, href } ) {
	const Tag = href ? 'a' : 'div';
	return (
		<Tag
			className={
				'stcp-kpi stcp-kpi--' + tint + ( href ? ' stcp-kpi--link' : '' )
			}
			href={ href }
		>
			<div className="stcp-kpi__top">
				<span className="stcp-kpi__icon">
					<Icon name={ icon } size={ 20 } />
				</span>
				<span className="stcp-kpi__label">{ label }</span>
			</div>
			<div className="stcp-kpi__value">{ value }</div>
			<div className="stcp-kpi__foot">
				<div className="stcp-kpi__sub">{ sub }</div>
				{ trend && (
					<Sparkline values={ trend } id={ 'stcp-spark-' + tint } />
				) }
			</div>
		</Tag>
	);
}

function Panel( { title, sub, icon, action, className, children } ) {
	return (
		<section className={ 'stcp-panel ' + className }>
			<div className="stcp-panel__head">
				<div className="stcp-panel__heading">
					<span className="stcp-panel__icon">
						<Icon name={ icon } size={ 18 } />
					</span>
					<div>
						<h3 className="stcp-panel__title">{ title }</h3>
						{ sub && <p className="stcp-panel__sub">{ sub }</p> }
					</div>
				</div>
				{ action }
			</div>
			{ children }
		</section>
	);
}

function ViewAll( { href } ) {
	return (
		<a className="stcp-panel__action" href={ href }>
			{ t( 'dashViewAll' ) }
			<Icon name="arrowRight" size={ 16 } />
		</a>
	);
}

const BAR_TONES = {
	pending: 'warning',
	'on-hold': 'warning',
	processing: 'info',
};

function OrdersToHandle( { data } ) {
	const max = Math.max( ...data.status_counts.map( ( s ) => s.count ), 1 );

	return (
		<Panel
			title={ t( 'dashToHandleTitle' ) }
			icon="clock"
			action={ <ViewAll href="#/orders?status=open" /> }
			className="stcp-panel--handle"
		>
			<div className="stcp-barlist">
				{ data.status_counts.map( ( s ) => (
					<a
						key={ s.status }
						className="stcp-barlist__row"
						href={
							'#/orders?status=' + encodeURIComponent( s.status )
						}
					>
						<div className="stcp-between">
							<Badge status={ s.status }>{ s.label }</Badge>
							<strong className="stcp-num">{ s.count }</strong>
						</div>
						<div className="stcp-barlist__track" aria-hidden="true">
							<div
								className={
									'stcp-barlist__fill stcp-barlist__fill--' +
									( BAR_TONES[ s.status ] || 'primary' )
								}
								style={ {
									width:
										Math.round( ( s.count / max ) * 100 ) +
										'%',
								} }
							/>
						</div>
					</a>
				) ) }
			</div>
			{ data.oldest_open ? (
				<a
					className="stcp-panel__foot"
					href={ '#/orders/' + data.oldest_open.id }
				>
					{ format(
						'dashOldest',
						data.oldest_open.number,
						data.oldest_open.waiting
					) }
				</a>
			) : (
				<p className="stcp-panel__foot stcp-muted">
					{ t( 'dashAllHandled' ) }
				</p>
			) }
		</Panel>
	);
}

function StockAlerts( { data } ) {
	const target = useStockTarget();

	return (
		<Panel
			title={ t( 'dashStockTitle' ) }
			icon="box"
			action={ target && <ViewAll href={ target } /> }
			className="stcp-panel--stock"
		>
			{ data.stock_items.length ? (
				<div className="stcp-stocklist">
					{ data.stock_items.map( ( p ) => (
						<div key={ p.id } className="stcp-stocklist__row">
							{ p.image ? (
								<img
									className="stcp-thumb stcp-thumb--small"
									src={ p.image }
									alt=""
									loading="lazy"
								/>
							) : (
								<span className="stcp-thumb stcp-thumb--small stcp-thumb--empty" />
							) }
							<span className="stcp-stocklist__name">
								{ p.parent_name
									? p.parent_name + ' – ' + p.name
									: p.name }
							</span>
							{ p.stock_status === 'outofstock' ? (
								<Badge status="outofstock">
									{ t( 'dashOutOfStock' ) }
								</Badge>
							) : (
								<Badge status="onbackorder">
									{ format( 'dashLeft', p.stock_qty ) }
								</Badge>
							) }
						</div>
					) ) }
				</div>
			) : (
				<div className="stcp-panel__empty">
					<Icon name="check" size={ 22 } />
					<p>{ t( 'dashStockGood' ) }</p>
				</div>
			) }
		</Panel>
	);
}

/** The products that sold the most units in the last 7 days, most first. */
function BestSellers( { items } ) {
	return (
		<Panel
			title={ t( 'dashBestTitle' ) }
			sub={ t( 'dashBestSub' ) }
			icon="tag"
			className="stcp-panel--best"
		>
			{ items.length ? (
				<ol className="stcp-bestlist">
					{ items.map( ( p, i ) => (
						<li key={ p.id } className="stcp-bestlist__row">
							<span
								className="stcp-bestlist__rank"
								aria-hidden="true"
							>
								{ i + 1 }
							</span>
							{ p.image ? (
								<img
									className="stcp-thumb stcp-thumb--small"
									src={ p.image }
									alt=""
									loading="lazy"
								/>
							) : (
								<span className="stcp-thumb stcp-thumb--small stcp-thumb--empty" />
							) }
							<span className="stcp-bestlist__main">
								<span className="stcp-bestlist__name">
									{ p.name }
								</span>
								<span className="stcp-muted">
									{ format( 'dashSold', p.qty ) }
								</span>
							</span>
							<strong className="stcp-num">
								{ p.sales_formatted }
							</strong>
						</li>
					) ) }
				</ol>
			) : (
				<div className="stcp-panel__empty">
					<Icon name="tag" size={ 22 } />
					<p>{ t( 'dashChartEmpty' ) }</p>
				</div>
			) }
		</Panel>
	);
}

/** First letter of the customer's name in a soft circle. Decorative: the name is right next to it. */
function Avatar( { name } ) {
	return (
		<span className="stcp-avatar" aria-hidden="true">
			{ (
				Array.from( ( name || '' ).trim() )[ 0 ] || '?'
			).toUpperCase() }
		</span>
	);
}

function RecentOrders( { orders } ) {
	if ( ! orders.length ) {
		return (
			<Panel
				title={ t( 'dashRecent' ) }
				icon="package"
				className="stcp-panel--recent"
			>
				<div className="stcp-panel__empty">
					<Icon name="package" size={ 22 } />
					<p>{ t( 'dashNoOrders' ) }</p>
				</div>
			</Panel>
		);
	}

	// Wide screens: a table (a whole row opens the order). Phones: the same orders as tappable cards.
	return (
		<Panel
			title={ t( 'dashRecent' ) }
			icon="package"
			action={ <ViewAll href="#/orders" /> }
			className="stcp-panel--recent"
		>
			<table className="stcp-table stcp-table--rows stcp-only-wide">
				<thead>
					<tr>
						{ [
							'dashColOrder',
							'dashColCustomer',
							'dashColDate',
							'dashColStatus',
						].map( ( k ) => (
							<th key={ k }>{ t( k ) }</th>
						) ) }
						<th className="is-num">{ t( 'dashColTotal' ) }</th>
					</tr>
				</thead>
				<tbody>
					{ orders.map( ( o ) => (
						<tr
							key={ o.id }
							tabIndex={ 0 }
							onClick={ ( event ) =>
								! event.target.closest( 'a' ) &&
								navigate( '/orders/' + o.id )
							}
							onKeyDown={ ( event ) =>
								event.key === 'Enter' &&
								navigate( '/orders/' + o.id )
							}
						>
							<td>
								<a
									href={ '#/orders/' + o.id }
									className="stcp-link"
								>
									{ '#' + o.number }
								</a>
							</td>
							<td>
								<span className="stcp-person">
									<Avatar name={ o.customer } />
									{ o.customer }
								</span>
							</td>
							<td className="stcp-muted">{ o.date }</td>
							<td>
								<Badge status={ o.status }>
									{ o.status_label }
								</Badge>
							</td>
							<td className="is-num">
								<strong>{ o.total }</strong>
							</td>
						</tr>
					) ) }
				</tbody>
			</table>
			<div className="stcp-list stcp-only-narrow">
				{ orders.map( ( o ) => (
					<OrderRow key={ o.id } order={ o } />
				) ) }
			</div>
		</Panel>
	);
}

export function Dashboard() {
	const { data, error, loading, reload } = useApi( '/dashboard/summary' );
	const { modules } = useApp();
	// Sales figures lead to Analytics when that module is on.
	const reports = modules.some( ( m ) => m.id === 'analytics' && m.enabled )
		? '#/analytics/revenue'
		: undefined;

	if ( error ) {
		return <ErrorState message={ error } onRetry={ reload } />;
	}
	if ( loading || ! data ) {
		return <Skeleton />;
	}

	const money = ( v ) => data.currency + ' ' + compact( v );

	return (
		<div className="stcp-dash">
			<Hero data={ data } />
			<div className="stcp-kpis">
				<Kpi
					tint="blue"
					label={ t( 'dashSales' ) }
					icon="cash"
					value={ data.today.sales_formatted }
					sub={
						<Delta
							current={ data.today.sales }
							previous={ data.yesterday.sales }
							formatValue={ money }
						/>
					}
					trend={ data.week.map( ( d ) => d.sales ) }
					href={ reports }
				/>
				<Kpi
					tint="violet"
					label={ t( 'dashOrders' ) }
					icon="package"
					value={ data.today.orders }
					sub={
						<Delta
							current={ data.today.orders }
							previous={ data.yesterday.orders }
							formatValue={ String }
						/>
					}
					trend={ data.week.map( ( d ) => d.orders ) }
					href="#/orders"
				/>
				<Kpi
					tint="teal"
					label={ t( 'dashAverage' ) }
					icon="trending"
					value={ data.today.average_formatted }
					sub={
						<Delta
							current={ data.today.average }
							previous={ data.yesterday.average }
							formatValue={ money }
						/>
					}
					href={ reports }
				/>
				<Kpi
					tint="amber"
					label={ t( 'dashPending' ) }
					icon="clock"
					value={ data.pending }
					sub={
						<span className="stcp-muted">
							{ t( 'dashToHandle' ) }
						</span>
					}
					href="#/orders?status=open"
				/>
			</div>
			<div className="stcp-dash-grid">
				<div className="stcp-dash-col">
					<SalesChart week={ data.week } currency={ data.currency } />
					<RecentOrders orders={ data.recent } />
				</div>
				<div className="stcp-dash-col">
					<OrdersToHandle data={ data } />
					<StockAlerts data={ data } />
					<BestSellers items={ data.best_sellers || [] } />
				</div>
			</div>
		</div>
	);
}
