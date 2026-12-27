<?php
/**
 * Diagnostics Center admin page.
 *
 * @package Digitalizat360\POSToolkit\Admin
 */

namespace Digitalizat360\Admin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use Digitalizat360\Diagnostics\DiagnosticService;
use Digitalizat360\UI\ToolkitComponents;

/**
 * Read-only support dashboard for D360 POS Documents.
 */
final class DiagnosticsPage {

	public const MENU_SLUG = 'd360-diagnostics';

	private DiagnosticService $diagnostics;
	private string $hook_suffix = '';

	public function __construct( DiagnosticService $diagnostics ) {
		$this->diagnostics = $diagnostics;
		add_action( 'admin_menu', array( $this, 'register_menu' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
	}

	public function register_menu(): void {
		$this->hook_suffix = (string) add_submenu_page(
			'woocommerce',
			__( 'Diagnostics Center', 'd360-pos-documents' ),
			__( 'Diagnostics', 'd360-pos-documents' ),
			'manage_woocommerce',
			self::MENU_SLUG,
			array( $this, 'render' )
		);
	}

	public function enqueue_assets( string $hook_suffix ): void {
		if ( $hook_suffix !== $this->hook_suffix ) {
			return;
		}

		wp_enqueue_style(
			'd360-toolkit-design-system',
			D360_POS_TOOLKIT_URL . 'assets/css/design-system.css',
			array(),
			D360_POS_TOOLKIT_VERSION
		);
		wp_enqueue_style(
			'd360-diagnostics-admin',
			D360_POS_TOOLKIT_URL . 'assets/css/diagnostics-admin.css',
			array( 'd360-toolkit-design-system' ),
			D360_POS_TOOLKIT_VERSION
		);
	}

	public function render(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'You are not allowed to access this screen.', 'd360-pos-documents' ) );
		}

		$report = $this->diagnostics->report();
		$summary = (array) $report['summary'];

		ToolkitComponents::page_open( 'd360-diagnostics-admin' );
		ToolkitComponents::module_header(
			__( 'D360 POS Documents', 'd360-pos-documents' ),
			__( 'Diagnostics Center', 'd360-pos-documents' ),
			__( 'Check the technical status of the point of sale at a glance and find problems before opening a support ticket.', 'd360-pos-documents' ),
			__( 'PRO', 'd360-pos-documents' )
		);

		ToolkitComponents::metric_grid(
			array(
				array(
					'id'    => 'd360-diagnostics-good',
					'label' => __( 'Passed', 'd360-pos-documents' ),
					'value' => (string) ( $summary['good'] ?? 0 ),
					'help'  => __( 'No action needed', 'd360-pos-documents' ),
				),
				array(
					'id'    => 'd360-diagnostics-warning',
					'label' => __( 'Warnings', 'd360-pos-documents' ),
					'value' => (string) ( $summary['warning'] ?? 0 ),
					'help'  => __( 'Worth reviewing', 'd360-pos-documents' ),
				),
				array(
					'id'    => 'd360-diagnostics-error',
					'label' => __( 'Errors', 'd360-pos-documents' ),
					'value' => (string) ( $summary['error'] ?? 0 ),
					'help'  => __( 'Need attention', 'd360-pos-documents' ),
				),
			)
		);

		$this->render_health_banner( (string) ( $summary['health'] ?? 'warning' ) );
		$this->render_quick_actions();

		foreach ( (array) $report['categories'] as $category ) {
			$this->render_category( (array) $category );
		}

		ToolkitComponents::help_panel(
			__( 'For support', 'd360-pos-documents' ),
			__( 'If an error appears, write down the name of the check and review WooCommerce > Status > Logs using the digitalizat360-pos-toolkit source. This panel never shows certificates, passwords, internal paths or customer content.', 'd360-pos-documents' )
		);

		printf(
			'<p class="d360-diagnostics-admin__timestamp">%s</p>',
			esc_html(
				sprintf(
					/* translators: %s: UTC diagnostic timestamp. */
					__( 'Diagnostics generated: %s UTC', 'd360-pos-documents' ),
					(string) $report['generated_at']
				)
			)
		);

		ToolkitComponents::page_close();
	}

	private function render_health_banner( string $health ): void {
		if ( 'good' === $health ) {
			ToolkitComponents::info_banner(
				__( 'System ready', 'd360-pos-documents' ),
				__( 'No technical errors or warnings were found in the available checks.', 'd360-pos-documents' )
			);
			return;
		}

		if ( 'error' === $health ) {
			ToolkitComponents::notification_banner(
				'error',
				__( 'There are errors that may affect D360 POS Documents. Review the cards marked in red first.', 'd360-pos-documents' )
			);
			return;
		}

		ToolkitComponents::notification_banner(
			'warning',
			__( 'Documents is loaded, but some checks are worth reviewing.', 'd360-pos-documents' )
		);
	}

	private function render_quick_actions(): void {
		ToolkitComponents::section_header(
			__( 'Quick actions', 'd360-pos-documents' ),
			__( 'Go to the screens that are usually needed during a technical review.', 'd360-pos-documents' )
		);

		echo '<div class="d360-responsive-grid d360-responsive-grid--actions d360-diagnostics-actions">';
		ToolkitComponents::quick_action_card(
			__( 'Settings', 'd360-pos-documents' ),
			__( 'Review the Documents options and the links to integrations.', 'd360-pos-documents' ),
			admin_url( 'admin.php?page=' . SettingsPage::MENU_SLUG ),
			__( 'Open', 'd360-pos-documents' )
		);
		ToolkitComponents::quick_action_card(
			__( 'Document Center', 'd360-pos-documents' ),
			__( 'Review documents and deliveries.', 'd360-pos-documents' ),
			admin_url( 'admin.php?page=' . DocumentCenterPage::MENU_SLUG ),
			__( 'Open', 'd360-pos-documents' )
		);
		ToolkitComponents::quick_action_card(
			__( 'WooCommerce status', 'd360-pos-documents' ),
			__( 'See general system information.', 'd360-pos-documents' ),
			admin_url( 'admin.php?page=wc-status' ),
			__( 'Open', 'd360-pos-documents' )
		);
		ToolkitComponents::quick_action_card(
			__( 'WooCommerce logs', 'd360-pos-documents' ),
			__( 'Look for the digitalizat360-pos-toolkit source.', 'd360-pos-documents' ),
			admin_url( 'admin.php?page=wc-status&tab=logs' ),
			__( 'View logs', 'd360-pos-documents' )
		);
		ToolkitComponents::quick_action_card(
			__( 'VERI*FACTU', 'd360-pos-documents' ),
			__( 'Check readiness and fiscal records of the release candidate.', 'd360-pos-documents' ),
			admin_url( 'admin.php?page=' . VerifactuPage::MENU_SLUG ),
			__( 'Open', 'd360-pos-documents' )
		);
		echo '</div>';
	}

	/**
	 * @param array<string,mixed> $category Category report.
	 */
	private function render_category( array $category ): void {
		ToolkitComponents::section_header(
			(string) ( $category['title'] ?? '' ),
			(string) ( $category['description'] ?? '' )
		);

		echo '<div class="d360-responsive-grid d360-diagnostics-grid">';
		foreach ( (array) ( $category['checks'] ?? array() ) as $check ) {
			$check = (array) $check;
			ToolkitComponents::status_card(
				(string) ( $check['label'] ?? '' ),
				(string) ( $check['status'] ?? 'info' ),
				(string) ( $check['value'] ?? '' ),
				(string) ( $check['description'] ?? '' )
			);
		}
		echo '</div>';
	}
}
