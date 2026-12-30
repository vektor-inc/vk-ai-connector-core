<?php
/**
 * ファイル inc/oauth/oauth-connections.php と oauth-connections-page.php のテスト.
 *
 * @package vk-ai-connector-core
 */

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped,WordPress.Security.NonceVerification.Missing -- テストでは、例外の文を画面に出さず、検知のためだけに使う。nonce の無い送信を再現するため。

/**
 * つないである AI の一覧・切断と、設定画面とプロフィール欄のテスト.
 */
class OauthConnectionsTest extends WP_UnitTestCase {

	/**
	 * 接続ごとの保存・権限・境界と削除時の掃除を検証する。
	 *
	 * @return void
	 */
	public function test_save_note() {
		$user  = self::factory()->user->create( array( 'role' => 'subscriber' ) );
		$other = self::factory()->user->create();
		wp_set_current_user( $user );
		$first  = $this->create_password( $user, 'Claude' );
		$second = $this->create_password( $user, 'Claude 2' );
		// ライブラリが作る同名接続を再現する.
		$items            = WP_Application_Passwords::get_user_application_passwords( $user );
		$items[1]['name'] = 'Claude';
		update_user_meta( $user, WP_Application_Passwords::USERMETA_KEY_APPLICATION_PASSWORDS, $items );
		$foreign = $this->create_password( $other, 'Claude' );
		$regular = $this->create_password( $user, 'Regular', '' );
		$class   = \VektorInc\AiConnectorCore\OAuth\OauthConnections::class;
		$key     = $class::LABEL_META_PREFIX;
		$this->assertSame( '', $class::vk_ai_connector_core_get_connections_of( $user )[0]['note'] );
		foreach ( array(
			'仕事',
			'自宅',
			'Work \\ Mac',
			str_repeat( 'あ', 40 ),
			' <b>safe</b> ' => 'safe',
			'',
		) as $index => $value ) {
			$input = is_string( $index ) ? $index : $value;
			$this->assertSame( $value, $class::save_note( $user, $first, $input ) );
			$this->assertSame( $value, (string) get_user_meta( $user, $key . $first, true ) );
			$this->assertSame( '', (string) get_user_meta( $user, $key . $second, true ) );
		}
		$this->assertWPError( $class::save_note( $user, $first, str_repeat( 'あ', 41 ) ) );
		$this->assertWPError( $class::save_note( $user, $foreign, '禁止' ) );
		$this->assertWPError( $class::save_note( $user, $regular, '禁止' ) );
		$this->assertWPError( $class::save_note( $other, $foreign, '禁止' ) );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$this->assertSame( '管理者', $class::save_note( $user, $first, '管理者' ) );
		wp_set_current_user( $user );
		$class::save_note( $user, $second, '二つ目' );
		$this->assertSame( $class::display_name( 'Claude', '管理者' ), $class::vk_ai_connector_core_revoke_connection( $user, $first ) );
		$this->assertSame( '', get_user_meta( $user, $key . $first, true ) );
		$this->assertSame( '二つ目', get_user_meta( $user, $key . $second, true ) );
		$class::vk_ai_connector_core_revoke_own_connections();
		$this->assertSame( '', get_user_meta( $user, $key . $second, true ) );
		$third = $this->create_password( $user, 'Third' );
		$class::save_note( $user, $third, '標準 API' );
		WP_Application_Passwords::delete_application_password( $user, $third );
		$this->assertSame( '', get_user_meta( $user, $key . $third, true ) );
		$fourth = $this->create_password( $user, 'Fourth' );
		$class::save_note( $user, $fourth, '一括 API' );
		WP_Application_Passwords::delete_all_application_passwords( $user );
		$this->assertSame( '', get_user_meta( $user, $key . $fourth, true ) );
		$this->assertSame( '', get_user_meta( $user, $key . $second, true ) );
	}

	/**
	 * 製品の完全一致と行のエスケープを検証する。
	 *
	 * @return void
	 */
	public function test_connection_product_and_note_rendering() {
		$bootstrap = \VektorInc\AiConnectorCore\OAuth\OauthBootstrap::class;
		foreach ( array(
			$bootstrap::CLAUDE_CODE_CLIENT_ID => 'Claude Code',
			$bootstrap::CLAUDE_CLIENT_ID      => 'Claude',
			$bootstrap::CODEX_CLIENT_ID       => 'Codex',
			$bootstrap::CHATGPT_CLIENT_ID     => 'ChatGPT',
		) as $id => $product ) {
			$this->assertSame( $product, $bootstrap::connection_product( $id, 'Other' ) );
			$this->assertSame( '', $bootstrap::connection_product( $id, $product ) );
			$this->assertSame( '', $bootstrap::connection_product( $id . '/', 'Other' ) );
		}
		$user = self::factory()->user->create();
		wp_set_current_user( $user );
		$uuid  = $this->create_password( $user, 'Claude' );
		$class = \VektorInc\AiConnectorCore\OAuth\OauthConnections::class;
		update_user_meta( $user, $class::LABEL_META_PREFIX . $uuid, '"<&' );
		foreach ( array( 'settings', 'profile' ) as $screen ) {
			ob_start();
			\VektorInc\AiConnectorCore\OAuth\OauthConnectionsPage::vk_ai_connector_core_render_connection_row( $class::vk_ai_connector_core_get_connections_of( $user )[0], false, $screen );
			$html = ob_get_clean();
			$this->assertSame( 2, substr_count( $html, 'class="vk-ai-connector-core-date"' ) );
			$this->assertStringContainsString( 'vk-ai-note-editor', $html );
			$this->assertStringContainsString( 'maxlength="40"', $html );
			$this->assertStringContainsString( 'class="vk-ai-note-error" role="alert"', $html );
			$this->assertStringContainsString( 'class="vk-ai-note-status" role="status"', $html );
			$this->assertStringContainsString( 'Add note for Claude', $html );
			$this->assertStringContainsString( 'Edit note for Claude', $html );
			$this->assertStringContainsString( 'button-primary button-compact vk-ai-note-save', $html );
			$this->assertStringContainsString( '&quot;&lt;&amp;', $html );
			$this->assertStringContainsString( 'Claude Code', $html );
			if ( 'profile' === $screen ) {
				$this->assertStringNotContainsString( '<form', $html );
			}
		}
	}

