<?php
/**
 * Shipping: delivery charge by district (a WooCommerce shipping method) and handing orders to couriers.
 * Courier adapters implement StoreCockpit\Couriers\CourierInterface; Free includes a Manual courier, API couriers come from Pro.
 *
 * @package StoreCockpit
 */

namespace StoreCockpit\Modules\Shipping;

use StoreCockpit\Couriers\CourierRegistry;
use StoreCockpit\Module as BaseModule;

defined( 'ABSPATH' ) || exit;

final class Module extends BaseModule {

	public function id(): string {
		return 'shipping';
	}

	public function title(): string {
		return __( 'Delivery and couriers', 'storecockpit' );
	}

	public function description(): string {
		return __( 'Delivery charge by region, and sending orders to a courier.', 'storecockpit' );
	}

	public function icon(): string {
		return 'truck';
	}

	public function nav(): array {
		return array(
			array(
				'label'     => __( 'Delivery', 'storecockpit' ),
				'route'     => '/delivery',
				'icon'      => 'truck',
				'component' => 'shipping/delivery',
			),
		);
	}

	public function strings(): array {
		return array(
			'dlSetupTitle'        => __( 'Status', 'storecockpit' ),
			'dlNotConfigured'     => __( 'Not set up yet. Customers will not see this delivery charge until you save it below.', 'storecockpit' ),
			/* translators: %s: shipping zone name(s) */
			'dlZoneOn'            => __( 'Switched on in the shipping zone: %s', 'storecockpit' ),
			'dlZoneOff'           => __( 'It is not switched on in any WooCommerce shipping zone yet, so customers cannot choose it.', 'storecockpit' ),
			/* translators: %s: country name */
			'dlZoneButton'        => __( 'Switch it on for %s', 'storecockpit' ),
			/* translators: %s: country name */
			'dlZoneConfirmTitle'  => __( 'Switch on for %s?', 'storecockpit' ),
			/* translators: %s: country name */
			'dlZoneConfirmText'   => __( 'This adds the delivery charge to the shipping zone that covers %s (a zone with no regions covers everywhere), and creates a zone for it only if there is none. Your other shipping methods are not changed, so they may still appear at checkout until you switch them off in WooCommerce.', 'storecockpit' ),
			'dlZoneConfirm'       => __( 'Switch on', 'storecockpit' ),
			/* translators: %s: shipping zone name */
			'dlZoneDone'          => __( 'Switched on in zone: %s', 'storecockpit' ),
			/* translators: %s: names of other shipping methods */
			'dlZoneOthers'        => __( 'These other methods are also on in that zone: %s. Customers may see them too.', 'storecockpit' ),
			'dlWcLink'            => __( 'Open WooCommerce shipping settings', 'storecockpit' ),
			'dlChargesTitle'      => __( 'Charges', 'storecockpit' ),
			'dlLabel'             => __( 'Name shown at checkout', 'storecockpit' ),
			'dlDefault'           => __( 'Charge for all other regions', 'storecockpit' ),
			/* translators: %s: amount with currency symbol */
			'dlFreeFrom'          => __( 'Free from %s', 'storecockpit' ),
			'dlFreeOver'          => __( 'Free delivery when the order is at least (0 = never)', 'storecockpit' ),
			'dlAreasTitle'        => __( 'Areas with their own charge', 'storecockpit' ),
			'dlAreasHelp'         => __( 'Example: an area for the capital city with its own, lower charge.', 'storecockpit' ),
			'dlAreaName'          => __( 'Area name', 'storecockpit' ),
			'dlAreaCharge'        => __( 'Charge', 'storecockpit' ),
			'dlAreaDistricts'     => __( 'Regions', 'storecockpit' ),
			'dlChoose'            => __( 'Choose regions', 'storecockpit' ),
			'dlNoDistricts'       => __( 'None chosen', 'storecockpit' ),
			/* translators: %s: number of regions */
			'dlCount'             => __( '%s regions', 'storecockpit' ),
			'dlSearch'            => __( 'Search regions', 'storecockpit' ),
			/* translators: %s: name of the area that already has this region */
			'dlTakenBy'           => __( 'In: %s', 'storecockpit' ),
			'dlDone'              => __( 'Done', 'storecockpit' ),
			'dlAddArea'           => __( '+ Add an area', 'storecockpit' ),
			'dlRemoveArea'        => __( 'Remove area', 'storecockpit' ),
			'dlSave'              => __( 'Save', 'storecockpit' ),
			'dlNewArea'           => __( 'New area', 'storecockpit' ),
			/* translators: %s: country name */
			'dlOnlyCountry'       => __( 'This charge is only offered for addresses in %s.', 'storecockpit' ),
			'dlCountry'           => __( 'Country', 'storecockpit' ),
			'dlCountryHelp'       => __( 'Customers in this country are offered this delivery charge.', 'storecockpit' ),
			'dlNoRegions'         => __( 'This country has no states or provinces to choose from, so the charge above applies to the whole country.', 'storecockpit' ),
			'dlRegionsCleared'    => __( 'The regions of your areas were cleared because they belong to the other country. Choose them again.', 'storecockpit' ),
			'dlZonesTitle'        => __( 'Shipping zones', 'storecockpit' ),
			'dlZonesHelp'         => __( 'WooCommerce shows customers the shipping methods of the first zone that matches their address. A zone is a set of countries or regions.', 'storecockpit' ),
			'dlZoneAdd'           => __( '+ Add a shipping zone', 'storecockpit' ),
			'dlZoneName'          => __( 'Zone name', 'storecockpit' ),
			'dlZoneRegions'       => __( 'Zone regions', 'storecockpit' ),
			'dlZoneSearch'        => __( 'Search for a continent, country or region', 'storecockpit' ),
			'dlZoneContinent'     => __( 'Continent', 'storecockpit' ),
			'dlZoneAllCountries'  => __( 'Every country', 'storecockpit' ),
			/* translators: %s: name of the place */
			'dlZoneRemove'        => __( 'Remove %s', 'storecockpit' ),
			'dlZoneLimit'         => __( 'Limit to specific ZIP/postcodes', 'storecockpit' ),
			'dlZonePostcodes'     => __( 'ZIP/postcodes', 'storecockpit' ),
			'dlZonePostcodesHelp' => __( 'One per line. Wildcards (CB23*) and numeric ranges (90210...99000) work.', 'storecockpit' ),
			'dlZoneDelivery'      => __( 'Offer the delivery charge in this zone', 'storecockpit' ),
			'dlZoneSave'          => __( 'Add zone', 'storecockpit' ),
			'dlZoneUp'            => __( 'Move zone up', 'storecockpit' ),
			'dlZoneDown'          => __( 'Move zone down', 'storecockpit' ),
			'dlZoneOrderHelp'     => __( 'Use the arrows to change which zone is checked first.', 'storecockpit' ),
			'dlZoneOrdered'       => __( 'Zone order saved', 'storecockpit' ),
			'dlZoneEdit'          => __( 'Edit shipping zone', 'storecockpit' ),
			'dlZoneUpdate'        => __( 'Save zone', 'storecockpit' ),
			'dlZoneUpdated'       => __( 'Shipping zone saved', 'storecockpit' ),
			'dlZoneDelete'        => __( 'Delete zone', 'storecockpit' ),
			'dlZoneDeleteTitle'   => __( 'Delete this shipping zone?', 'storecockpit' ),
			'dlZoneDeleteText'    => __( 'Its shipping methods go with it, and customers whose address matched it are offered the next zone that matches.', 'storecockpit' ),
			'dlZoneDeleted'       => __( 'Shipping zone deleted', 'storecockpit' ),
			'dlZoneElseNote'      => __( 'This zone covers every place no other zone covers. Only its delivery charge can be switched here.', 'storecockpit' ),
			'dlZoneAdded'         => __( 'Shipping zone added', 'storecockpit' ),
			'dlZoneNoMethods'     => __( 'No shipping methods yet', 'storecockpit' ),
			/* translators: %s: country name */
			'dlZoneNotCovered'    => __( 'The delivery charge is only offered for %s, so it will not appear in this zone.', 'storecockpit' ),
			'dlCouriersTitle'     => __( 'Couriers', 'storecockpit' ),
			'dlCouriersHelp'      => __( 'Open an order to send it to a courier, or to save a tracking number by hand.', 'storecockpit' ),
			/* translators: %s: country name, e.g. "Germany" */
			'dlBdHidden'          => __( 'Steadfast, Pathao and RedX deliver in Bangladesh only, so they are hidden because your store is set to %s.', 'storecockpit' ),
			'dlBdShow'            => __( 'Show them anyway', 'storecockpit' ),
			'dlPaTitle'           => __( 'Pathao Courier', 'storecockpit' ),
			'dlPaHelp'            => __( 'Connect your Pathao merchant account to book parcels from the order screen. Use the client ID and client secret from the developer section of your Pathao merchant panel, and the e-mail and password you log in with. The password is used once and is not saved.', 'storecockpit' ),
			'dlPaClientId'        => __( 'Client ID', 'storecockpit' ),
			'dlPaClientSecret'    => __( 'Client secret', 'storecockpit' ),
			'dlPaEmail'           => __( 'Pathao e-mail', 'storecockpit' ),
			'dlPaPassword'        => __( 'Pathao password', 'storecockpit' ),
			'dlPaSandbox'         => __( 'Test mode (Pathao sandbox)', 'storecockpit' ),
			'dlPaTestMode'        => __( 'Test mode', 'storecockpit' ),
			'dlPaStore'           => __( 'Pathao store (pickup address)', 'storecockpit' ),
			'dlPaStoreChoose'     => __( 'Choose a store', 'storecockpit' ),
			'dlPaStoreNone'       => __( 'Your Pathao account has no store yet. Add one in the Pathao merchant panel, then reload this page.', 'storecockpit' ),
			'dlPaStoreSaved'      => __( 'Store saved', 'storecockpit' ),
			'dlPaDone'            => __( 'Pathao is connected', 'storecockpit' ),
			'dlPaGone'            => __( 'Pathao disconnected', 'storecockpit' ),
			'dlPaDisconnectTitle' => __( 'Disconnect Pathao?', 'storecockpit' ),
			'dlRxTitle'           => __( 'RedX', 'storecockpit' ),
			'dlRxHelp'            => __( 'Connect RedX to book parcels from the order screen. Paste the API access token from your RedX merchant panel.', 'storecockpit' ),
			'dlRxToken'           => __( 'API access token', 'storecockpit' ),
			'dlRxDone'            => __( 'RedX is connected', 'storecockpit' ),
			'dlRxDoneUntested'    => __( 'RedX token saved. It could not be tested here; the first parcel will show whether it works.', 'storecockpit' ),
			'dlRxGone'            => __( 'RedX disconnected', 'storecockpit' ),
			'dlRxDisconnectTitle' => __( 'Disconnect RedX?', 'storecockpit' ),
			'dlSfTitle'           => __( 'Steadfast Courier', 'storecockpit' ),
			'dlSfHelp'            => __( 'Connect your Steadfast merchant account to book parcels from the order screen. You find the API key and the secret key in your Steadfast account, under API settings.', 'storecockpit' ),
			'dlSfApiKey'          => __( 'API key', 'storecockpit' ),
			'dlSfSecretKey'       => __( 'Secret key', 'storecockpit' ),
			'dlSfSecretNote'      => __( 'The keys stay on your site and are never shown again.', 'storecockpit' ),
			'dlSfConnect'         => __( 'Save and test', 'storecockpit' ),
			'dlSfConnected'       => __( 'Connected', 'storecockpit' ),
			'dlSfNotConnected'    => __( 'Not connected', 'storecockpit' ),
			/* translators: %s: last four characters of the API key */
			'dlSfKeyEnds'         => __( 'API key ending in %s', 'storecockpit' ),
			'dlSfBalance'         => __( 'Check balance', 'storecockpit' ),
			/* translators: %s: the account balance with its currency */
			'dlSfBalanceIs'       => __( 'Balance: %s', 'storecockpit' ),
			'dlSfRange'           => __( 'Period', 'storecockpit' ),
			'dlSfRange7'          => __( 'Last 7 days', 'storecockpit' ),
			'dlSfRange30'         => __( 'Last 30 days', 'storecockpit' ),
			'dlSfRangeMonth'      => __( 'This month', 'storecockpit' ),
			'dlSfDone'            => __( 'Steadfast is connected', 'storecockpit' ),
			'dlSfGone'            => __( 'Steadfast disconnected', 'storecockpit' ),
			'dlSfDisconnect'      => __( 'Disconnect', 'storecockpit' ),
			'dlSfDisconnectTitle' => __( 'Disconnect Steadfast?', 'storecockpit' ),
			'dlSfDisconnectText'  => __( 'The keys are removed from your site. Parcels already sent are not affected.', 'storecockpit' ),
			'dlSfHookTitle'       => __( 'Automatic status updates (optional)', 'storecockpit' ),
			'dlSfHookHelp'        => __( 'In your Steadfast account, set this web address and token as the webhook, and Steadfast tells your store when a parcel is delivered or cancelled.', 'storecockpit' ),
			'dlSfHookUrl'         => __( 'Web address', 'storecockpit' ),
			'dlSfHookToken'       => __( 'Token', 'storecockpit' ),
			'dlSfCopy'            => __( 'Copy', 'storecockpit' ),
			'dlSfCopied'          => __( 'Copied', 'storecockpit' ),
			'dlSfCopyFail'        => __( 'Could not copy. Select the text and copy it by hand.', 'storecockpit' ),
			'dlSfShow'            => __( 'Show', 'storecockpit' ),
			'dlSfHide'            => __( 'Hide', 'storecockpit' ),
		);
	}

