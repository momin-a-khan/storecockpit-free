// Orders: list with status chips and search (#/orders), and the order detail screen (#/orders/123).

import { useEffect, useRef, useState } from '@wordpress/element';
import {
	Badge,
	Chips,
	ConfirmSheet,
	ErrorState,
	FormSheet,
	Icon,
	LoadMore,
	SearchBar,
	Sheet,
	Skeleton,
	api,
	t,
	toast,
	useApi,
} from '@storecockpit/app';
import { OrderRow } from './OrderRow';

export function Orders( { params, query } ) {
	return params[ 0 ] ? (
		<OrderDetail id={ params[ 0 ] } />
	) : (
		<OrderList initialStatus={ query.get( 'status' ) || 'all' } />
	);
}

/* ---------------------------------------------------------------- list */

function OrderList( { initialStatus } ) {
	const [ status, setStatus ] = useState( initialStatus );
	const [ search, setSearch ] = useState( '' );
	const [ page, setPage ] = useState( 1 );
	const [ result, setResult ] = useState( {
		orders: [],
		pages: 0,
		statuses: null,
	} );
	const [ loading, setLoading ] = useState( true );
	const [ error, setError ] = useState( '' );
	const statuses = useRef( null );

	useEffect( () => {
		let live = true;
		setLoading( true );
		setError( '' );
		const params = new URLSearchParams( { status, page: String( page ) } );
		if ( search ) {
			params.set( 'search', search );
		}
		api.get( '/orders?' + params.toString() ).then(
			( data ) => {
				if ( ! live ) {
					return;
				}
				statuses.current = statuses.current || data.statuses;
				// Page 1 replaces the list; later pages are added to it ("Load more").
				setResult( ( prev ) => ( {
					orders:
						page === 1
							? data.orders
							: [ ...prev.orders, ...data.orders ],
					pages: data.pages,
				} ) );
				setLoading( false );
			},
			( e ) => {
				if ( live ) {
					setError( e.message );
					setLoading( false );
				}
			}
		);
		return () => {
			live = false;
		};
	}, [ status, search, page ] );

	const chipItems = statuses.current
		? [
				{ value: 'all', label: t( 'statusAll' ) },
				{ value: 'open', label: t( 'statusOpen' ) },
				...Object.keys( statuses.current ).map( ( slug ) => ( {
					value: slug,
					label: statuses.current[ slug ],
				} ) ),
			]
		: null;

	let body;
	if ( error ) {
		body = <p className="stcp-error">{ error }</p>;
	} else if ( loading && page === 1 ) {
		body = <Skeleton />;
	} else if ( ! result.orders.length ) {
		body = <p className="stcp-muted stcp-center">{ t( 'ordersEmpty' ) }</p>;
	} else {
		body = (
			<div className="stcp-card stcp-list">
				{ result.orders.map( ( order ) => (
					<OrderRow key={ order.id } order={ order } />
				) ) }
			</div>
		);
	}

	return (
		<>
			<SearchBar
				placeholder={ t( 'ordersSearch' ) }
				onSearch={ ( value ) => {
					setSearch( value );
					setPage( 1 );
				} }
			/>
			{ chipItems && (
				<Chips
					items={ chipItems }
					active={ status }
					onSelect={ ( value ) => {
						setStatus( value );
						setPage( 1 );
					} }
				/>
			) }
			{ body }
			<div className="stcp-more">
				{ ! error && result.pages > page && (
					<LoadMore
						busy={ loading }
						onClick={ () => setPage( page + 1 ) }
					/>
				) }
			</div>
		</>
	);
}

/* -------------------------------------------------------------- detail */

function Kv( { label, children, className = '' } ) {
	return (
		<div className={ 'stcp-kv ' + className }>
			<span className="stcp-muted">{ label }</span>
			<span>{ children }</span>
		</div>
	);
}

