<?php
/**
 * WooCommerce mail transport.
 *
 * @package Digitalizat360\Transports
 */

namespace Digitalizat360\Transports;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use Throwable;
use WP_Error;

/**
 * Sends HTML email through WooCommerce and the configured WordPress mailer.
 */
final class WooCommerceMailTransport {

	/**
	 * @var WP_Error|null
	 */
	private ?WP_Error $last_mail_error = null;

	/**
	 * @param string            $recipient   Recipient email.
	 * @param string            $subject     Email subject.
	 * @param string            $message     HTML email body.
	 * @param array<int,string> $attachments Attachment paths.
	 * @param array<int,string> $headers     Additional headers.
	 *
	 * @return true|WP_Error
	 */
	public function send(
		string $recipient,
		string $subject,
		string $message,
		array $attachments = array(),
		array $headers = array()
	) {
		if ( ! function_exists( 'wc_mail' ) ) {
			return new WP_Error(
				'd360_wc_mail_unavailable',
				__( 'The WooCommerce email system is not available.', 'd360-pos-documents' ),
				array( 'status' => 500 )
			);
		}

		$recipient = sanitize_email( $recipient );

		if ( '' === $recipient || ! is_email( $recipient ) ) {
			return new WP_Error(
				'd360_mail_invalid_recipient',
				__( 'The email recipient is not valid.', 'd360-pos-documents' ),
				array( 'status' => 400 )
			);
		}

		$attachment_error = $this->validate_attachments( $attachments );

		if ( is_wp_error( $attachment_error ) ) {
			return $attachment_error;
		}

		$headers[] = 'Content-Type: text/html; charset=UTF-8';
		$headers   = array_values( array_unique( array_filter( array_map( 'strval', $headers ) ) ) );

		$this->last_mail_error = null;
		add_action( 'wp_mail_failed', array( $this, 'capture_mail_error' ), PHP_INT_MAX, 1 );

		try {
			$sent = wc_mail(
				$recipient,
				wp_strip_all_tags( $subject ),
				$message,
				$headers,
				$attachments
			);
		} catch ( Throwable $throwable ) {
			return new WP_Error(
				'd360_mail_exception',
				__( 'WooCommerce could not process the email.', 'd360-pos-documents' ),
				array(
					'status'    => 500,
					'exception' => $throwable->getMessage(),
				)
			);
		} finally {
			remove_action( 'wp_mail_failed', array( $this, 'capture_mail_error' ), PHP_INT_MAX );
		}

		if ( true === $sent ) {
			return true;
		}

		if ( $this->last_mail_error instanceof WP_Error ) {
			$technical_message = trim( $this->last_mail_error->get_error_message() );
			$public_message    = __( 'The email system rejected the message.', 'd360-pos-documents' );

			if ( '' !== $technical_message ) {
				$public_message = sprintf(
					/* translators: %s: mail transport error returned by WordPress/PHPMailer. */
					__( 'The email could not be sent: %s', 'd360-pos-documents' ),
					wp_strip_all_tags( $technical_message )
				);
			}

			return new WP_Error(
				'd360_mail_failed',
				$public_message,
				array(
					'status'          => 500,
					'mail_error_code' => $this->last_mail_error->get_error_code(),
					'mail_error_data' => $this->sanitize_error_data( $this->last_mail_error->get_error_data() ),
				)
			);
		}

		return new WP_Error(
			'd360_mail_not_sent',
			__( 'The email system rejected the message without giving a reason. Check the WP Mail SMTP settings.', 'd360-pos-documents' ),
			array( 'status' => 500 )
		);
	}

	/**
	 * Captures the WP_Error emitted by wp_mail()/PHPMailer.
	 */
	public function capture_mail_error( WP_Error $error ): void {
		$this->last_mail_error = $error;
	}

	/**
	 * @param array<int,string> $attachments Attachment paths.
	 *
	 * @return true|WP_Error
	 */
	private function validate_attachments( array $attachments ) {
		foreach ( $attachments as $attachment ) {
			$attachment = (string) $attachment;

			if ( '' === $attachment || ! is_file( $attachment ) || ! is_readable( $attachment ) ) {
				return new WP_Error(
					'd360_mail_attachment_unavailable',
					__( 'The invoice PDF file is not available to attach to the email.', 'd360-pos-documents' ),
					array(
						'status'     => 500,
						'attachment' => basename( $attachment ),
					)
				);
			}
		}

		return true;
	}

	/**
	 * Keeps useful diagnostic values while avoiding arbitrary objects in REST/log data.
	 *
	 * @param mixed $data Error data.
	 *
	 * @return array<string,mixed>|string|int|float|bool|null
	 */
	private function sanitize_error_data( $data ) {
		if ( null === $data || is_bool( $data ) || is_int( $data ) || is_float( $data ) ) {
			return $data;
		}

		if ( is_string( $data ) ) {
			return sanitize_text_field( $data );
		}

		if ( ! is_array( $data ) ) {
			return null;
		}

		$sanitized = array();

		foreach ( $data as $key => $value ) {
			$key = sanitize_key( (string) $key );

			if ( in_array( $key, array( 'to', 'subject', 'message', 'headers', 'attachments' ), true ) ) {
				continue;
			}

			if ( is_scalar( $value ) || null === $value ) {
				$sanitized[ $key ] = is_string( $value ) ? sanitize_text_field( $value ) : $value;
			}
		}

		return $sanitized;
	}
}
