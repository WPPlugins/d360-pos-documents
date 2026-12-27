<?php
/**
 * Document request value object.
 *
 * @package Digitalizat360\Platform\Documents
 */

namespace Digitalizat360\Platform\Documents;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use InvalidArgumentException;

/**
 * Represents a request for a document.
 */
final class DocumentRequest {

	private string $context_type;

	private int $context_id;

	private string $document_type;

	private string $format;

	/**
	 * @var array<string, mixed>
	 */
	private array $options;

	/**
	 * @param string               $context_type  Context type.
	 * @param int                  $context_id    Context identifier.
	 * @param string               $document_type Document type.
	 * @param string               $format        Output format.
	 * @param array<string, mixed> $options       Provider options.
	 */
	public function __construct(
		string $context_type,
		int $context_id,
		string $document_type,
		string $format = 'pdf',
		array $options = array()
	) {
		$context_type  = self::normalize_key( $context_type );
		$document_type = self::normalize_key( $document_type );
		$format        = self::normalize_key( $format );

		if ( '' === $context_type ) {
			throw new InvalidArgumentException( 'Document context type is required.' );
		}

		if ( $context_id <= 0 ) {
			throw new InvalidArgumentException( 'Document context ID must be greater than zero.' );
		}

		if ( '' === $document_type ) {
			throw new InvalidArgumentException( 'Document type is required.' );
		}

		if ( '' === $format ) {
			throw new InvalidArgumentException( 'Document format is required.' );
		}

		$this->context_type  = $context_type;
		$this->context_id    = $context_id;
		$this->document_type = $document_type;
		$this->format        = $format;
		$this->options       = $options;
	}

	public function get_context_type(): string {
		return $this->context_type;
	}

	public function get_context_id(): int {
		return $this->context_id;
	}

	public function get_document_type(): string {
		return $this->document_type;
	}

	public function get_format(): string {
		return $this->format;
	}

	/**
	 * @return array<string, mixed>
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

	private static function normalize_key( string $value ): string {
		$value = strtolower( trim( $value ) );
		return preg_replace( '/[^a-z0-9_-]/', '', $value ) ?: '';
	}
}
