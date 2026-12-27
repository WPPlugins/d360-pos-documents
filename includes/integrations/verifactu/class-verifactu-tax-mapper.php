<?php
/**
 * WooCommerce -> VERI*FACTU tax detail mapper.
 *
 * @package Digitalizat360\Integrations\Verifactu
 */

namespace Digitalizat360\Integrations\Verifactu;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use WC_Order;
use WC_Tax;
use WP_Error;

/**
 * Maps the safe initial scope: Spanish IVA, general regime, subject/non-exempt.
 */
final class VerifactuTaxMapper {

	/**
	 * @return list<array<string,string>>|WP_Error
	 */
	public function map( WC_Order $order ) {
		$country = strtoupper( trim( (string) $order->get_billing_country() ) );
		if ( '' !== $country && 'ES' !== $country ) {
			return $this->unsupported( 'La versión actual solo automatiza operaciones con país de facturación ES.' );
		}

		$groups = array();
		$items = $order->get_items( array( 'line_item', 'fee', 'shipping' ) );
		foreach ( $items as $item ) {
			if ( ! is_object( $item ) || ! is_callable( array( $item, 'get_total' ) ) ) {
				continue;
			}
			$base = (float) $item->get_total();
			$tax_total = is_callable( array( $item, 'get_total_tax' ) ) ? (float) $item->get_total_tax() : 0.0;
			$taxes = is_callable( array( $item, 'get_taxes' ) ) ? $item->get_taxes() : array();
			$tax_rows = is_array( $taxes ) && isset( $taxes['total'] ) && is_array( $taxes['total'] ) ? array_filter( $taxes['total'], static fn ( $value ): bool => null !== $value && '' !== $value ) : array();

			if ( abs( $base ) < 0.00001 && abs( $tax_total ) < 0.00001 ) {
				continue;
			}
			if ( 1 !== count( $tax_rows ) ) {
				return $this->unsupported( 'Se ha detectado una línea sin un único tipo de IVA resoluble. Exentas, no sujetas, inversión del sujeto pasivo y tributación especial requieren clasificación explícita.' );
			}
			$rate_id = (int) array_key_first( $tax_rows );
			$rate = $this->rate_percent( $rate_id, $base, $tax_total );
			$key = number_format( $rate, 2, '.', '' );
			if ( ! isset( $groups[ $key ] ) ) {
				$groups[ $key ] = array( 'base' => 0.0, 'tax' => 0.0, 'rate' => $rate );
			}
			$groups[ $key ]['base'] += $base;
			$groups[ $key ]['tax'] += $tax_total;
		}

		if ( empty( $groups ) ) {
			return $this->unsupported( 'No se ha podido obtener un desglose de IVA compatible.' );
		}

		$mapped_tax = array_sum( array_map( static fn ( array $group ): float => (float) $group['tax'], $groups ) );
		$order_tax = (float) $order->get_total_tax();
		if ( abs( $mapped_tax - $order_tax ) > 0.02 ) {
			return $this->unsupported( 'El IVA desglosado no coincide con el total de impuestos del pedido. El registro requiere revisión manual.' );
		}

		$details = array();
		foreach ( $groups as $group ) {
			$details[] = array(
				'impuesto'       => '01',
				'clave_regimen'  => '01',
				'calificacion'   => 'S1',
				'tipo_impositivo'=> number_format( (float) $group['rate'], 2, '.', '' ),
				'base'           => number_format( (float) $group['base'], 2, '.', '' ),
				'cuota'          => number_format( (float) $group['tax'], 2, '.', '' ),
			);
		}
		return $details;
	}

	private function rate_percent( int $rate_id, float $base, float $tax ): float {
		if ( class_exists( 'WC_Tax' ) && is_callable( array( 'WC_Tax', 'get_rate_percent_value' ) ) && $rate_id > 0 ) {
			$rate = WC_Tax::get_rate_percent_value( $rate_id );
			if ( is_numeric( $rate ) ) {
				return round( (float) $rate, 2 );
			}
		}
		if ( abs( $base ) > 0.00001 ) {
			return round( 100 * $tax / $base, 2 );
		}
		return 0.0;
	}

	private function unsupported( string $message ): WP_Error {
		return new WP_Error( 'd360_vf_unsupported_tax_case', $message, array( 'status' => 422 ) );
	}
}
