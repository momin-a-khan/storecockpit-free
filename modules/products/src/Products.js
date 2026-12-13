// Products: list, search, stock filter, and inline edit of price, stock and status. Works for simple and
// variable products (each variation has its own controls).

import { useState } from '@wordpress/element';
import {
	Badge,
	Chips,
	ConfirmSheet,
	Extension,
	Icon,
	InlineEdit,
	LoadMore,
	SaveSelect,
	SearchBar,
	EmptyList,
	Skeleton,
	api,
	navigate,
	t,
	toast,
	usePagedList,
} from '@storecockpit/app';
import { LoadedCount, PageSizeField, usePageSize } from './PageSize';

/** POST a quick edit; the reply is the fresh product (passed to `onSaved` so the row's badge stays right). */
async function save( product, fields, onSaved ) {
	const fresh = await api.post( '/products/' + product.id, fields );
	if ( onSaved ) {
		onSaved( fresh );
	}
	return fresh;
}

function stockLabel( status ) {
	if ( status === 'outofstock' ) {
		return t( 'stockOut' );
	}
	return status === 'onbackorder' ? t( 'stockBackorder' ) : t( 'stockIn' );
}

const priceText = ( value ) => ( value === '' ? t( 'priceNone' ) : value );
const saleText = ( value ) => ( value === '' ? t( 'priceAddSale' ) : value );

function Controls( { product, onSaved } ) {
	const statusLabels = {
		publish: t( 'statusPublish' ),
		draft: t( 'statusDraft' ),
		private: t( 'statusPrivate' ),
	};
	const statuses =
		product.type === 'variation'
			? [ 'publish', 'private' ]
			: [ 'publish', 'draft', 'private' ];

	return (
		<div className="stcp-controls">
			{ product.type === 'variable' && (
				<span className="stcp-muted">
					{ product.price_label || t( 'variablePrice' ) }
				</span>
			) }
			{ product.type !== 'variable' && product.price_editable && (
				<>
					<InlineEdit
						label={ t( 'priceRegular' ) }
						display={ priceText( product.regular_price ) }
						value={ product.regular_price }
						onSave={ async ( text ) => {
							const fresh = await save(
								product,
								{
									regular_price: text,
								},
								onSaved
							);
							return {
								display: priceText( fresh.regular_price ),
								value: fresh.regular_price,
							};
						} }
					/>
					<InlineEdit
						label={ t( 'priceSale' ) }
						display={ saleText( product.sale_price ) }
						value={ product.sale_price }
						onSave={ async ( text ) => {
							const fresh = await save(
								product,
								{
									sale_price: text,
								},
								onSaved
							);
							return {
								display: saleText( fresh.sale_price ),
								value: fresh.sale_price,
							};
						} }
					/>
				</>
			) }
			{ product.manage_stock ? (
				<InlineEdit
					label={ t( 'qtyLabel' ) }
					display={ String( product.stock_qty ) }
					value={ String( product.stock_qty ) }
					inputMode="numeric"
					onSave={ async ( text ) => {
						const fresh = await save(
							product,
							{
								stock_quantity: text,
							},
							onSaved
						);
						return {
							display: String( fresh.stock_qty ),
							value: String( fresh.stock_qty ),
						};
					} }
				/>
			) : (
				<SaveSelect
					label={ t( 'qtyLabel' ) }
					value={ product.stock_status }
					options={ [
						{
							value: 'instock',
							label: t( 'stockIn' ),
						},
						{ value: 'outofstock', label: t( 'stockOut' ) },
						{ value: 'onbackorder', label: t( 'stockBackorder' ) },
					] }
					onChange={ async ( value ) =>
						(
							await save(
								product,
								{ stock_status: value },
								onSaved
							)
						).stock_status
					}
				/>
			) }
			<SaveSelect
				label={ t( 'statusLabel' ) }
				value={ product.status }
				options={ statuses.map( ( s ) => ( {
					value: s,
					label: statusLabels[ s ],
				} ) ) }
				onChange={ async ( value ) =>
					( await save( product, { status: value }, onSaved ) ).status
				}
			/>
		</div>
	);
}

