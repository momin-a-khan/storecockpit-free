// Panel shell: top bar, navigation (sidebar on desktop, bottom bar on phones), and the current screen.

import {
	useCallback,
	useContext,
	useEffect,
	useMemo,
	useRef,
	useState,
} from '@wordpress/element';
import { api } from './api';
import { t, tabCase } from './i18n';
import { firstSegment, navigate, parsePath, useRoute } from './router';
import {
	AppContext,
	applyTheme,
	loadLanguage,
	onSystemThemeChange,
} from './context';
import { Dropdown, ErrorState, Icon, Toasts, toast } from './components';
import { Bell } from './shell/Notifications';
import { LanguageButton, ThemeButton } from './shell/Preferences';
import { Home } from './views/Home';
import { Modules } from './views/Modules';
import { Welcome } from './views/Welcome';
import { More } from './views/More';
import { ModuleView } from './views/ModuleView';

const PHONE = '(max-width: 1023px)';
const CORE_VIEWS = {
	home: Home,
	modules: Modules,
	more: More,
	welcome: Welcome,
};
const DEFAULT_ME = {
	locale: '',
	active: '',
	theme: 'system',
	locales: [],
	manage: false,
};

function useOnline() {
	const [ online, setOnline ] = useState( navigator.onLine );
	useEffect( () => {
		const sync = () => setOnline( navigator.onLine );
		window.addEventListener( 'online', sync );
		window.addEventListener( 'offline', sync );
		return () => {
			window.removeEventListener( 'online', sync );
			window.removeEventListener( 'offline', sync );
		};
	}, [] );
	return online;
}

/** The website's own logo; without one, a round badge with the first letter of the site name. */
function SiteLogo() {
	const site = window.STCP.site || {};
	const name = site.name || 'StoreCockpit';

	return (
		<a
			className="stcp-logolink"
			href="#/home"
			title={ name }
			aria-label={ name }
		>
			{ site.logo ? (
				<img
					className="stcp-sitelogo"
					src={ site.logo }
					alt={ name }
					height="36"
				/>
			) : (
				<span className="stcp-sitebadge" aria-hidden="true">
					{ Array.from( name )[ 0 ] || 'S' }
				</span>
			) }
		</a>
	);
}

const COLLAPSE_KEY = 'stcp_sidebar_collapsed';

function wasCollapsed() {
	try {
		return window.localStorage.getItem( COLLAPSE_KEY ) === '1';
	} catch {
		return false;
	}
}

/** True on a phone-width screen; follows the window as it is resized. */
function usePhone() {
	const [ phone, setPhone ] = useState(
		() => window.matchMedia( PHONE ).matches
	);
	useEffect( () => {
		const query = window.matchMedia( PHONE );
		const change = () => setPhone( query.matches );
		query.addEventListener( 'change', change );
		return () => query.removeEventListener( 'change', change );
	}, [] );
	return phone;
}

/** The signed-in person at the foot of the menu; opens a list beside it: the way back to the admin, the profile, log out. */
function UserCard( { folded } ) {
	const { me } = useContext( AppContext );
	const user = me.user || {};
	const [ open, setOpen ] = useState( false );
	const [ broken, setBroken ] = useState( false );
	const button = useRef( null );
	const close = useCallback( () => setOpen( false ), [] );

	const name = user.name || '';
	const avatar =
		user.avatar && ! broken ? (
			<img
				className="stcp-usercard__avatar"
				src={ user.avatar }
				alt=""
				width="36"
				height="36"
				onError={ () => setBroken( true ) }
			/>
		) : (
			<span className="stcp-usercard__avatar" aria-hidden="true">
				{ Array.from( name )[ 0 ] || '?' }
			</span>
		);

	return (
		<div className="stcp-usercard">
			<button
				type="button"
				ref={ button }
				className="stcp-usercard__btn"
				aria-expanded={ open }
				title={ folded ? name : undefined }
				onClick={ () => setOpen( ! open ) }
			>
				{ avatar }
				<span className="stcp-usercard__text">
					<strong>{ name }</strong>
					<small>{ user.email }</small>
				</span>
				<span className="stcp-usercard__chev" aria-hidden="true">
					<Icon name="updown" size={ 16 } />
				</span>
			</button>
			{ open && (
				<Dropdown anchor={ button } side onClose={ close }>
					<div className="stcp-usermenu">
						<div className="stcp-usermenu__who">
							{ avatar }
							<span className="stcp-usercard__text">
								<strong>{ name }</strong>
								<small>{ user.email }</small>
							</span>
						</div>
						<a
							className="stcp-usermenu__item"
							href={ window.STCP.adminUrl }
						>
							<Icon name="exit" size={ 20 } />
							<span>{ t( 'backToAdmin' ) }</span>
						</a>
						{ user.profile && (
							<a
								className="stcp-usermenu__item"
								href={ user.profile }
							>
								<Icon name="user" size={ 20 } />
								<span>{ t( 'userEditProfile' ) }</span>
							</a>
						) }
						{ user.logout && (
							<a
								className="stcp-usermenu__item stcp-usermenu__item--apart"
								href={ user.logout }
							>
								<Icon name="logout" size={ 20 } />
								<span>{ t( 'userLogOut' ) }</span>
							</a>
						) }
					</div>
				</Dropdown>
			) }
		</div>
	);
}

