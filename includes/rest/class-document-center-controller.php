<?php
/**
 * Document Center REST controller.
 *
 * @package Digitalizat360\POSToolkit\Rest
 */

namespace Digitalizat360\Rest;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use Digitalizat360\Admin\DocumentCenterQuery;
use Digitalizat360\Sources\WooCommerce\WooCommerceOrderSource;
use WP_REST_Request;
use WP_REST_Server;

/**
 * Exposes the HPOS-compatible order listing used by Centro Documental PRO.
 */
final class DocumentCenterController {

	public const REST_NAMESPACE = 'digitalizat360/v1';

	private const REST_ROUTE = '/document-center/orders';

	private DocumentCenterQuery $query;

	private WooCommerceOrderSource $order_source;

	public function __construct(
		DocumentCenterQuery $query,
		WooCommerceOrderSource $order_source
	) {
		$this->query = $query;
		$this->order_source = $order_source;

		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
	}

	public function register_routes(): void {
		register_rest_route(
			self::REST_NAMESPACE,
			self::REST_ROUTE,
			array(
				'methods' => WP_REST_Server::READABLE,
				'callback' => array( $this, 'get_orders' ),
				'permission_callback' => array( $this, 'can_access' ),
				'args' => $this->get_args(),
			)
		);
	}

	public function can_access(): bool {
		return $this->order_source->current_user_can_manage_documents();
	}

	/**
	 * @return mixed
	 */
	public function get_orders( WP_REST_Request $request ) {
		$result = $this->query->query(
			array(
				'page' => $request->get_param( 'page' ),
				'per_page' => $request->get_param( 'per_page' ),
				'search' => $request->get_param( 's' ),
				'status' => $request->get_param( 'status' ),
				'date_from' => $request->get_param( 'date_from' ),
				'date_to' => $request->get_param( 'date_to' ),
				'orderby' => $request->get_param( 'orderby' ),
				'order' => $request->get_param( 'order' ),
			)
		);

		return is_wp_error( $result ) ? $result : rest_ensure_response( $result );
	}

	/**
	 * @return array<string,array<string,mixed>>
	 */
	private function get_args(): array {
		return array(
			'page' => array(
				'default' => 1,
				'sanitize_callback' => 'absint',
			),
			'per_page' => array(
				'default' => 20,
				'sanitize_callback' => 'absint',
			),
			's' => array(
				'default' => '',
				'sanitize_callback' => 'sanitize_text_field',
			),
			'status' => array(
				'default' => '',
				'sanitize_callback' => 'sanitize_key',
			),
			'date_from' => array(
				'default' => '',
				'sanitize_callback' => 'sanitize_text_field',
			),
			'date_to' => array(
				'default' => '',
				'sanitize_callback' => 'sanitize_text_field',
			),
			'orderby' => array(
				'default' => 'date',
				'sanitize_callback' => 'sanitize_key',
			),
			'order' => array(
				'default' => 'desc',
				'sanitize_callback' => 'sanitize_key',
			),
		);
	}
}
