<?php
/**
 * Official VERI*FACTU SHA-256 fingerprint generator.
 *
 * @package Digitalizat360\Integrations\Verifactu
 */

namespace Digitalizat360\Integrations\Verifactu;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use InvalidArgumentException;

/**
 * Builds fingerprints using the field order published by the AEAT.
 */
final class VerifactuHashGenerator {

	/**
	 * @param array<string,string> $record Alta hash source values.
	 */
	public function alta( array $record ): string {
		$source = $this->join(
			array(
				'IDEmisorFactura'           => $this->required( $record, 'issuer_nif' ),
				'NumSerieFactura'            => $this->required( $record, 'invoice_number' ),
				'FechaExpedicionFactura'     => $this->required( $record, 'invoice_date' ),
				'TipoFactura'                => $this->required( $record, 'invoice_type' ),
				'CuotaTotal'                 => $this->amount( $this->required( $record, 'tax_total' ) ),
				'ImporteTotal'               => $this->amount( $this->required( $record, 'total' ) ),
				'Huella'                     => trim( (string) ( $record['previous_hash'] ?? '' ) ),
				'FechaHoraHusoGenRegistro'   => $this->required( $record, 'generated_at' ),
			)
		);

		return strtoupper( hash( 'sha256', $source ) );
	}

	/**
	 * @param array<string,string> $record Cancellation hash source values.
	 */
	public function anulacion( array $record ): string {
		$source = $this->join(
			array(
				'IDEmisorFacturaAnulada'       => $this->required( $record, 'issuer_nif' ),
				'NumSerieFacturaAnulada'        => $this->required( $record, 'invoice_number' ),
				'FechaExpedicionFacturaAnulada' => $this->required( $record, 'invoice_date' ),
				'Huella'                        => trim( (string) ( $record['previous_hash'] ?? '' ) ),
				'FechaHoraHusoGenRegistro'      => $this->required( $record, 'generated_at' ),
			)
		);

		return strtoupper( hash( 'sha256', $source ) );
	}

	/**
	 * @param array<string,string> $values Values in official order.
	 */
	private function join( array $values ): string {
		$parts = array();
		foreach ( $values as $name => $value ) {
			$parts[] = $name . '=' . trim( $value );
		}
		return implode( '&', $parts );
	}

	/**
	 * @param array<string,string> $record Record.
	 */
	private function required( array $record, string $key ): string {
		$value = trim( (string) ( $record[ $key ] ?? '' ) );
		if ( '' === $value ) {
			throw new InvalidArgumentException( esc_html( 'Missing VERI*FACTU hash field: ' . $key ) );
		}
		return $value;
	}

	private function amount( string $value ): string {
		$value = str_replace( ',', '.', trim( $value ) );
		if ( ! is_numeric( $value ) ) {
			throw new InvalidArgumentException( 'Invalid VERI*FACTU amount.' );
		}
		return number_format( (float) $value, 2, '.', '' );
	}
}
