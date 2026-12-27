<?php
/**
 * VitePOS bridge.
 *
 * @package Digitalizat360
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Loads Documents assets inside VitePOS and preserves the 0.1.3 invoice URL API.
 */
final class D360_VitePOS_Bridge {

	/** Whether the Pro header filter already emitted the Documents stylesheet. */
	private bool $styles_added_by_filter = false;

	/** Whether the Pro footer filter already emitted the Documents scripts. */
	private bool $scripts_added_by_filter = false;

	private const REST_NAMESPACE = 'digitalizat360/v1';

	private const REST_ROUTE = '/invoice-url/(?P<order_id>\d+)';

	private ?\Digitalizat360\Integrations\Verifactu\VerifactuService $verifactu_service;

	private ?\Digitalizat360\Settings\ToolkitSettings $toolkit_settings;

	public function __construct(
		?\Digitalizat360\Integrations\Verifactu\VerifactuService $verifactu_service = null,
		?\Digitalizat360\Settings\ToolkitSettings $toolkit_settings = null
	) {
		$this->verifactu_service = $verifactu_service;
		$this->toolkit_settings = $toolkit_settings;
		add_filter(
			'vitepos/filter/header-links',
			array( $this, 'add_pos_styles' ),
			99,
			2
		);

		add_filter(
			'vitepos/filter/footer-scripts',
			array( $this, 'add_pos_scripts' ),
			99,
			2
		);

		/*
		 * VitePOS Pro renders extensible asset arrays through the filters above.
		 * VitePOS Lite renders its own fixed assets and only exposes these actions.
		 * The fallback callbacks run after VitePOS itself and output assets only when
		 * the Pro filters were not executed, preventing duplicate tags.
		 */
		add_action(
			'vitepos-client-header',
			array( $this, 'print_lite_pos_styles' ),
			99
		);

		add_action(
			'vitepos-client-footer',
			array( $this, 'print_lite_pos_scripts' ),
			99
		);

		add_action( 'rest_api_init', array( $this, 'register_rest_routes' ) );
	}

	/**
	 * @param array<int,array<string,string>> $links           POS header links.
	 * @param string                          $vitepos_version VitePOS version.
	 *
	 * @return array<int,array<string,string>>
	 */
	public function add_pos_styles( array $links, string $vitepos_version = '' ): array {
		$this->styles_added_by_filter = true;

		foreach ( $this->pos_style_assets() as $asset ) {
			$links[] = array(
				'href' => add_query_arg(
					'v',
					D360_POS_TOOLKIT_VERSION,
					D360_POS_TOOLKIT_URL . $asset
				),
				'rel' => 'stylesheet',
			);
		}

		return $links;
	}

	/**
	 * @param array<int,array<string,string>> $scripts         POS footer scripts.
	 * @param string                          $vitepos_version VitePOS version.
	 *
	 * @return array<int,array<string,string>>
	 */
	public function add_pos_scripts( array $scripts, string $vitepos_version = '' ): array {
		$this->scripts_added_by_filter = true;

		$scripts[] = array( 'src' => D360_Docs_JS_I18n::url() );

		$scripts[] = array(
			'src' => add_query_arg(
				'v',
				D360_POS_TOOLKIT_VERSION,
				D360_POS_TOOLKIT_URL . 'assets/js/document-center.js'
			),
		);

		$scripts[] = array(
			'src' => add_query_arg(
				'v',
				D360_POS_TOOLKIT_VERSION,
				D360_POS_TOOLKIT_URL . 'assets/js/vitepos-bridge.js'
			),
		);

		return $scripts;
	}

	/**
	 * Prints the Documents stylesheet in VitePOS Lite.
	 *
	 * VitePOS Pro has already called add_pos_styles() by this point, so the
	 * fallback is skipped there.
	 */
	public function print_lite_pos_styles(): void {
		if ( $this->styles_added_by_filter ) {
			return;
		}

		foreach ( $this->pos_style_assets() as $asset ) {
			$handle = 'd360-documents-vitepos-' . sanitize_key( basename( $asset, '.css' ) );
			wp_register_style( $handle, D360_POS_TOOLKIT_URL . $asset, array(), D360_POS_TOOLKIT_VERSION );
			wp_print_styles( array( $handle ) );
		}
	}

