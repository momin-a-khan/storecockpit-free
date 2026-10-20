// Language and appearance: top bar buttons (desktop), rows on the More screen (phones), and the language manager.

import { useEffect, useMemo, useRef, useState } from '@wordpress/element';
import { api } from '../api';
import { format, t } from '../i18n';
import { useApp } from '../context';
import { Choices, Dropdown, Icon, Sheet, Skeleton, toast } from '../components';

const THEMES = [
	{ value: 'system', icon: 'monitor', key: 'themeSystem' },
	{ value: 'light', icon: 'sun', key: 'themeLight' },
	{ value: 'dark', icon: 'moon', key: 'themeDark' },
];

export function themeOf( value ) {
	return THEMES.find( ( item ) => item.value === value ) || THEMES[ 0 ];
}

export function languageName( me ) {
	const found = me.locales.find(
		( item ) => item.code === ( me.locale || me.active )
	);
	return found ? found.name : me.active || 'English';
}

/* ---------------------------------------------------------------- theme */

export function ThemeList( { onDone } ) {
	const { me, setTheme } = useApp();

	return (
		<Choices
			items={ THEMES.map( ( item ) => ( {
				value: item.value,
				icon: item.icon,
				label: t( item.key ),
			} ) ) }
			active={ me.theme }
			onPick={ ( value ) => {
				onDone();
				if ( value !== me.theme ) {
					setTheme( value );
				}
			} }
		/>
	);
}

export function ThemeButton() {
	const { me } = useApp();
	const [ open, setOpen ] = useState( false );
	const ref = useRef( null );
	const current = themeOf( me.theme );
	const label = t( 'themeTitle' ) + ': ' + t( current.key );

	return (
		<>
			<button
				ref={ ref }
				type="button"
				className="stcp-iconbtn stcp-topbar__pref"
				aria-haspopup="dialog"
				aria-expanded={ open }
				aria-label={ label }
				title={ label }
				onClick={ () => setOpen( ! open ) }
			>
				<Icon name={ current.icon } size={ 20 } />
			</button>
			{ open && (
				<Dropdown
					anchor={ ref }
					title={ t( 'themeTitle' ) }
					onClose={ () => setOpen( false ) }
				>
					<ThemeList onDone={ () => setOpen( false ) } />
				</Dropdown>
			) }
		</>
	);
}

/* ------------------------------------------------------------- language */

export function LanguageList( { onDone, onManage } ) {
	const { me, setLanguage } = useApp();
	const items = [
		{ code: '', name: t( 'langSite' ), translated: true },
		...me.locales,
	].map( ( item ) => ( {
		value: item.code,
		label: item.name,
		note: item.translated ? '' : t( 'langPartial' ),
	} ) );

	return (
		<div>
			<Choices
				items={ items }
				active={ me.locale }
				onPick={ ( code ) => {
					onDone();
					if ( code !== me.locale ) {
						setLanguage( code );
					}
				} }
			/>
			{ me.manage && (
				<button
					type="button"
					className="stcp-linkbtn stcp-addlang"
					onClick={ onManage }
				>
					<Icon name="plus" size={ 16 } />
					{ t( 'langManage' ) }
				</button>
			) }
		</div>
	);
}

export function LanguageButton() {
	const { me } = useApp();
	const [ open, setOpen ] = useState( false );
	const [ managing, setManaging ] = useState( false );
	const ref = useRef( null );
	const name = languageName( me );

	return (
		<>
			<button
				ref={ ref }
				type="button"
				className="stcp-prefbtn stcp-topbar__pref"
				aria-haspopup="dialog"
				aria-expanded={ open }
				aria-label={ t( 'langTitle' ) + ': ' + name }
				title={ t( 'langTitle' ) }
				onClick={ () => setOpen( ! open ) }
			>
				<Icon name="globe" size={ 18 } />
				<span>{ name }</span>
			</button>
			{ open && (
				<Dropdown
					anchor={ ref }
					title={ t( 'langTitle' ) }
					onClose={ () => setOpen( false ) }
				>
					<LanguageList
						onDone={ () => setOpen( false ) }
						onManage={ () => {
							setOpen( false );
							setManaging( true );
						} }
					/>
				</Dropdown>
			) }
			{ managing && (
				<LanguageManager onClose={ () => setManaging( false ) } />
			) }
		</>
	);
}

/**
 * Site admins add languages to the menu (and remove the ones they added).
 */
