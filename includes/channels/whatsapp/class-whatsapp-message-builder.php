<?php
/**
 * WhatsApp document message builder.
 *
 * @package Digitalizat360\Channels\WhatsApp
 */

namespace Digitalizat360\Channels\WhatsApp;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use Digitalizat360\Platform\Documents\DocumentActionRequest;
use Digitalizat360\Platform\Documents\DocumentAsset;
use Throwable;
use WP_Error;

/**
 * Builds unencoded UTF-8 WhatsApp messages from a replaceable template.
 */
final class WhatsAppMessageBuilder {

	/**
	 * @return string|WP_Error
	 */
	public function build( DocumentAsset $asset, DocumentActionRequest $request ) {
		$template_file = trailingslashit( D360_POS_TOOLKIT_PATH ) . 'templates/messages/whatsapp-invoice.php';

		if ( ! is_readable( $template_file ) ) {
			return new WP_Error(
				'd360_whatsapp_template_missing',
				__( 'The WhatsApp template was not found.', 'd360-pos-documents' ),
				array( 'status' => 500 )
			);
		}

		try {
			$template = include $template_file;
		} catch ( Throwable $throwable ) {
			return new WP_Error(
				'd360_whatsapp_template_error',
				__( 'The WhatsApp template could not be loaded.', 'd360-pos-documents' ),
				array(
					'status' => 500,
					'exception' => $throwable->getMessage(),
				)
			);
		}

		if ( ! is_string( $template ) || '' === trim( $template ) ) {
			return new WP_Error(
				'd360_whatsapp_template_empty',
				__( 'The WhatsApp template is empty.', 'd360-pos-documents' ),
				array( 'status' => 500 )
			);
		}

		$template = (string) apply_filters(
			'digitalizat360/documents/whatsapp/message_template',
			$template,
			$asset,
			$request
		);

		$variables = array(
			'{{customer_name}}' => sanitize_text_field( (string) $asset->get_meta( 'customer_name', __( 'customer', 'd360-pos-documents' ) ) ),
			'{{shop_name}}' => sanitize_text_field( (string) $asset->get_meta( 'shop_name', get_bloginfo( 'name' ) ) ),
			'{{order_number}}' => sanitize_text_field( (string) $asset->get_meta( 'order_number', '' ) ),
			'{{document_name}}' => __( 'invoice', 'd360-pos-documents' ),
		);

		$variables = (array) apply_filters(
			'digitalizat360/documents/whatsapp/message_variables',
			$variables,
			$asset,
			$request
		);

		$message = strtr( $template, array_map( 'strval', $variables ) );
		$message = wp_strip_all_tags( $message );
		$message = str_replace( array( "\r\n", "\r" ), "\n", $message );
		$message = preg_replace( "/\n{3,}/", "\n\n", $message ) ?: '';
		$message = trim( $message );
		$message = (string) apply_filters(
			'digitalizat360/documents/whatsapp/message',
			$message,
			$asset,
			$request
		);

		if ( '' === trim( $message ) ) {
			return new WP_Error(
				'd360_whatsapp_message_empty',
				__( 'The WhatsApp message could not be prepared.', 'd360-pos-documents' ),
				array( 'status' => 500 )
			);
		}

		return $message;
	}
}
