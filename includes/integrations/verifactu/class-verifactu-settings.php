<?php
/**
 * VERI*FACTU settings and readiness.
 *
 * @package Digitalizat360\Integrations\Verifactu
 */

namespace Digitalizat360\Integrations\Verifactu;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Central configuration source for the VERI*FACTU module.
 */
final class VerifactuSettings {

	public const OPTION = 'd360_verifactu_settings';
	public const ENV_TEST = 'test';
	public const ENV_PRODUCTION = 'production';

	/**
	 * Producer of the invoicing system and system identifier, as stated in the
	 * responsible declaration (art. 13 RD 1007/2023). Fixed in the code: the shop
	 * using the plugin cannot change them.
	 */
	public const PRODUCER_NAME = 'MOLINA RODRIGUEZ ELISABET MACARENA';
	public const SYSTEM_NAME   = 'D360 POS Documents';
	public const SYSTEM_ID     = 'D3';

	/**
	 * Producer tax ID, read from the responsible declaration that ships only in the Pro
	 * build (legal__premium_only/), so it never appears in the free version's code.
	 */
	public static function producer_nif(): string {
		static $nif = null;
		if ( null === $nif ) {
			$nif  = '';
			$file = D360_POS_TOOLKIT_PATH . 'legal__premium_only/declaracion-responsable.php';
			if ( is_readable( $file ) ) {
				$data = include $file;
				$nif  = is_array( $data ) ? strtoupper( trim( (string) ( $data['nif'] ?? '' ) ) ) : '';
			}
		}
		return $nif;
	}

	/**
	 * @return array<string,mixed>
	 */
	public function all(): array {
		$stored = get_option( self::OPTION, array() );
		$stored = is_array( $stored ) ? $stored : array();

		// The producer is the manufacturer of this software (Digitalizat360), not the shop using it:
		// these values match the responsible declaration and cannot be changed per site.
		return array_merge( $this->defaults(), $stored, self::producer() );
	}

	/** @return array{producer_name:string,producer_nif:string,system_id:string} */
	public static function producer(): array {
		return array(
			'producer_name' => self::PRODUCER_NAME,
			'producer_nif'  => self::producer_nif(),
			'system_id'     => self::SYSTEM_ID,
		);
	}

	/**
	 * @return array<string,mixed>
	 */
	public function defaults(): array {
		return array(
			'enabled'                   => false,
			'environment'               => self::ENV_TEST,
			'production_ready'          => false,
			'issuer_name'               => '',
			'issuer_nif'                => '',
			'producer_name'             => self::PRODUCER_NAME,
			'producer_nif'              => self::producer_nif(),
			'system_id'                 => self::SYSTEM_ID,
			'installation_number'       => '',
			'customer_tax_id_meta_key'  => '_billing_nif',
			'simplified_enabled'        => false,
			'simplified_max'            => '400.00',
			'simplified_prefix'         => 'TPV-',
			'simplified_acknowledged'   => false,
			'retry_minutes'             => 15,
		);
	}

	/**
	 * Sanitizes and persists settings.
	 *
	 * @param array<string,mixed> $input Settings input.
	 * @return array<string,mixed>
	 */
	public function save( array $input ): array {
		$current = $this->all();
		$environment = (string) ( $input['environment'] ?? $current['environment'] );
		$environment = self::ENV_PRODUCTION === $environment ? self::ENV_PRODUCTION : self::ENV_TEST;

		$installation = $this->sanitize_short_text( (string) ( $input['installation_number'] ?? $current['installation_number'] ) );
		if ( '' === $installation ) {
			$installation = $this->create_installation_number();
		}

		$settings = array(
			'enabled'                  => ! empty( $input['enabled'] ),
			'environment'              => $environment,
			'production_ready'         => ! empty( $input['production_ready'] ),
			'issuer_name'              => $this->sanitize_name( (string) ( $input['issuer_name'] ?? '' ) ),
			'issuer_nif'               => $this->sanitize_nif( (string) ( $input['issuer_nif'] ?? '' ) ),
			'installation_number'      => substr( $installation, 0, 100 ),
			'customer_tax_id_meta_key' => $this->sanitize_meta_key( (string) ( $input['customer_tax_id_meta_key'] ?? '_billing_nif' ) ),
			'simplified_enabled'       => ! empty( $input['simplified_enabled'] ),
			'simplified_max'           => $this->sanitize_amount( $input['simplified_max'] ?? '400.00', '400.00' ),
			'simplified_prefix'        => substr( $this->sanitize_series_prefix( (string) ( $input['simplified_prefix'] ?? 'TPV-' ) ), 0, 20 ),
			'simplified_acknowledged'  => ! empty( $input['simplified_acknowledged'] ),
			'retry_minutes'            => max( 5, min( 1440, (int) ( $input['retry_minutes'] ?? 15 ) ) ),
		);

		if ( self::ENV_PRODUCTION === $environment && ( empty( $settings['production_ready'] ) || ! $this->is_production_release() ) ) {
			$settings['enabled'] = false;
		}

		update_option( self::OPTION, $settings, false );
		return $settings;
	}

	public function is_enabled(): bool {
		$settings = $this->all();
		return ! empty( $settings['enabled'] );
	}

	public function get_environment(): string {
		$settings = $this->all();
		return self::ENV_PRODUCTION === $settings['environment'] ? self::ENV_PRODUCTION : self::ENV_TEST;
	}