	public function boot(): void {
		add_filter( 'woocommerce_shipping_methods', array( $this, 'register_method' ) );
		add_filter( 'stcp_couriers', array( $this, 'register_manual_courier' ), 5 );
		add_filter( 'stcp_couriers', array( $this, 'register_steadfast' ), 6 );
		add_filter( 'stcp_couriers', array( $this, 'register_pathao' ), 7 );
		add_filter( 'stcp_couriers', array( $this, 'register_redx' ), 8 );
		add_filter( 'stcp_settings_defaults_' . Steadfast::SCOPE, array( Steadfast::class, 'defaults' ) );
		add_filter( 'stcp_settings_defaults_' . Pathao::SCOPE, array( Pathao::class, 'defaults' ) );
		add_filter( 'stcp_settings_defaults_' . Redx::SCOPE, array( Redx::class, 'defaults' ) );
		add_filter( 'stcp_order_detail', array( $this, 'add_courier_section' ), 20, 2 );
		add_filter( 'stcp_order_summary', array( $this, 'add_delivery_summary' ), 20, 2 );

		add_action(
			'rest_api_init',
			static function () {
				( new Rest() )->register_routes();
			}
		);
	}

	/**
	 * @param array<string, string> $methods Shipping method classes by id.
	 * @return array<string, string>
	 */
	public function register_method( $methods ): array {
		$methods[ DistrictMethod::ID ] = DistrictMethod::class;

		return (array) $methods;
	}

