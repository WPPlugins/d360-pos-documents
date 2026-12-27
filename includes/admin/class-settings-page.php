<?php
/**
 * D360 POS Documents Configuration Center.
 *
 * @package Digitalizat360\POSToolkit\Admin
 */

namespace Digitalizat360\Admin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use Digitalizat360\Diagnostics\DiagnosticService;
use Digitalizat360\Settings\ToolkitSettings;
use Digitalizat360\UI\ToolkitComponents;

/**
 * Central configuration hub without duplicating settings owned by dependencies.
 */
final class SettingsPage {

	public const MENU_SLUG = 'd360-settings';

	private string $hook_suffix = '';

	public function __construct(
		private ToolkitSettings $settings,
		private DiagnosticService $diagnostics
	) {
		add_action( 'admin_menu', array( $this, 'register_menu' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
		add_action( 'admin_post_d360_toolkit_settings_save', array( $this, 'save' ) );
	}

	public function register_menu(): void {
		$this->hook_suffix = (string) add_submenu_page(
			'woocommerce',
			__( 'Settings Center', 'd360-pos-documents' ),
			__( 'Settings', 'd360-pos-documents' ),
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
			'd360-settings-admin',
			D360_POS_TOOLKIT_URL . 'assets/css/settings-admin.css',
			array( 'd360-toolkit-design-system' ),
			D360_POS_TOOLKIT_VERSION
		);
	}

	public function save(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'You are not allowed to change these settings.', 'd360-pos-documents' ) );
		}

		check_admin_referer( 'd360_toolkit_settings_save' );
		// Each field is validated and sanitized by ToolkitSettings::save().
		$input = isset( $_POST['d360'] ) && is_array( $_POST['d360'] )
			? wp_unslash( $_POST['d360'] ) // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitized field by field in ToolkitSettings::save().
			: array();

		$this->settings->save( $input );

		wp_safe_redirect(
			add_query_arg(
				array(
					'page'       => self::MENU_SLUG,
					'd360-saved' => '1',
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}

	public function render(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'You are not allowed to access this screen.', 'd360-pos-documents' ) );
		}

		$settings = $this->settings->all();
		$report = $this->diagnostics->report();

		ToolkitComponents::page_open( 'd360-settings-admin' );
		ToolkitComponents::module_header(
			__( 'D360 POS Documents', 'd360-pos-documents' ),
			__( 'Settings Center', 'd360-pos-documents' ),
			__( 'Set only the options that belong to Documents and reach the systems that keep their own settings from a single place.', 'd360-pos-documents' ),
			__( 'PRO', 'd360-pos-documents' )
		);

		if ( isset( $_GET['d360-saved'] ) && '1' === sanitize_text_field( wp_unslash( $_GET['d360-saved'] ) ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display-only flag added after the nonce-checked save redirect.
			ToolkitComponents::notification_banner(
				'success',
				__( 'Settings saved successfully.', 'd360-pos-documents' )
			);
		}

		ToolkitComponents::info_banner(
			__( 'A single source of truth', 'd360-pos-documents' ),
			__( 'WooCommerce, VitePOS, PDF Invoices, SMTP and the fiscal integrations keep their own settings. Documents links to them and checks them, but does not duplicate their settings.', 'd360-pos-documents' )
		);

		$this->render_owned_settings( $settings );
		$this->render_environment_status( $report );
		$this->render_configuration_links();

		ToolkitComponents::help_panel(
			__( 'Safe settings', 'd360-pos-documents' ),
			__( 'If an option belongs to another plugin, set it there. This separation reduces conflicts, makes support easier and keeps compatibility with future versions of WooCommerce and VitePOS.', 'd360-pos-documents' )
		);

		ToolkitComponents::page_close();
	}

