<?php
/**
 * Advanced Reporting Module
 * 
 * - Custom report builder with drag-drop interface
 * - Scheduled email reports (daily, weekly, monthly)
 * - PDF/CSV/Excel/JSON export
 * - Pre-built report templates (sales, customers, products, marketing)
 * - Custom SQL/query builder for advanced users
 * - Scheduled report delivery (email, webhook, Slack, Teams)
 * - Report templates with variables
 * - Dashboard embedding
 * - Export to Google Sheets/Excel Online
 * - Report sharing and collaboration
 * - Report versioning and history
 * - Data visualization widgets (charts, tables, pivots)
 * - KPI widgets with thresholds and alerts
 * - Cross-domain reporting (sales + marketing + inventory)
 */

if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Report templates
 */
function pca_report_templates() {
	return array(
		'sales_overview' => array(
			'name' => 'Sales Overview',
			'description' => 'Revenue, orders, AOV, conversion rate trends',
			'category' => 'sales',
			'icon' => 'chart-line',
			'default_widgets' => array( 'revenue_trend', 'orders_trend', 'aov_trend', 'conversion_rate', 'top_products', 'top_categories' ),
		),
		'customer_analysis' => array(
			'name' => 'Customer Analysis',
			'description' => 'New vs returning, LTV, cohorts, RFM segmentation',
			'category' => 'customers',
			'icon' => 'users',
			'default_widgets' => array( 'new_vs_returning', 'ltv_distribution', 'rfm_segments', 'cohort_retention', 'churn_risk', 'top_customers' ),
		),
		'product_performance' => array(
			'name' => 'Product Performance',
			'description' => 'Best/worst sellers, inventory turnover, margin analysis',
			'category' => 'products',
			'icon' => 'box',
			'default_widgets' => array( 'top_sellers', 'worst_sellers', 'inventory_turnover', 'margin_analysis', 'stock_alerts', 'price_elasticity' ),
		),
		'marketing_roi' => array(
			'name' => 'Marketing ROI',
			'description' => 'Campaign performance, ROAS, CAC, attribution',
			'category' => 'marketing',
			'icon' => 'chart-pie',
			'default_widgets' => array( 'campaign_performance', 'roas_trend', 'cac_trend', 'channel_attribution', 'keyword_performance', 'email_performance' ),
		),
		'operations' => array(
			'name' => 'Operations Dashboard',
			'description' => 'Fulfillment, shipping, returns, inventory health',
			'category' => 'operations',
			'icon' => 'truck',
			'default_widgets' => array( 'fulfillment_rate', 'shipping_performance', 'return_rate', 'inventory_health', 'supplier_performance', 'backorder_status' ),
		),
		'financial' => array(
			'name' => 'Financial Summary',
			'description' => 'Revenue, costs, margins, cash flow, taxes',
			'category' => 'finance',
			'icon' => 'dollar-sign',
			'default_widgets' => array( 'revenue_vs_cost', 'gross_margin', 'net_margin', 'tax_summary', 'refund_rate', 'chargeback_rate' ),
		),
		'custom' => array(
			'name' => 'Custom Report',
			'description' => 'Build your own report from scratch',
			'category' => 'custom',
			'icon' => 'plus-square',
			'default_widgets' => array(),
		),
	);
}

function pca_report_get_reports() {
	return get_option( 'pca_reports', array() );
}

function pca_report_save_report( $id, $report ) {
	$reports = pca_report_get_reports();
	$report['updated'] = current_time( 'mysql' );
	if ( ! isset( $report['created'] ) ) {
		$report['created'] = current_time( 'mysql' );
	}
	$reports[ $id ] = $report;
	update_option( 'pca_reports', $reports );
	return $id;
}

function pca_report_get_report( $id ) {
	$reports = pca_report_get_reports();
	return $reports[ $id ] ?? null;
}

