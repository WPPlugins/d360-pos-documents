<?php
/**
 * TicketBAI territory registry.
 *
 * @package Digitalizat360\Integrations\TicketBai
 */

namespace Digitalizat360\Integrations\TicketBai;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use InvalidArgumentException;

/**
 * Keeps territorial differences explicit so no future TicketBAI implementation
 * can silently assume that the three foral administrations share one transport.
 */
final class TicketBaiTerritoryRegistry {

	/** @var array<string,TicketBaiTerritoryProfile> */
	private array $profiles = array();

	public function __construct() {
		$this->register_defaults();
	}

	public function register( TicketBaiTerritoryProfile $profile ): void {
		$id = $profile->get_id();

		if ( isset( $this->profiles[ $id ] ) ) {
			throw new InvalidArgumentException( esc_html( 'TicketBAI territory is already registered: ' . $id ) );
		}

		$this->profiles[ $id ] = $profile;
	}

	public function get( string $territory_id ): ?TicketBaiTerritoryProfile {
		$territory_id = strtolower( trim( $territory_id ) );
		$territory_id = preg_replace( '/[^a-z0-9_-]/', '', $territory_id ) ?: '';
		return $this->profiles[ $territory_id ] ?? null;
	}

	/** @return array<string,TicketBaiTerritoryProfile> */
	public function all(): array { return $this->profiles; }

	private function register_defaults(): void {
		$this->register(
			new TicketBaiTerritoryProfile(
				'araba',
				'Álava / Araba',
				'Diputación Foral de Álava',
				'ticketbai_rest',
				false,
				'1.2.2'
			)
		);

		$this->register(
			new TicketBaiTerritoryProfile(
				'bizkaia',
				'Bizkaia',
				'Diputación Foral de Bizkaia',
				'batuz_lroe',
				true,
				'1.2.2'
			)
		);

		$this->register(
			new TicketBaiTerritoryProfile(
				'gipuzkoa',
				'Gipuzkoa',
				'Diputación Foral de Gipuzkoa',
				'territorial_service',
				false,
				null
			)
		);
	}
}