	/**
	 * @param array<int, mixed> $couriers Couriers so far.
	 * @return array<int, mixed>
	 */
	public function register_manual_courier( $couriers ): array {
		$couriers[] = new ManualCourier();

		return (array) $couriers;
	}

	/**
	 * @param array<int, mixed> $couriers Couriers so far.
	 * @return array<int, mixed>
	 */
	public function register_steadfast( $couriers ): array {
		$couriers = (array) $couriers;
		if ( Steadfast::available() ) {
			$couriers[] = new SteadfastCourier();
		}

		return $couriers;
	}

	/**
	 * @param array<int, mixed> $couriers Couriers so far.
	 * @return array<int, mixed>
	 */
	public function register_pathao( $couriers ): array {
		$couriers = (array) $couriers;
		if ( Pathao::available() ) {
			$couriers[] = new PathaoCourier();
		}

		return $couriers;
	}

	/**
	 * @param array<int, mixed> $couriers Couriers so far.
	 * @return array<int, mixed>
	 */
	public function register_redx( $couriers ): array {
		$couriers = (array) $couriers;
		if ( Redx::available() ) {
			$couriers[] = new RedxCourier();
		}

		return $couriers;
	}

	/**
	 * What the list's Delivery column shows: the courier and tracking code of a booking, or whether one can be made.
	 *
	 * @param array<string, mixed> $summary Order row.
	 * @param \WC_Order            $order   Order.
	 * @return array<string, mixed>
	 */
	public function add_delivery_summary( $summary, $order ): array {
		static $templates = null;

		$summary = (array) $summary;
		$booking = Booking::get( $order );

		// What each ready courier asks for when a parcel is booked: the same form or question as on the order screen.
		if ( null === $templates ) {
			$templates = array();
			foreach ( CourierRegistry::all() as $courier ) {
				if ( ! $courier->is_ready() ) {
					continue;
				}

				$label    = 'manual' === $courier->id() ? __( 'Add courier tracking', 'storecockpit' ) : sprintf( /* translators: %s: courier name */ __( 'Send to %s', 'storecockpit' ), $courier->label() );
				$template = array(
					'label' => $label,
					'body'  => array( 'courier' => $courier->id() ),
				);

				if ( $courier->fields() ) {
					$template['fields'] = $courier->fields();
					$template['title']  = $label;
				} else {
					$template['confirm'] = array(
						'title' => sprintf( /* translators: %s: courier name */ __( 'Send to %s?', 'storecockpit' ), $courier->label() ),
						'text'  => __( 'The parcel is booked with the courier now. This may cost money.', 'storecockpit' ),
						'label' => __( 'Send', 'storecockpit' ),
					);
				}
				$templates[] = $template;
			}
		}

		if ( $booking ) {
			$summary['delivery'] = array(
				'assigned' => true,
				'courier'  => (string) $booking['courier_label'],
				'tracking' => (string) $booking['tracking_code'],
				'status'   => (string) $booking['status_label'],
				'cancel'   => '/orders/' . $order->get_id() . '/courier/cancel',
			);

			return $summary;
		}

		$options = array();
		foreach ( $templates as $template ) {
			$options[] = array_merge( $template, array( 'path' => '/orders/' . $order->get_id() . '/courier/book' ) );
		}

		$summary['delivery'] = array(
			'assigned' => false,
			'options'  => $options,
		);

		return $summary;
	}

