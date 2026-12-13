// The analytics chart: a line (with a soft area under it) for this period and a dashed line for the period before;
// a few days or months are drawn as paired columns instead. Hairline grid, a hover/focus tooltip, arrow keys, and a
// table twin so every value can be read without the chart.

import { useEffect, useRef, useState } from '@wordpress/element';
import { Icon, t } from '@storecockpit/app';
import { compact, full, niceTicks, smoothPath } from './util';

let counter = 0;
const PLOT_H = 220;
const AXIS_H = 28;
const LEFT = 52;
const RIGHT = 12;
const TOP = 16;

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

/** "10-03" for days and weeks, "2026-10" for months. */
function tickLabel( date, interval ) {
	return interval === 'month' || interval === 'quarter'
		? date.slice( 0, 7 )
		: date.slice( 5 );
}

export function Chart( {
	series,
	previous,
	metric,
	money,
	currency,
	interval,
	compare,
	ranges,
	lead,
	control,
	title,
} ) {
	const prevName = t( compare === 'year' ? 'anPrevYear' : 'anPrevPeriod' );
	const wrap = useRef( null );
	const uid = useRef( null );
	if ( ! uid.current ) {
		counter += 1;
		uid.current = 'stcp-g' + counter;
	}
	const width = useWidth( wrap );
	const [ hover, setHover ] = useState( -1 );
	const [ showNow, setShowNow ] = useState( true );
	const [ showBefore, setShowBefore ] = useState( true );
	const [ kind, setKind ] = useState( 'line' );

	const n = series.length;
	const now = series.map( ( b ) => b[ metric ] );
	const before = series.map( ( _, i ) =>
		previous[ i ] ? previous[ i ][ metric ] : null
	);
	const beforeHas = before.some( ( v ) => v );
	const hasBefore = beforeHas && showBefore;
	const drawNow = showNow;
	const shown = [
		...( drawNow ? now : [] ),
		...( hasBefore ? before.map( ( v ) => v || 0 ) : [] ),
	];
	const max = Math.max( ...shown, 0 );
	const min = Math.min( ...shown, 0 );
	const ticks = niceTicks( max, min );
	const yMin = ticks[ 0 ];
	const yMax = ticks[ ticks.length - 1 ] || 1;
	const plotW = width - LEFT - RIGHT;
	const asColumns = n <= 3 || kind === 'bar';
	const band = plotW / Math.max( n, 1 );
	const x = ( i ) =>
		asColumns
			? LEFT + band * i + band / 2
			: LEFT + ( n === 1 ? plotW / 2 : ( plotW * i ) / ( n - 1 ) );
	const y = ( v ) =>
		TOP + PLOT_H - ( ( v - yMin ) / ( yMax - yMin || 1 ) ) * PLOT_H;
	const base = y( 0 );
	const show = ( v ) => ( money ? currency + ' ' + full( v ) : full( v ) );
	const axis = ( v ) => ( money ? compact( v ) : compact( v ) );
	const total = now.reduce( ( a, b ) => a + b, 0 );
	const totalBefore = before.reduce( ( a, b ) => a + ( b || 0 ), 0 );

	const every = Math.max( 1, Math.ceil( n / 6 ) );
	const linePath = smoothPath( now.map( ( v, i ) => [ x( i ), y( v ) ] ) );
	const areaPath = n
		? linePath + ` L${ x( n - 1 ) },${ base } L${ x( 0 ) },${ base } Z`
		: '';
	// The period before: one smooth stretch for each run of days that have a figure.
	const runs = [];
	before.forEach( ( v, i ) => {
		if ( v === null ) {
			runs.push( [] );
		} else {
			if ( ! runs.length ) {
				runs.push( [] );
			}
			runs[ runs.length - 1 ].push( [ x( i ), y( v ) ] );
		}
	} );
	const beforePath = runs.map( smoothPath ).join( ' ' );
	// A lone day between gaps has no line to draw, so it gets a dot.
	const beforeDots = runs.filter( ( run ) => run.length === 1 );
	const peak = now.indexOf( Math.max( ...now ) );
	const animKey = [
		metric,
		kind,
		n,
		interval,
		compare,
		showNow,
		showBefore,
	].join( '-' );

	const moveTo = ( event ) => {
		if ( ! wrap.current || asColumns ) {
			return;
		}
		const box = wrap.current.getBoundingClientRect();
		const px = ( ( event.clientX - box.left ) / box.width ) * width;
		const index = Math.round( ( ( px - LEFT ) / plotW ) * ( n - 1 ) );
		setHover( Math.min( n - 1, Math.max( 0, index ) ) );
	};

	const onKey = ( event ) => {
		if ( event.key === 'ArrowRight' || event.key === 'ArrowLeft' ) {
			event.preventDefault();
			const step = event.key === 'ArrowRight' ? 1 : -1;
			setHover( ( h ) => Math.min( n - 1, Math.max( 0, h + step ) ) );
		} else if ( event.key === 'Escape' ) {
			setHover( -1 );
		}
	};

	let tip = null;
	if ( hover >= 0 && hover < n && wrap.current ) {
		const box = wrap.current.getBoundingClientRect();
		const scale = box.width / width;
		tip = (
			<div
				className="stcp-chart__tip"
				role="status"
				style={ {
					left: Math.min(
						Math.max( x( hover ) * scale, 90 ),
						box.width - 90
					),
					top: Math.max(
						0,
						Math.min(
							y( now[ hover ] ),
							hasBefore && before[ hover ] !== null
								? y( before[ hover ] )
								: Infinity
						) *
							scale -
							14
					),
				} }
			>
				<span className="stcp-chart__tipdate">
					{ series[ hover ].date }
				</span>
				<span className="stcp-chart__tiprow">
					<i className="stcp-chart__dot stcp-chart__dot--now" />
					<strong>{ show( now[ hover ] ) }</strong>
				</span>
				{ hasBefore && before[ hover ] !== null && (
					<span className="stcp-chart__tiprow stcp-chart__tiprow--before">
						<i className="stcp-chart__dot stcp-chart__dot--before" />
						{ prevName + ': ' + show( before[ hover ] ) }
					</span>
				) }
			</div>
		);
	}

	return (
		<>
			<div className="stcp-lchart__legend">
				{ lead }
				<label className="stcp-lchart__toggle" htmlFor="stcp-chart-now">
					<input
						id="stcp-chart-now"
						type="checkbox"
						checked={ showNow }
						onChange={ ( event ) =>
							setShowNow( event.target.checked )
						}
					/>
					<span className="stcp-lchart__key stcp-lchart__key--now">
						{ ranges ? ranges.now : t( 'anThisPeriod' ) }
					</span>
					<strong>{ show( total ) }</strong>
				</label>
				{ ( ranges || beforeHas ) && (
					<label
						className="stcp-lchart__toggle stcp-lchart__toggle--before"
						htmlFor="stcp-chart-before"
					>
						<input
							id="stcp-chart-before"
							type="checkbox"
							checked={ showBefore }
							onChange={ ( event ) =>
								setShowBefore( event.target.checked )
							}
						/>
						<span className="stcp-lchart__key stcp-lchart__key--before">
							{ ranges ? ranges.before : prevName }
						</span>
						<strong>{ show( totalBefore ) }</strong>
					</label>
				) }
				{ control && (
					<div className="stcp-lchart__control">{ control }</div>
				) }
				<div
					className="stcp-lchart__kind"
					role="group"
					aria-label={ t( 'anChartType' ) }
				>
					{ [
						[ 'line', 'anLine', 'M3 16l5-6 4 3 6-8' ],
						[ 'bar', 'anBars', 'M5 18V9M10 18V4M15 18v-6' ],
					].map( ( [ value, label, path ] ) => (
						<button
							key={ value }
							type="button"
							className={
								'stcp-lchart__kindbtn' +
								( kind === value ? ' is-active' : '' )
							}
							aria-pressed={ kind === value }
							aria-label={ t( label ) }
							title={ t( label ) }
							onClick={ () => setKind( value ) }
						>
							<svg
								viewBox="0 0 20 20"
								width="18"
								height="18"
								aria-hidden="true"
							>
								<path
									d={ path }
									fill="none"
									stroke="currentColor"
									strokeWidth="2"
									strokeLinecap="round"
									strokeLinejoin="round"
								/>
							</svg>
						</button>
					) ) }
				</div>
			</div>
			<div className="stcp-chart" ref={ wrap }>
				<svg
					className="stcp-chart__svg"
					viewBox={ `0 0 ${ width } ${ TOP + PLOT_H + AXIS_H }` }
					width="100%"
					role="img"
					aria-label={ title }
					tabIndex={ 0 }
					onPointerMove={ moveTo }
					onPointerLeave={ () => setHover( -1 ) }
					onFocus={ () => hover < 0 && setHover( n - 1 ) }
					onBlur={ () => setHover( -1 ) }
					onKeyDown={ onKey }
				>
					<defs>
						<linearGradient
							id={ uid.current + '-area' }
							x1="0"
							y1="0"
							x2="0"
							y2="1"
						>
							<stop
								offset="0%"
								style={ {
									stopColor: 'var(--stcp-primary)',
									stopOpacity: 0.34,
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
						<linearGradient
							id={ uid.current + '-bar' }
							x1="0"
							y1="0"
							x2="0"
							y2="1"
						>
							<stop
								offset="0%"
								style={ { stopColor: 'var(--stcp-primary)' } }
							/>
							<stop
								offset="100%"
								style={ {
									stopColor: 'var(--stcp-primary)',
									stopOpacity: 0.55,
								} }
							/>
						</linearGradient>
					</defs>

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
								{ axis( v ) }
							</text>
						</g>
					) ) }
					<line
						x1={ LEFT }
						x2={ width - RIGHT }
						y1={ base }
						y2={ base }
						className="stcp-chart__axis"
					/>
					<g key={ animKey } className="stcp-lchart__plot">
						{ asColumns ? (
							series.map( ( bucket, i ) => {
								const w = Math.max(
									2,
									Math.min( 26, band * 0.36 )
								);
								const col = ( v, dx, cls ) => {
									const top = y( v || 0 );
									const h = Math.abs( base - top );
									return h > 0.5 ? (
										<rect
											x={ x( i ) + dx }
											y={ Math.min( top, base ) }
											width={ w }
											height={ h }
											rx={ Math.min( 5, w / 2 ) }
											className={
												cls + ' stcp-lchart__grow'
											}
											fill={
												cls === 'stcp-lchart__col'
													? `url(#${ uid.current }-bar)`
													: undefined
											}
										/>
									) : null;
								};
								return (
									<g
										key={ bucket.date }
										onPointerEnter={ () => setHover( i ) }
									>
										<rect
											x={ LEFT + band * i }
											y={ TOP }
											width={ band }
											height={ PLOT_H }
											className="stcp-chart__hit"
										/>
										{ hasBefore &&
											col(
												before[ i ],
												-w - 2,
												'stcp-lchart__col stcp-lchart__col--before'
											) }
										{ drawNow &&
											col(
												now[ i ],
												hasBefore ? 2 : -w / 2,
												'stcp-lchart__col'
											) }
									</g>
								);
							} )
						) : (
							<>
								{ drawNow && (
									<path
										d={ areaPath }
										className="stcp-lchart__area"
										fill={ `url(#${ uid.current }-area)` }
									/>
								) }
								{ hasBefore && (
									<path
										d={ beforePath }
										className="stcp-lchart__line stcp-lchart__line--before"
									/>
								) }
								{ hasBefore &&
									beforeDots.map( ( [ [ cx, cy ] ] ) => (
										<circle
											key={ cx }
											cx={ cx }
											cy={ cy }
											r="3.5"
											className="stcp-lchart__dot stcp-lchart__dot--before"
										/>
									) ) }
								{ drawNow && (
									<path
										d={ linePath }
										pathLength="1"
										className="stcp-lchart__line"
									/>
								) }
								{ drawNow && hover >= 0 && hover < n && (
									<>
										<line
											x1={ x( hover ) }
											x2={ x( hover ) }
											y1={ TOP }
											y2={ base }
											className="stcp-lchart__guide"
										/>
										<circle
											cx={ x( hover ) }
											cy={ y( now[ hover ] ) }
											r="11"
											className="stcp-lchart__halo"
										/>
										<circle
											cx={ x( hover ) }
											cy={ y( now[ hover ] ) }
											r="5"
											className="stcp-lchart__dot"
										/>
									</>
								) }
								{ drawNow &&
									peak >= 0 &&
									now[ peak ] > 0 &&
									hover < 0 && (
										<g className="stcp-lchart__peak">
											<circle
												cx={ x( peak ) }
												cy={ y( now[ peak ] ) }
												r="9"
												className="stcp-lchart__halo"
											/>
											<circle
												cx={ x( peak ) }
												cy={ y( now[ peak ] ) }
												r="4.5"
												className="stcp-lchart__dot"
											/>
										</g>
									) }
							</>
						) }
					</g>
					{ series.map( ( bucket, i ) =>
						i % every === 0 ? (
							<text
								key={ bucket.date }
								x={ x( i ) }
								y={ TOP + PLOT_H + 18 }
								className="stcp-chart__tick"
								textAnchor="middle"
							>
								{ tickLabel( bucket.date, interval ) }
							</text>
						) : null
					) }
				</svg>
				{ tip }
				{ ( ! showNow || total === 0 ) &&
					! ( hasBefore && totalBefore > 0 ) && (
						<div className="stcp-chart__empty">
							<Icon name="trending" size={ 24 } />
							<p>{ t( 'anEmpty' ) }</p>
						</div>
					) }
			</div>
			<details className="stcp-chart__table">
				<summary>{ t( 'anShowTable' ) }</summary>
				<table className="stcp-table">
					<thead>
						<tr>
							<th>{ t( 'anDate' ) }</th>
							<th className="is-num">{ t( 'anThisPeriod' ) }</th>
							{ hasBefore && (
								<th className="is-num">{ prevName }</th>
							) }
						</tr>
					</thead>
					<tbody>
						{ series.map( ( bucket, i ) => (
							<tr key={ bucket.date }>
								<td>{ tickLabel( bucket.date, interval ) }</td>
								<td className="is-num">{ show( now[ i ] ) }</td>
								{ hasBefore && (
									<td className="is-num">
										{ before[ i ] === null
											? '–'
											: show( before[ i ] ) }
									</td>
								) }
							</tr>
						) ) }
					</tbody>
				</table>
			</details>
		</>
	);
}
