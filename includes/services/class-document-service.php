<?php
/**
 * Backward-compatible order document preference service.
 *
 * @package Digitalizat360\POSToolkit
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Stores the preferred Ticket/Invoice document type using the WooCommerce order API.
 */
class D360_Document_Service {

	public const TYPE_TICKET = 'ticket';

	public const TYPE_INVOICE = 'invoice';

	private const META_KEY = '_d360_document_type';

	/**
	 * Returns ticket or invoice. Invalid historical values safely fall back to ticket.
	 *
	 * @param mixed $order WooCommerce order.
	 */
	public static function get_document_type( $order ): string {
		if ( ! $order || ! is_callable( array( $order, 'get_meta' ) ) ) {
			return self::TYPE_TICKET;
		}

		$type = sanitize_key( (string) $order->get_meta( self::META_KEY, true ) );

		return self::is_supported_type( $type ) ? $type : self::TYPE_TICKET;
	}

	/**
	 * Stores ticket or invoice and returns whether the preference was saved.
	 *
	 * Existing callers may continue passing an order ID.
	 *
	 * @param int|WC_Order $order_or_id WooCommerce order or ID.
	 */
	public static function set_document_type( $order_or_id, string $type ): bool {
		$type = sanitize_key( $type );

		if ( ! self::is_supported_type( $type ) ) {
			return false;
		}

		$order = is_object( $order_or_id ) && is_callable( array( $order_or_id, 'update_meta_data' ) )
			? $order_or_id
			: ( function_exists( 'wc_get_order' ) ? wc_get_order( absint( $order_or_id ) ) : false );

		if ( ! $order || ! is_callable( array( $order, 'save' ) ) ) {
			return false;
		}

		if ( self::get_document_type( $order ) === $type ) {
			return true;
		}

		$order->update_meta_data( self::META_KEY, $type );
		$order->save();

		return true;
	}

	public static function is_supported_type( string $type ): bool {
		return in_array( $type, array( self::TYPE_TICKET, self::TYPE_INVOICE ), true );
	}
}
