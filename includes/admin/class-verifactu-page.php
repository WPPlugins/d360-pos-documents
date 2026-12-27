<?php
/**
 * VERI*FACTU control screen.
 *
 * @package Digitalizat360\Admin
 */

namespace Digitalizat360\Admin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use Digitalizat360\Integrations\Verifactu\VerifactuCertificateStore;
use Digitalizat360\Integrations\Verifactu\VerifactuRecordRepository;
use Digitalizat360\Integrations\Verifactu\VerifactuService;
use Digitalizat360\Integrations\Verifactu\VerifactuSettings;
use Digitalizat360\UI\ToolkitComponents;
use Throwable;

/**
 * Admin settings, readiness and record actions for VERI*FACTU.
 */
final class VerifactuPage {

	public const MENU_SLUG = 'd360-verifactu';
	private string $hook_suffix = '';

	public function __construct(
		private VerifactuSettings $settings,
		private VerifactuCertificateStore $certificate_store,
		private VerifactuRecordRepository $repository,
		private VerifactuService $service
	) {
		add_action( 'admin_menu', array( $this, 'register_menu' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
		add_action( 'admin_post_d360_verifactu_save', array( $this, 'save_settings' ) );
		add_action( 'admin_post_d360_verifactu_certificate', array( $this, 'save_certificate' ) );
		add_action( 'admin_post_d360_verifactu_delete_certificate', array( $this, 'delete_certificate' ) );
		add_action( 'admin_post_d360_verifactu_process_order', array( $this, 'process_order' ) );
		add_action( 'admin_post_d360_verifactu_retry', array( $this, 'retry_record' ) );
		add_action( 'admin_post_d360_verifactu_cancel', array( $this, 'cancel_record' ) );
		add_action( 'admin_post_d360_verifactu_resubmit', array( $this, 'resubmit_record' ) );
	}

	public function register_menu(): void {
		$this->hook_suffix = (string) add_submenu_page(
			'woocommerce',
			__( 'VERI*FACTU', 'd360-pos-documents' ),
			__( 'VERI*FACTU', 'd360-pos-documents' ),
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
		wp_enqueue_style( 'd360-verifactu-admin', D360_POS_TOOLKIT_URL . 'assets/css/verifactu-admin.css', array( 'd360-toolkit-design-system' ), D360_POS_TOOLKIT_VERSION );
	}

	public function render(): void {
		$this->authorize();
		$settings = $this->settings->all();
		$readiness = $this->settings->readiness( $this->certificate_store );
		$certificate = $this->certificate_store->metadata();
		$records = $this->repository->recent( 20 );
		$accepted = 0;
		$attention = 0;
		foreach ( $records as $record_id ) {
			$status = (string) ( $this->repository->state( $record_id )['submission_status'] ?? '' );
			$accepted += in_array( $status, array( 'accepted', 'accepted_with_errors' ), true ) ? 1 : 0;
			$attention += in_array( $status, array( 'rejected', 'transport_error', 'needs_attention', 'accepted_with_errors' ), true ) ? 1 : 0;
		}

		ToolkitComponents::page_open( 'd360-verifactu-admin' );
		ToolkitComponents::module_header(
			__( 'D360 POS Documents', 'd360-pos-documents' ),
			__( 'VERI*FACTU', 'd360-pos-documents' ),
			__( 'Set up verifiable submission to the AEAT without changing the WooCommerce order flow.', 'd360-pos-documents' ),
			'TEST' === strtoupper( (string) $settings['environment'] ) ? __( 'TEST', 'd360-pos-documents' ) : __( 'PRODUCTION', 'd360-pos-documents' )
		);
		ToolkitComponents::metric_grid(
			array(
				array( 'id' => 'd360-vf-ready', 'label' => __( 'Readiness', 'd360-pos-documents' ), 'value' => ! empty( $readiness['ready'] ) ? __( 'Prepared', 'd360-pos-documents' ) : __( 'Pending', 'd360-pos-documents' ), 'help' => ! empty( $settings['enabled'] ) ? __( 'Module enabled', 'd360-pos-documents' ) : __( 'Module disabled', 'd360-pos-documents' ) ),
				array( 'id' => 'd360-vf-accepted', 'label' => __( 'Recently accepted', 'd360-pos-documents' ), 'value' => (string) $accepted, 'help' => __( 'Last 20 records', 'd360-pos-documents' ) ),
				array( 'id' => 'd360-vf-attention', 'label' => __( 'Need attention', 'd360-pos-documents' ), 'value' => (string) $attention, 'help' => __( 'They do not block the sale', 'd360-pos-documents' ) ),
			)
		);
		$this->render_notice();
		if ( 'test' === (string) $settings['environment'] ) {
			ToolkitComponents::info_banner( __( 'AEAT test environment', 'd360-pos-documents' ), __( 'Records are sent to the test portal. This release candidate keeps production locked by build until real QA is complete and the final responsible declaration of this version is published.', 'd360-pos-documents' ) );
		}
		$this->render_readiness( $readiness );
		$this->render_settings( $settings );
		$this->render_certificate( $certificate );
		$this->render_manual_test();
		$this->render_records( $records );
		\D360_Responsible_Declaration::render();
		ToolkitComponents::page_close();
	}

	/** @param array<string,mixed> $readiness Readiness. */
	private function render_readiness( array $readiness ): void {
		?>
		<section class="d360-section"><div class="d360-section-header"><div><h2 class="d360-section-header__title"><?php esc_html_e( 'Readiness status', 'd360-pos-documents' ); ?></h2><p class="d360-section-header__description"><?php esc_html_e( 'A sale is never blocked by a communication problem.', 'd360-pos-documents' ); ?></p></div></div>
		<div class="d360-card d360-vf-status-card">
			<strong><?php echo ! empty( $readiness['ready'] ) ? esc_html__( 'Technical setup complete', 'd360-pos-documents' ) : esc_html__( 'Setup incomplete', 'd360-pos-documents' ); ?></strong>
			<?php foreach ( (array) ( $readiness['errors'] ?? array() ) as $error ) : ?><p class="d360-vf-message d360-vf-message--error"><?php echo esc_html( (string) $error ); ?></p><?php endforeach; ?>
			<?php foreach ( (array) ( $readiness['warnings'] ?? array() ) as $warning ) : ?><p class="d360-vf-message d360-vf-message--warning"><?php echo esc_html( (string) $warning ); ?></p><?php endforeach; ?>
		</div></section>
		<?php
	}

	/** @param array<string,mixed> $s Settings. */
	private function render_settings( array $s ): void {
		?>
		<section class="d360-section"><div class="d360-section-header"><div><h2 class="d360-section-header__title"><?php esc_html_e( 'Settings', 'd360-pos-documents' ); ?></h2><p class="d360-section-header__description"><?php esc_html_e( 'Taxpayer, producer and invoicing mode details.', 'd360-pos-documents' ); ?></p></div></div>
		<form class="d360-card d360-vf-form" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="d360_verifactu_save"><?php wp_nonce_field( 'd360_verifactu_save' ); ?>
			<label class="d360-checkbox"><input type="checkbox" name="enabled" value="1" <?php checked( ! empty( $s['enabled'] ) ); ?>> <strong><?php esc_html_e( 'Enable VERI*FACTU submission', 'd360-pos-documents' ); ?></strong></label>
			<div class="d360-vf-grid">
				<div class="d360-field"><label for="d360-vf-environment"><?php esc_html_e( 'Environment', 'd360-pos-documents' ); ?></label><select id="d360-vf-environment" name="environment"><option value="test" <?php selected( $s['environment'], 'test' ); ?>><?php esc_html_e( 'AEAT test', 'd360-pos-documents' ); ?></option><option value="production" <?php selected( $s['environment'], 'production' ); ?> <?php disabled( ! $this->settings->is_production_release() ); ?>><?php esc_html_e( 'Production (locked in this release candidate)', 'd360-pos-documents' ); ?></option></select></div>
				<div class="d360-field"><label><?php esc_html_e( 'Taxpayer legal name', 'd360-pos-documents' ); ?></label><input name="issuer_name" value="<?php echo esc_attr( (string) $s['issuer_name'] ); ?>"><p class="description"><?php esc_html_e( 'Exactly as registered with the Tax Agency. If you are self-employed: surnames and name (as in your certificate), not your trade name.', 'd360-pos-documents' ); ?></p></div>
				<div class="d360-field"><label><?php esc_html_e( 'Taxpayer tax ID', 'd360-pos-documents' ); ?></label><input name="issuer_nif" value="<?php echo esc_attr( (string) $s['issuer_nif'] ); ?>" maxlength="12"></div>
				<div class="d360-field"><span class="d360-field__label"><?php esc_html_e( 'Invoicing system producer', 'd360-pos-documents' ); ?></span><p><strong><?php echo esc_html( \Digitalizat360\Integrations\Verifactu\VerifactuSettings::PRODUCER_NAME ); ?></strong> · <?php echo esc_html( \Digitalizat360\Integrations\Verifactu\VerifactuSettings::SYSTEM_NAME ); ?> (<?php echo esc_html( \Digitalizat360\Integrations\Verifactu\VerifactuSettings::SYSTEM_ID ); ?>)</p><small><?php esc_html_e( 'Fixed details of the software manufacturer, as stated in its responsible declaration. They cannot be changed.', 'd360-pos-documents' ); ?> <a href="#d360-declaracion-responsable"><?php esc_html_e( 'See the responsible declaration', 'd360-pos-documents' ); ?></a></small></div>
				<div class="d360-field"><label><?php esc_html_e( 'Installation number', 'd360-pos-documents' ); ?></label><input name="installation_number" value="<?php echo esc_attr( (string) $s['installation_number'] ); ?>"></div>
				<div class="d360-field"><label><?php esc_html_e( 'Customer tax ID meta key', 'd360-pos-documents' ); ?></label><input name="customer_tax_id_meta_key" value="<?php echo esc_attr( (string) $s['customer_tax_id_meta_key'] ); ?>"></div>
				<div class="d360-field"><label><?php esc_html_e( 'Simplified invoice prefix', 'd360-pos-documents' ); ?></label><input name="simplified_prefix" value="<?php echo esc_attr( (string) $s['simplified_prefix'] ); ?>"></div>
				<div class="d360-field"><label><?php esc_html_e( 'Simplified invoice limit', 'd360-pos-documents' ); ?></label><input type="number" min="0" step="0.01" name="simplified_max" value="<?php echo esc_attr( (string) $s['simplified_max'] ); ?>"></div>
			</div>
			<label class="d360-checkbox"><input type="checkbox" name="simplified_enabled" value="1" <?php checked( ! empty( $s['simplified_enabled'] ) ); ?>> <?php esc_html_e( 'Allow F2 simplified invoices for orders that are not marked as full invoices', 'd360-pos-documents' ); ?></label>
			<label class="d360-checkbox"><input type="checkbox" name="simplified_acknowledged" value="1" <?php checked( ! empty( $s['simplified_acknowledged'] ) ); ?>> <?php esc_html_e( 'I confirm that my business and transaction meet the legal requirements to issue simplified invoices.', 'd360-pos-documents' ); ?></label>
			<label class="d360-checkbox"><input type="checkbox" name="production_ready" value="1" <?php checked( ! empty( $s['production_ready'] ) ); ?> <?php disabled( ! $this->settings->is_production_release() ); ?>> <?php esc_html_e( 'I confirm that I have completed real QA and the responsible declaration before using production.', 'd360-pos-documents' ); ?></label>
			<p><button class="button button-primary d360-button d360-button--primary" type="submit"><?php esc_html_e( 'Save settings', 'd360-pos-documents' ); ?></button></p>
		</form></section>
		<?php
	}

	/** @param array<string,string> $certificate Certificate metadata. */
	private function render_certificate( array $certificate ): void {
		?>
		<section class="d360-section"><div class="d360-section-header"><div><h2 class="d360-section-header__title"><?php esc_html_e( 'Certificate', 'd360-pos-documents' ); ?></h2><p class="d360-section-header__description"><?php esc_html_e( 'PKCS#12 (.p12/.pfx) encrypted in WordPress; the password is not stored as plain text.', 'd360-pos-documents' ); ?></p></div></div>
		<div class="d360-card d360-vf-form">
		<?php if ( ! empty( $certificate ) ) : ?><p><strong><?php echo esc_html( (string) $certificate['subject'] ); ?></strong><br><span><?php echo esc_html( (string) $certificate['valid_to'] ); ?></span></p><?php endif; ?>
		<form method="post" enctype="multipart/form-data" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>"><input type="hidden" name="action" value="d360_verifactu_certificate"><?php wp_nonce_field( 'd360_verifactu_certificate' ); ?><div class="d360-vf-grid"><div class="d360-field"><label><?php esc_html_e( '.p12/.pfx file', 'd360-pos-documents' ); ?></label><input type="file" name="certificate" accept=".p12,.pfx,application/x-pkcs12" required></div><div class="d360-field"><label><?php esc_html_e( 'Password', 'd360-pos-documents' ); ?></label><input type="password" name="certificate_password" autocomplete="new-password" required></div></div><p><button class="button d360-button" type="submit"><?php esc_html_e( 'Save certificate', 'd360-pos-documents' ); ?></button></p></form>
		<?php if ( ! empty( $certificate ) ) : ?><form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>"><input type="hidden" name="action" value="d360_verifactu_delete_certificate"><?php wp_nonce_field( 'd360_verifactu_delete_certificate' ); ?><button class="button-link-delete" type="submit"><?php esc_html_e( 'Delete certificate', 'd360-pos-documents' ); ?></button></form><?php endif; ?>
		</div></section>
		<?php
	}

	private function render_manual_test(): void {
		?>
		<section class="d360-section"><div class="d360-section-header"><div><h2 class="d360-section-header__title"><?php esc_html_e( 'Controlled test', 'd360-pos-documents' ); ?></h2><p class="d360-section-header__description"><?php esc_html_e( 'Processes an existing order. In test mode it creates a real record on the AEAT test portal.', 'd360-pos-documents' ); ?></p></div></div>
		<form class="d360-card d360-vf-inline" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>"><input type="hidden" name="action" value="d360_verifactu_process_order"><?php wp_nonce_field( 'd360_verifactu_process_order' ); ?><div class="d360-field"><label><?php esc_html_e( 'Order ID', 'd360-pos-documents' ); ?></label><input type="number" min="1" name="order_id" required></div><button class="button d360-button" type="submit"><?php esc_html_e( 'Generate and submit', 'd360-pos-documents' ); ?></button></form></section>
		<?php
	}

	/** @param list<int> $records Record IDs. */
	private function render_records( array $records ): void {
		?>
		<section class="d360-section"><div class="d360-section-header"><div><h2 class="d360-section-header__title"><?php esc_html_e( 'Recent records', 'd360-pos-documents' ); ?></h2><p class="d360-section-header__description"><?php esc_html_e( 'The fiscal content is immutable; only its submission status changes.', 'd360-pos-documents' ); ?></p></div></div><div class="d360-card d360-table-card"><div class="d360-table-scroll"><table class="widefat striped"><thead><tr><th>ID</th><th><?php esc_html_e( 'Order', 'd360-pos-documents' ); ?></th><th><?php esc_html_e( 'Document', 'd360-pos-documents' ); ?></th><th><?php esc_html_e( 'Operation', 'd360-pos-documents' ); ?></th><th><?php esc_html_e( 'Status', 'd360-pos-documents' ); ?></th><th><?php esc_html_e( 'AEAT', 'd360-pos-documents' ); ?></th><th><?php esc_html_e( 'Actions', 'd360-pos-documents' ); ?></th></tr></thead><tbody>
		<?php if ( empty( $records ) ) : ?><tr><td colspan="7"><?php esc_html_e( 'There are no records yet.', 'd360-pos-documents' ); ?></td></tr><?php endif; ?>
		<?php foreach ( $records as $record_id ) : $state = $this->repository->state( $record_id ); ?>
		<tr><td>#<?php echo esc_html( (string) $record_id ); ?></td><td><?php echo esc_html( (string) $state['order_id'] ); ?></td><td><?php echo esc_html( (string) $state['invoice_number'] ); ?></td><td><?php echo esc_html( (string) $state['operation'] ); ?></td><td><span class="d360-badge d360-badge--neutral"><?php echo esc_html( (string) $state['submission_status'] ); ?></span><?php if ( ! empty( $state['last_error'] ) ) : ?><div class="d360-vf-record-error"><?php echo esc_html( (string) $state['last_error'] ); ?></div><?php endif; ?></td><td><?php echo esc_html( (string) $state['aeat_status'] ); ?><?php if ( ! empty( $state['csv'] ) ) : ?><br><small>CSV: <?php echo esc_html( (string) $state['csv'] ); ?></small><?php endif; ?></td><td class="d360-vf-actions">
		<?php if ( in_array( $state['operation'], array( 'alta', 'anulacion' ), true ) && in_array( $state['submission_status'], array( 'transport_error', 'pending', 'needs_attention' ), true ) ) : ?><?php $this->action_form( 'd360_verifactu_retry', 'record_id', $record_id, __( 'Retry', 'd360-pos-documents' ) ); ?><?php endif; ?>
		<?php if ( 'alta' === $state['operation'] && 'rejected' === $state['submission_status'] && 0 === $this->repository->find_correction_of( $record_id ) ) : ?><?php $this->action_form( 'd360_verifactu_resubmit', 'record_id', $record_id, __( 'Correct and resend', 'd360-pos-documents' ) ); ?><small class="d360-vf-hint"><?php esc_html_e( 'Correct the data first (settings or order). It is sent as a correction with the same invoice.', 'd360-pos-documents' ); ?></small><?php endif; ?>
		<?php if ( 'alta' === $state['operation'] && in_array( $state['submission_status'], array( 'accepted', 'accepted_with_errors' ), true ) && 0 === $this->repository->find_anulacion_by_parent( $record_id ) ) : ?><?php $this->action_form( 'd360_verifactu_cancel', 'record_id', $record_id, __( 'Cancel invoice', 'd360-pos-documents' ), true ); ?><?php endif; ?>
		</td></tr>
		<?php endforeach; ?>
		</tbody></table></div></div></section>
		<?php
	}

	private function action_form( string $action, string $field, int $value, string $label, bool $danger = false ): void {
		?><form class="d360-vf-action-form" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>"><input type="hidden" name="action" value="<?php echo esc_attr( $action ); ?>"><input type="hidden" name="<?php echo esc_attr( $field ); ?>" value="<?php echo esc_attr( (string) $value ); ?>"><?php wp_nonce_field( $action . '_' . $value ); ?><button class="<?php echo $danger ? 'button-link-delete' : 'button button-small'; ?>" type="submit"><?php echo esc_html( $label ); ?></button></form><?php
	}

	public function save_settings(): void {
		$this->authorize(); check_admin_referer( 'd360_verifactu_save' );
		$this->settings->save( wp_unslash( $_POST ) );
		$this->redirect( __( 'Settings saved.', 'd360-pos-documents' ) );
	}

	public function save_certificate(): void {
		$this->authorize(); check_admin_referer( 'd360_verifactu_certificate' );
		$tmp_name = isset( $_FILES['certificate']['tmp_name'] ) ? sanitize_text_field( (string) $_FILES['certificate']['tmp_name'] ) : '';
		if ( '' === $tmp_name || ! is_uploaded_file( $tmp_name ) ) {
			$this->redirect( __( 'No valid certificate was received.', 'd360-pos-documents' ), true );
		}
		$raw = file_get_contents( $tmp_name ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Reads the uploaded certificate from PHP's temporary upload file.
		try {
			$this->certificate_store->store( is_string( $raw ) ? $raw : '', (string) wp_unslash( $_POST['certificate_password'] ?? '' ) // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Certificate passwords must not be altered by sanitizing.
			 );
			$this->redirect( 'Certificado guardado y validado.' );
		} catch ( Throwable $throwable ) {
			$this->redirect( $throwable->getMessage(), true );
		}
	}

	public function delete_certificate(): void {
		$this->authorize(); check_admin_referer( 'd360_verifactu_delete_certificate' ); $this->certificate_store->delete(); $this->redirect( 'Certificado eliminado.' );
	}

	public function process_order(): void {
		$this->authorize(); check_admin_referer( 'd360_verifactu_process_order' ); $result = $this->service->process_order( absint( $_POST['order_id'] ?? 0 ), true ); $this->redirect( is_wp_error( $result ) ? $result->get_error_message() : 'Pedido procesado.', is_wp_error( $result ) );
	}

	public function resubmit_record(): void {
		$this->authorize(); $id = absint( $_POST['record_id'] ?? 0 ); check_admin_referer( 'd360_verifactu_resubmit_' . $id ); $result = $this->service->resubmit_rejected( $id ); $this->redirect( is_wp_error( $result ) ? $result->get_error_message() : 'Subsanación generada y remitida.', is_wp_error( $result ) );
	}

	public function retry_record(): void {
		$this->authorize(); $id = absint( $_POST['record_id'] ?? 0 ); check_admin_referer( 'd360_verifactu_retry_' . $id ); $result = $this->service->submit_record( $id ); $this->redirect( is_wp_error( $result ) ? $result->get_error_message() : 'Reintento completado.', is_wp_error( $result ) );
	}

	public function cancel_record(): void {
		$this->authorize(); $id = absint( $_POST['record_id'] ?? 0 ); check_admin_referer( 'd360_verifactu_cancel_' . $id ); $result = $this->service->create_anulacion( $id ); $this->redirect( is_wp_error( $result ) ? $result->get_error_message() : 'Anulación generada; la remisión se ha procesado o ha quedado encolada según el control de flujo AEAT.', is_wp_error( $result ) );
	}

	private function authorize(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) ) { wp_die( esc_html__( 'You are not allowed to perform this operation.', 'd360-pos-documents' ) ); }
	}

	private function redirect( string $message, bool $error = false ): void {
		$url = add_query_arg( array( 'page' => self::MENU_SLUG, 'd360_vf_notice' => rawurlencode( $message ), 'd360_vf_error' => $error ? '1' : '0' ), admin_url( 'admin.php' ) ); wp_safe_redirect( $url ); exit;
	}

	private function render_notice(): void {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Display-only notice after a redirect; no state change.
		if ( empty( $_GET['d360_vf_notice'] ) ) { return; }
		$message = rawurldecode( sanitize_text_field( wp_unslash( $_GET['d360_vf_notice'] ) ) );
		$class = ! empty( $_GET['d360_vf_error'] ) ? 'notice notice-error' : 'notice notice-success';
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		printf( '<div class="%s"><p>%s</p></div>', esc_attr( $class ), esc_html( $message ) );
	}
}
