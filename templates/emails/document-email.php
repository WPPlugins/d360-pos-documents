<?php
/**
 * Document email body.
 *
 * Available variables:
 *
 * @var WC_Order $order
 * @var string   $order_number
 * @var string   $customer_name
 * @var string   $shop_name
 * @var string   $recipient
 * @var object   $asset
 *
 * @package Digitalizat360
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<p>
	<?php
	printf(
		/* translators: %s: customer name. */
		esc_html__( 'Hello %s,', 'd360-pos-documents' ),
		esc_html( $customer_name )
	);
	?>
</p>

<p>
	<?php
	printf(
		/* translators: %s: WooCommerce order number. */
		esc_html__( 'Please find attached the invoice for your order #%s.', 'd360-pos-documents' ),
		esc_html( $order_number )
	);
	?>
</p>

<p><?php esc_html_e( 'The PDF document is included as an attachment in this email.', 'd360-pos-documents' ); ?></p>

<p>
	<?php esc_html_e( 'Thank you for your purchase.', 'd360-pos-documents' ); ?><br>
	<strong><?php echo esc_html( $shop_name ); ?></strong>
</p>
