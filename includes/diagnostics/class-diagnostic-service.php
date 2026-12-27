<?php
/**
 * Technical diagnostics service.
 *
 * @package Digitalizat360\POSToolkit\Diagnostics
 */

namespace Digitalizat360\Diagnostics;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use Digitalizat360\Fiscal\FiscalIntegrationRegistry;
use Digitalizat360\Providers\WpOvernight\WpOvernightInvoiceProvider;
use Throwable;

/**
 * Collects read-only health information using public WordPress/WooCommerce APIs.
 */
final class DiagnosticService {

	private const MINIMUM_WORDPRESS_VERSION = '6.4';
	private const MINIMUM_PHP_VERSION = '8.1';

	private FiscalIntegrationRegistry $fiscal_registry;

	public function __construct( FiscalIntegrationRegistry $fiscal_registry ) {
		$this->fiscal_registry = $fiscal_registry;
	}

	/**
	 * @return array<string,mixed>
	 */
	public function report(): array {
		$categories = array(
			$this->platform_category(),
			$this->vitepos_category(),
			$this->documents_category(),
			$this->communication_category(),
			$this->permissions_category(),
			$this->routes_category(),
			$this->logs_category(),
			$this->compatibility_category(),
		);

		$checks = array();
		foreach ( $categories as $category ) {
			foreach ( $category['checks'] as $check ) {
				$checks[] = $check;
			}
		}

		return array(
			'generated_at' => gmdate( 'c' ),
			'summary'      => $this->summarize( $checks ),
			'categories'   => $categories,
		);
	}

	/**
	 * @return array<string,mixed>
	 */
	private function platform_category(): array {
		$wordpress_version = function_exists( 'get_bloginfo' ) ? (string) get_bloginfo( 'version' ) : '';
		$woocommerce_version = defined( 'WC_VERSION' ) ? (string) WC_VERSION : '';
		$woocommerce_ready = class_exists( 'WooCommerce' ) || function_exists( 'WC' ) || '' !== $woocommerce_version;

		$checks = array(
			$this->check(
				'wordpress',
				__( 'WordPress', 'd360-pos-documents' ),
				'' !== $wordpress_version && version_compare( $wordpress_version, self::MINIMUM_WORDPRESS_VERSION, '>=' ) ? 'good' : 'warning',
				'' !== $wordpress_version ? $wordpress_version : __( 'Not detected', 'd360-pos-documents' ),
				__( 'Documents requires WordPress 6.4 or later.', 'd360-pos-documents' )
			),
			$this->check(
				'php',
				__( 'PHP', 'd360-pos-documents' ),
				version_compare( PHP_VERSION, self::MINIMUM_PHP_VERSION, '>=' ) ? 'good' : 'error',
				PHP_VERSION,
				__( 'Documents requires PHP 8.1 or later.', 'd360-pos-documents' )
			),
			$this->check(
				'woocommerce',
				__( 'WooCommerce', 'd360-pos-documents' ),
				$woocommerce_ready ? 'good' : 'error',
				$woocommerce_ready ? ( '' !== $woocommerce_version ? $woocommerce_version : __( 'Active', 'd360-pos-documents' ) ) : __( 'Not available', 'd360-pos-documents' ),
				$woocommerce_ready
					? __( 'The WooCommerce API is available.', 'd360-pos-documents' )
					: __( 'WooCommerce is required to use D360 POS Documents.', 'd360-pos-documents' )
			),
		);

		$checks[] = $this->hpos_check( $woocommerce_ready );

		return $this->category(
			'platform',
			__( 'Platform', 'd360-pos-documents' ),
			__( 'Base versions and order storage.', 'd360-pos-documents' ),
			$checks
		);
	}

