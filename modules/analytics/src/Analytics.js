// Analytics: pick a period and a report; the figures are WooCommerce's own (Analytics), tidied by the server.

import { useEffect, useRef, useState } from '@wordpress/element';
import { Chart } from './Chart';
import { rangeLabel, smoothPath } from './util';
import {
	Chips,
	EmptyState,
	ErrorState,
	Extension,
	Icon,
	ProOnly,
	Select,
	Skeleton,
	format,
	t,
	toast,
	useApi,
} from '@storecockpit/app';

const pad = ( n ) => String( n ).padStart( 2, '0' );
const ymd = ( date ) =>
	date.getFullYear() +
	'-' +
	pad( date.getMonth() + 1 ) +
	'-' +
	pad( date.getDate() );

function preset( name ) {
	const now = new Date();
	const from = new Date( now );
	if ( name === '7' ) {
		from.setDate( now.getDate() - 6 );
	} else if ( name === '30' ) {
		from.setDate( now.getDate() - 29 );
	} else if ( name === 'month' ) {
		from.setDate( 1 );
	}
	return { from: ymd( from ), to: ymd( now ) };
}

const CARD_LABELS = {
	gross: 'anGross',
	net: 'anNet',
	orders: 'anOrders',
	items: 'anItems',
	average: 'anAverage',
	refunds: 'anRefunds',
	discounts: 'anDiscounts',
	shipping: 'anShipping',
	tax: 'anTax',
	customers: 'anCustomerCount',
	total: 'anTotalSales',
	amount: 'anCouponAmount',
	coupons: 'anCoupons',
	taxtotal: 'anTaxTotal',
	ordertax: 'anOrderTax',
	shiptax: 'anShippingTax',
	avgorders: 'anAvgOrders',
	avgspend: 'anAvgSpend',
	avgvalue: 'anAvgValue',
};

const OVERVIEW_CARDS = [
	'gross',
	'net',
	'orders',
	'items',
	'average',
	'refunds',
	'discounts',
	'shipping',
	'tax',
	'customers',
];
const STAT_GRID = {
	3: 'stcp-stats--three',
	4: 'stcp-stats--four',
	7: 'stcp-stats--seven',
};

const CARDS = {
	products: [ 'items', 'net', 'orders' ],
	categories: [ 'items', 'net', 'orders' ],
	coupons: [ 'amount', 'coupons', 'orders' ],
	taxes: [ 'taxtotal', 'ordertax', 'shiptax', 'orders' ],
	customers: [ 'customers', 'orders', 'avgspend', 'avgvalue' ],
};
const REVENUE_CARDS = [
	'gross',
	'refunds',
	'discounts',
	'net',
	'tax',
	'shipping',
	'total',
];

const REPORTS = [
	[ 'overview', 'anOverview' ],
	[ 'revenue', 'anRevenue' ],
	[ 'products', 'anProducts' ],
	[ 'categories', 'anCategories' ],
	[ 'coupons', 'anCoupons' ],
	[ 'taxes', 'anTaxes' ],
	[ 'customers', 'anCustomers' ],
	[ 'insights', 'anInsights' ],
];

function Change( { change, year } ) {
	if ( ! change.text ) {
		return null;
	}
	let text = change.text;
	if ( text === 'new' ) {
		text = t( 'anNew' );
	} else if ( text === 'same' ) {
		text = t( 'anNoChange' );
	}
	const mark = { up: '▲ ', down: '▼ ', flat: '' }[ change.tone ];
	return (
		<span
			className={ 'stcp-delta stcp-delta--' + change.tone }
			title={ format( year ? 'anVsYear' : 'anVsBefore', text ) }
		>
			{ mark + text }
		</span>
	);
}

const METRICS = [
	[ 'net', 'anNet', true ],
	[ 'gross', 'anGross', true ],
	[ 'orders', 'anOrders', false ],
	[ 'items', 'anItems', false ],
	[ 'refunds', 'anRefunds', true ],
	[ 'discounts', 'anDiscounts', true ],
	[ 'tax', 'anTax', true ],
	[ 'shipping', 'anShipping', true ],
	[ 'total', 'anTotalSales', true ],
	[ 'amount', 'anCouponAmount', true ],
	[ 'coupons', 'anCoupons', false ],
	[ 'taxtotal', 'anTaxTotal', true ],
	[ 'ordertax', 'anOrderTax', true ],
	[ 'shiptax', 'anShippingTax', true ],
	[ 'customers', 'anCustomerCount', false ],
];

