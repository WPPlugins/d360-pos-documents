<?php
/** Safe default commercial provider. */
namespace Digitalizat360\Commercial;

if ( ! defined( 'ABSPATH' ) ) { exit; }

final class OfflineCommercialProvider implements CommercialProviderInterface {
	public const ID = 'offline';
	public const UPGRADE_URL = 'https://digitalizat360.com/producto/digitalizat360-pos-toolkit/';

	public function provider_id(): string { return self::ID; }
	public function is_connected(): bool { return false; }
	public function status(): CommercialStatus {
		return new CommercialStatus( 'not_connected', 'not_managed', false, self::UPGRADE_URL, null );
	}
}
