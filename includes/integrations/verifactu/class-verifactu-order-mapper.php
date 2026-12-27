<?php
/**
 * WooCommerce order to supported VERI*FACTU Alta values.
 *
 * @package Digitalizat360\Integrations\Verifactu
 */

namespace Digitalizat360\Integrations\Verifactu;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use WC_Order;
use WP_Error;

/**
 * Creates fiscal data without changing the WooCommerce order.
 */
final class VerifactuOrderMapper {

	public function __construct( private VerifactuSettings $settings, private VerifactuTaxMapper $tax_mapper ) {}

	/**
	 * @param array{number:string,date:string} $identity Invoice identity.
	 * @return array<string,mixed>|WP_Error
	 */
	public function map( WC_Order $order, string $invoice_type, array $identity, string $generated_at ) {
		$settings = $this->settings->all();
		$total = (float) $order->get_total();
		$tax_total = (float) $order->get_total_tax();
		if ( $total <= 0 ) {
			return new WP_Error( 'd360_vf_unsupported_total', __( 'Only positive-amount invoices are automated. Corrections and refunds require a specific flow.', 'd360-pos-documents' ), array( 'status' => 422 ) );
		}

		$details = $this->tax_mapper->map( $order );
		if ( is_wp_error( $details ) ) {
			return $details;
		}

		$record = array(
			'operation'       => 'alta',
			'order_id'        => (int) $order->get_id(),
			'issuer_name'     => (string) $settings['issuer_name'],
			'issuer_nif'      => (string) $settings['issuer_nif'],
			'invoice_number'  => trim( (string) $identity['number'] ),
			'invoice_date'    => trim( (string) $identity['date'] ),
			'invoice_type'    => $invoice_type,
			'description'     => 'Venta WooCommerce / pedido ' . (string) $order->get_order_number(),
			'tax_details'     => $details,
			'tax_total'       => number_format( $tax_total, 2, '.', '' ),
			'total'           => number_format( $total, 2, '.', '' ),
			'generated_at'    => $generated_at,
			'environment'     => (string) $settings['environment'],
			'producer_name'   => VerifactuSettings::PRODUCER_NAME,
			'producer_nif'    => VerifactuSettings::producer_nif(),
			'system_name'     => VerifactuSettings::SYSTEM_NAME,
			'system_id'       => VerifactuSettings::SYSTEM_ID,
			'system_version'  => defined( 'D360_POS_TOOLKIT_VERSION' ) ? D360_POS_TOOLKIT_VERSION : 'development',
			'installation'    => (string) $settings['installation_number'],
		);

		if ( 'F1' === $invoice_type ) {
			$recipient_nif = $this->recipient_nif( $order, (string) $settings['customer_tax_id_meta_key'] );
			if ( ! $this->settings->is_valid_nif( $recipient_nif ) ) {
				return new WP_Error( 'd360_vf_recipient_nif_required', __( 'A full invoice needs a valid recipient tax ID.', 'd360-pos-documents' ), array( 'status' => 422 ) );
			}
			$recipient_name = trim( (string) $order->get_billing_company() );
			if ( '' === $recipient_name ) {
				$recipient_name = trim( (string) $order->get_formatted_billing_full_name() );
			}
			if ( '' === $recipient_name ) {
				return new WP_Error( 'd360_vf_recipient_name_required', __( 'A full invoice needs the recipient\'s name or legal name.', 'd360-pos-documents' ), array( 'status' => 422 ) );
			}
			$record['recipient_name'] = $recipient_name;
			$record['recipient_nif'] = $recipient_nif;
		}

		return $record;
	}

	private function recipient_nif( WC_Order $order, string $configured_key ): string {
		$keys = array_unique( array_filter( array( $configured_key, '_billing_nif', '_billing_dni', '_billing_vat', 'billing_nif' ) ) );
		$keys = apply_filters( 'digitalizat360/verifactu/customer_tax_id_meta_keys', $keys, $order );
		foreach ( is_array( $keys ) ? $keys : array() as $key ) {
			$value = $this->settings->sanitize_nif( (string) $order->get_meta( (string) $key, true ) );
			if ( '' !== $value ) {
				return $value;
			}
		}
		return '';
	}
}