let sparks = 0;

/** A tiny trend line for a card: the figure's course over the period, with a soft fill. */
function Spark( { series, id } ) {
	const key = useRef( null );
	if ( ! key.current ) {
		sparks += 1;
		key.current = 'stcp-sp' + sparks;
	}
	const values = ( series || [] ).map( ( bucket ) => bucket[ id ] );
	if ( values.length < 2 || ! values.some( ( v ) => v > 0 ) ) {
		return null;
	}
	const max = Math.max( ...values );
	const W = 100;
	const H = 28;
	const points = values.map( ( v, i ) => [
		( i / ( values.length - 1 ) ) * W,
		H - 3 - ( v / max ) * ( H - 8 ),
	] );
	const line = smoothPath( points );

	return (
		<svg
			className="stcp-spark"
			viewBox={ `0 0 ${ W } ${ H }` }
			preserveAspectRatio="none"
			aria-hidden="true"
		>
			<defs>
				<linearGradient id={ key.current } x1="0" y1="0" x2="0" y2="1">
					<stop
						offset="0%"
						style={ {
							stopColor: 'var(--stcp-primary)',
							stopOpacity: 0.3,
						} }
					/>
					<stop
						offset="100%"
						style={ {
							stopColor: 'var(--stcp-primary)',
							stopOpacity: 0,
						} }
					/>
				</linearGradient>
			</defs>
			<path
				d={ `${ line } L${ W },${ H } L0,${ H } Z` }
				fill={ `url(#${ key.current })` }
			/>
			<path
				d={ line }
				className="stcp-spark__line"
				vectorEffect="non-scaling-stroke"
			/>
		</svg>
	);
}

/** The chart with its figure switch; used by Overview and Revenue. `metric`/`onMetric` make the figure switch external (Revenue picks it from the cards); `control` goes at the right of the heading. */
function ChartBlock( { data, metric: given, onMetric, control } ) {
	const [ own, setOwn ] = useState( 'net' );
	const metric = given || own;
	const picked = METRICS.find( ( [ value ] ) => value === metric );

	return (
		<section className="stcp-card stcp-lchart">
			{ ! control && (
				<div className="stcp-lchart__head">
					<h2 className="stcp-row__title">
						{ given ? t( picked[ 1 ] ) : t( 'anByDay' ) }
					</h2>
					<Chips
						items={ METRICS.slice( 0, 4 ).map(
							( [ value, label ] ) => ( {
								value,
								label: t( label ),
							} )
						) }
						active={ metric }
						onSelect={ onMetric || setOwn }
					/>
				</div>
			) }
			<Chart
				series={ data.series }
				previous={ data.previous }
				metric={ metric }
				money={ picked[ 2 ] }
				currency={ data.currency }
				interval={ data.interval }
				compare={ data.compare }
				ranges={ {
					now: rangeLabel( data.range[ 0 ], data.range[ 1 ] ),
					before: rangeLabel(
						data.before_range[ 0 ],
						data.before_range[ 1 ]
					),
				} }
				title={ t( picked[ 1 ] ) }
				lead={
					control && (
						<h2 className="stcp-row__title">
							{ t( picked[ 1 ] ) }
						</h2>
					)
				}
				control={ control }
			/>
		</section>
	);
}

/** Payment methods for the period, read from the orders, and the orders as a CSV file. */
function PaymentsCard( { range } ) {
	const { data, error, loading } = useApi(
		'/analytics/payments?from=' + range[ 0 ] + '&to=' + range[ 1 ]
	);

	return (
		<section className="stcp-card stcp-tablecard">
			<div className="stcp-tablecard__head">
				<h2 className="stcp-row__title">{ t( 'anPayments' ) }</h2>
				{ data && (
					<a
						className="stcp-btn stcp-btn--secondary"
						href={ data.export_url }
					>
						<Icon name="download" size={ 18 } />
						{ t( 'anExportOrders' ) }
					</a>
				) }
			</div>
			{ loading && <Skeleton /> }
			{ error && <p className="stcp-help stcp-pad">{ error }</p> }
			{ data && ! data.payments.length && (
				<p className="stcp-help stcp-pad">{ t( 'anEmpty' ) }</p>
			) }
			{ data && data.payments.length > 0 && (
				<div className="stcp-list">
					{ data.payments.map( ( row ) => (
						<div key={ row.label } className="stcp-row">
							<div className="stcp-row__main">
								<div className="stcp-row__title">
									{ row.label }
								</div>
								<div className="stcp-muted">
									{ format( 'anOrdersCount', row.orders ) }
								</div>
								<div
									className="stcp-bar stcp-bar--thin"
									aria-hidden="true"
								>
									<div
										className="stcp-bar__fill"
										style={ { width: row.share + '%' } }
									/>
								</div>
							</div>
							<strong>{ row.sales }</strong>
						</div>
					) ) }
				</div>
			) }
		</section>
	);
}

