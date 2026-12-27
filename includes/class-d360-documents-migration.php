<?php
/**
 * Coexistence with the old Digitalizat360 POS Toolkit (Lite or Pro).
 *
 * D360 POS Documents uses the same settings, tables and invoice numbering, so the
 * old Toolkit should not run at the same time. This class never activates or
 * deactivates any plugin: it only shows a notice so the administrator can
 * deactivate the old Toolkit manually from the Plugins screen.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
final class D360_Documents_Migration {
	const OLD = array( 'digitalizat360-pos-toolkit-pro/digitalizat360-pos-toolkit.php', 'digitalizat360-toolkit-pro/digitalizat360-pos-toolkit.php', 'digitalizat360-pos-toolkit/digitalizat360-pos-toolkit.php', 'digitalizat360-toolkit-lite/digitalizat360-pos-toolkit.php' );

	public static function register( string $file ): void {
		add_action( 'admin_notices', array( __CLASS__, 'notice' ) );
	}

	/**
	 * Returns the old Toolkit plugins that are currently active.
	 *
	 * @return string[]
	 */
	public static function active_old_plugins(): array {
		if ( ! function_exists( 'is_plugin_active' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		$active = array();
		foreach ( self::OLD as $old ) {
			if ( is_plugin_active( $old ) ) {
				$active[] = $old;
			}
		}
		return $active;
	}

	public static function notice(): void {
		if ( ! current_user_can( 'activate_plugins' ) || ! self::active_old_plugins() ) {
			return;
		}
		$url = admin_url( 'plugins.php?plugin_status=active' );
		echo '<div class="notice notice-warning"><p>'
			. esc_html__( 'The old Digitalizat360 POS Toolkit is still active. D360 POS Documents replaces it and uses the same invoices, series and settings, so running both at the same time can cause conflicts. Please deactivate the old Toolkit: no data will be deleted.', 'd360-pos-documents' )
			. ' <a href="' . esc_url( $url ) . '">' . esc_html__( 'Go to Plugins', 'd360-pos-documents' ) . '</a>'
			. '</p></div>';
	}
}
