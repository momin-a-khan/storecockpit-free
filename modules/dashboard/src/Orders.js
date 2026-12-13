// Orders: list with status chips and search (#/orders), and the order detail screen (#/orders/123).

import { useEffect, useRef, useState } from '@wordpress/element';
import {
	ParcelStats,
	Badge,
	Chips,
	ConfirmSheet,
	Dropdown,
	EmptyList,
	ErrorState,
	Extension,
	FormSheet,
	Icon,
	LoadMore,
	SearchBar,
	Select,
	Sheet,
	Skeleton,
	api,
	format,
	t,
	navigate,
	toast,
	useApi,
	useApp,
} from '@storecockpit/app';
import {
	LoadedCount,
	PageSizeField,
	usePageSize,
} from '../../products/src/PageSize';
import { OrderTable } from './OrderTable';

// The list's filter, kept while an order is open: the back arrow (and the browser's back) returns to the same list,
// for example Trash, not to "All". Forgotten as soon as the person goes anywhere that is not an order.
let rememberedStatus = null;

const CHIP_TONES = {
	pending: 'warning',
	'on-hold': 'warning',
	processing: 'info',
	completed: 'success',
	cancelled: 'danger',
	failed: 'danger',
	refunded: 'neutral',
};

export function Orders( { params, query } ) {
	return params[ 0 ] ? (
		<OrderDetail id={ params[ 0 ] } />
	) : (
		<OrderList
			initialStatus={ query.get( 'status' ) || rememberedStatus || 'all' }
		/>
	);
}

/* ---------------------------------------------------------------- list */

/** Change the status of the ticked orders (the bulk edit module's own route). */
function BulkStatusBar( { statuses, selected, onDone } ) {
	const [ status, setStatus ] = useState( 'completed' );
	const [ busy, setBusy ] = useState( false );
	const [ trashing, setTrashing ] = useState( false );

	const apply = async () => {
		setBusy( true );
		try {
			const reply = await api.post( '/bulk/orders/status', {
				ids: selected,
				status,
			} );
			toast(
				format( 'ordersBulkDone', reply.updated, reply.skipped.length )
			);
			onDone();
		} catch ( e ) {
			toast( e.message, 'error' );
		}
		setBusy( false );
	};

	return (
		<div className="stcp-actionbar stcp-actionbar--wrap stcp-actionbar--bulk">
			<div className="stcp-muted stcp-bar-count">
				{ format( 'ordersSelected', selected.length ) }
			</div>
			<Select
				label={ t( 'otAction' ) }
				value={ status }
				options={ Object.keys( statuses || {} ).map( ( slug ) => ( {
					value: slug,
					label: statuses[ slug ],
				} ) ) }
				onChange={ setStatus }
			/>
			<button
				type="button"
				className="stcp-btn stcp-btn--primary"
				disabled={ selected.length === 0 || busy }
				onClick={ apply }
			>
				{ t( 'ordersBulkApply' ) }
			</button>
			<Extension name="receipts-pro/bulk-print" ids={ selected } />
			<button
				type="button"
				className="stcp-btn stcp-btn--danger-soft"
				disabled={ selected.length === 0 || busy }
				onClick={ () => setTrashing( true ) }
			>
				<Icon name="trash" size={ 18 } />
				{ t( 'ordersTrashSel' ) }
			</button>
			{ trashing && (
				<ConfirmSheet
					title={ t( 'ordersTrashTitle' ) }
					text={ format( 'ordersTrashText', selected.length ) }
					confirmLabel={ t( 'ordersTrashSel' ) }
					onConfirm={ async () => {
						try {
							const reply = await api.post(
								'/bulk/orders/trash',
								{
									ids: selected,
								}
							);
							toast(
								format(
									'ordersTrashed',
									reply.updated,
									reply.skipped.length
								)
							);
							onDone();
						} catch ( e ) {
							toast( e.message, 'error' );
							throw e;
						}
					} }
					onClose={ () => setTrashing( false ) }
				/>
			) }
		</div>
	);
}

