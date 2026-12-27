<?php
/**
 * Document channel contract.
 *
 * @package Digitalizat360\Platform\Documents
 */

namespace Digitalizat360\Platform\Documents;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use WP_Error;

/**
 * Defines the behavior required by document delivery channels.
 */
interface DocumentChannelInterface {

	public function get_id(): string;

	public function supports_action( string $action ): bool;

	/**
	 * Returns the channel capability exposed to document clients.
	 *
	 * @param DocumentRequest     $request            Document request.
	 * @param bool                $document_available Whether the document can be generated.
	 * @param array<string,mixed> $context_defaults   Safe defaults resolved from the context.
	 *
	 * @return array<string,mixed>
	 */
	public function get_capability(
		DocumentRequest $request,
		bool $document_available,
		array $context_defaults
	): array;

	/**
	 * Resolves and validates the destination used by the channel.
	 *
	 * @return string|WP_Error
	 */
	public function resolve_destination( DocumentActionRequest $request );

	/**
	 * Delivers or prepares delivery of a materialized document.
	 *
	 * @return DocumentActionResult|WP_Error
	 */
	public function deliver(
		DocumentAsset $asset,
		DocumentActionRequest $request
	);

	public function mask_destination( string $destination ): string;
}
