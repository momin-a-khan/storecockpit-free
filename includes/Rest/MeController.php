<?php
/**
 * GET/POST /me (panel language and theme) and GET /notifications, POST /notifications/seen.
 *
 * @package StoreCockpit
 */

namespace StoreCockpit\Rest;

use StoreCockpit\Admin\Assets;
use StoreCockpit\Languages;
use StoreCockpit\Plugin;
use StoreCockpit\Notifications;
use StoreCockpit\Preferences;

defined( 'ABSPATH' ) || exit;

final class MeController extends Controller {

	public function register_routes(): void {
		register_rest_route(
			self::NAMESPACE,
			'/i18n',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( $this, 'i18n' ),
				'permission_callback' => array( $this, 'check_permission' ),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/languages',
			array(
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => array( $this, 'languages' ),
					'permission_callback' => array( $this, 'check_manage_languages' ),
				),
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'add_language' ),
					'permission_callback' => array( $this, 'check_manage_languages' ),
					'args'                => array(
						'locale' => array(
							'type'     => 'string',
							'required' => true,
							'pattern'  => '^[a-z]{2,3}(_[A-Za-z0-9]+)*$',
						),
					),
				),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/languages/(?P<locale>[a-z]{2,3}(?:_[A-Za-z0-9]+)*)',
			array(
				'methods'             => \WP_REST_Server::DELETABLE,
				'callback'            => array( $this, 'remove_language' ),
				'permission_callback' => array( $this, 'check_manage_languages' ),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/me',
			array(
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_me' ),
					'permission_callback' => array( $this, 'check_permission' ),
				),
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'update_me' ),
					'permission_callback' => array( $this, 'check_permission' ),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/notifications',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( $this, 'notifications' ),
				'permission_callback' => array( $this, 'check_permission' ),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/notifications/read',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'mark_read' ),
				'permission_callback' => array( $this, 'check_permission' ),
				'args'                => array(
					'id' => array(
						'type'     => 'string',
						'required' => true,
						'pattern'  => '^[a-z0-9_-]{1,40}:?[A-Za-z0-9:_-]{0,60}$',
					),
				),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/notifications/seen',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'mark_seen' ),
				'permission_callback' => array( $this, 'check_permission' ),
			)
		);
	}

	public function get_me(): \WP_REST_Response {
		return rest_ensure_response( self::payload() );
	}

	/**
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function update_me( \WP_REST_Request $request ) {
		$saved = Preferences::update( get_current_user_id(), (array) $request->get_json_params() );

		return is_wp_error( $saved ) ? $saved : rest_ensure_response( self::payload() );
	}

	/**
	 * The panel's text in the person's current panel language, so a language change needs no page reload.
	 * This is a request of its own: the language is fixed when a request starts.
	 */
	public function i18n(): \WP_REST_Response {
		$modules = Plugin::instance()->modules();

		return rest_ensure_response(
			array(
				'i18n'    => Assets::i18n( $modules ),
				'modules' => $modules->describe(),
				'me'      => self::payload(),
				'lang'    => str_replace( '_', '-', determine_locale() ),
				'rtl'     => is_rtl(),
			)
		);
	}

	/**
	 * Adding or removing panel languages changes the site for everyone, so it is for site admins only.
	 *
	 * @return true|\WP_Error
	 */
	public function check_manage_languages() {
		$allowed = $this->check_permission();
		if ( true !== $allowed ) {
			return $allowed;
		}

		return current_user_can( 'manage_options' )
			? true
			: $this->error( 'stcp_forbidden', __( 'Only site administrators can add or remove languages.', 'storecockpit' ), rest_authorization_required_code() );
	}

	/**
	 * The menu's languages and every language that can be added.
	 */
	public function languages(): \WP_REST_Response {
		$available = array();
		$offered   = Languages::offered();
		foreach ( Languages::catalog() as $code => $names ) {
			if ( ! isset( $offered[ $code ] ) ) {
				$available[] = array(
					'code'       => $code,
					'name'       => $names[0],
					'english'    => $names[1],
					'translated' => '' !== Languages::mo_file( $code ),
				);
			}
		}

		// Languages StoreCockpit is already translated into come first.
		usort(
			$available,
			static function ( $a, $b ) {
				$first = (int) $b['translated'] - (int) $a['translated'];

				return 0 !== $first ? $first : strcasecmp( $a['english'], $b['english'] );
			}
		);

		return rest_ensure_response(
			array(
				'languages' => Languages::describe(),
				'available' => $available,
				'me'        => self::payload(),
			)
		);
	}

	/**
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function add_language( \WP_REST_Request $request ) {
		$result = Languages::add( (string) $request['locale'] );
		if ( is_wp_error( $result ) ) {
			return $result;
		}

		$response              = $this->languages()->get_data();
		$response['installed'] = $result['installed'];

		return rest_ensure_response( $response );
	}

	public function remove_language( \WP_REST_Request $request ): \WP_REST_Response {
		Languages::remove( (string) $request['locale'] );

		return $this->languages();
	}

	public function notifications(): \WP_REST_Response {
		return rest_ensure_response( Notifications::feed( get_current_user_id() ) );
	}

	/**
	 * One notification was opened: it is read and leaves the list.
	 */
	public function mark_read( \WP_REST_Request $request ): \WP_REST_Response {
		Notifications::mark_read( get_current_user_id(), (string) $request['id'] );

		return rest_ensure_response( Notifications::feed( get_current_user_id() ) );
	}

	public function mark_seen(): \WP_REST_Response {
		Notifications::mark_seen( get_current_user_id() );

		return rest_ensure_response( Notifications::feed( get_current_user_id() ) );
	}

	/**
	 * Preferences plus the languages to choose from.
	 *
	 * @return array<string, mixed>
	 */
	public static function payload(): array {
		$locales = array();
		foreach ( Languages::describe() as $language ) {
			$locales[] = array(
				'code'       => $language['code'],
				'name'       => $language['name'],
				'translated' => $language['translated'],
			);
		}

		return array_merge(
			Preferences::get( get_current_user_id() ),
			array(
				'active'  => determine_locale(),
				'manage'  => current_user_can( 'manage_options' ),
				'locales' => $locales,
			)
		);
	}
}