function NavLink( { item, active, label } ) {
	return (
		<a
			title={ label ? tabCase( item.label ) : undefined }
			className={ 'stcp-nav__link' + ( active ? ' is-active' : '' ) }
			href={ '#' + item.route }
			aria-current={ active ? 'page' : undefined }
		>
			<Icon name={ item.icon } size={ 22 } />
			<span>{ tabCase( item.label ) }</span>
		</a>
	);
}

/**
 * A menu entry with a sub-menu (for example Products): the entry itself, a button to open or close its list, and the
 * list. It opens by itself while you are anywhere inside it. With the sidebar folded to icons, only the entry shows.
 */
function NavGroup( { item, active, pathname, folded, phone } ) {
	// Opens by clicking the item (or its arrow) and whenever you arrive inside it (a reload, a link, the phone tabs);
	// closes by itself once another item is chosen. You can still fold it by hand while you stay in it.
	const [ open, setOpen ] = useState( !! active );

	useEffect( () => {
		setOpen( !! active );
	}, [ active ] );

	const listId = 'stcp-sub-' + item.route.replace( /\W/g, '' );
	const expanded = open && ! folded;

	return (
		<div className="stcp-navgroup">
			<div className="stcp-navgroup__head">
				<a
					title={ folded ? tabCase( item.label ) : undefined }
					className={
						'stcp-nav__link' +
						( active ? ' is-parent-active' : '' ) +
						( active && ! expanded ? ' is-active' : '' )
					}
					href={ '#' + item.route }
					aria-current={ active && ! expanded ? 'page' : undefined }
					onClick={ ( event ) => {
						// In the phone drawer the entry only opens its list; the first sub-menu entry is its screen.
						if ( phone ) {
							event.preventDefault();
						}
						if ( ! folded ) {
							setOpen( ! open );
						}
					} }
				>
					<Icon name={ item.icon } size={ 22 } />
					<span>{ tabCase( item.label ) }</span>
				</a>
				{ ! folded && (
					<button
						type="button"
						className="stcp-navgroup__toggle"
						aria-expanded={ open }
						aria-controls={ listId }
						aria-label={ item.label }
						onClick={ () => setOpen( ! open ) }
					>
						<Icon name={ open ? 'up' : 'down' } size={ 16 } />
					</button>
				) }
			</div>
			{ expanded && (
				<div className="stcp-navgroup__list" id={ listId }>
					{ item.children.map( ( child ) => (
						<a
							key={ child.route }
							className={
								'stcp-nav__link stcp-nav__link--child' +
								( pathname === child.route ? ' is-active' : '' )
							}
							href={ '#' + child.route }
							aria-current={
								pathname === child.route ? 'page' : undefined
							}
						>
							<Icon
								name={ child.icon || item.icon }
								size={ 18 }
							/>
							<span>{ tabCase( child.label ) }</span>
						</a>
					) ) }
				</div>
			) }
		</div>
	);
}

