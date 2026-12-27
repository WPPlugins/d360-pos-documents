<?php
/** Documents first-steps screen. */
namespace Digitalizat360\Admin;

if ( ! defined( 'ABSPATH' ) ) { exit; }

use Digitalizat360\Edition\EditionIdentity;
use Digitalizat360\UI\ToolkitComponents;

final class OnboardingPage {
	public const MENU_SLUG = 'd360-getting-started';
	private const DISMISSED_META = 'd360_toolkit_onboarding_notice_dismissed';
	private string $hook_suffix = '';

	public function __construct( private EditionIdentity $edition ) {
		add_action( 'admin_menu', array( $this, 'register_menu' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
		add_action( 'admin_notices', array( $this, 'render_initial_notice' ) );
		add_action( 'admin_post_d360_dismiss_onboarding', array( $this, 'dismiss_notice' ) );
	}

	public function register_menu(): void {
		$this->hook_suffix = (string) add_submenu_page(
			'woocommerce',
			__( 'Getting started', 'd360-pos-documents' ),
			__( 'Getting started', 'd360-pos-documents' ),
			'manage_woocommerce',
			self::MENU_SLUG,
			array( $this, 'render' )
		);
	}

	public function enqueue_assets( string $hook_suffix ): void {
		if ( $hook_suffix !== $this->hook_suffix ) { return; }
		wp_enqueue_style( 'd360-toolkit-design-system', D360_POS_TOOLKIT_URL . 'assets/css/design-system.css', array(), D360_POS_TOOLKIT_VERSION );
		wp_enqueue_style( 'd360-toolkit-onboarding', D360_POS_TOOLKIT_URL . 'assets/css/onboarding-admin.css', array( 'd360-toolkit-design-system' ), D360_POS_TOOLKIT_VERSION );
	}

	public function render_initial_notice(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) || get_user_meta( get_current_user_id(), self::DISMISSED_META, true ) ) { return; }
		$url = add_query_arg( array( 'page' => self::MENU_SLUG ), admin_url( 'admin.php' ) );
		$dismiss = wp_nonce_url( admin_url( 'admin-post.php?action=d360_dismiss_onboarding' ), 'd360_dismiss_onboarding' );
		printf(
			'<div class="notice notice-info"><p><strong>%s</strong> %s <a href="%s">%s</a> · <a href="%s">%s</a></p></div>',
			esc_html( sprintf( /* translators: %s: edition name (Free or Pro). */ __( 'D360 POS Documents %s:', 'd360-pos-documents' ), $this->edition->label() ) ),
			esc_html__( 'complete the guided setup.', 'd360-pos-documents' ),
			esc_url( $url ),
			esc_html__( 'Open Getting started', 'd360-pos-documents' ),
			esc_url( $dismiss ),
			esc_html__( 'Dismiss', 'd360-pos-documents' )
		);
	}

	public function dismiss_notice(): void {
		$this->authorize();
		check_admin_referer( 'd360_dismiss_onboarding' );
		update_user_meta( get_current_user_id(), self::DISMISSED_META, '1' );
		wp_safe_redirect( add_query_arg( 'page', self::MENU_SLUG, admin_url( 'admin.php' ) ) );
		exit;
	}

	public function render(): void {
		$this->authorize();
		$steps = $this->steps();
		ToolkitComponents::page_open( 'd360-onboarding-admin' );
		ToolkitComponents::module_header(
			__( 'D360 POS Documents', 'd360-pos-documents' ),
			__( 'Getting started', 'd360-pos-documents' ),
			sprintf( /* translators: %s: edition name (Free or Pro). */ __( 'Local and secure setup for the %s edition.', 'd360-pos-documents' ), $this->edition->label() ),
			strtoupper( $this->edition->label() )
		);
		ToolkitComponents::info_banner(
			__( 'Privacy by design', 'd360-pos-documents' ),
			__( 'These checks run inside WordPress. There is no telemetry, no automatic external connection and no commercial provider.', 'd360-pos-documents' )
		);
		echo '<ol class="d360-onboarding-steps">';
		foreach ( $steps as $index => $step ) {
			$status = (string) $step['status'];
			echo '<li class="d360-card d360-onboarding-step">';
			printf( '<span class="d360-onboarding-step__number">%s</span><div class="d360-onboarding-step__content"><div class="d360-onboarding-step__heading"><h2>%s</h2><span class="d360-badge d360-badge--%s">%s</span></div><p>%s</p>', esc_html( (string) ( $index + 1 ) ), esc_html( (string) $step['title'] ), esc_attr( 'ready' === $status ? 'success' : 'neutral' ), esc_html( 'ready' === $status ? __( 'Ready', 'd360-pos-documents' ) : __( 'Review', 'd360-pos-documents' ) ), esc_html( (string) $step['description'] ) );
			if ( ! empty( $step['url'] ) ) { printf( '<a class="button d360-button d360-button--secondary" href="%s">%s</a>', esc_url( (string) $step['url'] ), esc_html( (string) $step['action'] ) ); }
			echo '</div></li>';
		}
		echo '</ol>';
		ToolkitComponents::page_close();
	}