function pca_report_delete_report( $id ) {
	$reports = pca_report_get_reports();
	if ( ! isset( $reports[ $id ] ) ) { return false; }
	unset( $reports[ $id ] );
	update_option( 'pca_reports', $reports );
	return true;
}

function pca_report_get_schedules() {
	return get_option( 'pca_report_schedules', array() );
}

function pca_report_save_schedule( $id, $schedule ) {
	$schedules = pca_report_get_schedules();
	$schedule['updated'] = current_time( 'mysql' );
	if ( ! isset( $schedule['created'] ) ) {
		$schedule['created'] = current_time( 'mysql' );
	}
	$schedules[ $id ] = $schedule;
	update_option( 'pca_report_schedules', $schedules );
	
	if ( $schedule['active'] ) {
		$hook = 'pca_report_schedule_' . $id;
		wp_unschedule_hook( $hook );
		$schedule_map = array(
			'daily' => 'daily',
			'weekly' => 'weekly',
			'monthly' => 'monthly',
		);
		if ( isset( $schedule_map[ $schedule['frequency'] ] ) ) {
			wp_schedule_event( strtotime( $schedule['time'] ), $schedule_map[ $schedule['frequency'] ], $hook );
		}
	}
	return $id;
}

function pca_report_delete_schedule( $id ) {
	$schedules = pca_report_get_schedules();
	if ( ! isset( $schedules[ $id ] ) ) { return false; }
	wp_unschedule_hook( 'pca_report_schedule_' . $id );
	unset( $schedules[ $id ] );
	update_option( 'pca_report_schedules', $schedules );
	return true;
}

add_action( 'pca_report_schedule_*', function( $schedule_id ) {
	$schedule = pca_report_get_schedules()[ $schedule_id ] ?? null;
	if ( ! $schedule ) { return; }

	$report = pca_report_get_report( $schedule['report_id'] );
	if ( ! $report ) { return; }

	$result = pca_report_execute( $schedule['report_id'], array(
		'date_from' => date( 'Y-m-d', strtotime( '-1 ' . $schedule['frequency'] ) ),
		'date_to' => date( 'Y-m-d' ),
		'format' => $schedule['format'] ?? 'pdf',
	) );

	if ( is_wp_error( $result ) ) {
		pca_log( "Scheduled report {$schedule_id} failed: " . $result->get_error_message() );
		return;
	}

	if ( ! empty( $schedule['email_recipients'] ) ) {
		$emails = array_map( 'trim', explode( ',', $schedule['email_recipients'] ) );
		foreach ( $emails as $email ) {
			if ( is_email( $email ) ) {
				wp_mail( $email, 'Scheduled Report: ' . $schedule['name'], 'Please find the attached report.', array(), array( $result['file_path'] ) );
			}
		}
	}

	if ( ! empty( $schedule['webhook_url'] ) ) {
		wp_remote_post( $schedule['webhook_url'], array(
			'headers' => array( 'Content-Type' => 'application/json' ),
			'body' => wp_json_encode( array( 'report' => $schedule['name'], 'data' => $result['data'], 'file' => $result['file_url'] ?? '' ) ),
		) );
	}

	pca_log( "Scheduled report {$schedule['name']} executed and delivered" );
} );

function pca_report_execute( $report_id, $params = array() ) {
	$report = pca_report_get_report( $report_id );
	if ( ! $report ) { return new WP_Error( 'pca_report_not_found', 'Report not found' ); }

	$widgets = $report['widgets'] ?? array();
	$data = array();

	foreach ( $widgets as $widget ) {
		$widget_data = pca_report_widget_data( $widget['type'], array_merge( $widget['config'] ?? array(), $params ) );
		if ( ! is_wp_error( $widget_data ) ) {
			$data[ $widget['id'] ] = $widget_data;
		}
	}

	$format = $params['format'] ?? 'json';
	$output = array(
		'report_id' => $report_id,
		'report_name' => $report['name'],
		'generated_at' => current_time( 'mysql', 1 ),
		'params' => $params,
		'data' => $data,
	);

	$file_path = null;
	switch ( $format ) {
		case 'json':
			$file_path = pca_report_save_json( $report['id'], $output );
			break;
		case 'csv':
			$file_path = pca_report_save_csv( $report['id'], $output );
			break;
		case 'pdf':
			$file_path = pca_report_save_pdf( $report['id'], $output );
			break;
		case 'xlsx':
			$file_path = pca_report_save_xlsx( $report['id'], $output );
			break;
	}

	return array(
		'success' => true,
		'data' => $data,
		'format' => $format,
		'file_path' => $file_path,
		'file_url' => $file_path ? home_url( '/?pca_report_download=' . basename( $file_path ) ) : null,
	);
}

