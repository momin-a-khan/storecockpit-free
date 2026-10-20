// Panel shell: top bar, navigation (sidebar on desktop, bottom bar on phones), and the current screen.

import {
	useCallback,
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
import { ErrorState, Icon, Toasts, toast } from './components';
import { Bell } from './shell/Notifications';
import { LanguageButton, ThemeButton } from './shell/Preferences';
import { Home } from './views/Home';
import { Modules } from './views/Modules';
import { More } from './views/More';
import { ModuleView } from './views/ModuleView';

const BOTTOM_NAV_MAX = 5;
const CORE_VIEWS = { home: Home, modules: Modules, more: More };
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
function NavGroup( { item, active, pathname, folded } ) {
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
					onClick={ () => ! folded && setOpen( ! open ) }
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
	const main = useRef( null );

	const { segments, query } = parsePath( path );
	const first = segments[ 0 ] || 'home';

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
	// The back arrow is for screens inside a screen (an order, a product's detail), not for menu entries.
	const navRoutes = new Set( [
		'/more',
		...navItems.flatMap( ( item ) => [
			item.route,
			...( item.children || [] ).map( ( child ) => child.route ),
		] ),
	] );
	const shown =
		navItems.length <= BOTTOM_NAV_MAX
			? navItems
			: [
					...navItems.slice( 0, BOTTOM_NAV_MAX - 1 ),
					{ label: t( 'navMore' ), route: '/more', icon: 'more' },
				];
	const moreActive =
		first === 'more' ||
		( shown.length < navItems.length &&
			! shown.some( ( i ) => isActive( i.route ) ) );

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
							collapsed ? t( 'menuExpand' ) : t( 'menuCollapse' )
						}
						title={
							collapsed ? t( 'menuExpand' ) : t( 'menuCollapse' )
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
						onClick={ () => navigate( '/' + first ) }
					>
						<Icon name="back" size={ 22 } />
					</button>
				</div>
				<div className="stcp-topbar__actions">
					<LanguageButton />
					<ThemeButton />
					<Bell />
					<a
						className="stcp-adminbtn"
						href={ window.STCP.adminUrl }
						aria-label={ t( 'backToAdmin' ) }
					>
						<Icon name="back" size={ 18 } />
						<span>{ t( 'backToAdmin' ) }</span>
					</a>
				</div>
			</header>
			<div className="stcp-body">
				<nav
					id="stcp-sidebar"
					className={
						'stcp-sidebar' + ( collapsed ? ' is-collapsed' : '' )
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
									folded={ collapsed }
								/>
							) : (
								<NavLink
									key={ item.route }
									item={ item }
									active={ isActive( item.route ) }
									label={ collapsed }
								/>
							)
						) }
					</div>
				</nav>
				<main className="stcp-main" id="stcp-main" ref={ main }>
					{ /* A new key per path and language: each screen starts fresh, in the current language. */ }
					<div className="stcp-view" key={ path + '|' + langVersion }>
						{ screen }
					</div>
				</main>
			</div>
			<nav className="stcp-bottomnav" aria-label="StoreCockpit">
				{ shown.map( ( item ) => (
					<NavLink
						key={ item.route }
						item={ item }
						active={
							item.route === '/more'
								? moreActive
								: isActive( item.route )
						}
					/>
				) ) }
			</nav>
			<Toasts />
		</AppContext.Provider>
	);
}
