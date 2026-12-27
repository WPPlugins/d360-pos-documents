<?php
/**
 * VERI*FACTU certificate storage.
 *
 * @package Digitalizat360\Integrations\Verifactu
 */

namespace Digitalizat360\Integrations\Verifactu;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use RuntimeException;

/**
 * Validates and stores a PKCS#12 client certificate encrypted at rest.
 */
final class VerifactuCertificateStore {

	private const OPTION = 'd360_verifactu_certificate';

	public function __construct( private ?VerifactuSecretBox $secret_box = null ) {
		$this->secret_box = $this->secret_box ?? new VerifactuSecretBox();
	}

	public function has_certificate(): bool {
		$data = get_option( self::OPTION, array() );
		return is_array( $data ) && ! empty( $data['blob'] ) && ! empty( $data['password'] );
	}

	/**
	 * @return array<string,string>
	 */
	public function metadata(): array {
		$data = get_option( self::OPTION, array() );
		if ( ! is_array( $data ) ) {
			return array();
		}
		return array(
			'subject'    => (string) ( $data['subject'] ?? '' ),
			'valid_from' => (string) ( $data['valid_from'] ?? '' ),
			'valid_to'   => (string) ( $data['valid_to'] ?? '' ),
			'updated_at' => (string) ( $data['updated_at'] ?? '' ),
		);
	}

	/**
	 * @return array<string,string>
	 */
	public function store( string $raw_p12, string $password ): array {
		if ( '' === $raw_p12 ) {
			throw new RuntimeException( 'El archivo PKCS#12 está vacío.' );
		}
		if ( ! function_exists( 'openssl_pkcs12_read' ) ) {
			throw new RuntimeException( 'OpenSSL PKCS#12 no está disponible en este servidor.' );
		}

		$certificates = array();
		if ( ! openssl_pkcs12_read( $raw_p12, $certificates, $password ) ) {
			throw new RuntimeException( 'No se ha podido abrir el certificado. Revise el archivo y su contraseña.' );
		}
		if ( empty( $certificates['cert'] ) || empty( $certificates['pkey'] ) ) {
			throw new RuntimeException( 'El PKCS#12 no contiene certificado y clave privada utilizables.' );
		}

		$parsed = openssl_x509_parse( $certificates['cert'] );
		$parsed = is_array( $parsed ) ? $parsed : array();
		$subject = '';
		if ( isset( $parsed['subject'] ) && is_array( $parsed['subject'] ) ) {
			$subject = (string) ( $parsed['subject']['CN'] ?? $parsed['subject']['O'] ?? '' );
		}
		$valid_from = ! empty( $parsed['validFrom_time_t'] ) ? gmdate( 'c', (int) $parsed['validFrom_time_t'] ) : '';
		$valid_to = ! empty( $parsed['validTo_time_t'] ) ? gmdate( 'c', (int) $parsed['validTo_time_t'] ) : '';

		$data = array(
			'blob'       => $this->secret_box->encrypt( $raw_p12 ),
			'password'   => $this->secret_box->encrypt( $password ),
			'subject'    => $subject,
			'valid_from' => $valid_from,
			'valid_to'   => $valid_to,
			'updated_at' => gmdate( 'c' ),
		);
		update_option( self::OPTION, $data, false );

		return $this->metadata();
	}

	public function delete(): void {
		delete_option( self::OPTION );
	}

	/**
	 * @return array{blob:string,password:string}
	 */
	public function reveal(): array {
		$data = get_option( self::OPTION, array() );
		if ( ! is_array( $data ) || empty( $data['blob'] ) || empty( $data['password'] ) ) {
			throw new RuntimeException( 'No hay certificado VERI*FACTU configurado.' );
		}
		return array(
			'blob'     => $this->secret_box->decrypt( (string) $data['blob'] ),
			'password' => $this->secret_box->decrypt( (string) $data['password'] ),
		);
	}
}
