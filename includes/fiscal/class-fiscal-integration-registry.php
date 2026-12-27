<?php
/**
 * Fiscal integration registry.
 *
 * @package Digitalizat360\Fiscal
 */

namespace Digitalizat360\Fiscal;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use InvalidArgumentException;

/**
 * Internal registry for optional fiscal integrations.
 */
final class FiscalIntegrationRegistry {

	/**
	 * @var array<string,FiscalIntegrationInterface>
	 */
	private array $integrations = array();

	public function register( FiscalIntegrationInterface $integration ): void {
		$integration_id = $this->normalize_id( $integration->get_id() );

		if ( '' === $integration_id ) {
			throw new InvalidArgumentException( 'Fiscal integration ID is required.' );
		}

		if ( isset( $this->integrations[ $integration_id ] ) ) {
			throw new InvalidArgumentException( esc_html( 'Fiscal integration is already registered: ' . $integration_id ) );
		}

		$this->integrations[ $integration_id ] = $integration;
	}

	public function get( string $integration_id ): ?FiscalIntegrationInterface {
		$integration_id = $this->normalize_id( $integration_id );
		return $this->integrations[ $integration_id ] ?? null;
	}

	/**
	 * @return array<string,FiscalIntegrationInterface>
	 */
	public function all(): array {
		return $this->integrations;
	}

	/**
	 * @return array<string,FiscalIntegrationInterface>
	 */
	public function operational(): array {
		return array_filter(
			$this->integrations,
			static fn ( FiscalIntegrationInterface $integration ): bool => $integration->is_operational()
		);
	}

	private function normalize_id( string $integration_id ): string {
		$integration_id = strtolower( trim( $integration_id ) );
		return preg_replace( '/[^a-z0-9_-]/', '', $integration_id ) ?: '';
	}
}
