// 7-day sales column chart: single series, hairline grid, rounded data ends, selective labels (today and the best
// day), a hover/focus tooltip, and a table twin so every value is readable without hovering.

import { useEffect, useRef, useState } from '@wordpress/element';
import { Icon, format, t } from '@storecockpit/app';
import { compact, niceTicks } from './util';

const PLOT_H = 200;
const AXIS_H = 28;
const LEFT = 48;
const RIGHT = 8;
const TOP = 18;

function useWidth( ref ) {
	const [ width, setWidth ] = useState( 600 );

	useEffect( () => {
		const measure = () =>
			ref.current &&
			setWidth( Math.max( 280, ref.current.clientWidth || 600 ) );
		measure();
		let timer = null;
		const onResize = () => {
			clearTimeout( timer );
			timer = setTimeout( measure, 150 );
		};
		window.addEventListener( 'resize', onResize );
		return () => {
			clearTimeout( timer );
			window.removeEventListener( 'resize', onResize );
		};
	}, [ ref ] );

	return width;
}

export function SalesChart( { week, currency } ) {
	const wrap = useRef( null );
	const width = useWidth( wrap );
	const [ hover, setHover ] = useState( -1 );

	const total = week.reduce( ( sum, d ) => sum + d.sales, 0 );
	const max = Math.max( ...week.map( ( d ) => d.sales ), 0 );
	const ticks = niceTicks( max );
	const yMax = ticks[ ticks.length - 1 ] || 1;
	const band = ( width - LEFT - RIGHT ) / week.length;
	const barW = Math.min( 24, band * 0.6 );
	const y = ( v ) => TOP + PLOT_H - ( v / yMax ) * PLOT_H;
	const base = y( 0 );
	const maxIndex = week.findIndex( ( d ) => d.sales === max );

	let tip = null;
	if ( hover >= 0 && wrap.current ) {
		const day = week[ hover ];
		const box = wrap.current.getBoundingClientRect();
		const scale = box.width / width;
		const cx = LEFT + band * hover + band / 2;
		tip = (
			<div
				className="stcp-chart__tip"
				role="status"
				style={ {
					left: Math.min(
						Math.max( cx * scale, 70 ),
						box.width - 70
					),
					top: Math.max( 0, y( day.sales ) * scale - 8 ),
				} }
			>
				<strong>{ day.sales_formatted }</strong>
				<span>
					{ day.date + ' · ' + format( 'dashNOrders', day.orders ) }
				</span>
			</div>
		);
	}

	return (
		<section className="stcp-panel stcp-panel--chart">
			<div className="stcp-panel__head">
				<div className="stcp-panel__heading">
					<span className="stcp-panel__icon">
						<Icon name="trending" size={ 18 } />
					</span>
					<div>
						<h3 className="stcp-panel__title">
							{ t( 'dashSalesWeek' ) }
						</h3>
						<p className="stcp-panel__sub">
							{ t( 'dashSalesWeekSub' ) }
						</p>
					</div>
				</div>
				<div className="stcp-panel__figure">
					{ format(
						'dashWeekTotal',
						currency + ' ' + compact( total )
					) }
				</div>
			</div>
			<div className="stcp-chart" ref={ wrap }>
				<svg
					className="stcp-chart__svg"
					viewBox={ `0 0 ${ width } ${ TOP + PLOT_H + AXIS_H }` }
					width="100%"
					role="img"
					aria-label={ t( 'dashSalesWeek' ) }
				>
					{ ticks.map( ( v ) => (
						<g key={ v }>
							<line
								x1={ LEFT }
								x2={ width - RIGHT }
								y1={ y( v ) }
								y2={ y( v ) }
								className="stcp-chart__grid"
							/>
							<text
								x={ LEFT - 8 }
								y={ y( v ) + 4 }
								className="stcp-chart__tick"
								textAnchor="end"
							>
								{ compact( v ) }
							</text>
						</g>
					) ) }
					{ week.map( ( day, i ) => {
						const cx = LEFT + band * i + band / 2;
						const x0 = cx - barW / 2;
						const top0 = y( day.sales );
						const heightBar = base - top0;
						const r = Math.min( 4, heightBar, barW / 2 );
						const classes =
							'stcp-chart__bar' +
							( i === week.length - 1 ? ' is-today' : '' ) +
							( i === hover ? ' is-hover' : '' );

						return (
							<g
								key={ day.date }
								className={ classes }
								tabIndex={ 0 }
								role="img"
								aria-label={
									day.date +
									': ' +
									day.sales_formatted +
									', ' +
									format( 'dashNOrders', day.orders )
								}
								onPointerEnter={ () => setHover( i ) }
								onPointerLeave={ () => setHover( -1 ) }
								onFocus={ () => setHover( i ) }
								onBlur={ () => setHover( -1 ) }
							>
								{ /* Transparent hit area: the whole column, not just the painted bar. */ }
								<rect
									x={ LEFT + band * i }
									y={ TOP }
									width={ band }
									height={ PLOT_H }
									className="stcp-chart__hit"
								/>
								{ heightBar > 0.5 && (
									// Rounded data end, square at the baseline.
									<path
										className="stcp-chart__col"
										d={ `M${ x0 },${ base } V${ top0 + r } Q${ x0 },${ top0 } ${ x0 + r },${ top0 } H${ x0 + barW - r } Q${ x0 + barW },${ top0 } ${ x0 + barW },${ top0 + r } V${ base } Z` }
									/>
								) }
								<text
									x={ cx }
									y={ TOP + PLOT_H + 18 }
									className="stcp-chart__tick"
									textAnchor="middle"
								>
									{ day.label }
								</text>
								{ day.sales > 0 &&
									( i === week.length - 1 ||
										i === maxIndex ) && (
										<text
											x={ cx }
											y={ top0 - 6 }
											className="stcp-chart__value"
											textAnchor="middle"
										>
											{ compact( day.sales ) }
										</text>
									) }
							</g>
						);
					} ) }
					<line
						x1={ LEFT }
						x2={ width - RIGHT }
						y1={ base }
						y2={ base }
						className="stcp-chart__axis"
					/>
				</svg>
				{ tip }
				{ total === 0 && (
					<div className="stcp-chart__empty">
						<Icon name="trending" size={ 24 } />
						<p>{ t( 'dashChartEmpty' ) }</p>
					</div>
				) }
			</div>
			<details className="stcp-chart__table">
				<summary>{ t( 'dashShowTable' ) }</summary>
				<table className="stcp-table">
					<thead>
						<tr>
							<th>{ t( 'dashDay' ) }</th>
							<th className="is-num">{ t( 'dashSales' ) }</th>
							<th className="is-num">{ t( 'dashOrdersCol' ) }</th>
						</tr>
					</thead>
					<tbody>
						{ week.map( ( d ) => (
							<tr key={ d.date }>
								<td>{ d.date }</td>
								<td className="is-num">
									{ d.sales_formatted }
								</td>
								<td className="is-num">{ d.orders }</td>
							</tr>
						) ) }
					</tbody>
				</table>
			</details>
		</section>
	);
}
