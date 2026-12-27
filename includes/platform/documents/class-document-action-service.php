<?php
/**
 * Document action service.
 *
 * @package Digitalizat360\Platform\Documents
 */

namespace Digitalizat360\Platform\Documents;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use Digitalizat360\Audit\DocumentAudit;
use Digitalizat360\Sources\WooCommerce\WooCommerceOrderSource;
use Throwable;
use WP_Error;

/**
 * Orchestrates registered document channels.
 */
final class DocumentActionService {

	private const LOCK_TTL = 30;

	private DocumentService $document_service;

	private WooCommerceOrderSource $order_source;

	private DocumentChannelRegistry $channel_registry;

	private DocumentAudit $audit;

	public function __construct(
		DocumentService $document_service,
		WooCommerceOrderSource $order_source,
		DocumentChannelRegistry $channel_registry,
		DocumentAudit $audit
	) {
		$this->document_service = $document_service;
		$this->order_source = $order_source;
		$this->channel_registry = $channel_registry;
		$this->audit = $audit;
	}

	/**
	 * @return DocumentActionResult|WP_Error
	 */
	public function execute( DocumentActionRequest $request ) {
		$channel = $this->channel_registry->get( $request->get_channel() );

		if ( null === $channel || ! $channel->supports_action( $request->get_action() ) ) {
			return $this->error_with_action_id(
				new WP_Error(
					'd360_unsupported_action',
					__( 'The requested document action is not available.', 'd360-pos-documents' ),
					array( 'status' => 400 )
				),
				$request
			);
		}

		$document_request = $request->get_document_request();
		$order = $this->order_source->get_order( $document_request->get_context_id() );

		if ( is_wp_error( $order ) ) {
			return $this->error_with_action_id( $order, $request );
		}

		$trusted_options = array_merge(
			$request->get_options(),
			$this->order_source->get_channel_context( $order )
		);
		$request = $request->with_options( $trusted_options );
		$destination = $channel->resolve_destination( $request );

		if ( is_wp_error( $destination ) ) {
			$destination = $this->error_with_action_id( $destination, $request );
			$this->audit->record_failure( $order, $request, $destination );
			return $destination;
		}

		$masked_destination = $channel->mask_destination( $destination );
		$request = $request->with_options(
			array_merge(
				$request->get_options(),
				array( 'resolved_destination' => $destination )
			)
		);
		$lock_key = $this->build_lock_key( $request, $destination );

		if ( get_transient( $lock_key ) ) {
			$error = $this->error_with_action_id(
				new WP_Error(
					'd360_action_in_progress',
					__( 'An action is already in progress for this document and destination.', 'd360-pos-documents' ),
					array( 'status' => 409 )
				),
				$request
			);
			$this->audit->record_failure( $order, $request, $error, $masked_destination );
			return $error;
		}

		set_transient( $lock_key, $request->get_action_id(), self::LOCK_TTL );

		try {
			$asset = $this->document_service->materialize( $document_request );

			if ( is_wp_error( $asset ) ) {
				$asset = $this->error_with_action_id( $asset, $request );
				$this->audit->record_failure( $order, $request, $asset, $masked_destination );
				return $asset;
			}

			$result = $channel->deliver( $asset, $request );

			if ( is_wp_error( $result ) ) {
				$result = $this->error_with_action_id( $result, $request );
				$this->audit->record_failure( $order, $request, $result, $masked_destination );
				return $result;
			}

			$this->audit->record_success( $order, $request, $result, $masked_destination );
			return $result;
		} catch ( Throwable $throwable ) {
			$error = $this->error_with_action_id(
				new WP_Error(
					'd360_document_action_exception',
					__( 'The document action could not be completed.', 'd360-pos-documents' ),
					array(
						'status' => 500,
						'exception' => $throwable->getMessage(),
					)
				),
				$request
			);

			$this->audit->record_failure( $order, $request, $error, $masked_destination );
			return $error;
		} finally {
			delete_transient( $lock_key );
		}
	}

	private function build_lock_key( DocumentActionRequest $request, string $destination ): string {
		$document = $request->get_document_request();
		$material = implode(
			'|',
			array(
				$document->get_context_type(),
				(string) $document->get_context_id(),
				$document->get_document_type(),
				$request->get_action(),
				$request->get_channel(),
				strtolower( $destination ),
			)
		);

		return 'd360_doc_' . md5( $material );
	}

	private function error_with_action_id( WP_Error $error, DocumentActionRequest $request ): WP_Error {
		$data = $error->get_error_data();
		$data = is_array( $data ) ? $data : array();
		$data['action_id'] = $request->get_action_id();
		$error->add_data( $data, $error->get_error_code() );
		return $error;
	}
}