export function App() {
	const [ modules, setModulesState ] = useState( window.STCP.modules || [] );
	const [ me, setMe ] = useState( window.STCP.me || DEFAULT_ME );
	const [ langVersion, setLangVersion ] = useState( 0 );
	const [ collapsed, setCollapsed ] = useState( wasCollapsed );
	const path = useRoute();
	const online = useOnline();
	const phone = usePhone();
	// Phones: the menu is a drawer from the left, opened with the burger button.
	const [ drawer, setDrawer ] = useState( false );
	const main = useRef( null );

	useEffect( () => {
		setDrawer( false );
	}, [ path, phone ] );

	useEffect( () => {
		if ( ! drawer ) {
			return undefined;
		}
		const onKey = ( event ) => event.key === 'Escape' && setDrawer( false );
		document.addEventListener( 'keydown', onKey );
		return () => document.removeEventListener( 'keydown', onKey );
	}, [ drawer ] );

	// The first time an administrator opens the panel, it starts with the welcome.
	useEffect( () => {
		if (
			window.STCP.welcome &&
			( ! path || path === '/' || path === '/home' )
		) {
			navigate( '/welcome' );
		}
		// eslint-disable-next-line react-hooks/exhaustive-deps -- Only when the panel opens.
	}, [] );

	const { segments, query } = parsePath( path );
	const first = segments[ 0 ] || 'home';
	// The welcome stands alone: no menu and no top bar until it is done or skipped.
	const focus = first === 'welcome';

	/** Collapse the sidebar to icons, or expand it again; the choice is remembered in this browser. */
	const toggleSidebar = () => {
		const next = ! collapsed;
		setCollapsed( next );
		try {
			window.localStorage.setItem( COLLAPSE_KEY, next ? '1' : '0' );
		} catch {
			// Remembering is a convenience only.
		}
	};

	/* theme */
	const themeRef = useRef( me.theme );
	themeRef.current = me.theme;
	useEffect( () => applyTheme( me.theme ), [ me.theme ] );
	useEffect(
		() => onSystemThemeChange( () => applyTheme( themeRef.current ) ),
		[]
	);

	const setTheme = useCallback( async ( value ) => {
		const before = themeRef.current;
		setMe( ( m ) => ( { ...m, theme: value } ) );
		try {
			await api.post( '/me', { theme: value } );
		} catch ( error ) {
			setMe( ( m ) => ( { ...m, theme: before } ) );
			toast( error.message, 'error' );
		}
	}, [] );

	/** Change the panel language in place: save (unless null = already saved), fetch the new text, redraw. */
	const setLanguage = useCallback( async ( code ) => {
		document.documentElement.classList.add( 'stcp-switching' );
		try {
			if ( code !== null ) {
				await api.post( '/me', { locale: code } );
			}
			const data = await loadLanguage();
			setModulesState( data.modules );
			setMe( data.me );
			setLangVersion( ( v ) => v + 1 );
		} catch ( error ) {
			toast( error.message, 'error' );
		} finally {
			document.documentElement.classList.remove( 'stcp-switching' );
		}
	}, [] );

	const setModules = useCallback( ( list ) => {
		window.STCP.modules = list;
		setModulesState( list );
	}, [] );

	/* navigation: Dashboard, each enabled module's entries, then Modules */
	const navItems = useMemo(
		() => [
			{ label: t( 'navHome' ), route: '/home', icon: 'home' },
			...modules.filter( ( m ) => m.enabled ).flatMap( ( m ) => m.nav ),
			{ label: t( 'navModules' ), route: '/modules', icon: 'grid' },
		],
		// eslint-disable-next-line react-hooks/exhaustive-deps -- Labels change with the language.
		[ modules, langVersion ]
	);

	const isActive = ( route ) => firstSegment( route ) === first;
	const pathname = '/' + segments.join( '/' );
	// The bottom bar of a phone: the three screens used most, then "More" for the full menu.
	const tabItems = [ '/home', '/orders', '/products' ]
		.map( ( route ) => navItems.find( ( item ) => item.route === route ) )
		.filter( Boolean );
	const moreActive =
		drawer ||
		! tabItems.some( ( item ) => firstSegment( item.route ) === first );
	// The back arrow is for screens inside a screen (an order, a product's detail), not for menu entries.
	const navRoutes = new Set( [
		'/more',
		...navItems.flatMap( ( item ) => [
			item.route,
			...( item.children || [] ).map( ( child ) => child.route ),
		] ),
	] );
	// The skip link must not change the address (it is a hash router): move the focus to the content instead.
	const skipToMain = ( event ) => {
		event.preventDefault();
		if ( main.current ) {
			main.current.focus();
		}
	};
	// The name of the screen for screen readers: the menu entry whose route is the longest start of this path.
	const screenName = navItems
		.flatMap( ( item ) => [ item, ...( item.children || [] ) ] )
		.filter(
			( item ) =>
				pathname === item.route ||
				pathname.startsWith( item.route + '/' )
		)
		.sort( ( a, b ) => b.route.length - a.route.length )[ 0 ];
	// Back goes up to the nearest menu entry: /team/roles/new returns to /team/roles, not to /team.
	const backTo = () => {
		const up = [ ...segments ];
		while ( up.length > 1 ) {
			up.pop();
			if ( navRoutes.has( '/' + up.join( '/' ) ) ) {
				break;
			}
		}
		navigate( '/' + up.join( '/' ) );
	};
	const match = navItems.find(
		( item ) => firstSegment( item.route ) === first
	);

	useEffect( () => {
		if ( main.current ) {
			main.current.scrollTop = 0;
		}
	}, [ path ] );

	let screen;
	if ( CORE_VIEWS[ first ] ) {
		const View = CORE_VIEWS[ first ];
		screen = <View />;
	} else if ( match && match.component ) {
		screen = (
			<ModuleView
				component={ match.component }
				script={ match.script }
				params={ segments.slice( 1 ) }
				query={ query }
				path={ path }
			/>
		);
	} else {
		screen = (
			<ErrorState
				message={ t( 'notFound' ) }
				onRetry={ () => navigate( '/home' ) }
			/>
		);
	}

	const context = {
		modules,
		setModules,
		me,
		setMe,
		setTheme,
		setLanguage,
		langVersion,
		navItems,
	};

	return (
		<AppContext.Provider value={ context }>
			<div className="stcp-offline" role="status" hidden={ online }>
				{ t( 'offline' ) }
			</div>
			{ ! focus && (
				<a
					className="stcp-skip"
					href="#stcp-main"
					onClick={ skipToMain }
				>
					{ t( 'skipToMain' ) }
				</a>
			) }
			{ ! focus && (
				<header
					className={
						'stcp-topbar' + ( collapsed ? ' is-collapsed' : '' )
					}
				>
					<div className="stcp-topbar__left">
						<SiteLogo />
						<button
							type="button"
							className="stcp-iconbtn stcp-sidebar-toggle"
							aria-controls="stcp-sidebar"
							aria-expanded={ ! collapsed }
							aria-label={
								collapsed
									? t( 'menuExpand' )
									: t( 'menuCollapse' )
							}
							title={
								collapsed
									? t( 'menuExpand' )
									: t( 'menuCollapse' )
							}
							onClick={ toggleSidebar }
						>
							<Icon name="panel" size={ 22 } />
						</button>
						<button
							type="button"
							className="stcp-iconbtn"
							hidden={
								segments.length < 2 || navRoutes.has( pathname )
							}
							aria-label={ t( 'back' ) }
							onClick={ backTo }
						>
							<Icon name="back" size={ 22 } />
						</button>
					</div>
					<div className="stcp-topbar__actions">
						<LanguageButton />
						<ThemeButton />
						<Bell />
					</div>
				</header>
			) }
			<div className="stcp-body">
				{ ! focus && (
					<>
						<div
							className={
								'stcp-scrim' + ( drawer ? ' is-open' : '' )
							}
							onClick={ () => setDrawer( false ) }
							aria-hidden="true"
						/>
						<nav
							id="stcp-sidebar"
							className={
								'stcp-sidebar' +
								( collapsed ? ' is-collapsed' : '' ) +
								( drawer ? ' is-open' : '' )
							}
							aria-label="StoreCockpit"
						>
							<div className="stcp-nav__list">
								{ navItems.map( ( item ) =>
									item.children ? (
										<NavGroup
											key={ item.route }
											item={ item }
											active={ isActive( item.route ) }
											pathname={ pathname }
											folded={ collapsed && ! phone }
											phone={ phone }
										/>
									) : (
										<NavLink
											key={ item.route }
											item={ item }
											active={ isActive( item.route ) }
											label={ collapsed && ! phone }
										/>
									)
								) }
							</div>
							{ window.STCP.adminUrl && (
								<div className="stcp-sidebar__admin">
									<UserCard folded={ collapsed && ! phone } />
								</div>
							) }
						</nav>
					</>
				) }
				<main
					className="stcp-main"
					id="stcp-main"
					tabIndex={ -1 }
					ref={ main }
				>
					{ /* A new key per path and language: each screen starts fresh, in the current language. */ }
					{ screenName && (
						<h1 className="stcp-sr">{ screenName.label }</h1>
					) }
					<div className="stcp-view" key={ path + '|' + langVersion }>
						{ screen }
					</div>
				</main>
			</div>
			{ ! focus && (
				<nav className="stcp-bottomnav" aria-label="StoreCockpit">
					{ tabItems.map( ( item ) => {
						const active = ! drawer && isActive( item.route );
						return (
							<a
								key={ item.route }
								className={
									'stcp-tab' + ( active ? ' is-active' : '' )
								}
								href={ '#' + item.route }
								aria-current={ active ? 'page' : undefined }
								onClick={ () => setDrawer( false ) }
							>
								<span className="stcp-tab__icon">
									<Icon name={ item.icon } size={ 22 } />
								</span>
								<span className="stcp-tab__label">
									{ tabCase( item.label ) }
								</span>
							</a>
						);
					} ) }
					<button
						type="button"
						className={
							'stcp-tab' + ( moreActive ? ' is-active' : '' )
						}
						aria-controls="stcp-sidebar"
						aria-expanded={ drawer }
						onClick={ () => setDrawer( ! drawer ) }
					>
						<span className="stcp-tab__icon">
							<Icon name={ drawer ? 'x' : 'grid' } size={ 22 } />
						</span>
						<span className="stcp-tab__label">
							{ tabCase( t( 'navMore' ) ) }
						</span>
					</button>
				</nav>
			) }
			<Toasts />
		</AppContext.Provider>
	);
}
