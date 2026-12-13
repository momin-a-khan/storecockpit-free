// Add a simple product: name, price, stock, visibility, categories, brand, a short description and a picture.

import { useRef, useState } from '@wordpress/element';
import {
	Icon,
	api,
	navigate,
	t,
	toast,
	useApi,
	ErrorState,
	Skeleton,
} from '@storecockpit/app';
import { EMPTY, ProductFields } from './ProductForm';

export function AddProduct() {
	const { data, error, loading, reload } = useApi( '/products/form' );
	const [ form, setForm ] = useState( EMPTY );
	const [ busy, setBusy ] = useState( false );
	const [ added, setAdded ] = useState( null );
	const nameField = useRef( null );

	if ( error ) {
		return <ErrorState message={ error } onRetry={ reload } />;
	}
	if ( loading || ! data ) {
		return <Skeleton />;
	}

	const set = ( key, value ) =>
		setForm( ( f ) => ( { ...f, [ key ]: value } ) );

	if ( added ) {
		return (
			<section className="stcp-card stcp-form stcp-done">
				<div className="stcp-done__icon">
					<Icon name="check" size={ 28 } />
				</div>
				<h2 className="stcp-row__title">{ t( 'pdAdded' ) }</h2>
				<p className="stcp-muted">{ added.name }</p>
				<div className="stcp-actionrow">
					<button
						type="button"
						className="stcp-btn stcp-btn--primary"
						onClick={ () => {
							setAdded( null );
							setForm( EMPTY );
						} }
					>
						{ t( 'pdAddAnother' ) }
					</button>
					<button
						type="button"
						className="stcp-btn stcp-btn--secondary"
						onClick={ () => navigate( '/products' ) }
					>
						{ t( 'pdSeeAll' ) }
					</button>
				</div>
				{ added.edit_url && (
					<a className="stcp-link" href={ added.edit_url }>
						{ t( 'pdFullEditor' ) }
					</a>
				) }
			</section>
		);
	}

	const save = async () => {
		if ( ! form.name.trim() ) {
			toast( t( 'pdNeedName' ), 'error' );
			if ( nameField.current ) {
				nameField.current.focus();
			}
			return;
		}
		setBusy( true );
		try {
			const product = await api.post( '/products', {
				type: 'simple',
				name: form.name,
				regular_price: form.regular_price,
				sale_price: form.sale_price,
				cost_price: data.cost_visible !== false ? form.cost_price : '',
				sku: form.sku,
				manage_stock: form.manage_stock,
				stock_quantity: form.manage_stock ? form.stock_quantity : 0,
				stock_status: form.stock_status,
				status: form.status,
				category_ids: form.category_ids,
				brand_ids: form.brand_ids,
				short_description: form.short_description,
				description: form.description,
				image_id: form.image_id,
				gallery_ids: form.gallery.map( ( item ) => item.id ),
			} );
			setAdded( product );
		} catch ( e ) {
			toast( e.message, 'error' );
		} finally {
			setBusy( false );
		}
	};

	return (
		<>
			<p className="stcp-muted">{ t( 'pdIntroLite' ) }</p>
			<ProductFields
				data={ data }
				form={ form }
				set={ set }
				setAll={ ( part ) => setForm( ( f ) => ( { ...f, ...part } ) ) }
				meta={ {
					price: true,
					cost: data.cost_visible !== false,
					stock: true,
					sku: true,
					extraStatus: null,
				} }
				nameField={ nameField }
			/>
			<button
				type="button"
				className="stcp-btn stcp-btn--primary stcp-btn--block"
				disabled={ busy }
				onClick={ save }
			>
				{ t( 'pdAdd' ) }
			</button>
		</>
	);
}
