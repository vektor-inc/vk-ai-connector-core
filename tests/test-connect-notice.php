<?php
/**
 * クラス OAuth\ConnectNotice のテスト.
 *
 * @package vk-ai-connector-core
 */

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped,WordPress.Security.NonceVerification.Missing,WordPress.Security.NonceVerification.Recommended -- テストでは、例外の文を画面に出さず、検知のためだけに使う。nonce の有無を変えた送信を再現するため.

use VektorInc\AiConnectorCore\OAuth\ConnectNotice;
use VektorInc\AiConnectorCore\OAuth\OauthConnections;

/**
 * 接続を促すお知らせの表示条件・「今は接続しない」・切断時の印のテスト.
 */
class ConnectNoticeTest extends WP_UnitTestCase {

	/**
	 * OAuth 接続の app_id.
	 *
	 * @var string
	 */
	const CLAUDE_ID = 'https://claude.ai/oauth/claude-code-client-metadata';

	/**
	 * アプリケーションパスワードが使える状態にし、画面とパーマリンクを初期化する.
	 *
	 * @return void
	 */
	public function set_up() {
		parent::set_up();
		add_filter( 'wp_is_application_passwords_available', '__return_true' );
		update_option( 'permalink_structure', '/%postname%/' );
	}

	/**
	 * 各テストのあとに、送信値・画面・フィルターを元に戻す.
	 *
	 * @return void
	 */
	public function tear_down() {
		$_POST    = array();
		$_REQUEST = array();
		unset( $GLOBALS['current_screen'] );
		remove_all_filters( 'vk_ai_connector_core_connections_page_capabilities' );
		wp_set_current_user( 0 );
		parent::tear_down();
	}

