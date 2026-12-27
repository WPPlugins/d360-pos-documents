<?php
/**
 * VERI*FACTU tax QR URL builder.
 *
 * @package Digitalizat360\Integrations\Verifactu
 */

namespace Digitalizat360\Integrations\Verifactu;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use InvalidArgumentException;

/**
 * Builds the AEAT invoice-verification URL encoded into the QR.
 */
final class VerifactuQrUrl {

	public function __construct( private VerifactuSettings $settings ) {}

	/**
	 * @param array<string,string> $record Fiscal record.
	 */
	public function build( array $record ): string {
		$nif = trim( (string) ( $record['issuer_nif'] ?? '' ) );
		$number = trim( (string) ( $record['invoice_number'] ?? '' ) );
		$date = trim( (string) ( $record['invoice_date'] ?? '' ) );
		$total = trim( (string) ( $record['total'] ?? '' ) );

		if ( '' === $nif || '' === $number || '' === $date || '' === $total ) {
			throw new InvalidArgumentException( 'Faltan datos para construir el QR tributario.' );
		}

		$query = http_build_query(
			array(
				'nif'      => $nif,
				'numserie' => $number,
				'fecha'    => $date,
				'importe'  => number_format( (float) str_replace( ',', '.', $total ), 2, '.', '' ),
			),
			'',
			'&',
			PHP_QUERY_RFC3986
		);

		return $this->settings->get_qr_base_url() . '?' . $query;
	}
}