	/**
	 * Courier info and buttons on the order screen: the booking and its actions, or "send to…" for each ready courier.
	 *
	 * @param array<string, mixed> $detail Order detail.
	 * @param \WC_Order            $order  Order.
	 * @return array<string, mixed>
	 */
	public function add_courier_section( $detail, $order ): array {
		$detail   = (array) $detail;
		$actions  = isset( $detail['actions'] ) ? (array) $detail['actions'] : array();
		$sections = isset( $detail['sections'] ) ? (array) $detail['sections'] : array();
		$base     = '/orders/' . $order->get_id() . '/courier/';
		$booking  = Booking::get( $order );

		if ( $booking ) {
			$courier = CourierRegistry::get( (string) $booking['courier'] );
			$rows    = array(
				array(
					'label' => __( 'Courier', 'storecockpit' ),
					'value' => (string) $booking['courier_label'],
				),
				array(
					'label' => __( 'Tracking', 'storecockpit' ),
					'value' => (string) $booking['tracking_code'],
					'href'  => (string) $booking['tracking_url'],
				),
			);
			if ( '' !== (string) $booking['status_label'] ) {
				$rows[] = array(
					'label' => __( 'Status', 'storecockpit' ),
					'value' => (string) $booking['status_label'],
				);
			}
			$sections[] = array(
				'title' => __( 'Courier', 'storecockpit' ),
				'rows'  => $rows,
			);

			if ( $courier && $courier->supports_tracking() ) {
				$actions[] = array(
					'id'    => 'courier_track',
					'label' => __( 'Check courier status', 'storecockpit' ),
					'tone'  => 'neutral',
					'path'  => $base . 'track',
					'body'  => new \stdClass(),
				);
			}

			$can_cancel = $courier && $courier->supports_cancel();
			$cancel     = array(
				'id'    => 'courier_cancel',
				'label' => $can_cancel ? __( 'Cancel at courier', 'storecockpit' ) : __( 'Remove courier details', 'storecockpit' ),
				'tone'  => 'danger',
				'path'  => $base . 'cancel',
				'body'  => new \stdClass(),
			);
			if ( $can_cancel ) {
				$cancel['confirm'] = array(
					'title' => __( 'Cancel this parcel?', 'storecockpit' ),
					'text'  => __( 'The courier will be told to stop this delivery.', 'storecockpit' ),
					'label' => __( 'Cancel parcel', 'storecockpit' ),
				);
			}
			$actions[] = $cancel;
		} else {
			foreach ( CourierRegistry::all() as $courier ) {
				if ( ! $courier->is_ready() ) {
					continue;
				}

				$action = array(
					'id'    => 'courier_book_' . $courier->id(),
					'label' => 'manual' === $courier->id() ? __( 'Add courier tracking', 'storecockpit' ) : sprintf( /* translators: %s: courier name */ __( 'Send to %s', 'storecockpit' ), $courier->label() ),
					'tone'  => 'manual' === $courier->id() ? 'neutral' : 'primary',
					'path'  => $base . 'book',
					'body'  => array( 'courier' => $courier->id() ),
				);

				if ( $courier->fields() ) {
					$action['fields'] = $courier->fields();
					$action['title']  = $action['label'];
				} else {
					$action['confirm'] = array(
						'title' => sprintf( /* translators: %s: courier name */ __( 'Send to %s?', 'storecockpit' ), $courier->label() ),
						'text'  => __( 'The parcel is booked with the courier now. This may cost money.', 'storecockpit' ),
						'label' => __( 'Send', 'storecockpit' ),
					);
				}
				$actions[] = $action;
			}
		}

		$detail['actions']  = $actions;
		$detail['sections'] = $sections;

		return $detail;
	}
}
