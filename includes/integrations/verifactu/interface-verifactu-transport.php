<?php
/**
 * VERI*FACTU transport contract.
 *
 * @package Digitalizat360\Integrations\Verifactu
 */

namespace Digitalizat360\Integrations\Verifactu;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use WP_Error;

/**
 * Sends one already-built official request without knowing order/domain details.
 */
interface VerifactuTransportInterface {
	/**
	 * @return array<string,mixed>|WP_Error
	 */
	public function submit( string $xml );
}
