// Categories and brands: the same screen for both. A tree of names; add one, rename it, move it, delete it.

import { useEffect, useState } from '@wordpress/element';
import {
	Badge,
	ConfirmSheet,
	EmptyList,
	ErrorState,
	FormSheet,
	Icon,
	Skeleton,
	api,
	format,
	t,
	toast,
	useApi,
} from '@storecockpit/app';
import { PageSizeField, Pager, usePageSize } from './PageSize';

/**
 * Parent choices for a term: everything except itself and the terms under it (it cannot move under its own child).
 *
 * @param {Array}  terms Every term, in tree order.
 * @param {number} id    The term being edited (0 when adding).
 */
function parentOptions( terms, id ) {
	const blocked = new Set( id ? [ id ] : [] );

	// Terms come parent first, so one pass finds all descendants.
	terms.forEach( ( term ) => {
		if ( blocked.has( term.parent ) ) {
			blocked.add( term.id );
		}
	} );

	return [
		{ value: '0', label: t( 'tmTopLevel' ) },
		...terms
			.filter( ( term ) => ! blocked.has( term.id ) )
			.map( ( term ) => ( {
				value: String( term.id ),
				label: '— '.repeat( term.depth ) + term.name,
			} ) ),
	];
}

export function Terms( { kind } ) {
	const brands = kind === 'brands';
	const { data, error, loading, reload, setData } = useApi(
		'/products/terms/' + kind
	);
	const [ editing, setEditing ] = useState( null ); // null | { term } | { term: null } for adding
	const [ deleting, setDeleting ] = useState( null );
	const pageSize = usePageSize( 'stcp_terms_per_page' );
	const [ page, setPage ] = useState( 1 );

	// A new page size starts again from the first page.
	useEffect( () => setPage( 1 ), [ pageSize.size ] );

	if ( error ) {
		return <ErrorState message={ error } onRetry={ reload } />;
	}
	if ( loading || ! data ) {
		return <Skeleton />;
	}

	const terms = data.terms;
	const lastPage = Math.max( 1, Math.ceil( terms.length / pageSize.size ) );
	const here = Math.min( page, lastPage );
	const shown = terms.slice(
		( here - 1 ) * pageSize.size,
		here * pageSize.size
	);
	const save = async ( values ) => {
		const body = {
			name: values.name,
			slug: values.slug,
			description: values.description,
			parent: Number( values.parent || 0 ),
		};
		try {
			const path =
				'/products/terms/' +
				kind +
				( editing.term ? '/' + editing.term.id : '' );
			setData( await api.post( path, body ) );
			toast( t( 'saved' ) );
		} catch ( e ) {
			toast( e.message, 'error' );
			throw e;
		}
	};

	const remove = async () => {
		try {
			setData(
				await api.delete(
					'/products/terms/' + kind + '/' + deleting.id
				)
			);
			toast( t( 'tmDeleted' ) );
		} catch ( e ) {
			toast( e.message, 'error' );
			throw e;
		}
	};

	let sheetTitle = brands ? t( 'tmAddBrand' ) : t( 'tmAddCategory' );
	if ( editing && editing.term ) {
		sheetTitle = brands ? t( 'tmEditBrand' ) : t( 'tmEditCategory' );
	}

	return (
		<>
			<div className="stcp-toolbar">
				<button
					type="button"
					className="stcp-btn stcp-btn--primary"
					onClick={ () => setEditing( { term: null } ) }
				>
					<Icon name="plus" size={ 18 } />
					{ brands ? t( 'tmAddBrand' ) : t( 'tmAddCategory' ) }
				</button>
			</div>

			{ terms.length ? (
				<div className="stcp-card stcp-list">
					{ shown.map( ( term ) => (
						<div key={ term.id } className="stcp-row">
							<div
								className="stcp-row__main"
								style={ {
									paddingInlineStart: term.depth * 20,
								} }
							>
								<div className="stcp-row__title">
									{ term.name }
									{ ! term.deletable && (
										<Badge tone="neutral">
											{ t( 'tmDefault' ) }
										</Badge>
									) }
								</div>
								<div className="stcp-muted">
									{ [
										term.count === 1
											? t( 'tmOneProduct' )
											: format(
													'tmProducts',
													term.count
												),
										term.description,
									]
										.filter( Boolean )
										.join( ' · ' ) }
								</div>
							</div>
							<button
								type="button"
								className="stcp-iconbtn"
								aria-label={ t( 'tmEdit' ) + ': ' + term.name }
								title={ t( 'tmEdit' ) }
								onClick={ () => setEditing( { term } ) }
							>
								<Icon name="edit" size={ 20 } />
							</button>
							{ term.deletable && (
								<button
									type="button"
									className="stcp-iconbtn"
									aria-label={
										t( 'tmDelete' ) + ': ' + term.name
									}
									title={ t( 'tmDelete' ) }
									onClick={ () => setDeleting( term ) }
								>
									<Icon name="trash" size={ 20 } />
								</button>
							) }
						</div>
					) ) }
				</div>
			) : (
				<EmptyList
					icon={ brands ? 'award' : 'folder' }
					title={
						brands ? t( 'tmEmptyBrand' ) : t( 'tmEmptyCategory' )
					}
				/>
			) }

			<Pager
				page={ here }
				size={ pageSize.size }
				total={ terms.length }
				onPage={ setPage }
				always
				extra={
					<PageSizeField
						id="stcp-terms-per-page"
						label={
							brands ? t( 'tmPerPageBrand' ) : t( 'tmPerPageCat' )
						}
						state={ pageSize }
					/>
				}
			/>
			{ editing && (
				<FormSheet
					title={ sheetTitle }
					fields={ [
						{ key: 'name', label: t( 'tmName' ), required: true },
						{
							key: 'slug',
							label: t( 'tmSlug' ),
							help: t( 'tmSlugHelp' ),
						},
						{
							key: 'parent',
							label: t( 'tmParent' ),
							type: 'select',
							options: parentOptions(
								terms,
								editing.term ? editing.term.id : 0
							),
						},
						{
							key: 'description',
							label: t( 'tmDescription' ),
							type: 'textarea',
						},
					] }
					initial={
						editing.term
							? {
									name: editing.term.name,
									slug: editing.term.slug,
									parent: String( editing.term.parent ),
									description: editing.term.description,
								}
							: { parent: '0' }
					}
					submitLabel={ t( 'tmSave' ) }
					onSubmit={ save }
					onClose={ () => setEditing( null ) }
				/>
			) }
			{ deleting && (
				<ConfirmSheet
					title={ t( 'tmDeleteTitle' ) }
					text={ deleting.name + '\n' + t( 'tmDeleteText' ) }
					confirmLabel={ t( 'tmDelete' ) }
					onConfirm={ remove }
					onClose={ () => setDeleting( null ) }
				/>
			) }
		</>
	);
}
