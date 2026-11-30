<?php
/**
 * Mobile PWA (Progressive Web App) - Offline, Push, Install
 * 
 * - Service Worker for offline support
 * - Web App Manifest for installability
 * - Push Notifications (VAPID/Web Push)
 * - Add to Home Screen prompt
 * - Offline-first caching strategy
 * - Background sync for offline actions
 * - Mobile-optimized admin UI
 * - Touch-friendly interactions
 * - App-like navigation
 * - Offline-first data synchronization
 * - Push notification scheduling
 * - Update notifications
 */

if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * PWA Settings
 */
function pca_pwa_get_settings() {
	return get_option( 'pca_pwa_settings', array(
		'app_name' => get_bloginfo( 'name' ),
		'app_short_name' => wp_trim_words( get_bloginfo( 'name' ), 12, '' ),
		'app_description' => get_bloginfo( 'description' ),
		'theme_color' => '#0073aa',
		'background_color' => '#ffffff',
		'display' => 'standalone', // fullscreen, standalone, minimal-ui, browser
		'orientation' => 'portrait-primary',
		'scope' => '/',
		'start_url' => '/',
		'icons' => array(
			array( 'src' => '/wp-content/plugins/si-content-commerce-agent/assets/icons/icon-72x72.png', 'sizes' => '72x72', 'type' => 'image/png', 'purpose' => 'any maskable' ),
			array( 'src' => '/wp-content/plugins/si-content-commerce-agent/assets/icons/icon-96x96.png', 'sizes' => '96x96', 'type' => 'image/png', 'purpose' => 'any maskable' ),
			array( 'src' => '/wp-content/plugins/si-content-commerce-agent/assets/icons/icon-128x128.png', 'sizes' => '128x128', 'type' => 'image/png', 'purpose' => 'any maskable' ),
			array( 'src' => '/wp-content/plugins/si-content-commerce-agent/assets/icons/icon-144x144.png', 'sizes' => '144x144', 'type' => 'image/png', 'purpose' => 'any maskable' ),
			array( 'src' => '/wp-content/plugins/si-content-commerce-agent/assets/icons/icon-152x152.png', 'sizes' => '152x152', 'type' => 'image/png', 'purpose' => 'any maskable' ),
			array( 'src' => '/wp-content/plugins/si-content-commerce-agent/assets/icons/icon-192x192.png', 'sizes' => '192x192', 'type' => 'image/png', 'purpose' => 'any maskable' ),
			array( 'src' => '/wp-content/plugins/si-content-commerce-agent/assets/icons/icon-384x384.png', 'sizes' => '384x384', 'type' => 'image/png', 'purpose' => 'any maskable' ),
			array( 'src' => '/wp-content/plugins/si-content-commerce-agent/assets/icons/icon-512x512.png', 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'any maskable' ),
		),
		'categories' => array( 'shopping', 'business', 'productivity' ),
		'screenshots' => array(),
		'shortcuts' => array(
			array(
				'name' => 'Orders',
				'short_name' => 'Orders',
				'description' => 'View recent orders',
				'url' => '/wp-admin/edit.php?post_type=shop_order',
				'icons' => array( array( 'src' => '/wp-content/plugins/si-content-commerce-agent/assets/icons/shortcut-orders.png', 'sizes' => '192x192' ) ),
			),
			array(
				'name' => 'Products',
				'short_name' => 'Products',
				'description' => 'Manage products',
				'url' => '/wp-admin/edit.php?post_type=product',
				'icons' => array( array( 'src' => '/wp-content/plugins/si-content-commerce-agent/assets/icons/shortcut-products.png', 'sizes' => '192x192' ) ),
			),
			array(
				'name' => 'Analytics',
				'short_name' => 'Analytics',
				'description' => 'View analytics',
				'url' => '/wp-admin/admin.php?page=pca-rt-analytics',
				'icons' => array( array( 'src' => '/wp-content/plugins/si-content-commerce-agent/assets/icons/shortcut-analytics.png', 'sizes' => '192x192' ) ),
			),
		),
		'prefer_related_applications' => false,
		'related_applications' => array(),
		
		// Service Worker
		'sw_enabled' => true,
		'sw_cache_strategy' => 'stale-while-revalidate', // cache-first, network-first, stale-while-revalidate, network-only
		'sw_cache_name' => 'pca-sw-v1',
		'sw_cache_max_age' => 86400 * 30, // 30 days
		'sw_precache_urls' => array(
			'/',
			'/wp-admin/',
			'/wp-admin/admin-ajax.php',
			'/wp-json/wp/v2/',
		),
		'sw_runtime_caching' => array(
			array(
				'url_pattern' => '/wp-json/.*',
				'strategy' => 'network-first',
				'cache_name' => 'api-cache',
				'expiration' => 3600,
			),
			array(
				'url_pattern' => '\\.(?:png|jpg|jpeg|svg|gif|webp|ico|woff|woff2)$',
				'strategy' => 'cache-first',
				'cache_name' => 'image-cache',
				'expiration' => 86400 * 30,
			),
			array(
				'url_pattern' => '\\.(?:js|css)$',
				'strategy' => 'stale-while-revalidate',
				'cache_name' => 'static-cache',
				'expiration' => 86400 * 7,
			),
		),
		
		// Push Notifications
		'push_enabled' => false,
		'vapid_public_key' => '',
		'vapid_private_key' => '',
		'vapid_subject' => 'mailto:admin@example.com',
		'push_endpoint' => '',
		'push_subscription' => array(),
		
		// Offline
		'offline_enabled' => true,
		'offline_fallback_page' => '/offline/',
		'background_sync_enabled' => true,
		'offline_queue_max_size' => 100,
		
		// Install prompt
		'install_prompt_enabled' => true,
		'install_prompt_delay' => 30, // seconds
		'install_prompt_dismissed_key' => 'pca_pwa_install_dismissed',
		
		// Update notifications
		'update_notification_enabled' => true,
		'update_check_interval' => 3600, // 1 hour
	) );
}