/** Buttons other modules add to the order (block a phone, send to a courier…). */
function ExtraActions( { actions, run } ) {
	const [ open, setOpen ] = useState( null );
	const [ busy, setBusy ] = useState( '' );
	const toneClass = {
		danger: 'stcp-btn--danger-soft',
		primary: 'stcp-btn--primary',
	};

	if ( ! actions.length ) {
		return null;
	}

	const click = async ( action ) => {
		if ( action.fields || action.confirm ) {
			setOpen( action );
			return;
		}
		setBusy( action.path );
		try {
			await run( action );
		} catch {
			// run() already showed why.
		} finally {
			setBusy( '' );
		}
	};

	return (
		<div className="stcp-actionrow stcp-gap">
			{ actions.map( ( action ) => (
				<button
					key={ action.path + action.label }
					type="button"
					className={
						'stcp-btn stcp-btn--small ' +
						( toneClass[ action.tone ] || 'stcp-btn--secondary' )
					}
					disabled={ busy === action.path }
					onClick={ () => click( action ) }
				>
					{ action.label }
				</button>
			) ) }
			{ open && open.fields && (
				<FormSheet
					title={ open.title || open.label }
					fields={ open.fields }
					onSubmit={ ( values ) => run( open, values ) }
					onClose={ () => setOpen( null ) }
				/>
			) }
			{ open && ! open.fields && open.confirm && (
				<ConfirmSheet
					title={ open.confirm.title }
					text={ open.confirm.text }
					confirmLabel={ open.confirm.label }
					tone={ open.tone === 'danger' ? 'danger' : 'primary' }
					onConfirm={ () => run( open ) }
					onClose={ () => setOpen( null ) }
				/>
			) }
		</div>
	);
}

/** A button inside a notice (for example "Block this phone" under a delivery-history warning). It may ask first. */
function NoticeAction( { action, run } ) {
	const [ open, setOpen ] = useState( false );
	const [ busy, setBusy ] = useState( false );

	const go = async () => {
		setBusy( true );
		try {
			await run( action );
		} catch {
			// run() already showed why.
		} finally {
			setBusy( false );
		}
	};

	return (
		<div className="stcp-notice__action">
			<button
				type="button"
				className="stcp-btn stcp-btn--small stcp-btn--danger-soft"
				disabled={ busy }
				onClick={ () => ( action.confirm ? setOpen( true ) : go() ) }
			>
				{ action.label }
			</button>
			{ open && action.confirm && (
				<ConfirmSheet
					title={ action.confirm.title }
					text={ action.confirm.text }
					confirmLabel={ action.confirm.label }
					tone="danger"
					onConfirm={ () => run( action ) }
					onClose={ () => setOpen( false ) }
				/>
			) }
		</div>
	);
}

/** Info blocks other modules add (e.g. the courier booking). */
function ExtraSections( { sections } ) {
	return sections.map( ( section ) => (
		<section key={ section.title } className="stcp-card">
			<div className="stcp-row__title">{ section.title }</div>
			{ section.rows.map( ( row ) => (
				<div key={ row.label } className="stcp-kv">
					<span className="stcp-muted">{ row.label }</span>
					{ row.href && /^https?:\/\//i.test( row.href ) ? (
						<a
							className="stcp-link"
							href={ row.href }
							target="_blank"
							rel="noopener noreferrer"
						>
							{ row.value }
						</a>
					) : (
						<span>{ row.value || '—' }</span>
					) }
				</div>
			) ) }
		</section>
	) );
}

