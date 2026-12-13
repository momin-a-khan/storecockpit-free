// The product form shared by Add product and Edit product: name, price, stock, visibility, categories, brand,
// descriptions and a picture. `meta` says what a product can have (a variable product has no price or stock of its own).

import { Icon, TextField, Toggle, Select, toast, t } from '@storecockpit/app';

export const EMPTY = {
	name: '',
	regular_price: '',
	sale_price: '',
	cost_price: '',
	sku: '',
	manage_stock: false,
	stock_quantity: '',
	stock_status: 'instock',
	status: 'publish',
	category_ids: [],
	brand_ids: [],
	short_description: '',
	description: '',
	gallery: [],
	image_id: 0,
	image_url: '',
};

/** A scrollable list of tick boxes for a tree of terms (children are indented). */
export function CheckList( { label, terms, picked, onChange, empty } ) {
	return (
		<div className="stcp-field">
			<div className="stcp-label">{ label }</div>
			{ terms.length ? (
				<div
					className="stcp-checklist"
					role="group"
					aria-label={ label }
				>
					{ terms.map( ( term ) => (
						<label
							key={ term.id }
							className="stcp-checklist__item"
							htmlFor={ 'stcp-term-' + term.id }
							style={ {
								paddingInlineStart: 8 + term.depth * 18,
							} }
						>
							<input
								type="checkbox"
								id={ 'stcp-term-' + term.id }
								checked={ picked.includes( term.id ) }
								onChange={ ( event ) =>
									onChange(
										event.target.checked
											? [ ...picked, term.id ]
											: picked.filter(
													( id ) => id !== term.id
												)
									)
								}
							/>
							<span>{ term.name }</span>
						</label>
					) ) }
				</div>
			) : (
				<p className="stcp-muted">{ empty }</p>
			) }
		</div>
	);
}

export function ImageField( { url, onPick, onRemove } ) {
	const pick = () => {
		if ( ! window.wp || ! window.wp.media ) {
			toast( t( 'pdNoMedia' ), 'error' );
			return;
		}
		const frame = window.wp.media( {
			title: t( 'pdImage' ),
			multiple: false,
			library: { type: 'image' },
		} );
		frame.on( 'select', () => {
			const picked = frame.state().get( 'selection' ).first().toJSON();
			onPick(
				picked.id,
				( picked.sizes && picked.sizes.thumbnail
					? picked.sizes.thumbnail.url
					: picked.url ) || ''
			);
		} );
		frame.open();
	};

	return (
		<div className="stcp-field">
			<div className="stcp-label">{ t( 'pdImage' ) }</div>
			{ url && <img className="stcp-logo" src={ url } alt="" /> }
			<div className="stcp-inline-form">
				<button
					type="button"
					className="stcp-btn stcp-btn--secondary"
					onClick={ pick }
				>
					{ url ? t( 'pdChangeImage' ) : t( 'pdChooseImage' ) }
				</button>
				{ url && (
					<button
						type="button"
						className="stcp-btn stcp-btn--secondary"
						onClick={ onRemove }
					>
						{ t( 'pdRemoveImage' ) }
					</button>
				) }
			</div>
		</div>
	);
}

const MAX_GALLERY = 30;