	/**
	 * @return array<string,mixed>
	 */
	private function hpos_check( bool $woocommerce_ready ): array {
		if ( ! $woocommerce_ready ) {
			return $this->check(
				'hpos',
				__( 'HPOS', 'd360-pos-documents' ),
				'warning',
				__( 'Not checked', 'd360-pos-documents' ),
				__( 'Activate WooCommerce to check the order storage.', 'd360-pos-documents' )
			);
		}

		$class = '\\Automattic\\WooCommerce\\Utilities\\OrderUtil';
		if ( class_exists( $class ) && is_callable( array( $class, 'custom_orders_table_usage_is_enabled' ) ) ) {
			$enabled = (bool) $class::custom_orders_table_usage_is_enabled();
			return $this->check(
				'hpos',
				__( 'HPOS', 'd360-pos-documents' ),
				'good',
				$enabled ? __( 'Active', 'd360-pos-documents' ) : __( 'Classic mode', 'd360-pos-documents' ),
				$enabled
					? __( 'WooCommerce uses High Performance Order Storage.', 'd360-pos-documents' )
					: __( 'Documents is also compatible with the classic order storage.', 'd360-pos-documents' )
			);
		}

		return $this->check(
			'hpos',
			__( 'HPOS', 'd360-pos-documents' ),
			'warning',
			__( 'Cannot be verified', 'd360-pos-documents' ),
			__( 'The public WooCommerce utility to check HPOS is not available.', 'd360-pos-documents' )
		);
	}

	/**
	 * @return array<string,mixed>
	 */
	private function vitepos_category(): array {
		$plugins = $this->installed_plugins();
		$found = array();

		foreach ( $plugins as $plugin_file => $plugin_data ) {
			$normalized = strtolower( (string) $plugin_file );
			if ( ! str_starts_with( $normalized, 'vitepos/' ) && ! str_starts_with( $normalized, 'vitepos-lite/' ) ) {
				continue;
			}

			if ( ! $this->is_plugin_active( (string) $plugin_file ) ) {
				continue;
			}

			$edition = str_starts_with( $normalized, 'vitepos-lite/' ) ? 'Lite' : 'Pro';
			$version = sanitize_text_field( (string) ( $plugin_data['Version'] ?? '' ) );
			$found[] = trim( $edition . ( '' !== $version ? ' ' . $version : '' ) );
		}

		$active = ! empty( $found );
		$checks = array(
			$this->check(
				'vitepos',
				__( 'VitePOS', 'd360-pos-documents' ),
				$active ? 'good' : 'warning',
				$active ? implode( ' + ', $found ) : __( 'Not detected', 'd360-pos-documents' ),
				$active
					? __( 'An active VitePOS edition was detected.', 'd360-pos-documents' )
					: __( 'Documents can load in WooCommerce, but point of sale actions require VitePOS Lite or Pro.', 'd360-pos-documents' )
			),
			$this->check(
				'vitepos_bridge',
				__( 'Document bridge', 'd360-pos-documents' ),
				class_exists( 'D360_VitePOS_Bridge', false ) ? 'good' : 'error',
				class_exists( 'D360_VitePOS_Bridge', false ) ? __( 'Loaded', 'd360-pos-documents' ) : __( 'Not loaded', 'd360-pos-documents' ),
				__( 'Adds the invoice and the Document Center without changing the internal VitePOS bundles.', 'd360-pos-documents' )
			),
		);

		return $this->category(
			'vitepos',
			__( 'VitePOS', 'd360-pos-documents' ),
			__( 'Detection of the point of sale and the document bridge.', 'd360-pos-documents' ),
			$checks
		);
	}

