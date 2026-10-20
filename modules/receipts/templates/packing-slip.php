<?php
/**
 * A4 packing slip: no prices, big "cash to collect" for the courier. Override via {theme}/storecockpit/packing-slip.php.
 *
 * @var \WC_Order           $order Order.
 * @var array<string,mixed> $store Receipt settings.
 * @var string              $css   Print stylesheet.
 *
 * @package StoreCockpit
 */

defined( 'ABSPATH' ) || exit;

$stcp_is_cod = 'cod' === $order->get_payment_method();
$stcp_ship   = $order->get_formatted_shipping_address( '' ) ? $order->get_formatted_shipping_address( '' ) : $order->get_formatted_billing_address( '' );
?>
<!DOCTYPE html>
<html lang="<?php echo esc_attr( str_replace( '_', '-', get_locale() ) ); ?>">
<head>
	<meta charset="utf-8">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<meta name="robots" content="noindex">
	<title>
	<?php
	/* translators: %s: order number */
	echo esc_html( sprintf( __( 'Packing slip #%s', 'storecockpit' ), $order->get_order_number() ) );
	?>
	</title>
	<style><?php echo $css; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Our own static stylesheet. ?></style>
</head>
<body>
<div class="toolbar">
	<button type="button" onclick="window.print()"><?php esc_html_e( 'Print', 'storecockpit' ); ?></button>
	<button type="button" class="alt" onclick="history.length > 1 ? history.back() : window.close()"><?php esc_html_e( 'Back', 'storecockpit' ); ?></button>
</div>
<div class="sheet">
	<div class="head">
		<div class="brand">
			<?php if ( ! empty( $store['logo_url'] ) ) : ?>
				<img src="<?php echo esc_url( $store['logo_url'] ); ?>" alt="">
			<?php endif; ?>
			<h1><?php echo esc_html( $store['store_name'] ); ?></h1>
			<p><?php echo esc_html( trim( $store['store_address_multiline'] . "\n" . $store['phone'] ) ); ?></p>
		</div>
		<div class="doc">
			<h2><?php esc_html_e( 'Packing slip', 'storecockpit' ); ?></h2>
			<p><?php /* translators: %s: order number */ echo esc_html( sprintf( __( 'Order #%s', 'storecockpit' ), $order->get_order_number() ) ); ?></p>
			<p><?php echo esc_html( wc_format_datetime( $order->get_date_created() ) ); ?></p>
		</div>
	</div>

	<div class="cols">
		<div>
			<h3><?php esc_html_e( 'Deliver to', 'storecockpit' ); ?></h3>
			<p><?php echo esc_html( \StoreCockpit\Support\Format::plain( (string) $stcp_ship ) ); ?></p>
			<?php if ( $order->get_billing_phone() ) : ?>
				<p><strong><?php echo esc_html( $order->get_billing_phone() ); ?></strong></p>
			<?php endif; ?>
		</div>
	</div>

	<?php if ( $stcp_is_cod ) : ?>
		<div class="cod">
			<span><?php esc_html_e( 'Cash to collect', 'storecockpit' ); ?></span>
			<span><?php echo wp_kses_post( wc_price( $order->get_total(), array( 'currency' => $order->get_currency() ) ) ); ?></span>
		</div>
	<?php endif; ?>

	<table>
		<thead>
			<tr>
				<th></th>
				<th><?php esc_html_e( 'Item', 'storecockpit' ); ?></th>
				<th class="num"><?php esc_html_e( 'Qty', 'storecockpit' ); ?></th>
			</tr>
		</thead>
		<tbody>
		<?php foreach ( $order->get_items() as $stcp_item ) : ?>
			<?php $stcp_product = $stcp_item instanceof \WC_Order_Item_Product ? $stcp_item->get_product() : false; ?>
			<tr>
				<td><span class="box"></span></td>
				<td>
					<?php echo esc_html( $stcp_item->get_name() ); ?>
					<?php if ( $stcp_product && $stcp_product->get_sku() ) : ?>
						<br><small><?php echo esc_html( $stcp_product->get_sku() ); ?></small>
					<?php endif; ?>
				</td>
				<td class="num"><strong><?php echo esc_html( (string) $stcp_item->get_quantity() ); ?></strong></td>
			</tr>
		<?php endforeach; ?>
		</tbody>
	</table>

	<?php if ( $order->get_customer_note() ) : ?>
		<div class="note"><strong><?php esc_html_e( 'Customer note', 'storecockpit' ); ?>:</strong> <?php echo esc_html( $order->get_customer_note() ); ?></div>
	<?php endif; ?>
</div>
</body>
</html>
