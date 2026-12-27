<?php
/**
 * Translations for the Documents JavaScript (admin Document Center and VitePOS screens).
 *
 * The scripts keep their Spanish source text as lookup keys and read the translated
 * text from window.D360DocsI18n, which this class prints as a tiny script.
 *
 * @package D360_POS_Documents
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class D360_Docs_JS_I18n {
	const ACTION = 'd360_docs_i18n';

	public static function register(): void {
		add_action( 'wp_ajax_' . self::ACTION, array( __CLASS__, 'output' ) );
		add_action( 'wp_ajax_nopriv_' . self::ACTION, array( __CLASS__, 'output' ) );
	}

	/** URL of the translations script for the current language. */
	public static function url(): string {
		return add_query_arg(
			array(
				'action' => self::ACTION,
				'ver'    => D360_POS_TOOLKIT_VERSION,
				'lang'   => determine_locale(),
			),
			admin_url( 'admin-ajax.php' )
		);
	}

	/** Registers the translations as a script handle other scripts can depend on. */
	public static function register_script(): string {
		wp_register_script( 'd360-docs-i18n', self::url(), array(), null, false ); // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion -- The version and language are already in the URL.
		return 'd360-docs-i18n';
	}

	/** @return array<string,string> */
	public static function strings(): array {
		return array(
			'Pedido' => __( 'Order', 'd360-pos-documents' ),
			'Fecha' => __( 'Date', 'd360-pos-documents' ),
			'Cliente' => __( 'Customer', 'd360-pos-documents' ),
			'Sin email' => __( 'No email', 'd360-pos-documents' ),
			'Importe' => __( 'Amount', 'd360-pos-documents' ),
			'Estados' => __( 'Statuses', 'd360-pos-documents' ),
			'Acciones' => __( 'Actions', 'd360-pos-documents' ),
			'Previsualizar' => __( 'Preview', 'd360-pos-documents' ),
			'Descargar' => __( 'Download', 'd360-pos-documents' ),
			'Reimprimir' => __( 'Reprint', 'd360-pos-documents' ),
			'Abrir PDF para imprimir.' => __( 'Open the PDF to print it.', 'd360-pos-documents' ),
			'Reenviar email' => __( 'Resend email', 'd360-pos-documents' ),
			'PDF no disponible' => __( 'PDF not available', 'd360-pos-documents' ),
			'Anterior' => __( 'Previous', 'd360-pos-documents' ),
			'Siguiente' => __( 'Next', 'd360-pos-documents' ),
			'API de WordPress no disponible.' => __( 'WordPress API not available.', 'd360-pos-documents' ),
			'No se ha podido cargar.' => __( 'Could not load.', 'd360-pos-documents' ),
			'Enviando…' => __( 'Sending…', 'd360-pos-documents' ),
			'Factura enviada correctamente.' => __( 'Invoice sent successfully.', 'd360-pos-documents' ),
			'No se ha podido enviar.' => __( 'Could not send.', 'd360-pos-documents' ),
			'Enviar factura' => __( 'Send invoice', 'd360-pos-documents' ),
			'No se ha encontrado la configuración REST de VitePOS.' => __( 'The VitePOS REST settings were not found.', 'd360-pos-documents' ),
			'No se ha podido completar la solicitud.' => __( 'The request could not be completed.', 'd360-pos-documents' ),
			'La solicitud ha tardado demasiado. Inténtalo de nuevo.' => __( 'The request took too long. Please try again.', 'd360-pos-documents' ),
			'Abrir factura PDF' => __( 'Open PDF invoice', 'd360-pos-documents' ),
			'Abrir WhatsApp' => __( 'Open WhatsApp', 'd360-pos-documents' ),
			'Preparando…' => __( 'Preparing…', 'd360-pos-documents' ),
			'Preparar entrega' => __( 'Prepare delivery', 'd360-pos-documents' ),
			'Enviar' => __( 'Send', 'd360-pos-documents' ),
			'Próximamente.' => __( 'Coming soon.', 'd360-pos-documents' ),
			'Próximamente' => __( 'Coming soon', 'd360-pos-documents' ),
			'Cargando datos del pedido…' => __( 'Loading order details…', 'd360-pos-documents' ),
			'Cargando información del documento…' => __( 'Loading document information…', 'd360-pos-documents' ),
			'Documento' => __( 'Document', 'd360-pos-documents' ),
			'Se utilizará el email guardado en el pedido.' => __( 'The email saved in the order will be used.', 'd360-pos-documents' ),
			'El pedido no tiene un email guardado. Introduce un destinatario.' => __( 'The order has no saved email. Enter a recipient.', 'd360-pos-documents' ),
			'Se utilizará el teléfono guardado en el pedido.' => __( 'The phone number saved in the order will be used.', 'd360-pos-documents' ),
			'El pedido no tiene teléfono. Introduce el número en formato internacional.' => __( 'The order has no phone number. Enter it in international format.', 'd360-pos-documents' ),
			'El documento no está disponible para este pedido.' => __( 'The document is not available for this order.', 'd360-pos-documents' ),
			'No hay canales documentales disponibles.' => __( 'No delivery channels available.', 'd360-pos-documents' ),
			'No se ha podido cargar el Centro documental.' => __( 'The Document Center could not be loaded.', 'd360-pos-documents' ),
			'Preparando factura PDF…' => __( 'Preparing PDF invoice…', 'd360-pos-documents' ),
			'Preparando WhatsApp…' => __( 'Preparing WhatsApp…', 'd360-pos-documents' ),
			'Selecciona un canal disponible.' => __( 'Select an available channel.', 'd360-pos-documents' ),
			'Preparando la factura y WhatsApp…' => __( 'Preparing the invoice and WhatsApp…', 'd360-pos-documents' ),
			'Enviando el documento…' => __( 'Sending the document…', 'd360-pos-documents' ),
			'Factura y WhatsApp preparados. Adjunta el PDF y pulsa enviar.' => __( 'Invoice and WhatsApp ready. Attach the PDF and press send.', 'd360-pos-documents' ),
			'No se ha podido completar la entrega.' => __( 'The delivery could not be completed.', 'd360-pos-documents' ),
			'Correo electrónico' => __( 'Email address', 'd360-pos-documents' ),
			'cliente@ejemplo.com' => __( 'customer@example.com', 'd360-pos-documents' ),
			'Utilizar el email del cliente' => __( 'Use the customer\'s email', 'd360-pos-documents' ),
			'Teléfono de WhatsApp' => __( 'WhatsApp phone', 'd360-pos-documents' ),
			'Utilizar el teléfono del pedido' => __( 'Use the order\'s phone number', 'd360-pos-documents' ),
			'Se abrirán la factura y la conversación. WhatsApp no permite adjuntar el PDF automáticamente: arrástralo o selecciónalo y pulsa enviar.' => __( 'The invoice and the conversation will open. WhatsApp does not allow attaching the PDF automatically: drag or select it and press send.', 'd360-pos-documents' ),
			'Centro documental' => __( 'Document center', 'd360-pos-documents' ),
			'Cerrar' => __( 'Close', 'd360-pos-documents' ),
			'Documento actual' => __( 'Current document', 'd360-pos-documents' ),
			'Factura' => __( 'Invoice', 'd360-pos-documents' ),
			'Canales' => __( 'Channels', 'd360-pos-documents' ),
			'Cancelar' => __( 'Cancel', 'd360-pos-documents' ),
			'No se ha podido identificar el pedido.' => __( 'The order could not be identified.', 'd360-pos-documents' ),
			'No se encontró vitePosBase.' => __( 'vitePosBase was not found.', 'd360-pos-documents' ),
			'No se ha podido obtener la factura PDF.' => __( 'The PDF invoice could not be retrieved.', 'd360-pos-documents' ),
			'No se ha podido identificar el pedido de VitePOS.' => __( 'The VitePOS order could not be identified.', 'd360-pos-documents' ),
			'Generando factura PDF…' => __( 'Generating PDF invoice…', 'd360-pos-documents' ),
			'No se ha podido abrir la factura PDF.' => __( 'The PDF invoice could not be opened.', 'd360-pos-documents' ),
			'El Centro documental no está disponible.' => __( 'The Document Center is not available.', 'd360-pos-documents' ),
			'Acciones de impresión y documentos' => __( 'Print and document actions', 'd360-pos-documents' ),
			'Abrir factura' => __( 'Open invoice', 'd360-pos-documents' ),
			'Página %1$s de %2$s · %3$s pedidos' => /* translators: 1: current page, 2: total pages, 3: number of orders. */ __( 'Page %1$s of %2$s · %3$s orders', 'd360-pos-documents' ),
			'Pedido #%1$s · %2$s' => /* translators: 1: order number, 2: customer name. */ __( 'Order #%1$s · %2$s', 'd360-pos-documents' ),
		);
	}

	public static function output(): void {
		nocache_headers();
		header( 'Content-Type: application/javascript; charset=utf-8' );
		echo 'window.D360DocsI18n=' . wp_json_encode( self::strings() ) . ';'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON-encoded translation strings served as a script.
		exit;
	}
}