function NoteForm( { orderId, onSaved } ) {
	const [ text, setText ] = useState( '' );
	const [ toCustomer, setToCustomer ] = useState( false );
	const [ busy, setBusy ] = useState( false );

	const save = async () => {
		if ( ! text.trim() ) {
			return;
		}
		setBusy( true );
		try {
			onSaved(
				await api.post( '/orders/' + orderId + '/notes', {
					note: text,
					customer_note: toCustomer,
				} )
			);
			setText( '' );
			setToCustomer( false );
			toast( t( 'saved' ) );
		} catch ( e ) {
			toast( e.message, 'error' );
		} finally {
			setBusy( false );
		}
	};

	return (
		<section className="stcp-card stcp-form">
			<textarea
				className="stcp-input"
				rows="3"
				placeholder={ t( 'orderNotePlaceholder' ) }
				aria-label={ t( 'orderAddNote' ) }
				value={ text }
				onChange={ ( event ) => setText( event.target.value ) }
			/>
			<label className="stcp-check" htmlFor="stcp-note-customer">
				<input
					type="checkbox"
					id="stcp-note-customer"
					checked={ toCustomer }
					onChange={ ( event ) =>
						setToCustomer( event.target.checked )
					}
				/>
				<span>{ t( 'orderNoteForCustomer' ) }</span>
			</label>
			<button
				type="button"
				className="stcp-btn stcp-btn--secondary"
				disabled={ busy }
				onClick={ save }
			>
				{ t( 'orderSaveNote' ) }
			</button>
		</section>
	);
}

