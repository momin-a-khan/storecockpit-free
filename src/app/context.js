// Panel-wide state: modules, the person's preferences, the screen title, and the language switch.

import { createContext, useContext } from '@wordpress/element';
import { api } from './api';

export const AppContext = createContext( null );

export function useApp() {
	return useContext( AppContext );
}

const darkQuery = window.matchMedia
	? window.matchMedia( '(prefers-color-scheme: dark)' )
	: null;

/**
 * Light or dark on <html>; "system" follows the phone or computer setting.
 */
export function applyTheme( theme ) {
	const dark =
		theme === 'dark' ||
		( theme === 'system' && darkQuery && darkQuery.matches );
	document.documentElement.setAttribute(
		'data-scheme',
		dark ? 'dark' : 'light'
	);
}

export function onSystemThemeChange( fn ) {
	if ( darkQuery && darkQuery.addEventListener ) {
		darkQuery.addEventListener( 'change', fn );
		return () => darkQuery.removeEventListener( 'change', fn );
	}
	return () => {};
}

/**
 * Fetch the panel's text in the person's saved language. A request of its own: the server fixes the language
 * when a request starts, so the request that saved the choice still answers in the old one.
 */
export async function loadLanguage() {
	const data = await api.get( '/i18n' );
	window.STCP.i18n = data.i18n;
	window.STCP.modules = data.modules;
	window.STCP.me = data.me;
	document.documentElement.lang = data.lang;
	document.documentElement.dir = data.rtl ? 'rtl' : 'ltr';
	return data;
}
