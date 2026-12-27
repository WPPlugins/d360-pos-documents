<?php
/**
 * Centro Documental PRO admin screen.
 *
 * @package Digitalizat360\POSToolkit\Admin
 */

namespace Digitalizat360\Admin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use Digitalizat360\Settings\ToolkitSettings;
use Digitalizat360\UI\ToolkitComponents;

/**
 * Registers and renders the professional document center.
 */
final class DocumentCenterPage {

	public const MENU_SLUG = 'd360-document-center';

	private string $hook_suffix = '';

	private ?ToolkitSettings $settings;

	public function __construct( ?ToolkitSettings $settings = null ) {
		$this->settings = $settings;
		add_action( 'admin_menu', array( $this, 'register_menu' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
	}

	public function register_menu(): void {
		$this->hook_suffix = (string) add_submenu_page(
			'woocommerce',
			__( 'Document Center', 'd360-pos-documents' ),
			__( 'Document Center', 'd360-pos-documents' ),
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
			'd360-document-center-admin',
			D360_POS_TOOLKIT_URL . 'assets/css/document-center-admin.css',
			array( 'd360-toolkit-design-system' ),
			D360_POS_TOOLKIT_VERSION
		);
		wp_enqueue_script(
			'd360-document-center-admin',
			D360_POS_TOOLKIT_URL . 'assets/js/document-center-admin.js',
			array( 'wp-api-fetch', \D360_Docs_JS_I18n::register_script() ),
			D360_POS_TOOLKIT_VERSION,
			true
		);

		wp_localize_script(
			'd360-document-center-admin',
			'D360DocumentCenterAdminConfig',
			array(
				'restPath' => '/digitalizat360/v1/document-center/orders',
				'actionPathTemplate' => '/digitalizat360/v1/contexts/woocommerce_order/{orderId}/documents/invoice/actions',
				'nonce' => wp_create_nonce( 'wp_rest' ),
				'perPage' => null !== $this->settings ? $this->settings->document_center_per_page() : 20,
				'useOrderEmailByDefault' => null === $this->settings || $this->settings->email_uses_order_recipient_by_default(),
				'i18n' => array(
					'loading' => __( 'Loading documents…', 'd360-pos-documents' ),
					'loadError' => __( 'The Document Center could not be loaded.', 'd360-pos-documents' ),
					'emailSent' => __( 'Invoice sent again successfully.', 'd360-pos-documents' ),
					'emailError' => __( 'The invoice could not be sent again.', 'd360-pos-documents' ),
					'confirmPrint' => __( 'The PDF will open so you can print it again.', 'd360-pos-documents' ),
				),
			)
		);
	}

	public function render(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'You are not allowed to access this screen.', 'd360-pos-documents' ) );
		}

		ToolkitComponents::page_open( 'd360-document-center-admin' );
		ToolkitComponents::module_header(
			__( 'D360 POS Documents', 'd360-pos-documents' ),
			__( 'Document Center', 'd360-pos-documents' ),
			__( 'Find, review and deliver invoices without opening each order.', 'd360-pos-documents' ),
			__( 'PRO', 'd360-pos-documents' )
		);
		ToolkitComponents::metric_grid(
			array(
				array(
					'id' => 'd360-metric-visible',
					'label' => __( 'Visible orders', 'd360-pos-documents' ),
					'value' => '—',
					'help' => __( 'On this page', 'd360-pos-documents' ),
				),
				array(
					'id' => 'd360-metric-documents',
					'label' => __( 'PDFs available', 'd360-pos-documents' ),
					'value' => '—',
					'help' => __( 'Ready to use', 'd360-pos-documents' ),
				),
				array(
					'id' => 'd360-metric-emails',
					'label' => __( 'With email', 'd360-pos-documents' ),
					'value' => '—',
					'help' => __( 'Direct resend', 'd360-pos-documents' ),
				),
			)
		);

