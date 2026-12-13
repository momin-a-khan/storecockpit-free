// Stock: low-stock and out-of-stock lists with + / − buttons, and the low-stock threshold.

import { useEffect, useState } from '@wordpress/element';
import {
	Badge,
	Chips,
	Icon,
	LoadMore,
	EmptyList,
	Skeleton,
	api,
	t,
	toast,
	useApi,
	usePagedList,
} from '@storecockpit/app';
import { LoadedCount } from '../../products/src/PageSize';

function Threshold( { onSaved } ) {
	const { data } = useApi( '/settings/stock' );
	const [ value, setValue ] = useState( '' );
	const [ busy, setBusy ] = useState( false );

	useEffect( () => {
		if ( data ) {
			setValue( String( data.settings.low_stock_threshold ) );
		}
	}, [ data ] );

	const save = async () => {
		setBusy( true );
		try {
			const saved = await api.post( '/settings/stock', {
				values: { low_stock_threshold: value.trim() },
			} );
			setValue( String( saved.settings.low_stock_threshold ) );
			toast( t( 'saved' ) );
			onSaved();
		} catch ( error ) {
			toast( error.message, 'error' );
		} finally {
			setBusy( false );
		}
	};

	return (
		<section className="stcp-card stcp-setting">
			<span className="stcp-setting__icon" aria-hidden="true">
				<Icon name="alert" size={ 22 } />
			</span>
			<label className="stcp-setting__label" htmlFor="stcp-threshold">
				{ t( 'stockThreshold' ) }
			</label>
			<div className="stcp-setting__controls">
				<input
					type="text"
					inputMode="numeric"
					className="stcp-input stcp-input--short"
					id="stcp-threshold"
					value={ value }
					disabled={ ! data }
					onChange={ ( event ) => setValue( event.target.value ) }
					onKeyDown={ ( event ) => event.key === 'Enter' && save() }
				/>
				<span className="stcp-muted">{ t( 'stockUnits' ) }</span>
				<button
					type="button"
					className="stcp-btn stcp-btn--primary"
					disabled={ busy || ! data }
					onClick={ save }
				>
					{ t( 'stockSave' ) }
				</button>
			</div>
		</section>
	);
}

function StockRow( { product } ) {
	const [ qty, setQty ] = useState( product.stock_qty );
	const [ busy, setBusy ] = useState( false );
	const title = product.parent_name
		? product.parent_name + ' – ' + product.name
		: product.name;

	const adjust = async ( delta ) => {
		setBusy( true );
		try {
			const fresh = await api.post( '/stock/' + product.id + '/adjust', {
				delta,
			} );
			setQty( fresh.stock_qty );
		} catch ( error ) {
			toast( error.message, 'error' );
		} finally {
			setBusy( false );
		}
	};

	const off = busy || ! product.manage_stock;

	const out =
		product.stock_status === 'outofstock' ||
		( product.manage_stock && qty <= 0 );

	return (
		<div className="stcp-row stcp-stockrow">
			{ product.image ? (
				<img
					className="stcp-thumb"
					src={ product.image }
					alt=""
					loading="lazy"
				/>
			) : (
				<div className="stcp-thumb stcp-thumb--empty" />
			) }
			<div className="stcp-row__main">
				<div className="stcp-row__title">{ title }</div>
				<div className="stcp-muted">
					{ product.manage_stock
						? product.sku
						: t( 'stockNotTracked' ) }
				</div>
			</div>
			<Badge tone={ out ? 'danger' : 'warning' }>
				{ out ? t( 'stockTabOut' ) : t( 'stockTabLow' ) }
			</Badge>
			<div className="stcp-stepper">
				<button
					type="button"
					className="stcp-stepper__btn"
					aria-label={ t( 'stockMinus' ) + ': ' + title }
					disabled={ off }
					onClick={ () => adjust( -1 ) }
				>
					<Icon name="minus" size={ 18 } />
				</button>
				<strong
					className={
						'stcp-stepper__value' + ( out ? ' is-out' : ' is-low' )
					}
					aria-live="polite"
				>
					{ product.manage_stock ? qty : '—' }
				</strong>
				<button
					type="button"
					className="stcp-stepper__btn"
					aria-label={ t( 'stockPlus' ) + ': ' + title }
					disabled={ off }
					onClick={ () => adjust( 1 ) }
				>
					<Icon name="plus" size={ 18 } />
				</button>
			</div>
		</div>
	);
}

export function Stock( { query } ) {
	const [ type, setType ] = useState(
		query.get( 'type' ) === 'out' ? 'out' : 'low'
	);
	const list = usePagedList(
		'/stock/low',
		{ type },
		( data ) => data.products
	);

	let body;
	if ( list.error ) {
		body = <p className="stcp-error">{ list.error }</p>;
	} else if ( list.loading && list.page === 1 ) {
		body = <Skeleton />;
	} else if ( ! list.items.length ) {
		body = (
			<EmptyList
				icon="package"
				title={ t(
					type === 'out' ? 'stockEmptyOut' : 'stockEmptyLow'
				) }
			/>
		);
	} else {
		body = (
			<div className="stcp-card stcp-list">
				{ list.items.map( ( product ) => (
					<StockRow key={ product.id } product={ product } />
				) ) }
			</div>
		);
	}

	return (
		<>
			<Threshold onSaved={ list.reload } />
			<Chips
				items={ [
					{
						value: 'low',
						label: t( 'stockTabLow' ),
						tone: 'warning',
					},
					{ value: 'out', label: t( 'stockTabOut' ), tone: 'danger' },
				] }
				active={ type }
				onSelect={ setType }
			/>
			{ ! list.error && list.data && (
				<LoadedCount
					shown={ list.items.length }
					total={ list.data.total }
				/>
			) }
			{ body }
			<div className="stcp-more">
				{ ! list.error && list.pages > list.page && (
					<LoadMore busy={ list.loading } onClick={ list.loadMore } />
				) }
			</div>
		</>
	);
}
