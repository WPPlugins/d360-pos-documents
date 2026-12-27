<?php

/**
 * Plugin Name: D360 POS Documents
 * Plugin URI: https://digitalizat360.com/producto/d360-pos-documents/
 * Description: Full, simplified and corrective invoices for WooCommerce stores in Spain: series, tax ID, document center and email delivery.
 * Version: 1.0.9
 * Author: Digitalizat360
 * Author URI: https://digitalizat360.com/
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Requires at least: 6.5
 * Requires PHP: 8.1
 * Requires Plugins: woocommerce
 * Text Domain: d360-pos-documents
 * Domain Path: /languages
 */
if ( !defined( 'ABSPATH' ) ) {
    exit;
}
if ( defined( 'D360_POS_TOOLKIT_VERSION' ) || class_exists( 'D360_Plugin', false ) ) {
    return;
}
define( 'D360_POS_TOOLKIT_VERSION', '1.0.9' );
define( 'D360_POS_TOOLKIT_EDITION', 'pro' );
define( 'D360_POS_TOOLKIT_FILE', __FILE__ );
define( 'D360_POS_DOCUMENTS', true );
if ( !function_exists( 'd360_docs_fs' ) ) {
    /** Freemius: free version on WordPress.org, Pro plan with licence. */
    function d360_docs_fs() {
        global $d360_docs_fs;
        if ( !isset( $d360_docs_fs ) ) {
            require_once __DIR__ . '/vendor/freemius/start.php';
            $d360_docs_fs = fs_dynamic_init( array(
                'id'               => '44663',
                'slug'             => 'd360-pos-documents',
                'premium_slug'     => 'd360-pos-documents-premium',
                'type'             => 'plugin',
                'public_key'       => 'pk_37a0ca3164886753fb329c1f9ce89',
                'is_premium'       => false,
                'premium_suffix'   => 'Pro',
                'has_addons'       => false,
                'has_paid_plans'   => true,
                'is_org_compliant' => true,
                'menu'             => array(
                    'slug'    => 'd360-getting-started',
                    'parent'  => array(
                        'slug' => 'woocommerce',
                    ),
                    'support' => false,
                ),
                'is_live'          => true,
            ) );
        }
        return $d360_docs_fs;
    }

    d360_docs_fs();
    do_action( 'd360_docs_fs_loaded' );
    // Settings and document history are kept on uninstall; only the onboarding notice is reset.
    d360_docs_fs()->add_action( 'after_uninstall', static function () : void {
        delete_metadata(
            'user',
            0,
            'd360_toolkit_onboarding_notice_dismissed',
            '',
            true
        );
    } );
}
define( 'D360_POS_TOOLKIT_PATH', trailingslashit( plugin_dir_path( __FILE__ ) ) );
define( 'D360_POS_TOOLKIT_URL', trailingslashit( plugin_dir_url( __FILE__ ) ) );
define( 'D360_VERIFACTU_PRODUCTION_RELEASE', false ); // VERI*FACTU is not included in this version.
// AEAT validation completed; responsible declaration included in legal/.
add_action( 'before_woocommerce_init', static function () : void {
    if ( class_exists( '\\Automattic\\WooCommerce\\Utilities\\FeaturesUtil' ) ) {
        \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
    }
} );
require_once D360_POS_TOOLKIT_PATH . 'includes/platform/documents/class-document-request.php';
require_once D360_POS_TOOLKIT_PATH . 'includes/platform/documents/class-document-asset.php';
require_once D360_POS_TOOLKIT_PATH . 'includes/platform/documents/class-document-action-request.php';
require_once D360_POS_TOOLKIT_PATH . 'includes/platform/documents/class-document-action-result.php';
require_once D360_POS_TOOLKIT_PATH . 'includes/platform/documents/interface-document-channel.php';
require_once D360_POS_TOOLKIT_PATH . 'includes/platform/documents/class-document-channel-registry.php';
require_once D360_POS_TOOLKIT_PATH . 'includes/sources/woocommerce/class-woocommerce-order-source.php';
require_once D360_POS_TOOLKIT_PATH . 'includes/providers/wp-overnight/class-wp-overnight-invoice-provider.php';
require_once D360_POS_TOOLKIT_PATH . 'includes/platform/documents/class-document-service.php';
require_once D360_POS_TOOLKIT_PATH . 'includes/infrastructure/communication/class-phone-normalizer.php';
require_once D360_POS_TOOLKIT_PATH . 'includes/transports/class-woocommerce-mail-transport.php';
require_once D360_POS_TOOLKIT_PATH . 'includes/channels/email/class-email-message-builder.php';
require_once D360_POS_TOOLKIT_PATH . 'includes/channels/email/class-email-channel.php';
require_once D360_POS_TOOLKIT_PATH . 'includes/channels/whatsapp/interface-whatsapp-transport.php';
require_once D360_POS_TOOLKIT_PATH . 'includes/channels/whatsapp/class-whatsapp-click-to-chat-transport.php';
require_once D360_POS_TOOLKIT_PATH . 'includes/channels/whatsapp/class-whatsapp-message-builder.php';
require_once D360_POS_TOOLKIT_PATH . 'includes/channels/whatsapp/class-whatsapp-channel.php';
require_once D360_POS_TOOLKIT_PATH . 'includes/audit/class-document-audit.php';
require_once D360_POS_TOOLKIT_PATH . 'includes/platform/documents/class-document-action-service.php';
require_once D360_POS_TOOLKIT_PATH . 'includes/platform/documents/class-document-capability-service.php';
require_once D360_POS_TOOLKIT_PATH . 'includes/rest/class-document-actions-controller.php';
require_once D360_POS_TOOLKIT_PATH . 'includes/admin/class-document-file-controller.php';
require_once D360_POS_TOOLKIT_PATH . 'includes/admin/class-document-center-query.php';
require_once D360_POS_TOOLKIT_PATH . 'includes/rest/class-document-center-controller.php';
require_once D360_POS_TOOLKIT_PATH . 'includes/ui/class-toolkit-components.php';
require_once D360_POS_TOOLKIT_PATH . 'includes/edition/class-edition-identity.php';
require_once D360_POS_TOOLKIT_PATH . 'includes/admin/class-onboarding-page.php';
require_once D360_POS_TOOLKIT_PATH . 'includes/commercial/class-commercial-status.php';
require_once D360_POS_TOOLKIT_PATH . 'includes/commercial/interface-commercial-provider.php';
require_once D360_POS_TOOLKIT_PATH . 'includes/commercial/class-offline-commercial-provider.php';
require_once D360_POS_TOOLKIT_PATH . 'includes/admin/class-commercial-status-page.php';
require_once D360_POS_TOOLKIT_PATH . 'includes/settings/class-toolkit-settings.php';
if ( !class_exists( 'Digitalizat360\\Customers\\CustomerProfileService', false ) ) {
    require_once D360_POS_TOOLKIT_PATH . 'includes/customers/class-customer-profile-service.php';
}
require_once D360_POS_TOOLKIT_PATH . 'includes/rectifying/class-rectifying-invoice-module.php';
require_once D360_POS_TOOLKIT_PATH . 'includes/admin/class-document-center-page.php';
require_once D360_POS_TOOLKIT_PATH . 'includes/diagnostics/class-diagnostic-service.php';
require_once D360_POS_TOOLKIT_PATH . 'includes/admin/class-diagnostics-page.php';
require_once D360_POS_TOOLKIT_PATH . 'includes/admin/class-settings-page.php';
require_once D360_POS_TOOLKIT_PATH . 'includes/fiscal/interface-fiscal-integration.php';
require_once D360_POS_TOOLKIT_PATH . 'includes/fiscal/class-fiscal-integration-registry.php';
require_once D360_POS_TOOLKIT_PATH . 'includes/integrations/ticketbai/class-ticketbai-territory-profile.php';
require_once D360_POS_TOOLKIT_PATH . 'includes/integrations/ticketbai/class-ticketbai-territory-registry.php';
require_once D360_POS_TOOLKIT_PATH . 'includes/integrations/ticketbai/class-ticketbai-adapter.php';
require_once D360_POS_TOOLKIT_PATH . 'includes/integrations/verifactu/class-verifactu-adapter.php';
require_once D360_POS_TOOLKIT_PATH . 'includes/integrations/verifactu/class-verifactu-settings.php';
require_once D360_POS_TOOLKIT_PATH . 'includes/integrations/verifactu/class-verifactu-secret-box.php';
require_once D360_POS_TOOLKIT_PATH . 'includes/integrations/verifactu/class-verifactu-certificate-store.php';
require_once D360_POS_TOOLKIT_PATH . 'includes/integrations/verifactu/class-verifactu-hash-generator.php';
require_once D360_POS_TOOLKIT_PATH . 'includes/integrations/verifactu/class-verifactu-qr-url.php';
require_once D360_POS_TOOLKIT_PATH . 'includes/integrations/verifactu/class-verifactu-qr-svg-generator.php';
require_once D360_POS_TOOLKIT_PATH . 'includes/integrations/verifactu/class-verifactu-invoice-identity-resolver.php';
require_once D360_POS_TOOLKIT_PATH . 'includes/integrations/verifactu/class-verifactu-tax-mapper.php';
require_once D360_POS_TOOLKIT_PATH . 'includes/integrations/verifactu/class-verifactu-order-mapper.php';
require_once D360_POS_TOOLKIT_PATH . 'includes/integrations/verifactu/class-verifactu-record-repository.php';
require_once D360_POS_TOOLKIT_PATH . 'includes/integrations/verifactu/class-verifactu-chain-store.php';
require_once D360_POS_TOOLKIT_PATH . 'includes/integrations/verifactu/class-verifactu-flow-control.php';
require_once D360_POS_TOOLKIT_PATH . 'includes/integrations/verifactu/class-verifactu-xml-builder.php';
require_once D360_POS_TOOLKIT_PATH . 'includes/integrations/verifactu/class-verifactu-response-parser.php';
require_once D360_POS_TOOLKIT_PATH . 'includes/integrations/verifactu/interface-verifactu-transport.php';
require_once D360_POS_TOOLKIT_PATH . 'includes/integrations/verifactu/class-verifactu-service.php';
require_once D360_POS_TOOLKIT_PATH . 'includes/integrations/verifactu/class-verifactu-document-renderer.php';
require_once D360_POS_TOOLKIT_PATH . 'includes/rest/class-verifactu-controller.php';
require_once D360_POS_TOOLKIT_PATH . 'includes/admin/class-verifactu-page.php';
require_once D360_POS_TOOLKIT_PATH . 'includes/admin/class-ticketbai-page.php';
require_once D360_POS_TOOLKIT_PATH . 'includes/admin/class-fiscal-coming-soon-page.php';
require_once D360_POS_TOOLKIT_PATH . 'includes/modules/fiscal/class-fiscal-module.php';
require_once D360_POS_TOOLKIT_PATH . 'includes/adapters/class-pdf-invoices-adapter.php';
require_once D360_POS_TOOLKIT_PATH . 'includes/services/class-document-service.php';
require_once D360_POS_TOOLKIT_PATH . 'includes/modules/documents/class-document-module.php';
require_once D360_POS_TOOLKIT_PATH . 'includes/bridges/class-vitepos-bridge.php';
require_once D360_POS_TOOLKIT_PATH . 'includes/admin/class-pdf-engine-setup.php';
require_once D360_POS_TOOLKIT_PATH . 'includes/admin/class-responsible-declaration.php';
D360_Pdf_Engine_Setup::register();
// Credit note tables are created on activation (and checked again on init in case activation was skipped).
register_activation_hook( __FILE__, static function () {
    ( new D360_Rectifying_Repository() )->install();
} );
require_once D360_POS_TOOLKIT_PATH . 'includes/class-d360-documents-migration.php';
D360_Documents_Migration::register( __FILE__ );
require_once D360_POS_TOOLKIT_PATH . 'includes/class-d360-plugin.php';
require_once D360_POS_TOOLKIT_PATH . 'includes/class-d360-js-i18n.php';
D360_Docs_JS_I18n::register();
add_action( 'plugins_loaded', static function () : void {
    // Bundled translations (Spanish). Language packs from WordPress.org take priority when installed.
    load_plugin_textdomain( 'd360-pos-documents', false, dirname( plugin_basename( __FILE__ ) ) . '/languages' );
}, 0 );
/**
 * Adds the customer tax identifier to every WP Overnight invoice, including
 * historical orders created before the current customer profile was introduced.
 */
