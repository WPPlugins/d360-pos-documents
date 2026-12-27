<?php
/**
 * Email document channel.
 *
 * @package Digitalizat360\Channels\Email
 */

namespace Digitalizat360\Channels\Email;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use Digitalizat360\Platform\Documents\DocumentActionRequest;
use Digitalizat360\Platform\Documents\DocumentActionResult;
use Digitalizat360\Platform\Documents\DocumentAsset;
use Digitalizat360\Platform\Documents\DocumentChannelInterface;
use Digitalizat360\Platform\Documents\DocumentRequest;
use Digitalizat360\Transports\WooCommerceMailTransport;
use WP_Error;

/**
 * Delivers a document asset through email.
 */
final class EmailChannel implements DocumentChannelInterface {

	public const CHANNEL = 'email';

	private EmailMessageBuilder $message_builder;

	private WooCommerceMailTransport $transport;

	public function __construct(
		EmailMessageBuilder $message_builder,
		WooCommerceMailTransport $transport
	) {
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
			'label' => __( 'Email', 'd360-pos-documents' ),
			'icon' => 'email',
			'description' => __( 'Send the invoice as an attachment.', 'd360-pos-documents' ),
			'status' => $document_available ? 'available' : 'unavailable',
			'mode' => 'automatic',
			'requires_user_action' => false,
			'fields' => array(
				'recipient' => array(
					'type' => 'email',
					'required' => true,
				),
				'use_context_recipient' => array(
					'type' => 'boolean',
					'available' => ! empty( $context_defaults['has_customer_email'] ),
				),
			),
		);
	}

	/**
	 * @return string|WP_Error
	 */
	public function resolve_destination( DocumentActionRequest $request ) {
		$use_context_recipient = filter_var(
			$request->get_option( 'use_context_recipient', false ),
			FILTER_VALIDATE_BOOLEAN
		);

		$recipient = $use_context_recipient
			? sanitize_email( (string) $request->get_option( 'context_email', '' ) )
			: sanitize_email( (string) $request->get_option( 'recipient', '' ) );

		$recipient = (string) apply_filters(
			'digitalizat360/document/email/recipient',
			$recipient,
			$request
		);
		$recipient = sanitize_email( $recipient );

		if ( '' === $recipient || ! is_email( $recipient ) ) {
			return new WP_Error(
				'd360_invalid_recipient',
				__( 'Enter a valid email address.', 'd360-pos-documents' ),
				array( 'status' => 400 )
			);
		}

		return $recipient;
	}

	/**
	 * @return DocumentActionResult|WP_Error
	 */
	public function deliver(
		DocumentAsset $asset,
		DocumentActionRequest $request
	) {
		$destination = sanitize_email( (string) $request->get_option( 'resolved_destination', '' ) );

		if ( '' === $destination || ! is_email( $destination ) ) {
			return new WP_Error(
				'd360_invalid_resolved_recipient',
				__( 'The email recipient could not be determined.', 'd360-pos-documents' ),
				array( 'status' => 500 )
			);
		}

		$message = $this->message_builder->build( $destination, $asset );

		if ( is_wp_error( $message ) ) {
			return $message;
		}

		do_action( 'digitalizat360/document/action/before', $request, $asset );

		$sent = $this->transport->send(
			$destination,
			(string) $message['subject'],
			(string) $message['message'],
			array( $asset->get_local_path() ),
			(array) $message['headers']
		);

		if ( is_wp_error( $sent ) ) {
			do_action( 'digitalizat360/document/action/failed', $sent, $request, $asset );
			return $sent;
		}

		$result = new DocumentActionResult(
			true,
			$request->get_action(),
			$request->get_channel(),
			$asset->get_document_type(),
			__( 'Invoice sent successfully.', 'd360-pos-documents' ),
			'',
			array(
				'destination' => $this->mask_destination( $destination ),
				'filename' => $asset->get_filename(),
				'requires_user_action' => false,
			),
			array(),
			$request->get_action_id(),
			'sent'
		);

		do_action( 'digitalizat360/document/action/after', $result, $request, $asset );

		return $result;
	}

	public function mask_destination( string $destination ): string {
		$parts = explode( '@', $destination, 2 );

		if ( 2 !== count( $parts ) ) {
			return '***';
		}

		$local = $parts[0];
		$length = function_exists( 'mb_strlen' ) ? mb_strlen( $local ) : strlen( $local );
		$shown = function_exists( 'mb_substr' )
			? mb_substr( $local, 0, min( 3, $length ) )
			: substr( $local, 0, min( 3, $length ) );

		return $shown . '***@' . $parts[1];
	}

	public static function mask_email( string $email ): string {
		$channel = new self( new EmailMessageBuilder(), new WooCommerceMailTransport() );
		return $channel->mask_destination( $email );
	}
}
