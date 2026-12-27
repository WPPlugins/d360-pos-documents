<?php
/**
 * Authenticated VERI*FACTU read endpoint for the POS receipt.
 *
 * @package Digitalizat360\Rest
 */

namespace Digitalizat360\Rest;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use Digitalizat360\Integrations\Verifactu\VerifactuQrSvgGenerator;
use Digitalizat360\Integrations\Verifactu\VerifactuService;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

/**
 * Exposes only already-generated fiscal data to authenticated POS users.
 */
final class VerifactuController {

	private const REST_NAMESPACE = 'digitalizat360/v1';
	private const ROUTE = '/verifactu/order/(?P<order_id>\d+)';

	public function __construct( private VerifactuService $service, private VerifactuQrSvgGenerator $qr_generator ) {
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
	}

	public function register_routes(): void {
		register_rest_route(
			self::REST_NAMESPACE,
			self::ROUTE,
			array(
				'methods' => WP_REST_Server::READABLE,
				'callback' => array( $this, 'get_order_data' ),
				'permission_callback' => array( $this, 'can_access' ),
				'args' => array(
					'order_id' => array(
						'required' => true,
						'sanitize_callback' => 'absint',
						'validate_callback' => static fn ( $value ): bool => absint( $value ) > 0,
					),
				),
			)
		);
	}

	public function can_access(): bool {
		return is_user_logged_in() && (
			current_user_can( 'pos-menu' )
			|| current_user_can( 'cashier-menu' )
			|| current_user_can( 'manage_woocommerce' )
			|| current_user_can( 'manage_options' )
		);
	}

	/**
	 * @return WP_REST_Response|WP_Error
	 */
	public function get_order_data( WP_REST_Request $request ) {
		$order_id = absint( $request->get_param( 'order_id' ) );
		$data = $this->service->order_data( $order_id );
		if ( empty( $data['available'] ) ) {
			return new WP_Error( 'd360_vf_not_available', __( 'There is no VERI*FACTU record for this order.', 'd360-pos-documents' ), array( 'status' => 404 ) );
		}
		$response = array(
			'order_id' => $order_id,
			'invoice_type' => (string) $data['invoice_type'],
			'invoice_number' => (string) $data['invoice_number'],
			'invoice_date' => (string) $data['invoice_date'],
			'status' => (string) $data['status'],
			'environment' => (string) $data['environment'],
		);
		if ( 'F2' === (string) $data['invoice_type'] && ! empty( $data['qr_url'] ) ) {
			$svg = $this->qr_generator->svg( (string) $data['qr_url'], 34 );
			$response['qr_data_uri'] = 'data:image/svg+xml;base64,' . base64_encode( $svg );
			$response['verification_url'] = (string) $data['qr_url'];
		}
		return rest_ensure_response( $response );
	}
}
