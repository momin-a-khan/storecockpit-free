<?php
/**
 * A4 invoice. Override by copying to {theme}/storecockpit/invoice.php.
 *
 * @var \WC_Order           $order Order.
 * @var array<string,mixed> $store Receipt settings.
 * @var string              $css   Print stylesheet.
 *
 * @package StoreCockpit
 */

defined( 'ABSPATH' ) || exit;

$stcp_is_cod = 'cod' === $order->get_payment_method();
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
	echo esc_html( sprintf( __( 'Invoice #%s', 'storecockpit' ), $order->get_order_number() ) );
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
			<p><?php echo esc_html( trim( $store['store_address_multiline'] . "\n" . $store['phone'] . "\n" . $store['email'] ) ); ?></p>
		</div>
		<div class="doc">
			<h2><?php esc_html_e( 'Invoice', 'storecockpit' ); ?></h2>
			<p><?php /* translators: %s: order number */ echo esc_html( sprintf( __( 'Order #%s', 'storecockpit' ), $order->get_order_number() ) ); ?></p>
			<p><?php echo esc_html( wc_format_datetime( $order->get_date_created() ) ); ?></p>
			<p><?php echo esc_html( $order->get_payment_method_title() ); ?></p>
		</div>
	</div>

	<div class="cols">
		<div>
			<h3><?php esc_html_e( 'Bill to', 'storecockpit' ); ?></h3>
			<p><?php echo esc_html( \StoreCockpit\Support\Format::plain( (string) $order->get_formatted_billing_address( '' ) ) ); ?></p>
			<?php if ( $order->get_billing_phone() ) : ?>
				<p><?php echo esc_html( $order->get_billing_phone() ); ?></p>
			<?php endif; ?>
		</div>
		<?php if ( $order->needs_shipping_address() && $order->get_formatted_shipping_address( '' ) ) : ?>
			<div>
				<h3><?php esc_html_e( 'Ship to', 'storecockpit' ); ?></h3>
				<p><?php echo esc_html( \StoreCockpit\Support\Format::plain( (string) $order->get_formatted_shipping_address( '' ) ) ); ?></p>
			</div>
		<?php endif; ?>
	</div>

	<table>
		<thead>
			<tr>
				<th><?php esc_html_e( 'Item', 'storecockpit' ); ?></th>
				<th class="num"><?php esc_html_e( 'Qty', 'storecockpit' ); ?></th>
				<th class="num"><?php esc_html_e( 'Total', 'storecockpit' ); ?></th>
			</tr>
		</thead>
		<tbody>
		<?php foreach ( $order->get_items() as $stcp_item ) : ?>
			<?php $stcp_product = $stcp_item instanceof \WC_Order_Item_Product ? $stcp_item->get_product() : false; ?>
			<tr>
				<td>
					<?php echo esc_html( $stcp_item->get_name() ); ?>
					<?php if ( $stcp_product && $stcp_product->get_sku() ) : ?>
						<br><small><?php echo esc_html( $stcp_product->get_sku() ); ?></small>
					<?php endif; ?>
				</td>
				<td class="num"><?php echo esc_html( (string) $stcp_item->get_quantity() ); ?></td>
				<td class="num"><?php echo wp_kses_post( $order->get_formatted_line_subtotal( $stcp_item ) ); ?></td>
			</tr>
		<?php endforeach; ?>
		</tbody>
	</table>

	<table class="totals">
		<?php foreach ( $order->get_order_item_totals() as $stcp_row ) : ?>
			<tr>
				<td><?php echo esc_html( rtrim( (string) $stcp_row['label'], ':' ) ); ?></td>
				<td class="num"><?php echo wp_kses_post( $stcp_row['value'] ); ?></td>
			</tr>
		<?php endforeach; ?>
	</table>

	<?php if ( $stcp_is_cod ) : ?>
		<div class="cod">
			<span><?php esc_html_e( 'Cash to collect', 'storecockpit' ); ?></span>
			<span><?php echo wp_kses_post( wc_price( $order->get_total(), array( 'currency' => $order->get_currency() ) ) ); ?></span>
		</div>
	<?php endif; ?>

	<?php if ( $order->get_customer_note() ) : ?>
		<div class="note"><?php echo esc_html( $order->get_customer_note() ); ?></div>
	<?php endif; ?>

	<?php if ( ! empty( $store['footer_note_multiline'] ) ) : ?>
		<div class="foot"><?php echo esc_html( $store['footer_note_multiline'] ); ?></div>
	<?php endif; ?>
</div>
</body>
</html>
