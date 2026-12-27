<?php
/**
 * Shared international phone normalizer.
 *
 * @package Digitalizat360\Infrastructure\Communication
 */

namespace Digitalizat360\Infrastructure\Communication;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use WC_Countries;
use WP_Error;

/**
 * Normalizes phone numbers for communication channels.
 */
final class PhoneNormalizer {

	/**
	 * Normalizes a phone number to a conservative E.164 representation.
	 *
	 * @return string|WP_Error
	 */
	public function normalize( string $phone, string $country_code = '' ) {
		$phone = trim( wp_strip_all_tags( $phone ) );

		if ( '' === $phone ) {
			return new WP_Error(
				'd360_phone_required',
				__( 'Enter a phone number.', 'd360-pos-documents' ),
				array( 'status' => 400 )
			);
		}

		$phone = preg_replace( '/[\s().\-\/]+/', '', $phone ) ?: '';

		if ( str_starts_with( $phone, '00' ) ) {
			$phone = '+' . substr( $phone, 2 );
		}

		if ( str_starts_with( $phone, '+' ) ) {
			return $this->validate_e164( $phone );
		}

		if ( ! ctype_digit( $phone ) ) {
			return new WP_Error(
				'd360_phone_invalid_characters',
				__( 'The phone number contains invalid characters.', 'd360-pos-documents' ),
				array( 'status' => 400 )
			);
		}

		$calling_code = $this->get_country_calling_code( $country_code );

		if ( is_wp_error( $calling_code ) ) {
			return $calling_code;
		}

		if ( str_starts_with( $phone, $calling_code ) ) {
			$already_international = $this->validate_e164( '+' . $phone );

			if ( ! is_wp_error( $already_international ) ) {
				return $already_international;
			}
		}

		if ( str_starts_with( $phone, '0' ) ) {
			$phone = ltrim( $phone, '0' );
		}

		return $this->validate_e164( '+' . $calling_code . $phone );
	}

	/**
	 * Returns the digits accepted by wa.me and similar transports.
	 */
	public function to_digits( string $normalized_phone ): string {
		return preg_replace( '/\D+/', '', $normalized_phone ) ?: '';
	}

	/**
	 * Masks a normalized phone while retaining its country prefix and ending.
	 */
	public function mask( string $phone ): string {
		$phone = trim( $phone );
		$digits = $this->to_digits( $phone );

		if ( strlen( $digits ) < 6 ) {
			return '***';
		}

		$prefix_length = str_starts_with( $phone, '+' ) ? min( 3, strlen( $digits ) - 2 ) : 2;
		$prefix = substr( $digits, 0, $prefix_length );
		$suffix = substr( $digits, -2 );
		$masked = str_repeat( '*', max( 4, strlen( $digits ) - $prefix_length - 2 ) );

		return ( str_starts_with( $phone, '+' ) ? '+' : '' ) . $prefix . $masked . $suffix;
	}

	/**
	 * @return string|WP_Error
	 */
	private function validate_e164( string $phone ) {
		if ( ! preg_match( '/^\+[1-9]\d{7,14}$/', $phone ) ) {
			return new WP_Error(
				'd360_phone_invalid_format',
				__( 'Enter the phone number in international format, for example +34600111222.', 'd360-pos-documents' ),
				array( 'status' => 400 )
			);
		}

		return $phone;
	}

	/**
	 * @return string|WP_Error
	 */
	private function get_country_calling_code( string $country_code ) {
		$country_code = strtoupper( sanitize_text_field( $country_code ) );

		if ( '' === $country_code ) {
			return new WP_Error(
				'd360_phone_country_required',
				__( 'Enter the phone number with the international prefix.', 'd360-pos-documents' ),
				array( 'status' => 400 )
			);
		}

		$countries = null;

		if ( function_exists( 'WC' ) && WC() && is_object( WC()->countries ) ) {
			$countries = WC()->countries;
		} elseif ( class_exists( WC_Countries::class ) ) {
			$countries = new WC_Countries();
		}

		if ( ! is_object( $countries ) || ! is_callable( array( $countries, 'get_country_calling_code' ) ) ) {
			return new WP_Error(
				'd360_phone_country_unavailable',
				__( 'The international prefix could not be determined. Type it manually.', 'd360-pos-documents' ),
				array( 'status' => 400 )
			);
		}

		$calling_code = $countries->get_country_calling_code( $country_code );

		if ( is_array( $calling_code ) ) {
			$calling_code = array_values( array_filter( array_map( 'strval', $calling_code ) ) );

			if ( 1 !== count( $calling_code ) ) {
				return new WP_Error(
					'd360_phone_country_ambiguous',
					__( 'That country uses several prefixes. Enter the phone number with the international prefix.', 'd360-pos-documents' ),
					array( 'status' => 400 )
				);
			}

			$calling_code = $calling_code[0];
		}

		$calling_code = preg_replace( '/\D+/', '', (string) $calling_code ) ?: '';

		if ( '' === $calling_code ) {
			return new WP_Error(
				'd360_phone_country_unknown',
				__( 'The country prefix could not be determined. Enter the phone number with the international prefix.', 'd360-pos-documents' ),
				array( 'status' => 400 )
			);
		}

		return $calling_code;
	}
}
