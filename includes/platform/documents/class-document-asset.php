<?php
/**
 * Materialized document value object.
 *
 * @package Digitalizat360\Platform\Documents
 */

namespace Digitalizat360\Platform\Documents;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use InvalidArgumentException;

/**
 * Represents a materialized document ready for an action channel.
 */
final class DocumentAsset {

	private string $document_type;

	private string $format;

	private string $mime_type;

	private string $filename;

	private string $local_path;

	private string $source;

	private bool $temporary;

	private int $size;

	/**
	 * @var array<string,mixed>
	 */
	private array $metadata;

	private string $open_url;

	/**
	 * @param string               $document_type Document type.
	 * @param string               $format        Output format.
	 * @param string               $mime_type     MIME type.
	 * @param string               $filename      Filename.
	 * @param string               $local_path    Local filesystem path.
	 * @param string               $source        Provider source.
	 * @param bool                 $temporary     Whether the asset is temporary.
	 * @param int                  $size          File size in bytes.
	 * @param array<string,mixed>  $metadata      Additional metadata.
	 * @param string               $open_url      Official URL used to open the document.
	 */
	public function __construct(
		string $document_type,
		string $format,
		string $mime_type,
		string $filename,
		string $local_path,
		string $source,
		bool $temporary = true,
		int $size = 0,
		array $metadata = array(),
		string $open_url = ''
	) {
		if ( '' === trim( $document_type ) || '' === trim( $format ) ) {
			throw new InvalidArgumentException( 'Document type and format are required.' );
		}

		if ( '' === trim( $filename ) || '' === trim( $local_path ) ) {
			throw new InvalidArgumentException( 'Document filename and path are required.' );
		}

		$this->document_type = sanitize_key( $document_type );
		$this->format = sanitize_key( $format );
		$this->mime_type = sanitize_mime_type( $mime_type );
		$this->filename = sanitize_file_name( $filename );
		$this->local_path = $local_path;
		$this->source = sanitize_key( $source );
		$this->temporary = $temporary;
		$this->size = max( 0, $size );
		$this->metadata = $metadata;
		$this->open_url = '' !== $open_url ? esc_url_raw( $open_url ) : '';
	}

	public function get_document_type(): string {
		return $this->document_type;
	}

	public function get_format(): string {
		return $this->format;
	}

	public function get_mime_type(): string {
		return $this->mime_type;
	}

	public function get_filename(): string {
		return $this->filename;
	}

	public function get_local_path(): string {
		return $this->local_path;
	}

	public function get_source(): string {
		return $this->source;
	}

	public function is_temporary(): bool {
		return $this->temporary;
	}

	public function get_size(): int {
		return $this->size;
	}

	public function get_open_url(): string {
		return $this->open_url;
	}

	/**
	 * @return array<string,mixed>
	 */
	public function get_metadata(): array {
		return $this->metadata;
	}

	/**
	 * @param string $key     Metadata key.
	 * @param mixed  $default Default value.
	 *
	 * @return mixed
	 */
	public function get_meta( string $key, $default = null ) {
		return array_key_exists( $key, $this->metadata ) ? $this->metadata[ $key ] : $default;
	}
}
