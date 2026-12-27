<?php
/**
 * Installs and configures the free invoice PDF engine with one click.
 *
 * Documents numbers and stores invoices through the free plugin
 * "PDF Invoices & Packing Slips for WooCommerce" (wordpress.org). The shop owner
 * does not have to find, install or configure it: one button does it, and the
 * invoice document is switched on automatically the first time.
 *
 * @package Digitalizat360\Admin
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class D360_Pdf_Engine_Setup {

	const SLUG   = 'woocommerce-pdf-invoices-packing-slips';
	const FILE   = 'woocommerce-pdf-invoices-packing-slips/woocommerce-pdf-invoices-packingslips.php';
	const FLAG   = 'd360_pdf_engine_configured';
	const ACTION = 'd360_pdf_engine_setup';

	public static function register(): void {
		add_action( 'admin_post_' . self::ACTION, array( __CLASS__, 'handle' ) );
		add_action( 'admin_notices', array( __CLASS__, 'notice' ) );
	}

	public static function is_active(): bool {
		return function_exists( 'WPO_WCPDF' ) && function_exists( 'wcpdf_get_document' );
	}

	public static function is_installed(): bool {
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		return isset( get_plugins()[ self::FILE ] );
	}

	public static function is_ready(): bool {
		if ( ! self::is_active() ) {
			return false;
		}
		$settings = get_option( 'wpo_wcpdf_documents_settings_invoice', array() );
		return is_array( $settings ) && ! empty( $settings['enabled'] );
	}

	public static function url(): string {
		return wp_nonce_url( admin_url( 'admin-post.php?action=' . self::ACTION ), self::ACTION );
	}

	/** Switches on the invoice document. Only runs when the site owner clicks the setup button. */
	public static function configure(): void {
		$settings = get_option( 'wpo_wcpdf_documents_settings_invoice', array() );
		$settings = is_array( $settings ) ? $settings : array();
		if ( empty( $settings['enabled'] ) ) {
			$settings['enabled'] = 1;
			update_option( 'wpo_wcpdf_documents_settings_invoice', $settings );
		}
		update_option( self::FLAG, gmdate( 'c' ), false );
	}



	public static function handle(): void {
		if ( ! current_user_can( 'install_plugins' ) || ! current_user_can( 'activate_plugins' ) ) {
			wp_die( esc_html__( 'Your account cannot install plugins. Ask the site administrator to click this button.', 'd360-pos-documents' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( self::ACTION );
		$error = '';
		if ( ! self::is_installed() ) {
			require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
			require_once ABSPATH . 'wp-admin/includes/plugin-install.php';
			$api = plugins_api( 'plugin_information', array( 'slug' => self::SLUG, 'fields' => array( 'sections' => false ) ) );
			if ( is_wp_error( $api ) || empty( $api->download_link ) ) {
				$error = __( 'Could not connect to WordPress.org. Try again later or install it from Plugins → Add New.', 'd360-pos-documents' );
			} else {
				$upgrader = new Plugin_Upgrader( new WP_Ajax_Upgrader_Skin() );
				$result   = $upgrader->install( $api->download_link );
				if ( true !== $result ) {
					$error = __( 'The installation did not finish. Try from Plugins → Add New.', 'd360-pos-documents' );
				}
			}
		}
		if ( '' === $error && ! is_plugin_active( self::FILE ) ) {
			$activated = activate_plugin( self::FILE );
			if ( is_wp_error( $activated ) ) {
				$error = $activated->get_error_message();
			}
		}
		if ( '' === $error ) {
			self::configure();
		}
		set_transient( 'd360_pdf_engine_result_' . get_current_user_id(), '' === $error ? 'ok' : $error, 120 );
		wp_safe_redirect( wp_get_referer() ? wp_get_referer() : admin_url( 'admin.php?page=d360-onboarding' ) );
		exit;
	}

	public static function notice(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}
		$result = get_transient( 'd360_pdf_engine_result_' . get_current_user_id() );
		if ( false !== $result ) {
			delete_transient( 'd360_pdf_engine_result_' . get_current_user_id() );
			if ( 'ok' === $result ) {
				echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Invoice engine ready. Documents can now create PDF invoices.', 'd360-pos-documents' ) . '</p></div>';
			} else {
				echo '<div class="notice notice-error is-dismissible"><p>' . esc_html( (string) $result ) . '</p></div>';
			}
			return;
		}
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		$id     = $screen ? (string) $screen->id : '';
		if ( self::is_ready() || ( 'plugins' !== $id && false === strpos( $id, 'd360' ) && false === strpos( $id, 'digitalizat360' ) ) ) {
			return;
		}
		printf(
			'<div class="notice notice-warning"><p><strong>%s</strong> %s</p><p><a class="button button-primary" href="%s">%s</a></p></div>',
			esc_html__( 'Documents:', 'd360-pos-documents' ),
			self::is_active() ? esc_html__( 'PDF invoices are turned off in PDF Invoices & Packing Slips. Documents needs them to create invoice PDFs. Nothing changes until you click the button.', 'd360-pos-documents' ) : esc_html__( 'the free engine that creates the invoice PDFs is missing. Click the button to install it from WordPress.org and turn on its invoices.', 'd360-pos-documents' ),
			esc_url( self::url() ),
			self::is_active() ? esc_html__( 'Turn on PDF invoices', 'd360-pos-documents' ) : esc_html__( 'Install and set up now', 'd360-pos-documents' )
		);
	}
}