	/**
	 * Prints the Documents scripts in VitePOS Lite after its main Vue bundle.
	 *
	 * VitePOS Pro has already called add_pos_scripts() by this point, so the
	 * fallback is skipped there.
	 */
	public function print_lite_pos_scripts(): void {
		if ( $this->scripts_added_by_filter ) {
			return;
		}

		wp_print_scripts( array( D360_Docs_JS_I18n::register_script() ) );

		$assets = array(
			'assets/js/document-center.js',
			'assets/js/vitepos-bridge.js',
		);

		foreach ( $assets as $asset ) {
			$handle = 'd360-documents-vitepos-' . sanitize_key( basename( $asset, '.js' ) );
			wp_register_script( $handle, D360_POS_TOOLKIT_URL . $asset, array(), D360_POS_TOOLKIT_VERSION, false );
			wp_print_scripts( array( $handle ) );
		}
	}

	/**
	 * @return list<string>
	 */
	private function pos_style_assets(): array {
		$assets = array(
			'assets/css/design-system.css',
			'assets/css/document-center.css',
		);

		if ( null === $this->toolkit_settings || $this->toolkit_settings->enhanced_vitepos_menu_enabled() ) {
			$assets[] = 'assets/css/vitepos-document-actions.css';
		}

		return $assets;
	}

	public function register_rest_routes(): void {
		register_rest_route(
			self::REST_NAMESPACE,
			self::REST_ROUTE,
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'get_invoice_url' ),
				'permission_callback' => array( $this, 'can_access_invoice' ),
				'args'                => array(
					'order_id' => array(
						'required'          => true,
						'sanitize_callback' => 'absint',
						'validate_callback' => static function ( $value ): bool {
							return absint( $value ) > 0;
						},
					),
				),
			)
		);
	}

	public function can_access_invoice(): bool {
		if ( ! is_user_logged_in() ) {
			return false;
		}

		return current_user_can( 'pos-menu' )
			|| current_user_can( 'cashier-menu' )
			|| current_user_can( 'manage_woocommerce' )
			|| current_user_can( 'manage_options' );
	}

	/**
	 * @return WP_REST_Response|WP_Error
	 */
	public function get_invoice_url( WP_REST_Request $request ) {
		$order_id = absint( $request->get_param( 'order_id' ) );

		if ( null !== $this->verifactu_service ) {
			$fiscal = $this->verifactu_service->order_data( $order_id );
			if ( ! empty( $fiscal['available'] ) && 'F2' === (string) ( $fiscal['invoice_type'] ?? '' ) ) {
				return new WP_Error(
					'd360_verifactu_f2_already_issued',
					__( 'This order already has a VERI*FACTU simplified invoice. Issuing a replacement full invoice afterwards is not supported in this version and has been blocked to avoid a fiscal inconsistency.', 'd360-pos-documents' ),
					array( 'status' => 409 )
				);
			}
		}

		if ( ! D360_PDF_Invoices_Adapter::is_available() ) {
			return new WP_Error(
				'd360_pdf_plugin_unavailable',
				__( 'PDF Invoices & Packing Slips is not available.', 'd360-pos-documents' ),
				array( 'status' => 503 )
			);
		}

		$url = D360_PDF_Invoices_Adapter::get_invoice_url( $order_id );

		if ( ! $url ) {
			return new WP_Error(
				'd360_invoice_not_available',
				__( 'The PDF invoice could not be generated for this order.', 'd360-pos-documents' ),
				array( 'status' => 404 )
			);
		}

		return rest_ensure_response(
			array(
				'order_id' => $order_id,
				'url'      => esc_url_raw( $url ),
			)
		);
	}
}
