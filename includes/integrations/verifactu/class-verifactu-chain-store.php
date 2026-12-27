<?php
/**
 * VERI*FACTU chain and simplified sequence storage.
 *
 * @package Digitalizat360\Integrations\Verifactu
 */

namespace Digitalizat360\Integrations\Verifactu;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use RuntimeException;

/**
 * Serializes fiscal record creation so the previous-hash chain cannot fork.
 */
final class VerifactuChainStore {

	private const LOCK_OPTION = 'd360_verifactu_chain_lock';
	private const LOCK_TTL = 90;

	public function acquire(): string {
		$token = bin2hex( random_bytes( 16 ) );
		$now = time();
		if ( add_option( self::LOCK_OPTION, array( 'token' => $token, 'time' => $now ), '', false ) ) {
			return $token;
		}
		$current = get_option( self::LOCK_OPTION, array() );
		if ( is_array( $current ) && isset( $current['time'] ) && ( $now - (int) $current['time'] ) > self::LOCK_TTL ) {
			delete_option( self::LOCK_OPTION );
			if ( add_option( self::LOCK_OPTION, array( 'token' => $token, 'time' => $now ), '', false ) ) {
				return $token;
			}
		}
		throw new RuntimeException( 'Otra operación fiscal está actualizando el encadenamiento. Reintente en unos segundos.' );
	}

	public function release( string $token ): void {
		$current = get_option( self::LOCK_OPTION, array() );
		if ( is_array( $current ) && hash_equals( (string) ( $current['token'] ?? '' ), $token ) ) {
			delete_option( self::LOCK_OPTION );
		}
	}

	/**
	 * @return array<string,string>
	 */
	public function previous( string $environment, string $issuer_nif ): array {
		$value = get_option( $this->chain_option( $environment, $issuer_nif ), array() );
		return is_array( $value ) ? array_map( 'strval', $value ) : array();
	}

	/**
	 * @param array<string,mixed> $record Newly generated immutable record.
	 */
	public function advance( array $record ): void {
		update_option(
			$this->chain_option( (string) $record['environment'], (string) $record['issuer_nif'] ),
			array(
				'issuer_nif' => (string) $record['issuer_nif'],
				'invoice_number' => (string) $record['invoice_number'],
				'invoice_date' => (string) $record['invoice_date'],
				'hash' => (string) $record['hash'],
			),
			false
		);
	}

	public function next_simplified_number( string $prefix, int $year ): string {
		$option = 'd360_vf_seq_' . substr( md5( $prefix . '|' . $year ), 0, 20 );
		$next = max( 1, (int) get_option( $option, 0 ) + 1 );
		update_option( $option, $next, false );
		return $prefix . $year . '-' . str_pad( (string) $next, 6, '0', STR_PAD_LEFT );
	}

	private function chain_option( string $environment, string $issuer_nif ): string {
		return 'd360_vf_chain_' . substr( md5( $environment . '|' . strtoupper( $issuer_nif ) ), 0, 24 );
	}
}