function ProductRow( { product: initial, onTrashed } ) {
	const [ open, setOpen ] = useState( false );
	const [ asking, setAsking ] = useState( false );
	const [ product, setProduct ] = useState( initial );
	const variations = product.variations || [];

	return (
		<div className="stcp-product">
			<div className="stcp-product__head">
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
					<div className="stcp-row__title">{ product.name }</div>
					<div className="stcp-muted">
						{ [
							product.sku,
							product.type === 'variable' ? product.type : null,
						]
							.filter( Boolean )
							.join( ' · ' ) }
					</div>
				</div>
				<div className="stcp-product__tools">
					<Badge status={ product.stock_status }>
						{ stockLabel( product.stock_status ) }
					</Badge>
					<button
						type="button"
						className="stcp-iconbtn"
						aria-label={ t( 'pdEdit' ) + ': ' + product.name }
						title={ t( 'pdEdit' ) }
						onClick={ () =>
							navigate( '/products/edit/' + product.id )
						}
					>
						<Icon name="edit" size={ 20 } />
					</button>
					<button
						type="button"
						className="stcp-iconbtn"
						aria-label={ t( 'pdTrash' ) + ': ' + product.name }
						title={ t( 'pdTrash' ) }
						onClick={ () => setAsking( true ) }
					>
						<Icon name="trash" size={ 20 } />
					</button>
				</div>
			</div>
			{ asking && (
				<ConfirmSheet
					title={ t( 'pdTrashTitle' ) }
					text={ product.name + '\n' + t( 'pdTrashText' ) }
					confirmLabel={ t( 'pdTrash' ) }
					onConfirm={ async () => {
						try {
							await api.delete( '/products/' + product.id );
						} catch ( e ) {
							toast( e.message, 'error' );
							throw e;
						}
						toast( t( 'pdTrashed' ) );
						onTrashed();
					} }
					onClose={ () => setAsking( false ) }
				/>
			) }
			<Controls
				product={ product }
				onSaved={ ( fresh ) =>
					setProduct( ( p ) => ( {
						...p,
						...fresh,
						variations: p.variations,
					} ) )
				}
			/>
			{ variations.length > 0 && (
				<>
					<button
						type="button"
						className="stcp-btn stcp-btn--secondary stcp-btn--small"
						aria-expanded={ open }
						onClick={ () => setOpen( ! open ) }
					>
						{ ( open
							? t( 'hideVariations' )
							: t( 'showVariations' ) ) +
							' (' +
							variations.length +
							')' }
					</button>
					<div className="stcp-variations" hidden={ ! open }>
						{ variations.map( ( variation ) => (
							<div
								key={ variation.id }
								className="stcp-variation"
							>
								<div className="stcp-row__title">
									{ variation.name }
								</div>
								<Controls product={ variation } />
							</div>
						) ) }
					</div>
				</>
			) }
		</div>
	);
}

export function Products( { query } ) {
	const [ stock, setStock ] = useState( query.get( 'stock' ) || 'all' );
	const [ search, setSearch ] = useState( '' );
	const pageSize = usePageSize( 'stcp_products_per_page' );
	const perPage = pageSize.size;
	const params = {
		stock,
		per_page: perPage,
		...( search ? { search } : {} ),
	};

	const list = usePagedList( '/products', params, ( data ) => data.products );

	let body;
	if ( list.error ) {
		body = <p className="stcp-error">{ list.error }</p>;
	} else if ( list.loading && list.page === 1 ) {
		body = <Skeleton />;
	} else if ( ! list.items.length ) {
		body = <EmptyList icon="package" title={ t( 'productsEmpty' ) } />;
	} else {
		body = (
			<div className="stcp-card stcp-list">
				{ list.items.map( ( product ) => (
					<ProductRow
						key={ product.id }
						product={ product }
						onTrashed={ list.reload }
					/>
				) ) }
			</div>
		);
	}

	return (
		<>
			<div className="stcp-listbar">
				<SearchBar
					placeholder={ t( 'productsSearch' ) }
					onSearch={ setSearch }
				/>
				<PageSizeField
					id="stcp-per-page"
					label={ t( 'pdPerPage' ) }
					state={ pageSize }
				/>
				<div className="stcp-listbar__actions">
					<Extension name="products-pro/export" />
					<button
						type="button"
						className="stcp-btn stcp-btn--primary"
						onClick={ () => navigate( '/products/new' ) }
					>
						{ t( 'pdAdd' ) }
					</button>
				</div>
			</div>
			<Chips
				items={ [
					{ value: 'all', label: t( 'stockAll' ) },
					{
						value: 'instock',
						label: t( 'stockIn' ),
						tone: 'success',
					},
					{ value: 'low', label: t( 'stockLow' ), tone: 'warning' },
					{ value: 'out', label: t( 'stockOut' ), tone: 'danger' },
				] }
				active={ stock }
				onSelect={ setStock }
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