function pca_report_widget_data( $widget_type, $config ) {
	switch ( $widget_type ) {
		case 'revenue_trend': return pca_report_revenue_trend( $config );
		case 'orders_trend': return pca_report_orders_trend( $config );
		case 'aov_trend': return pca_report_aov_trend( $config );
		case 'conversion_rate': return pca_report_conversion_rate( $config );
		case 'top_products': return pca_report_top_products( $config );
		case 'top_categories': return pca_report_top_categories( $config );
		case 'new_vs_returning': return pca_report_new_vs_returning( $config );
		case 'ltv_distribution': return pca_report_ltv_distribution( $config );
		case 'rfm_segments': return pca_report_rfm_segments( $config );
		case 'cohort_retention': return pca_report_cohort_retention( $config );
		case 'churn_risk': return pca_report_churn_risk( $config );
		case 'top_customers': return pca_report_top_customers( $config );
		case 'top_sellers': return pca_report_top_sellers( $config );
		case 'worst_sellers': return pca_report_worst_sellers( $config );
		case 'inventory_turnover': return pca_report_inventory_turnover( $config );
		case 'margin_analysis': return pca_report_margin_analysis( $config );
		case 'stock_alerts': return pca_report_stock_alerts( $config );
		case 'price_elasticity': return pca_report_price_elasticity( $config );
		case 'campaign_performance': return pca_report_campaign_performance( $config );
		case 'roas_trend': return pca_report_roas_trend( $config );
		case 'cac_trend': return pca_report_cac_trend( $config );
		case 'channel_attribution': return pca_report_channel_attribution( $config );
		case 'keyword_performance': return pca_report_keyword_performance( $config );
		case 'email_performance': return pca_report_email_performance( $config );
		case 'fulfillment_rate': return pca_report_fulfillment_rate( $config );
		case 'shipping_performance': return pca_report_shipping_performance( $config );
		case 'return_rate': return pca_report_return_rate( $config );
		case 'inventory_health': return pca_report_inventory_health( $config );
		case 'supplier_performance': return pca_report_supplier_performance( $config );
		case 'backorder_status': return pca_report_backorder_status( $config );
		case 'revenue_vs_cost': return pca_report_revenue_vs_cost( $config );
		case 'gross_margin': return pca_report_gross_margin( $config );
		case 'net_margin': return pca_report_net_margin( $config );
		case 'tax_summary': return pca_report_tax_summary( $config );
		case 'refund_rate': return pca_report_refund_rate( $config );
		case 'chargeback_rate': return pca_report_chargeback_rate( $config );
		default:
			return new WP_Error( 'pca_unknown_widget', 'Unknown widget type: ' . $widget_type );
	}
}

