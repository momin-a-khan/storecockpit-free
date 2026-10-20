// Blocklist: add and remove blocked phones / IPs / emails, and the order-limit settings.

import { useState } from '@wordpress/element';
import {
	Badge,
	Chips,
	ConfirmSheet,
	EmptyState,
	ErrorState,
	Icon,
	LoadMore,
	SearchBar,
	Skeleton,
	TextField,
	Toggle,
	api,
	t,
	toast,
	usePagedList,
	useSettings,
	Select,
} from '@storecockpit/app';

const TYPES = [ 'phone', 'ip', 'email' ];
const typeLabel = ( type ) =>
	( {
		phone: t( 'blTypePhone' ),
		ip: t( 'blTypeIp' ),
		email: t( 'blTypeEmail' ),
	} )[ type ] || type;

function AddForm( { onAdded } ) {
	const [ type, setType ] = useState( 'phone' );
	const [ value, setValue ] = useState( '' );
	const [ reason, setReason ] = useState( '' );
	const [ busy, setBusy ] = useState( false );

	const add = async () => {
		if ( ! value.trim() ) {
			document.getElementById( 'stcp-bl-value' ).focus();
			return;
		}
		setBusy( true );
		try {
			await api.post( '/blocklist', {
				type,
				value: value.trim(),
				reason: reason.trim(),
			} );
			setValue( '' );
			setReason( '' );
			toast( t( 'blAdded' ) );
			onAdded();
		} catch ( error ) {
			toast( error.message, 'error' );
		} finally {
			setBusy( false );
		}
	};

	return (
		<section className="stcp-card stcp-form">
			<h2 className="stcp-row__title">{ t( 'blAddTitle' ) }</h2>
			<div className="stcp-blockform">
				<div className="stcp-field">
					<label className="stcp-label" htmlFor="stcp-bl-type">
						{ t( 'blType' ) }
					</label>
					<Select
						block
						id="stcp-bl-type"
						value={ type }
						options={ TYPES.map( ( item ) => ( {
							value: item,
							label: typeLabel( item ),
						} ) ) }
						onChange={ setType }
					/>
				</div>
				<div className="stcp-field">
					<label className="stcp-label" htmlFor="stcp-bl-value">
						{ t( 'blValue' ) }
					</label>
					<input
						className="stcp-input"
						id="stcp-bl-value"
						type="text"
						autoComplete="off"
						// Not a login or card field: password managers keep their icons out of it.
						data-lpignore="true"
						data-1p-ignore="true"
						data-bwignore="true"
						value={ value }
						onChange={ ( event ) => setValue( event.target.value ) }
						onKeyDown={ ( event ) =>
							event.key === 'Enter' && add()
						}
					/>
				</div>
				<div className="stcp-field">
					<label className="stcp-label" htmlFor="stcp-bl-reason">
						{ t( 'blReason' ) }
					</label>
					<input
						className="stcp-input"
						id="stcp-bl-reason"
						type="text"
						maxLength={ 255 }
						autoComplete="off"
						data-lpignore="true"
						data-1p-ignore="true"
						data-bwignore="true"
						value={ reason }
						onChange={ ( event ) =>
							setReason( event.target.value )
						}
						onKeyDown={ ( event ) =>
							event.key === 'Enter' && add()
						}
					/>
				</div>
				<button
					type="button"
					className="stcp-btn stcp-btn--primary stcp-blockform__go"
					disabled={ busy }
					onClick={ add }
				>
					{ t( 'blAdd' ) }
				</button>
			</div>
		</section>
	);
}

function EntryRow( { entry, onRemoved } ) {
	const [ confirming, setConfirming ] = useState( false );

	const remove = async () => {
		try {
			await api.delete( '/blocklist/' + entry.id );
			toast( t( 'blRemoved' ) );
			onRemoved( entry.id );
		} catch ( error ) {
			toast( error.message, 'error' );
			throw error;
		}
	};

	return (
		<div className="stcp-row">
			<div className="stcp-row__main">
				<div className="stcp-row__title">{ entry.value }</div>
				<div className="stcp-muted">
					{ [ entry.reason, entry.created_at ]
						.filter( Boolean )
						.join( ' · ' ) }
				</div>
			</div>
			<Badge tone="neutral">{ typeLabel( entry.type ) }</Badge>
			<button
				type="button"
				className="stcp-iconbtn"
				aria-label={ t( 'blRemove' ) + ': ' + entry.value }
				onClick={ () => setConfirming( true ) }
			>
				<Icon name="trash" size={ 20 } />
			</button>
			{ confirming && (
				<ConfirmSheet
					title={ t( 'blRemoveTitle' ) }
					text={ t( 'blRemoveText' ) }
					confirmLabel={ t( 'blRemove' ) }
					cancelLabel={ t( 'blCancel' ) }
					onConfirm={ remove }
					onClose={ () => setConfirming( false ) }
				/>
			) }
		</div>
	);
}

