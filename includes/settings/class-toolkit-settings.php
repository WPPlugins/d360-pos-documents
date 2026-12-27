<?php
/**
 * D360 POS Documents owned settings.
 *
 * @package Digitalizat360\POSToolkit\Settings
 */

namespace Digitalizat360\Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Single source of truth for the small set of settings owned by D360 POS Documents.
 *
 * Vendor settings (WooCommerce, VitePOS, PDF Invoices, SMTP and fiscal modules)
 * remain owned by their corresponding systems and are never duplicated here.
 */
final class ToolkitSettings {

	public const OPTION = 'd360_pos_toolkit_settings';

	/**
	 * @return array<string,mixed>
	 */
	public function all(): array {
		$stored = get_option( self::OPTION, array() );
		$stored = is_array( $stored ) ? $stored : array();

		$defaults = $this->defaults();
		return array_intersect_key( array_merge( $defaults, $stored ), $defaults );
	}

	/**
	 * @return array<string,mixed>
	 */
	public function defaults(): array {
		return array(
			'document_center_per_page'          => 20,
			'email_use_order_recipient_default' => true,
			'enhanced_vitepos_menu'              => true,
			'rectifying_enabled'                  => true,
			'rectifying_series_prefix'            => 'R',
			'rectifying_initial_number'           => 1,
			'rectifying_annual_suffix'            => true,
			'rectifying_annual_reset'             => true,
			'rectifying_automatic_issue'          => false,
		);
	}

	/**
	 * @param array<string,mixed> $input Raw settings.
	 * @return array<string,mixed>
	 */
	public function save( array $input ): array {
		$per_page = absint( $input['document_center_per_page'] ?? 20 );
		$allowed_per_page = array( 10, 20, 30, 50 );
		if ( ! in_array( $per_page, $allowed_per_page, true ) ) {
			$per_page = 20;
		}

		$annual_suffix = ! empty( $input['rectifying_annual_suffix'] );
		$settings = array(
			'document_center_per_page'          => $per_page,
			'email_use_order_recipient_default' => ! empty( $input['email_use_order_recipient_default'] ),
			'enhanced_vitepos_menu'              => ! empty( $input['enhanced_vitepos_menu'] ),
			'rectifying_enabled'                  => ! empty( $input['rectifying_enabled'] ),
			'rectifying_series_prefix'            => $this->sanitize_series( $input['rectifying_series_prefix'] ?? 'R' ),
			'rectifying_initial_number'           => max( 1, absint( $input['rectifying_initial_number'] ?? 1 ) ),
			'rectifying_annual_suffix'            => $annual_suffix,
			'rectifying_annual_reset'             => $annual_suffix && ! empty( $input['rectifying_annual_reset'] ),
			'rectifying_automatic_issue'          => ! empty( $input['rectifying_automatic_issue'] ),
		);

		update_option( self::OPTION, $settings, false );
		return $settings;
	}

	public function document_center_per_page(): int {
		$settings = $this->all();
		$value = absint( $settings['document_center_per_page'] ?? 20 );
		return in_array( $value, array( 10, 20, 30, 50 ), true ) ? $value : 20;
	}

	public function email_uses_order_recipient_by_default(): bool {
		$settings = $this->all();
		return ! empty( $settings['email_use_order_recipient_default'] );
	}

	public function enhanced_vitepos_menu_enabled(): bool {
		$settings = $this->all();
		return ! empty( $settings['enhanced_vitepos_menu'] );
	}

	public function rectifying_enabled(): bool { return ! empty( $this->all()['rectifying_enabled'] ); }
	public function rectifying_series_prefix(): string { return (string) $this->all()['rectifying_series_prefix']; }
	public function rectifying_initial_number(): int { return max( 1, absint( $this->all()['rectifying_initial_number'] ) ); }
	public function rectifying_annual_suffix(): bool { return ! empty( $this->all()['rectifying_annual_suffix'] ); }
	public function rectifying_annual_reset(): bool { return ! empty( $this->all()['rectifying_annual_reset'] ); }
	public function rectifying_automatic_issue(): bool { return ! empty( $this->all()['rectifying_automatic_issue'] ); }

	private function sanitize_series( $value ): string {
		$value = strtoupper( sanitize_text_field( (string) $value ) );
		$value = preg_replace( '/[^A-Z0-9_-]/', '', $value ) ?: 'R';
		return substr( $value, 0, 12 );
	}
}
