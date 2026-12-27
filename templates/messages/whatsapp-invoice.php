<?php
/**
 * Default WhatsApp invoice message template.
 *
 * Available placeholders:
 * - {{customer_name}}
 * - {{shop_name}}
 * - {{order_number}}
 * - {{document_name}}
 *
 * @package Digitalizat360
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

return "Hola {{customer_name}}.\n\nTe enviamos la factura correspondiente a tu compra.\n\nMuchas gracias por confiar en nosotros.\n\n{{shop_name}}";
