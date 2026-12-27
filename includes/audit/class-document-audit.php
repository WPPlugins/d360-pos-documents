<?php
/**
 * Document action audit.
 *
 * @package Digitalizat360\Audit
 */

namespace Digitalizat360\Audit;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use Digitalizat360\Platform\Documents\DocumentActionRequest;
use Digitalizat360\Platform\Documents\DocumentActionResult;
use Digitalizat360\Sources\WooCommerce\WooCommerceOrderSource;
use WC_Order;
use WP_Error;

/**
 * Writes human-readable order notes and structured WooCommerce logs.
 */
final class DocumentAudit {

	private const LOG_SOURCE = 'digitalizat360-pos-toolkit';

	private WooCommerceOrderSource $order_source;

	public function __construct( WooCommerceOrderSource $order_source ) {
		$this->order_source = $order_source;
	}

	public function record_success(
		WC_Order $order,
		DocumentActionRequest $request,
		DocumentActionResult $result,
		string $masked_destination
	): void {
		$user = get_userdata( $request->get_actor_id() );
		$user_label = $user ? $user->display_name : __( 'Unknown user', 'd360-pos-documents' );
		$note = $this->build_success_note( $request, $result, $masked_destination, $user_label );

		$this->order_source->add_private_note( $order, $note );

		$context = $this->build_context(
			$order,
			$request,
			$result->get_status(),
			$masked_destination
		);
		$context['result_metadata'] = $this->sanitize_context_data( $result->get_metadata() );
		$context['reference_id'] = $result->to_array()['reference_id'];

		$this->log( 'info', $result->get_message(), $context );
		do_action( 'digitalizat360/document/audit/recorded', $context, $order, $request, $result );
	}

	public function record_failure(
		WC_Order $order,
		DocumentActionRequest $request,
		WP_Error $error,
		string $masked_destination = ''
	): void {
		$context = $this->build_context(
			$order,
			$request,
			'failed',
			$masked_destination
		);
		$context['error_code'] = $error->get_error_code();
		$context['error_data'] = $this->sanitize_context_data( $error->get_error_data() );

		$this->log( 'error', $error->get_error_message(), $context );
		do_action( 'digitalizat360/document/audit/failed', $context, $order, $request, $error );
	}

	private function build_success_note(
		DocumentActionRequest $request,
		DocumentActionResult $result,
		string $masked_destination,
		string $user_label
	): string {
		if ( 'whatsapp' === $request->get_channel() && 'handoff_ready' === $result->get_status() ) {
			return sprintf(
				/* translators: 1: masked phone, 2: user name, 3: action UUID. */
				__( 'Invoice prepared for delivery via WhatsApp. Destination: %1$s. User: %2$s. Action ID: %3$s.', 'd360-pos-documents' ),
				$masked_destination,
				$user_label,
				$request->get_action_id()
			);
		}

		if ( 'email' === $request->get_channel() && 'sent' === $result->get_status() ) {
			return sprintf(
				/* translators: 1: masked email, 2: user name, 3: action UUID. */
				__( 'Invoice sent manually from D360 POS Documents. Recipient: %1$s. User: %2$s. Action ID: %3$s.', 'd360-pos-documents' ),
				$masked_destination,
				$user_label,
				$request->get_action_id()
			);
		}

		return sprintf(
			/* translators: 1: channel, 2: masked destination, 3: user name, 4: action UUID. */
			__( 'Document action completed via %1$s. Destination: %2$s. User: %3$s. Action ID: %4$s.', 'd360-pos-documents' ),
			$request->get_channel(),
			$masked_destination,
			$user_label,
			$request->get_action_id()
		);
	}

	/**
	 * @return array<string,mixed>
	 */
	private function build_context(
		WC_Order $order,
		DocumentActionRequest $request,
		string $status,
		string $masked_destination
	): array {
		$document = $request->get_document_request();
		$user = get_userdata( $request->get_actor_id() );

		return array(
			'source' => self::LOG_SOURCE,
			'action_id' => $request->get_action_id(),
			'action' => $request->get_action(),
			'channel' => $request->get_channel(),
			'status' => sanitize_key( $status ),
			'actor' => $user ? $user->display_name : '',
			'actor_id' => $request->get_actor_id(),
			'timestamp' => gmdate( 'c' ),
			'context_type' => $document->get_context_type(),
			'context_id' => $document->get_context_id(),
			'order_id' => $order->get_id(),
			'document_type' => $document->get_document_type(),
			'document_format' => $document->get_format(),
			'destination' => $masked_destination,
		);
	}

	/**
	 * @param mixed $value Arbitrary data.
	 *
	 * @return mixed
	 */
	private function sanitize_context_data( $value ) {
		if ( is_null( $value ) || is_bool( $value ) || is_int( $value ) || is_float( $value ) ) {
			return $value;
		}

		if ( is_string( $value ) ) {
			return sanitize_text_field( $value );
		}

		if ( ! is_array( $value ) ) {
			return null;
		}

		$sanitized = array();

		foreach ( $value as $key => $item ) {
			$key = sanitize_key( (string) $key );

			if ( in_array( $key, array( 'links', 'message', 'url', 'channel_url', 'document_url', 'local_path' ), true ) ) {
				continue;
			}

			$sanitized[ $key ] = $this->sanitize_context_data( $item );
		}

		return $sanitized;
	}

	/**
	 * @param array<string,mixed> $context Log context.
	 */
	private function log( string $level, string $message, array $context ): void {
		if ( ! function_exists( 'wc_get_logger' ) ) {
			return;
		}

		$logger = wc_get_logger();

		if ( is_callable( array( $logger, $level ) ) ) {
			$logger->{$level}( $message, $context );
		}
	}
}
