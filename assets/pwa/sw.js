// StoreCockpit service worker. Caches the app shell (this plugin's own CSS/JS/images) only.
// Pages, REST responses and anything with order or product data are never cached.

// The settings (version and the plugin's assets address) come from the small script that loads this file (self.STCP).
const CACHE = 'stcp-shell-' + self.STCP.version;
const SHELL_URL = self.STCP.assets;

self.addEventListener('install', () => {
	self.skipWaiting();
});

self.addEventListener('activate', (event) => {
	event.waitUntil(
		caches
			.keys()
			.then((keys) => Promise.all(keys.filter((key) => key.startsWith('stcp-shell-') && key !== CACHE).map((key) => caches.delete(key))))
			.then(() => self.clients.claim())
	);
});

// Network first, so updates show at once; the cache only helps when the network is gone.
self.addEventListener('fetch', (event) => {
	const request = event.request;
	if (request.method !== 'GET' || !request.url.startsWith(SHELL_URL)) {
		return;
	}

	event.respondWith(
		fetch(request)
			.then((response) => {
				if (response.ok) {
					const copy = response.clone();
					caches.open(CACHE).then((cache) => cache.put(request, copy));
				}
				return response;
			})
			.catch(() => caches.match(request))
	);
});