	/**
	 * 設定画面だけにカード表示用のクラスが付くことを検証する。
	 *
	 * @return void
	 */
	public function test_settings_table_class() {
		$user = self::factory()->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $user );
		$this->create_password( $user, 'Claude' );
		// 設定画面と共通の行を使うプロフィールを比較する.
		$page = \VektorInc\AiConnectorCore\OAuth\OauthConnectionsPage::class;
		ob_start();
		$page::vk_ai_connector_core_render_connections_page();
		$settings = ob_get_clean();
		$this->assertSame( 1, substr_count( $settings, 'vk-ai-connector-core-table-settings' ) );
		ob_start();
		$page::vk_ai_connector_core_render_profile_connections( get_userdata( $user ) );
		$profile = ob_get_clean();
		$this->assertStringContainsString( 'vk-ai-connector-core-table', $profile );
		$this->assertStringNotContainsString( 'vk-ai-connector-core-table-settings', $profile );
	}

	/**
	 * Claude Code の client_id（接続の app_id になる）.
	 *
	 * @var string
	 */
	const CLAUDE_ID = 'https://claude.ai/oauth/claude-code-client-metadata';

	/**
	 * 各テストのあとに、送信された値と通知を元に戻す.
	 *
	 * @return void
	 */
	public function tear_down() {
		$_POST    = array();
		$_REQUEST = array();
		parent::tear_down();
	}

	/**
	 * アプリケーションパスワードを作って、その UUID を返す.
	 *
	 * @param int    $user_id 持ち主のユーザー ID.
	 * @param string $name    名前.
	 * @param string $app_id  app_id.
	 * @return string UUID.
	 */
	private function create_password( $user_id, $name, $app_id = self::CLAUDE_ID ) {
		$result = WP_Application_Passwords::create_new_application_password(
			$user_id,
			array(
				'name'   => $name,
				'app_id' => $app_id,
			)
		);
		return $result[1]['uuid'];
	}

	/**
	 * Wp_die と wp_redirect を例外にして、止まったことと行き先を検知できるようにする.
	 *
	 * @return void
	 */
	private function make_die_and_redirect_throw() {
		add_filter(
			'wp_die_handler',
			static function () {
				return static function ( $message ) {
					throw new RuntimeException( 'die:' . wp_strip_all_tags( (string) $message ) );
				};
			}
		);
		add_filter(
			'wp_redirect',
			static function ( $location ) {
				throw new RuntimeException( 'redirect:' . $location );
			}
		);
	}

	/**
	 * 関数 \VektorInc\AiConnectorCore\OAuth\OauthConnections::vk_ai_connector_core_is_oauth_connection() のテスト.
	 *
	 * @return void
	 */
	public function test_vk_ai_connector_core_is_oauth_connection() {
		// テストの配列.
		$test_cases = array(
			array(
				'test_condition_name' => 'app_id が https の URL => 接続',
				'item'                => array( 'app_id' => self::CLAUDE_ID ),
				'expected'            => true,
			),
			array(
				'test_condition_name' => 'app_id が空（利用者が手で作った） => 接続ではない',
				'item'                => array( 'app_id' => '' ),
				'expected'            => false,
			),
			array(
				'test_condition_name' => 'app_id が UUID（WordPress 標準の承認画面） => 接続ではない',
				'item'                => array( 'app_id' => '00000000-0000-4000-8000-000000000000' ),
				'expected'            => false,
			),
			array(
				'test_condition_name' => 'app_id が無い => 接続ではない',
				'item'                => array(),
				'expected'            => false,
			),
			array(
				'test_condition_name' => '配列でない => 接続ではない',
				'item'                => false,
				'expected'            => false,
			),
		);

		foreach ( $test_cases as $case ) {
			$this->assertSame( $case['expected'], \VektorInc\AiConnectorCore\OAuth\OauthConnections::vk_ai_connector_core_is_oauth_connection( $case['item'] ), $case['test_condition_name'] );
		}
	}

	/**
	 * 関数 \VektorInc\AiConnectorCore\OAuth\OauthConnections::vk_ai_connector_core_get_connections() のテスト.
	 *
	 * @return void
	 */
	public function test_vk_ai_connector_core_get_connections() {
		$admin_id  = self::factory()->user->create(
			array(
				'role'         => 'administrator',
				'display_name' => '管理 太郎',
			)
		);
		$author_id = self::factory()->user->create(
			array(
				'role'         => 'author',
				'display_name' => '山田 花子',
			)
		);
		$other_id  = self::factory()->user->create( array( 'role' => 'author' ) );

		$this->create_password( $admin_id, 'Admin Claude' );
		$this->create_password( $admin_id, '手で作ったパスワード', '' );
		$author_uuid = $this->create_password( $author_id, 'Author Claude' );
		$this->create_password( $other_id, 'Other Claude' );

		// 管理者は、自分と他人の接続をすべて見られる。手で作ったパスワードは含まない.
		wp_set_current_user( $admin_id );
		$names = wp_list_pluck( \VektorInc\AiConnectorCore\OAuth\OauthConnections::vk_ai_connector_core_get_connections(), 'name' );
		sort( $names );
		$this->assertSame( array( 'Admin Claude', 'Author Claude', 'Other Claude' ), $names, '管理者は全員分の接続を見られる' );

		// 投稿者は、自分の分だけ.
		wp_set_current_user( $author_id );
		$connections = \VektorInc\AiConnectorCore\OAuth\OauthConnections::vk_ai_connector_core_get_connections();
		$this->assertCount( 1, $connections, '投稿者は自分の分だけ' );
		$this->assertSame( $author_uuid, $connections[0]['uuid'], '自分の接続' );
		$this->assertSame( '山田 花子', $connections[0]['user_name'], 'ユーザー名が入る' );
		$this->assertSame( 0, $connections[0]['last_used'], '使われていなければ 0' );

		// ログインしていなければ空.
		wp_set_current_user( 0 );
		$this->assertSame( array(), \VektorInc\AiConnectorCore\OAuth\OauthConnections::vk_ai_connector_core_get_connections(), '未ログインは空' );
	}

	/**
	 * 関数 \VektorInc\AiConnectorCore\OAuth\OauthConnections::vk_ai_connector_core_get_connections() の並び順のテスト.
	 *
	 * @return void
	 */
	public function test_vk_ai_connector_core_get_connections_order() {
		$user_id = self::factory()->user->create( array( 'role' => 'author' ) );
		$old     = $this->create_password( $user_id, 'Old' );
		$new     = $this->create_password( $user_id, 'New' );

		// 許可した日時を入れ替えて、新しい順になることを確かめる.
		$passwords = WP_Application_Passwords::get_user_application_passwords( $user_id );
		foreach ( $passwords as $index => $password ) {
			$passwords[ $index ]['created'] = ( $password['uuid'] === $old ) ? time() - 1000 : time();
		}
		update_user_meta( $user_id, WP_Application_Passwords::USERMETA_KEY_APPLICATION_PASSWORDS, $passwords );

		wp_set_current_user( $user_id );
		$this->assertSame( array( 'New', 'Old' ), wp_list_pluck( \VektorInc\AiConnectorCore\OAuth\OauthConnections::vk_ai_connector_core_get_connections(), 'name' ), '新しい順' );
	}

	/**
	 * 関数 \VektorInc\AiConnectorCore\OAuth\OauthConnections::vk_ai_connector_core_revoke_connection() のテスト.
	 *
	 * @return void
	 */
	public function test_vk_ai_connector_core_revoke_connection() {
		$admin_id  = self::factory()->user->create( array( 'role' => 'administrator' ) );
		$author_id = self::factory()->user->create( array( 'role' => 'author' ) );
		$other_id  = self::factory()->user->create( array( 'role' => 'author' ) );

		$own_uuid    = $this->create_password( $author_id, 'Own Claude' );
		$others_uuid = $this->create_password( $other_id, 'Other Claude' );
		$manual_uuid = $this->create_password( $author_id, '手で作ったパスワード', '' );

		// 他人の接続は、権限が無ければ切れない.
		wp_set_current_user( $author_id );
		$result = \VektorInc\AiConnectorCore\OAuth\OauthConnections::vk_ai_connector_core_revoke_connection( $other_id, $others_uuid );
		$this->assertWPError( $result, '投稿者は他人の接続を切れない' );
		$this->assertNotNull( WP_Application_Passwords::get_user_application_password( $other_id, $others_uuid ), '他人の接続は残る' );

		// 接続でないもの（手で作ったパスワード）は切らない.
		$result = \VektorInc\AiConnectorCore\OAuth\OauthConnections::vk_ai_connector_core_revoke_connection( $author_id, $manual_uuid );
		$this->assertWPError( $result, '接続でないものは切らない' );
		$this->assertNotNull( WP_Application_Passwords::get_user_application_password( $author_id, $manual_uuid ), '手で作ったパスワードは残る' );

		// 存在しない UUID.
		$this->assertWPError( \VektorInc\AiConnectorCore\OAuth\OauthConnections::vk_ai_connector_core_revoke_connection( $author_id, 'no-such-uuid' ), '存在しない接続' );

		// 自分の接続は切れる。名前が返る.
		$this->assertSame( 'Own Claude', \VektorInc\AiConnectorCore\OAuth\OauthConnections::vk_ai_connector_core_revoke_connection( $author_id, $own_uuid ), '自分の接続を切る' );
		$this->assertNull( WP_Application_Passwords::get_user_application_password( $author_id, $own_uuid ), '切った接続は無くなる' );

		// 管理者は他人の接続も切れる.
		wp_set_current_user( $admin_id );
		$this->assertSame( 'Other Claude', \VektorInc\AiConnectorCore\OAuth\OauthConnections::vk_ai_connector_core_revoke_connection( $other_id, $others_uuid ), '管理者は他人の接続を切れる' );

		// ログインしていなければ切れない.
		$uuid = $this->create_password( $author_id, 'Again' );
		wp_set_current_user( 0 );
		$this->assertWPError( \VektorInc\AiConnectorCore\OAuth\OauthConnections::vk_ai_connector_core_revoke_connection( $author_id, $uuid ), '未ログインは切れない' );
	}

	/**
	 * 関数 \VektorInc\AiConnectorCore\OAuth\OauthConnections::vk_ai_connector_core_revoke_own_connections() のテスト.
	 *
	 * @return void
	 */
	public function test_vk_ai_connector_core_revoke_own_connections() {
		$user_id  = self::factory()->user->create( array( 'role' => 'author' ) );
		$other_id = self::factory()->user->create( array( 'role' => 'author' ) );
		$this->create_password( $user_id, 'A' );
		$this->create_password( $user_id, 'B' );
		$manual_uuid = $this->create_password( $user_id, '手で作ったパスワード', '' );
		$others_uuid = $this->create_password( $other_id, 'Other' );

		// ログインしていなければ切れない.
		wp_set_current_user( 0 );
		$this->assertWPError( \VektorInc\AiConnectorCore\OAuth\OauthConnections::vk_ai_connector_core_revoke_own_connections(), '未ログインは切れない' );

		// 自分の接続だけを切る。手で作ったものと他人の分は残る.
		wp_set_current_user( $user_id );
		$this->assertSame(
			array(
				'revoked' => 2,
				'failed'  => 0,
			),
			\VektorInc\AiConnectorCore\OAuth\OauthConnections::vk_ai_connector_core_revoke_own_connections(),
			'自分の接続 2 件を切る'
		);
		$this->assertNotNull( WP_Application_Passwords::get_user_application_password( $user_id, $manual_uuid ), '手で作ったパスワードは残る' );
		$this->assertNotNull( WP_Application_Passwords::get_user_application_password( $other_id, $others_uuid ), '他人の接続は残る' );
		$this->assertSame(
			array(
				'revoked' => 0,
				'failed'  => 0,
			),
			\VektorInc\AiConnectorCore\OAuth\OauthConnections::vk_ai_connector_core_revoke_own_connections(),
			'切る接続が無ければ 0 件'
		);
	}

	/**
	 * アプリケーションパスワードの保存を失敗させる（指定した回数だけ）.
	 *
	 * @param int $times 失敗させる回数。0 なら常に失敗させる.
	 * @return void
	 */
	private function make_password_save_fail( $times = 0 ) {
		$count = 0;
		add_filter(
			'update_user_metadata',
			static function ( $check, $object_id, $meta_key ) use ( &$count, $times ) {
				if ( WP_Application_Passwords::USERMETA_KEY_APPLICATION_PASSWORDS !== $meta_key ) {
					return $check;
				}
				++$count;
				return ( 0 === $times || $count <= $times ) ? false : $check;
			},
			10,
			3
		);
	}

	/**
	 * 関数 \VektorInc\AiConnectorCore\OAuth\OauthConnections::vk_ai_connector_core_revoke_own_connections() の失敗のテスト（全件失敗・一部失敗）.
	 *
	 * @return void
	 */
	public function test_vk_ai_connector_core_revoke_own_connections_failures() {
		$user_id = self::factory()->user->create( array( 'role' => 'author' ) );
		$this->create_password( $user_id, 'A' );
		$this->create_password( $user_id, 'B' );
		wp_set_current_user( $user_id );

		// 一部だけ失敗する（最初の 1 回だけ保存に失敗）.
		$this->make_password_save_fail( 1 );
		$this->assertSame(
			array(
				'revoked' => 1,
				'failed'  => 1,
			),
			\VektorInc\AiConnectorCore\OAuth\OauthConnections::vk_ai_connector_core_revoke_own_connections(),
			'1 件切れて、1 件切れない'
		);

		// 全件失敗する.
		remove_all_filters( 'update_user_metadata' );
		$this->make_password_save_fail();
		$this->assertSame(
			array(
				'revoked' => 0,
				'failed'  => 1,
			),
			\VektorInc\AiConnectorCore\OAuth\OauthConnections::vk_ai_connector_core_revoke_own_connections(),
			'残りの 1 件も切れない'
		);
	}

	/**
	 * 関数 \VektorInc\AiConnectorCore\OAuth\OauthConnectionsPage::vk_ai_connector_core_handle_revoke_own_connections() の失敗のお知らせのテスト.
	 *
	 * @return void
	 */
	public function test_vk_ai_connector_core_handle_revoke_own_connections_failures() {
		$this->make_die_and_redirect_throw();
		$user_id = self::factory()->user->create( array( 'role' => 'author' ) );
		$this->create_password( $user_id, 'A' );
		$this->create_password( $user_id, 'B' );
		wp_set_current_user( $user_id );
		$_REQUEST['_wpnonce'] = wp_create_nonce( 'vk_ai_connector_core_revoke_own_connections' );

		// 一部失敗 => 切れなかった接続があることを伝える.
		$this->make_password_save_fail( 1 );
		try {
			\VektorInc\AiConnectorCore\OAuth\OauthConnectionsPage::vk_ai_connector_core_handle_revoke_own_connections();
		} catch ( RuntimeException $e ) {
			$this->assertStringStartsWith( 'redirect:', $e->getMessage() );
		}
		$notice = \VektorInc\AiConnectorCore\OAuth\OauthConnectionsPage::vk_ai_connector_core_pop_connections_notice( 'profile', $user_id );
		$this->assertSame( 'error', $notice['type'], '一部失敗はエラーのお知らせ' );
		$this->assertStringContainsString( '1', $notice['message'], '件数が入る' );
		$this->assertStringContainsString( 'could not be disconnected', $notice['message'], '切れなかった接続があると伝える' );

		// 全件失敗 => 「切る接続はありませんでした」にしない.
		remove_all_filters( 'update_user_metadata' );
		$this->make_password_save_fail();
		try {
			\VektorInc\AiConnectorCore\OAuth\OauthConnectionsPage::vk_ai_connector_core_handle_revoke_own_connections();
		} catch ( RuntimeException $e ) {
			$this->assertStringStartsWith( 'redirect:', $e->getMessage() );
		}
		$notice = \VektorInc\AiConnectorCore\OAuth\OauthConnectionsPage::vk_ai_connector_core_pop_connections_notice( 'profile', $user_id );
		$this->assertSame( 'error', $notice['type'], '全件失敗はエラーのお知らせ' );
		$this->assertStringNotContainsString( 'no connection', $notice['message'], '切る接続が無かったことにしない' );
	}

	/**
	 * 窓口を使ったとき、「最後に使った日時」が記録されることのテスト.
	 *
	 * @return void
	 */
	public function test_vk_ai_connector_core_record_connection_usage() {
		$user_id = self::factory()->user->create( array( 'role' => 'author' ) );
		$other   = self::factory()->user->create( array( 'role' => 'author' ) );
		$uuid    = $this->create_password( $user_id, 'Claude' );
		$secret  = \WPMedia\MCP\OAuth\Auth\SecretManager::get_secret();
		$token   = \WPMedia\MCP\OAuth\Auth\JWT::encode(
			array(
				'sub'         => $user_id,
				'app_pass_id' => $uuid,
				'exp'         => time() + 3600,
			),
			$secret
		);

		$make_request = static function ( $bearer, $route = '/mcp/mcp-oauth-server' ) {
			$request = new WP_REST_Request( 'POST', $route );
			$request->set_header( 'authorization', 'Bearer ' . $bearer );
			return $request;
		};
		$last_used    = function () use ( $user_id, $uuid ) {
			$item = WP_Application_Passwords::get_user_application_password( $user_id, $uuid );
			return (int) $item['last_used'];
		};
		$ok           = new WP_REST_Response( array(), 200 );

		// 記録されないもの: 別の窓口・認証に失敗した応答・署名が違うトークン・認証されたユーザーと違う接続.
		wp_set_current_user( $user_id );
		\VektorInc\AiConnectorCore\OAuth\OauthConnections::vk_ai_connector_core_record_connection_usage( $ok, array(), $make_request( $token, '/mcp/mcp-adapter-default-server' ) );
		$this->assertSame( 0, $last_used(), '別の窓口では記録しない' );
		\VektorInc\AiConnectorCore\OAuth\OauthConnections::vk_ai_connector_core_record_connection_usage( new WP_REST_Response( array(), 401 ), array(), $make_request( $token ) );
		$this->assertSame( 0, $last_used(), '401 の応答では記録しない' );
		\VektorInc\AiConnectorCore\OAuth\OauthConnections::vk_ai_connector_core_record_connection_usage( new WP_Error( 'x' ), array(), $make_request( $token ) );
		$this->assertSame( 0, $last_used(), 'エラーでは記録しない' );
		\VektorInc\AiConnectorCore\OAuth\OauthConnections::vk_ai_connector_core_record_connection_usage( $ok, array(), $make_request( $token . 'x' ) );
		$this->assertSame( 0, $last_used(), '署名が違うトークンでは記録しない' );
		wp_set_current_user( $other );
		\VektorInc\AiConnectorCore\OAuth\OauthConnections::vk_ai_connector_core_record_connection_usage( $ok, array(), $make_request( $token ) );
		$this->assertSame( 0, $last_used(), '認証されたユーザーと違う接続は記録しない' );

		// 成功した窓口の利用は、「最後に使った日時」に記録される.
		wp_set_current_user( $user_id );
		$this->assertSame( $ok, \VektorInc\AiConnectorCore\OAuth\OauthConnections::vk_ai_connector_core_record_connection_usage( $ok, array(), $make_request( $token ) ), '応答はそのまま返す' );
		$this->assertGreaterThan( 0, $last_used(), '最後に使った日時が記録される' );
		wp_set_current_user( $user_id );
		$connections = \VektorInc\AiConnectorCore\OAuth\OauthConnections::vk_ai_connector_core_get_connections();
		$this->assertSame( $last_used(), $connections[0]['last_used'], '一覧に出る日時になる' );
		$this->assertNotFalse( has_filter( 'rest_request_after_callbacks', array( \VektorInc\AiConnectorCore\OAuth\OauthConnections::class, 'vk_ai_connector_core_record_connection_usage' ) ), 'REST の処理後に結びついている' );
	}

	/**
	 * 関数 \VektorInc\AiConnectorCore\OAuth\OauthConnectionsPage::vk_ai_connector_core_handle_revoke_connection() のテスト（送信の受け取り）.
	 *
	 * @return void
	 */
	public function test_vk_ai_connector_core_handle_revoke_connection() {
		$this->make_die_and_redirect_throw();
		$admin_id  = self::factory()->user->create( array( 'role' => 'administrator' ) );
		$author_id = self::factory()->user->create( array( 'role' => 'author' ) );
		$other_id  = self::factory()->user->create( array( 'role' => 'author' ) );
		$uuid      = $this->create_password( $other_id, 'Other Claude' );

		// nonce が無い送信は断る。接続は残る.
		wp_set_current_user( $admin_id );
		$_POST    = array(
			'user_id' => $other_id,
			'uuid'    => $uuid,
		);
		$_REQUEST = $_POST;
		try {
			\VektorInc\AiConnectorCore\OAuth\OauthConnectionsPage::vk_ai_connector_core_handle_revoke_connection();
			$this->fail( 'nonce が無ければ止まるはず' );
		} catch ( RuntimeException $e ) {
			$this->assertStringStartsWith( 'die:', $e->getMessage(), 'nonce が無い => 止まる' );
		}
		$this->assertNotNull( WP_Application_Passwords::get_user_application_password( $other_id, $uuid ), 'nonce が無ければ切れていない' );

		// 他の接続の nonce を使い回した送信も断る.
		$_POST['_wpnonce'] = wp_create_nonce( 'vk_ai_connector_core_revoke_other-uuid' );
		$_REQUEST          = $_POST;
		try {
			\VektorInc\AiConnectorCore\OAuth\OauthConnectionsPage::vk_ai_connector_core_handle_revoke_connection();
			$this->fail( '別の接続の nonce では止まるはず' );
		} catch ( RuntimeException $e ) {
			$this->assertStringStartsWith( 'die:', $e->getMessage(), '別の接続の nonce => 止まる' );
		}

		// 権限の無い人は、nonce が正しくても切れない.
		wp_set_current_user( $author_id );
		$_POST['_wpnonce'] = wp_create_nonce( 'vk_ai_connector_core_revoke_' . $uuid );
		$_REQUEST          = $_POST;
		try {
			\VektorInc\AiConnectorCore\OAuth\OauthConnectionsPage::vk_ai_connector_core_handle_revoke_connection();
			$this->fail( '画面へ戻るはず' );
		} catch ( RuntimeException $e ) {
			$this->assertStringStartsWith( 'redirect:', $e->getMessage(), '権限が無い => 画面へ戻す' );
		}
		$this->assertNotNull( WP_Application_Passwords::get_user_application_password( $other_id, $uuid ), '権限が無ければ切れていない' );
		$notice = \VektorInc\AiConnectorCore\OAuth\OauthConnectionsPage::vk_ai_connector_core_pop_connections_notice( 'profile', $author_id );
		$this->assertSame( 'error', $notice['type'], '権限が無ければエラーのお知らせ' );

		// 正しい nonce と権限なら切れて、お知らせが出る.
		wp_set_current_user( $admin_id );
		$_POST['_wpnonce'] = wp_create_nonce( 'vk_ai_connector_core_revoke_' . $uuid );
		$_REQUEST          = $_POST;
		try {
			\VektorInc\AiConnectorCore\OAuth\OauthConnectionsPage::vk_ai_connector_core_handle_revoke_connection();
			$this->fail( '画面へ戻るはず' );
		} catch ( RuntimeException $e ) {
			$this->assertSame( 'redirect:' . \VektorInc\AiConnectorCore\OAuth\OauthConnectionsPage::vk_ai_connector_core_get_connections_page_url(), $e->getMessage(), '切ったあとは接続管理の入口へ戻る' );
		}
		$this->assertNull( WP_Application_Passwords::get_user_application_password( $other_id, $uuid ), '接続が切れる' );
		$notice = \VektorInc\AiConnectorCore\OAuth\OauthConnectionsPage::vk_ai_connector_core_pop_connections_notice( 'settings' );
		$this->assertSame( 'success', $notice['type'], '切ったらお知らせ' );
		$this->assertStringContainsString( 'Other Claude', $notice['message'], 'お知らせに AI の名前が入る' );
		$this->assertNull( \VektorInc\AiConnectorCore\OAuth\OauthConnectionsPage::vk_ai_connector_core_pop_connections_notice( 'settings' ), 'お知らせは一度だけ' );
	}

	/**
	 * 関数 \VektorInc\AiConnectorCore\OAuth\OauthConnectionsPage::vk_ai_connector_core_handle_revoke_own_connections() のテスト（送信の受け取り）.
	 *
	 * @return void
	 */
	public function test_vk_ai_connector_core_handle_revoke_own_connections() {
		$this->make_die_and_redirect_throw();
		$user_id = self::factory()->user->create( array( 'role' => 'author' ) );
		$uuid    = $this->create_password( $user_id, 'Claude' );
		wp_set_current_user( $user_id );

		// nonce が無い送信は断る.
		try {
			\VektorInc\AiConnectorCore\OAuth\OauthConnectionsPage::vk_ai_connector_core_handle_revoke_own_connections();
			$this->fail( 'nonce が無ければ止まるはず' );
		} catch ( RuntimeException $e ) {
			$this->assertStringStartsWith( 'die:', $e->getMessage(), 'nonce が無い => 止まる' );
		}
		$this->assertNotNull( WP_Application_Passwords::get_user_application_password( $user_id, $uuid ), 'nonce が無ければ切れていない' );

		// 正しい nonce なら切れる.
		$_REQUEST['_wpnonce'] = wp_create_nonce( 'vk_ai_connector_core_revoke_own_connections' );
		try {
			\VektorInc\AiConnectorCore\OAuth\OauthConnectionsPage::vk_ai_connector_core_handle_revoke_own_connections();
			$this->fail( '画面へ戻るはず' );
		} catch ( RuntimeException $e ) {
			$this->assertStringStartsWith( 'redirect:', $e->getMessage(), '切ったあとは画面へ戻る' );
		}
		$this->assertNull( WP_Application_Passwords::get_user_application_password( $user_id, $uuid ), '自分の接続が切れる' );
		$this->assertSame( 'success', \VektorInc\AiConnectorCore\OAuth\OauthConnectionsPage::vk_ai_connector_core_pop_connections_notice( 'profile', $user_id )['type'], '切ったらお知らせ' );
	}

	/**
	 * 関数 \VektorInc\AiConnectorCore\OAuth\OauthConnectionsPage::vk_ai_connector_core_is_insecure_address() のテスト.
	 *
	 * @return void
	 */
	public function test_vk_ai_connector_core_is_insecure_address() {
		// テストの配列.
		$test_cases = array(
			array(
				'test_condition_name' => 'https => 注意しない',
				'url'                 => 'https://example.com/wp-json/mcp/mcp-oauth-server',
				'expected'            => false,
			),
			array(
				'test_condition_name' => 'http の外部サイト => 注意する',
				'url'                 => 'http://example.com/wp-json/mcp/mcp-oauth-server',
				'expected'            => true,
			),
			array(
				'test_condition_name' => 'http の localhost => 注意しない',
				'url'                 => 'http://localhost:9476/wp-json/mcp/mcp-oauth-server',
				'expected'            => false,
			),
			array(
				'test_condition_name' => 'http の 127.0.0.1 => 注意しない',
				'url'                 => 'http://127.0.0.1/wp-json/mcp/mcp-oauth-server',
				'expected'            => false,
			),
			array(
				'test_condition_name' => 'http の .localhost => 注意しない',
				'url'                 => 'http://site.localhost/wp-json/mcp/mcp-oauth-server',
				'expected'            => false,
			),
			array(
				'test_condition_name' => 'http の LAN の IP => 注意する',
				'url'                 => 'http://192.168.0.5/wp-json/mcp/mcp-oauth-server',
				'expected'            => true,
			),
		);

		foreach ( $test_cases as $case ) {
			$this->assertSame( $case['expected'], \VektorInc\AiConnectorCore\OAuth\OauthConnectionsPage::vk_ai_connector_core_is_insecure_address( $case['url'] ), $case['test_condition_name'] );
		}
	}

	/**
	 * 関数 \VektorInc\AiConnectorCore\OAuth\OauthConnectionsPage::vk_ai_connector_core_get_connect_address() のテスト.
	 *
	 * @return void
	 */
	public function test_vk_ai_connector_core_get_connect_address() {
		$this->assertStringEndsWith( 'mcp/mcp-oauth-server', rest_url( 'mcp/mcp-oauth-server' ) );
		$this->assertSame( rest_url( 'mcp/mcp-oauth-server' ), \VektorInc\AiConnectorCore\OAuth\OauthConnectionsPage::vk_ai_connector_core_get_connect_address(), '認証つきの窓口のアドレス' );
	}

	/**
	 * 関数 \VektorInc\AiConnectorCore\OAuth\OauthConnectionsPage::vk_ai_connector_core_get_site_host() のテスト.
	 *
	 * @return void
	 */
	public function test_vk_ai_connector_core_get_site_host() {
		$callback = static function () {
			return 'https://demo.dev3.biz/sub';
		};
		add_filter( 'home_url', $callback );
		$this->assertSame( 'demo.dev3.biz', \VektorInc\AiConnectorCore\OAuth\OauthConnectionsPage::vk_ai_connector_core_get_site_host(), 'home_url() のホスト名だけを返す' );
		remove_filter( 'home_url', $callback );
		$this->assertSame( wp_parse_url( home_url(), PHP_URL_HOST ), \VektorInc\AiConnectorCore\OAuth\OauthConnectionsPage::vk_ai_connector_core_get_site_host(), '既定でも home_url() のホスト名' );
	}

	/**
	 * 管理画面のメニュー・プラグイン一覧のリンク・読み込みのテスト.
	 *
	 * @return void
	 */
	public function test_connections_page_wiring() {
		$admin_id = self::factory()->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $admin_id );
		$links = \VektorInc\AiConnectorCore\OAuth\OauthConnectionsPage::vk_ai_connector_core_add_plugin_action_link( array() );
		$this->assertStringContainsString( 'options-general.php?page=vk-ai-connector-core-connections', $links[0] );
		$this->assertStringContainsString( 'VK AI Connector', $links[0] );
		global $submenu;
		\VektorInc\AiConnectorCore\OAuth\OauthConnectionsPage::vk_ai_connector_core_register_connections_page();
		$connections_menu = array_values(
			array_filter(
				$submenu['options-general.php'],
				static function ( $item ) {
					return 'vk-ai-connector-core-connections' === $item[2];
				}
			)
		);
		$this->assertCount( 1, $connections_menu );
		$this->assertSame( 'VK AI Connector', $connections_menu[0][0] );
		$this->assertSame( 'manage_options', $connections_menu[0][1] );
		$this->assertSame( admin_url( 'options-general.php?page=vk-ai-connector-core-connections' ), \VektorInc\AiConnectorCore\Core::get_connections_url() );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'author' ) ) );
		$this->assertSame( admin_url( 'profile.php#vk-ai-connector-core-connections' ), \VektorInc\AiConnectorCore\Core::get_connections_url() );
		\VektorInc\AiConnectorCore\OAuth\OauthConnectionsPage::vk_ai_connector_core_enqueue_connections_assets( 'profile.php' );
		$this->assertTrue( wp_style_is( 'vk-ai-connector-core-connections', 'enqueued' ) );
		$this->assertTrue( wp_script_is( 'vk-ai-connector-core-connections', 'enqueued' ) );
	}

	/**
	 * 関数 \VektorInc\AiConnectorCore\OAuth\OauthConnectionsPage::vk_ai_connector_core_render_profile_connections() のテスト（自分の分）.
	 *
	 * @return void
	 */
	public function test_vk_ai_connector_core_render_profile_connections_own() {
		$user_id = self::factory()->user->create( array( 'role' => 'author' ) );
		// 接続が無ければ、管理者かどうかによらず何も出さない.
		foreach ( array( $user_id, self::factory()->user->create( array( 'role' => 'administrator' ) ) ) as $unconnected_id ) {
			wp_set_current_user( $unconnected_id );
			ob_start();
			\VektorInc\AiConnectorCore\OAuth\OauthConnectionsPage::vk_ai_connector_core_render_profile_connections( get_userdata( $unconnected_id ) );
			$this->assertSame( '', ob_get_clean() );
		}
		wp_set_current_user( $user_id );
		$this->create_password( $user_id, 'Claude' );
		$this->create_password( $user_id, 'Codex' );
		ob_start();
		\VektorInc\AiConnectorCore\OAuth\OauthConnectionsPage::vk_ai_connector_core_render_profile_connections( get_userdata( $user_id ) );
		$html = ob_get_clean();
		$this->assertStringContainsString( 'Claude', $html );
		$this->assertStringContainsString( 'Codex', $html );
		$this->assertStringContainsString( 'vk_ai_connector_core_revoke_own_connections', $html );
		$this->assertStringNotContainsString( '<form', $html );
		$this->assertStringNotContainsString( '>User</th>', $html );
	}

	/**
	 * 関数 \VektorInc\AiConnectorCore\OAuth\OauthConnectionsPage::vk_ai_connector_core_render_connections_page() のテスト（「プラグイン」がどのアプリのメニューかの表記）.
	 *
	 * @return void
	 */
	public function test_vk_ai_connector_core_render_connections_page() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );

		// 言語ごとの、出るはずの文と出てはいけない文.
		$test_cases = array(
			array(
				'test_condition_name' => '英語では ChatGPT・Claude のメニューだと分かる文になる',
				'locale'              => 'en_US',
				'expected'            => array(
					'Open "Plugins" in the left menu of ChatGPT, choose',
					'Personal account: Open "Plugins" in the left menu of Claude, choose',
					'use "Plugins > the added connector > Permissions" in Claude.',
				),
				'unexpected'          => array(
					'in the left menu, choose',
					'"Plugins > the added connector > Permissions". On a team account',
				),
			),
			array(
				'test_condition_name' => '日本語でも ChatGPT・Claude のメニューだと分かる訳になる',
				'locale'              => 'ja',
				'expected'            => array(
					'ChatGPT の左メニューの「プラグイン」を開き、「追加 > カスタム MCP サーバーを追加」',
					'個人のアカウント: Claude の左メニューの「プラグイン」を開き、',
					'個人のアカウントは Claude の「プラグイン > 追加したコネクタ > 権限」',
				),
				'unexpected'          => array(
					'左のメニューの「プラグイン」',
					'個人のアカウント: 左メニューの「プラグイン」',
					'個人のアカウントは「プラグイン > ',
					// 訳が引けず英語のまま出ていないこと.
					'Open "Plugins"',
					'use "Plugins > ',
				),
			),
		);

		foreach ( $test_cases as $case ) {
			$locale        = $case['locale'];
			$locale_filter = static function () use ( $locale ) {
				return $locale;
			};
			add_filter( 'locale', $locale_filter );
			unload_textdomain( 'vk-ai-connector-core' );
			if ( 'ja' === $locale ) {
				load_textdomain( 'vk-ai-connector-core', \VektorInc\AiConnectorCore\Core::root_path() . 'languages/vk-ai-connector-core-ja.mo' );
			}

			// 画面の出力を取り、出力バッファと言語の切り替えは必ず戻す.
			$buffer_level = ob_get_level();
			try {
				ob_start();
				\VektorInc\AiConnectorCore\OAuth\OauthConnectionsPage::vk_ai_connector_core_render_connections_page();
				$html = ob_get_clean();
			} finally {
				// 描画が例外で止まると出力バッファが残り、後続テストの出力に混ざるため閉じる.
				while ( ob_get_level() > $buffer_level ) {
					ob_end_clean();
				}
				remove_filter( 'locale', $locale_filter );
				unload_textdomain( 'vk-ai-connector-core' );
			}

			foreach ( $case['expected'] as $expected ) {
				$this->assertStringContainsString( esc_html( $expected ), $html, $case['test_condition_name'] );
			}
			foreach ( $case['unexpected'] as $unexpected ) {
				$this->assertStringNotContainsString( esc_html( $unexpected ), $html, $case['test_condition_name'] );
			}
		}
	}

	/**
	 * 関数 \VektorInc\AiConnectorCore\OAuth\OauthConnectionsPage::vk_ai_connector_core_render_connections_page() のテスト（管理者が他人の分を見る）.
	 *
	 * @return void
	 */
	public function test_vk_ai_connector_core_render_connections_page_admin() {
		$admin_id  = self::factory()->user->create( array( 'role' => 'administrator' ) );
		$author_id = self::factory()->user->create(
			array(
				'role'         => 'author',
				'display_name' => '山田 花子',
			)
		);
		$this->create_password( $author_id, 'Claude' );
		wp_set_current_user( $admin_id );
		add_filter( 'wp_is_application_passwords_available', '__return_true' );

		ob_start();
		\VektorInc\AiConnectorCore\OAuth\OauthConnectionsPage::vk_ai_connector_core_render_connections_page();
		$html = ob_get_clean();
		$this->assertStringContainsString( '>User</th>', $html, '他人の分を含むときはユーザーの列が出る' );
		$this->assertStringContainsString( '山田 花子', $html, '持ち主の名前が出る' );
		$this->assertStringContainsString( 'data-label="User"', $html, '他人の分を含むときはユーザーの見出しが入る' );
		$this->assertStringContainsString( 'Disconnect Claude (山田 花子)', $html, '切るボタンの読み上げ名に持ち主が入る' );
		$this->assertStringNotContainsString( 'vk_ai_connector_core_revoke_own_connections', $html );
	}

	/**
	 * 日付と時刻の区切り、ユーザー列、表示文字とエスケープを確認する.
	 *
	 * @return void
	 */
	public function test_vk_ai_connector_core_render_connection_row_datetime() {
		$page = \VektorInc\AiConnectorCore\OAuth\OauthConnectionsPage::class;
		$user = self::factory()->user->create( array( 'role' => 'administrator' ) );
		$this->create_password( $user, 'Claude' );
		wp_set_current_user( $user );
		$connection              = \VektorInc\AiConnectorCore\OAuth\OauthConnections::vk_ai_connector_core_get_connections_of( $user )[0];
		$connection['last_used'] = $connection['created'];
		$connection['user_name'] = '<b>テスト管理者</b>';
		$date_format             = get_option( 'date_format' );
		$time_format             = get_option( 'time_format' );
		try {
			// 両画面で、通常の書式と HTML を含む書式を確かめる.
			foreach ( array( 'H:i', 'g:i A', 'H:i <' ) as $format ) {
				update_option( 'time_format', $format );
				foreach ( array( 'settings', 'profile' ) as $screen ) {
					ob_start();
					$page::vk_ai_connector_core_render_connection_row( $connection, true, $screen );
					$html = ob_get_clean();
					$this->assertStringContainsString( 'class="vk-ai-connector-core-user"', $html );
					$this->assertStringContainsString( esc_html( $connection['user_name'] ), $html );
					preg_match_all( '/<time datetime="([^"]+)"><span>(.*?)<\/span> <span>(.*?)<\/span><\/time>/', $html, $matches, PREG_SET_ORDER );
					$this->assertCount( 2, $matches );
					foreach ( $matches as $match ) {
						$this->assertSame( gmdate( 'c', $connection['created'] ), $match[1] );
						$this->assertSame( esc_html( $page::vk_ai_connector_core_format_datetime( $connection['created'] ) ), $match[2] . ' ' . $match[3] );
					}
				}
			}
		} finally {
			update_option( 'date_format', $date_format );
			update_option( 'time_format', $time_format );
		}
	}

	/**
	 * 権限変更リンクが標準ボタンとして自分・他人のプロフィールを指すことを確認する.
	 *
	 * @return void
	 */
	public function test_vk_ai_connector_core_render_connection_row_change_button() {
		$admin_id  = self::factory()->user->create( array( 'role' => 'administrator' ) );
		$author_id = self::factory()->user->create( array( 'role' => 'author' ) );
		$own       = $this->create_password( $admin_id, 'Own Claude' );
		$other     = $this->create_password( $author_id, 'Other Claude' );
		$cases     = array(
			array(
				'test_condition_name' => '自分の接続 => 自分のプロフィール',
				'uuid'                => $own,
				'expected_url'        => admin_url( 'profile.php#vk-ai-connector-core-connections' ),
			),
			array(
				'test_condition_name' => '他人の接続 => 対象ユーザーの編集画面',
				'uuid'                => $other,
				'expected_url'        => admin_url( 'user-edit.php?user_id=' . $author_id . '#vk-ai-connector-core-connections' ),
			),
		);

		wp_set_current_user( $admin_id );
		foreach ( $cases as $case ) {
			$connection = null;
			foreach ( \VektorInc\AiConnectorCore\OAuth\OauthConnections::vk_ai_connector_core_get_connections() as $item ) {
				if ( $item['uuid'] === $case['uuid'] ) {
					$connection = $item;
					break;
				}
			}
			ob_start();
			\VektorInc\AiConnectorCore\OAuth\OauthConnectionsPage::vk_ai_connector_core_render_connection_row( $connection, true );
			$html = ob_get_clean();

			$this->assertMatchesRegularExpression( '/<a class="button button-compact" href="' . preg_quote( esc_url( $case['expected_url'] ), '/' ) . '">Change<\/a>/', $html, $case['test_condition_name'] );
		}
	}

	/**
	 * 接続行の設定画面・プロフィール画面の切断ボタンが小さく、表外のボタンは通常サイズであることを確認する.
	 *
	 * @return void
	 */
	public function test_vk_ai_connector_core_render_connection_row_disconnect_buttons_use_compact_class() {
		$user_id = self::factory()->user->create( array( 'role' => 'administrator' ) );
		$uuid    = $this->create_password( $user_id, 'Claude' );
		$this->create_password( $user_id, 'Codex' );
		wp_set_current_user( $user_id );
		$connection = null;
		foreach ( \VektorInc\AiConnectorCore\OAuth\OauthConnections::vk_ai_connector_core_get_connections() as $item ) {
			if ( $item['uuid'] === $uuid ) {
				$connection = $item;
				break;
			}
		}

		// 設定画面は submit ボタン、プロフィールとユーザー編集画面はリンクになる.
		foreach ( array( 'settings', 'profile', 'user-edit' ) as $screen ) {
			ob_start();
			\VektorInc\AiConnectorCore\OAuth\OauthConnectionsPage::vk_ai_connector_core_render_connection_row( $connection, true, $screen );
			$html = ob_get_clean();
			if ( 'settings' === $screen ) {
				$this->assertMatchesRegularExpression( '/<button type="submit" class="button button-compact vk-ai-connector-core-revoke"/', $html, $screen );
			} else {
				$this->assertMatchesRegularExpression( '/<a class="button button-compact vk-ai-connector-core-revoke"/', $html, $screen );
			}
		}

		// 一括切断ボタンは接続行の表の外なので compact にしない.
		ob_start();
		\VektorInc\AiConnectorCore\OAuth\OauthConnectionsPage::vk_ai_connector_core_render_profile_connections( get_userdata( $user_id ) );
		$html = ob_get_clean();
		$this->assertMatchesRegularExpression( '/<a class="button vk-ai-connector-core-revoke"[^>]*>Disconnect all of my connections<\/a>/', $html );
		$this->assertDoesNotMatchRegularExpression( '/<a class="button button-compact vk-ai-connector-core-revoke"[^>]*>Disconnect all of my connections<\/a>/', $html );
	}

	/**
	 * 旧 URL と切断後の戻り先を権限別に確かめる。
	 *
	 * @return void
	 */
	public function test_connections_redirect_targets() {
		global $pagenow;
		$old_pagenow = $pagenow;
		$old_get     = $_GET; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- テストのグローバル状態を退避する。
		$old_request = $_REQUEST; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- テストのグローバル状態を退避する。
		$this->make_die_and_redirect_throw();
		try {
			foreach ( array( 'administrator', 'editor' ) as $role ) {
				wp_set_current_user( self::factory()->user->create( array( 'role' => $role ) ) );
				foreach ( array( 'users.php', 'profile.php' ) as $page ) {
					foreach ( array( 'wp_admin_page_not_found', 'admin_page_access_denied' ) as $hook ) {
						$pagenow      = $page;
						$_GET['page'] = 'vk-ai-connector-core-connections';
						try {
							do_action( $hook );
							$this->fail( '転送される: ' . $hook );
						} catch ( RuntimeException $e ) {
							$this->assertSame( 'redirect:' . ( 'administrator' === $role ? admin_url( 'options-general.php?page=vk-ai-connector-core-connections' ) : \VektorInc\AiConnectorCore\Core::get_connections_url() ), $e->getMessage() );
						}
					}
				}
			}
			$pagenow = 'options-general.php';
			foreach ( array( 'wp_admin_page_not_found', 'admin_page_access_denied' ) as $hook ) {
				do_action( $hook );
			}
			$pagenow      = 'users.php';
			$_GET['page'] = 'unrelated';
			foreach ( array( 'wp_admin_page_not_found', 'admin_page_access_denied' ) as $hook ) {
				do_action( $hook );
			}
			$_REQUEST['return_screen'] = 'user-edit';
			$other_id                  = self::factory()->user->create( array( 'role' => 'author' ) );
			$this->assertSame( \VektorInc\AiConnectorCore\Core::get_connections_url(), \VektorInc\AiConnectorCore\OAuth\OauthConnectionsPage::vk_ai_connector_core_get_return_url( $other_id ) );
			wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
			$this->assertSame( admin_url( 'user-edit.php?user_id=' . $other_id . '#vk-ai-connector-core-connections' ), \VektorInc\AiConnectorCore\OAuth\OauthConnectionsPage::vk_ai_connector_core_get_return_url( $other_id ) );
			$_REQUEST['return_screen'] = 'profile';
			$this->assertSame( admin_url( 'profile.php#vk-ai-connector-core-connections' ), \VektorInc\AiConnectorCore\OAuth\OauthConnectionsPage::vk_ai_connector_core_get_return_url( get_current_user_id() ) );
			$_REQUEST['return_screen'] = 'https://evil.example/';
			$this->assertSame( \VektorInc\AiConnectorCore\Core::get_connections_url(), \VektorInc\AiConnectorCore\OAuth\OauthConnectionsPage::vk_ai_connector_core_get_return_url( get_current_user_id() ) );
		} finally {
			$pagenow  = $old_pagenow;
			$_GET     = $old_get;
			$_REQUEST = $old_request;
		}
	}

	/**
	 * 他人の接続を閲覧・切断できる権限を確認する。
	 *
	 * @return void
	 */
	public function test_profile_connections_permissions() {
		$author_id = self::factory()->user->create( array( 'role' => 'author' ) );
		$this->create_password( $author_id, 'Claude' );
		foreach ( array( 'editor', 'author' ) as $role ) {
			wp_set_current_user( self::factory()->user->create( array( 'role' => $role ) ) );
			ob_start();
			\VektorInc\AiConnectorCore\OAuth\OauthConnectionsPage::vk_ai_connector_core_render_profile_connections( get_userdata( $author_id ) );
			$this->assertSame( '', ob_get_clean() );
			$this->assertFalse( \VektorInc\AiConnectorCore\OAuth\OauthConnections::vk_ai_connector_core_can_manage_connections_of( $author_id ) );
		}
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		ob_start();
		\VektorInc\AiConnectorCore\OAuth\OauthConnectionsPage::vk_ai_connector_core_render_profile_connections( get_userdata( $author_id ) );
		$html = ob_get_clean();
		$this->assertStringContainsString( 'Claude', $html );
		$this->assertStringContainsString( 'return_screen=user-edit', $html );
		$this->assertStringNotContainsString( '<form', $html );
		$this->assertStringNotContainsString( 'vk_ai_connector_core_revoke_own_connections', $html );
	}

	/**
	 * プロフィール系の画面に出る AI の欄を、フック経由でまとめて取り出す.
	 *
	 * @param int $user_id 表示対象のユーザー ID.
	 * @return string 出力された HTML.
	 */
	private function render_profile_sections( $user_id ) {
		ob_start();
		do_action( get_current_user_id() === $user_id ? 'show_user_profile' : 'edit_user_profile', get_userdata( $user_id ) );
		return ob_get_clean();
	}

	/**
	 * 関数 \VektorInc\AiConnectorCore\OAuth\OauthConnections::vk_ai_connector_core_has_connections() のテスト.
	 *
	 * @return void
	 */
	public function test_vk_ai_connector_core_has_connections() {
		$test_cases = array(
			array(
				'test_condition_name' => '接続なし => false',
				'app_ids'             => array(),
				'expected'            => false,
			),
			array(
				'test_condition_name' => '手で作ったアプリケーションパスワードだけ => false',
				'app_ids'             => array( '' ),
				'expected'            => false,
			),
			array(
				'test_condition_name' => 'OAuth 接続が 1 件 => true',
				'app_ids'             => array( self::CLAUDE_ID ),
				'expected'            => true,
			),
			array(
				'test_condition_name' => '手で作ったものと OAuth 接続 => true',
				'app_ids'             => array( '', self::CLAUDE_ID ),
				'expected'            => true,
			),
		);
		foreach ( $test_cases as $case ) {
			$user_id = self::factory()->user->create( array( 'role' => 'author' ) );
			wp_set_current_user( $user_id );
			foreach ( $case['app_ids'] as $index => $app_id ) {
				$this->create_password( $user_id, 'AI ' . $index, $app_id );
			}
			$this->assertSame( $case['expected'], \VektorInc\AiConnectorCore\OAuth\OauthConnections::vk_ai_connector_core_has_connections( $user_id ), $case['test_condition_name'] );
		}
	}

	/**
	 * プロフィールとユーザー編集画面の AI の欄は、表示対象のユーザーの接続の有無で出し分ける.
	 *
	 * @return void
	 */
	public function test_profile_sections_by_connection_state() {
		$test_cases = array(
			array(
				'test_condition_name' => '未接続の本人 => 出さない',
				'viewer_role'         => 'author',
				'is_own'              => true,
				'viewer_apps'         => array(),
				'target_apps'         => array(),
				'expected'            => false,
			),
			array(
				'test_condition_name' => '管理者が未接続の他ユーザーを編集 => 出さない',
				'viewer_role'         => 'administrator',
				'is_own'              => false,
				'viewer_apps'         => array(),
				'target_apps'         => array(),
				'expected'            => false,
			),
			array(
				'test_condition_name' => '未接続の管理者本人 => 出さない',
				'viewer_role'         => 'administrator',
				'is_own'              => true,
				'viewer_apps'         => array(),
				'target_apps'         => array(),
				'expected'            => false,
			),
			array(
				'test_condition_name' => '手で作ったアプリケーションパスワードだけ => 出さない',
				'viewer_role'         => 'author',
				'is_own'              => true,
				'viewer_apps'         => array( '' ),
				'target_apps'         => array(),
				'expected'            => false,
			),
			array(
				'test_condition_name' => '本人の接続が 1 件 => 出す',
				'viewer_role'         => 'author',
				'is_own'              => true,
				'viewer_apps'         => array( self::CLAUDE_ID ),
				'target_apps'         => array(),
				'expected'            => true,
			),
			array(
				'test_condition_name' => '閲覧者は接続あり・対象は未接続 => 出さない',
				'viewer_role'         => 'administrator',
				'is_own'              => false,
				'viewer_apps'         => array( self::CLAUDE_ID ),
				'target_apps'         => array(),
				'expected'            => false,
			),
			array(
				'test_condition_name' => '閲覧者は未接続・対象は接続あり => 出す',
				'viewer_role'         => 'administrator',
				'is_own'              => false,
				'viewer_apps'         => array(),
				'target_apps'         => array( self::CLAUDE_ID ),
				'expected'            => true,
			),
		);
		foreach ( $test_cases as $case ) {
			// 閲覧者と対象を作り、それぞれの接続を用意する.
			$viewer_id = self::factory()->user->create( array( 'role' => $case['viewer_role'] ) );
			$target_id = $case['is_own'] ? $viewer_id : self::factory()->user->create( array( 'role' => 'author' ) );
			foreach ( $case['viewer_apps'] as $app_id ) {
				$this->create_password( $viewer_id, 'Viewer AI', $app_id );
			}
			foreach ( $case['target_apps'] as $app_id ) {
				$this->create_password( $target_id, 'Target AI', $app_id );
			}
			wp_set_current_user( $viewer_id );

			$html = $this->render_profile_sections( $target_id );
			$name = $case['test_condition_name'];
			if ( $case['expected'] ) {
				$this->assertStringContainsString( '<h2 id="vk-ai-connector-core-connections">', $html, $name );
				$this->assertStringContainsString( 'name="vk_ai_permissions_mode"', $html, $name );
			} else {
				$this->assertSame( '', $html, $name );
			}
		}
	}

	/**
	 * 最後の 1 件を切った直後は見出しとお知らせだけを出し、次の表示では何も出さない.
	 *
	 * @return void
	 */
	public function test_profile_sections_after_last_disconnect() {
		$test_cases = array(
			array(
				'test_condition_name' => '本人のプロフィールで最後の接続を切る',
				'viewer_role'         => 'author',
				'is_own'              => true,
			),
			array(
				'test_condition_name' => '管理者が他ユーザーの最後の接続を切る',
				'viewer_role'         => 'administrator',
				'is_own'              => false,
			),
		);
		$this->make_die_and_redirect_throw();
		foreach ( $test_cases as $case ) {
			$name      = $case['test_condition_name'];
			$viewer_id = self::factory()->user->create( array( 'role' => $case['viewer_role'] ) );
			$target_id = $case['is_own'] ? $viewer_id : self::factory()->user->create( array( 'role' => 'author' ) );
			$uuid      = $this->create_password( $target_id, 'Claude' );
			wp_set_current_user( $viewer_id );

			// 切断の送信を再現する.
			$_REQUEST = array(
				'user_id'       => $target_id,
				'uuid'          => $uuid,
				'return_screen' => $case['is_own'] ? 'profile' : 'user-edit',
				'_wpnonce'      => wp_create_nonce( 'vk_ai_connector_core_revoke_' . $uuid ),
			);
			try {
				\VektorInc\AiConnectorCore\OAuth\OauthConnectionsPage::vk_ai_connector_core_handle_revoke_connection();
				$this->fail( '切断処理後は転送される' );
			} catch ( RuntimeException $e ) {
				$this->assertStringContainsString( '#vk-ai-connector-core-connections', $e->getMessage(), $name );
			}
			$_REQUEST = array();

			$html = $this->render_profile_sections( $target_id );
			$this->assertStringContainsString( '<h2 id="vk-ai-connector-core-connections">', $html, $name );
			$this->assertStringContainsString( 'Disconnected Claude.', $html, $name );
			$this->assertStringNotContainsString( 'No AI is connected yet.', $html, $name );
			$this->assertStringNotContainsString( 'This user has no connected AI.', $html, $name );
			$this->assertStringNotContainsString( '<div class="vk-ai-connector-core-connections">', $html, $name );
			$this->assertStringNotContainsString( 'vk_ai_permissions', $html, $name );
			$this->assertSame( '', $this->render_profile_sections( $target_id ), $name . ': 2 回目の表示' );
		}
	}

	/**
	 * 切断の結果は、実際の戻り先の画面（画面の種類と対象ユーザーが一致する画面）だけで 1 回出る.
	 *
	 * @return void
	 */
	public function test_vk_ai_connector_core_connections_notice_by_destination() {
		$page       = \VektorInc\AiConnectorCore\OAuth\OauthConnectionsPage::class;
		$test_cases = array(
			array(
				'test_condition_name' => 'return_screen なし => 設定画面',
				'viewer_role'         => 'administrator',
				'is_own'              => false,
				'return_screen'       => null,
				'expected_screen'     => 'settings',
			),
			array(
				'test_condition_name' => 'return_screen が不正 => 設定画面',
				'viewer_role'         => 'administrator',
				'is_own'              => false,
				'return_screen'       => 'https://evil.example/',
				'expected_screen'     => 'settings',
			),
			array(
				'test_condition_name' => '他ユーザーの編集画面',
				'viewer_role'         => 'administrator',
				'is_own'              => false,
				'return_screen'       => 'user-edit',
				'expected_screen'     => 'user-edit',
			),
			array(
				'test_condition_name' => '自分の user-edit => プロフィール',
				'viewer_role'         => 'administrator',
				'is_own'              => true,
				'return_screen'       => 'user-edit',
				'expected_screen'     => 'profile',
			),
			array(
				'test_condition_name' => 'profile に別ユーザーの user_id => 自分のプロフィール',
				'viewer_role'         => 'administrator',
				'is_own'              => false,
				'return_screen'       => 'profile',
				'expected_screen'     => 'profile',
			),
			array(
				'test_condition_name' => '権限の無い user-edit => 自分のプロフィールに失敗が出る',
				'viewer_role'         => 'author',
				'is_own'              => false,
				'return_screen'       => 'user-edit',
				'expected_screen'     => 'profile',
			),
			array(
				'test_condition_name' => '接続画面を開けない人の return_screen なし => プロフィール',
				'viewer_role'         => 'author',
				'is_own'              => true,
				'return_screen'       => null,
				'expected_screen'     => 'profile',
			),
			array(
				'test_condition_name' => '接続画面を開けるが編集権限の無い人の user-edit => 接続画面に失敗が出る',
				'viewer_role'         => 'subscriber',
				'viewer_cap'          => 'manage_store_connections',
				'is_own'              => false,
				'return_screen'       => 'user-edit',
				'expected_screen'     => 'settings',
			),
		);
		$filter     = static function ( $caps ) {
			$caps[] = 'manage_store_connections';
			return $caps;
		};
		add_filter( 'vk_ai_connector_core_connections_page_capabilities', $filter );
		$this->make_die_and_redirect_throw();

		// 対象ではない、未接続のユーザー.
		$bystander_id = self::factory()->user->create( array( 'role' => 'author' ) );
		$old_request  = $_REQUEST; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- テストのグローバル状態を退避する。
		try {
			foreach ( $test_cases as $case ) {
				$name      = $case['test_condition_name'];
				$viewer_id = self::factory()->user->create( array( 'role' => $case['viewer_role'] ) );
				$target_id = $case['is_own'] ? $viewer_id : self::factory()->user->create( array( 'role' => 'author' ) );
				$uuid      = $this->create_password( $target_id, 'Claude' );
				wp_set_current_user( $viewer_id );
				if ( isset( $case['viewer_cap'] ) ) {
					wp_get_current_user()->add_cap( $case['viewer_cap'] );
				}

				// 切断の送信を再現する.
				$_REQUEST = array(
					'user_id'  => $target_id,
					'uuid'     => $uuid,
					'_wpnonce' => wp_create_nonce( 'vk_ai_connector_core_revoke_' . $uuid ),
				);
				if ( null !== $case['return_screen'] ) {
					$_REQUEST['return_screen'] = $case['return_screen'];
				}
				$location = '';
				try {
					$page::vk_ai_connector_core_handle_revoke_connection();
				} catch ( RuntimeException $e ) {
					$location = $e->getMessage();
				}
				$_REQUEST = array();

				$urls = array(
					'settings'  => \VektorInc\AiConnectorCore\Core::get_connections_url(),
					'profile'   => admin_url( 'profile.php#vk-ai-connector-core-connections' ),
					'user-edit' => admin_url( 'user-edit.php?user_id=' . $target_id . '#vk-ai-connector-core-connections' ),
				);
				$this->assertSame( 'redirect:' . $urls[ $case['expected_screen'] ], $location, $name . ': 行き先' );

				$saved = get_transient( 'vk_ai_connector_core_notice_' . $viewer_id );
				$this->assertIsArray( $saved, $name );
				$message = esc_html( $saved['message'] );

				// 画面ごとの描画。開けない画面は含めない.
				$screens = array(
					'profile' => function () use ( $viewer_id ) {
						return $this->render_profile_sections( $viewer_id );
					},
				);
				foreach ( array( $bystander_id, $target_id ) as $user_id ) {
					if ( $user_id !== $viewer_id && current_user_can( 'edit_user', $user_id ) ) {
						$screens[ $user_id === $target_id ? 'user-edit' : 'bystander' ] = function () use ( $user_id ) {
							return $this->render_profile_sections( $user_id );
						};
					}
				}
				if ( \VektorInc\AiConnectorCore\Core::can_access_connections_page() ) {
					$screens['settings'] = static function () use ( $page ) {
						ob_start();
						$page::vk_ai_connector_core_render_connections_page();
						return ob_get_clean();
					};
				}

				// 戻り先でない画面を先に開いても、お知らせは出ずに残る.
				foreach ( $screens as $screen => $render ) {
					if ( $screen !== $case['expected_screen'] ) {
						$this->assertStringNotContainsString( $message, $render(), $name . ': ' . $screen . ' には出ない' );
					}
				}
				$this->assertStringContainsString( $message, $screens[ $case['expected_screen'] ](), $name . ': 戻り先に出る' );
				$this->assertStringNotContainsString( $message, $screens[ $case['expected_screen'] ](), $name . ': 2 回目は出ない' );
			}
		} finally {
			$_REQUEST = $old_request;
			remove_filter( 'vk_ai_connector_core_connections_page_capabilities', $filter );
		}
	}

	/**
	 * 「AI に任せる操作」の変え方の案内は、接続の表があるときだけ出る.
	 *
	 * @return void
	 */
	public function test_connections_page_permissions_note_requires_connections() {
		$admin_id   = self::factory()->user->create( array( 'role' => 'administrator' ) );
		$test_cases = array(
			array(
				'test_condition_name' => '接続 0 件 => 出ない',
				'connections'         => 0,
				'expected'            => 0,
			),
			array(
				'test_condition_name' => '接続 1 件 => 出る',
				'connections'         => 1,
				'expected'            => 1,
			),
		);
		wp_set_current_user( $admin_id );
		foreach ( $test_cases as $case ) {
			if ( $case['connections'] ) {
				$this->create_password( $admin_id, 'Claude' );
			}
			ob_start();
			\VektorInc\AiConnectorCore\OAuth\OauthConnectionsPage::vk_ai_connector_core_render_connections_page();
			$html = ob_get_clean();
			$this->assertSame( $case['expected'], substr_count( $html, 'Entrusted operations are set per user' ), $case['test_condition_name'] );
		}
	}

	/**
	 * 欄が無い状態でプロフィールを更新しても、保存済みの「AI に任せる操作」は残る.
	 *
	 * @return void
	 */
	public function test_profile_update_without_fields_keeps_permissions() {
		$permissions = \VektorInc\AiConnectorCore\Permissions\AiPermissions::class;
		$test_cases  = array(
			array(
				'test_condition_name' => '本人の更新',
				'viewer_role'         => 'author',
				'is_own'              => true,
				'hook'                => 'personal_options_update',
			),
			array(
				'test_condition_name' => '管理者による他ユーザーの更新',
				'viewer_role'         => 'administrator',
				'is_own'              => false,
				'hook'                => 'edit_user_profile_update',
			),
		);
		foreach ( $test_cases as $case ) {
			$viewer_id = self::factory()->user->create( array( 'role' => $case['viewer_role'] ) );
			$target_id = $case['is_own'] ? $viewer_id : self::factory()->user->create( array( 'role' => 'author' ) );
			wp_set_current_user( $viewer_id );
			$permissions::save( $target_id, 'select', array( 'image' ) );
			$before = $permissions::get( $target_id );
			// WordPress 本体のメールアドレス確認が email を読むため、今の値を送る.
			$_POST = array(
				'email'   => wp_get_current_user()->user_email,
				'user_id' => $target_id,
			);
			do_action( $case['hook'], $target_id );
			$_POST = array();
			$this->assertSame( $before, $permissions::get( $target_id ), $case['test_condition_name'] );
		}
	}

	/**
	 * 指定ユーザーの接続取得では他人への権限を守る.
	 *
	 * @return void
	 */
	public function test_vk_ai_connector_core_get_connections_of() {
		$owner_id = self::factory()->user->create( array( 'role' => 'author' ) );
		$other_id = self::factory()->user->create( array( 'role' => 'author' ) );
		$this->create_password( $owner_id, 'Claude' );
		$this->create_password( $owner_id, 'Manual', '' );
		wp_set_current_user( $other_id );
		$this->assertSame( array(), \VektorInc\AiConnectorCore\OAuth\OauthConnections::vk_ai_connector_core_get_connections_of( $owner_id ) );
		wp_set_current_user( $owner_id );
		$this->assertCount( 1, \VektorInc\AiConnectorCore\OAuth\OauthConnections::vk_ai_connector_core_get_connections_of( $owner_id ) );
	}

	/**
	 * 設定画面とプロフィール画面のアセットを確かめる.
	 *
	 * @return void
	 */
	public function test_connections_assets_by_screen() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		foreach ( array( 'profile.php', 'user-edit.php', 'settings_page_vk-ai-connector-core-connections' ) as $screen ) {
			wp_dequeue_style( 'vk-ai-connector-core-connections' );
			wp_dequeue_script( 'vk-ai-connector-core-connections' );
			wp_dequeue_script( 'vk-ai-connector-core-diagnostics' );
			\VektorInc\AiConnectorCore\OAuth\OauthConnectionsPage::vk_ai_connector_core_enqueue_connections_assets( $screen );
			\VektorInc\AiConnectorCore\Diagnostics\DiagnosticsSection::vk_ai_connector_core_enqueue_diagnostics_assets( $screen );
			$this->assertTrue( wp_style_is( 'vk-ai-connector-core-connections', 'enqueued' ) );
			$this->assertTrue( wp_script_is( 'vk-ai-connector-core-connections', 'enqueued' ) );
			$this->assertSame( 'settings_page_vk-ai-connector-core-connections' === $screen, wp_script_is( 'vk-ai-connector-core-diagnostics', 'enqueued' ) );
		}
	}

	/**
	 * 一般ユーザーは設定画面を表示できない.
	 *
	 * @return void
	 */
	public function test_connections_page_requires_administrator() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'author' ) ) );
		$this->make_die_and_redirect_throw();
		$this->expectException( RuntimeException::class );
		$this->expectExceptionMessage( 'die:You are not allowed to access this page.' );
		\VektorInc\AiConnectorCore\OAuth\OauthConnectionsPage::vk_ai_connector_core_render_connections_page();
	}

	/**
	 * 関数 \VektorInc\AiConnectorCore\OAuth\OauthConnectionsPage::vk_ai_connector_core_get_connections_page_warnings() のテスト.
	 *
	 * @return void
	 */
	public function test_vk_ai_connector_core_get_connections_page_warnings() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'author' ) ) );
		add_filter( 'wp_is_application_passwords_available', '__return_true' );
		$this->set_permalink_structure( '/%postname%/' );
		$this->assertSame( array(), \VektorInc\AiConnectorCore\OAuth\OauthConnectionsPage::vk_ai_connector_core_get_connections_page_warnings(), '使えて、パーマリンクも設定済み => 注意なし' );

		// 設定画面では管理者にパーマリンク設定へのリンクを出す.
		$this->set_permalink_structure( '' );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$warnings = \VektorInc\AiConnectorCore\OAuth\OauthConnectionsPage::vk_ai_connector_core_get_connections_page_warnings();
		$this->assertCount( 1, $warnings );
		$this->assertStringContainsString( 'options-permalink.php', $warnings[0]['message'] );

		// アプリケーションパスワードが使えない.
		add_filter( 'wp_is_application_passwords_available', '__return_false', 20 );
		$warnings = \VektorInc\AiConnectorCore\OAuth\OauthConnectionsPage::vk_ai_connector_core_get_connections_page_warnings();
		$this->assertCount( 2, $warnings, '使えない設定でも注意が出る' );
		$this->assertSame( 'error', $warnings[0]['type'], 'つなげない理由はエラー' );
	}

	/**
	 * OAuth の issuer は home_url() と同じで、末尾のスラッシュを付けない.
	 *
	 * @return void
	 */
	public function test_get_oauth_issuer() {
		$filter = static function () {
			return 'https://example.com/ai-connect/';
		};
		add_filter( 'home_url', $filter );
		$this->assertSame( 'https://example.com/ai-connect', \VektorInc\AiConnectorCore\OAuth\OauthConnectionsPage::vk_ai_connector_core_get_oauth_issuer(), 'サブディレクトリでも末尾のスラッシュを外して返す' );
		remove_filter( 'home_url', $filter );
	}

	/**
	 * OAuth の issuer にパスがあるかの判定.
	 *
	 * @return void
	 */
	public function test_issuer_has_path() {
		$this->assertFalse( \VektorInc\AiConnectorCore\OAuth\OauthConnectionsPage::vk_ai_connector_core_issuer_has_path( 'https://example.com' ), 'パスなし' );
		$this->assertFalse( \VektorInc\AiConnectorCore\OAuth\OauthConnectionsPage::vk_ai_connector_core_issuer_has_path( 'https://example.com/' ), 'スラッシュだけはパスなし' );
		$this->assertTrue( \VektorInc\AiConnectorCore\OAuth\OauthConnectionsPage::vk_ai_connector_core_issuer_has_path( 'https://example.com/ai-connect' ), 'パスあり' );
		$this->assertTrue( \VektorInc\AiConnectorCore\OAuth\OauthConnectionsPage::vk_ai_connector_core_issuer_has_path( 'https://example.com/a/b/' ), '深いパスあり' );
		$this->assertFalse( \VektorInc\AiConnectorCore\OAuth\OauthConnectionsPage::vk_ai_connector_core_issuer_has_path( '' ), '空は無し' );
	}

	/**
	 * AI に貼るメッセージ: サブディレクトリでない場合は、認証情報の行を足さない.
	 *
	 * @return void
	 */
	public function test_build_connect_message_without_subdirectory() {
		$message = \VektorInc\AiConnectorCore\OAuth\OauthConnectionsPage::vk_ai_connector_core_build_connect_message( 'My Site', 'https://example.com/wp-json/mcp/mcp-oauth-server', 'https://example.com' );
		$lines   = explode( "\n", $message );

		$this->assertCount( 4, $lines, 'サブディレクトリでなければ 4 行' );
		$this->assertStringContainsString( '"My Site"', $lines[0], 'サイト名を入れる' );
		$this->assertStringContainsString( 'https://example.com/wp-json/mcp/mcp-oauth-server', $lines[1], '窓口のアドレスを入れる' );
		$this->assertStringContainsString( 'OAuth', $lines[2], '認証は OAuth と伝える' );
		$this->assertStringContainsString( 'not browser operation', $lines[3], 'ブラウザ操作でなく道具を使うよう伝える' );
		$this->assertStringNotContainsString( 'oauth-authorization-server', $message, '認証情報の場所は出さない' );
	}

	/**
	 * AI に貼るメッセージ: サブディレクトリの場合は、認証情報の場所を指定する行を足す.
	 *
	 * @return void
	 */
	public function test_build_connect_message_with_subdirectory() {
		$message = \VektorInc\AiConnectorCore\OAuth\OauthConnectionsPage::vk_ai_connector_core_build_connect_message( 'My Site', 'https://example.com/ai-connect/wp-json/mcp/mcp-oauth-server', 'https://example.com/ai-connect' );
		$lines   = explode( "\n", $message );

		$this->assertCount( 5, $lines, 'サブディレクトリなら 5 行' );
		$this->assertStringContainsString( 'https://example.com/ai-connect/.well-known/oauth-authorization-server', $lines[4], 'issuer 配下の認証情報の場所を指定する' );
		$this->assertStringContainsString( 'oauth.authServerMetadataUrl', $lines[4], 'Claude Code の設定名も伝える' );
	}

	/**
	 * 画面に、メッセージの欄とコピーボタン（コピー元つき）が出る.
	 *
	 * @return void
	 */
	public function test_render_connections_page_has_message_and_copy_targets() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		update_option( 'blogname', 'Test & "Site" <b>' );

		ob_start();
		\VektorInc\AiConnectorCore\OAuth\OauthConnectionsPage::vk_ai_connector_core_render_connections_page();
		$html = ob_get_clean();

		$this->assertStringContainsString( '<h1>VK AI Connector</h1>', $html );
		$this->assertStringContainsString( '<textarea id="vk-ai-connector-core-message"', $html, 'メッセージの欄がある' );
		$this->assertStringContainsString( 'readonly', $html, '読み取り専用' );
		$this->assertStringContainsString( 'Test &amp; &quot;Site&quot; &lt;b&gt;', $html, '引用符と < を含むサイト名が、無害化されて入る' );
		$this->assertStringNotContainsString( '<b>', $html, 'サイト名のタグが、そのまま出ない' );
		// 管理者には、接続の診断のコピー欄（コピーボタン 1 つ）も出る。接続のコピーボタン 3 つ（メッセージ・ChatGPT 用アドレス・Claude 用アドレス）に、診断の 1 つを足した数.
		$this->assertSame( 4, substr_count( $html, 'aria-describedby=' ), 'コピーボタンごとに、コピー元を結ぶ' );
		$this->assertStringContainsString( 'data-target="vk-ai-connector-core-message"', $html, 'メッセージのコピーボタン' );
		$this->assertStringContainsString( 'data-target="vk-ai-connector-core-address"', $html, 'Claude のアプリのアドレスのコピーボタン' );
		$this->assertStringContainsString( 'data-target="vk-ai-connector-core-address-chatgpt"', $html, 'ChatGPT のアプリのアドレスのコピーボタン' );
		$this->assertSame( 1, substr_count( $html, 'id="vk-ai-connector-core-address"' ), 'Claude のアプリのアドレス欄の id は 1 つ' );
		$this->assertSame( 1, substr_count( $html, 'id="vk-ai-connector-core-address-chatgpt"' ), 'ChatGPT のアプリのアドレス欄の id は 1 つ' );
		$this->assertSame( 2, substr_count( $html, 'value="' . esc_url( \VektorInc\AiConnectorCore\OAuth\OauthConnectionsPage::vk_ai_connector_core_get_connect_address() ) . '"' ), 'アドレス欄の中身は 2 つとも同じアドレス' );
		// 読み上げ領域は、コピーのボタンごとに 4 つ（診断のコピーボタンを含む）と、診断のまとめの 1 つ.
		$this->assertSame( 5, substr_count( $html, 'role="status"' ), '読み上げ領域がボタンごとにある' );
		// ChatGPT のアプリへの追加手順が出る.
		$this->assertStringContainsString( 'ChatGPT (web and app)', $html, 'ChatGPT（ウェブ版・アプリ）の見出し' );
		$this->assertStringContainsString( 'Add custom MCP server', $html, 'ChatGPT のアプリの追加手順' );
	}

	/**
	 * 「AI をつなぐ」の見出しが、ChatGPT（ウェブ版・アプリ）・Claude（ウェブ版・アプリ）・Claude Code など・接続後の順に出て、アドレス欄が 2 つのアプリの節にある.
	 *
	 * @return void
	 */
	public function test_render_connections_page_section_order_and_address_fields() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );

		ob_start();
		\VektorInc\AiConnectorCore\OAuth\OauthConnectionsPage::vk_ai_connector_core_render_connections_page();
		$html = ob_get_clean();

		// 4 つの見出しの位置を取り、順に並ぶことを確かめる.
		$headings  = array( 'ChatGPT (web and app)', 'Claude (web and app)', 'Claude Code, Codex and similar AI', 'After connecting' );
		$positions = array();
		foreach ( $headings as $heading ) {
			$position = strpos( $html, '<h3>' . $heading . '</h3>' );
			$this->assertNotFalse( $position, $heading . ' の見出しがある' );
			$positions[] = $position;
		}
		$sorted = $positions;
		sort( $sorted );
		$this->assertSame( $sorted, $positions, '見出しが ChatGPT（ウェブ版・アプリ）・Claude（ウェブ版・アプリ）・Claude Code など・接続後の順' );

		// 各アドレス欄が、それぞれのアプリの節の中（次の見出しより前）にある.
		$chatgpt_field = strpos( $html, 'id="vk-ai-connector-core-address-chatgpt"' );
		$claude_field  = strpos( $html, 'id="vk-ai-connector-core-address"' );
		$this->assertGreaterThan( $positions[0], $chatgpt_field, 'ChatGPT のアドレス欄は ChatGPT の見出しより後' );
		$this->assertLessThan( $positions[1], $chatgpt_field, 'ChatGPT のアドレス欄は Claude の見出しより前' );
		$this->assertGreaterThan( $positions[1], $claude_field, 'Claude のアドレス欄は Claude の見出しより後' );
		$this->assertLessThan( $positions[2], $claude_field, 'Claude のアドレス欄は Claude Code などの見出しより前' );
		$this->assertStringContainsString( 'add this address as a custom MCP server', $html, 'ChatGPT の説明文が、この節のアドレス欄を指す' );

		// アプリごとに、アドレス欄・小見出し・手順のリストの順に並び、リストの種類が手順の性質に合う.
		$test_cases = array(
			array(
				'test_condition_name' => 'ChatGPT は順番に進める手順 => 番号付きリスト',
				'start'               => $chatgpt_field,
				'end'                 => $positions[1],
				'expected'            => '<ol class="ol-decimal vk-ai-connector-core-steps">',
			),
			array(
				'test_condition_name' => 'Claude はアカウントの種類ごとの手順 => 番号なしリスト',
				'start'               => $claude_field,
				'end'                 => $positions[2],
				'expected'            => '<ul class="ul-disc vk-ai-connector-core-steps">',
			),
		);
		foreach ( $test_cases as $case ) {
			$section = substr( $html, $case['start'], $case['end'] - $case['start'] );
			$this->assertMatchesRegularExpression( '#>How to connect</h4>\s*' . preg_quote( $case['expected'], '#' ) . '#', $section, $case['test_condition_name'] );
			$this->assertSame( 1, substr_count( $section, 'vk-ai-connector-core-steps"' ), $case['test_condition_name'] . '（手順のリストは 1 つ）' );
		}

		// 境界値: Claude Code などの節には手順の小見出しを出さない.
		$this->assertStringNotContainsString( 'How to connect', substr( $html, $positions[2] ), 'Claude Code など以降の節には小見出しが無い' );
		$this->assertStringNotContainsString( 'The AI in a chat', $html, '誤解を招く説明文を出さない' );
	}
	/**
	 * 接続画面のアクセス能力はログイン利用者とフィルターに追従する。
	 *
	 * @return void
	 */
	public function test_can_access_connections_page() {
		$filter_name = 'vk_ai_connector_core_connections_page_capabilities';
		$admin_id    = self::factory()->user->create( array( 'role' => 'administrator' ) );
		$store_id    = self::factory()->user->create( array( 'role' => 'subscriber' ) );
		get_userdata( $store_id )->add_cap( 'manage_store_connections' );
		$filter = static function ( $caps ) {
			$caps[] = 'manage_store_connections';
			return $caps;
		};
		$second = static function ( $caps ) {
			$caps[] = 'another_connection_cap';
			return $caps;
		};

		// 既定の権限を確認する.
		foreach ( array( 'editor', 'author', 'subscriber' ) as $role ) {
			wp_set_current_user( self::factory()->user->create( array( 'role' => $role ) ) );
			$this->assertFalse( \VektorInc\AiConnectorCore\Core::can_access_connections_page(), $role );
		}
		wp_set_current_user( 0 );
		$anonymous = static function ( $caps ) {
			$caps[] = 'exist';
			return $caps;
		};
		add_filter( $filter_name, $anonymous );
		try {
			$this->assertTrue( current_user_can( 'exist' ), '未ログインでも exist は成立する' ); // phpcs:ignore WordPress.WP.Capabilities.Unknown -- WordPress が特別扱いする能力の判定を検証する。
			$this->assertFalse( \VektorInc\AiConnectorCore\Core::can_access_connections_page(), 'exist を許可しても未ログインは拒否する' );
		} finally {
			remove_filter( $filter_name, $anonymous );
		}
		wp_set_current_user( $admin_id );
		$this->assertTrue( \VektorInc\AiConnectorCore\Core::can_access_connections_page() );

		// 不正値や管理者能力の削除から許可を広げない.
		foreach ( array( null, 'read', array( '', ' ', false, 1, array( 'read' ) ), array() ) as $value ) {
			$invalid = static function () use ( $value ) {
				return $value;
			};
			add_filter( $filter_name, $invalid );
			try {
				wp_set_current_user( $store_id );
				$this->assertFalse( \VektorInc\AiConnectorCore\Core::can_access_connections_page() );
				wp_set_current_user( $admin_id );
				$this->assertTrue( \VektorInc\AiConnectorCore\Core::can_access_connections_page() );
			} finally {
				remove_filter( $filter_name, $invalid );
			}
		}

		add_filter( $filter_name, $filter );
		add_filter( $filter_name, $second, 20 );
		try {
			wp_set_current_user( $store_id );
			$this->assertSame( 'profile.php', \VektorInc\AiConnectorCore\OAuth\ConnectionsPageAccess::get_parent_slug() );
			$this->assertTrue( \VektorInc\AiConnectorCore\Core::can_access_connections_page() );
			$this->assertSame( 'manage_store_connections', \VektorInc\AiConnectorCore\OAuth\ConnectionsPageAccess::get_capability() );
			$this->assertSame( admin_url( 'profile.php?page=vk-ai-connector-core-connections' ), \VektorInc\AiConnectorCore\Core::get_connections_url() );
			wp_set_current_user( self::factory()->user->create( array( 'role' => 'author' ) ) );
			$this->assertFalse( \VektorInc\AiConnectorCore\Core::can_access_connections_page() );
			wp_get_current_user()->add_cap( 'another_connection_cap' );
			$this->assertTrue( \VektorInc\AiConnectorCore\Core::can_access_connections_page() );
			wp_set_current_user( 0 );
			$this->assertFalse( \VektorInc\AiConnectorCore\Core::can_access_connections_page() );
			wp_set_current_user( $admin_id );
			$this->assertSame( 'options-general.php', \VektorInc\AiConnectorCore\OAuth\ConnectionsPageAccess::get_parent_slug() );
			$this->assertTrue( \VektorInc\AiConnectorCore\Core::can_access_connections_page() );
		} finally {
			remove_filter( $filter_name, $filter );
			remove_filter( $filter_name, $second, 20 );
		}
		wp_set_current_user( $store_id );
		$this->assertSame( admin_url( 'profile.php#vk-ai-connector-core-connections' ), \VektorInc\AiConnectorCore\Core::get_connections_url() );
	}

	/**
	 * 追加能力の利用者のメニュー・表示・診断権限を確認する。
	 *
	 * @return void
	 */
	public function test_connections_page_custom_capability() {
		global $submenu, $menu, $_registered_pages, $_parent_pages, $_wp_submenu_nopriv, $pagenow, $plugin_page;
		$names            = array( 'submenu', 'menu', '_registered_pages', '_parent_pages', '_wp_submenu_nopriv', 'pagenow', 'plugin_page', 'admin_page_hooks', '_wp_real_parent_file', '_GET', '_POST', '_REQUEST' );
		$diagnostics_data = wp_scripts()->get_data( 'vk-ai-connector-core-diagnostics', 'data' );
		$insecure_address = static function () {
			return 'http://store.example/wp-json/mcp/mcp-oauth-server';
		};
		$saved            = array();
		foreach ( $names as $name ) {
			$saved[ $name ] = $GLOBALS[ $name ] ?? null;
		}
		$filter = static function ( $caps ) {
			$caps[] = 'manage_store_connections';
			return $caps;
		};
		add_filter( 'vk_ai_connector_core_connections_page_capabilities', $filter );
		try {
			$user_id = self::factory()->user->create( array( 'role' => 'subscriber' ) );
			wp_set_current_user( $user_id );
			wp_get_current_user()->add_cap( 'manage_store_connections' );
			$submenu                     = array();
			$menu                        = array();
			$_registered_pages           = array();
			$_parent_pages               = array();
			$_wp_submenu_nopriv          = array();
			$GLOBALS['admin_page_hooks'] = array();
			\VektorInc\AiConnectorCore\OAuth\OauthConnectionsPage::vk_ai_connector_core_register_connections_page();
			$this->assertArrayNotHasKey( 'options-general.php', $submenu );
			$this->assertSame( 'manage_store_connections', $submenu['profile.php'][0][1] );
			$pagenow     = 'profile.php';
			$plugin_page = 'vk-ai-connector-core-connections';
			$this->assertTrue( user_can_access_admin_page() );
			$pagenow     = 'options-general.php';
			$plugin_page = '';
			$this->assertFalse( user_can_access_admin_page() );
			$this->make_die_and_redirect_throw();
			$pagenow      = 'profile.php';
			$_GET['page'] = 'vk-ai-connector-core-connections';
			$this->assertNull( \VektorInc\AiConnectorCore\OAuth\OauthConnectionsPage::vk_ai_connector_core_redirect_legacy_page(), '許可済みの本人のプロフィール画面は転送されない' );
			unset( $_GET['page'] );

			// 接続が無いプロフィールには、追加能力の利用者にも欄を出さない.
			ob_start();
			\VektorInc\AiConnectorCore\OAuth\OauthConnectionsPage::vk_ai_connector_core_render_profile_connections( wp_get_current_user() );
			$this->assertSame( '', ob_get_clean() );

			// ユーザー列と本人の変更導線を別々に検証する.
			$this->create_password( $user_id, 'Store AI' );
			$other_id   = self::factory()->user->create( array( 'role' => 'author' ) );
			$other_uuid = $this->create_password( $other_id, 'Private Other AI' );
			$_POST      = array(
				'user_id'  => $other_id,
				'uuid'     => $other_uuid,
				'_wpnonce' => wp_create_nonce( 'vk_ai_connector_core_revoke_' . $other_uuid ),
			);
			$_REQUEST   = $_POST;
			try {
				\VektorInc\AiConnectorCore\OAuth\OauthConnectionsPage::vk_ai_connector_core_handle_revoke_connection();
				$this->fail( '切断処理後は転送される' );
			} catch ( RuntimeException $e ) {
				$this->assertSame( 'redirect:' . \VektorInc\AiConnectorCore\Core::get_connections_url(), $e->getMessage() );
			}
			$this->assertNotNull( WP_Application_Passwords::get_user_application_password( $other_id, $other_uuid ), '他人の接続は残る' );
			update_option( 'permalink_structure', '' );
			add_filter( 'rest_url', $insecure_address );
			foreach ( array( false, true ) as $edit_users ) {
				if ( $edit_users ) {
					wp_get_current_user()->add_cap( 'edit_users' );
				}
				ob_start();
				\VektorInc\AiConnectorCore\OAuth\OauthConnectionsPage::vk_ai_connector_core_render_connections_page();
				$html = ob_get_clean();
				if ( $edit_users ) {
					$this->assertStringContainsString( '>User</th>', $html );
					$this->assertStringContainsString( 'Entrusted operations are set per user', $html );
					$this->assertStringNotContainsString( 'Entrusted operations apply to every AI you connect.', $html );
				} else {
					$this->assertStringNotContainsString( '>User</th>', $html );
					$this->assertStringNotContainsString( 'Private Other AI', $html );
					$this->assertStringContainsString( 'Entrusted operations apply to every AI you connect.', $html );
				}
				$this->assertStringContainsString( 'data-label="Operations entrusted to AI"', $html );
				$this->assertStringContainsString( 'profile.php#vk-ai-connector-core-connections', $html );
				$this->assertStringContainsString( '>Change</a>', $html );
				$this->assertStringContainsString( 'Please ask the site administrator to check.', $html );
				$this->assertStringContainsString( 'This site is not served over HTTPS, so the connection is not encrypted.', $html );
				$this->assertStringNotContainsString( 'Unless you are only trying it on your own computer', $html );
				foreach ( array( 'options-permalink.php', 'vk-ai-connector-core-warnings-link', 'id="vk-ai-connector-core-diagnose-run"', 'id="vk-ai-connector-core-diagnose-last"' ) as $hidden ) {
					$this->assertStringNotContainsString( $hidden, $html );
				}
			}
			// 本体が list_users の利用者に設定する親の対応で登録する.
			wp_get_current_user()->add_cap( 'list_users' );
			$GLOBALS['_wp_real_parent_file']['profile.php'] = 'users.php';
			$GLOBALS['admin_page_hooks']['users.php']       = 'users';
			\VektorInc\AiConnectorCore\OAuth\OauthConnectionsPage::vk_ai_connector_core_register_connections_page();
			$this->assertSame( 'manage_store_connections', $submenu['users.php'][0][1] );
			$this->assertArrayHasKey( 'users_page_vk-ai-connector-core-connections', $_registered_pages );
			$pagenow     = 'users.php';
			$plugin_page = 'vk-ai-connector-core-connections';
			$this->assertTrue( user_can_access_admin_page() );
			$this->assertFalse( \VektorInc\AiConnectorCore\Diagnostics\DiagnosticsRest::vk_ai_connector_core_can_run_diagnostics() );
			$request = new WP_REST_Request( 'POST', '/vk-ai-connector-core/v1/diagnostics/evaluate' );
			$request->set_param( 'observations', array( 'endpoint' => array( 'status' => 200 ) ) );
			$this->assertSame( 403, rest_get_server()->dispatch( $request )->get_status() );
			$hook = get_plugin_page_hookname( 'vk-ai-connector-core-connections', 'profile.php' );
			wp_dequeue_script( 'vk-ai-connector-core-connections' );
			\VektorInc\AiConnectorCore\OAuth\OauthConnectionsPage::vk_ai_connector_core_enqueue_connections_assets( $hook );
			$this->assertTrue( wp_script_is( 'vk-ai-connector-core-connections', 'enqueued' ) );
			wp_dequeue_script( 'vk-ai-connector-core-diagnostics' );
			wp_scripts()->add_data( 'vk-ai-connector-core-diagnostics', 'data', '' );
			\VektorInc\AiConnectorCore\Diagnostics\DiagnosticsSection::vk_ai_connector_core_enqueue_diagnostics_assets( $hook );
			$this->assertEmpty( wp_scripts()->get_data( 'vk-ai-connector-core-diagnostics', 'data' ) );
			$this->assertFalse( wp_script_is( 'vk-ai-connector-core-diagnostics', 'enqueued' ) );
		} finally {
			remove_filter( 'vk_ai_connector_core_connections_page_capabilities', $filter );
			unset( $_GET['page'] );
			remove_filter( 'rest_url', $insecure_address );
			wp_scripts()->add_data( 'vk-ai-connector-core-diagnostics', 'data', $diagnostics_data );
			foreach ( $saved as $name => $value ) {
				$GLOBALS[ $name ] = $value;
			}
		}
		// フィルターを外すと表示の入口も拒否する.
		$this->make_die_and_redirect_throw();
		$this->expectException( RuntimeException::class );
		$this->expectExceptionMessage( 'die:You are not allowed to access this page.' );
		\VektorInc\AiConnectorCore\OAuth\OauthConnectionsPage::vk_ai_connector_core_render_connections_page();
	}
}