function OrderDetail( { id } ) {
	const {
		data: order,
		error,
		loading,
		reload,
		setData,
	} = useApi( '/orders/' + encodeURIComponent( id ) );
	const [ sheet, setSheet ] = useState( '' );

	if ( error ) {
		return <ErrorState message={ error } onRetry={ reload } />;
	}
	if ( loading || ! order ) {
		return <Skeleton />;
	}

	/** Run an action another module added. The reply is the updated order. `input` comes from its form. */
	const run = async ( action, input ) => {
		try {
			setData(
				await api.post(
					action.path,
					input ? { ...action.body, input } : action.body
				)
			);
			toast( t( 'saved' ) );
		} catch ( e ) {
			toast( e.message, 'error' );
			throw e;
		}
	};

	const changeStatus = async ( slug ) => {
		if ( slug === order.status ) {
			setSheet( '' );
			return;
		}
		try {
			setData(
				await api.post( '/orders/' + order.id + '/status', {
					status: slug,
				} )
			);
			setSheet( '' );
			toast( t( 'saved' ) );
		} catch ( e ) {
			toast( e.message, 'error' );
		}
	};

	const tel = order.phone.replace( /[^\d+]/g, '' );

	return (
		<>
			<section className="stcp-card">
				<div className="stcp-between">
					<Badge status={ order.status }>
						{ order.status_label }
					</Badge>
					<span className="stcp-muted">{ order.date }</span>
				</div>
				<div className="stcp-row__title stcp-gap">
					{ order.customer }
				</div>
				{ tel && (
					<a
						className="stcp-btn stcp-btn--secondary stcp-btn--call"
						href={ 'tel:' + tel }
					>
						<Icon name="phone" size={ 18 } />
						{ t( 'orderCall' ) + ' ' + order.phone }
					</a>
				) }
				{ order.email && (
					<div className="stcp-muted stcp-gap">{ order.email }</div>
				) }
				{ ( order.notices || [] ).map( ( notice ) => (
					<div
						key={ notice.text }
						className={ 'stcp-notice stcp-notice--' + notice.tone }
						role="status"
					>
						{ notice.text }
						{ notice.action && (
							<NoticeAction
								action={ notice.action }
								run={ run }
							/>
						) }
					</div>
				) ) }
				<ExtraActions actions={ order.actions || [] } run={ run } />
			</section>

			{ order.is_cod && (
				<div className="stcp-cod">
					<span>{ t( 'orderCod' ) }</span>
					<strong>{ order.cod_amount }</strong>
				</div>
			) }

			<ExtraSections sections={ order.sections || [] } />

			<h2 className="stcp-section-title">{ t( 'orderBilling' ) }</h2>
			<section className="stcp-card">
				<p className="stcp-pre">{ order.billing || '—' }</p>
				{ order.shipping && order.shipping !== order.billing && (
					<>
						<div className="stcp-muted stcp-gap">
							{ t( 'orderShipTo' ) }
						</div>
						<p className="stcp-pre">{ order.shipping }</p>
					</>
				) }
			</section>

			<h2 className="stcp-section-title">{ t( 'orderItems' ) }</h2>
			<section className="stcp-card stcp-list">
				{ order.line_items.map( ( item, i ) => (
					<div key={ i } className="stcp-row">
						<div className="stcp-row__main">
							<div className="stcp-row__title">{ item.name }</div>
							<div className="stcp-muted">
								{ ( item.sku ? item.sku + ' · ' : '' ) +
									t( 'qty' ) +
									' ' +
									item.qty }
							</div>
						</div>
						<strong>{ item.total }</strong>
					</div>
				) ) }
				<div className="stcp-totals">
					<Kv label={ t( 'orderSubtotal' ) }>{ order.subtotal }</Kv>
					<Kv label={ t( 'orderShipping' ) }>
						{ order.shipping_total }
					</Kv>
					{ order.discount && (
						<Kv label={ t( 'orderDiscount' ) }>
							{ '−' + order.discount }
						</Kv>
					) }
					<Kv label={ t( 'orderPayment' ) }>{ order.payment }</Kv>
					<div className="stcp-kv stcp-kv--total">
						<span>{ t( 'orderTotal' ) }</span>
						<strong>{ order.total }</strong>
					</div>
				</div>
			</section>

			{ order.customer_note && (
				<>
					<h2 className="stcp-section-title">
						{ t( 'orderCustomerNote' ) }
					</h2>
					<section className="stcp-card">
						<p className="stcp-pre">{ order.customer_note }</p>
					</section>
				</>
			) }

			<h2 className="stcp-section-title">{ t( 'orderNotes' ) }</h2>
			<NoteForm orderId={ order.id } onSaved={ setData } />
			<section className="stcp-card stcp-list">
				{ order.notes.map( ( note ) => (
					<div key={ note.id } className="stcp-row">
						<div className="stcp-row__main">
							<div className="stcp-pre">{ note.note }</div>
							<div className="stcp-muted">
								{ note.by +
									' · ' +
									note.date +
									( note.customer_note
										? ' · ' + t( 'orderNoteForCustomer' )
										: '' ) }
							</div>
						</div>
					</div>
				) ) }
			</section>

			<div className="stcp-actionbar">
				<button
					type="button"
					className="stcp-btn stcp-btn--primary"
					onClick={ () => setSheet( 'status' ) }
				>
					{ t( 'orderChangeStatus' ) }
				</button>
				{ ( order.print_options || [] ).length > 0 && (
					<button
						type="button"
						className="stcp-btn stcp-btn--secondary"
						onClick={ () => setSheet( 'print' ) }
					>
						<Icon name="printer" size={ 18 } />
						{ t( 'orderPrint' ) }
					</button>
				) }
			</div>

			{ sheet === 'status' && (
				<Sheet
					title={ t( 'orderChangeStatus' ) }
					onClose={ () => setSheet( '' ) }
				>
					<div className="stcp-choices">
						{ order.statuses.map( ( s ) => {
							const active = s.slug === order.status;
							return (
								<button
									key={ s.slug }
									type="button"
									className={
										'stcp-choice' +
										( active ? ' is-active' : '' )
									}
									aria-pressed={ active }
									onClick={ () => changeStatus( s.slug ) }
								>
									{ s.label }
									{ active && (
										<Icon name="check" size={ 18 } />
									) }
								</button>
							);
						} ) }
					</div>
				</Sheet>
			) }
			{ sheet === 'print' && (
				<Sheet
					title={ t( 'orderPrint' ) }
					onClose={ () => setSheet( '' ) }
				>
					<div className="stcp-choices">
						{ order.print_options.map( ( option ) => (
							<a
								key={ option.type }
								className="stcp-choice"
								href={ option.url }
								target="_blank"
								rel="noopener noreferrer"
							>
								<Icon name="printer" size={ 18 } />
								{ option.label }
							</a>
						) ) }
					</div>
				</Sheet>
			) }
		</>
	);
}
