<?php
/**
 * Fiscal integration contract.
 *
 * @package Digitalizat360\Fiscal
 */

namespace Digitalizat360\Fiscal;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Describes a fiscal integration without coupling the document engine to it.
 *
 * Implementations MUST report only capabilities that are actually available.
 * Architecture-only adapters are intentionally non-operational.
 */
interface FiscalIntegrationInterface {

	public function get_id(): string;

	public function get_label(): string;

	/**
	 * Returns an implementation status such as architecture_only or operational.
	 */
	public function get_status(): string;

	/**
	 * Whether this adapter can perform fiscal operations in the current release.
	 */
	public function is_operational(): bool;

	/**
	 * Returns fiscal document types understood by the integration.
	 *
	 * @return list<string>
	 */
	public function get_supported_document_types(): array;

	public function supports_document_type( string $document_type ): bool;

	/**
	 * Returns implemented capabilities only.
	 *
	 * A false value means the current release MUST NOT perform that operation.
	 *
	 * @return array<string,bool>
	 */
	public function get_capabilities(): array;
}
