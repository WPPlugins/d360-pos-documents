<?php
/**
 * Document channel registry.
 *
 * @package Digitalizat360\Platform\Documents
 */

namespace Digitalizat360\Platform\Documents;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use InvalidArgumentException;

/**
 * Stores the document channels available to the action service.
 */
final class DocumentChannelRegistry {

	/**
	 * @var array<string,DocumentChannelInterface>
	 */
	private array $channels = array();

	public function register( DocumentChannelInterface $channel ): void {
		$channel_id = sanitize_key( $channel->get_id() );

		if ( '' === $channel_id ) {
			throw new InvalidArgumentException( 'Document channel ID is required.' );
		}

		$this->channels[ $channel_id ] = $channel;
	}

	public function get( string $channel_id ): ?DocumentChannelInterface {
		$channel_id = sanitize_key( $channel_id );
		return $this->channels[ $channel_id ] ?? null;
	}

	/**
	 * @return array<string,DocumentChannelInterface>
	 */
	public function all(): array {
		return $this->channels;
	}
}
