<?php
/** Read-only commercial placeholder for fiscal modules. */
namespace Digitalizat360\Admin;

if ( ! defined( 'ABSPATH' ) ) { exit; }

use Digitalizat360\UI\ToolkitComponents;

final class FiscalComingSoonPage {
	private string $hook_suffix = '';

	public function __construct( private string $slug, private string $label, private string $description ) {
		add_action( 'admin_menu', array( $this, 'register_menu' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
	}

	public function register_menu(): void {
		$this->hook_suffix = (string) add_submenu_page( 'woocommerce', $this->label, $this->label, 'manage_woocommerce', $this->slug, array( $this, 'render' ) );
	}

	public function enqueue_assets( string $hook ): void {
		if ( $hook !== $this->hook_suffix ) { return; }
		wp_enqueue_style( 'd360-toolkit-design-system', D360_POS_TOOLKIT_URL . 'assets/css/design-system.css', array(), D360_POS_TOOLKIT_VERSION );
	}

	public function render(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) ) { wp_die( esc_html__( 'You are not allowed to access this screen.', 'd360-pos-documents' ) ); }
		ToolkitComponents::page_open( 'd360-fiscal-coming-soon' );
		ToolkitComponents::module_header( __( 'D360 POS Documents Pro', 'd360-pos-documents' ), $this->label, $this->description, __( 'COMING SOON', 'd360-pos-documents' ) );
		ToolkitComponents::info_banner( __( 'Available in a future update', 'd360-pos-documents' ), __( 'This integration is not active in the current version. It does not generate fiscal records, does not sign documents and does not send anything to any tax authority.', 'd360-pos-documents' ) );
		ToolkitComponents::help_panel( __( 'Your current operations do not change', 'd360-pos-documents' ), __( 'WooCommerce, VitePOS, PDF invoices and the rest of the document features keep working as usual.', 'd360-pos-documents' ) );
		ToolkitComponents::page_close();
	}
}
