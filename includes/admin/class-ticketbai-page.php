<?php
/**
 * TicketBAI administrative status screen.
 *
 * @package Digitalizat360\Admin
 */

namespace Digitalizat360\Admin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use Digitalizat360\Integrations\TicketBai\TicketBaiAdapter;
use Digitalizat360\UI\ToolkitComponents;

/**
 * Read-only visibility for the TicketBAI architecture boundary.
 */
final class TicketBaiPage {

	public const MENU_SLUG = 'd360-ticketbai';
	private string $hook_suffix = '';

	public function __construct( private TicketBaiAdapter $adapter ) {
		add_action( 'admin_menu', array( $this, 'register_menu' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
	}

	public function register_menu(): void {
		$this->hook_suffix = (string) add_submenu_page(
			'woocommerce',
			__( 'TicketBAI', 'd360-pos-documents' ),
			__( 'TicketBAI', 'd360-pos-documents' ),
			'manage_woocommerce',
			self::MENU_SLUG,
			array( $this, 'render' )
		);
	}

	public function enqueue_assets( string $hook_suffix ): void {
		if ( $hook_suffix !== $this->hook_suffix ) {
			return;
		}
		wp_enqueue_style( 'd360-toolkit-design-system', D360_POS_TOOLKIT_URL . 'assets/css/design-system.css', array(), D360_POS_TOOLKIT_VERSION );
	}

	public function render(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'You are not allowed to access this screen.', 'd360-pos-documents' ) );
		}

		$territories = $this->adapter->get_territories()->all();
		ToolkitComponents::page_open( 'd360-ticketbai-admin' );
		ToolkitComponents::module_header(
			__( 'D360 POS Documents', 'd360-pos-documents' ),
			__( 'TicketBAI', 'd360-pos-documents' ),
			__( 'Status of the territorial TicketBAI architecture.', 'd360-pos-documents' ),
			__( 'NOT OPERATIONAL', 'd360-pos-documents' )
		);
		ToolkitComponents::info_banner(
			__( 'Integration not operational yet', 'd360-pos-documents' ),
			__( 'This version does not generate, sign or send TicketBAI files and does not add an identifier or QR code. This screen is for information only.', 'd360-pos-documents' )
		);
		ToolkitComponents::section_header(
			__( 'Territories considered', 'd360-pos-documents' ),
			__( 'Each territory keeps its own technical boundary to avoid assuming a common fiscal transport.', 'd360-pos-documents' )
		);
		echo '<section class="d360-responsive-grid">';
		foreach ( $territories as $profile ) {
			ToolkitComponents::status_card(
				$profile->get_label(),
				'info',
				__( 'Architecture ready', 'd360-pos-documents' ),
				sprintf(
					/* translators: 1: tax authority, 2: technical channel. */
					__( '%1$s · Planned channel: %2$s. No active fiscal operations.', 'd360-pos-documents' ),
					$profile->get_authority(),
					$profile->get_submission_channel()
				)
			);
		}
		echo '</section>';
		ToolkitComponents::help_panel(
			__( 'Protected future activation', 'd360-pos-documents' ),
			__( 'Operations will only be enabled after implementing and validating, per territory, the XML, signature, submission, cancellations, corrections, storage and registration of the guarantor software.', 'd360-pos-documents' )
		);
		ToolkitComponents::page_close();
	}
}
