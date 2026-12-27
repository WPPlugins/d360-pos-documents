<?php
/**
 * Legacy order document type module.
 *
 * @package Digitalizat360
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Stores the preferred ticket/invoice document type on WooCommerce orders.
 */
final class D360_Document_Module {

	public function __construct() {
		add_action( 'add_meta_boxes', array( $this, 'register_metabox' ) );
		add_action( 'save_post_shop_order', array( $this, 'save_document_type' ) );
		add_action( 'woocommerce_process_shop_order_meta', array( $this, 'save_document_type' ) );
	}

	/**
	 * Registers the metabox for legacy and HPOS order screens.
	 */
	public function register_metabox(): void {
		$screens = array( 'shop_order' );

		if ( function_exists( 'wc_get_page_screen_id' ) ) {
			$screens[] = wc_get_page_screen_id( 'shop-order' );
		}

		foreach ( array_unique( array_filter( $screens ) ) as $screen ) {
			add_meta_box(
				'd360-document',
				__( 'Document type', 'd360-pos-documents' ),
				array( $this, 'render_metabox' ),
				$screen,
				'side',
				'default'
			);
		}
	}

	/**
	 * @param WP_Post|WC_Order $post_or_order Current order object or post.
	 */
	public function render_metabox( $post_or_order ): void {
		$order = $post_or_order instanceof WC_Order
			? $post_or_order
			: wc_get_order( $post_or_order->ID ?? 0 );

		$type = D360_Document_Service::get_document_type( $order );

		wp_nonce_field( 'd360_document', 'd360_document_nonce' );
		?>
		<p>
			<label>
				<input
					type="radio"
					name="d360_document_type"
					value="ticket"
					<?php checked( $type, 'ticket' ); ?>
				>
				<?php esc_html_e( 'Ticket', 'd360-pos-documents' ); ?>
			</label>
		</p>
		<p>
			<label>
				<input
					type="radio"
					name="d360_document_type"
					value="invoice"
					<?php checked( $type, 'invoice' ); ?>
				>
				<?php esc_html_e( 'Invoice', 'd360-pos-documents' ); ?>
			</label>
		</p>
		<?php
	}

	/**
	 * @param int|WC_Order $order_or_id Order ID or object.
	 */
	public function save_document_type( $order_or_id ): void {
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}

		$nonce = isset( $_POST['d360_document_nonce'] )
			? sanitize_text_field( wp_unslash( $_POST['d360_document_nonce'] ) )
			: '';

		if ( '' === $nonce || ! wp_verify_nonce( $nonce, 'd360_document' ) ) {
			return;
		}

		if ( ! current_user_can( 'edit_shop_orders' ) && ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}

		$type = isset( $_POST['d360_document_type'] )
			? sanitize_key( wp_unslash( $_POST['d360_document_type'] ) )
			: '';

		if ( ! in_array( $type, array( 'ticket', 'invoice' ), true ) ) {
			return;
		}

		$order_id = $order_or_id instanceof WC_Order
			? $order_or_id->get_id()
			: absint( $order_or_id );

		D360_Document_Service::set_document_type( $order_id, $type );
	}
}
