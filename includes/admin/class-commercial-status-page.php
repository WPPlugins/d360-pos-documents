<?php
/** Read-only commercial boundary screen. */
namespace Digitalizat360\Admin;

if ( ! defined( 'ABSPATH' ) ) { exit; }

use Digitalizat360\Commercial\CommercialProviderInterface;
use Digitalizat360\UI\ToolkitComponents;

final class CommercialStatusPage {
	public const MENU_SLUG = 'd360-account-license';
	private string $hook_suffix = '';

	public function __construct( private CommercialProviderInterface $provider ) {
		add_action( 'admin_menu', array( $this, 'register_menu' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
	}

	public function register_menu(): void {
		$this->hook_suffix = (string) add_submenu_page(
			'woocommerce',
			__( 'Account and license', 'd360-pos-documents' ),
			__( 'Account and license', 'd360-pos-documents' ),
			'manage_woocommerce',
			self::MENU_SLUG,
			array( $this, 'render' )
		);
	}

	public function enqueue_assets( string $hook_suffix ): void {
		if ( $hook_suffix !== $this->hook_suffix ) { return; }
		wp_enqueue_style( 'd360-toolkit-design-system', D360_POS_TOOLKIT_URL . 'assets/css/design-system.css', array(), D360_POS_TOOLKIT_VERSION );
	}

	public function render(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'You are not allowed to access this screen.', 'd360-pos-documents' ) );
		}
		$status = $this->provider->status();
		ToolkitComponents::page_open( 'd360-commercial-status-admin' );
		ToolkitComponents::module_header(
			__( 'D360 POS Documents Pro', 'd360-pos-documents' ),
			__( 'Account and license', 'd360-pos-documents' ),
			__( 'Boundary ready for a future commercial connection without coupling it to local operations.', 'd360-pos-documents' ),
			__( 'OFFLINE', 'd360-pos-documents' )
		);
		ToolkitComponents::info_banner(
			__( 'Commercial provider not configured', 'd360-pos-documents' ),
			__( 'Documents keeps working locally. No licenses are validated, no accounts are queried and no commercial updates are checked.', 'd360-pos-documents' )
		);
		ToolkitComponents::metric_grid(
			array(
				array( 'id' => 'd360-commercial-provider', 'label' => __( 'Provider', 'd360-pos-documents' ), 'value' => __( 'Not connected', 'd360-pos-documents' ), 'help' => $this->provider->provider_id() ),
				array( 'id' => 'd360-commercial-license', 'label' => __( 'License', 'd360-pos-documents' ), 'value' => __( 'Not managed', 'd360-pos-documents' ), 'help' => __( 'Does not limit local features', 'd360-pos-documents' ) ),
				array( 'id' => 'd360-commercial-updates', 'label' => __( 'Pro updates', 'd360-pos-documents' ), 'value' => $status->updates_configured() ? __( 'Configured', 'd360-pos-documents' ) : __( 'Not configured', 'd360-pos-documents' ), 'help' => __( 'No automatic requests', 'd360-pos-documents' ) ),
			)
		);
		ToolkitComponents::section_header( __( 'Available actions', 'd360-pos-documents' ), __( 'Links only open when the administrator decides to use them.', 'd360-pos-documents' ) );
		ToolkitComponents::quick_action_card( __( 'Official Documents Pro page', 'd360-pos-documents' ), __( 'Check the commercial information published by Digitalizat360 manually.', 'd360-pos-documents' ), $status->upgrade_url(), __( 'Open product', 'd360-pos-documents' ) );
		ToolkitComponents::help_panel( __( 'Customer portal pending', 'd360-pos-documents' ), __( 'No portal URL or account integration is made up. It will be configured once there is an approved provider and real contract details.', 'd360-pos-documents' ) );
		ToolkitComponents::page_close();
	}
}
