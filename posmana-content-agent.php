<?php
/**
 * Plugin Name: SI Content & Commerce Agent
 * Description: White-label content agent: RSS/X import, SI enrichment, merchant research, MCP price suggestions and Yoast SEO. All endpoints and credentials are configured by the site owner; nothing is bundled.
 * Version: 0.1.0
 * Requires at least: 6.2
 * Requires PHP: 8.1
 * Text Domain: posmana-content-agent
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'PCA_VERSION', '0.1.0' );
define( 'PCA_FILE', __FILE__ );
define( 'PCA_DIR', plugin_dir_path( __FILE__ ) );
define( 'PCA_URL', plugin_dir_url( __FILE__ ) );

require_once PCA_DIR . 'includes/helpers.php';
require_once PCA_DIR . 'includes/feeds.php';
require_once PCA_DIR . 'includes/x-feeds.php';
require_once PCA_DIR . 'includes/pricing.php';
require_once PCA_DIR . 'includes/seo.php';
require_once PCA_DIR . 'includes/ai.php';
require_once PCA_DIR . 'includes/research.php';
require_once PCA_DIR . 'includes/merchant.php';
require_once PCA_DIR . 'includes/privacy.php';
require_once PCA_DIR . 'includes/growth.php';
require_once PCA_DIR . 'includes/legal.php';
require_once PCA_DIR . 'includes/rest.php';
require_once PCA_DIR . 'includes/woocommerce.php';
require_once PCA_DIR . 'includes/merchant-center-api.php';
require_once PCA_DIR . 'includes/import-export.php';
require_once PCA_DIR . 'includes/dashboard-widget.php';
require_once PCA_DIR . 'includes/performance.php';
require_once PCA_DIR . 'includes/multisite.php';
require_once PCA_DIR . 'includes/api-v2.php';
require_once PCA_DIR . 'includes/ai-content.php';
require_once PCA_DIR . 'includes/analytics.php';
require_once PCA_DIR . 'includes/calendar.php';
require_once PCA_DIR . 'includes/ab-testing.php';
require_once PCA_DIR . 'includes/white-label.php';
require_once PCA_DIR . 'includes/i18n.php';
require_once PCA_DIR . 'includes/email-marketing.php';
require_once PCA_DIR . 'includes/social-publish.php';
require_once PCA_DIR . 'includes/advanced-seo.php';
require_once PCA_DIR . 'includes/customer-segmentation.php';
require_once PCA_DIR . 'includes/security-compliance.php';
require_once PCA_DIR . 'includes/ai-embeddings.php';
require_once PCA_DIR . 'includes/marketplace-integrations.php';
require_once PCA_DIR . 'includes/subscription-management.php';
require_once PCA_DIR . 'includes/b2b-wholesale.php';
require_once PCA_DIR . 'includes/graphql-api.php';
require_once PCA_DIR . 'includes/advanced-webhooks.php';
require_once PCA_DIR . 'includes/workflow-engine.php';
require_once PCA_DIR . 'includes/promotions-loyalty.php';
require_once PCA_DIR . 'includes/realtime-analytics.php';
require_once PCA_DIR . 'includes/page-builder.php';
require_once PCA_DIR . 'includes/advanced-search.php';
require_once PCA_DIR . 'includes/mobile-pwa.php';
require_once PCA_DIR . 'includes/advanced-reporting.php';
require_once PCA_DIR . 'includes/realtime-collaboration.php';
require_once PCA_DIR . 'includes/page-builder.php';
require_once PCA_DIR . 'includes/inventory-warehouse.php';
require_once PCA_DIR . 'includes/advanced-search.php';
require_once PCA_DIR . 'includes/marketplace-multivendor.php';
require_once PCA_DIR . 'includes/advanced-security.php';
require_once PCA_DIR . 'includes/mobile-pwa.php';
require_once PCA_DIR . 'includes/bootstrap.php';

if ( is_admin() ) {
	require_once PCA_DIR . 'includes/admin.php';
}
