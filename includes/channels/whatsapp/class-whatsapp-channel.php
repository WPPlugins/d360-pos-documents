<?php
/**
 * WhatsApp document channel.
 *
 * @package Digitalizat360\Channels\WhatsApp
 */

namespace Digitalizat360\Channels\WhatsApp;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use Digitalizat360\Infrastructure\Communication\PhoneNormalizer;
use Digitalizat360\Platform\Documents\DocumentActionRequest;
use Digitalizat360\Platform\Documents\DocumentActionResult;
use Digitalizat360\Platform\Documents\DocumentAsset;
use Digitalizat360\Platform\Documents\DocumentChannelInterface;
use Digitalizat360\Platform\Documents\DocumentRequest;
use WP_Error;

/**
 * Prepares or sends a document through a configured WhatsApp transport.
 */
final class WhatsAppChannel implements DocumentChannelInterface {

	public const CHANNEL = 'whatsapp';

	private PhoneNormalizer $phone_normalizer;

	private WhatsAppMessageBuilder $message_builder;

	private WhatsAppTransportInterface $transport;

	public function __construct(
		PhoneNormalizer $phone_normalizer,
		WhatsAppMessageBuilder $message_builder,
		WhatsAppTransportInterface $transport
	) {
		$this->phone_normalizer = $phone_normalizer;
		$this->message_builder = $message_builder;
		$this->transport = $transport;
	}

	public function get_id(): string {
		return self::CHANNEL;
	}

	public function supports_action( string $action ): bool {
		return 'deliver' === $action;
	}

	/**
	 * @param array<string,mixed> $context_defaults Context defaults.
	 *
	 * @return array<string,mixed>
	 */
	public function get_capability(
		DocumentRequest $request,
		bool $document_available,
		array $context_defaults
	): array {
		return array(
			'action' => 'deliver',
			'channel' => self::CHANNEL,
			'label' => __( 'WhatsApp', 'd360-pos-documents' ),
			'icon' => 'whatsapp',
			'description' => __( 'Prepare the invoice and the WhatsApp conversation.', 'd360-pos-documents' ),
			'status' => $document_available ? 'available' : 'unavailable',
			'mode' => $this->transport->get_mode(),
			'requires_user_action' => 'handoff' === $this->transport->get_mode(),
			'supports_automatic_attachment' => 'handoff' !== $this->transport->get_mode(),
			'fields' => array(
				'phone' => array(
					'type' => 'tel',
					'required' => true,
				),
				'use_context_phone' => array(
					'type' => 'boolean',
					'available' => ! empty( $context_defaults['has_customer_phone'] ),
				),
			),
		);
	}

	/**
	 * @return string|WP_Error
	 */
	public function resolve_destination( DocumentActionRequest $request ) {
		$use_context_phone = filter_var(
			$request->get_option( 'use_context_phone', false ),
			FILTER_VALIDATE_BOOLEAN
		);

		$phone = $use_context_phone
			? (string) $request->get_option( 'context_phone', '' )
			: (string) $request->get_option( 'phone', '' );
		$country = (string) $request->get_option( 'context_country', '' );

		$phone = (string) apply_filters(
			'digitalizat360/document/whatsapp/phone',
			$phone,
			$country,
			$request
		);

		return $this->phone_normalizer->normalize( $phone, $country );
	}

	/**
	 * @return DocumentActionResult|WP_Error
	 */
	public function deliver(
		DocumentAsset $asset,
		DocumentActionRequest $request
	) {
		$destination = sanitize_text_field( (string) $request->get_option( 'resolved_destination', '' ) );

		if ( '' === $destination ) {
			return new WP_Error(
				'd360_invalid_resolved_phone',
				__( 'The WhatsApp phone number could not be determined.', 'd360-pos-documents' ),
				array( 'status' => 500 )
			);
		}

		if ( 'handoff' === $this->transport->get_mode() && '' === $asset->get_open_url() ) {
			return new WP_Error(
				'd360_whatsapp_document_url_unavailable',
				__( 'The invoice link for WhatsApp could not be prepared.', 'd360-pos-documents' ),
				array( 'status' => 424 )
			);
		}

		$message = $this->message_builder->build( $asset, $request );

		if ( is_wp_error( $message ) ) {
			return $message;
		}

		do_action( 'digitalizat360/document/action/before', $request, $asset );

		$transport_result = $this->transport->deliver(
			$asset,
			$request,
			$destination,
			$message
		);

		if ( is_wp_error( $transport_result ) ) {
			do_action( 'digitalizat360/document/action/failed', $transport_result, $request, $asset );
			return $transport_result;
		}

		$status = sanitize_key( (string) ( $transport_result['status'] ?? 'handoff_ready' ) );
		$requires_user_action = ! empty( $transport_result['requires_user_action'] );
		$links = array();

		if ( ! empty( $transport_result['channel_url'] ) ) {
			$links['channel'] = esc_url_raw( (string) $transport_result['channel_url'] );
		}

		if ( '' !== $asset->get_open_url() ) {
			$links['document'] = $asset->get_open_url();
		}

		$message_text = 'sent' === $status
			? __( 'Invoice sent successfully via WhatsApp.', 'd360-pos-documents' )
			: __( 'Invoice and WhatsApp conversation ready. Attach the PDF and press send.', 'd360-pos-documents' );

		$result = new DocumentActionResult(
			true,
			$request->get_action(),
			$request->get_channel(),
			$asset->get_document_type(),
			$message_text,
			sanitize_text_field( (string) ( $transport_result['reference_id'] ?? '' ) ),
			array(
				'destination' => $this->mask_destination( $destination ),
				'filename' => $asset->get_filename(),
				'requires_user_action' => $requires_user_action,
				'transport' => sanitize_key( (string) ( $transport_result['transport'] ?? $this->transport->get_id() ) ),
				'links' => $links,
			),
			array(),
			$request->get_action_id(),
			$status
		);

		do_action( 'digitalizat360/document/action/after', $result, $request, $asset );

		return $result;
	}

	public function mask_destination( string $destination ): string {
		return $this->phone_normalizer->mask( $destination );
	}
}
