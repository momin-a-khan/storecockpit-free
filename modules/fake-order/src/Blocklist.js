// Blocklist: add and remove blocked phones / IPs / emails, and the order-limit settings.

import { useState } from '@wordpress/element';
import {
	Badge,
	Block,
	Channel,
	Chips,
	ConfirmSheet,
	EmptyList,
	ErrorState,
	Icon,
	LoadMore,
	Panel,
	SearchBar,
	Select,
	Skeleton,
	TextField,
	Toggle,
	api,
	t,
	toast,
	usePagedList,
	useSettings,
} from '@storecockpit/app';
import { LoadedCount } from '../../products/src/PageSize';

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
		<Panel icon="plus" title={ t( 'blAddTitle' ) }>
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
		</Panel>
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

/** The order limit and the messages: three cards that share one copy of the settings. */
function LimitSettings() {
	const form = useSettings( 'fake-order' );

	if ( form.error ) {
		return <ErrorState message={ form.error } onRetry={ form.reload } />;
	}
	if ( form.loading ) {
		return <Skeleton rows={ 2 } />;
	}

	const { values, set } = form;
	// A switch saves at once; the typed fields are saved with the Save button.
	const flip = ( key ) => async ( next ) => {
		set( key, next );
		await form.save( { ...values, [ key ]: next } );
	};
	const save = () => form.save().catch( () => {} );

	return (
		<>
			<Channel
				icon="gauge"
				title={ t( 'blLimitTitle' ) }
				help={ t( 'blLimitOn' ) }
				enabled={ !! values.limit_enabled }
				onToggle={ flip( 'limit_enabled' ) }
			>
				<Block>
					<div className="stcp-fieldgrid">
						<TextField
							id="stcp-bl-limit_max_orders"
							label={ t( 'blLimitMax' ) }
							inputMode="numeric"
							value={ String( values.limit_max_orders ) }
							onChange={ ( value ) =>
								set( 'limit_max_orders', value )
							}
						/>
						<TextField
							id="stcp-bl-limit_window_hours"
							label={ t( 'blLimitHours' ) }
							inputMode="numeric"
							value={ String( values.limit_window_hours ) }
							onChange={ ( value ) =>
								set( 'limit_window_hours', value )
							}
						/>
					</div>
					<p className="stcp-channel__note">{ t( 'blLimitHelp' ) }</p>
					<TextField
						id="stcp-bl-limit_message"
						label={ t( 'blMsgLimit' ) }
						value={ values.limit_message }
						onChange={ ( value ) => set( 'limit_message', value ) }
					/>
					<div className="stcp-actionrow stcp-actionrow--end">
						<button
							type="button"
							className="stcp-btn stcp-btn--primary"
							disabled={ form.saving }
							onClick={ save }
						>
							{ t( 'blSaveSettings' ) }
						</button>
					</div>
				</Block>
			</Channel>

			<Channel
				icon="shield"
				title={ t( 'blRepeatTitle' ) }
				help={ t( 'blRepeatOn' ) }
				enabled={ !! values.repeat_enabled }
				onToggle={ flip( 'repeat_enabled' ) }
			>
				<Block>
					<div className="stcp-fieldgrid">
						<TextField
							id="stcp-bl-repeat_max"
							label={ t( 'blRepeatMax' ) }
							inputMode="numeric"
							value={ String( values.repeat_max ) }
							onChange={ ( value ) => set( 'repeat_max', value ) }
						/>
						<TextField
							id="stcp-bl-repeat_days"
							label={ t( 'blRepeatDays' ) }
							inputMode="numeric"
							value={ String( values.repeat_days ) }
							onChange={ ( value ) =>
								set( 'repeat_days', value )
							}
						/>
					</div>
					<p className="stcp-channel__note">
						{ t( 'blRepeatHelp' ) }
					</p>
					<TextField
						id="stcp-bl-repeat_message"
						label={ t( 'blMsgRepeat' ) }
						value={ values.repeat_message }
						onChange={ ( value ) => set( 'repeat_message', value ) }
					/>
					<div className="stcp-actionrow stcp-actionrow--end">
						<button
							type="button"
							className="stcp-btn stcp-btn--primary"
							disabled={ form.saving }
							onClick={ save }
						>
							{ t( 'blSaveSettings' ) }
						</button>
					</div>
				</Block>
			</Channel>

			<Panel icon="globe" title={ t( 'blMessagesTitle' ) }>
				<TextField
					id="stcp-bl-blocked_message"
					label={ t( 'blMsgBlocked' ) }
					value={ values.blocked_message }
					onChange={ ( value ) => set( 'blocked_message', value ) }
				/>
				<p className="stcp-box__note">{ t( 'blCustomerSees' ) }</p>
				<div className="stcp-box__sub">
					<div className="stcp-between">
						<span className="stcp-label">
							{ t( 'blTrustProxy' ) }
						</span>
						<Toggle
							checked={ !! values.trust_proxy_headers }
							label={ t( 'blTrustProxy' ) }
							onToggle={ flip( 'trust_proxy_headers' ) }
						/>
					</div>
				</div>
				<p className="stcp-box__note">{ t( 'blTrustProxyHelp' ) }</p>
				<div className="stcp-actionrow stcp-actionrow--end">
					<button
						type="button"
						className="stcp-btn stcp-btn--primary"
						disabled={ form.saving }
						onClick={ save }
					>
						{ t( 'blSaveSettings' ) }
					</button>
				</div>
			</Panel>
		</>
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
		body = <EmptyList icon="shield" title={ t( 'blEmpty' ) } />;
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
		<div className="stcp-channels">
			<div className="stcp-channels__stack">
				<AddForm onAdded={ list.reload } />
				<Panel icon="shield" title={ t( 'blListTitle' ) }>
					<SearchBar
						placeholder={ t( 'blSearch' ) }
						onSearch={ setSearch }
					/>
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
					{ ! list.error && list.data && (
						<LoadedCount
							shown={ items.length }
							total={ Math.max(
								0,
								list.data.total - removed.length
							) }
						/>
					) }
					{ body }
					<div className="stcp-more">
						{ ! list.error && list.pages > list.page && (
							<LoadMore
								busy={ list.loading }
								onClick={ list.loadMore }
							/>
						) }
					</div>
				</Panel>
			</div>
			<div className="stcp-channels__stack">
				<LimitSettings />
			</div>
		</div>
	);
}
