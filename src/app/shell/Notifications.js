// Notification bell: count of new items, the list (popover on desktop, sheet on phones), polled every minute.

import { useCallback, useEffect, useRef, useState } from '@wordpress/element';
import { api } from '../api';
import { format, t } from '../i18n';
import { useApp } from '../context';
import { Dropdown, Icon, toast } from '../components';

const POLL_MS = 60000;
const ICONS = { order: 'cart', stock: 'box' };

/** One notification. Opening it reads it, and a read notification leaves the list. */
function Item( { entry, onRead } ) {
	const className = 'stcp-notif is-unread';
	const href =
		typeof entry.href === 'string' && entry.href.startsWith( '#/' )
			? entry.href
			: '';
	const inner = (
		<>
			<span
				className={ 'stcp-notif__icon stcp-notif__icon--' + entry.type }
			>
				<Icon name={ ICONS[ entry.type ] || 'bell' } size={ 18 } />
			</span>
			<span className="stcp-notif__main">
				<span className="stcp-notif__title">{ entry.title }</span>
				{ entry.text && (
					<span className="stcp-notif__text">{ entry.text }</span>
				) }
				{ entry.time && (
					<span className="stcp-notif__time">{ entry.time }</span>
				) }
			</span>
			<span
				className="stcp-notif__dot"
				role="img"
				aria-label={ t( 'notifNew' ) }
			/>
		</>
	);

	return href ? (
		<a
			className={ className }
			href={ href }
			onClick={ () => onRead( entry ) }
		>
			{ inner }
		</a>
	) : (
		<button
			type="button"
			className={ className + ' stcp-notif--button' }
			onClick={ () => onRead( entry ) }
		>
			{ inner }
		</button>
	);
}

export function Bell() {
	const { langVersion } = useApp();
	const [ feed, setFeed ] = useState( { items: [], unread: 0 } );
	const [ open, setOpen ] = useState( false );
	const [ marking, setMarking ] = useState( false );
	const ref = useRef( null );

	const refresh = useCallback( async () => {
		try {
			setFeed( await api.get( '/notifications' ) );
		} catch {
			// Offline or a hiccup: keep what is shown and try again on the next round.
		}
	}, [] );

	// On load, after a language change (titles come translated from the server), and every minute while visible.
	useEffect( () => {
		refresh();
	}, [ refresh, langVersion ] );

	useEffect( () => {
		const timer = setInterval(
			() => ! document.hidden && refresh(),
			POLL_MS
		);
		const onVisible = () => ! document.hidden && refresh();
		document.addEventListener( 'visibilitychange', onVisible );
		return () => {
			clearInterval( timer );
			document.removeEventListener( 'visibilitychange', onVisible );
		};
	}, [ refresh ] );

	/** Clears the list at once (a slow server must not feel like a dead button), then takes the server's reply. */
	const markAll = async () => {
		const before = feed;
		setMarking( true );
		setFeed( { items: [], unread: 0 } );
		toast( t( 'notifMarked' ) );
		try {
			setFeed( await api.post( '/notifications/seen', {} ) );
		} catch ( error ) {
			setFeed( before ); // Not saved: show them as new again.
			toast( error.message, 'error' );
		} finally {
			setMarking( false );
		}
	};

	/** Opening one notification reads it: it leaves the list now, and the server is told. */
	const readOne = async ( entry ) => {
		const before = feed;
		setFeed( {
			items: before.items.filter( ( item ) => item.id !== entry.id ),
			unread: Math.max( 0, before.unread - 1 ),
		} );
		try {
			setFeed(
				await api.post( '/notifications/read', { id: entry.id } )
			);
		} catch ( error ) {
			setFeed( before ); // Not saved: it is still new.
			toast( error.message, 'error' );
		}
	};

	const label = feed.unread
		? format( 'notifUnread', feed.unread )
		: t( 'notifTitle' );

	return (
		<>
			<button
				ref={ ref }
				type="button"
				className="stcp-iconbtn stcp-bell"
				aria-haspopup="dialog"
				aria-expanded={ open }
				aria-label={ label }
				title={ label }
				onClick={ () => {
					if ( ! open ) {
						refresh();
					}
					setOpen( ! open );
				} }
			>
				<Icon name="bell" size={ 22 } />
				{ feed.unread > 0 && (
					<span className="stcp-bell__count" aria-hidden="true">
						{ feed.unread > 9 ? '9+' : feed.unread }
					</span>
				) }
			</button>
			{ open && (
				<Dropdown
					anchor={ ref }
					title={ t( 'notifTitle' ) }
					onClose={ () => setOpen( false ) }
				>
					<div className="stcp-notifs">
						<div className="stcp-notifs__bar">
							<span className="stcp-muted">
								{ feed.unread
									? format( 'notifUnread', feed.unread )
									: t( 'notifNoneNew' ) }
							</span>
							<button
								type="button"
								className="stcp-linkbtn"
								disabled={ ! feed.unread || marking }
								onClick={ markAll }
							>
								{ t( 'notifMarkAll' ) }
							</button>
						</div>
						{ feed.items.length ? (
							<div className="stcp-notifs__list">
								{ feed.items.map( ( entry ) => (
									<Item
										key={ entry.id }
										entry={ entry }
										onRead={ ( item ) => {
											setOpen( false );
											readOne( item );
										} }
									/>
								) ) }
							</div>
						) : (
							<div className="stcp-notifs__empty">
								<Icon name="check" size={ 28 } />
								<p>{ t( 'notifEmpty' ) }</p>
							</div>
						) }
					</div>
				</Dropdown>
			) }
		</>
	);
}
