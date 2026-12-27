<?php
/**
 * TicketBAI territory profile.
 *
 * @package Digitalizat360\Integrations\TicketBai
 */

namespace Digitalizat360\Integrations\TicketBai;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use InvalidArgumentException;

/**
 * Immutable description of a TicketBAI territorial implementation boundary.
 *
 * No endpoint, credential or transport logic belongs in this value object.
 */
final class TicketBaiTerritoryProfile {

	private string $id;
	private string $label;
	private string $authority;
	private string $submission_channel;
	private bool $requires_lroe;
	private ?string $verified_schema_reference;

	public function __construct(
		string $id,
		string $label,
		string $authority,
		string $submission_channel,
		bool $requires_lroe = false,
		?string $verified_schema_reference = null
	) {
		$id = strtolower( trim( $id ) );
		$id = preg_replace( '/[^a-z0-9_-]/', '', $id ) ?: '';

		if ( '' === $id || '' === trim( $label ) || '' === trim( $authority ) || '' === trim( $submission_channel ) ) {
			throw new InvalidArgumentException( 'TicketBAI territory profile requires complete identity fields.' );
		}

		$this->id = $id;
		$this->label = trim( $label );
		$this->authority = trim( $authority );
		$this->submission_channel = trim( $submission_channel );
		$this->requires_lroe = $requires_lroe;
		$this->verified_schema_reference = null === $verified_schema_reference ? null : trim( $verified_schema_reference );
	}

	public function get_id(): string { return $this->id; }
	public function get_label(): string { return $this->label; }
	public function get_authority(): string { return $this->authority; }
	public function get_submission_channel(): string { return $this->submission_channel; }
	public function requires_lroe(): bool { return $this->requires_lroe; }
	public function get_verified_schema_reference(): ?string { return $this->verified_schema_reference; }

	/**
	 * Requirements common to the TicketBAI software boundary.
	 *
	 * These flags describe requirements, not capabilities implemented by Documents.
	 *
	 * @return array<string,bool>
	 */
	public function get_common_requirements(): array {
		return array(
			'software_registry' => true,
			'electronic_signature' => true,
			'invoice_chain' => true,
			'ticketbai_identifier' => true,
			'ticketbai_qr' => true,
			'xml_preservation' => true,
		);
	}
}
