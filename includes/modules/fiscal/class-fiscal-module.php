<?php
/**
 * Operational fiscal module.
 *
 * @package Digitalizat360\Modules\Fiscal
 */

namespace Digitalizat360\Modules\Fiscal;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use Digitalizat360\Admin\FiscalComingSoonPage;
use Digitalizat360\Fiscal\FiscalIntegrationRegistry;
use Digitalizat360\Integrations\TicketBai\TicketBaiAdapter;
use Digitalizat360\Integrations\Verifactu\VerifactuAdapter;
use Digitalizat360\Integrations\Verifactu\VerifactuCertificateStore;
use Digitalizat360\Integrations\Verifactu\VerifactuChainStore;
use Digitalizat360\Integrations\Verifactu\VerifactuDocumentRenderer;
use Digitalizat360\Integrations\Verifactu\VerifactuFlowControl;
use Digitalizat360\Integrations\Verifactu\VerifactuHashGenerator;
use Digitalizat360\Integrations\Verifactu\VerifactuInvoiceIdentityResolver;
use Digitalizat360\Integrations\Verifactu\VerifactuOrderMapper;
use Digitalizat360\Integrations\Verifactu\VerifactuQrSvgGenerator;
use Digitalizat360\Integrations\Verifactu\VerifactuQrUrl;
use Digitalizat360\Integrations\Verifactu\VerifactuRecordRepository;
use Digitalizat360\Integrations\Verifactu\VerifactuResponseParser;
use Digitalizat360\Integrations\Verifactu\VerifactuService;
use Digitalizat360\Integrations\Verifactu\VerifactuSettings;
use Digitalizat360\Integrations\Verifactu\VerifactuTaxMapper;
use Digitalizat360\Integrations\Verifactu\VerifactuXmlBuilder;
use Digitalizat360\Rest\VerifactuController;

/**
 * Builds isolated fiscal boundaries without coupling them to the document engine.
 */
final class FiscalModule {

	private FiscalIntegrationRegistry $registry;
	private ?VerifactuService $verifactu_service = null;

	public function __construct( ?FiscalIntegrationRegistry $registry = null ) {
		$this->registry = $registry ?? new FiscalIntegrationRegistry();
		$this->registry->register( new VerifactuAdapter() );
		$ticketbai_adapter = new TicketBaiAdapter();
		$this->registry->register( $ticketbai_adapter );

		// Strings are translated on init (WordPress 6.7+ loads translations just in time).
		add_action(
			'init',
			static function (): void {
				new FiscalComingSoonPage( 'd360-verifactu', 'VERI*FACTU', __( 'State fiscal integration planned for a future update.', 'd360-pos-documents' ) );
				new FiscalComingSoonPage( 'd360-ticketbai', 'TicketBAI', __( 'Territorial integration planned for Álava, Bizkaia and Gipuzkoa in a future update.', 'd360-pos-documents' ) );
			}
		);
	}

	/**
	 * VERI*FACTU is not part of this version: only an informative page is shown.
	 */
	public static function verifactu_lab_enabled(): bool {
		// This version never connects to the Spanish Tax Agency (AEAT): VERI*FACTU is not included.
		return false;
	}

	private function boot_verifactu(): void {
		// Not available in this version.
	}

	public function get_registry(): FiscalIntegrationRegistry { return $this->registry; }
	public function get_verifactu_service(): ?VerifactuService { return $this->verifactu_service; }
}
