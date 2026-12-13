// Edit a product: the same fields as Add product, filled in. A variable product has no price or stock of its own;
// those stay on its variations in the list.

import { useEffect, useRef, useState } from '@wordpress/element';
import {
	ConfirmSheet,
	ErrorState,
	Skeleton,
	api,
	navigate,
	t,
	toast,
	useApi,
} from '@storecockpit/app';
import { ProductFields } from './ProductForm';

const KEYS = [
	'name',
	'sku',
	'status',
	'regular_price',
	'sale_price',
	'cost_price',
	'manage_stock',
	'stock_quantity',
	'stock_status',
	'category_ids',
	'brand_ids',
	'short_description',
	'description',
	'image_id',
	'image_url',
	'gallery',
];

export function EditProduct( { id } ) {
	const lists = useApi( '/products/form' );
	const product = useApi( '/products/' + id + '/details' );
	const [ form, setForm ] = useState( null );
	const [ busy, setBusy ] = useState( false );
	const [ asking, setAsking ] = useState( false );
	const nameField = useRef( null );
	const loaded = product.data;

	useEffect( () => {
		if ( loaded ) {
			setForm(
				Object.fromEntries(
					KEYS.map( ( key ) => [ key, loaded[ key ] ] )
				)
			);
		}
	}, [ loaded ] );

	const failure = lists.error || product.error;
	if ( failure ) {
		return (
			<ErrorState
				message={ failure }
				onRetry={ () => {
					lists.reload();
					product.reload();
				} }
			/>
		);
	}
	if ( ! lists.data || ! loaded || ! form ) {
		return <Skeleton />;
	}

	const set = ( key, value ) =>
		setForm( ( f ) => ( { ...f, [ key ]: value } ) );

	const standard = [ 'publish', 'draft', 'private' ].includes(
		loaded.status
	);
	const meta = {
		price: loaded.price_editable,
		cost: loaded.cost_visible !== false,
		stock: loaded.stock_editable,
		extraStatus: standard
			? null
			: { value: loaded.status, label: loaded.status_label },
	};

	const save = async () => {
		if ( ! form.name.trim() ) {
			toast( t( 'pdNeedName' ), 'error' );
			if ( nameField.current ) {
				nameField.current.focus();
			}
			return;
		}
		const body = {
			name: form.name,
			sku: form.sku,
			status: form.status,
			category_ids: form.category_ids,
			brand_ids: form.brand_ids,
			short_description: form.short_description,
			description: form.description,
			image_id: form.image_id,
			gallery_ids: form.gallery.map( ( item ) => item.id ),
		};
		if ( loaded.price_editable ) {
			body.regular_price = form.regular_price;
			body.sale_price = form.sale_price;
			if ( loaded.cost_visible !== false ) {
				body.cost_price = form.cost_price;
			}
		}
		if ( loaded.stock_editable ) {
			body.manage_stock = form.manage_stock;
			body.stock_quantity = form.manage_stock ? form.stock_quantity : 0;
			body.stock_status = form.stock_status;
		}
		setBusy( true );
		try {
			await api.post( '/products/' + id + '/details', body );
			toast( t( 'pdSaved' ) );
			navigate( '/products' );
		} catch ( e ) {
			toast( e.message, 'error' );
		} finally {
			setBusy( false );
		}
	};

	return (
		<>
			{ loaded.type === 'variable' && (
				<p className="stcp-muted">{ t( 'pdVariableNote' ) }</p>
			) }
			<ProductFields
				data={ lists.data }
				form={ form }
				set={ set }
				setAll={ ( part ) => setForm( ( f ) => ( { ...f, ...part } ) ) }
				meta={ meta }
				nameField={ nameField }
			/>
			<div className="stcp-formactions">
				<div className="stcp-actionrow stcp-actionrow--one">
					<button
						type="button"
						className="stcp-btn stcp-btn--primary"
						disabled={ busy }
						onClick={ save }
					>
						{ t( 'pdSave' ) }
					</button>
					<button
						type="button"
						className="stcp-btn stcp-btn--secondary"
						onClick={ () => navigate( '/products' ) }
					>
						{ t( 'editCancel' ) }
					</button>
					<button
						type="button"
						className="stcp-btn stcp-btn--danger-soft"
						onClick={ () => setAsking( true ) }
					>
						{ t( 'pdTrash' ) }
					</button>
				</div>
				<p className="stcp-help stcp-formactions__links">
					{ loaded.edit_url && (
						<a className="stcp-link" href={ loaded.edit_url }>
							{ t( 'pdFullEditor' ) }
						</a>
					) }
					{ loaded.view_url && loaded.status === 'publish' && (
						<>
							{ ' · ' }
							<a
								className="stcp-link"
								href={ loaded.view_url }
								target="_blank"
								rel="noreferrer"
							>
								{ t( 'pdViewProduct' ) }
							</a>
						</>
					) }
				</p>
			</div>
			{ asking && (
				<ConfirmSheet
					title={ t( 'pdTrashTitle' ) }
					text={ loaded.name + '\n' + t( 'pdTrashText' ) }
					confirmLabel={ t( 'pdTrash' ) }
					onConfirm={ async () => {
						try {
							await api.delete( '/products/' + id );
						} catch ( e ) {
							toast( e.message, 'error' );
							throw e;
						}
						toast( t( 'pdTrashed' ) );
						navigate( '/products' );
					} }
					onClose={ () => setAsking( false ) }
				/>
			) }
		</>
	);
}