export function LanguageManager( { onClose } ) {
	const { me, setMe, setLanguage } = useApp();
	const [ data, setData ] = useState( null );
	const [ error, setError ] = useState( '' );
	const [ filter, setFilter ] = useState( '' );
	const [ busy, setBusy ] = useState( '' );

	useEffect( () => {
		api.get( '/languages' ).then( setData, ( e ) => setError( e.message ) );
	}, [] );

	const applyResponse = ( response ) => {
		setData( response );
		setMe( response.me );
	};

	const matches = useMemo( () => {
		if ( ! data ) {
			return [];
		}
		const q = filter.trim().toLowerCase();
		return data.available
			.filter(
				( item ) =>
					! q ||
					( item.name + ' ' + item.english + ' ' + item.code )
						.toLowerCase()
						.includes( q )
			)
			.slice( 0, 40 );
	}, [ data, filter ] );

	const add = async ( item ) => {
		setBusy( item.code );
		try {
			applyResponse(
				await api.post( '/languages', { locale: item.code } )
			);
			toast( format( 'langAdded', item.name ) );
		} catch ( e ) {
			toast( e.message, 'error' );
		} finally {
			setBusy( '' );
		}
	};

	const remove = async ( item ) => {
		setBusy( item.code );
		try {
			const wasMine = me.locale === item.code;
			applyResponse(
				await api.delete(
					'/languages/' + encodeURIComponent( item.code )
				)
			);
			if ( wasMine ) {
				await setLanguage( null ); // Back to the site language, already saved by the server.
			}
		} catch ( e ) {
			toast( e.message, 'error' );
		} finally {
			setBusy( '' );
		}
	};

	let body;
	if ( error ) {
		body = <p className="stcp-error">{ error }</p>;
	} else if ( ! data ) {
		body = <Skeleton />;
	} else {
		body = (
			<>
				<h3 className="stcp-section-title">{ t( 'langInMenu' ) }</h3>
				<div className="stcp-card stcp-list">
					{ data.languages.map( ( item ) => (
						<div key={ item.code } className="stcp-row">
							<div className="stcp-row__main">
								<div className="stcp-row__title">
									{ item.name }
								</div>
								<div className="stcp-muted">
									{ item.translated
										? t( 'langFull' )
										: t( 'langPartialLong' ) }
								</div>
							</div>
							{ item.removable && (
								<button
									type="button"
									className="stcp-iconbtn"
									aria-label={
										t( 'langRemove' ) + ': ' + item.name
									}
									title={ t( 'langRemove' ) }
									disabled={ busy === item.code }
									onClick={ () => remove( item ) }
								>
									<Icon name="trash" size={ 20 } />
								</button>
							) }
						</div>
					) ) }
				</div>
				<h3 className="stcp-section-title">{ t( 'langAddTitle' ) }</h3>
				<input
					type="search"
					className="stcp-input"
					placeholder={ t( 'langSearch' ) }
					aria-label={ t( 'langSearch' ) }
					value={ filter }
					onChange={ ( event ) => setFilter( event.target.value ) }
				/>
				<div className="stcp-card stcp-list stcp-langmgr__results">
					{ matches.length ? (
						matches.map( ( item ) => (
							<div key={ item.code } className="stcp-row">
								<div className="stcp-row__main">
									<div className="stcp-row__title">
										{ item.name }
									</div>
									<div className="stcp-muted">
										{ item.english }
										{ item.translated && (
											<span className="stcp-pill stcp-pill--success stcp-langmgr__full">
												{ t( 'langFull' ) }
											</span>
										) }
									</div>
								</div>
								<button
									type="button"
									className="stcp-btn stcp-btn--small stcp-btn--secondary"
									aria-label={
										t( 'langAdd' ) + ': ' + item.english
									}
									disabled={ !! busy }
									onClick={ () => add( item ) }
								>
									{ busy === item.code ? (
										t( 'langAdding' )
									) : (
										<>
											<Icon name="plus" size={ 16 } />
											{ t( 'langAdd' ) }
										</>
									) }
								</button>
							</div>
						) )
					) : (
						<p className="stcp-muted stcp-center">
							{ t( 'noResults' ) }
						</p>
					) }
				</div>
				<p className="stcp-muted stcp-langmgr__help">
					{ t( 'langHelp' ) }
				</p>
			</>
		);
	}

	return (
		<Sheet title={ t( 'langManage' ) } onClose={ onClose }>
			<div className="stcp-langmgr">{ body }</div>
		</Sheet>
	);
}

/** Rows for the More screen on phones, where the top bar has no room for these two buttons. */
export function PreferenceRows() {
	const { me } = useApp();
	const [ open, setOpen ] = useState( '' );
	const theme = themeOf( me.theme );

	return (
		<>
			<button
				type="button"
				className="stcp-row stcp-row--button"
				onClick={ () => setOpen( 'lang' ) }
			>
				<Icon name="globe" size={ 22 } />
				<span className="stcp-row__main">{ t( 'langTitle' ) }</span>
				<span className="stcp-muted">{ languageName( me ) }</span>
			</button>
			<button
				type="button"
				className="stcp-row stcp-row--button"
				onClick={ () => setOpen( 'theme' ) }
			>
				<Icon name={ theme.icon } size={ 22 } />
				<span className="stcp-row__main">{ t( 'themeTitle' ) }</span>
				<span className="stcp-muted">{ t( theme.key ) }</span>
			</button>
			{ open === 'lang' && (
				<Sheet
					title={ t( 'langTitle' ) }
					onClose={ () => setOpen( '' ) }
				>
					<LanguageList
						onDone={ () => setOpen( '' ) }
						onManage={ () => setOpen( 'manage' ) }
					/>
				</Sheet>
			) }
			{ open === 'theme' && (
				<Sheet
					title={ t( 'themeTitle' ) }
					onClose={ () => setOpen( '' ) }
				>
					<ThemeList onDone={ () => setOpen( '' ) } />
				</Sheet>
			) }
			{ open === 'manage' && (
				<LanguageManager onClose={ () => setOpen( '' ) } />
			) }
		</>
	);
}