	/** @return array<int,array<string,string>> */
	private function steps(): array {
		$woocommerce = class_exists( 'WooCommerce' ) || function_exists( 'WC' );
		$vitepos = defined( 'VITEPOS_VERSION' ) || class_exists( 'VitePos' ) || class_exists( 'Vitepos' );
		$pdf = class_exists( 'WPO_WCPDF' ) || function_exists( 'WPO_WCPDF' );
		$steps = array(
			array( 'title' => __( 'Check requirements', 'd360-pos-documents' ), 'description' => $woocommerce ? __( 'WooCommerce is available and Documents declares HPOS compatibility.', 'd360-pos-documents' ) : __( 'Install and activate WooCommerce before continuing.', 'd360-pos-documents' ), 'status' => $woocommerce ? 'ready' : 'review', 'url' => admin_url( 'plugins.php' ), 'action' => __( 'Review plugins', 'd360-pos-documents' ) ),
			array( 'title' => __( 'Detect WooCommerce and VitePOS', 'd360-pos-documents' ), 'description' => $vitepos ? __( 'VitePOS detected. Document actions can be added to the point of sale.', 'd360-pos-documents' ) : __( 'WooCommerce can be used without VitePOS; install VitePOS if you need access from the point of sale.', 'd360-pos-documents' ), 'status' => $woocommerce ? 'ready' : 'review', 'url' => admin_url( 'plugins.php' ), 'action' => __( 'View plugins', 'd360-pos-documents' ) ),
			array( 'title' => __( 'Set up documents', 'd360-pos-documents' ), 'description' => $pdf ? __( 'The compatible PDF provider is detected. Review an invoice from the Document Center.', 'd360-pos-documents' ) : __( 'Click the button: the free engine that creates the invoice PDFs is installed and set up automatically.', 'd360-pos-documents' ), 'status' => $pdf && \D360_Pdf_Engine_Setup::is_ready() ? 'ready' : 'review', 'url' => $pdf && \D360_Pdf_Engine_Setup::is_ready() ? admin_url( 'admin.php?page=d360-document-center' ) : \D360_Pdf_Engine_Setup::url(), 'action' => $pdf && \D360_Pdf_Engine_Setup::is_ready() ? __( 'Open Document Center', 'd360-pos-documents' ) : __( 'Install and set up the invoice engine', 'd360-pos-documents' ) ),
		);
		if ( $this->edition->is_pro() ) {
			$steps[] = array( 'title' => __( 'Set up email', 'd360-pos-documents' ), 'description' => __( 'Review the sender and the WooCommerce email transport before the first resend.', 'd360-pos-documents' ), 'status' => 'review', 'url' => admin_url( 'admin.php?page=wc-settings&tab=email' ), 'action' => __( 'Open WooCommerce emails', 'd360-pos-documents' ) );
			$steps[] = array( 'title' => __( 'Set up WhatsApp', 'd360-pos-documents' ), 'description' => __( 'Check that the order includes a valid phone number before opening the WhatsApp delivery.', 'd360-pos-documents' ), 'status' => 'review', 'url' => admin_url( 'admin.php?page=d360-document-center' ), 'action' => __( 'Review documents', 'd360-pos-documents' ) );
		}
		$steps[] = array( 'title' => __( 'Run a safe test', 'd360-pos-documents' ), 'description' => __( 'Preview an existing invoice. The preview does not change orders or send anything.', 'd360-pos-documents' ), 'status' => 'review', 'url' => admin_url( 'admin.php?page=d360-document-center' ), 'action' => __( 'Preview a document', 'd360-pos-documents' ) );
		if ( $this->edition->is_pro() ) {
			$steps[] = array( 'title' => __( 'Review permissions and diagnostics', 'd360-pos-documents' ), 'description' => __( 'Check permissions, HPOS, PDF, email, REST and logs with the read-only diagnostics.', 'd360-pos-documents' ), 'status' => 'ready', 'url' => admin_url( 'admin.php?page=d360-diagnostics' ), 'action' => __( 'Open Diagnostics', 'd360-pos-documents' ) );
		} else {
			$steps[] = array( 'title' => __( 'Review permissions', 'd360-pos-documents' ), 'description' => __( 'Only administrators with WooCommerce permissions can manage and download documents.', 'd360-pos-documents' ), 'status' => current_user_can( 'manage_woocommerce' ) ? 'ready' : 'review', 'url' => admin_url( 'users.php' ), 'action' => __( 'Review users', 'd360-pos-documents' ) );
		}
		return $steps;
	}

	private function authorize(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) ) { wp_die( esc_html__( 'You are not allowed to access this screen.', 'd360-pos-documents' ) ); }
	}
}
