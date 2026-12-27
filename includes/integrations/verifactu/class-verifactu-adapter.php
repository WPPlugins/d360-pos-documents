<?php
/**
 * VERI*FACTU operational adapter descriptor.
 *
 * @package Digitalizat360\Integrations\Verifactu
 */

namespace Digitalizat360\Integrations\Verifactu;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use Digitalizat360\Fiscal\FiscalIntegrationInterface;

/**
 * Reports the capabilities implemented by the operational VERI*FACTU module.
 */
final class VerifactuAdapter implements FiscalIntegrationInterface {

	public const ID = 'verifactu';
	public const STATUS_OPERATIONAL_RC = 'coming_soon';
	public const DOCUMENT_TYPE_INVOICE = 'invoice';
	public const DOCUMENT_TYPE_SIMPLIFIED_INVOICE = 'simplified_invoice';

	public function get_id(): string { return self::ID; }
	public function get_label(): string { return 'VERI*FACTU'; }
	public function get_status(): string { return self::STATUS_OPERATIONAL_RC; }
	public function is_operational(): bool { return false; }

	/** @return list<string> */
	public function get_supported_document_types(): array {
		return array( self::DOCUMENT_TYPE_INVOICE, self::DOCUMENT_TYPE_SIMPLIFIED_INVOICE );
	}

	public function supports_document_type( string $document_type ): bool {
		return in_array( strtolower( trim( $document_type ) ), $this->get_supported_document_types(), true );
	}

	/** @return array<string,bool> */
	public function get_capabilities(): array {
		return array(
			'creates_fiscal_records' => true,
			'submits_fiscal_records' => true,
			'embeds_tax_qr' => true,
			'creates_cancellation_records' => true,
			'retries_transport_failures' => true,
			'signs_records' => false,
			'keeps_fiscal_event_log' => false,
			'declares_compliance' => false,
		);
	}
}