	/**
	 * @param array<string,mixed> $settings Settings.
	 */
	private function render_owned_settings( array $settings ): void {
		ToolkitComponents::section_header(
			__( 'D360 POS Documents options', 'd360-pos-documents' ),
			__( 'Only settings that really belong to Documents are shown.', 'd360-pos-documents' )
		);
		?>
		<form class="d360-settings-form" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="d360_toolkit_settings_save">
			<?php wp_nonce_field( 'd360_toolkit_settings_save' ); ?>

			<div class="d360-responsive-grid d360-settings-grid">
				<?php ToolkitComponents::settings_card_open( __( 'Document Center', 'd360-pos-documents' ), __( 'Adjust the list density without changing how WooCommerce queries orders.', 'd360-pos-documents' ) ); ?>
				<div class="d360-field">
					<label for="d360-document-per-page"><?php esc_html_e( 'Orders per page', 'd360-pos-documents' ); ?></label>
					<select id="d360-document-per-page" name="d360[document_center_per_page]">
						<?php foreach ( array( 10, 20, 30, 50 ) as $value ) : ?>
							<option value="<?php echo esc_attr( (string) $value ); ?>" <?php selected( (int) ( $settings['document_center_per_page'] ?? 20 ), $value ); ?>><?php echo esc_html( (string) $value ); ?></option>
						<?php endforeach; ?>
					</select>
				</div>
				<?php ToolkitComponents::settings_card_close(); ?>

				<?php ToolkitComponents::settings_card_open( __( 'Mail', 'd360-pos-documents' ), __( 'Sets the initial behavior of the resend dialog. The SMTP transport remains WordPress\'s responsibility.', 'd360-pos-documents' ) ); ?>
				<label class="d360-setting-toggle">
					<input type="checkbox" name="d360[email_use_order_recipient_default]" value="1" <?php checked( ! empty( $settings['email_use_order_recipient_default'] ) ); ?>>
					<span>
						<strong><?php esc_html_e( 'Use the order email by default', 'd360-pos-documents' ); ?></strong>
						<small><?php esc_html_e( 'The cashier can untick it and enter another recipient when needed.', 'd360-pos-documents' ); ?></small>
					</span>
				</label>
				<?php ToolkitComponents::settings_card_close(); ?>

				<?php ToolkitComponents::settings_card_open( __( 'Printing in VitePOS', 'd360-pos-documents' ), __( 'Documents does not replace VitePOS printing; it only improves the look of the document actions added to the native menu.', 'd360-pos-documents' ) ); ?>
				<label class="d360-setting-toggle">
					<input type="checkbox" name="d360[enhanced_vitepos_menu]" value="1" <?php checked( ! empty( $settings['enhanced_vitepos_menu'] ) ); ?>>
					<span>
						<strong><?php esc_html_e( 'Apply the improved style to the document menu', 'd360-pos-documents' ); ?></strong>
						<small><?php esc_html_e( 'Turn it off if a theme or a future VitePOS version causes a visual conflict. The actions will keep working.', 'd360-pos-documents' ); ?></small>
					</span>
				</label>
				<?php ToolkitComponents::settings_card_close(); ?>

				<?php ToolkitComponents::settings_card_open( __( 'Corrective invoices', 'd360-pos-documents' ), __( 'Separate series for refunds. Manual issuing is the recommended mode.', 'd360-pos-documents' ) ); ?>
				<label class="d360-setting-toggle"><input type="checkbox" name="d360[rectifying_enabled]" value="1" <?php checked( ! empty( $settings['rectifying_enabled'] ) ); ?>><span><strong><?php esc_html_e( 'Enable credit notes', 'd360-pos-documents' ); ?></strong></span></label>
				<div class="d360-field"><label for="d360-rectifying-prefix"><?php esc_html_e( 'Prefix or series', 'd360-pos-documents' ); ?></label><input id="d360-rectifying-prefix" type="text" maxlength="12" name="d360[rectifying_series_prefix]" value="<?php echo esc_attr( (string) ( $settings['rectifying_series_prefix'] ?? 'R' ) ); ?>"></div>
				<div class="d360-field"><label for="d360-rectifying-start"><?php esc_html_e( 'Starting number', 'd360-pos-documents' ); ?></label><input id="d360-rectifying-start" type="number" min="1" name="d360[rectifying_initial_number]" value="<?php echo esc_attr( (string) ( $settings['rectifying_initial_number'] ?? 1 ) ); ?>"></div>
				<label class="d360-setting-toggle"><input type="checkbox" name="d360[rectifying_annual_suffix]" value="1" <?php checked( ! empty( $settings['rectifying_annual_suffix'] ) ); ?>><span><strong><?php esc_html_e( 'Add yearly suffix', 'd360-pos-documents' ); ?></strong><small><?php esc_html_e( 'Example: R0001F26.', 'd360-pos-documents' ); ?></small></span></label>
				<label class="d360-setting-toggle"><input type="checkbox" name="d360[rectifying_annual_reset]" value="1" <?php checked( ! empty( $settings['rectifying_annual_reset'] ) ); ?>><span><strong><?php esc_html_e( 'Restart numbering every year', 'd360-pos-documents' ); ?></strong></span></label>
				<label class="d360-setting-toggle"><input type="checkbox" name="d360[rectifying_automatic_issue]" value="1" <?php checked( ! empty( $settings['rectifying_automatic_issue'] ) ); ?>><span><strong><?php esc_html_e( 'Issue automatically when the refund is created', 'd360-pos-documents' ); ?></strong><small><?php esc_html_e( 'We recommend leaving it off and reviewing before issuing.', 'd360-pos-documents' ); ?></small></span></label>
				<?php ToolkitComponents::settings_card_close(); ?>
			</div>

			<?php ToolkitComponents::action_toolbar( __( 'Save changes', 'd360-pos-documents' ) ); ?>
		</form>
		<?php
	}