function Overview( { data } ) {
	return (
		<>
			<div className="stcp-stats stcp-stats--five">
				{ data.cards
					.filter( ( card ) => OVERVIEW_CARDS.includes( card.id ) )
					.map( ( card ) => (
						<div key={ card.id } className="stcp-card stcp-stat">
							<div className="stcp-stat__label">
								{ t( CARD_LABELS[ card.id ] ) }
							</div>
							<div className="stcp-stat__value">
								{ card.value }
							</div>
							<Change
								change={ card.change }
								year={ data.compare === 'year' }
							/>
							<Spark series={ data.series } id={ card.id } />
						</div>
					) ) }
			</div>
			<p className="stcp-help">
				{ format(
					data.compare === 'year' ? 'anVsYear' : 'anVsBefore',
					'▲ ▼'
				) }
			</p>
			<ChartBlock data={ data } />
			<PaymentsCard range={ data.range } />
		</>
	);
}

const REVENUE_COLUMNS = [
	[ 'orders', 'anOrders' ],
	[ 'gross', 'anGross' ],
	[ 'refunds', 'anRefunds' ],
	[ 'coupons', 'anDiscounts' ],
	[ 'net', 'anNet' ],
	[ 'taxes', 'anTax' ],
	[ 'shipping', 'anShipping' ],
	[ 'total', 'anTotalSales' ],
];

const UNITS = {
	day: 'anUnitDays',
	week: 'anUnitWeeks',
	month: 'anUnitMonths',
	quarter: 'anUnitQuarters',
};

const HIDDEN_KEY = 'stcp_revenue_hidden';

function readHidden() {
	try {
		const saved = JSON.parse( window.localStorage.getItem( HIDDEN_KEY ) );
		return Array.isArray( saved ) ? saved : [];
	} catch {
		return [];
	}
}