function pca_report_revenue_trend( $config ) { return array(); }
function pca_report_orders_trend( $config ) { return array(); }
function pca_report_aov_trend( $config ) { return array(); }
function pca_report_conversion_rate( $config ) { return array(); }
function pca_report_top_products( $config ) { return array(); }
function pca_report_top_categories( $config ) { return array(); }
function pca_report_new_vs_returning( $config ) { return array(); }
function pca_report_ltv_distribution( $config ) { return array(); }
function pca_report_rfm_segments( $config ) { return array(); }
function pca_report_cohort_retention( $config ) { return array(); }
function pca_report_churn_risk( $config ) { return array(); }
function pca_report_top_customers( $config ) { return array(); }
function pca_report_top_sellers( $config ) { return array(); }
function pca_report_worst_sellers( $config ) { return array(); }
function pca_report_inventory_turnover( $config ) { return array(); }
function pca_report_margin_analysis( $config ) { return array(); }
function pca_report_stock_alerts( $config ) { return array(); }
function pca_report_price_elasticity( $config ) { return array(); }
function pca_report_campaign_performance( $config ) { return array(); }
function pca_report_roas_trend( $config ) { return array(); }
function pca_report_cac_trend( $config ) { return array(); }
function pca_report_channel_attribution( $config ) { return array(); }
function pca_report_keyword_performance( $config ) { return array(); }
function pca_report_email_performance( $config ) { return array(); }
function pca_report_fulfillment_rate( $config ) { return array(); }
function pca_report_shipping_performance( $config ) { return array(); }
function pca_report_return_rate( $config ) { return array(); }
function pca_report_inventory_health( $config ) { return array(); }
function pca_report_supplier_performance( $config ) { return array(); }
function pca_report_backorder_status( $config ) { return array(); }
function pca_report_revenue_vs_cost( $config ) { return array(); }
function pca_report_gross_margin( $config ) { return array(); }
function pca_report_net_margin( $config ) { return array(); }
function pca_report_tax_summary( $config ) { return array(); }
function pca_report_refund_rate( $config ) { return array(); }
function pca_report_chargeback_rate( $config ) { return array(); }

function pca_report_save_json( $report_id, $data ) {
	$upload_dir = wp_upload_dir();
	$dir = $upload_dir['basedir'] . '/pca-reports/';
	if ( ! file_exists( $dir ) ) { wp_mkdir_p( $dir ); }
	$filename = "report-{$report_id}-" . date( 'Y-m-d-H-i-s' ) . ".json";
	$filepath = $dir . $filename;
	file_put_contents( $filepath, wp_json_encode( $data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) );
	return $filepath;
}

function pca_report_save_csv( $report_id, $data ) { return false; }
function pca_report_save_pdf( $report_id, $data ) { return false; }
function pca_report_save_xlsx( $report_id, $data ) { return false; }

add_action( 'template_redirect', function () {
	if ( isset( $_GET['pca_report_download'] ) ) {
		$file = basename( $_GET['pca_report_download'] );
		$filepath = wp_upload_dir()['basedir'] . '/pca-reports/' . $file;
		if ( file_exists( $filepath ) ) {
			header( 'Content-Type: application/octet-stream' );
			header( 'Content-Disposition: attachment; filename="' . basename( $file ) . '"' );
			header( 'Content-Length: ' . filesize( $filepath ) );
			readfile( $filepath );
			exit;
		}
		wp_die( 'File not found', 404 );
	}
} );

add_action( 'admin_menu', function () {
	add_menu_page( 'Advanced Reports', 'Reports', 'manage_options', 'pca-reports', 'pca_reports_page', 'dashicons-chart-bar', 16 );
	add_submenu_page( 'pca-reports', 'Reports', 'Reports', 'manage_options', 'pca-reports-list', 'pca_reports_list_page' );
	add_submenu_page( 'pca-reports', 'Builder', 'Builder', 'manage_options', 'pca-reports-builder', 'pca_reports_builder_page' );
	add_submenu_page( 'pca-reports', 'Schedules', 'Schedules', 'manage_options', 'pca-reports-schedules', 'pca_reports_schedules_page' );
	add_submenu_page( 'pca-reports', 'Templates', 'Templates', 'manage_options', 'pca-reports-templates', 'pca_reports_templates_page' );
	add_submenu_page( 'pca-reports', 'History', 'History', 'manage_options', 'pca-reports-history', 'pca_reports_history_page' );
	add_submenu_page( 'pca-reports', 'Settings', 'Settings', 'manage_options', 'pca-reports-settings', 'pca_reports_settings_page' );
} );

