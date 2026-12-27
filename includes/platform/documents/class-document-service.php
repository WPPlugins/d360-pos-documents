<?php
/**
 * Document service.
 *
 * @package Digitalizat360\Platform\Documents
 */

namespace Digitalizat360\Platform\Documents;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use Digitalizat360\Providers\WpOvernight\WpOvernightInvoiceProvider;
use Digitalizat360\Sources\WooCommerce\WooCommerceOrderSource;
use WP_Error;

/**
 * Resolves and materializes supported documents.
 */
final class DocumentService {

	private WooCommerceOrderSource $order_source;

	private WpOvernightInvoiceProvider $invoice_provider;

	public function __construct(
		WooCommerceOrderSource $order_source,
		WpOvernightInvoiceProvider $invoice_provider
	) {
		$this->order_source     = $order_source;
		$this->invoice_provider = $invoice_provider;
	}

	/**
	 * @return DocumentAsset|WP_Error
	 */
	public function materialize( DocumentRequest $request ) {
		if ( ! $this->order_source->supports( $request->get_context_type() ) ) {
			return new WP_Error(
				'd360_unsupported_context',
				__( 'The requested document source is not available.', 'd360-pos-documents' ),
				array( 'status' => 400 )
			);
		}

		$order = $this->order_source->get_order( $request->get_context_id() );

		if ( is_wp_error( $order ) ) {
			return $order;
		}

		if ( 'invoice' !== $request->get_document_type() ) {
			return new WP_Error(
				'd360_unsupported_document',
				__( 'The requested document type is not available.', 'd360-pos-documents' ),
				array( 'status' => 400 )
			);
		}

		return $this->invoice_provider->materialize( $request, $order );
	}

	public function is_available( DocumentRequest $request ): bool {
		if ( ! $this->order_source->supports( $request->get_context_type() ) ) {
			return false;
		}

		$order = $this->order_source->get_order( $request->get_context_id() );

		if ( is_wp_error( $order ) || 'invoice' !== $request->get_document_type() ) {
			return false;
		}

		return $this->invoice_provider->can_materialize()
			&& $this->invoice_provider->is_document_available( $order );
	}
}