/** Extra pictures: choose several from the media library, put them in order, take any away. */
export function GalleryField( { items, onChange } ) {
	const add = () => {
		if ( ! window.wp || ! window.wp.media ) {
			toast( t( 'pdNoMedia' ), 'error' );
			return;
		}
		const frame = window.wp.media( {
			title: t( 'pdGallery' ),
			multiple: 'add',
			library: { type: 'image' },
		} );
		frame.on( 'select', () => {
			const chosen = frame
				.state()
				.get( 'selection' )
				.toJSON()
				.map( ( picked ) => ( {
					id: picked.id,
					url:
						( picked.sizes && picked.sizes.thumbnail
							? picked.sizes.thumbnail.url
							: picked.url ) || '',
				} ) );
			const have = new Set( items.map( ( item ) => item.id ) );
			onChange(
				[
					...items,
					...chosen.filter( ( item ) => ! have.has( item.id ) ),
				].slice( 0, MAX_GALLERY )
			);
		} );
		frame.open();
	};

	const move = ( index, by ) => {
		const next = [ ...items ];
		const [ one ] = next.splice( index, 1 );
		next.splice( index + by, 0, one );
		onChange( next );
	};

	return (
		<div className="stcp-field">
			<div className="stcp-label">{ t( 'pdGallery' ) }</div>
			{ items.length > 0 && (
				<ul className="stcp-gallery">
					{ items.map( ( item, index ) => (
						<li className="stcp-gallery__item" key={ item.id }>
							<img src={ item.url } alt="" loading="lazy" />
							<div className="stcp-gallery__tools">
								<button
									type="button"
									className="stcp-iconbtn"
									aria-label={ t( 'pdMoveEarlier' ) }
									disabled={ index === 0 }
									onClick={ () => move( index, -1 ) }
								>
									<Icon name="back" size={ 16 } />
								</button>
								<button
									type="button"
									className="stcp-iconbtn"
									aria-label={ t( 'pdRemoveImage' ) }
									onClick={ () =>
										onChange(
											items.filter(
												( one ) => one.id !== item.id
											)
										)
									}
								>
									<Icon name="x" size={ 16 } />
								</button>
								<button
									type="button"
									className="stcp-iconbtn stcp-flip"
									aria-label={ t( 'pdMoveLater' ) }
									disabled={ index === items.length - 1 }
									onClick={ () => move( index, 1 ) }
								>
									<Icon name="back" size={ 16 } />
								</button>
							</div>
						</li>
					) ) }
				</ul>
			) }
			<div className="stcp-inline-form">
				<button
					type="button"
					className="stcp-btn stcp-btn--secondary"
					disabled={ items.length >= MAX_GALLERY }
					onClick={ add }
				>
					{ t( 'pdGalleryAdd' ) }
				</button>
			</div>
			<p className="stcp-help">{ t( 'pdGalleryHelp' ) }</p>
		</div>
	);
}

/**
 * @param {Object}                          props
 * @param {Object}                          props.data      Lists from /products/form (categories, brands, brands_enabled).
 * @param {Object}                          props.form      Current values.
 * @param {(key: string, value: *) => void} props.set       set( key, value ).
 * @param {(part: Object) => void}          props.setAll    setAll( partial ) for several keys at once.
 * @param {Object}                          props.meta      { price: bool, stock: bool, extraStatus: {value,label}|null }.
 * @param {Object}                          props.nameField Ref for the name input.
 * @param {*}                               props.extra     Shown where price and stock would be (the variation builder).
 */
