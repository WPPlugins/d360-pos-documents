<?php
/**
 * Secret encryption helper for VERI*FACTU credentials.
 *
 * @package Digitalizat360\Integrations\Verifactu
 */

namespace Digitalizat360\Integrations\Verifactu;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use RuntimeException;

/**
 * Encrypts certificate material at rest using WordPress salts as key material.
 */
final class VerifactuSecretBox {

	private const PREFIX_SODIUM = 'sodium:';
	private const PREFIX_OPENSSL = 'openssl:';

	public function encrypt( string $plaintext ): string {
		$key = $this->key();

		if ( function_exists( 'sodium_crypto_secretbox' ) ) {
			$nonce = random_bytes( SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
			$cipher = sodium_crypto_secretbox( $plaintext, $nonce, $key );
			return self::PREFIX_SODIUM . base64_encode( $nonce . $cipher );
		}

		if ( function_exists( 'openssl_encrypt' ) ) {
			$iv = random_bytes( 12 );
			$tag = '';
			$cipher = openssl_encrypt(
				$plaintext,
				'aes-256-gcm',
				$key,
				OPENSSL_RAW_DATA,
				$iv,
				$tag
			);
			if ( false === $cipher ) {
				throw new RuntimeException( 'No se ha podido cifrar el certificado.' );
			}
			return self::PREFIX_OPENSSL . base64_encode( $iv . $tag . $cipher );
		}

		throw new RuntimeException( 'La instalación PHP no ofrece cifrado seguro para almacenar el certificado.' );
	}

	public function decrypt( string $encoded ): string {
		$key = $this->key();

		if ( str_starts_with( $encoded, self::PREFIX_SODIUM ) ) {
			if ( ! function_exists( 'sodium_crypto_secretbox_open' ) ) {
				throw new RuntimeException( 'Sodium no está disponible para descifrar el certificado.' );
			}
			$raw = base64_decode( substr( $encoded, strlen( self::PREFIX_SODIUM ) ), true );
			if ( false === $raw || strlen( $raw ) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ) {
				throw new RuntimeException( 'El certificado cifrado no es válido.' );
			}
			$nonce = substr( $raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
			$cipher = substr( $raw, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
			$plain = sodium_crypto_secretbox_open( $cipher, $nonce, $key );
			if ( false === $plain ) {
				throw new RuntimeException( 'No se ha podido descifrar el certificado.' );
			}
			return $plain;
		}

		if ( str_starts_with( $encoded, self::PREFIX_OPENSSL ) ) {
			if ( ! function_exists( 'openssl_decrypt' ) ) {
				throw new RuntimeException( 'OpenSSL no está disponible para descifrar el certificado.' );
			}
			$raw = base64_decode( substr( $encoded, strlen( self::PREFIX_OPENSSL ) ), true );
			if ( false === $raw || strlen( $raw ) <= 28 ) {
				throw new RuntimeException( 'El certificado cifrado no es válido.' );
			}
			$iv = substr( $raw, 0, 12 );
			$tag = substr( $raw, 12, 16 );
			$cipher = substr( $raw, 28 );
			$plain = openssl_decrypt( $cipher, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag );
			if ( false === $plain ) {
				throw new RuntimeException( 'No se ha podido descifrar el certificado.' );
			}
			return $plain;
		}

		throw new RuntimeException( 'Formato de secreto cifrado no reconocido.' );
	}

	private function key(): string {
		$material = '';
		foreach ( array( 'AUTH_KEY', 'SECURE_AUTH_KEY', 'LOGGED_IN_KEY', 'NONCE_KEY', 'AUTH_SALT', 'SECURE_AUTH_SALT', 'LOGGED_IN_SALT', 'NONCE_SALT' ) as $constant ) {
			if ( defined( $constant ) ) {
				$material .= '|' . (string) constant( $constant );
			}
		}
		if ( '' === $material ) {
			$material = ABSPATH . '|' . __FILE__;
		}
		return hash( 'sha256', 'd360-verifactu|' . $material, true );
	}
}
