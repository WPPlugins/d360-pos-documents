<?php
/**
 * Document capability service.
 *
 * @package Digitalizat360\Platform\Documents
 */

namespace Digitalizat360\Platform\Documents;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use Digitalizat360\Sources\WooCommerce\WooCommerceOrderSource;
use WP_Error;

/**
 * Builds the capabilities consumed by the Document Center.
 */
final class DocumentCapabilityService {

	private DocumentService $document_service;

	private WooCommerceOrderSource $order_source;

	private DocumentChannelRegistry $channel_registry;

	public function __construct(
		DocumentService $document_service,
		WooCommerceOrderSource $order_source,
		DocumentChannelRegistry $channel_registry
	) {
		$this->document_service = $document_service;
		$this->order_source = $order_source;
		$this->channel_registry = $channel_registry;
	}

	/**
	 * @return array<string,mixed>|WP_Error
	 */
	public function get_capabilities( DocumentRequest $request ) {
		$order = $this->order_source->get_order( $request->get_context_id() );

		if ( is_wp_error( $order ) ) {
			return $order;
		}

		$document_available = $this->document_service->is_available( $request );
		$customer_email = $this->order_source->get_customer_email( $order );
		$customer_phone = $this->order_source->get_customer_phone( $order );
		$billing_country = $this->order_source->get_billing_country( $order );

		$defaults = array(
			'customer_email' => $customer_email,
			'has_customer_email' => '' !== $customer_email,
			'customer_phone' => $customer_phone,
			'has_customer_phone' => '' !== $customer_phone,
			'billing_country' => $billing_country,
		);

		$actions = array();

		foreach ( $this->channel_registry->all() as $channel ) {
			$actions[] = $channel->get_capability(
				$request,
				$document_available,
				$defaults
			);
		}

		$actions = array_merge(
			$actions,
			array(
				$this->coming_soon_channel( 'google_drive', __( 'Google Drive', 'd360-pos-documents' ) ),
				$this->coming_soon_channel( 'onedrive', __( 'OneDrive', 'd360-pos-documents' ) ),
				$this->coming_soon_channel( 'dropbox', __( 'Dropbox', 'd360-pos-documents' ) ),
				$this->coming_soon_channel( 'telegram', __( 'Telegram', 'd360-pos-documents' ) ),
			)
		);

		return array(
			'context' => array(
				'type' => $request->get_context_type(),
				'id' => $request->get_context_id(),
			),
			'document' => array(
				'type' => $request->get_document_type(),
				'label' => __( 'Invoice', 'd360-pos-documents' ),
				'format' => $request->get_format(),
				'available' => $document_available,
			),
			'actions' => array_values( $actions ),
			'defaults' => $defaults,
		);
	}

	/**
	 * @return array<string,mixed>
	 */
	private function coming_soon_channel( string $channel, string $label ): array {
		return array(
			'action' => 'deliver',
			'channel' => $channel,
			'label' => $label,
			'icon' => $channel,
			'description' => __( 'Coming soon.', 'd360-pos-documents' ),
			'status' => 'coming_soon',
			'mode' => 'unavailable',
			'requires_user_action' => false,
			'fields' => array(),
		);
	}
}