export function ProductFields( {
	data,
	form,
	set,
	setAll,
	meta,
	nameField,
	extra,
} ) {
	return (
		<section className="stcp-card stcp-form">
			<div className="stcp-field">
				<label className="stcp-label" htmlFor="stcp-pd-name">
					{ t( 'pdName' ) }
				</label>
				<input
					ref={ nameField }
					className="stcp-input"
					id="stcp-pd-name"
					type="text"
					maxLength={ 200 }
					autoComplete="off"
					value={ form.name }
					onChange={ ( event ) => set( 'name', event.target.value ) }
				/>
			</div>
			{ meta.price && (
				<div className="stcp-fieldgrid">
					<TextField
						id="stcp-pd-price"
						label={ t( 'priceRegular' ) }
						inputMode="decimal"
						value={ form.regular_price }
						onChange={ ( value ) => set( 'regular_price', value ) }
					/>
					<TextField
						id="stcp-pd-sale"
						label={ t( 'pdSalePrice' ) }
						inputMode="decimal"
						value={ form.sale_price }
						onChange={ ( value ) => set( 'sale_price', value ) }
					/>
				</div>
			) }
			{ meta.price && meta.cost !== false && (
				<TextField
					id="stcp-pd-cost"
					label={ t( 'pdCostPrice' ) }
					inputMode="decimal"
					help={ t( 'pdCostHelp' ) }
					value={ form.cost_price }
					onChange={ ( value ) => set( 'cost_price', value ) }
				/>
			) }
			{ meta.sku !== false && (
				<TextField
					id="stcp-pd-sku"
					label={ t( 'pdSku' ) }
					value={ form.sku }
					onChange={ ( value ) => set( 'sku', value ) }
				/>
			) }
			{ extra }
			{ meta.stock && (
				<>
					<div className="stcp-between">
						<span className="stcp-label">
							{ t( 'pdTrackStock' ) }
						</span>
						<Toggle
							checked={ form.manage_stock }
							label={ t( 'pdTrackStock' ) }
							onToggle={ ( next ) => set( 'manage_stock', next ) }
						/>
					</div>
					{ form.manage_stock ? (
						<TextField
							id="stcp-pd-qty"
							label={ t( 'pdStockQty' ) }
							inputMode="numeric"
							value={ form.stock_quantity }
							onChange={ ( value ) =>
								set( 'stock_quantity', value )
							}
						/>
					) : (
						<div className="stcp-field">
							<label
								className="stcp-label"
								htmlFor="stcp-pd-stock-status"
							>
								{ t( 'pdStockStatus' ) }
							</label>
							<Select
								block
								id="stcp-pd-stock-status"
								value={ form.stock_status }
								options={ [
									{ value: 'instock', label: t( 'stockIn' ) },
									{
										value: 'outofstock',
										label: t( 'stockOut' ),
									},
									{
										value: 'onbackorder',
										label: t( 'stockBackorder' ),
									},
								] }
								onChange={ ( next ) =>
									set( 'stock_status', next )
								}
							/>
						</div>
					) }
				</>
			) }
			<div className="stcp-field">
				<label className="stcp-label" htmlFor="stcp-pd-status">
					{ t( 'pdStatus' ) }
				</label>
				<Select
					block
					id="stcp-pd-status"
					value={ form.status }
					options={ [
						{ value: 'publish', label: t( 'statusPublish' ) },
						{ value: 'draft', label: t( 'statusDraft' ) },
						{ value: 'private', label: t( 'statusPrivate' ) },
						...( meta.extraStatus ? [ meta.extraStatus ] : [] ),
					] }
					onChange={ ( next ) => set( 'status', next ) }
				/>
			</div>
			<CheckList
				label={ t( 'pdCategories' ) }
				terms={ data.categories }
				picked={ form.category_ids }
				onChange={ ( ids ) => set( 'category_ids', ids ) }
				empty={ t( 'pdNoneYet' ) }
			/>
			{ data.brands_enabled && (
				<CheckList
					label={ t( 'pdBrands' ) }
					terms={ data.brands }
					picked={ form.brand_ids }
					onChange={ ( ids ) => set( 'brand_ids', ids ) }
					empty={ t( 'pdNoneYet' ) }
				/>
			) }
			<TextField
				id="stcp-pd-short"
				label={ t( 'pdShortDesc' ) }
				multiline
				value={ form.short_description }
				onChange={ ( value ) => set( 'short_description', value ) }
			/>
			<TextField
				id="stcp-pd-description"
				label={ t( 'pdDescription' ) }
				multiline
				value={ form.description }
				onChange={ ( value ) => set( 'description', value ) }
			/>
			<ImageField
				url={ form.image_url }
				onPick={ ( id, url ) =>
					setAll( { image_id: id, image_url: url } )
				}
				onRemove={ () => setAll( { image_id: 0, image_url: '' } ) }
			/>
			<GalleryField
				items={ form.gallery }
				onChange={ ( items ) => set( 'gallery', items ) }
			/>
		</section>
	);
}