	/**
	 * @return array<string,mixed>
	 */
	private function documents_category(): array {
		$provider = new WpOvernightInvoiceProvider();
		$pdf_available = $provider->is_available();
		$materialize = $provider->can_materialize();

		$checks = array(
			$this->check(
				'pdf_invoices',
				__( 'PDF Invoices & Packing Slips', 'd360-pos-documents' ),
				$pdf_available ? 'good' : 'error',
				$pdf_available ? __( 'Available', 'd360-pos-documents' ) : __( 'Not available', 'd360-pos-documents' ),
				$pdf_available
					? __( 'The official PDF invoice provider responds correctly.', 'd360-pos-documents' )
					: __( 'Install or activate PDF Invoices & Packing Slips for WooCommerce to use PDF invoices.', 'd360-pos-documents' )
			),
			$this->check(
				'pdf_materialization',
				__( 'PDF files', 'd360-pos-documents' ),
				$materialize ? 'good' : 'warning',
				$materialize ? __( 'Can be prepared', 'd360-pos-documents' ) : __( 'Cannot be verified', 'd360-pos-documents' ),
				__( 'Needed to attach, download and send the document securely.', 'd360-pos-documents' )
			),
			$this->check(
				'document_engine',
				__( 'Document Engine', 'd360-pos-documents' ),
				class_exists( '\\Digitalizat360\\Platform\\Documents\\DocumentService', false ) ? 'good' : 'error',
				class_exists( '\\Digitalizat360\\Platform\\Documents\\DocumentService', false ) ? __( 'Loaded', 'd360-pos-documents' ) : __( 'Not loaded', 'd360-pos-documents' ),
				__( 'Single document engine used by the Documents actions.', 'd360-pos-documents' )
			),
			$this->check(
				'document_center',
				__( 'Document Center', 'd360-pos-documents' ),
				class_exists( '\\Digitalizat360\\Admin\\DocumentCenterPage', false ) ? 'good' : 'error',
				class_exists( '\\Digitalizat360\\Admin\\DocumentCenterPage', false ) ? __( 'Available', 'd360-pos-documents' ) : __( 'Not available', 'd360-pos-documents' ),
				__( 'The document administration interface is loaded.', 'd360-pos-documents' )
			),
		);

		return $this->category(
			'documents',
			__( 'Documents and PDF', 'd360-pos-documents' ),
			__( 'Document generation, storage and access.', 'd360-pos-documents' ),
			$checks
		);
	}

	/**
	 * @return array<string,mixed>
	 */
	private function communication_category(): array {
		$mail_ready = function_exists( 'wc_mail' ) && function_exists( 'wp_mail' );
		$smtp_plugin = $this->plugin_directory_active( 'wp-mail-smtp' );

		$checks = array(
			$this->check(
				'email',
				__( 'Email', 'd360-pos-documents' ),
				$mail_ready ? 'good' : 'error',
				$mail_ready ? __( 'API available', 'd360-pos-documents' ) : __( 'Not available', 'd360-pos-documents' ),
				$mail_ready
					? __( 'WooCommerce and WordPress can hand messages to the configured transport.', 'd360-pos-documents' )
					: __( 'The required email API is not available.', 'd360-pos-documents' )
			),
			$this->check(
				'smtp',
				__( 'WP Mail SMTP', 'd360-pos-documents' ),
				$smtp_plugin ? 'good' : 'info',
				$smtp_plugin ? __( 'Active', 'd360-pos-documents' ) : __( 'Optional', 'd360-pos-documents' ),
				$smtp_plugin
					? __( 'The SMTP plugin is active. Real authentication must be checked with its test email.', 'd360-pos-documents' )
					: __( 'Documents uses the WordPress transport; an SMTP plugin is not required if the server already delivers email correctly.', 'd360-pos-documents' )
			),
			$this->check(
				'whatsapp',
				__( 'WhatsApp', 'd360-pos-documents' ),
				class_exists( '\\Digitalizat360\\Channels\\WhatsApp\\WhatsAppChannel', false ) ? 'good' : 'error',
				class_exists( '\\Digitalizat360\\Channels\\WhatsApp\\WhatsAppChannel', false ) ? __( 'Available', 'd360-pos-documents' ) : __( 'Not available', 'd360-pos-documents' ),
				__( 'Click to Chat channel ready for assisted delivery.', 'd360-pos-documents' )
			),
		);

		return $this->category(
			'communication',
			__( 'Communication', 'd360-pos-documents' ),
			__( 'Email and document delivery channels.', 'd360-pos-documents' ),
			$checks
		);
	}