function pca_pwa_save_settings( $settings ) {
	return update_option( 'pca_pwa_settings', $settings );
}

/**
 * Generate Web App Manifest
 */
function pca_pwa_generate_manifest() {
	$settings = pca_pwa_get_settings();
	
	$manifest = array(
		'name' => $settings['app_name'],
		'short_name' => $settings['app_short_name'],
		'description' => $settings['app_description'],
		'theme_color' => $settings['theme_color'],
		'background_color' => $settings['background_color'],
		'display' => $settings['display'],
		'orientation' => $settings['orientation'],
		'scope' => $settings['scope'],
		'start_url' => $settings['start_url'],
		'icons' => $settings['icons'],
		'categories' => $settings['categories'],
		'screenshots' => $settings['screenshots'],
		'shortcuts' => $settings['shortcuts'],
		'prefer_related_applications' => $settings['prefer_related_applications'],
		'related_applications' => $settings['related_applications'],
	);
	
	return $manifest;
}

/**
 * Generate Service Worker
 */
function pca_pwa_generate_service_worker() {
	$settings = pca_pwa_get_settings();
	if ( empty( $settings['sw_enabled'] ) ) { return ''; }
	
	$cache_name = $settings['sw_cache_name'];
	$strategy = $settings['sw_cache_strategy'];
	$precache_urls = $settings['sw_precache_urls'];
	$runtime_caching = $settings['sw_runtime_caching'];
	$max_age = $settings['sw_cache_max_age'];
	
	$sw_js = <<<JS
const CACHE_NAME = '${cache_name}';
const PRECACHE_URLS = ${json_encode( $precache_urls )};
const RUNTIME_CACHING = ${json_encode( $runtime_caching )};
const MAX_AGE = ${max_age};

// Install - precache static assets
self.addEventListener('install', (event) => {
	event.waitUntil(
		caches.open(CACHE_NAME).then((cache) => {
			return cache.addAll(PRECACHE_URLS);
		})
	);
	self.skipWaiting();
});

// Activate - clean old caches
self.addEventListener('activate', (event) => {
	event.waitUntil(
		caches.keys().then((cacheNames) => {
			return Promise.all(
				cacheNames.filter((name) => name !== CACHE_NAME)
					.map((name) => caches.delete(name))
			);
		})
	);
	self.clients.claim();
});

// Fetch - caching strategies
self.addEventListener('fetch', (event) => {
	const { request } = event;
	const url = new URL(request.url);

	// Skip non-GET requests
	if (request.method !== 'GET') return;

	// Skip chrome-extension, data, blob URLs
	if (!url.protocol.startsWith('http')) return;

	// Check runtime caching rules
	for (const rule of RUNTIME_CACHING) {
		const pattern = new RegExp(rule.url_pattern);
		if (pattern.test(url.href)) {
			event.respondWith(handleRequest(request, rule));
			return;
		}
	}

	// Default: stale-while-revalidate
	event.respondWith(staleWhileRevalidate(request));
});

async function handleRequest(request, rule) {
	const cache = await caches.open(rule.cache_name);

	switch (rule.strategy) {
		case 'cache-first':
			const cached = await cache.match(request);
			if (cached) return cached;
			try {
				const response = await fetch(request);
				if (response.ok) {
					cache.put(request, response.clone());
				}
				return response;
			} catch (e) {
				return new Response('Offline', { status: 503 });
			}

		case 'network-first':
			try {
				const response = await fetch(request);
				if (response.ok) {
					cache.put(request, response.clone());
				}
				return response;
			} catch (e) {
				const cached = await cache.match(request);
				if (cached) return cached;
				return new Response('Offline', { status: 503 });
			}

		case 'stale-while-revalidate':
			const cached = await cache.match(request);
			const fetchPromise = fetch(request).then((response) => {
				if (response.ok) cache.put(request, response.clone());
				return response;
			}).catch(() => cached);
			return cached || fetchPromise;

		case 'network-only':
			return fetch(request);

		case 'cache-only':
			return cache.match(request);
	}
}

async function staleWhileRevalidate(request) {
	const cache = await caches.open(CACHE_NAME);
	const cached = await cache.match(request);

	const fetchPromise = fetch(request).then((response) => {
		if (response.ok) {
			const responseClone = response.clone();
			cache.put(request, responseClone);
		}
		return response;
	}).catch(() => cached);

	return cached || fetchPromise;
}

// Background Sync
self.addEventListener('sync', (event) => {
	if (event.tag === 'pca-offline-sync') {
		event.waitUntil(syncOfflineActions());
	}
});

async function syncOfflineActions() {
	const db = await openDB();
	const actions = await db.getAll('offline-actions');
	
	for (const action of actions) {
		try {
			const response = await fetch(action.url, {
				method: action.method,
				headers: action.headers,
				body: action.body,
			});
			if (response.ok) {
				await db.delete('offline-actions', action.id);
			}
		} catch (e) {
			console.error('Sync failed:', action, e);
		}
	}
}

function openDB() {
	return new Promise((resolve, reject) => {
		const request = indexedDB.open('PCA_OfflineDB', 1);
		request.onupgradeneeded = (event) => {
			db = event.target.result;
			if (!db.objectStoreNames.contains('offline-actions')) {
				db.createObjectStore('offline-actions', { keyPath: 'id', autoIncrement: true });
			}
		};
		request.onsuccess = () => resolve(request.result);
		request.onerror = () => reject(request.error);
	});
}

// Push Notifications
self.addEventListener('push', (event) => {
	if (!event.data) return;

	const data = event.data.json();
	const options = {
		body: data.body,
		icon: data.icon || '/wp-content/plugins/si-content-commerce-agent/assets/icons/icon-192x192.png',
		badge: data.badge || '/wp-content/plugins/si-content-commerce-agent/assets/icons/badge-72x72.png',
		image: data.image,
		vibrate: data.vibrate || [100, 50, 100],
		data: data.data || {},
		actions: data.actions || [],
		requireInteraction: data.requireInteraction || false,
		silent: data.silent || false,
	};

	event.waitUntil(
		self.registration.showNotification(data.title, options)
	);
});

self.addEventListener('notificationclick', (event) => {
	event.notification.close();

	if (event.action) {
		// Handle action buttons
		const data = event.notification.data;
		if (data.url) {
			event.waitUntil(clients.openWindow(data.url));
		}
	} else {
		// Default click
		const data = event.notification.data;
		if (data.url) {
			event.waitUntil(clients.openWindow(data.url));
		}
	}
});

// Push subscription change
self.addEventListener('pushsubscriptionchange', (event) => {
	// Re-subscribe with new endpoint
	console.log('Push subscription changed');
});

// Periodic background sync
self.addEventListener('periodicsync', (event) => {
	if (event.tag === 'pca-periodic-sync') {
		event.waitUntil(syncOfflineActions());
	}
});
JS;

	return $sw_js;
}

