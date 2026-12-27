<?php
/**
 * Document email message builder.
 *
 * @package Digitalizat360\Channels\Email
 */

namespace Digitalizat360\Channels\Email;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use Digitalizat360\Platform\Documents\DocumentAsset;
use Throwable;
use WP_Error;

/**
 * Builds a WooCommerce-styled document email from normalized asset metadata.
 */
final class EmailMessageBuilder {

	/**
	 * @return array<string,mixed>|WP_Error
	 */
	public function build( string $recipient, DocumentAsset $asset ) {
		$order = $asset->get_meta( 'context_entity' );
		$order_number = sanitize_text_field( (string) $asset->get_meta( 'order_number', '' ) );
		$customer_name = sanitize_text_field( (string) $asset->get_meta( 'customer_name', __( 'customer', 'd360-pos-documents' ) ) );
		$shop_name = sanitize_text_field( (string) $asset->get_meta( 'shop_name', get_bloginfo( 'name' ) ) );

		$subject = sprintf(
			/* translators: %s: WooCommerce order number. */
			__( 'Invoice for order #%s', 'd360-pos-documents' ),
			$order_number
		);
		$heading = __( 'Your invoice', 'd360-pos-documents' );

		$subject = (string) apply_filters(
			'digitalizat360/document/email/subject',
			$subject,
			$order,
			$recipient,
			$asset
		);
		$heading = (string) apply_filters(
			'digitalizat360/document/email/heading',
			$heading,
			$order,
			$recipient,
			$asset
		);

		$template = trailingslashit( D360_POS_TOOLKIT_PATH ) . 'templates/emails/document-email.php';

		if ( ! is_readable( $template ) ) {
			return new WP_Error(
				'd360_email_template_missing',
				__( 'The email template was not found.', 'd360-pos-documents' ),
				array( 'status' => 500 )
			);
		}

		$buffer_level = ob_get_level();

		try {
			ob_start();
			include $template;
			$body = (string) ob_get_clean();
		} catch ( Throwable $throwable ) {
			while ( ob_get_level() > $buffer_level ) {
				ob_end_clean();
			}

			return new WP_Error(
				'd360_email_template_error',
				__( 'The email content could not be prepared.', 'd360-pos-documents' ),
				array(
					'status' => 500,
					'exception' => $throwable->getMessage(),
				)
			);
		}

		$body = (string) apply_filters(
			'digitalizat360/document/email/body',
			$body,
			$order,
			$recipient,
			$asset
		);

		$message = $body;
		$mailer = function_exists( 'WC' ) && WC() ? WC()->mailer() : null;

		if ( is_object( $mailer ) && is_callable( array( $mailer, 'wrap_message' ) ) ) {
			$message = (string) $mailer->wrap_message( $heading, $body );
		}

		$headers = (array) apply_filters(
			'digitalizat360/document/email/headers',
			array(),
			$order,
			$recipient,
			$asset
		);

		return array(
			'subject' => wp_strip_all_tags( $subject ),
			'heading' => wp_strip_all_tags( $heading ),
			'message' => $message,
			'headers' => array_values( array_filter( array_map( 'strval', $headers ) ) ),
		);
	}
}
