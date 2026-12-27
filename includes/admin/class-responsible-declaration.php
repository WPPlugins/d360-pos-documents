<?php
/**
 * Shows the producer's responsible declaration (art. 13 RD 1007/2023) inside the plugin.
 *
 * The declaration data lives in legal__premium_only/declaracion-responsable.php and the signed
 * copy in legal__premium_only/declaracion-responsable-firmada.pdf (Pro build only). Both ship only with a version
 * whose VERI*FACTU module is complete; until then the screen says so plainly.
 *
 * @package Digitalizat360\Admin
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class D360_Responsible_Declaration {

	/** @return array<string,string>|null */
	public static function data(): ?array {
		$file = D360_POS_TOOLKIT_PATH . 'legal__premium_only/declaracion-responsable.php';
		if ( ! is_readable( $file ) ) {
			return null;
		}
		$data = include $file;
		return is_array( $data ) && ! empty( $data['version'] ) && D360_POS_TOOLKIT_VERSION === $data['version'] ? $data : null;
	}

	private static function signed_file(): string {
		return D360_POS_TOOLKIT_PATH . 'legal__premium_only/declaracion-responsable-firmada.pdf';
	}

	/** Admin-only link: the signed PDF is not reachable through a public URL. */
	public static function signed_url(): string {
		return is_readable( self::signed_file() ) ? wp_nonce_url( admin_url( 'admin-post.php?action=d360_declaracion_responsable' ), 'd360_declaracion_responsable' ) : '';
	}

	public static function serve_pdf(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) || ! check_admin_referer( 'd360_declaracion_responsable' ) ) {
			wp_die( esc_html__( 'You are not allowed to perform this operation.', 'd360-pos-documents' ), '', array( 'response' => 403 ) );
		}
		$file = self::signed_file();
		if ( ! is_readable( $file ) ) {
			wp_die( esc_html__( 'VERI*FACTU is not available in this version yet. The manufacturer\'s responsible declaration will be published with the version that includes it, after validating it with the AEAT.', 'd360-pos-documents' ), '', array( 'response' => 404 ) );
		}
		nocache_headers();
		header( 'Content-Type: application/pdf' );
		header( 'Content-Disposition: inline; filename="declaracion-responsable-d360-pos-documents.pdf"' );
		header( 'X-Robots-Tag: noindex, nofollow' );
		header( 'Content-Length: ' . (string) filesize( $file ) );
		readfile( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile
		exit;
	}

	public static function render(): void {
		$data = self::data();
		echo '<section class="d360-card" id="d360-declaracion-responsable"><h2>' . esc_html__( 'Responsible declaration', 'd360-pos-documents' ) . '</h2>';
		if ( ! $data || ! self::signed_url() ) {
			echo '<p>' . esc_html__( 'VERI*FACTU is not available in this version yet. The manufacturer\'s responsible declaration will be published with the version that includes it, after validating it with the AEAT.', 'd360-pos-documents' ) . '</p></section>';
			return;
		}
		$labels = array(
			'name'       => __( 'System name', 'd360-pos-documents' ),
			'code'       => __( 'Identifier code', 'd360-pos-documents' ),
			'version'    => __( 'Version', 'd360-pos-documents' ),
			'components' => __( 'Components and features', 'd360-pos-documents' ),
			'verifactu'  => __( 'Works only as VERI*FACTU', 'd360-pos-documents' ),
			'multiple'   => __( 'Use by several taxpayers', 'd360-pos-documents' ),
			'signature'  => __( 'Signature types', 'd360-pos-documents' ),
			'producer'   => __( 'Producer', 'd360-pos-documents' ),
			'nif'        => __( 'Tax ID', 'd360-pos-documents' ),
			'address'    => __( 'Address', 'd360-pos-documents' ),
			'statement'  => __( 'Declaration', 'd360-pos-documents' ),
			'signed'     => __( 'Date and place', 'd360-pos-documents' ),
		);
		echo '<table class="widefat striped"><tbody>';
		foreach ( $labels as $key => $label ) {
			if ( isset( $data[ $key ] ) ) {
				echo '<tr><th scope="row">' . esc_html( $label ) . '</th><td>' . esc_html( (string) $data[ $key ] ) . '</td></tr>';
			}
		}
		echo '</tbody></table><p><a class="button" href="' . esc_url( self::signed_url() ) . '" target="_blank" rel="noopener">' . esc_html__( 'View the signed declaration (PDF)', 'd360-pos-documents' ) . '</a></p></section>';
	}
}

add_action( 'admin_post_d360_declaracion_responsable', array( 'D360_Responsible_Declaration', 'serve_pdf' ) );