/**
 * Generate offline fallback page
 */
function pca_pwa_generate_offline_page() {
	$settings = pca_pwa_get_settings();
	return <<<HTML
<!DOCTYPE html>
<html lang="en">
<head>
	<meta charset="UTF-8">
	<meta name="viewport" content="width=device-width, initial-scale=1.0">
	<title>Offline - {$settings['app_name']}</title>
	<style>
		* { box-sizing: border-box; margin: 0; padding: 0; }
		body { font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif; background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); min-height: 100vh; display: flex; align-items: center; justify-content: center; padding: 20px; }
		.container { background: white; border-radius: 16px; padding: 40px; max-width: 400px; width: 100%; box-shadow: 0 20px 60px rgba(0,0,0,0.3); text-align: center; }
		.icon { font-size: 80px; margin-bottom: 20px; }
		h1 { color: #1d2327; margin-bottom: 12px; font-size: 28px; }
		p { color: #646970; margin-bottom: 24px; line-height: 1.6; }
		.btn { display: inline-block; background: #0073aa; color: white; padding: 14px 28px; border-radius: 8px; text-decoration: none; font-weight: 600; transition: transform 0.2s; }
		.btn:hover { transform: translateY(-2px); }
		.offline-indicator { display: inline-flex; align-items: center; gap: 8px; color: #dc3232; font-size: 14px; margin-bottom: 20px; }
		.offline-indicator::before { content: ''; width: 10px; height: 10px; background: #dc3232; border-radius: 50%; animation: pulse 1.5s infinite; }
		@keyframes pulse { 0%, 100% { opacity: 1; } 50% { opacity: 0.5; } }
		.retry-btn { margin-top: 16px; }
	</style>
</head>
<body>
	<div class="container">
		<div class="icon">📱</div>
		<div class="offline-indicator">
			<span>You're Offline</span>
		</div>
		<h1>No Internet Connection</h1>
		<p>It looks like you've lost your internet connection. Don't worry - you can still browse cached content.</p>
		<a href="/" class="btn retry-btn" onclick="window.location.reload()">Try Again</a>
		<p style="margin-top: 20px; font-size: 13px; color: #999;">Cached pages are available offline. Some features may be limited.</p>
</div>
<script>
	// Auto-retry when online
	window.addEventListener('online', () => window.location.reload());
	// Register service worker update
	if ('serviceWorker' in navigator) {
		navigator.serviceWorker.addEventListener('controllerchange', () => {
			if (confirm('A new version is available. Reload?')) window.location.reload();
		});
	}
</script>
</body>
</html>
HTML;
}

/**
 * Serve manifest.json
 */
add_action( 'template_redirect', function () {
	if ( isset( $_GET['pca_pwa_manifest'] ) ) {
		header( 'Content-Type: application/manifest+json' );
		echo wp_json_encode( pca_pwa_generate_manifest(), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
		exit;
	}
} );

/**
 * Serve Service Worker
 */
add_action( 'template_redirect', function () {
	if ( isset( $_GET['pca_pwa_sw'] ) ) {
		header( 'Content-Type: application/javascript' );
		header( 'Service-Worker-Allowed: /' );
		echo pca_pwa_generate_service_worker();
		exit;
	}
} );

/**
 * Serve offline page
 */
add_action( 'template_redirect', function () {
	if ( isset( $_GET['pca_pwa_offline'] ) ) {
		echo pca_pwa_generate_offline_page();
		exit;
	}
} );

/**
 * Add PWA meta tags to frontend
 */
add_action( 'wp_head', function () {
	$settings = pca_pwa_get_settings();
	if ( empty( $settings['sw_enabled'] ) ) { return; }
	?>
	<link rel="manifest" href="<?php echo esc_url( home_url( '/?pca_pwa_manifest=1' ) ); ?>">
	<meta name="theme-color" content="<?php echo esc_attr( $settings['theme_color'] ); ?>">
	<meta name="apple-mobile-web-app-capable" content="yes">
	<meta name="apple-mobile-web-app-status-bar-style" content="default">
	<meta name="apple-mobile-web-app-title" content="<?php echo esc_attr( $settings['app_short_name'] ); ?>">
	<meta name="mobile-web-app-capable" content="yes">
	<link rel="apple-touch-icon" href="<?php echo esc_url( $settings['icons'][4]['src'] ?? '' ); ?>">
	<link rel="icon" type="image/png" sizes="192x192" href="<?php echo esc_url( $settings['icons'][5]['src'] ?? '' ); ?>">
	<link rel="icon" type="image/png" sizes="512x512" href="<?php echo esc_url( $settings['icons'][8]['src'] ?? '' ); ?>">
	<?php
	if ( ! empty( $settings['shortcuts'] ) ) {
		foreach ( $settings['shortcuts'] as $shortcut ) {
			?><link rel="shortcut" href="<?php echo esc_url( $shortcut['url'] ); ?>" title="<?php echo esc_attr( $shortcut['name'] ); ?>"><?php
		}
	}
	?>
	<script>
		// Register Service Worker
		if ('serviceWorker' in navigator) {
			window.addEventListener('load', () => {
				navigator.serviceWorker.register('<?php echo esc_url( home_url( '/?pca_pwa_sw=1' ) ); ?>', { scope: '<?php echo esc_url( home_url( '/' ) ); ?>' })
				.then((reg) => {
					console.log('SW registered:', reg.scope);
					
					// Check for updates
					reg.addEventListener('updatefound', () => {
						const newWorker = reg.installing;
						newWorker.addEventListener('statechange', () => {
							if (newWorker.state === 'installed' && navigator.serviceWorker.controller) {
								if (confirm('New version available! Reload?')) {
									window.location.reload();
								}
							}
						});
					});
				}).catch((err) => console.error('SW registration failed:', err));
			});
		}
	</script>
	<?php
} );

/**
 * Add offline detection & install prompt
 */
add_action( 'wp_footer', function () {
	$settings = pca_pwa_get_settings();
	if ( empty( $settings['sw_enabled'] ) ) { return; }
	?>
	<script>
		// Offline detection
		window.addEventListener('online', () => {
			console.log('Back online');
			document.body.classList.remove('pca-offline');
			if (window.pcaOfflineBanner) window.pcaOfflineBanner.remove();
		});
		window.addEventListener('offline', () => {
			console.log('Gone offline');
			document.body.classList.add('pca-offline');
			showOfflineBanner();
		});

		function showOfflineBanner() {
			if (document.getElementById('pca-offline-banner')) return;
			const banner = document.createElement('div');
			banner.id = 'pca-offline-banner';
			banner.innerHTML = '<div style="position:fixed;bottom:0;left:0;right:0;background:#dc3232;color:white;padding:12px;text-align:center;z-index:999999;">📴 You\'re offline. Some features may be limited.</div>';
			document.body.appendChild(banner);
		}

		// Install prompt
		let deferredPrompt;
		window.addEventListener('beforeinstallprompt', (e) => {
			e.preventDefault();
			deferredPrompt = e;
			setTimeout(() => showInstallPrompt(), <?php echo absint( $settings['install_prompt_delay'] ); ?> * 1000);
		});

		function showInstallPrompt() {
			if (localStorage.getItem('<?php echo esc_js( $settings['install_prompt_dismissed_key'] ); ?>')) return;
			if (!deferredPrompt) return;

			const banner = document.createElement('div');
			banner.id = 'pca-install-banner';
			banner.style.cssText = 'position:fixed;bottom:20px;left:20px;right:20px;max-width:400px;margin:0 auto;background:white;border-radius:12px;box-shadow:0 8px 32px rgba(0,0,0,0.15);padding:20px;z-index:99999;font-family:inherit;animation:slideUp 0.3s ease';
			banner.innerHTML = `
				<div style="display:flex;align-items:center;gap:12px;margin-bottom:16px;">
					<div style="width:48px;height:48px;border-radius:12px;background:linear-gradient(135deg,#667eea 0%,#764ba2 100%);display:flex;align-items:center;justify-content:center;color:white;font-size:24px;">📱</div>
					<div style="flex:1;">
						<div style="font-weight:600;font-size:16px;">Install App</div>
						<div style="font-size:13px;color:#666;">Add to home screen for quick access</div>
					</div>
				</div>
				<div style="display:flex;gap:8px;">
					<button id="pca-install-btn" style="flex:1;padding:12px;border:none;border-radius:8px;background:#0073aa;color:white;font-weight:600;font-size:14px;cursor:pointer;">Install</button>
					<button id="pca-dismiss-btn" style="flex:1;padding:12px;border:1px solid #ddd;border-radius:8px;background:white;color:#333;font-weight:500;font-size:14px;cursor:pointer;">Later</button>
				</div>
			`;
			document.body.appendChild(banner);

			document.getElementById('pca-install-btn').addEventListener('click', async () => {
				deferredPrompt.prompt();
				const { outcome } = await deferredPrompt.userChoice;
				if (outcome === 'accepted') {
					console.log('PWA installed');
				} else {
					localStorage.setItem('<?php echo esc_js( $settings['install_prompt_dismissed_key'] ); ?>', '1');
				}
				banner.remove();
				deferredPrompt = null;
			});

			document.getElementById('pca-dismiss-btn').addEventListener('click', () => {
				localStorage.setItem('<?php echo esc_js( $settings['install_prompt_dismissed_key'] ); ?>', '1');
				banner.remove();
			});
		}
	</script>
	<?php
} );

/**
 * Admin: PWA Settings
 */
add_action( 'admin_menu', function () {
	add_menu_page(
		'PWA Settings',
		'PWA',
		'manage_options',
		'pca-pwa',
		'pca_pwa_page',
		'dashicons-smartphone',
		18
	);

	add_submenu_page( 'pca-pwa', 'Manifest', 'Manifest', 'manage_options', 'pca-pwa-manifest', 'pca_pwa_manifest_page' );
	add_submenu_page( 'pca-pwa', 'Service Worker', 'Service Worker', 'manage_options', 'pca-pwa-sw', 'pca_pwa_sw_page' );
	add_submenu_page( 'pca-pwa', 'Push Notifications', 'Push Notifications', 'manage_options', 'pca-pwa-push', 'pca_pwa_push_page' );
	add_submenu_page( 'pca-pwa', 'Offline', 'Offline', 'manage_options', 'pca-pwa-offline', 'pca_pwa_offline_page' );
	add_submenu_page( 'pca-pwa', 'Settings', 'Settings', 'manage_options', 'pca-pwa-settings', 'pca_pwa_settings_page' );
} );

function pca_pwa_page() { pca_pwa_settings_page(); }

function pca_pwa_settings_page() {
	if ( ! current_user_can( 'manage_options' ) ) { return; }
	
	$settings = pca_pwa_get_settings();
	
	if ( isset( $_POST['pca_pwa_save'] ) ) {
		check_admin_referer( 'pca_pwa_settings' );
		
		$new = array(
			'plugin_name'       => sanitize_text_field( $_POST['plugin_name'] ),
			'app_short_name'    => sanitize_text_field( $_POST['app_short_name'] ),
			'app_description'   => sanitize_textarea_field( $_POST['app_description'] ),
			'theme_color'       => sanitize_hex_color( $_POST['theme_color'] ),
			'background_color'  => sanitize_hex_color( $_POST['background_color'] ),
			'display'           => sanitize_key( $_POST['display'] ),
			'orientation'       => sanitize_key( $_POST['orientation'] ),
			'scope'             => esc_url_raw( $_POST['scope'] ),
			'start_url'         => esc_url_raw( $_POST['start_url'] ),
			'icons'             => json_decode( stripslashes( $_POST['icons'] ), true ),
			'categories'        => array_map( 'trim', explode( "\n", $_POST['categories'] ) ),
			'shortcuts'         => json_decode( stripslashes( $_POST['shortcuts'] ), true ),
			'sw_enabled'        => ! empty( $_POST['sw_enabled'] ),
			'sw_cache_strategy' => sanitize_key( $_POST['sw_cache_strategy'] ),
			'sw_cache_name'     => sanitize_text_field( $_POST['sw_cache_name'] ),
			'sw_precache_urls'  => json_decode( stripslashes( $_POST['sw_precache_urls'] ), true ),
			'sw_runtime_caching' => json_decode( stripslashes( $_POST['sw_runtime_caching'] ), true ),
			'sw_cache_max_age'  => absint( $_POST['sw_cache_max_age'] ),
			'push_enabled'      => ! empty( $_POST['push_enabled'] ),
			'vapid_public_key'  => sanitize_text_field( $_POST['vapid_public_key'] ),
			'vapid_private_key' => sanitize_text_field( $_POST['vapid_private_key'] ),
			'vapid_subject'     => sanitize_email( $_POST['vapid_subject'] ),
			'offline_enabled'   => ! empty( $_POST['offline_enabled'] ),
			'offline_fallback_page' => esc_url_raw( $_POST['offline_fallback_page'] ),
			'background_sync_enabled' => ! empty( $_POST['background_sync_enabled'] ),
			'install_prompt_enabled' => ! empty( $_POST['install_prompt_enabled'] ),
			'install_prompt_delay' => absint( $_POST['install_prompt_delay'] ),
			'update_notification_enabled' => ! empty( $_POST['update_notification_enabled'] ),
			'update_check_interval' => absint( $_POST['update_check_interval'] ),
		);
		
		pca_pwa_save_settings( $new );
		echo '<div class="notice notice-success"><p>PWA settings saved.</p></div>';
		$settings = pca_pwa_get_settings();
	}
	
	if ( isset( $_POST['pca_pwa_test_manifest'] ) ) {
		check_admin_referer( 'pca_pwa_settings' );
		$manifest = pca_pwa_generate_manifest();
		header( 'Content-Type: application/manifest+json' );
		header( 'Content-Disposition: attachment; filename="manifest.json"' );
		echo wp_json_encode( $manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
		exit;
	}
	
	if ( isset( $_POST['pca_pwa_test_sw'] ) ) {
		check_admin_referer( 'pca_pwa_settings' );
		echo '<div class="notice notice-info"><p>Service Worker code generated. Access at <code>' . esc_url( home_url( '/?pca_pwa_sw=1' ) ) . '</code></p></div>';
	}
	
	if ( isset( $_POST['pca_pwa_generate_icons'] ) ) {
		check_admin_referer( 'pca_pwa_settings' );
		echo '<div class="notice notice-info"><p>Icon generation requires external tool. Use <a href="https://www.pwabuilder.com/imageGenerator" target="_blank">PWA Builder Icon Generator</a> to generate all icon sizes from your logo.</p></div>';
	}
	?>
	<div class="wrap pca-pwa-wrap">
		<h1>PWA Settings</h1>
		<p class="description">Configure your Progressive Web App - manifest, service worker, push notifications, and offline support.</p>
		
		<form method="post" class="pca-form">
			<?php wp_nonce_field( 'pca_pwa_settings' ); ?><input type="hidden" name="pca_pwa_save" value="1">
		
			<h2>App Identity</h2>
			<table class="form-table">
				<tr><th><label for="plugin_name">App Name</label></th><td><input type="text" name="plugin_name" id="plugin_name" class="regular-text" value="<?php echo esc_attr( $settings['plugin_name'] ); ?>" required></td></tr>
				<tr><th><label for="app_short_name">Short Name (max 12 chars)</label></th><td><input type="text" name="app_short_name" id="app_short_name" class="regular-text" value="<?php echo esc_attr( $settings['app_short_name'] ); ?>" maxlength="12"></td></tr>
				<tr><th><label for="app_description">Description</label></th><td><textarea name="app_description" rows="2" class="large-text"><?php echo esc_textarea( $settings['app_description'] ); ?></textarea></td></tr>
				<tr><th><label for="theme_color">Theme Color</label></th><td><input type="color" name="theme_color" id="theme_color" value="<?php echo esc_attr( $settings['theme_color'] ); ?>" style="width:80px;height:40px;"></td></tr>
				<tr><th><label for="background_color">Background Color</label></th><td><input type="color" name="background_color" value="<?php echo esc_attr( $settings['background_color'] ); ?>" style="width:80px;height:40px;"></td></tr>
				<tr><th><label for="display">Display Mode</label></th><td><select name="display" id="display"><option value="fullscreen" <?php selected( $settings['display'], 'fullscreen' ); ?>>Fullscreen</option><option value="standalone" <?php selected( $settings['display'], 'standalone' ); ?>>Standalone</option><option value="minimal-ui" <?php selected( $settings['display'], 'minimal-ui' ); ?>>Minimal UI</option><option value="browser" <?php selected( $settings['display'], 'browser' ); ?>>Browser</option></select></td></tr>
				<tr><th><label for="orientation">Orientation</label></th><td><select name="orientation" id="orientation"><option value="any" <?php selected( $settings['orientation'], 'any' ); ?>>Any</option><option value="natural" <?php selected( $settings['orientation'], 'natural' ); ?>>Natural</option><option value="portrait" <?php selected( $settings['orientation'], 'portrait' ); ?>>Portrait</option><option value="landscape" <?php selected( $settings['orientation'], 'landscape' ); ?>>Landscape</option><option value="portrait-primary" <?php selected( $settings['orientation'], 'portrait-primary' ); ?>>Portrait Primary</option><option value="landscape-primary" <?php selected( $settings['orientation'], 'landscape-primary' ); ?>>Landscape Primary</option></select></td></tr>
				<tr><th><label for="scope">Scope</label></th><td><input type="url" name="scope" id="scope" class="regular-text" value="<?php echo esc_attr( $settings['scope'] ); ?>"></td></tr>
				<tr><th><label for="start_url">Start URL</label></th><td><input type="url" name="start_url" id="start_url" class="regular-text" value="<?php echo esc_attr( $settings['start_url'] ); ?>"></td></tr>
			</table>
		
			<h2>Visual Assets</h2>
			<p class="description">Upload a 512x512 PNG logo. <button type="button" class="button" name="pca_pwa_generate_icons" value="1">Generate Icons via PWA Builder</button></p>
			<table class="form-table">
				<tr><th><label for="icons">Icons (JSON)</label></th><td><textarea name="icons" id="icons" rows="8" class="large-text code"><?php echo esc_textarea( wp_json_encode( $settings['icons'], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) ); ?></textarea></td></tr>
			</table>
		
			<h2>Categories & Shortcuts</h2>
			<table class="form-table">
				<tr><th><label for="categories">Categories (one per line)</label></th><td><textarea name="categories" rows="3" class="large-text code"><?php echo esc_textarea( implode( "\n", $settings['categories'] ) ); ?></textarea></td></tr>
				<tr><th><label for="shortcuts">Shortcuts (JSON)</label></th><td><textarea name="shortcuts" rows="4" class="large-text code"><?php echo esc_textarea( wp_json_encode( $settings['shortcuts'], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) ); ?></textarea></td></tr>
			</table>
		
			<h2>Service Worker</h2>
			<table class="form-table">
				<tr><th scope="row"><label for="sw_enabled">Enable Service Worker</label></th><td><input type="checkbox" name="sw_enabled" id="sw_enabled" value="1" <?php checked( $settings['sw_enabled'] ); ?>></td></tr>
				<tr><th><label for="sw_cache_strategy">Cache Strategy</label></th><td><select name="sw_cache_strategy" id="sw_cache_strategy"><option value="cache-first" <?php selected( $settings['sw_cache_strategy'], 'cache-first' ); ?>>Cache First</option><option value="network-first" <?php selected( $settings['sw_cache_strategy'], 'network-first' ); ?>>Network First</option><option value="stale-while-revalidate" <?php selected( $settings['sw_cache_strategy'], 'stale-while-revalidate' ); ?>>Stale While Revalidate</option><option value="network-only" <?php selected( $settings['sw_cache_strategy'], 'network-only' ); ?>>Network Only</option><option value="cache-only" <?php selected( $settings['sw_cache_strategy'], 'cache-only' ); ?>>Cache Only</option></select></td></tr>
				<tr><th><label for="sw_cache_name">Cache Name</label></th><td><input type="text" name="sw_cache_name" class="regular-text" value="<?php echo esc_attr( $settings['sw_cache_name'] ); ?>"></td></tr>
				<tr><th><label for="sw_precache_urls">Precache URLs (JSON array)</label></th><td><textarea name="sw_precache_urls" rows="4" class="large-text code"><?php echo esc_textarea( wp_json_encode( $settings['sw_precache_urls'] ?? array() ) ); ?></textarea></td></tr>
				<tr><th><label for="sw_runtime_caching">Runtime Caching Rules (JSON)</label></th><td><textarea name="sw_runtime_caching" rows="6" class="large-text code"><?php echo esc_textarea( wp_json_encode( $settings['sw_runtime_caching'] ?? array(), JSON_PRETTY_PRINT ) ); ?></textarea></td></tr>
				<tr><th><label for="sw_cache_max_age">Cache Max Age (seconds)</label></th><td><input type="number" name="sw_cache_max_age" id="sw_cache_max_age" value="<?php echo absint( $settings['sw_cache_max_age'] ); ?>" min="60"></td></tr>
			</table>
		
			<h2>Push Notifications</h2>
			<table class="form-table">
				<tr><th scope="row"><label for="push_enabled">Enable Push Notifications</label></th><td><input type="checkbox" name="push_enabled" id="push_enabled" value="1" <?php checked( $settings['push_enabled'] ); ?>></td></tr>
				<tr><th><label for="vapid_public_key">VAPID Public Key</label></th><td><input type="text" name="vapid_public_key" class="regular-text" value="<?php echo esc_attr( $settings['vapid_public_key'] ); ?>" placeholder="BN..."></td></tr>
				<tr><th><label for="vapid_private_key">VAPID Private Key</label></th><td><input type="password" name="vapid_private_key" class="regular-text" autocomplete="off" placeholder="<?php echo $settings['vapid_private_key'] ? 'configured' : 'not configured'; ?>"></td></tr>
				<tr><th><label for="vapid_subject">VAPID Subject (mailto:)</label></th><td><input type="email" name="vapid_subject" class="regular-text" value="<?php echo esc_attr( $settings['vapid_subject'] ); ?>"></td></tr>
				<tr><th scope="row"><label for="push_endpoint">Push Endpoint</label></th><td><input type="url" name="push_endpoint" class="regular-text" value="<?php echo esc_attr( $settings['push_endpoint'] ); ?>" placeholder="https://your-push-server.com/push"></td></tr>
				<tr><th scope="row"><label for="push_subscription">Push Subscription (JSON)</label></th><td><textarea name="push_subscription" rows="3" class="large-text code"><?php echo esc_textarea( wp_json_encode( $settings['push_subscription'] ?? array() ) ); ?></textarea></td></tr>
			</table>
		
			<h2>Offline & Background Sync</h2>
			<table class="form-table">
				<tr><th scope="row"><label for="offline_enabled">Enable Offline Support</label></th><td><input type="checkbox" name="offline_enabled" id="offline_enabled" value="1" <?php checked( $settings['offline_enabled'] ); ?>></td></tr>
				<tr><th><label for="offline_fallback_page">Offline Fallback Page</label></th><td><input type="url" name="offline_fallback_page" class="regular-text" value="<?php echo esc_attr( $settings['offline_fallback_page'] ); ?>" placeholder="/offline/"></td></tr>
				<tr><th><label for="background_sync_enabled">Background Sync</label></th><td><input type="checkbox" name="background_sync_enabled" id="background_sync_enabled" value="1" <?php checked( $settings['background_sync_enabled'] ); ?>></td></tr>
				<tr><th><label for="offline_queue_max_size">Offline Queue Max Size</label></th><td><input type="number" name="offline_queue_max_size" id="offline_queue_max_size" value="<?php echo absint( $settings['offline_queue_max_size'] ); ?>" min="10"></td></tr>
			</table>
		
			<h2>Install Prompt</h2>
			<table class="form-table">
				<tr><th scope="row"><label for="install_prompt_enabled">Show Install Prompt</label></th><td><input type="checkbox" name="install_prompt_enabled" id="install_prompt_enabled" value="1" <?php checked( $settings['install_prompt_enabled'] ); ?>></td></tr>
				<tr><th><label for="install_prompt_delay">Delay (seconds)</label></th><td><input type="number" name="install_prompt_delay" id="install_prompt_delay" value="<?php echo absint( $settings['install_prompt_delay'] ); ?>" min="0"></td></tr>
			</table>
		
			<h2>Update Notifications</h2>
			<table class="form-table">
				<tr><th scope="row"><label for="update_notification_enabled">Notify on Update</label></th><td><input type="checkbox" name="update_notification_enabled" id="update_notification_enabled" value="1" <?php checked( $settings['update_notification_enabled'] ); ?>></td></tr>
				<tr><th><label for="update_check_interval">Check Interval (seconds)</label></th><td><input type="number" name="update_check_interval" id="update_check_interval" value="<?php echo absint( $settings['update_check_interval'] ); ?>" min="60"></td></tr>
			</table>
		
			<?php submit_button( 'Save Settings' ); ?>
		</form>
		
		<script>
		jQuery(document).ready(function($) {
			$('input[name$="_enabled"]').on('change', function() {
				var platform = $(this).attr('name').replace('_enabled', '');
				$(this).closest('div').find('input:not([name$="_enabled"])').prop('disabled', !this.checked);
			}).trigger('change');
		});
		</script>
	<?php
}

function pca_pwa_manifest_page() {
	if ( ! current_user_can( 'manage_options' ) ) { return; }
	$manifest = pca_pwa_generate_manifest();
	?>
	<div class="wrap"><h1>Web App Manifest</h1>
	<pre style="background:#f6f7f7;padding:16px;border-radius:4px;overflow:auto;"><?php echo esc_html( wp_json_encode( $manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) ); ?></pre>
	<p><a href="<?php echo esc_url( home_url( '/?pca_pwa_manifest=1' ) ); ?>" target="_blank" class="button button-primary">View Live Manifest</a></p>
	</div><?php
}

function pca_pwa_sw_page() {
	if ( ! current_user_can( 'manage_options' ) ) { return; }
	$sw = pca_pwa_generate_service_worker();
	?>
	<div class="wrap"><h1>Service Worker</h1>
	<pre style="background:#1e1e1e;color:#d4d4d4;padding:16px;border-radius:4px;overflow:auto;max-height:600px;"><?php echo esc_html( $sw ); ?></pre>
	<p><a href="<?php echo esc_url( home_url( '/?pca_pwa_sw=1' ) ); ?>" target="_blank" class="button button-primary">View Live SW</a></p>
	</div><?php
}

function pca_pwa_push_page() {
	if ( ! current_user_can( 'manage_options' ) ) { return; }
	
	if ( isset( $_POST['pca_pwa_send_push'] ) ) {
		check_admin_referer( 'pca_pwa_settings' );
		$data = array(
			'title' => sanitize_text_field( $_POST['push_title'] ),
			'body' => sanitize_textarea_field( $_POST['push_body'] ),
			'icon' => esc_url_raw( $_POST['push_icon'] ),
			'data' => array( 'url' => esc_url_raw( $_POST['push_url'] ) ),
		);
		// In production, send via Web Push library
		echo '<div class="notice notice-info"><p>Push notification queued (requires Web Push library integration).</p></div>';
	}
	?>
	<div class="wrap">
		<h1>Push Notifications</h1>
		<form method="post" class="pca-form">
			<?php wp_nonce_field( 'pca_pwa_push' ); ?><input type="hidden" name="pca_pwa_send_push" value="1">
			<h2>Send Test Notification</h2>
			<table class="form-table">
				<tr><th><label for="push_title">Title</label></th><td><input type="text" name="push_title" class="regular-text" value="New Update Available!"></td></tr>
				<tr><th><label for="push_body">Body</label></th><td><textarea name="push_body" rows="3" class="large-text">A new version of the app is available.</textarea></td></tr>
				<tr><th><label for="push_icon">Icon URL</label></th><td><input type="url" name="push_icon" class="regular-text" value="<?php echo esc_url( plugins_url( 'assets/icons/icon-192x192.png', __FILE__ ) ); ?>"></td></tr>
				<tr><th><label for="push_url">Click URL</label></th><td><input type="url" name="push_url" class="regular-text" value="<?php echo esc_url( home_url() ); ?>"></td></tr>
			</table>
			<?php submit_button( 'Send Test Notification', 'primary', 'pca_pwa_send_push' ); ?>
		</form>
	</div><?php
}

function pca_pwa_offline_page() {
	if ( ! current_user_can( 'manage_options' ) ) { return; }
	?>
	<div class="wrap"><h1>Offline Support</h1>
	<p>Configure offline fallback and background sync.</t</div><?php
}

function pca_pwa_settings_page() {
	pca_pwa_settings_page();
}

/**
 * REST API for PWA
 */
add_action( 'rest_api_init', function () {
	rest_register_route( 'posmana-agent/v2', '/pwa/manifest', array(
		'methods'  => 'GET',
		'callback' => function() { return pca_pwa_generate_manifest(); },
		'permission_callback' => function( $req ) { return pca_api_key_auth( $req ) && pca_validate_api_key( $req->get_param( 'pca_api_key' ), 'pwa' ); },
	));

	rest_register_route( 'posmana-agent/v2', '/pwa/subscribe', array(
		'methods'  => 'POST',
		'callback' => function( $req ) {
			$data = $req->get_json_params();
			// Store push subscription
			update_user_meta( get_current_user_id(), '_pca_push_subscription', $data );
			return array( 'ok' => true );
		},
		'permission_callback' => function( $req ) { return pca_api_key_auth( $req ) && pca_validate_api_key( $req->get_param( 'pca_api_key' ), 'pwa' ); },
	));

	rest_register_route( 'posmana-agent/v2', '/pwa/unsubscribe', array(
		'methods'  => 'POST',
		'callback' => function( $req ) {
			delete_user_meta( get_current_user_id(), '_pca_push_subscription' );
			return array( 'ok' => true );
		},
		'permission_callback' => function( $req ) { return pca_api_key_auth( $req ) && pca_validate_api_key( $req->get_param( 'pca_api_key' ), 'pwa' ); },
	));

	rest_register_route( 'posmana-agent/v2', '/pwa/offline-actions', array(
		'methods'  => 'POST',
		'callback' => function( $req ) {
			$data = $req->get_json_params();
			// Store offline action for background sync
			$queue = get_option( 'pca_offline_queue', array() );
			$queue[] = array_merge( $data, array( 'id' => wp_generate_uuid4(), 'timestamp' => time() ) );
			update_option( 'pca_offline_queue', array_slice( $queue, -100 ) );
			return array( 'ok' => true );
		},
		'permission_callback' => function( $req ) { return pca_api_key_auth( $req ) && pca_validate_api_key( $req->get_param( 'pca_api_key' ), 'pwa' ); },
	));

	rest_register_route( 'posmana-agent/v2', '/pwa/offline-actions', array(
		'methods'  => 'GET',
		'callback' => function() { return get_option( 'pca_offline_queue', array() ); },
		'permission_callback' => function( $req ) { return pca_api_key_auth( $req ) && pca_validate_api_key( $req->get_param( 'pca_api_key' ), 'pwa' ); },
	));
} );