	/**
	 * @return array<string,mixed>
	 */
	private function permissions_category(): array {
		$manage_woocommerce = function_exists( 'current_user_can' ) && current_user_can( 'manage_woocommerce' );
		$pos_access = function_exists( 'current_user_can' ) && (
			current_user_can( 'pos-menu' )
			|| current_user_can( 'cashier-menu' )
			|| $manage_woocommerce
			|| current_user_can( 'manage_options' )
		);

		$upload_status = $this->upload_directory_check();

		return $this->category(
			'permissions',
			__( 'Permissions and files', 'd360-pos-documents' ),
			__( 'Administrative permissions and ability to work with temporary and document files.', 'd360-pos-documents' ),
			array(
				$this->check(
					'manage_woocommerce',
					__( 'WooCommerce permission', 'd360-pos-documents' ),
					$manage_woocommerce ? 'good' : 'error',
					$manage_woocommerce ? __( 'OK', 'd360-pos-documents' ) : __( 'Insufficient', 'd360-pos-documents' ),
					__( 'The Diagnostics Center and the document administration tools require manage_woocommerce.', 'd360-pos-documents' )
				),
				$this->check(
					'pos_permissions',
					__( 'Point of sale permissions', 'd360-pos-documents' ),
					$pos_access ? 'good' : 'warning',
					$pos_access ? __( 'Access allowed', 'd360-pos-documents' ) : __( 'Not detected', 'd360-pos-documents' ),
					__( 'The bridge accepts POS/cashier permissions and WooCommerce administrative permissions.', 'd360-pos-documents' )
				),
				$upload_status,
			)
		);
	}

	/**
	 * @return array<string,mixed>
	 */
	private function upload_directory_check(): array {
		if ( ! function_exists( 'wp_upload_dir' ) ) {
			return $this->check(
				'uploads',
				__( 'Uploads directory', 'd360-pos-documents' ),
				'warning',
				__( 'Cannot be verified', 'd360-pos-documents' ),
				__( 'WordPress did not provide the uploads directory information.', 'd360-pos-documents' )
			);
		}

		$uploads = wp_upload_dir( null, false );
		if ( ! empty( $uploads['error'] ) ) {
			return $this->check(
				'uploads',
				__( 'Uploads directory', 'd360-pos-documents' ),
				'error',
				__( 'With errors', 'd360-pos-documents' ),
				sanitize_text_field( (string) $uploads['error'] )
			);
		}

		$basedir = isset( $uploads['basedir'] ) ? (string) $uploads['basedir'] : '';
		$writable = '' !== $basedir && is_dir( $basedir ) && wp_is_writable( $basedir );

		return $this->check(
			'uploads',
			__( 'Uploads directory', 'd360-pos-documents' ),
			$writable ? 'good' : 'warning',
			$writable ? __( 'Writable', 'd360-pos-documents' ) : __( 'Review permissions', 'd360-pos-documents' ),
			__( 'Write access is checked without showing internal server paths.', 'd360-pos-documents' )
		);
	}

