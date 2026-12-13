<?php
/**
 * Putting orders back from the trash, and deleting them for good, many at once. Shared by the Orders screen and the
 * Bulk Edit screen. Each order is handled on its own and only orders that are already in the trash are touched, so a
 * wrong selection can never delete a live order. What cannot be done is skipped, with a reason.
 *
 * @package StoreCockpit
 */

namespace StoreCockpit\Support;

defined( 'ABSPATH' ) || exit;

final class OrderTrash {

	const MAX_IDS = 100;

	/**
	 * @param int[] $ids   Order ids.
	 * @param bool  $purge True to delete for good, false to restore.
	 * @return array{updated: int, skipped: array<int, array<string, mixed>>}
	 */
	public static function process( array $ids, bool $purge ): array {
		$done    = 0;
		$skipped = array();

		foreach ( $ids as $id ) {
			$id    = (int) $id;
			$order = wc_get_order( $id );

			if ( ! $order instanceof \WC_Order ) {
				$skipped[] = self::skip( $id, '', __( 'Order not found.', 'storecockpit' ) );
			} elseif ( ! Capabilities::can_delete_order( $id ) ) {
				$skipped[] = self::skip( $id, '#' . $order->get_order_number(), __( 'You are not allowed to delete this.', 'storecockpit' ) );
			} elseif ( 'trash' !== $order->get_status() ) {
				$skipped[] = self::skip( $id, '#' . $order->get_order_number(), __( 'This order is not in the trash.', 'storecockpit' ) );
			} elseif ( $purge ) {
				$order->delete( true );
				++$done;
			} elseif ( $order->get_data_store()->untrash_order( $order ) ) {
				++$done;
			} else {
				$skipped[] = self::skip( $id, '#' . $order->get_order_number(), __( 'The order could not be restored.', 'storecockpit' ) );
			}
		}

		return array(
			'updated' => $done,
			'skipped' => $skipped,
		);
	}

	/**
	 * @return array<string, mixed>
	 */
	private static function skip( int $id, string $name, string $reason ): array {
		return array(
			'id'     => $id,
			'name'   => $name,
			'reason' => $reason,
		);
	}
}
