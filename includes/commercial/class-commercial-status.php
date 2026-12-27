<?php
/** Immutable commercial account snapshot. */
namespace Digitalizat360\Commercial;

if ( ! defined( 'ABSPATH' ) ) { exit; }

final class CommercialStatus {
	public function __construct(
		private string $account_status,
		private string $license_status,
		private bool $updates_configured,
		private string $upgrade_url,
		private ?string $customer_portal_url = null
	) {}

	public function account_status(): string { return $this->account_status; }
	public function license_status(): string { return $this->license_status; }
	public function updates_configured(): bool { return $this->updates_configured; }
	public function upgrade_url(): string { return $this->upgrade_url; }
	public function customer_portal_url(): ?string { return $this->customer_portal_url; }
}