	/**
	 * @return array<string,mixed>
	 */
	private function routes_category(): array {
		$expected = array(
			'/digitalizat360/v1/document-center/orders' => __( 'Document Center list', 'd360-pos-documents' ),
			'/digitalizat360/v1/contexts/'              => __( 'Document actions', 'd360-pos-documents' ),
			'/digitalizat360/v1/invoice-url/'           => __( 'Invoice from VitePOS', 'd360-pos-documents' ),
			'/digitalizat360/v1/verifactu/order/'       => __( 'VERI*FACTU data', 'd360-pos-documents' ),
		);

		$routes = $this->registered_routes();
		$checks = array();

		foreach ( $expected as $prefix => $label ) {
			$registered = false;
			foreach ( $routes as $route ) {
				if ( str_starts_with( $route, $prefix ) || $route === rtrim( $prefix, '/' ) ) {
					$registered = true;
					break;
				}
			}

			$checks[] = $this->check(
				'routes_' . substr( md5( $prefix ), 0, 8 ),
				$label,
				$registered ? 'good' : 'warning',
				$registered ? __( 'Registered', 'd360-pos-documents' ) : __( 'Not found', 'd360-pos-documents' ),
				$registered
					? __( 'The expected REST route is registered.', 'd360-pos-documents' )
					: __( 'Refresh the permalinks and check for possible REST API blocks if the affected feature fails.', 'd360-pos-documents' )
			);
		}

		if ( empty( $routes ) ) {
			$checks = array(
				$this->check(
					'rest_api',
					__( 'REST API', 'd360-pos-documents' ),
					'warning',
					__( 'Cannot be verified', 'd360-pos-documents' ),
					__( 'The route registry could not be inspected in this request.', 'd360-pos-documents' )
				),
			);
		}

		return $this->category(
			'routes',
			__( 'Routes', 'd360-pos-documents' ),
			__( 'Availability of the REST routes used by Documents.', 'd360-pos-documents' ),
			$checks
		);
	}

	/**
	 * @return list<string>
	 */
	private function registered_routes(): array {
		if ( ! function_exists( 'rest_get_server' ) ) {
			return array();
		}

		try {
			$server = rest_get_server();
			if ( ! is_object( $server ) || ! is_callable( array( $server, 'get_routes' ) ) ) {
				return array();
			}
			$routes = $server->get_routes();
			return is_array( $routes ) ? array_map( 'strval', array_keys( $routes ) ) : array();
		} catch ( Throwable $throwable ) {
			return array();
		}
	}

	/**
	 * @return array<string,mixed>
	 */
	private function logs_category(): array {
		$logger_ready = function_exists( 'wc_get_logger' );
		$wp_debug = defined( 'WP_DEBUG' ) && WP_DEBUG;
		$wp_debug_log = defined( 'WP_DEBUG_LOG' ) && WP_DEBUG_LOG;

		return $this->category(
			'logs',
			__( 'Logs', 'd360-pos-documents' ),
			__( 'Availability of support traces without showing sensitive data.', 'd360-pos-documents' ),
			array(
				$this->check(
					'woocommerce_logger',
					__( 'WooCommerce logger', 'd360-pos-documents' ),
					$logger_ready ? 'good' : 'warning',
					$logger_ready ? __( 'Available', 'd360-pos-documents' ) : __( 'Not available', 'd360-pos-documents' ),
					__( 'Document actions use the digitalizat360-pos-toolkit source.', 'd360-pos-documents' )
				),
				$this->check(
					'wordpress_debug',
					__( 'WordPress debugging', 'd360-pos-documents' ),
					$wp_debug ? 'info' : 'good',
					$wp_debug ? ( $wp_debug_log ? __( 'On + log', 'd360-pos-documents' ) : __( 'On', 'd360-pos-documents' ) ) : __( 'Off', 'd360-pos-documents' ),
					$wp_debug
						? __( 'Useful temporarily for support; avoid keeping visible debugging on in production.', 'd360-pos-documents' )
						: __( 'Usual setting for a production site.', 'd360-pos-documents' )
				),
			)
		);
	}

