<?php
/**
 * A4 invoice. Override by copying to {theme}/storecockpit/invoice.php.
 *
 * @var \WC_Order           $order Order.
 * @var array<string,mixed> $store Receipt settings.
 *
 * @package StoreCockpit
 */

defined( 'ABSPATH' ) || exit;

$stcp_accent = sanitize_hex_color( (string) apply_filters( 'stcp_receipt_accent', '#1f4fe0' ) );
$stcp_design = sanitize_key( (string) apply_filters( 'stcp_receipt_design', 'classic' ) );
$stcp_is_cod = 'cod' === $order->get_payment_method();
$stcp_inv    = \StoreCockpit\Support\Presenter::invoice( $order );
$stcp_line   = static function ( string $text ): string {
	return (string) preg_replace( '/\n+/', ', ', $text );
};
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
	<?php \StoreCockpit\Modules\Receipts\Receipt::print_assets( 'stcp-receipt' ); ?>
</head>
<body>
<div class="toolbar">
	<button type="button" data-stcp-print><?php esc_html_e( 'Print', 'storecockpit' ); ?></button>
	<button type="button" class="alt" data-stcp-back><?php esc_html_e( 'Back', 'storecockpit' ); ?></button>
</div>
<div class="sheet inv inv--<?php echo esc_attr( $stcp_design ); ?>"<?php echo $stcp_accent ? ' style="--stcp-accent:' . esc_attr( $stcp_accent ) . '"' : ''; ?>>
	<div class="inv-head">
		<div class="inv-brand">
			<?php if ( ! empty( $stcp_inv['store']['logo'] ) ) : ?>
				<img src="<?php echo esc_url( $stcp_inv['store']['logo'] ); ?>" alt="">
			<?php endif; ?>
			<div>
				<h1><?php echo esc_html( $stcp_inv['store']['name'] ); ?></h1>
				<p><?php echo esc_html( trim( implode( "\n", array_filter( array( $stcp_inv['store']['address'], $stcp_inv['store']['phone'], $stcp_inv['store']['email'] ) ) ) ) ); ?></p>
			</div>
		</div>
		<div class="inv-title">
			<h2><?php esc_html_e( 'Invoice', 'storecockpit' ); ?></h2>
			<strong>#<?php echo esc_html( $stcp_inv['number'] ); ?></strong>
			<p><?php echo esc_html( $stcp_inv['date'] ); ?></p>
			<p class="inv-pills">
				<span class="inv-pill"><?php echo esc_html( $stcp_inv['status_label'] ); ?></span>
				<span class="inv-pill <?php echo $stcp_inv['paid'] ? 'is-ok' : 'is-due'; ?>"><?php echo esc_html( $stcp_inv['paid'] ? __( 'Paid', 'storecockpit' ) : __( 'Unpaid', 'storecockpit' ) ); ?></span>
			</p>
		</div>
	</div>

	<div class="inv-parties">
		<div>
			<h3><?php esc_html_e( 'Billed to', 'storecockpit' ); ?></h3>
			<p><strong><?php echo esc_html( $stcp_inv['customer'] ); ?></strong></p>
			<p><?php echo esc_html( trim( implode( "\n", array_filter( array( $stcp_inv['phone'], $stcp_inv['email'], $stcp_line( $stcp_inv['address'] ) ) ) ) ) ); ?></p>
		</div>
		<div>
			<h3><?php esc_html_e( 'Ship to', 'storecockpit' ); ?></h3>
			<p><?php echo esc_html( '' !== $stcp_inv['ship_address'] ? $stcp_line( $stcp_inv['ship_address'] ) : '--' ); ?></p>
		</div>
		<div>
			<h3><?php esc_html_e( 'Payment mode', 'storecockpit' ); ?></h3>
			<p><?php echo esc_html( '' !== $stcp_inv['payment']['method'] ? $stcp_inv['payment']['method'] : '--' ); ?></p>
			<?php if ( '' !== $stcp_inv['payment']['date'] ) : ?>
				<p><?php echo esc_html( __( 'Date', 'storecockpit' ) . ': ' . $stcp_inv['payment']['date'] ); ?></p>
			<?php endif; ?>
			<?php if ( '' !== $stcp_inv['payment']['reference'] ) : ?>
				<p><?php echo esc_html( __( 'Reference no', 'storecockpit' ) . ': ' . $stcp_inv['payment']['reference'] ); ?></p>
			<?php endif; ?>
		</div>
	</div>

	<table class="inv-items">
		<thead>
			<tr>
				<th>#</th>
				<th><?php esc_html_e( 'Product', 'storecockpit' ); ?></th>
				<th class="num"><?php esc_html_e( 'Quantity', 'storecockpit' ); ?></th>
				<th class="num"><?php esc_html_e( 'Unit price', 'storecockpit' ); ?></th>
				<th class="num"><?php esc_html_e( 'Discount', 'storecockpit' ); ?></th>
				<th class="num"><?php esc_html_e( 'Tax', 'storecockpit' ); ?></th>
				<th class="num"><?php esc_html_e( 'Subtotal', 'storecockpit' ); ?></th>
			</tr>
		</thead>
		<tbody>
		<?php foreach ( $stcp_inv['lines'] as $stcp_i => $stcp_line_item ) : ?>
			<tr>
				<td><?php echo esc_html( (string) ( $stcp_i + 1 ) ); ?></td>
				<td>
					<?php echo esc_html( $stcp_line_item['name'] ); ?>
					<?php if ( '' !== $stcp_line_item['sku'] ) : ?>
						<br><small><?php echo esc_html( $stcp_line_item['sku'] ); ?></small>
					<?php endif; ?>
				</td>
				<td class="num"><?php echo esc_html( (string) $stcp_line_item['qty'] ); ?></td>
				<td class="num"><?php echo esc_html( $stcp_line_item['unit'] ); ?></td>
				<td class="num"><?php echo esc_html( $stcp_line_item['discount'] ); ?></td>
				<td class="num"><?php echo esc_html( $stcp_line_item['tax'] ); ?></td>
				<td class="num"><strong><?php echo esc_html( $stcp_line_item['total'] ); ?></strong></td>
			</tr>
		<?php endforeach; ?>
		</tbody>
	</table>

	<div class="inv-sum">
		<div>
			<?php if ( '' !== $stcp_inv['customer_note'] ) : ?>
				<div class="note"><?php echo esc_html( $stcp_inv['customer_note'] ); ?></div>
			<?php endif; ?>
		</div>
		<table class="inv-totals">
			<tr><td><?php esc_html_e( 'Subtotal', 'storecockpit' ); ?></td><td class="num"><?php echo esc_html( $stcp_inv['subtotal'] ); ?></td></tr>
			<tr><td><?php esc_html_e( 'Discount', 'storecockpit' ); ?></td><td class="num"><?php echo esc_html( $stcp_inv['discount'] ); ?></td></tr>
			<tr><td><?php esc_html_e( 'Tax', 'storecockpit' ); ?></td><td class="num"><?php echo esc_html( $stcp_inv['tax'] ); ?></td></tr>
			<tr><td><?php esc_html_e( 'Shipping', 'storecockpit' ); ?></td><td class="num"><?php echo esc_html( $stcp_inv['shipping_total'] ); ?></td></tr>
			<?php if ( '' !== $stcp_inv['refunded'] ) : ?>
				<tr><td><?php esc_html_e( 'Refunded', 'storecockpit' ); ?></td><td class="num"><?php echo esc_html( $stcp_inv['refunded'] ); ?></td></tr>
			<?php endif; ?>
			<tr class="inv-grand"><td><?php esc_html_e( 'Total', 'storecockpit' ); ?></td><td class="num"><?php echo esc_html( $stcp_inv['total'] ); ?></td></tr>
			<tr><td><?php esc_html_e( 'Total paid', 'storecockpit' ); ?></td><td class="num"><?php echo esc_html( $stcp_inv['paid_total'] ); ?></td></tr>
			<tr><td><?php esc_html_e( 'Total remaining', 'storecockpit' ); ?></td><td class="num"><strong><?php echo esc_html( $stcp_inv['due'] ); ?></strong></td></tr>
		</table>
	</div>

	<?php if ( $stcp_is_cod ) : ?>
		<div class="cod">
			<span><?php esc_html_e( 'Cash to collect', 'storecockpit' ); ?></span>
			<span><?php echo wp_kses_post( wc_price( $order->get_total(), array( 'currency' => $order->get_currency() ) ) ); ?></span>
		</div>
	<?php endif; ?>

	<?php if ( '' !== $stcp_inv['store']['footer'] ) : ?>
		<div class="foot"><?php echo esc_html( $stcp_inv['store']['footer'] ); ?></div>
	<?php endif; ?>
</div>
</body>
</html>
