<?php
/**
 * Compatibility facade for PDF Invoices & Packing Slips for WooCommerce.
 *
 * @package Digitalizat360
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use Digitalizat360\Providers\WpOvernight\WpOvernightInvoiceProvider;

/**
 * Maintains the public API used by D360 POS Documents 0.1.3.
 */
class D360_PDF_Invoices_Adapter {

	public static function is_available(): bool {
		return ( new WpOvernightInvoiceProvider() )->is_available();
	}

	/**
	 * Returns the official WP Overnight invoice URL.
	 *
	 * @return string|false
	 */
	public static function get_invoice_url( $order_id ) {
		if ( ! function_exists( 'wc_get_order' ) ) {
			return false;
		}

		$order = wc_get_order( absint( $order_id ) );

		if ( ! $order ) {
			return false;
		}

		return ( new WpOvernightInvoiceProvider() )->get_invoice_url( $order );
	}
}