/** One cell of a CSV file: quoted when it has a comma, a quote or a line break; a leading = + - @ is made harmless. */
function csvCell( value ) {
	let text = String( value );
	if ( /^[=+\-@\t\r]/.test( text ) && isNaN( Number( text ) ) ) {
		text = "'" + text;
	}
	return /[",\n\r]/.test( text )
		? '"' + text.replace( /"/g, '""' ) + '"'
		: text;
}

/** Hands the browser a CSV file: an Excel-friendly BOM, CRLF line ends. */
function saveCsv( lines, name ) {
	const text =
		'\ufeff' +
		lines.map( ( line ) => line.map( csvCell ).join( ',' ) ).join( '\r\n' );
	const link = document.createElement( 'a' );
	link.href = URL.createObjectURL(
		new Blob( [ text ], { type: 'text/csv;charset=utf-8' } )
	);
	link.download = name;
	document.body.appendChild( link );
	link.click();
	link.remove();
	setTimeout( () => URL.revokeObjectURL( link.href ), 1000 );
}

function downloadCsv( rows, totals, labels ) {
	const keys = REVENUE_COLUMNS.map( ( [ key ] ) => key );
	const lines = [ [ labels.date, ...keys.map( ( k ) => labels[ k ] ) ] ];
	rows.forEach( ( row ) =>
		lines.push( [ row.date, ...keys.map( ( k ) => row.raw[ k ] ) ] )
	);
	lines.push( [ labels.totals, ...keys.map( ( k ) => totals.raw[ k ] ) ] );
	saveCsv( lines, 'revenue.csv' );
}

/** The ⋮ menu: which columns the table shows. */
function ColumnMenu( { hidden, onChange } ) {
	const [ open, setOpen ] = useState( false );
	const box = useRef( null );

	useEffect( () => {
		if ( ! open ) {
			return undefined;
		}
		const away = ( event ) =>
			box.current &&
			! box.current.contains( event.target ) &&
			setOpen( false );
		const key = ( event ) => event.key === 'Escape' && setOpen( false );
		document.addEventListener( 'mousedown', away );
		document.addEventListener( 'keydown', key );
		return () => {
			document.removeEventListener( 'mousedown', away );
			document.removeEventListener( 'keydown', key );
		};
	}, [ open ] );

	return (
		<div className="stcp-colmenu" ref={ box }>
			<button
				type="button"
				className="stcp-iconbtn"
				aria-haspopup="true"
				aria-expanded={ open }
				aria-label={ t( 'anColumns' ) }
				title={ t( 'anColumns' ) }
				onClick={ () => setOpen( ! open ) }
			>
				<Icon name="more" size={ 20 } />
			</button>
			{ open && (
				<div className="stcp-colmenu__panel">
					<strong>{ t( 'anColumns' ) }</strong>
					{ REVENUE_COLUMNS.map( ( [ key, label ] ) => (
						<label
							key={ key }
							className="stcp-check"
							htmlFor={ 'stcp-col-' + key }
						>
							<input
								id={ 'stcp-col-' + key }
								type="checkbox"
								checked={ ! hidden.includes( key ) }
								onChange={ ( event ) =>
									onChange(
										event.target.checked
											? hidden.filter(
													( k ) => k !== key
												)
											: [ ...hidden, key ]
									)
								}
							/>
							{ t( label ) }
						</label>
					) ) }
				</div>
			) }
		</div>
	);
}

/** Page x of y, previous/next, a page box and the rows-per-page choice. */
function Pager( { at, pages, perPage, onPage, onPerPage } ) {
	return (
		<div className="stcp-pager">
			<span className="stcp-pager__of">
				{ format( 'anPageOf', at, pages ) }
			</span>
			<div className="stcp-pager__step">
				<button
					type="button"
					className="stcp-pager__btn"
					aria-label={ t( 'anPrevPage' ) }
					disabled={ at <= 1 }
					onClick={ () => onPage( at - 1 ) }
				>
					‹
				</button>
				<button
					type="button"
					className="stcp-pager__btn"
					aria-label={ t( 'anNextPage' ) }
					disabled={ at >= pages }
					onClick={ () => onPage( at + 1 ) }
				>
					›
				</button>
			</div>
			<label className="stcp-pager__field" htmlFor="stcp-go-page">
				{ t( 'anGoToPage' ) }
				<input
					id="stcp-go-page"
					className="stcp-input"
					type="number"
					min="1"
					max={ pages }
					value={ at }
					onChange={ ( event ) => {
						const n = parseInt( event.target.value, 10 );
						if ( n >= 1 ) {
							onPage( Math.min( n, pages ) );
						}
					} }
				/>
			</label>
			<div className="stcp-pager__field">
				{ t( 'anRowsPerPage' ) }
				<Select
					label={ t( 'anRowsPerPage' ) }
					value={ perPage }
					options={ [ 10, 25, 50, 100 ].map( ( n ) => ( {
						value: n,
						label: String( n ),
					} ) ) }
					onChange={ ( value ) => onPerPage( Number( value ) ) }
				/>
			</div>
		</div>
	);
}

/** The Revenue table as WooCommerce's: a title, Download, a column menu, columns you can sort and hide. */
function RevenueTable( { data } ) {
	const [ page, setPage ] = useState( 1 );
	const [ perPage, setPerPage ] = useState( 25 );
	const [ hidden, setHidden ] = useState( readHidden );
	const [ sort, setSort ] = useState( { key: 'date', down: true } );
	const shown = REVENUE_COLUMNS.filter(
		( [ key ] ) => ! hidden.includes( key )
	);

	const rows = [ ...data.rows ].sort( ( a, b ) => {
		const x = sort.key === 'date' ? a.date : a.raw[ sort.key ];
		const y = sort.key === 'date' ? b.date : b.raw[ sort.key ];
		let order = 0;
		if ( x < y ) {
			order = -1;
		} else if ( x > y ) {
			order = 1;
		}
		return sort.down ? -order : order;
	} );
	const pages = Math.max( 1, Math.ceil( rows.length / perPage ) );
	const at = Math.min( page, pages );
	const visible = rows.slice( ( at - 1 ) * perPage, at * perPage );

	const save = ( next ) => {
		setHidden( next );
		try {
			window.localStorage.setItem( HIDDEN_KEY, JSON.stringify( next ) );
		} catch {
			// The choice just is not kept.
		}
	};

	const head = ( key, label, num ) => {
		let direction = 'none';
		if ( sort.key === key ) {
			direction = sort.down ? 'descending' : 'ascending';
		}
		return (
			<th
				key={ key }
				className={ num ? 'is-num' : undefined }
				aria-sort={ direction }
			>
				<button
					type="button"
					className="stcp-sorter"
					onClick={ () => {
						setPage( 1 );
						setSort( {
							key,
							down: sort.key === key ? ! sort.down : true,
						} );
					} }
				>
					{ label }
					{ sort.key === key && (
						<span aria-hidden="true">
							{ sort.down ? ' ↓' : ' ↑' }
						</span>
					) }
				</button>
			</th>
		);
	};

	const labels = { date: t( 'anDate' ), totals: t( 'anTotals' ) };
	REVENUE_COLUMNS.forEach( ( [ key, label ] ) => {
		labels[ key ] = t( label );
	} );

	return (
		<section className="stcp-card stcp-tablecard">
			<div className="stcp-tablecard__head">
				<h2 className="stcp-row__title">{ t( 'anRevenue' ) }</h2>
				<div className="stcp-tablecard__tools">
					<button
						type="button"
						className="stcp-btn stcp-btn--secondary"
						onClick={ () =>
							downloadCsv( data.rows, data.totals, labels )
						}
					>
						<Icon name="download" size={ 18 } />
						{ t( 'anDownload' ) }
					</button>
					<ColumnMenu hidden={ hidden } onChange={ save } />
				</div>
			</div>
			<div className="stcp-tablewrap">
				<table className="stcp-table">
					<thead>
						<tr>
							{ head( 'date', t( 'anDate' ), false ) }
							{ shown.map( ( [ key, label ] ) =>
								head( key, t( label ), true )
							) }
						</tr>
					</thead>
					<tbody>
						<tr className="stcp-table__total">
							<td>{ t( 'anTotals' ) }</td>
							{ shown.map( ( [ key ] ) => (
								<td key={ key } className="is-num">
									{ data.totals[ key ] }
								</td>
							) ) }
						</tr>
						{ visible.map( ( row ) => (
							<tr key={ row.date }>
								<td>{ row.date }</td>
								{ shown.map( ( [ key ] ) => (
									<td key={ key } className="is-num">
										{ row[ key ] }
									</td>
								) ) }
							</tr>
						) ) }
					</tbody>
				</table>
			</div>
			<Pager
				at={ at }
				pages={ pages }
				perPage={ perPage }
				onPage={ setPage }
				onPerPage={ ( n ) => {
					setPerPage( n );
					setPage( 1 );
				} }
			/>
			<p className="stcp-tablecard__sum">
				<span>
					<strong>{ data.rows.length }</strong>{ ' ' }
					{ t( UNITS[ data.interval ] || 'anUnitDays' ) }
				</span>
				{ shown.map( ( [ key, label ] ) => (
					<span key={ key }>
						<strong>{ data.totals[ key ] }</strong> { t( label ) }
					</span>
				) ) }
			</p>
		</section>
	);
}

/** WooCommerce's Revenue report: the chart, then one row per day, week or month and a totals row. */
function SummaryChart( { data, cards, interval, onInterval } ) {
	const charted = data.series.length > 0;
	const [ metric, setMetric ] = useState(
		cards.includes( 'net' ) ? 'net' : cards[ 0 ]
	);
	const names = {
		day: t( 'anByDayOpt' ),
		week: t( 'anByWeek' ),
		month: t( 'anByMonth' ),
		quarter: t( 'anByQuarter' ),
	};

	// A card can drive the chart only when the chart has a series for it.
	const pickable = ( id ) => charted && id in data.series[ 0 ];

	return (
		<>
			<div className={ 'stcp-stats ' + STAT_GRID[ cards.length ] }>
				{ cards
					.map( ( id ) =>
						data.cards.find( ( card ) => card.id === id )
					)
					.map( ( card ) => {
						const pick = pickable( card.id );
						const Tag = pick ? 'button' : 'div';

						return (
							<Tag
								type={ pick ? 'button' : undefined }
								key={ card.id }
								className={
									'stcp-card stcp-stat' +
									( pick ? ' stcp-stat--pick' : '' ) +
									( pick && metric === card.id
										? ' is-active'
										: '' )
								}
								aria-pressed={
									pick ? metric === card.id : undefined
								}
								onClick={
									pick
										? () => setMetric( card.id )
										: undefined
								}
							>
								<div className="stcp-stat__label">
									{ t( CARD_LABELS[ card.id ] ) }
								</div>
								<div className="stcp-stat__value">
									{ card.value }
								</div>
								<Change
									change={ card.change }
									year={ data.compare === 'year' }
								/>
								<Spark series={ data.series } id={ card.id } />
							</Tag>
						);
					} ) }
			</div>
			{ charted && (
				<ChartBlock
					data={ data }
					metric={ metric }
					control={
						<Select
							label={ t( 'anInterval' ) }
							value={ interval || data.interval }
							options={ data.choices.map( ( value ) => ( {
								value,
								label: names[ value ],
							} ) ) }
							onChange={ onInterval }
						/>
					}
				/>
			) }
		</>
	);
}

/** WooCommerce's Revenue report: seven cards, the chart, then a table of the buckets. */
function Revenue( { data, interval, onInterval } ) {
	return (
		<>
			<SummaryChart
				data={ data }
				cards={ REVENUE_CARDS }
				interval={ interval }
				onInterval={ onInterval }
			/>
			<RevenueTable data={ data } />
		</>
	);
}

const STOCK_WORDS = {
	instock: 'anInStock',
	outofstock: 'anOutOfStock',
	onbackorder: 'anOnBackorder',
};

/**
 * What each ranked report shows: the heading, the name column, an optional small line beside the name, the other
 * columns ([ key, label, number? ]) and the column it starts sorted by.
 */
const TABLES = {
	products: {
		title: 'anProducts',
		name: 'anProduct',
		sub: [ 'sku', 'anSku' ],
		sort: 'net',
		columns: [
			[ 'items', 'anItems', true ],
			[ 'net', 'anNet', true ],
			[ 'orders', 'anOrders', true ],
			[ 'stock', 'anStock', false ],
		],
	},
	categories: {
		title: 'anCategories',
		name: 'anCategory',
		sort: 'net',
		columns: [
			[ 'items', 'anItems', true ],
			[ 'net', 'anNet', true ],
			[ 'orders', 'anOrders', true ],
		],
	},
	coupons: {
		title: 'anCoupons',
		name: 'anCoupon',
		sort: 'amount',
		columns: [
			[ 'orders', 'anOrders', true ],
			[ 'amount', 'anCouponAmount', true ],
		],
	},
	taxes: {
		title: 'anTaxes',
		name: 'anTaxCode',
		sort: 'total',
		columns: [
			[ 'orders', 'anOrders', true ],
			[ 'order_tax', 'anOrderTax', true ],
			[ 'ship_tax', 'anShippingTax', true ],
			[ 'total', 'anTaxTotal', true ],
		],
	},
	customers: {
		title: 'anCustomers',
		name: 'anCustomer',
		sub: [ 'location', 'anLocation' ],
		sort: 'spent',
		columns: [
			[ 'orders', 'anOrders', true ],
			[ 'spent', 'anTotalSpend', true ],
			[ 'average', 'anAvgValue', true ],
		],
	},
};

/** A ranked report as a table: the best first, columns that sort, a CSV and paging. */
function DataTable( { rows, kind } ) {
	const spec = TABLES[ kind ];
	const { columns } = spec;
	const [ sort, setSort ] = useState( { key: spec.sort, down: true } );
	const [ page, setPage ] = useState( 1 );
	const [ perPage, setPerPage ] = useState( 25 );

	if ( ! rows.length ) {
		return <EmptyState icon="gauge" text={ t( 'anEmpty' ) } />;
	}

	const text = ( row, key ) => {
		if ( key === 'stock' ) {
			return row.stock_status ? t( STOCK_WORDS[ row.stock_status ] ) : '';
		}
		return row[ key ];
	};

	const sorted = [ ...rows ].sort( ( a, b ) => {
		const x =
			sort.key === 'name' ? a.name.toLowerCase() : a.raw[ sort.key ];
		const y =
			sort.key === 'name' ? b.name.toLowerCase() : b.raw[ sort.key ];
		let order = 0;
		if ( x < y ) {
			order = -1;
		} else if ( x > y ) {
			order = 1;
		}
		return sort.down ? -order : order;
	} );
	const pages = Math.max( 1, Math.ceil( sorted.length / perPage ) );
	const at = Math.min( page, pages );
	const visible = sorted.slice( ( at - 1 ) * perPage, at * perPage );

	const head = ( key, label, num ) => {
		let direction = 'none';
		if ( sort.key === key ) {
			direction = sort.down ? 'descending' : 'ascending';
		}
		return (
			<th
				key={ key }
				className={ num ? 'is-num' : undefined }
				aria-sort={ direction }
			>
				<button
					type="button"
					className="stcp-sorter"
					onClick={ () => {
						setPage( 1 );
						setSort( {
							key,
							down:
								sort.key === key ? ! sort.down : key !== 'name',
						} );
					} }
				>
					{ label }
					{ sort.key === key && (
						<span aria-hidden="true">
							{ sort.down ? ' ↓' : ' ↑' }
						</span>
					) }
				</button>
			</th>
		);
	};

	const download = () => {
		const header = [
			t( spec.name ),
			...( spec.sub ? [ t( spec.sub[ 1 ] ) ] : [] ),
			...columns.map( ( [ , label ] ) => t( label ) ),
		];
		const lines = [ header ].concat(
			sorted.map( ( row ) => [
				row.name,
				...( spec.sub ? [ row[ spec.sub[ 0 ] ] ] : [] ),
				...columns.map( ( [ key ] ) =>
					key in row.raw ? row.raw[ key ] : text( row, key )
				),
			] )
		);
		saveCsv( lines, kind + '.csv' );
	};

	return (
		<section className="stcp-card stcp-tablecard">
			<div className="stcp-tablecard__head">
				<h2 className="stcp-row__title">{ t( spec.title ) }</h2>
				<div className="stcp-tablecard__tools">
					<button
						type="button"
						className="stcp-btn stcp-btn--secondary"
						onClick={ download }
					>
						<Icon name="download" size={ 18 } />
						{ t( 'anDownload' ) }
					</button>
				</div>
			</div>
			<div className="stcp-tablewrap">
				<table className="stcp-table">
					<thead>
						<tr>
							{ head( 'name', t( spec.name ), false ) }
							{ columns.map( ( [ key, label, num ] ) =>
								head( key, t( label ), num )
							) }
						</tr>
					</thead>
					<tbody>
						{ visible.map( ( row ) => (
							<tr key={ row.id }>
								<td>
									<span className="stcp-cell__name">
										{ row.name }
									</span>
									{ spec.sub && row[ spec.sub[ 0 ] ] && (
										<span className="stcp-muted">
											{ ' · ' + row[ spec.sub[ 0 ] ] }
										</span>
									) }
								</td>
								{ columns.map( ( [ key, , num ] ) => (
									<td
										key={ key }
										className={ num ? 'is-num' : undefined }
									>
										{ text( row, key ) }
									</td>
								) ) }
							</tr>
						) ) }
					</tbody>
				</table>
			</div>
			<Pager
				at={ at }
				pages={ pages }
				perPage={ perPage }
				onPage={ setPage }
				onPerPage={ ( n ) => {
					setPerPage( n );
					setPage( 1 );
				} }
			/>
		</section>
	);
}

function Report( { report, range, interval, onInterval, compare } ) {
	const { data, error, loading, reload } = useApi(
		'/analytics/' +
			report +
			'?from=' +
			range.from +
			'&to=' +
			range.to +
			( interval ? '&interval=' + interval : '' ) +
			( compare === 'year' ? '&compare=year' : '' )
	);

	if ( error ) {
		return <ErrorState message={ error } onRetry={ reload } />;
	}
	if ( loading || ! data ) {
		return <Skeleton />;
	}
	if ( ! data.available || ! data.ready ) {
		return (
			<>
				<div className="stcp-notice stcp-notice--danger" role="status">
					{ data.available
						? t( 'anNotReady' )
						: t( 'anUnavailable' ) }{ ' ' }
					<a className="stcp-link" href={ data.wc_url }>
						{ t( 'anOpenWc' ) }
					</a>
				</div>
				{ data.fallback && (
					<>
						<div className="stcp-stats stcp-stats--five">
							{ data.fallback.cards.map( ( card ) => (
								<div
									key={ card.id }
									className="stcp-card stcp-stat"
								>
									<div className="stcp-stat__label">
										{ t( CARD_LABELS[ card.id ] ) }
									</div>
									<div className="stcp-stat__value">
										{ card.value }
									</div>
								</div>
							) ) }
						</div>
						<p className="stcp-help">
							{ t( 'anFallbackNote' ) }{ ' ' }
							{ data.fallback.partial && t( 'anFallbackPart' ) }
						</p>
					</>
				) }
			</>
		);
	}

	return (
		<>
			{ report === 'overview' && <Overview data={ data } /> }
			{ report === 'revenue' && (
				<Revenue
					data={ data }
					interval={ interval }
					onInterval={ onInterval }
				/>
			) }
			{ TABLES[ report ] && (
				<>
					<SummaryChart
						data={ data }
						cards={ CARDS[ report ] }
						interval={ interval }
						onInterval={ onInterval }
					/>
					<DataTable rows={ data.rows } kind={ report } />
				</>
			) }
			<p className="stcp-help">{ t( 'anNote' ) }</p>
			<a className="stcp-link" href={ data.wc_url }>
				{ t( 'anOpenWc' ) }
			</a>
		</>
	);
}

/** The period is kept while you move between reports. */
const kept = {
	active: 'today',
	range: preset( 'today' ),
	custom: preset( 'today' ),
	compare: 'period',
};

export function Analytics( { params } ) {
	const requested = params && params[ 0 ];
	const report = REPORTS.some( ( [ value ] ) => value === requested )
		? requested
		: 'overview';
	const [ active, setActive ] = useState( kept.active );
	const [ range, setRange ] = useState( kept.range );
	const [ custom, setCustom ] = useState( kept.custom );
	const [ interval, setStep ] = useState( '' );
	const [ compare, setCompare ] = useState( kept.compare );

	return (
		<>
			<Chips
				items={ [
					{ value: 'today', label: t( 'anToday' ) },
					{ value: '7', label: t( 'an7' ) },
					{ value: '30', label: t( 'an30' ) },
					{ value: 'month', label: t( 'anMonth' ) },
					{ value: 'custom', label: t( 'anCustom' ) },
				] }
				active={ active }
				onSelect={ ( value ) => {
					setActive( value );
					kept.active = value;
					if ( value !== 'custom' ) {
						const next = preset( value );
						setRange( next );
						kept.range = next;
					}
				} }
			/>
			{ active === 'custom' && (
				<div className="stcp-inline-form stcp-daterange">
					{ [
						[ 'from', t( 'anFrom' ) ],
						[ 'to', t( 'anTo' ) ],
					].map( ( [ key, label ] ) => (
						<label
							key={ key }
							className="stcp-field"
							htmlFor={ 'stcp-an-' + key }
						>
							<span className="stcp-label">{ label }</span>
							<input
								className="stcp-input"
								type="date"
								id={ 'stcp-an-' + key }
								aria-label={ label }
								value={ custom[ key ] }
								onChange={ ( event ) => {
									const next = {
										...custom,
										[ key ]: event.target.value,
									};
									setCustom( next );
									kept.custom = next;
								} }
							/>
						</label>
					) ) }
					<button
						type="button"
						className="stcp-btn stcp-btn--secondary"
						onClick={ () => {
							if ( ! custom.from || ! custom.to ) {
								toast( t( 'anCustom' ), 'error' );
								return;
							}
							setRange( { ...custom } );
							kept.range = { ...custom };
						} }
					>
						{ t( 'anShow' ) }
					</button>
				</div>
			) }
			{ [
				'overview',
				'revenue',
				'products',
				'categories',
				'coupons',
				'taxes',
				'customers',
			].includes( report ) && (
				<div className="stcp-compare">
					<span className="stcp-label">{ t( 'anCompare' ) }</span>
					<Select
						label={ t( 'anCompare' ) }
						value={ compare }
						options={ [
							{ value: 'period', label: t( 'anPrevPeriod' ) },
							{ value: 'year', label: t( 'anPrevYear' ) },
						] }
						onChange={ ( value ) => {
							setCompare( value );
							kept.compare = value;
						} }
					/>
				</div>
			) }
			{ /* A new key per report and period: the figures load fresh. */ }
			{ report === 'insights' ? (
				<Extension
					key={ range.from + range.to }
					name="analytics-pro/insights"
					range={ range }
					fallback={ <ProOnly /> }
				/>
			) : (
				<Report
					key={ report + range.from + range.to + interval + compare }
					report={ report }
					range={ range }
					interval={ interval }
					onInterval={ setStep }
					compare={ compare }
				/>
			) }
		</>
	);
}
