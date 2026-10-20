// Entry point: draws the panel into #stcp-app with the React that WordPress ships.

import { createRoot } from '@wordpress/element';
import { api } from './api';
import { format, t, tabCase } from './i18n';
import { navigate } from './router';
import { registerView } from './registry';
import * as components from './components';
import { useApp } from './context';
import { useApi, usePagedList, useSettings } from './hooks';
import { App } from './App';
import { Extension, ProOnly, useExtension } from './extension';

/**
 * What module scripts (Free modules as they move to React, and the Pro add-on) use from the panel.
 * They get React itself from WordPress (wp.element).
 */
window.stcp = {
	registerView,
	api,
	t,
	format,
	tabCase,
	navigate,
	useApp,
	useApi,
	usePagedList,
	useSettings,
	Extension,
	ProOnly,
	useExtension,
	...components,
};

/** App-shell cache so the panel opens like an app. Needs HTTPS; quietly skipped otherwise. */
function registerServiceWorker() {
	const pwa = window.STCP.pwa;
	if ( pwa && 'serviceWorker' in navigator && window.isSecureContext ) {
		navigator.serviceWorker
			.register( pwa.sw, { scope: pwa.scope } )
			.catch( () => {} );
	}
}

const root = document.getElementById( 'stcp-app' );
if ( root && window.STCP ) {
	// React owns an inner element (laid out as if it were not there); sheets, popovers and toasts are drawn
	// next to it in #stcp-app, so they still get the panel's colours and fonts.
	const mount = document.createElement( 'div' );
	mount.className = 'stcp-root';
	root.replaceChildren( mount );
	createRoot( mount ).render( <App /> );
	registerServiceWorker();
}
