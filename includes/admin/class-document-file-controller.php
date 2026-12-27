<?php
/**
 * Secure document file controller.
 *
 * @package Digitalizat360\POSToolkit\Admin
 */

namespace Digitalizat360\Admin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use Digitalizat360\Platform\Documents\DocumentRequest;
use Digitalizat360\Platform\Documents\DocumentService;
use Digitalizat360\Sources\WooCommerce\WooCommerceOrderSource;
use InvalidArgumentException;
use WP_Error;

/**
 * Streams document assets for preview, download and reprint without exposing local paths.
 */
final class DocumentFileController {

	public const ACTION = 'd360_document_file';

	private DocumentService $document_service;

	private WooCommerceOrderSource $order_source;

	public function __construct(
		DocumentService $document_service,
		WooCommerceOrderSource $order_source
	) {
		$this->document_service = $document_service;
		$this->order_source = $order_source;

		add_action( 'admin_post_' . self::ACTION, array( $this, 'handle' ) );
	}

	public static function build_url( int $order_id, string $mode ): string {
		$mode = in_array( $mode, array( 'preview', 'download', 'print' ), true ) ? $mode : 'preview';
		return esc_url_raw(
			add_query_arg(
				array(
					'action' => self::ACTION,
					'order_id' => $order_id,
					'mode' => $mode,
					'_wpnonce' => wp_create_nonce( self::ACTION ),
				),
				admin_url( 'admin-post.php' )
			)
		);
	}

	public function handle(): void {
		check_admin_referer( self::ACTION );
		$order_id = isset( $_GET['order_id'] ) ? absint( wp_unslash( $_GET['order_id'] ) ) : 0;
		$mode = isset( $_GET['mode'] ) ? sanitize_key( wp_unslash( $_GET['mode'] ) ) : 'preview';
		$mode = in_array( $mode, array( 'preview', 'download', 'print' ), true ) ? $mode : 'preview';

		if ( ! $this->order_source->current_user_can_manage_documents() ) {
			wp_die(
				esc_html__( 'You are not allowed to access this document.', 'd360-pos-documents' ),
				esc_html__( 'Access denied', 'd360-pos-documents' ),
				array( 'response' => 403 )
			);
		}

		if ( $order_id <= 0 ) {
			$this->render_error(
				new WP_Error(
					'd360_invalid_document_order',
					__( 'The requested order is not valid.', 'd360-pos-documents' ),
					array( 'status' => 400 )
				)
			);
		}

		try {
			$request = new DocumentRequest(
				WooCommerceOrderSource::CONTEXT_TYPE,
				$order_id,
				'invoice',
				'pdf'
			);
		} catch ( InvalidArgumentException $exception ) {
			$this->render_error(
				new WP_Error(
					'd360_invalid_document_request',
					__( 'The document request is not valid.', 'd360-pos-documents' ),
					array( 'status' => 400 )
				)
			);
		}

		$asset = $this->document_service->materialize( $request );

		if ( is_wp_error( $asset ) ) {
			$this->render_error( $asset );
		}

		$path = $asset->get_local_path();
		if ( ! is_file( $path ) || ! is_readable( $path ) ) {
			$this->render_error(
				new WP_Error(
					'd360_document_file_unreadable',
					__( 'The document file is not available.', 'd360-pos-documents' )
				)
			);
		}

		while ( ob_get_level() > 0 ) {
			ob_end_clean();
		}

		nocache_headers();
		header( 'X-Content-Type-Options: nosniff' );
		header( 'Content-Type: ' . $asset->get_mime_type() );
		$size = filesize( $path );
		if ( false !== $size ) {
			header( 'Content-Length: ' . (string) $size );
		}
		$disposition = 'download' === $mode ? 'attachment' : 'inline';
		$filename = sanitize_file_name( $asset->get_filename() );
		header(
			'Content-Disposition: ' . $disposition
			. '; filename="' . $filename . '"'
			. "; filename*=UTF-8''" . rawurlencode( $filename )
		);

		global $wp_filesystem;
		if ( ! function_exists( 'WP_Filesystem' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}
		WP_Filesystem();
		echo $wp_filesystem ? $wp_filesystem->get_contents( $path ) : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Binary document (PDF) streamed to the browser.
		exit;
	}


	private function render_error( WP_Error $error ): void {
		$status = $error->get_error_data();
		$status = is_array( $status ) && isset( $status['status'] ) ? absint( $status['status'] ) : 424;

		wp_die(
			esc_html( $error->get_error_message() ),
			esc_html__( 'Document not available', 'd360-pos-documents' ),
			array( 'response' => (int) $status )
		);
	}
}
