<?php
/**
 * WhatsApp transport contract.
 *
 * @package Digitalizat360\Channels\WhatsApp
 */

namespace Digitalizat360\Channels\WhatsApp;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use Digitalizat360\Platform\Documents\DocumentActionRequest;
use Digitalizat360\Platform\Documents\DocumentAsset;
use WP_Error;

/**
 * Allows WhatsApp delivery modes to evolve without changing the channel.
 */
interface WhatsAppTransportInterface {

	public function get_id(): string;

	public function get_mode(): string;

	/**
	 * @return array<string,mixed>|WP_Error
	 */
	public function deliver(
		DocumentAsset $asset,
		DocumentActionRequest $request,
		string $destination,
		string $message
	);
}