add_action(
    'wpo_wcpdf_after_billing_address',
    static function ( $document_type, $order ) : void {
        if ( 'invoice' !== (string) $document_type || !$order instanceof \WC_Order ) {
            return;
        }
        $tax_id = '';
        $keys = array(
            'billing_nif',
            '_billing_nif',
            'billing_cif',
            '_billing_cif',
            'billing_vat',
            '_billing_vat',
            'billing_tax_id',
            '_billing_tax_id',
            'vat_number',
            '_vat_number',
            'd360_tax_id'
        );
        foreach ( $keys as $key ) {
            $value = trim( (string) $order->get_meta( $key, true ) );
            if ( '' !== $value ) {
                $tax_id = $value;
                break;
            }
        }
        if ( '' === $tax_id ) {
            $snapshot = $order->get_meta( '_d360_customer_profile_snapshot', true );
            if ( is_array( $snapshot ) ) {
                $tax_id = trim( (string) ($snapshot['tax_id'] ?? '') );
            }
        }
        if ( '' === $tax_id && $order->get_customer_id() > 0 ) {
            foreach ( $keys as $key ) {
                $value = trim( (string) get_user_meta( $order->get_customer_id(), $key, true ) );
                if ( '' !== $value ) {
                    $tax_id = $value;
                    break;
                }
            }
        }
        if ( '' === $tax_id ) {
            return;
        }
        echo '<p class="billing-tax-id"><strong>' . esc_html__( 'NIF/CIF/DNI', 'd360-pos-documents' ) . ':</strong> ' . esc_html( $tax_id ) . '</p>';
    },
    20,
    2
);