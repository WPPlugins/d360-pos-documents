<?php
/**
 * Document action result value object.
 *
 * @package Digitalizat360\Platform\Documents
 */

namespace Digitalizat360\Platform\Documents;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Represents the normalized result of a document action.
 */
final class DocumentActionResult {

	private bool $success;

	private string $action;

	private string $channel;

	private string $document_type;

	private string $message;

	private string $reference_id;

	/**
	 * @var array<string,mixed>
	 */
	private array $metadata;

	/**
	 * @var array<int,string>
	 */
	private array $errors;

	private string $action_id;

	private string $status;

	/**
	 * @param bool                 $success       Whether the action succeeded.
	 * @param string               $action        Action identifier.
	 * @param string               $channel       Channel identifier.
	 * @param string               $document_type Document type.
	 * @param string               $message       User-facing message.
	 * @param string               $reference_id  External reference ID.
	 * @param array<string,mixed>  $metadata      Result metadata.
	 * @param array<int,string>    $errors        Error messages.
	 * @param string               $action_id     Internal action UUID.
	 * @param string               $status        Normalized action status.
	 */
	public function __construct(
		bool $success,
		string $action,
		string $channel,
		string $document_type,
		string $message,
		string $reference_id = '',
		array $metadata = array(),
		array $errors = array(),
		string $action_id = '',
		string $status = ''
	) {
		$this->success = $success;
		$this->action = sanitize_key( $action );
		$this->channel = sanitize_key( $channel );
		$this->document_type = sanitize_key( $document_type );
		$this->message = $message;
		$this->reference_id = sanitize_text_field( $reference_id );
		$this->metadata = $metadata;
		$this->errors = array_values( array_map( 'strval', $errors ) );
		$this->action_id = sanitize_text_field( $action_id );
		$this->status = '' !== $status
			? sanitize_key( $status )
			: ( $success ? 'success' : 'failed' );
	}

	public function is_success(): bool {
		return $this->success;
	}

	public function get_message(): string {
		return $this->message;
	}

	public function get_action_id(): string {
		return $this->action_id;
	}

	public function get_status(): string {
		return $this->status;
	}

	public function get_channel(): string {
		return $this->channel;
	}

	/**
	 * @return array<string,mixed>
	 */
	public function get_metadata(): array {
		return $this->metadata;
	}

	/**
	 * @return array<string,mixed>
	 */
	public function to_array(): array {
		return array(
			'success' => $this->success,
			'action_id' => $this->action_id,
			'action' => $this->action,
			'channel' => $this->channel,
			'document' => $this->document_type,
			'status' => $this->status,
			'message' => $this->message,
			'reference_id' => $this->reference_id,
			'metadata' => $this->metadata,
			'errors' => $this->errors,
		);
	}
}
