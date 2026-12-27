<?php
/** Peripheral commercial provider contract. */
namespace Digitalizat360\Commercial;

if ( ! defined( 'ABSPATH' ) ) { exit; }

interface CommercialProviderInterface {
	public function provider_id(): string;
	public function is_connected(): bool;
	public function status(): CommercialStatus;
}