function OrderList( { initialStatus } ) {
	const [ status, setStatus ] = useState( initialStatus );
	const [ search, setSearch ] = useState( '' );
	const [ selected, setSelected ] = useState( [] ); // Ticked orders (Trash view, or with Bulk Edit on).
	const [ sheet, setSheet ] = useState( null );
	const [ round, setRound ] = useState( 0 );
	const [ range, setRange ] = useState( {
		key: '',
		from: '',
		to: '',
		city: '',
		payment: '',
	} ); // The date range, city and payment method (order filters module).
	const pageSize = usePageSize( 'stcp_orders_per_page', 20 );

	useEffect( () => {
		rememberedStatus = status;
	}, [ status ] );
	useEffect(
		() => () => {
			if ( ! /^#\/orders\/\d+/.test( window.location.hash ) ) {
				rememberedStatus = null;
			}
		},
		[]
	);
	const [ page, setPage ] = useState( 1 );
	const [ result, setResult ] = useState( {
		orders: [],
		pages: 0,
		total: null,
		trash: null,
	} );
	const [ loading, setLoading ] = useState( true );
	const [ error, setError ] = useState( '' );
	const statuses = useRef( null );
	const { modules } = useApp();
	const bulk = modules.some( ( m ) => m.id === 'bulk-edit' && m.enabled );

	useEffect( () => {
		let live = true;
		setLoading( true );
		setError( '' );
		const params = new URLSearchParams( {
			status,
			page: String( page ),
			per_page: String( pageSize.size ),
		} );
		if ( search ) {
			params.set( 'search', search );
		}
		if ( range.key ) {
			params.set( 'range', range.key );
			if ( range.key === 'custom' ) {
				params.set( 'from', range.from );
				params.set( 'to', range.to );
			}
		}
		if ( range.city ) {
			params.set( 'city', range.city );
		}
		if ( range.payment ) {
			params.set( 'payment', range.payment );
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
					total: data.total,
					trash: data.trash,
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
	}, [ status, search, page, round, pageSize.size, range ] );

	// A new page size starts again from the first page.
	useEffect( () => setPage( 1 ), [ pageSize.size ] );

	const inTrash = status === 'trash';
	/** Restore or delete for good the ticked orders (only the ones in the trash are touched). */
	const fromTrash = ( kind ) =>
		setSheet( {
			kind,
			run: async () => {
				try {
					const reply = await api.post( '/orders/' + kind, {
						ids: selected,
					} );
					toast(
						format(
							kind === 'restore'
								? 'ordersRestored'
								: 'ordersPurged',
							reply.updated,
							reply.skipped.length
						)
					);
					setSelected( [] );
					setPage( 1 );
					setRound( ( n ) => n + 1 );
					if ( reply.skipped.length ) {
						setTimeout(
							() =>
								setSheet( {
									kind: 'skipped',
									items: reply.skipped,
								} ),
							0
						);
					}
				} catch ( e ) {
					toast( e.message, 'error' );
					throw e;
				}
			},
		} );

	const chipItems = statuses.current
		? [
				{ value: 'all', label: t( 'statusAll' ) },
				{ value: 'open', label: t( 'statusOpen' ), tone: 'info' },
				...Object.keys( statuses.current ).map( ( slug ) => ( {
					value: slug,
					label: statuses.current[ slug ],
					tone: CHIP_TONES[ slug ],
				} ) ),
				// Only for people who may restore orders, and only when something is in the trash (or is being looked at).
				...( result.trash !== null &&
				( result.trash > 0 || status === 'trash' )
					? [
							{
								value: 'trash',
								label:
									t( 'statusTrash' ) +
									( result.trash > 0
										? ' (' + result.trash + ')'
										: '' ),
							},
						]
					: [] ),
			]
		: null;

	let body;
	if ( error ) {
		body = <p className="stcp-error">{ error }</p>;
	} else if ( loading && page === 1 ) {
		body = <Skeleton />;
	} else if ( ! result.orders.length ) {
		body = <EmptyList icon="cart" title={ t( 'ordersEmpty' ) } />;
	} else {
		body = (
			<OrderTable
				orders={ result.orders }
				statuses={ statuses.current }
				selectable={ inTrash || bulk }
				selected={ selected }
				onSelect={ setSelected }
				inTrash={ inTrash }
				onReload={ () => {
					setPage( 1 );
					setRound( ( n ) => n + 1 );
				} }
				onPatch={ ( id, patch ) =>
					setResult( ( prev ) => ( {
						...prev,
						orders: prev.orders.map( ( o ) =>
							o.id === id ? { ...o, ...patch } : o
						),
					} ) )
				}
			/>
		);
	}

	return (
		<>
			<div className="stcp-listbar">
				<SearchBar
					placeholder={ t( 'ordersSearch' ) }
					onSearch={ ( value ) => {
						setSearch( value );
						setSelected( [] );
						setPage( 1 );
					} }
				/>
				<PageSizeField
					id="stcp-orders-per-page"
					label={ t( 'pgShowing' ) }
					state={ pageSize }
				/>
			</div>
			{ chipItems && (
				<Chips
					items={ chipItems }
					active={ status }
					onSelect={ ( value ) => {
						setStatus( value );
						setSelected( [] );
						setPage( 1 );
					} }
				/>
			) }
			<Extension
				name="order-filters/bar"
				status={ status }
				range={ range }
				onApply={ ( nextStatus, nextRange ) => {
					setStatus( nextStatus );
					setRange( nextRange );
					setSelected( [] );
					setPage( 1 );
				} }
			/>
			{ ! error && (
				<LoadedCount
					shown={ result.orders.length }
					total={ result.total }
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
			{ inTrash && result.orders.length > 0 && selected.length > 0 && (
				<div className="stcp-actionbar stcp-actionbar--wrap">
					<div className="stcp-muted stcp-bar-count">
						{ format( 'ordersSelected', selected.length ) }
					</div>
					<button
						type="button"
						className="stcp-btn stcp-btn--primary"
						disabled={ selected.length === 0 }
						onClick={ () => fromTrash( 'restore' ) }
					>
						{ t( 'orderRestore' ) }
					</button>
					<button
						type="button"
						className="stcp-btn stcp-btn--danger-soft"
						disabled={ selected.length === 0 }
						onClick={ () => fromTrash( 'purge' ) }
					>
						<Icon name="trash" size={ 18 } />
						{ t( 'orderPurge' ) }
					</button>
				</div>
			) }
			{ ! inTrash &&
				bulk &&
				result.orders.length > 0 &&
				selected.length > 0 && (
					<BulkStatusBar
						statuses={ statuses.current }
						selected={ selected }
						onDone={ () => {
							setSelected( [] );
							setPage( 1 );
							setRound( ( n ) => n + 1 );
						} }
					/>
				) }
			{ sheet && sheet.kind === 'restore' && (
				<ConfirmSheet
					title={ t( 'ordersRestoreTitle' ) }
					text={ format( 'ordersRestoreText', selected.length ) }
					confirmLabel={ t( 'orderRestore' ) }
					tone="primary"
					onConfirm={ sheet.run }
					onClose={ () => setSheet( null ) }
				/>
			) }
			{ sheet && sheet.kind === 'purge' && (
				<ConfirmSheet
					title={ t( 'ordersPurgeTitle' ) }
					text={
						selected.length === 1
							? t( 'ordersPurgeTextOne' )
							: format( 'ordersPurgeText', selected.length )
					}
					confirmLabel={ t( 'orderPurge' ) }
					onConfirm={ sheet.run }
					onClose={ () => setSheet( null ) }
				/>
			) }
			{ sheet && sheet.kind === 'skipped' && (
				<Sheet
					title={ t( 'ordersSkipped' ) }
					onClose={ () => setSheet( null ) }
				>
					{ sheet.items.map( ( item ) => (
						<div key={ item.id } className="stcp-kv">
							<span>{ item.name || '#' + item.id }</span>
							<span className="stcp-muted">{ item.reason }</span>
						</div>
					) ) }
				</Sheet>
			) }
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

/** A button that opens a short list of actions (a popover on desktop, a bottom sheet on phones). */
function ActionMenu( { label, icon, items, click, toneClass } ) {
	const anchor = useRef( null );
	const [ shown, setShown ] = useState( false );

	return (
		<>
			<button
				ref={ anchor }
				type="button"
				className="stcp-btn stcp-btn--small stcp-btn--secondary"
				aria-haspopup="dialog"
				aria-expanded={ shown }
				onClick={ () => setShown( ! shown ) }
			>
				<Icon name={ icon } size={ 16 } /> { label }
			</button>
			{ shown && (
				<Dropdown
					anchor={ anchor }
					title={ label }
					onClose={ () => setShown( false ) }
				>
					<div className="stcp-menulist">
						{ items.map( ( action ) => (
							<button
								key={ action.path + action.label }
								type="button"
								className={
									'stcp-btn ' +
									( toneClass[ action.tone ] ||
										'stcp-btn--secondary' )
								}
								onClick={ () => {
									setShown( false );
									click( action );
								} }
							>
								{ action.label }
							</button>
						) ) }
					</div>
				</Dropdown>
			) }
		</>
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

	// Few buttons in front; the customer tags share one menu, the rare or risky ones sit under "More".
	const tags = actions.filter( ( a ) =>
		String( a.id || '' ).startsWith( 'customer_tag_' )
	);
	const more = actions.filter( ( a ) =>
		/^(block_|courier_score)/.test( String( a.id || '' ) )
	);
	const front = actions
		.filter( ( a ) => ! tags.includes( a ) && ! more.includes( a ) )
		.sort(
			( a, b ) => ( b.tone === 'primary' ) - ( a.tone === 'primary' )
		);

	const button = ( action ) => (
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
	);

	return (
		<div className="stcp-actionrow stcp-actionrow--order stcp-gap">
			{ front.map( button ) }
			{ tags.length > 0 && (
				<ActionMenu
					label={ t( 'ordersTagMenu' ) }
					icon="tag"
					items={ tags }
					click={ click }
					toneClass={ toneClass }
				/>
			) }
			{ more.length > 0 && (
				<ActionMenu
					label={ t( 'ordersMoreMenu' ) }
					icon="more"
					items={ more }
					click={ click }
					toneClass={ toneClass }
				/>
			) }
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
			<div className="stcp-row__title stcp-title-caps">
				{ section.title }
			</div>
			{ section.stats && <ParcelStats stats={ section.stats } /> }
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
	const trashed = order.status === 'trash';

	const restore = async () => {
		try {
			setData( await api.post( '/orders/' + order.id + '/restore', {} ) );
			toast( t( 'orderRestored' ) );
		} catch ( e ) {
			toast( e.message, 'error' );
		}
	};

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
				{ trashed ? (
					<div
						className="stcp-notice stcp-notice--neutral"
						role="status"
					>
						{ t( 'orderInTrash' ) }
					</div>
				) : (
					<ExtraActions actions={ order.actions || [] } run={ run } />
				) }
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
				{ order.can_restore && (
					<button
						type="button"
						className="stcp-btn stcp-btn--primary"
						onClick={ restore }
					>
						{ t( 'orderRestore' ) }
					</button>
				) }
				{ ! trashed && (
					<button
						type="button"
						className="stcp-btn stcp-btn--primary"
						onClick={ () => setSheet( 'status' ) }
					>
						{ t( 'orderChangeStatus' ) }
					</button>
				) }
				{ order.can_purge && (
					<button
						type="button"
						className="stcp-btn stcp-btn--secondary"
						onClick={ () => setSheet( 'purge' ) }
					>
						<Icon name="trash" size={ 18 } />
						{ t( 'orderPurge' ) }
					</button>
				) }
				{ order.can_delete && (
					<button
						type="button"
						className="stcp-btn stcp-btn--secondary"
						onClick={ () => setSheet( 'trash' ) }
					>
						<Icon name="trash" size={ 18 } />
						{ t( 'orderTrash' ) }
					</button>
				) }
				{ ! trashed && ( order.print_options || [] ).length > 0 && (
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

			{ sheet === 'purge' && (
				<ConfirmSheet
					title={ format( 'orderPurgeTitle', order.number ) }
					text={ t( 'orderPurgeText' ) }
					confirmLabel={ t( 'orderPurge' ) }
					onClose={ () => setSheet( '' ) }
					onConfirm={ async () => {
						try {
							await api.delete(
								'/orders/' + order.id + '?force=1'
							);
						} catch ( e ) {
							toast( e.message, 'error' );
							throw e;
						}
						toast( t( 'orderPurged' ) );
						navigate( '/orders' );
					} }
				/>
			) }

			{ sheet === 'trash' && (
				<ConfirmSheet
					title={ t( 'orderTrashTitle' ) }
					text={ t( 'orderTrashText' ) }
					confirmLabel={ t( 'orderTrash' ) }
					onClose={ () => setSheet( '' ) }
					onConfirm={ async () => {
						try {
							await api.delete( '/orders/' + order.id );
						} catch ( e ) {
							toast( e.message, 'error' );
							throw e;
						}
						toast( t( 'orderTrashed' ) );
						navigate( '/orders' );
					} }
				/>
			) }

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