	/**
	 * @return array<string,mixed>
	 */
	private function compatibility_category(): array {
		$checks = array(
			$this->check(
				'multisite',
				__( 'WordPress Multisite', 'd360-pos-documents' ),
				'info',
				function_exists( 'is_multisite' ) && is_multisite() ? __( 'Active', 'd360-pos-documents' ) : __( 'Single site', 'd360-pos-documents' ),
				__( 'Documents does not use direct SQL and works with the APIs of the current site.', 'd360-pos-documents' )
			),
		);

		foreach ( $this->fiscal_registry->all() as $integration ) {
			$status = sanitize_key( $integration->get_status() );
			$checks[] = $this->check(
				'fiscal_' . sanitize_key( $integration->get_id() ),
				$integration->get_label(),
				$integration->is_operational() ? 'info' : 'info',
				$status,
				$integration->is_operational()
					? __( 'Fiscal integration loaded. See its own screen for readiness and production blockers.', 'd360-pos-documents' )
					: __( 'Architecture present but with no fiscal operations enabled.', 'd360-pos-documents' )
			);
		}

		return $this->category(
			'compatibility',
			__( 'Compatibility', 'd360-pos-documents' ),
			__( 'General environment and optional integrations.', 'd360-pos-documents' ),
			$checks
		);
	}

	/**
	 * @return array<string,array<string,mixed>>
	 */
	private function installed_plugins(): array {
		if ( ! function_exists( 'get_plugins' ) && defined( 'ABSPATH' ) ) {
			$plugin_api = ABSPATH . 'wp-admin/includes/plugin.php';
			if ( is_file( $plugin_api ) ) {
				require_once $plugin_api;
			}
		}

		return function_exists( 'get_plugins' ) ? (array) get_plugins() : array();
	}

	private function plugin_directory_active( string $directory ): bool {
		foreach ( $this->installed_plugins() as $plugin_file => $plugin_data ) {
			if ( str_starts_with( strtolower( (string) $plugin_file ), strtolower( $directory ) . '/' ) && $this->is_plugin_active( (string) $plugin_file ) ) {
				return true;
			}
		}
		return false;
	}

	private function is_plugin_active( string $plugin_file ): bool {
		if ( function_exists( 'is_plugin_active' ) && is_plugin_active( $plugin_file ) ) {
			return true;
		}

		if ( function_exists( 'is_multisite' ) && is_multisite() && function_exists( 'is_plugin_active_for_network' ) && is_plugin_active_for_network( $plugin_file ) ) {
			return true;
		}

		if ( function_exists( 'get_option' ) ) {
			$active = (array) get_option( 'active_plugins', array() );
			if ( in_array( $plugin_file, $active, true ) ) {
				return true;
			}
		}

		if ( function_exists( 'get_site_option' ) ) {
			$network = (array) get_site_option( 'active_sitewide_plugins', array() );
			if ( isset( $network[ $plugin_file ] ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * @param list<array<string,mixed>> $checks Checks.
	 *
	 * @return array<string,mixed>
	 */
	private function summarize( array $checks ): array {
		$summary = array(
			'total'    => count( $checks ),
			'good'     => 0,
			'warning'  => 0,
			'error'    => 0,
			'info'     => 0,
			'health'   => 'good',
		);

		foreach ( $checks as $check ) {
			$status = (string) ( $check['status'] ?? 'info' );
			if ( isset( $summary[ $status ] ) ) {
				++$summary[ $status ];
			}
		}

		if ( $summary['error'] > 0 ) {
			$summary['health'] = 'error';
		} elseif ( $summary['warning'] > 0 ) {
			$summary['health'] = 'warning';
		}

		return $summary;
	}

	/**
	 * @param list<array<string,mixed>> $checks Checks.
	 *
	 * @return array<string,mixed>
	 */
	private function category( string $id, string $title, string $description, array $checks ): array {
		return array(
			'id'          => sanitize_key( $id ),
			'title'       => $title,
			'description' => $description,
			'checks'      => $checks,
		);
	}

	/**
	 * @return array<string,mixed>
	 */
	private function check( string $id, string $label, string $status, string $value, string $description ): array {
		$allowed = array( 'good', 'warning', 'error', 'info' );
		$status = in_array( $status, $allowed, true ) ? $status : 'info';

		return array(
			'id'          => sanitize_key( $id ),
			'label'       => $label,
			'status'      => $status,
			'value'       => $value,
			'description' => $description,
		);
	}
}
