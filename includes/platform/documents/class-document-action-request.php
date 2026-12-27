<?php
/**
 * Document action request value object.
 *
 * @package Digitalizat360\Platform\Documents
 */

namespace Digitalizat360\Platform\Documents;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use InvalidArgumentException;

/**
 * Represents an action requested for a document.
 */
final class DocumentActionRequest {

	private DocumentRequest $document_request;

	private string $action;

	private string $channel;

	/**
	 * @var array<string,mixed>
	 */
	private array $options;

	private int $actor_id;

	private string $idempotency_key;

	private string $action_id;

	/**
	 * @param DocumentRequest     $document_request Document request.
	 * @param string              $action           Action identifier.
	 * @param string              $channel          Channel identifier.
	 * @param array<string,mixed> $options          Action options.
	 * @param int                 $actor_id         WordPress user ID.
	 * @param string              $idempotency_key  Client idempotency key.
	 * @param string              $action_id        Server-generated action UUID.
	 */
	public function __construct(
		DocumentRequest $document_request,
		string $action,
		string $channel,
		array $options,
		int $actor_id,
		string $idempotency_key = '',
		string $action_id = ''
	) {
		$action = self::normalize_key( $action );
		$channel = self::normalize_key( $channel );

		if ( '' === $action || '' === $channel ) {
			throw new InvalidArgumentException( 'Document action and channel are required.' );
		}

		$this->document_request = $document_request;
		$this->action = $action;
		$this->channel = $channel;
		$this->options = $options;
		$this->actor_id = max( 0, $actor_id );
		$this->idempotency_key = substr(
			preg_replace( '/[^a-zA-Z0-9._:-]/', '', $idempotency_key ) ?: '',
			0,
			128
		);
		$this->action_id = self::normalize_action_id( $action_id );
	}

	public function get_document_request(): DocumentRequest {
		return $this->document_request;
	}

	public function get_action(): string {
		return $this->action;
	}

	public function get_channel(): string {
		return $this->channel;
	}

	/**
	 * @return array<string,mixed>
	 */
	public function get_options(): array {
		return $this->options;
	}

	/**
	 * @param string $key     Option key.
	 * @param mixed  $default Default value.
	 *
	 * @return mixed
	 */
	public function get_option( string $key, $default = null ) {
		return array_key_exists( $key, $this->options ) ? $this->options[ $key ] : $default;
	}

	public function get_actor_id(): int {
		return $this->actor_id;
	}

	public function get_idempotency_key(): string {
		return $this->idempotency_key;
	}

	public function get_action_id(): string {
		return $this->action_id;
	}

	/**
	 * Creates an internal copy with trusted, server-resolved options.
	 *
	 * @param array<string,mixed> $options Replacement options.
	 */
	public function with_options( array $options ): self {
		return new self(
			$this->document_request,
			$this->action,
			$this->channel,
			$options,
			$this->actor_id,
			$this->idempotency_key,
			$this->action_id
		);
	}

	private static function normalize_key( string $value ): string {
		$value = strtolower( trim( $value ) );
		return preg_replace( '/[^a-z0-9_-]/', '', $value ) ?: '';
	}

	private static function normalize_action_id( string $action_id ): string {
		$action_id = strtolower( trim( $action_id ) );

		if ( preg_match( '/^[a-f0-9]{8}-[a-f0-9]{4}-[1-5][a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/', $action_id ) ) {
			return $action_id;
		}

		if ( function_exists( 'wp_generate_uuid4' ) ) {
			return wp_generate_uuid4();
		}

		$data = random_bytes( 16 );
		$data[6] = chr( ( ord( $data[6] ) & 0x0f ) | 0x40 );
		$data[8] = chr( ( ord( $data[8] ) & 0x3f ) | 0x80 );

		return vsprintf(
			'%s%s-%s-%s-%s-%s%s%s',
			str_split( bin2hex( $data ), 4 )
		);
	}
}
