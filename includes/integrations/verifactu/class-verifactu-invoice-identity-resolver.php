<?php
/**
 * Resolves invoice identifiers without creating a parallel invoice engine.
 *
 * @package Digitalizat360\Integrations\Verifactu
 */

namespace Digitalizat360\Integrations\Verifactu;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use DateTimeInterface;
use Throwable;
use WC_Order;
use WP_Error;

/**
 * Uses WP Overnight as the authority for ordinary invoice number/date.
 */
final class VerifactuInvoiceIdentityResolver {

	/**
	 * @return array{number:string,date:string}|WP_Error
	 */
	public function ordinary( WC_Order $order ) {
		if ( ! function_exists( 'wcpdf_get_document' ) ) {
			return new WP_Error(
				'd360_vf_invoice_provider_unavailable',
				__( 'VERI*FACTU needs PDF Invoices & Packing Slips to resolve the full invoice numbering.', 'd360-pos-documents' )
			);
		}

		try {
			$document = wcpdf_get_document( 'invoice', $order, true );
			if ( ! is_object( $document ) ) {
				return new WP_Error( 'd360_vf_invoice_unavailable', __( 'The full invoice could not be initialized.', 'd360-pos-documents' ) );
			}

			$number = $this->document_number( $document );
			$date = $this->document_date( $document );
			if ( '' === $number || '' === $date ) {
				return new WP_Error(
					'd360_vf_invoice_identity_unavailable',
					__( 'The invoice does not have a fiscal number and date yet.', 'd360-pos-documents' )
				);
			}

			return array( 'number' => $number, 'date' => $date );
		} catch ( Throwable $throwable ) {
			return new WP_Error( 'd360_vf_invoice_identity_failed', __( 'The invoice identity could not be resolved.', 'd360-pos-documents' ), array( 'exception' => $throwable->getMessage() ) );
		}
	}

	private function document_number( object $document ): string {
		if ( ! is_callable( array( $document, 'get_number' ) ) ) {
			return '';
		}
		$number = $document->get_number();
		if ( is_string( $number ) || is_numeric( $number ) ) {
			return trim( (string) $number );
		}
		if ( is_object( $number ) ) {
			foreach ( array( 'get_formatted', 'get_plain' ) as $method ) {
				if ( is_callable( array( $number, $method ) ) ) {
					$value = $number->{$method}();
					if ( is_string( $value ) || is_numeric( $value ) ) {
						return trim( (string) $value );
					}
				}
			}
			if ( method_exists( $number, '__toString' ) ) {
				return trim( (string) $number );
			}
		}
		return '';
	}

	private function document_date( object $document ): string {
		if ( ! is_callable( array( $document, 'get_date' ) ) ) {
			return '';
		}
		$date = $document->get_date();
		if ( $date instanceof DateTimeInterface ) {
			return $date->format( 'd-m-Y' );
		}
		if ( is_object( $date ) && is_callable( array( $date, 'date_i18n' ) ) ) {
			return (string) $date->date_i18n( 'd-m-Y' );
		}
		if ( is_string( $date ) && '' !== trim( $date ) ) {
			$timestamp = strtotime( $date );
			return false !== $timestamp ? gmdate( 'd-m-Y', $timestamp ) : '';
		}
		return '';
	}
}