		ToolkitComponents::info_banner(
			__( 'Document generation untouched', 'd360-pos-documents' ),
			__( 'Documents reuses the official PDF from PDF Invoices & Packing Slips. It does not change orders or add a second generator.', 'd360-pos-documents' )
		);
		$this->render_filters();
		$this->render_results();
		$this->render_email_dialog();
		ToolkitComponents::page_close();
	}

	private function render_filters(): void {
		$statuses = function_exists( 'wc_get_order_statuses' ) ? wc_get_order_statuses() : array();
		?>
		<section class="d360-section" aria-labelledby="d360-document-filters-title">
			<div class="d360-section-header">
				<div>
					<h2 id="d360-document-filters-title" class="d360-section-header__title"><?php esc_html_e( 'Find documents', 'd360-pos-documents' ); ?></h2>
					<p class="d360-section-header__description"><?php esc_html_e( 'Filter by order, customer, status or date.', 'd360-pos-documents' ); ?></p>
				</div>
			</div>
			<form id="d360-document-filters" class="d360-card d360-action-toolbar">
				<div class="d360-field d360-field--search">
					<label for="d360-filter-search"><?php esc_html_e( 'Search', 'd360-pos-documents' ); ?></label>
					<input id="d360-filter-search" type="search" name="s" placeholder="<?php esc_attr_e( 'Order, name or email', 'd360-pos-documents' ); ?>">
				</div>
				<div class="d360-field">
					<label for="d360-filter-status"><?php esc_html_e( 'Status', 'd360-pos-documents' ); ?></label>
					<select id="d360-filter-status" name="status">
						<option value=""><?php esc_html_e( 'All', 'd360-pos-documents' ); ?></option>
						<?php foreach ( $statuses as $status_key => $status_label ) : ?>
							<option value="<?php echo esc_attr( preg_replace( '/^wc-/', '', (string) $status_key ) ); ?>"><?php echo esc_html( $status_label ); ?></option>
						<?php endforeach; ?>
					</select>
				</div>
				<div class="d360-field">
					<label for="d360-filter-from"><?php esc_html_e( 'From', 'd360-pos-documents' ); ?></label>
					<input id="d360-filter-from" type="date" name="date_from">
				</div>
				<div class="d360-field">
					<label for="d360-filter-to"><?php esc_html_e( 'To', 'd360-pos-documents' ); ?></label>
					<input id="d360-filter-to" type="date" name="date_to">
				</div>
				<div class="d360-field">
					<label for="d360-filter-orderby"><?php esc_html_e( 'Sort', 'd360-pos-documents' ); ?></label>
					<select id="d360-filter-orderby" name="sort">
						<option value="date:desc"><?php esc_html_e( 'Newest', 'd360-pos-documents' ); ?></option>
						<option value="date:asc"><?php esc_html_e( 'Oldest', 'd360-pos-documents' ); ?></option>
						<option value="id:desc"><?php esc_html_e( 'Order descending', 'd360-pos-documents' ); ?></option>
						<option value="id:asc"><?php esc_html_e( 'Order ascending', 'd360-pos-documents' ); ?></option>
						<option value="total:desc"><?php esc_html_e( 'Highest amount', 'd360-pos-documents' ); ?></option>
						<option value="total:asc"><?php esc_html_e( 'Lowest amount', 'd360-pos-documents' ); ?></option>
					</select>
				</div>
				<div class="d360-action-toolbar__actions">
					<button class="button button-primary d360-button d360-button--primary" type="submit"><?php esc_html_e( 'Apply filters', 'd360-pos-documents' ); ?></button>
					<button id="d360-clear-filters" class="button d360-button d360-button--secondary" type="button"><?php esc_html_e( 'Clear', 'd360-pos-documents' ); ?></button>
				</div>
			</form>
		</section>
		<?php
	}

	private function render_results(): void {
		?>
		<section class="d360-section" aria-labelledby="d360-document-results-title">
			<div class="d360-section-header">
				<div>
					<h2 id="d360-document-results-title" class="d360-section-header__title"><?php esc_html_e( 'Documents', 'd360-pos-documents' ); ?></h2>
					<p id="d360-results-summary" class="d360-section-header__description" aria-live="polite"></p>
				</div>
				<div id="d360-document-notification" class="d360-notification" role="status" aria-live="polite" hidden></div>
			</div>
			<div id="d360-document-loading" class="d360-card d360-loading-state" role="status">
				<span class="spinner is-active" aria-hidden="true"></span>
				<span><?php esc_html_e( 'Loading documents…', 'd360-pos-documents' ); ?></span>
			</div>
			<div id="d360-document-table-card" class="d360-card d360-table-card" hidden>
				<div class="d360-table-scroll">
					<table class="widefat fixed striped d360-document-table">
						<thead>
							<tr>
								<th><?php esc_html_e( 'Order', 'd360-pos-documents' ); ?></th>
								<th><?php esc_html_e( 'Date', 'd360-pos-documents' ); ?></th>
								<th><?php esc_html_e( 'Customer', 'd360-pos-documents' ); ?></th>
								<th><?php esc_html_e( 'Amount', 'd360-pos-documents' ); ?></th>
								<th><?php esc_html_e( 'Statuses', 'd360-pos-documents' ); ?></th>
								<th class="d360-document-table__actions-heading"><?php esc_html_e( 'Actions', 'd360-pos-documents' ); ?></th>
							</tr>
						</thead>
						<tbody id="d360-document-rows"></tbody>
					</table>
				</div>
				<nav id="d360-document-pagination" class="d360-pagination" aria-label="<?php esc_attr_e( 'Documents pagination', 'd360-pos-documents' ); ?>"></nav>
			</div>
			<?php ToolkitComponents::empty_state( 'd360-document-empty', __( 'No documents', 'd360-pos-documents' ), __( 'Try other filters or check that there are orders in WooCommerce.', 'd360-pos-documents' ) ); ?>
		</section>
		<?php
	}

	private function render_email_dialog(): void {
		?>
		<dialog id="d360-email-dialog" class="d360-dialog" aria-labelledby="d360-email-dialog-title">
			<form id="d360-email-form" class="d360-dialog__content">
				<header class="d360-dialog__header">
					<div>
						<p class="d360-dialog__eyebrow"><?php esc_html_e( 'Document delivery', 'd360-pos-documents' ); ?></p>
						<h2 id="d360-email-dialog-title"><?php esc_html_e( 'Resend invoice by email', 'd360-pos-documents' ); ?></h2>
					</div>
					<button type="button" class="d360-dialog__close" data-d360-dialog-close aria-label="<?php esc_attr_e( 'Close', 'd360-pos-documents' ); ?>">×</button>
				</header>
				<div class="d360-dialog__body">
					<p id="d360-email-order" class="d360-dialog__context"></p>
					<div class="d360-field">
						<label for="d360-email-recipient"><?php esc_html_e( 'Recipient', 'd360-pos-documents' ); ?></label>
						<input id="d360-email-recipient" name="recipient" type="email" autocomplete="email" required>
					</div>
					<label class="d360-checkbox">
						<input id="d360-use-order-email" type="checkbox" name="use_context_recipient">
						<span><?php esc_html_e( 'Use the email saved in the order', 'd360-pos-documents' ); ?></span>
					</label>
					<p class="d360-help-text"><?php esc_html_e( 'The official PDF will be attached through the WooCommerce email system.', 'd360-pos-documents' ); ?></p>
				</div>
				<footer class="d360-dialog__footer">
					<button type="button" class="button d360-button d360-button--secondary" data-d360-dialog-close><?php esc_html_e( 'Cancel', 'd360-pos-documents' ); ?></button>
					<button id="d360-email-submit" type="submit" class="button button-primary d360-button d360-button--primary"><?php esc_html_e( 'Send invoice', 'd360-pos-documents' ); ?></button>
				</footer>
			</form>
		</dialog>
		<?php
	}
}
