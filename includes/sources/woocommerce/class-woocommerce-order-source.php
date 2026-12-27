<?php
/**
 * WooCommerce order source.
 *
 * @package Digitalizat360\Sources\WooCommerce
 */

namespace Digitalizat360\Sources\WooCommerce;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use WC_Order;
use WP_Error;

/**
 * Resolves WooCommerce orders and their document-related metadata.
 */
final class WooCommerceOrderSource {

	public const CONTEXT_TYPE = 'woocommerce_order';

	/**
	 * @return WC_Order|WP_Error
	 */
	public function get_order( int $order_id ) {
		if ( $order_id <= 0 || ! function_exists( 'wc_get_order' ) ) {
			return new WP_Error(
				'd360_invalid_order',
				__( 'The order is not valid.', 'd360-pos-documents' ),
				array( 'status' => 404 )
			);
		}

		$order = wc_get_order( $order_id );

		if ( ! $order instanceof WC_Order ) {
			return new WP_Error(
				'd360_order_not_found',
				__( 'The order was not found.', 'd360-pos-documents' ),
				array( 'status' => 404 )
			);
		}

		return $order;
	}

	public function supports( string $context_type ): bool {
		return self::CONTEXT_TYPE === $context_type;
	}

	public function get_customer_email( WC_Order $order ): string {
		return sanitize_email( (string) $order->get_billing_email() );
	}

	public function get_customer_phone( WC_Order $order ): string {
		return sanitize_text_field( (string) $order->get_billing_phone() );
	}

	public function get_billing_country( WC_Order $order ): string {
		return strtoupper( sanitize_text_field( (string) $order->get_billing_country() ) );
	}

	public function get_customer_name( WC_Order $order ): string {
		$name = trim( (string) $order->get_formatted_billing_full_name() );

		if ( '' !== $name ) {
			return $name;
		}

		$company = trim( (string) $order->get_billing_company() );

		if ( '' !== $company ) {
			return $company;
		}

		$email = $this->get_customer_email( $order );
		return '' !== $email ? $email : __( 'customer', 'd360-pos-documents' );
	}

	public function get_order_number( WC_Order $order ): string {
		return (string) $order->get_order_number();
	}

	public function add_private_note( WC_Order $order, string $note ): void {
		$order->add_order_note( wp_strip_all_tags( $note ), false, true );
	}

	/**
	 * Returns safe context values that channels may consume through a trusted request.
	 *
	 * @return array<string,mixed>
	 */
	public function get_channel_context( WC_Order $order ): array {
		return array(
			'context_email' => $this->get_customer_email( $order ),
			'context_phone' => $this->get_customer_phone( $order ),
			'context_country' => $this->get_billing_country( $order ),
		);
	}

	/**
	 * Returns whether the current user may operate on POS documents.
	 */
	public function current_user_can_manage_documents(): bool {
		if ( ! is_user_logged_in() ) {
			return false;
		}

		return current_user_can( 'pos-menu' )
			|| current_user_can( 'cashier-menu' )
			|| current_user_can( 'manage_woocommerce' )
			|| current_user_can( 'manage_options' );
	}
}
