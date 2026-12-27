<?php
/**
 * VERI*FACTU document rendering hooks.
 *
 * @package Digitalizat360\Integrations\Verifactu
 */

namespace Digitalizat360\Integrations\Verifactu;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use WC_Order;

/**
 * Embeds the statutory tax QR into WP Overnight ordinary invoices.
 */
final class VerifactuDocumentRenderer {

	public function __construct(
		private VerifactuService $service,
		private VerifactuQrSvgGenerator $qr_generator
	) {}

	/**
	 * WP Overnight template action.
	 *
	 * @param string   $document_type Document type.
	 * @param WC_Order $order Order.
	 */
	public function render_invoice_qr( string $document_type, $order ): void {
		if ( 'invoice' !== $document_type || ! $order instanceof WC_Order ) {
			return;
		}
		$data = $this->service->order_data( (int) $order->get_id() );
		if ( empty( $data['available'] ) || 'F1' !== (string) ( $data['invoice_type'] ?? '' ) || empty( $data['qr_url'] ) ) {
			return;
		}
		$svg = $this->qr_generator->svg( (string) $data['qr_url'], 34 );
		?>
		<div class="d360-verifactu-invoice-qr" style="margin-top:8mm;page-break-inside:avoid;text-align:left;">
			<div style="font-size:9pt;margin-bottom:2mm;"><?php echo esc_html__( 'QR tributario:', 'd360-pos-documents' ); ?></div>
			<?php echo $svg; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- SVG generated internally from a URL encoded by Documents. ?>
			<div style="font-size:9pt;font-weight:700;margin-top:2mm;"><?php echo esc_html__( 'VERI*FACTU · Factura verificable en la sede electrónica de la AEAT', 'd360-pos-documents' ); ?></div>
			<?php if ( 'test' === (string) ( $data['environment'] ?? '' ) ) : ?>
				<div style="font-size:8pt;margin-top:1mm;"><?php echo esc_html__( 'ENTORNO DE PRUEBAS AEAT', 'd360-pos-documents' ); ?></div>
			<?php endif; ?>
		</div>
		<?php
	}
}