	/**
	 * アプリケーションパスワードを作って、その UUID を返す.
	 *
	 * @param int    $user_id 持ち主のユーザー ID.
	 * @param string $app_id  app_id（空なら手で作ったもの）.
	 * @return string UUID.
	 */
	private function create_password( $user_id, $app_id = self::CLAUDE_ID ) {
		$result = WP_Application_Passwords::create_new_application_password(
			$user_id,
			array(
				'name'   => 'test-' . wp_generate_password( 6, false ),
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
	 * お知らせを出力して、その HTML を返す.
	 *
	 * @return string HTML.
	 */
	private function get_rendered_notice() {
		ob_start();
		ConnectNotice::render();
		return (string) ob_get_clean();
	}

	/**
	 * 関数 ConnectNotice::should_show() のテスト.
	 *
	 * @return void
	 */
	public function test_should_show() {
		// テストの配列.
		$test_cases = array(
			array(
				'test_condition_name' => '接続 0 件・ダッシュボード => 出る',
				'conditions'          => array(),
				'expected'            => true,
			),
			array(
				'test_condition_name' => '接続 0 件・プラグイン一覧 => 出る',
				'conditions'          => array( 'screen' => 'plugins' ),
				'expected'            => true,
			),
			array(
				'test_condition_name' => 'https の接続が 1 件ある => 出ない',
				'conditions'          => array( 'own_connections' => 1 ),
				'expected'            => false,
			),
			array(
				'test_condition_name' => '手で作ったアプリケーションパスワードだけある => 出る',
				'conditions'          => array( 'own_manual_passwords' => 1 ),
				'expected'            => true,
			),
			array(
				'test_condition_name' => '他の管理者だけが接続している（本人は 0 件） => 出る',
				'conditions'          => array( 'other_connections' => 1 ),
				'expected'            => true,
			),
			array(
				'test_condition_name' => '追加された能力だけを持つ利用者 => 出る',
				'conditions'          => array(
					'role'       => 'editor',
					'extra_caps' => array( 'edit_posts' ),
				),
				'expected'            => true,
			),
			array(
				'test_condition_name' => '接続画面を開く権限が無い利用者 => 出ない',
				'conditions'          => array( 'role' => 'editor' ),
				'expected'            => false,
			),
			array(
				'test_condition_name' => '未ログイン => 出ない',
				'conditions'          => array( 'logged_in' => false ),
				'expected'            => false,
			),
			array(
				'test_condition_name' => '接続画面 => 出ない',
				'conditions'          => array( 'screen' => 'settings_page_vk-ai-connector-core' ),
				'expected'            => false,
			),
			array(
				'test_condition_name' => 'プロフィール => 出ない',
				'conditions'          => array( 'screen' => 'profile' ),
				'expected'            => false,
			),
			array(
				'test_condition_name' => '投稿の編集画面 => 出ない',
				'conditions'          => array( 'screen' => 'post' ),
				'expected'            => false,
			),
			array(
				'test_condition_name' => '投稿一覧 => 出ない',
				'conditions'          => array( 'screen' => 'edit-post' ),
				'expected'            => false,
			),
			array(
				'test_condition_name' => 'ネットワーク管理のダッシュボード => 出ない',
				'conditions'          => array( 'screen' => 'dashboard-network' ),
				'expected'            => false,
			),
			array(
				'test_condition_name' => '画面が決まっていない => 出ない',
				'conditions'          => array( 'screen' => '' ),
				'expected'            => false,
			),
			array(
				'test_condition_name' => '「今は接続しない」の印がある => 出ない',
				'conditions'          => array( 'dismissed' => true ),
				'expected'            => false,
			),
			array(
				'test_condition_name' => 'サイト全体でアプリケーションパスワードが使えない => 出ない',
				'conditions'          => array( 'app_passwords_blocked' => 'wp_is_application_passwords_available' ),
				'expected'            => false,
			),
			array(
				'test_condition_name' => '本人だけアプリケーションパスワードが使えない => 出ない',
				'conditions'          => array( 'app_passwords_blocked' => 'wp_is_application_passwords_available_for_user' ),
				'expected'            => false,
			),
			array(
				'test_condition_name' => 'パーマリンクが「基本」 => 出る',
				'conditions'          => array( 'permalink_structure' => '' ),
				'expected'            => true,
			),
		);

		foreach ( $test_cases as $case ) {
			$this->reset_state();
			$conditions = $case['conditions'];

			// 利用者を用意する.
			if ( ! empty( $conditions['extra_caps'] ) ) {
				$caps = $conditions['extra_caps'];
				add_filter(
					'vk_ai_connector_core_connections_page_capabilities',
					static function ( $capabilities ) use ( $caps ) {
						return array_merge( $capabilities, $caps );
					}
				);
			}
			$user_id = self::factory()->user->create( array( 'role' => isset( $conditions['role'] ) ? $conditions['role'] : 'administrator' ) );
			if ( ! isset( $conditions['logged_in'] ) || $conditions['logged_in'] ) {
				wp_set_current_user( $user_id );
			}

			// 接続・パスワード・印を用意する.
			for ( $i = 0; $i < ( isset( $conditions['own_connections'] ) ? $conditions['own_connections'] : 0 ); $i++ ) {
				$this->create_password( $user_id );
			}
			for ( $i = 0; $i < ( isset( $conditions['own_manual_passwords'] ) ? $conditions['own_manual_passwords'] : 0 ); $i++ ) {
				$this->create_password( $user_id, '' );
			}
			if ( ! empty( $conditions['other_connections'] ) ) {
				$this->create_password( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
			}
			if ( ! empty( $conditions['dismissed'] ) ) {
				ConnectNotice::mark_dismissed( $user_id );
			}
			if ( isset( $conditions['permalink_structure'] ) ) {
				update_option( 'permalink_structure', $conditions['permalink_structure'] );
			}
			if ( ! empty( $conditions['app_passwords_blocked'] ) ) {
				add_filter( $conditions['app_passwords_blocked'], '__return_false' );
			}

			// 画面を決める.
			$screen = isset( $conditions['screen'] ) ? $conditions['screen'] : 'dashboard';
			if ( '' !== $screen ) {
				set_current_screen( $screen );
			}

			$this->assertSame( $case['expected'], ConnectNotice::should_show(), $case['test_condition_name'] );
		}
	}

	/**
	 * ケースごとに、ログイン・画面・フィルター・パーマリンクを初期状態へ戻す.
	 *
	 * @return void
	 */
	private function reset_state() {
		wp_set_current_user( 0 );
		unset( $GLOBALS['current_screen'] );
		remove_all_filters( 'vk_ai_connector_core_connections_page_capabilities' );
		remove_filter( 'wp_is_application_passwords_available', '__return_false' );
		remove_filter( 'wp_is_application_passwords_available_for_user', '__return_false' );
		update_option( 'permalink_structure', '/%postname%/' );
	}

	/**
	 * 切断して 0 件に戻った人と、手で作ったパスワードを消した人のテスト（接続の切断・自動切断の経路を含む）.
	 *
	 * @return void
	 */
	public function test_mark_dismissed_on_disconnect() {
		// テストの配列.
		$test_cases = array(
			array(
				'test_condition_name' => '接続を 1 件切って 0 件に戻った => 印が付き、出ない',
				'conditions'          => array( 'disconnect' => 'one' ),
				'expected'            => array(
					'dismissed' => true,
					'show'      => false,
				),
			),
			array(
				'test_condition_name' => '自分の接続をすべて切った => 印が付き、出ない',
				'conditions'          => array( 'disconnect' => 'all' ),
				'expected'            => array(
					'dismissed' => true,
					'show'      => false,
				),
			),
			array(
				'test_condition_name' => 'WordPress 本体の関数で直接削除された（プロフィール画面・自動切断と同じ経路） => 印が付き、出ない',
				'conditions'          => array( 'disconnect' => 'core' ),
				'expected'            => array(
					'dismissed' => true,
					'show'      => false,
				),
			),
			array(
				'test_condition_name' => '手で作ったアプリケーションパスワードを削除した => 印は付かず、出る',
				'conditions'          => array( 'disconnect' => 'manual' ),
				'expected'            => array(
					'dismissed' => false,
					'show'      => true,
				),
			),
		);

		foreach ( $test_cases as $case ) {
			$this->reset_state();
			$user_id = self::factory()->user->create( array( 'role' => 'administrator' ) );
			wp_set_current_user( $user_id );
			set_current_screen( 'dashboard' );

			// 手作りのパスワードの削除を確かめるケースでは、接続は作らない（0 件のまま）.
			$connection_uuid = 'manual' === $case['conditions']['disconnect'] ? '' : $this->create_password( $user_id );
			$manual_uuid     = $this->create_password( $user_id, '' );
			$this->assertFalse( ConnectNotice::is_dismissed( $user_id ), $case['test_condition_name'] . '（切る前は印なし）' );

			switch ( $case['conditions']['disconnect'] ) {
				case 'one':
					OauthConnections::vk_ai_connector_core_revoke_connection( $user_id, $connection_uuid );
					break;
				case 'all':
					OauthConnections::vk_ai_connector_core_revoke_own_connections();
					break;
				case 'core':
					WP_Application_Passwords::delete_application_password( $user_id, $connection_uuid );
					break;
				case 'manual':
					WP_Application_Passwords::delete_application_password( $user_id, $manual_uuid );
					break;
			}

			$this->assertSame( $case['expected']['dismissed'], ConnectNotice::is_dismissed( $user_id ), $case['test_condition_name'] . '（印）' );
			$this->assertSame( $case['expected']['show'], ConnectNotice::should_show(), $case['test_condition_name'] . '（表示）' );
		}

		// 他のユーザーの接続が消えても、そのユーザー自身にだけ印が付く.
		$owner_id = self::factory()->user->create( array( 'role' => 'author' ) );
		$admin_id = self::factory()->user->create( array( 'role' => 'administrator' ) );
		$uuid     = $this->create_password( $owner_id );
		wp_set_current_user( $admin_id );
		OauthConnections::vk_ai_connector_core_revoke_connection( $owner_id, $uuid );
		$this->assertTrue( ConnectNotice::is_dismissed( $owner_id ), '管理者が他人の接続を切ると、持ち主に印が付く' );
		$this->assertFalse( ConnectNotice::is_dismissed( $admin_id ), '切った管理者には印が付かない' );
	}

	/**
	 * 関数 ConnectNotice::handle_dismiss() のテスト.
	 *
	 * @return void
	 */
	public function test_handle_dismiss() {
		// テストの配列.
		$test_cases = array(
			array(
				'test_condition_name' => 'ダッシュボードで押した => 本人にだけ保存し、ダッシュボードへ戻る',
				'conditions'          => array(
					'valid_nonce'   => true,
					'return_screen' => 'dashboard',
				),
				'expected'            => array(
					'saved'    => true,
					'location' => admin_url( 'index.php' ),
				),
			),
			array(
				'test_condition_name' => 'プラグイン一覧で押した => 本人にだけ保存し、プラグイン一覧へ戻る',
				'conditions'          => array(
					'valid_nonce'   => true,
					'return_screen' => 'plugins',
				),
				'expected'            => array(
					'saved'    => true,
					'location' => admin_url( 'plugins.php' ),
				),
			),
			array(
				'test_condition_name' => '戻り先に外部 URL が送られた => 外部へは飛ばず、ダッシュボードへ戻る',
				'conditions'          => array(
					'valid_nonce'   => true,
					'return_screen' => 'https://example.org/',
				),
				'expected'            => array(
					'saved'    => true,
					'location' => admin_url( 'index.php' ),
				),
			),
			array(
				'test_condition_name' => 'nonce が不正 => 保存せず止まる',
				'conditions'          => array(
					'valid_nonce'   => false,
					'return_screen' => 'dashboard',
				),
				'expected'            => array(
					'saved'    => false,
					'location' => '',
				),
			),
		);

		foreach ( $test_cases as $case ) {
			$this->reset_state();
			$this->make_die_and_redirect_throw();
			$user_id  = self::factory()->user->create( array( 'role' => 'administrator' ) );
			$other_id = self::factory()->user->create( array( 'role' => 'administrator' ) );
			wp_set_current_user( $user_id );

			// 送信を再現する（他人のユーザー ID を送っても無視される）.
			$_POST    = array(
				'action'        => ConnectNotice::DISMISS_ACTION,
				'return_screen' => $case['conditions']['return_screen'],
				'user_id'       => $other_id,
				'_wpnonce'      => $case['conditions']['valid_nonce'] ? wp_create_nonce( ConnectNotice::DISMISS_ACTION ) : 'invalid',
			);
			$_REQUEST = $_POST;

			$message = '';
			try {
				ConnectNotice::handle_dismiss();
			} catch ( RuntimeException $e ) {
				$message = $e->getMessage();
			}

			$this->assertSame( $case['expected']['saved'], ConnectNotice::is_dismissed( $user_id ), $case['test_condition_name'] . '（本人の印）' );
			$this->assertFalse( ConnectNotice::is_dismissed( $other_id ), $case['test_condition_name'] . '（他人には付かない）' );
			if ( $case['expected']['saved'] ) {
				$this->assertSame( 'redirect:' . $case['expected']['location'], $message, $case['test_condition_name'] . '（戻り先）' );
			} else {
				$this->assertStringStartsWith( 'die:', $message, $case['test_condition_name'] . '（止まる）' );
			}
		}

		// 押したあとは、条件を満たしていてもお知らせが出ない.
		$this->reset_state();
		$user_id = self::factory()->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $user_id );
		set_current_screen( 'dashboard' );
		$this->assertTrue( ConnectNotice::should_show(), '押す前は出る' );
		ConnectNotice::mark_dismissed( $user_id );
		$this->assertFalse( ConnectNotice::should_show(), '押したあとは出ない' );
	}

	/**
	 * 関数 ConnectNotice::get_meta_key() のテスト.
	 *
	 * @return void
	 */
	public function test_get_meta_key() {
		$this->assertSame( 'vk_ai_connector_core_connect_notice_dismissed_' . get_current_blog_id(), ConnectNotice::get_meta_key(), 'キーにサイト番号が入る' );

		if ( is_multisite() ) {
			$blog_id = self::factory()->blog->create();
			switch_to_blog( $blog_id );
			$this->assertSame( 'vk_ai_connector_core_connect_notice_dismissed_' . $blog_id, ConnectNotice::get_meta_key(), '別のサイトではキーが変わる' );
			restore_current_blog();
		}
	}

	/**
	 * 関数 ConnectNotice::render() のテスト.
	 *
	 * @return void
	 */
	public function test_render() {
		$user_id = self::factory()->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $user_id );

		// 出す画面では、文言・ボタン・リンク先・送信の部品が揃う.
		set_current_screen( 'plugins' );
		$html = $this->get_rendered_notice();
		$this->assertStringContainsString( 'notice notice-info', $html, '標準の info の通知' );
		$this->assertStringNotContainsString( 'is-dismissible', $html, '右上の「×」は付けない' );
		$this->assertStringContainsString( '<strong>VK AI Connector</strong>', $html, '太字の製品名' );
		$this->assertStringContainsString( 'You are not connected to AI yet. Connect to AI from the settings screen.', $html, '英語の文（文の間は半角スペース）' );
		$this->assertStringContainsString( 'button button-primary" href="' . esc_url( \VektorInc\AiConnectorCore\Core::get_connections_url() ) . '"', $html, '「AI に接続する」は接続画面へのリンク' );
		$this->assertStringContainsString( 'name="action" value="' . ConnectNotice::DISMISS_ACTION . '"', $html, '送信するアクション' );
		$this->assertStringContainsString( 'name="return_screen" value="plugins"', $html, '押した画面へ戻す' );
		$this->assertStringContainsString( 'name="_wpnonce"', $html, 'nonce' );
		$this->assertStringContainsString( admin_url( 'admin-post.php' ), $html, '送信先' );

		// 条件に合わない画面では何も出ない.
		set_current_screen( 'edit-post' );
		$this->assertSame( '', $this->get_rendered_notice(), '他の画面では出さない' );

		// 日本語化したときの文言.
		$locale_filter = static function () {
			return 'ja';
		};
		add_filter( 'locale', $locale_filter );
		load_textdomain( 'vk-ai-connector-core', \VektorInc\AiConnectorCore\Core::root_path() . 'languages/vk-ai-connector-core-ja.mo' );
		set_current_screen( 'dashboard' );
		$html = $this->get_rendered_notice();
		$this->assertStringContainsString( 'まだ AI に接続されていません。設定画面から AI と接続してください。', $html, '日本語の文（文の間に空白を入れない）' );
		$this->assertStringContainsString( 'AI に接続する', $html, '日本語のボタン' );
		$this->assertStringContainsString( '今は接続しない', $html, '日本語の「今は接続しない」' );
		remove_filter( 'locale', $locale_filter );
		unload_textdomain( 'vk-ai-connector-core' );
	}

	/**
	 * 関数 ConnectNotice::enqueue_assets() のテスト.
	 *
	 * @return void
	 */
	public function test_enqueue_assets() {
		// テストの配列.
		$test_cases = array(
			array(
				'test_condition_name' => 'お知らせが出る画面 => CSS を読み込む',
				'conditions'          => array( 'screen' => 'dashboard' ),
				'expected'            => true,
			),
			array(
				'test_condition_name' => 'お知らせが出ない画面 => CSS を読み込まない',
				'conditions'          => array( 'screen' => 'edit-post' ),
				'expected'            => false,
			),
		);

		foreach ( $test_cases as $case ) {
			$this->reset_state();
			wp_dequeue_style( 'vk-ai-connector-core-connect-notice' );
			wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
			set_current_screen( $case['conditions']['screen'] );

			ConnectNotice::enqueue_assets();

			$this->assertSame( $case['expected'], wp_style_is( 'vk-ai-connector-core-connect-notice', 'enqueued' ), $case['test_condition_name'] );
		}
	}
}
