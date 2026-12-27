<?php
/**
 * TicketBAI architecture-only adapter descriptor.
 *
 * @package Digitalizat360\Integrations\TicketBai
 */

namespace Digitalizat360\Integrations\TicketBai;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use Digitalizat360\Fiscal\FiscalIntegrationInterface;

/**
 * Declares the TicketBAI product boundary without performing fiscal operations.
 */
final class TicketBaiAdapter implements FiscalIntegrationInterface {

	public const ID = 'ticketbai';
	public const STATUS_ARCHITECTURE_ONLY = 'coming_soon';
	public const DOCUMENT_TYPE_INVOICE = 'invoice';
	public const DOCUMENT_TYPE_SIMPLIFIED_INVOICE = 'simplified_invoice';

	private TicketBaiTerritoryRegistry $territories;

	public function __construct( ?TicketBaiTerritoryRegistry $territories = null ) {
		$this->territories = $territories ?? new TicketBaiTerritoryRegistry();
	}

	public function get_id(): string { return self::ID; }
	public function get_label(): string { return 'TicketBAI'; }
	public function get_status(): string { return self::STATUS_ARCHITECTURE_ONLY; }
	public function is_operational(): bool { return false; }

	/** @return list<string> */
	public function get_supported_document_types(): array {
		return array( self::DOCUMENT_TYPE_INVOICE, self::DOCUMENT_TYPE_SIMPLIFIED_INVOICE );
	}

	public function supports_document_type( string $document_type ): bool {
		return in_array( strtolower( trim( $document_type ) ), $this->get_supported_document_types(), true );
	}

	/**
	 * Every capability remains false until the corresponding territorial flow has
	 * passed official test-environment QA and the software registration step.
	 *
	 * @return array<string,bool>
	 */
	public function get_capabilities(): array {
		return array(
			'creates_ticketbai_xml' => false,
			'signs_ticketbai_xml' => false,
			'submits_ticketbai_records' => false,
			'embeds_ticketbai_identifier' => false,
			'embeds_ticketbai_qr' => false,
			'creates_cancellation_files' => false,
			'supports_corrections' => false,
			'supports_batuz_lroe' => false,
			'registered_guarantee_software' => false,
		);
	}

	public function get_territories(): TicketBaiTerritoryRegistry { return $this->territories; }
}
