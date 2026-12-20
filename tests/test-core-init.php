<?php
/**
 * Core の多重起動を検査する。
 *
 * @package vk-ai-connector-core
 */

/**
 * 起動入口のテスト。
 */
class CoreInitTest extends WP_UnitTestCase {
	/**
	 * 二度起動してもフック・REST ルート・管理画面登録を増やさない。
	 *
	 * @return void
	 */
	public function test_init() {
		$hooks = array(
			'plugins_loaded'                 => array( \VektorInc\AiConnectorCore\Mcp\McpAdapter::class, 'vk_ai_connector_core_load_mcp_adapter' ),
			'rest_api_init'                  => array( \VektorInc\AiConnectorCore\Media\UploadEndpoint::class, 'vk_ai_connector_core_register_upload_route' ),
			'admin_menu'                     => array( \VektorInc\AiConnectorCore\OAuth\OauthConnectionsPage::class, 'vk_ai_connector_core_register_connections_page' ),
			'wp_admin_page_not_found'        => array( \VektorInc\AiConnectorCore\OAuth\OauthConnectionsPage::class, 'vk_ai_connector_core_redirect_legacy_page' ),
			'admin_page_access_denied'       => array( \VektorInc\AiConnectorCore\OAuth\OauthConnectionsPage::class, 'vk_ai_connector_core_redirect_legacy_page' ),
			'show_user_profile'              => array( \VektorInc\AiConnectorCore\OAuth\OauthConnectionsPage::class, 'vk_ai_connector_core_render_profile_connections' ),
			'edit_user_profile'              => array( \VektorInc\AiConnectorCore\OAuth\OauthConnectionsPage::class, 'vk_ai_connector_core_render_profile_connections' ),
			'admin_notices'                  => array( \VektorInc\AiConnectorCore\OAuth\ConnectNotice::class, 'render' ),
			'admin_post_vk_ai_connector_core_dismiss_connect_notice' => array( \VektorInc\AiConnectorCore\OAuth\ConnectNotice::class, 'handle_dismiss' ),
			'wp_delete_application_password' => array( \VektorInc\AiConnectorCore\OAuth\ConnectNotice::class, 'mark_dismissed_on_disconnect' ),
			'personal_options_update'        => array( \VektorInc\AiConnectorCore\Permissions\PermissionsProfile::class, 'save' ),
		);

		// 起動前後のフック数を比較する.
		$before = array();
		foreach ( $hooks as $hook => $callback ) {
			$before[ $hook ] = has_action( $hook, $callback );
			$this->assertNotFalse( $before[ $hook ], $hook . ' が登録されている' );
			if ( in_array( $hook, array( 'show_user_profile', 'edit_user_profile' ), true ) ) {
				$this->assertSame( 1, $before[ $hook ] );
			}
		}
		\VektorInc\AiConnectorCore\Core::init();
		\VektorInc\AiConnectorCore\Core::init();
		foreach ( $hooks as $hook => $callback ) {
			$this->assertSame( $before[ $hook ], has_action( $hook, $callback ), $hook . ' の優先度が変わらない' );
			$this->assertSame(
				1,
				count(
					array_filter(
						$GLOBALS['wp_filter'][ $hook ]->callbacks[ $before[ $hook ] ],
						static function ( $entry ) use ( $callback ) {
							return $entry['function'] === $callback;
						}
					)
				),
				$hook . ' の登録は一回'
			);
		}

		// REST サーバー上にも各ルートが一つずつ存在する.
		$routes = rest_get_server()->get_routes();
		$this->assertArrayHasKey( '/vk-ai-connector-core/v1/diagnostics/evaluate', $routes );
		$this->assertArrayHasKey( '/vk-ai-connector-core/v1/media-upload/(?P<token>[0-9a-f]{48})', $routes );
		$this->assertCount( 1, $routes['/vk-ai-connector-core/v1/diagnostics/evaluate'] );
		$this->assertCount( 1, $routes['/vk-ai-connector-core/v1/media-upload/(?P<token>[0-9a-f]{48})'] );
	}

	/**
	 * Abilities API が無いとき、フックを一つも登録せず $initialized も立てない。
	 *
	 * @return void
	 */
	public function test_init_skips_when_abilities_api_unavailable() {
		$core_class = new ReflectionClass( \VektorInc\AiConnectorCore\Core::class );
		$required   = $core_class->getProperty( 'required_functions' );
		$flag       = $core_class->getProperty( 'initialized' );
		if ( PHP_VERSION_ID < 80100 ) {
			$required->setAccessible( true );
			$flag->setAccessible( true );
		}
		$callback        = array( \VektorInc\AiConnectorCore\Mcp\McpAdapter::class, 'vk_ai_connector_core_load_mcp_adapter' );
		$original_needed = $required->getValue();
		$original_flag   = $flag->getValue();

		try {
			// 存在しない関数を必須にして、未起動かつフック未登録の状態で init() を呼ぶ.
			$required->setValue( null, array( 'vk_ai_connector_core_no_such_function' ) );
			$flag->setValue( null, false );
			remove_action( 'plugins_loaded', $callback );

			\VektorInc\AiConnectorCore\Core::init();

			$this->assertFalse( has_action( 'plugins_loaded', $callback ), 'フックが登録されない' );
			$this->assertFalse( $flag->getValue(), '$initialized が false のまま' );
		} finally {
			// 他のテストに影響しないよう、状態とフックを元に戻す.
			$required->setValue( null, $original_needed );
			$flag->setValue( null, $original_flag );
			if ( false === has_action( 'plugins_loaded', $callback ) ) {
				add_action( 'plugins_loaded', $callback );
			}
		}
	}
}
