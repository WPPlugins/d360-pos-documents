<?php
/**
 * AEAT VERI*FACTU send flow control.
 *
 * @package Digitalizat360\Integrations\Verifactu
 */

namespace Digitalizat360\Integrations\Verifactu;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Serializes remittances per issuer and respects TiempoEsperaEnvio.
 */
final class VerifactuFlowControl {

	private const DEFAULT_WAIT_SECONDS = 60;
	private const LOCK_TTL = 45;

	public function seconds_until_allowed( string $environment, string $issuer_nif ): int {
		$next = (int) get_option( $this->next_option( $environment, $issuer_nif ), 0 );
		return max( 0, $next - time() );
	}

	public function register_response( string $environment, string $issuer_nif, int $wait_seconds ): void {
		$wait_seconds = $wait_seconds > 0 ? $wait_seconds : self::DEFAULT_WAIT_SECONDS;
		update_option( $this->next_option( $environment, $issuer_nif ), time() + $wait_seconds, false );
	}

	public function acquire( string $environment, string $issuer_nif ): string {
		$option = $this->lock_option( $environment, $issuer_nif );
		$token = bin2hex( random_bytes( 16 ) );
		$now = time();
		if ( add_option( $option, array( 'token' => $token, 'time' => $now ), '', false ) ) {
			return $token;
		}
		$current = get_option( $option, array() );
		if ( is_array( $current ) && isset( $current['time'] ) && ( $now - (int) $current['time'] ) > self::LOCK_TTL ) {
			delete_option( $option );
			if ( add_option( $option, array( 'token' => $token, 'time' => $now ), '', false ) ) {
				return $token;
			}
		}
		return '';
	}

	public function release( string $environment, string $issuer_nif, string $token ): void {
		if ( '' === $token ) {
			return;
		}
		$option = $this->lock_option( $environment, $issuer_nif );
		$current = get_option( $option, array() );
		if ( is_array( $current ) && hash_equals( (string) ( $current['token'] ?? '' ), $token ) ) {
			delete_option( $option );
		}
	}

	private function next_option( string $environment, string $issuer_nif ): string {
		return 'd360_vf_flow_' . substr( md5( $environment . '|' . strtoupper( $issuer_nif ) ), 0, 24 );
	}

	private function lock_option( string $environment, string $issuer_nif ): string {
		return 'd360_vf_send_lock_' . substr( md5( $environment . '|' . strtoupper( $issuer_nif ) ), 0, 20 );
	}
}