	/**
	 * @param array<string,mixed> $report Diagnostic report.
	 */
	private function render_environment_status( array $report ): void {
		ToolkitComponents::section_header(
			__( 'Permissions and integrations', 'd360-pos-documents' ),
			__( 'Status taken directly from the Diagnostics Center to avoid duplicate checks.', 'd360-pos-documents' )
		);

		$wanted = array(
			'manage_woocommerce',
			'pos_permissions',
			'pdf_invoices',
			'email',
			'vitepos',
			'hpos',
		);
		$checks = $this->flatten_checks( $report );

		echo '<div class="d360-responsive-grid d360-settings-status-grid">';
		foreach ( $wanted as $id ) {
			if ( ! isset( $checks[ $id ] ) ) {
				continue;
			}
			$check = $checks[ $id ];
			ToolkitComponents::status_card(
				(string) ( $check['label'] ?? '' ),
				(string) ( $check['status'] ?? 'info' ),
				(string) ( $check['value'] ?? '' ),
				(string) ( $check['description'] ?? '' )
			);
		}
		echo '</div>';
	}

	private function render_configuration_links(): void {
		ToolkitComponents::section_header(
			__( 'Related settings', 'd360-pos-documents' ),
			__( 'Open each system without copying its options into Documents.', 'd360-pos-documents' )
		);

		echo '<div class="d360-responsive-grid d360-responsive-grid--actions d360-settings-actions">';
		ToolkitComponents::quick_action_card(
			__( 'Document Center', 'd360-pos-documents' ),
			__( 'Documents, filters, downloads and resends.', 'd360-pos-documents' ),
			admin_url( 'admin.php?page=' . DocumentCenterPage::MENU_SLUG ),
			__( 'Open', 'd360-pos-documents' )
		);
		ToolkitComponents::quick_action_card(
			__( 'VERI*FACTU', 'd360-pos-documents' ),
			__( 'Fiscal integration planned for a future update.', 'd360-pos-documents' ),
			admin_url( 'admin.php?page=' . VerifactuPage::MENU_SLUG ),
			__( 'Coming soon', 'd360-pos-documents' )
		);
		ToolkitComponents::quick_action_card(
			__( 'Diagnostics', 'd360-pos-documents' ),
			__( 'Checks WooCommerce, HPOS, VitePOS, PDF, email and permissions.', 'd360-pos-documents' ),
			admin_url( 'admin.php?page=' . DiagnosticsPage::MENU_SLUG ),
			__( 'Review', 'd360-pos-documents' )
		);
		ToolkitComponents::quick_action_card(
			__( 'Logs', 'd360-pos-documents' ),
			__( 'See the digitalizat360-pos-toolkit source in WooCommerce.', 'd360-pos-documents' ),
			admin_url( 'admin.php?page=wc-status&tab=logs' ),
			__( 'View logs', 'd360-pos-documents' )
		);
		echo '</div>';
	}

	/**
	 * @param array<string,mixed> $report Diagnostic report.
	 * @return array<string,array<string,mixed>>
	 */
	private function flatten_checks( array $report ): array {
		$checks = array();
		foreach ( (array) ( $report['categories'] ?? array() ) as $category ) {
			foreach ( (array) ( $category['checks'] ?? array() ) as $check ) {
				$check = (array) $check;
				$id = (string) ( $check['id'] ?? '' );
				if ( '' !== $id ) {
					$checks[ $id ] = $check;
				}
			}
		}
		return $checks;
	}
}
