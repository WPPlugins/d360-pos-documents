<?php
/**
 * Document actions REST controller.
 *
 * @package Digitalizat360\Rest
 */

namespace Digitalizat360\Rest;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use Digitalizat360\Platform\Documents\DocumentActionRequest;
use Digitalizat360\Platform\Documents\DocumentActionService;
use Digitalizat360\Platform\Documents\DocumentCapabilityService;
use Digitalizat360\Platform\Documents\DocumentRequest;
use Digitalizat360\Sources\WooCommerce\WooCommerceOrderSource;
use InvalidArgumentException;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

/**
 * Exposes generic document action endpoints.
 */
final class DocumentActionsController {

	public const REST_NAMESPACE = 'digitalizat360/v1';

	private const REST_ROUTE =
		'/contexts/(?P<context_type>[a-zA-Z0-9_-]+)'
		. '/(?P<context_id>\d+)'
		. '/documents/(?P<document_type>[a-zA-Z0-9_-]+)'
		. '/actions';

	private DocumentActionService $action_service;

	private DocumentCapabilityService $capability_service;

	private WooCommerceOrderSource $order_source;

	public function __construct(
		DocumentActionService $action_service,
		DocumentCapabilityService $capability_service,
		WooCommerceOrderSource $order_source
	) {
		$this->action_service = $action_service;
		$this->capability_service = $capability_service;
		$this->order_source = $order_source;

		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
	}

	public function register_routes(): void {
		register_rest_route(
			self::REST_NAMESPACE,
			self::REST_ROUTE,
			array(
				array(
					'methods' => WP_REST_Server::READABLE,
					'callback' => array( $this, 'get_actions' ),
					'permission_callback' => array( $this, 'can_access_documents' ),
					'args' => $this->get_route_args(),
				),
				array(
					'methods' => WP_REST_Server::CREATABLE,
					'callback' => array( $this, 'execute_action' ),
					'permission_callback' => array( $this, 'can_access_documents' ),
					'args' => $this->get_route_args(),
				),
			)
		);
	}

	public function can_access_documents(): bool {
		return $this->order_source->current_user_can_manage_documents();
	}

	/**
	 * Returns document actions and Document Center defaults.
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	public function get_actions( WP_REST_Request $request ) {
		$document_request = $this->create_document_request( $request );

		if ( is_wp_error( $document_request ) ) {
			return $document_request;
		}

		$capabilities = $this->capability_service->get_capabilities( $document_request );

		if ( is_wp_error( $capabilities ) ) {
			return $capabilities;
		}

		return rest_ensure_response( $capabilities );
	}

	/**
	 * Executes a document action.
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	public function execute_action( WP_REST_Request $request ) {
		$document_request = $this->create_document_request( $request );

		if ( is_wp_error( $document_request ) ) {
			return $document_request;
		}

		$payload = $request->get_json_params();
		$payload = is_array( $payload ) ? $payload : array();
		$options = isset( $payload['options'] ) && is_array( $payload['options'] )
			? $this->sanitize_options( $payload['options'] )
			: array();

		try {
			$action_request = new DocumentActionRequest(
				$document_request,
				sanitize_key( (string) ( $payload['action'] ?? '' ) ),
				sanitize_key( (string) ( $payload['channel'] ?? '' ) ),
				$options,
				get_current_user_id(),
				sanitize_text_field( (string) ( $payload['idempotency_key'] ?? '' ) )
			);
		} catch ( InvalidArgumentException $exception ) {
			return new WP_Error(
				'd360_invalid_action_request',
				__( 'The delivery request is not valid.', 'd360-pos-documents' ),
				array(
					'status' => 400,
					'detail' => $exception->getMessage(),
				)
			);
		}

		$result = $this->action_service->execute( $action_request );

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return rest_ensure_response( $result->to_array() );
	}

	/**
	 * @return array<string,array<string,mixed>>
	 */
	private function get_route_args(): array {
		return array(
			'context_type' => array(
				'required' => true,
				'sanitize_callback' => 'sanitize_key',
			),
			'context_id' => array(
				'required' => true,
				'sanitize_callback' => 'absint',
				'validate_callback' => static function ( $value ): bool {
					return absint( $value ) > 0;
				},
			),
			'document_type' => array(
				'required' => true,
				'sanitize_callback' => 'sanitize_key',
			),
		);
	}

	/**
	 * Accepts only destination fields. URLs, messages and file paths are never client-controlled.
	 *
	 * @param array<string,mixed> $options Raw action options.
	 *
	 * @return array<string,mixed>
	 */
	private function sanitize_options( array $options ): array {
		return array(
			'use_context_recipient' => filter_var(
				$options['use_context_recipient'] ?? false,
				FILTER_VALIDATE_BOOLEAN
			),
			'recipient' => sanitize_email( (string) ( $options['recipient'] ?? '' ) ),
			'use_context_phone' => filter_var(
				$options['use_context_phone'] ?? false,
				FILTER_VALIDATE_BOOLEAN
			),
			'phone' => sanitize_text_field( (string) ( $options['phone'] ?? '' ) ),
		);
	}

	/**
	 * @return DocumentRequest|WP_Error
	 */
	private function create_document_request( WP_REST_Request $request ) {
		$context_type = sanitize_key( (string) $request->get_param( 'context_type' ) );
		$context_id = absint( $request->get_param( 'context_id' ) );
		$document = sanitize_key( (string) $request->get_param( 'document_type' ) );

		if ( WooCommerceOrderSource::CONTEXT_TYPE !== $context_type || 'invoice' !== $document ) {
			return new WP_Error(
				'd360_unsupported_document_context',
				__( 'The combination of source and document is not available.', 'd360-pos-documents' ),
				array( 'status' => 400 )
			);
		}

		try {
			return new DocumentRequest( $context_type, $context_id, $document, 'pdf' );
		} catch ( InvalidArgumentException $exception ) {
			return new WP_Error(
				'd360_invalid_document_request',
				__( 'The document request is not valid.', 'd360-pos-documents' ),
				array(
					'status' => 400,
					'detail' => $exception->getMessage(),
				)
			);
		}
	}
}