	/**
	 * Production is a build-level decision because the producer declaration belongs to this exact release.
	 */
	public function is_production_release(): bool {
		return defined( 'D360_VERIFACTU_PRODUCTION_RELEASE' ) && true === D360_VERIFACTU_PRODUCTION_RELEASE;
	}

	public function get_endpoint(): string {
		if ( self::ENV_PRODUCTION === $this->get_environment() ) {
			return 'https://www1.agenciatributaria.gob.es/wlpl/TIKE-CONT/ws/SistemaFacturacion/VerifactuSOAP';
		}

		return 'https://prewww1.aeat.es/wlpl/TIKE-CONT/ws/SistemaFacturacion/VerifactuSOAP';
	}

	public function get_qr_base_url(): string {
		if ( self::ENV_PRODUCTION === $this->get_environment() ) {
			return 'https://www2.agenciatributaria.gob.es/wlpl/TIKE-CONT/ValidarQR';
		}

		return 'https://prewww2.aeat.es/wlpl/TIKE-CONT/ValidarQR';
	}

	/**
	 * @return array<string,mixed>
	 */
	public function readiness( ?VerifactuCertificateStore $certificate_store = null ): array {
		$settings = $this->all();
		$errors = array();
		$warnings = array();

		if ( '' === (string) $settings['issuer_name'] ) {
			$errors[] = 'Falta la razón social del obligado a expedir factura.';
		}
		if ( ! $this->is_valid_nif( (string) $settings['issuer_nif'] ) ) {
			$errors[] = 'El NIF del obligado no tiene un formato válido.';
		}
		if ( '' === (string) $settings['producer_name'] ) {
			$errors[] = 'Falta la razón social del productor del sistema.';
		}
		if ( ! $this->is_valid_nif( (string) $settings['producer_nif'] ) ) {
			$errors[] = 'El NIF del productor no tiene un formato válido.';
		}
		if ( '' === (string) $settings['installation_number'] ) {
			$errors[] = 'Falta el número de instalación.';
		}
		if ( empty( $settings['system_id'] ) ) {
			$errors[] = 'Falta el identificador del sistema informático.';
		}
		if ( ! empty( $settings['simplified_enabled'] ) && empty( $settings['simplified_acknowledged'] ) ) {
			$errors[] = 'Debe confirmarse la responsabilidad sobre el uso de factura simplificada.';
		}
		if ( self::ENV_PRODUCTION === $settings['environment'] && empty( $settings['production_ready'] ) ) {
			$errors[] = 'El entorno de producción requiere la confirmación de preparación comercial y fiscal.';
		}
		if ( self::ENV_PRODUCTION === $settings['environment'] && ! $this->is_production_release() ) {
			$errors[] = 'Esta release candidate está bloqueada para producción hasta completar una prueba real AEAT y publicar la declaración responsable definitiva de esta versión.';
		}
		if ( self::ENV_TEST === $settings['environment'] ) {
			$warnings[] = 'El módulo está configurado en el entorno de pruebas de la AEAT.';
		}
		if ( null !== $certificate_store && ! $certificate_store->has_certificate() ) {
			$errors[] = 'Falta un certificado PKCS#12 válido para autenticar la remisión.';
		}

		return array(
			'ready'    => empty( $errors ),
			'errors'   => $errors,
			'warnings' => $warnings,
			'enabled'  => ! empty( $settings['enabled'] ),
			'environment' => (string) $settings['environment'],
		);
	}

	public function is_valid_nif( string $nif ): bool {
		$nif = $this->sanitize_nif( $nif );
		return 1 === preg_match( '/^[A-Z0-9][A-Z0-9]{7}[A-Z0-9]$/', $nif );
	}

	public function sanitize_nif( string $nif ): string {
		return strtoupper( preg_replace( '/[^A-Z0-9]/i', '', trim( $nif ) ) ?: '' );
	}

	private function sanitize_name( string $value ): string {
		$value = trim( wp_strip_all_tags( $value ) );
		$value = preg_replace( '/\s+/u', ' ', $value ) ?: '';
		return function_exists( 'mb_substr' ) ? mb_substr( $value, 0, 120, 'UTF-8' ) : substr( $value, 0, 120 );
	}

	private function sanitize_short_text( string $value ): string {
		return substr( preg_replace( '/[^A-Za-z0-9._:-]/', '', trim( $value ) ) ?: '', 0, 100 );
	}

	private function sanitize_meta_key( string $value ): string {
		$value = strtolower( trim( $value ) );
		$value = preg_replace( '/[^a-z0-9_-]/', '', $value ) ?: '';
		return '' !== $value ? $value : '_billing_nif';
	}

	private function sanitize_amount( mixed $value, string $fallback ): string {
		$value = str_replace( ',', '.', trim( (string) $value ) );
		if ( ! is_numeric( $value ) || (float) $value < 0 ) {
			return $fallback;
		}
		return number_format( (float) $value, 2, '.', '' );
	}

	private function sanitize_series_prefix( string $value ): string {
		$value = strtoupper( trim( $value ) );
		$value = preg_replace( '/[^A-Z0-9._\/-]/', '', $value ) ?: '';
		return '' !== $value ? $value : 'TPV-';
	}

	private function create_installation_number(): string {
		if ( function_exists( 'wp_generate_uuid4' ) ) {
			return substr( str_replace( '-', '', wp_generate_uuid4() ), 0, 32 );
		}
		return substr( hash( 'sha256', __FILE__ . microtime( true ) ), 0, 32 );
	}
}
