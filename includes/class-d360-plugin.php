<?php

/**
 * Plugin bootstrap.
 *
 * @package Digitalizat360\POSToolkit
 */
if ( !defined( 'ABSPATH' ) ) {
    exit;
}
use Digitalizat360\Admin\DocumentCenterPage;
use Digitalizat360\Admin\DocumentCenterQuery;
use Digitalizat360\Admin\DocumentFileController;
use Digitalizat360\Admin\DiagnosticsPage;
use Digitalizat360\Admin\SettingsPage;
use Digitalizat360\Admin\OnboardingPage;
use Digitalizat360\Admin\CommercialStatusPage;
use Digitalizat360\Audit\DocumentAudit;
use Digitalizat360\Diagnostics\DiagnosticService;
use Digitalizat360\Edition\EditionIdentity;
use Digitalizat360\Commercial\OfflineCommercialProvider;
use Digitalizat360\Channels\Email\EmailChannel;
use Digitalizat360\Channels\Email\EmailMessageBuilder;
use Digitalizat360\Channels\WhatsApp\WhatsAppChannel;
use Digitalizat360\Channels\WhatsApp\WhatsAppClickToChatTransport;
use Digitalizat360\Channels\WhatsApp\WhatsAppMessageBuilder;
use Digitalizat360\Infrastructure\Communication\PhoneNormalizer;
use Digitalizat360\Modules\Fiscal\FiscalModule;
use Digitalizat360\Platform\Documents\DocumentActionService;
use Digitalizat360\Platform\Documents\DocumentCapabilityService;
use Digitalizat360\Platform\Documents\DocumentChannelRegistry;
use Digitalizat360\Platform\Documents\DocumentService;
use Digitalizat360\Providers\WpOvernight\WpOvernightInvoiceProvider;
use Digitalizat360\Rest\DocumentActionsController;
use Digitalizat360\Rest\DocumentCenterController;
use Digitalizat360\Sources\WooCommerce\WooCommerceOrderSource;
use Digitalizat360\Settings\ToolkitSettings;
use Digitalizat360\Transports\WooCommerceMailTransport;
use Digitalizat360\Customers\CustomerProfileService;
/**
 * Initializes D360 POS Documents.
 */
final class D360_Plugin {
    private FiscalModule $fiscal_module;

    public function __construct() {
        $this->fiscal_module = new FiscalModule();
        $this->load_document_toolkit();
    }

    /**
     * Builds the document services and VitePOS bridge.
     */
    private function load_document_toolkit() : void {
        new OnboardingPage(new EditionIdentity());
        new CommercialStatusPage(new OfflineCommercialProvider());
        $toolkit_settings = new ToolkitSettings();
        $customer_profiles = new CustomerProfileService();
        $order_source = new WooCommerceOrderSource();
        $invoice_provider = new WpOvernightInvoiceProvider();
        $document_service = new DocumentService($order_source, $invoice_provider);
        $mail_transport = new WooCommerceMailTransport();
        $email_builder = new EmailMessageBuilder();
        $email_channel = new EmailChannel($email_builder, $mail_transport);
        $phone_normalizer = new PhoneNormalizer();
        $whatsapp_builder = new WhatsAppMessageBuilder();
        $whatsapp_transport = new WhatsAppClickToChatTransport($phone_normalizer);
        $whatsapp_channel = new WhatsAppChannel($phone_normalizer, $whatsapp_builder, $whatsapp_transport);
        $channel_registry = new DocumentChannelRegistry();
        $channel_registry->register( $email_channel );
        $channel_registry->register( $whatsapp_channel );
        $audit = new DocumentAudit($order_source);
        $action_service = new DocumentActionService(
            $document_service,
            $order_source,
            $channel_registry,
            $audit
        );
        $capability_service = new DocumentCapabilityService($document_service, $order_source, $channel_registry);
        new DocumentActionsController($action_service, $capability_service, $order_source);
        new DocumentFileController($document_service, $order_source);
        new DocumentCenterController(new DocumentCenterQuery($order_source, $document_service), $order_source);
        new DocumentCenterPage($toolkit_settings);
        $diagnostic_service = new DiagnosticService($this->fiscal_module->get_registry());
        new DiagnosticsPage($diagnostic_service);
        new SettingsPage($toolkit_settings, $diagnostic_service);
        $rectifying_repository = new D360_Rectifying_Repository();
        $rectifying_pdf = new D360_Rectifying_Pdf();
        $rectifying_service = new D360_Rectifying_Service($rectifying_repository, $rectifying_pdf, $toolkit_settings);
        new D360_Rectifying_Invoice_Module($toolkit_settings, $rectifying_repository, $rectifying_service);
        new D360_Document_Module();
        new D360_VitePOS_Bridge($this->fiscal_module->get_verifactu_service(), $toolkit_settings);
    }

}

new D360_Plugin();