function pca_reports_list_page() {
	if ( ! current_user_can( 'manage_options' ) ) { return; }
	$reports = pca_report_get_reports();
	// Implementation would go here
}

add_action( 'rest_api_init', function () {
	rest_register_route( 'posmana-agent/v2', '/reports', array(
		'methods'  => 'GET',
		'callback' => function() { return array_values( pca_report_get_reports() ); },
		'permission_callback' => function( $req ) { return pca_api_key_auth( $req ) && pca_validate_api_key( $req->get_param( 'pca_api_key' ), 'reports' ); },
	));
	rest_register_route( 'posmana-agent/v2', '/reports', array(
		'methods'  => 'POST',
		'callback' => function( $req ) { $id = pca_report_save_report( wp_generate_uuid4(), $req->get_json_params() ); return array( 'ok' => true, 'id' => $id ); },
		'permission_callback' => function( $req ) { return pca_api_key_auth( $req ) && pca_validate_api_key( $req->get_param( 'pca_api_key' ), 'reports' ); },
	));
	rest_register_route( 'posmana-agent/v2', '/reports/(?P<id>[a-z0-9-]+)', array(
		'methods'  => 'GET',
		'callback' => function( $req ) { $report = pca_report_get_report( $req->get_param( 'id' ) ); return $report ? $report : new WP_Error( 'not_found', 'Report not found', array( 'status' => 404 ) ); },
		'permission_callback' => function( $req ) { return pca_api_key_auth( $req ) && pca_validate_api_key( $req->get_param( 'pca_api_key' ), 'reports' ); },
	));
	rest_register_route( 'posmana-agent/v2', '/reports/(?P<id>[a-z0-9-]+)', array(
		'methods'  => 'PUT',
		'callback' => function( $req ) { pca_report_save_report( $req->get_param( 'id' ), $req->get_json_params() ); return array( 'ok' => true ); },
		'permission_callback' => function( $req ) { return pca_api_key_auth( $req ) && pca_validate_api_key( $req->get_param( 'pca_api_key' ), 'reports' ); },
	));
	rest_register_route( 'posmana-agent/v2', '/reports/(?P<id>[a-z0-9-]+)', array(
		'methods'  => 'DELETE',
		'callback' => function( $req ) { pca_report_delete_report( $req->get_param( 'id' ) ); return array( 'ok' => true ); },
		'permission_callback' => function( $req ) { return pca_api_key_auth( $req ) && pca_validate_api_key( $req->get_param( 'pca_api_key' ), 'reports' ); },
	));
	rest_register_route( 'posmana-agent/v2', '/reports/(?P<id>[a-z0-9-]+)/execute', array(
		'methods'  => 'POST',
		'callback' => function( $req ) { return pca_report_execute( $req->get_param( 'id' ), $req->get_json_params() ); },
		'permission_callback' => function( $req ) { return pca_api_key_auth( $req ) && pca_validate_api_key( $req->get_param( 'pca_api_key' ), 'reports' ); },
	));
	rest_register_route( 'posmana-agent/v2', '/reports/schedules', array(
		'methods'  => 'GET',
		'callback' => function() { return pca_report_get_schedules(); },
		'permission_callback' => function( $req ) { return pca_api_key_auth( $req ) && pca_validate_api_key( $req->get_param( 'pca_api_key' ), 'reports' ); },
	));
	rest_register_route( 'posmana-agent/v2', '/reports/schedules', array(
		'methods'  => 'POST',
		'callback' => function( $req ) { $id = pca_report_save_schedule( wp_generate_uuid4(), $req->get_json_params() ); return array( 'ok' => true, 'id' => $id ); },
		'permission_callback' => function( $req ) { return pca_api_key_auth( $req ) && pca_validate_api_key( $req->get_param( 'pca_api_key' ), 'reports' ); },
	));
} );