function LimitSettings() {
	const form = useSettings( 'fake-order' );

	if ( form.error ) {
		return <ErrorState message={ form.error } onRetry={ form.reload } />;
	}
	if ( form.loading ) {
		return <Skeleton rows={ 2 } />;
	}

	const { values, set } = form;

	return (
		<section className="stcp-card stcp-form">
			<div className="stcp-between">
				<span className="stcp-label">{ t( 'blLimitOn' ) }</span>
				<Toggle
					checked={ !! values.limit_enabled }
					label={ t( 'blLimitOn' ) }
					onToggle={ ( next ) => set( 'limit_enabled', next ) }
				/>
			</div>
			<p className="stcp-help">{ t( 'blLimitHelp' ) }</p>
			<div className="stcp-fieldgrid">
				<TextField
					id="stcp-bl-limit_max_orders"
					label={ t( 'blLimitMax' ) }
					inputMode="numeric"
					value={ String( values.limit_max_orders ) }
					onChange={ ( value ) => set( 'limit_max_orders', value ) }
				/>
				<TextField
					id="stcp-bl-limit_window_hours"
					label={ t( 'blLimitHours' ) }
					inputMode="numeric"
					value={ String( values.limit_window_hours ) }
					onChange={ ( value ) => set( 'limit_window_hours', value ) }
				/>
			</div>
			<div className="stcp-fieldgrid">
				<TextField
					id="stcp-bl-blocked_message"
					label={ t( 'blMsgBlocked' ) }
					value={ values.blocked_message }
					onChange={ ( value ) => set( 'blocked_message', value ) }
				/>
				<TextField
					id="stcp-bl-limit_message"
					label={ t( 'blMsgLimit' ) }
					value={ values.limit_message }
					onChange={ ( value ) => set( 'limit_message', value ) }
				/>
			</div>
			<p className="stcp-help">{ t( 'blCustomerSees' ) }</p>
			<div className="stcp-between">
				<span className="stcp-label">{ t( 'blTrustProxy' ) }</span>
				<Toggle
					checked={ !! values.trust_proxy_headers }
					label={ t( 'blTrustProxy' ) }
					onToggle={ ( next ) => set( 'trust_proxy_headers', next ) }
				/>
			</div>
			<p className="stcp-help">{ t( 'blTrustProxyHelp' ) }</p>
			<div className="stcp-actionrow stcp-actionrow--end">
				<button
					type="button"
					className="stcp-btn stcp-btn--primary"
					disabled={ form.saving }
					onClick={ () => form.save().catch( () => {} ) }
				>
					{ t( 'blSaveSettings' ) }
				</button>
			</div>
		</section>
	);
}

export function Blocklist() {
	const [ type, setType ] = useState( 'all' );
	const [ search, setSearch ] = useState( '' );
	const [ removed, setRemoved ] = useState( [] );
	const list = usePagedList(
		'/blocklist',
		search ? { type, search } : { type },
		( data ) => data.items
	);
	const items = list.items.filter(
		( entry ) => ! removed.includes( entry.id )
	);

	let body;
	if ( list.error ) {
		body = <p className="stcp-error">{ list.error }</p>;
	} else if ( list.loading && list.page === 1 ) {
		body = <Skeleton rows={ 2 } />;
	} else if ( ! items.length ) {
		body = <EmptyState icon="shield" text={ t( 'blEmpty' ) } />;
	} else {
		body = (
			<div className="stcp-card stcp-list">
				{ items.map( ( entry ) => (
					<EntryRow
						key={ entry.id }
						entry={ entry }
						onRemoved={ ( id ) =>
							setRemoved( ( ids ) => [ ...ids, id ] )
						}
					/>
				) ) }
			</div>
		);
	}

	return (
		<>
			<AddForm onAdded={ list.reload } />
			<div className="stcp-gap" />
			<SearchBar placeholder={ t( 'blSearch' ) } onSearch={ setSearch } />
			<Chips
				items={ [
					{ value: 'all', label: t( 'blTypeAll' ) },
					...TYPES.map( ( item ) => ( {
						value: item,
						label: typeLabel( item ),
					} ) ),
				] }
				active={ type }
				onSelect={ setType }
			/>
			{ body }
			<div className="stcp-more">
				{ ! list.error && list.pages > list.page && (
					<LoadMore busy={ list.loading } onClick={ list.loadMore } />
				) }
			</div>
			<h2 className="stcp-section-title">{ t( 'blLimitTitle' ) }</h2>
			<LimitSettings />
		</>
	);
}
