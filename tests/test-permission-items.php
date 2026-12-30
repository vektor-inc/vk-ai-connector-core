<?php
/**
 * 外部プラグインの操作許可テスト。
 *
 * @package vk-ai-connector-core
 */

use VektorInc\AiConnectorCore\Permissions;
use VektorInc\AiConnectorCore\Permissions\AiPermissions;
use VektorInc\AiConnectorCore\Permissions\PermissionsProfile;
use VektorInc\AiConnectorCore\OAuth\OauthConsentText;

/**
 * 登録、認可、保存と表示の共通仕様を検証する。
 */
class PermissionItemsTest extends WP_UnitTestCase {
	/**
	 * 元の登録一覧。
	 *
	 * @var array
	 */
	private $original_items;

	/**
	 * 登録一覧を隔離し、確認用プラグインを読み込む。
	 *
	 * @return void
	 */
	public function set_up() {
		parent::set_up();
		$this->original_items = AiPermissions::items();
		require_once __DIR__ . '/fixtures/plugins/vk-ai-connector-core-permissions/vk-ai-connector-core-permissions.php';
		add_action( 'vk_ai_connector_core_permissions_init', 'vk_ai_connector_core_fixture_register_permissions' );
		$this->reset_items();
	}

	/**
	 * テスト用一覧を消して他テストへの影響を防ぐ。
	 *
	 * @return void
	 */
	public function tear_down() {
		$property = new ReflectionProperty( AiPermissions::class, 'items' );
		$property->setAccessible( true );
		$property->setValue( null, $this->original_items );
		unset( $_POST['vk_ai_permissions_mode'], $_POST['vk_ai_permissions_nonce'], $_POST['vk_ai_permissions_allowed'], $_POST['vk_ai_permissions_explicit'] );
		parent::tear_down();
	}

	/**
	 * 登録期間をテストごとに再現する。
	 *
	 * @return void
	 */
	private function reset_items() {
		$property = new ReflectionProperty( AiPermissions::class, 'items' );
		$property->setAccessible( true );
		$property->setValue( null, null );
	}

	/**
	 * 登録の正常、予約、重複、値と期間の検証。
	 *
	 * @return void
	 */
	public function test_register_item() {
		$results = array();
		$cases   = array(
			array(
				'test_condition_name' => '正常なキーを登録できる',
				'key'                 => 'sample/menu-edit',
				'expected'            => true,
			),
			array(
				'test_condition_name' => '別の操作も登録できる',
				'key'                 => 'sample/menu-publish',
				'expected'            => true,
			),
			array(
				'test_condition_name' => '操作名のアンダースコアは拒否',
				'key'                 => 'permission-fixture/publish_menu',
				'expected'            => false,
			),
			array(
				'test_condition_name' => '大文字のキーは拒否',
				'key'                 => 'Sample/edit',
				'expected'            => false,
			),
			array(
				'test_condition_name' => 'Core の旧キーは予約',
				'key'                 => 'draft',
				'expected'            => false,
			),
			array(
				'test_condition_name' => 'Core の名前空間は予約',
				'key'                 => 'vk-ai-connector-core/edit',
				'expected'            => false,
			),
			array(
				'test_condition_name' => '重複を拒否',
				'key'                 => 'sample/menu-edit',
				'expected'            => false,
			),
		);
		$this->setExpectedIncorrectUsage( AiPermissions::class . '::register_item' );
		add_action(
			'vk_ai_connector_core_permissions_init',
			static function () use ( &$results, $cases ) {
				foreach ( $cases as $case ) {
					$results[] = Permissions::register_item(
						$case['key'],
						array(
							'group'       => 'sample',
							'group_label' => 'メニュー',
							'label'       => 'メニューを編集する',
							'note'        => '',
						)
					);
				}
				$results[] = Permissions::register_item( 'sample/invalid', array( 'group' => array() ) );
				$results[] = Permissions::register_item(
					'sample/core-group',
					array(
						'group'       => 'Posts',
						'group_label' => '記事',
						'label'       => '記事を編集する',
						'note'        => '',
					)
				);
			}
		);
		$items = AiPermissions::items();
		foreach ( $cases as $index => $case ) {
			$this->assertSame( $case['expected'], true === $results[ $index ], $case['test_condition_name'] );
		}
		$this->assertWPError( $results[ count( $cases ) ] );
		$this->assertWPError( $results[ count( $cases ) + 1 ] );
		$this->assertSame( array( 'draft', 'live', 'publish', 'trash', 'update_pattern', 'term_write', 'term_delete', 'image' ), array_slice( array_keys( $items ), 0, 8 ) );
		$this->assertWPError( Permissions::register_item( 'sample/outside', array() ) );
	}

	/**
	 * Core の全予約キーを保存し、形式不正な外部キーを除去する。
	 *
	 * @return void
	 */
	public function test_valid_key() {
		$user_id   = self::factory()->user->create();
		$core_keys = array( 'draft', 'live', 'publish', 'trash', 'term_write', 'term_delete', 'image' );

		// 保存時と読み込み時の両方で予約キーを保持する.
		AiPermissions::save( $user_id, 'select', array_merge( $core_keys, array( 'permission-fixture/publish_menu' ) ) );
		$this->assertSame( $core_keys, get_user_meta( $user_id, AiPermissions::meta_key(), true )['allowed'] );
		$this->assertSame( $core_keys, AiPermissions::get( $user_id )['allowed'] );
		foreach ( $core_keys as $key ) {
			$this->assertTrue( AiPermissions::valid_key( $key ), $key );
			$this->assertTrue( Permissions::allows( $user_id, $key ), $key );
		}

		// 既存の保存値に不正な外部キーが混ざっていても読み捨てる.
		update_user_meta(
			$user_id,
			AiPermissions::meta_key(),
			array(
				'version' => 1,
				'mode'    => 'select',
				'allowed' => array_merge( $core_keys, array( 'permission-fixture/publish_menu' ) ),
			)
		);
		$this->assertSame( $core_keys, AiPermissions::get( $user_id )['allowed'] );
	}

	/**
	 * 全許可と選択、明示許可と未登録の組み合わせを検証する。
	 *
	 * @return void
	 */
	public function test_allows() {
		$user_id = self::factory()->user->create();
		$cases   = array(
			array(
				'test_condition_name' => '全許可では通常操作を許可',
				'mode'                => 'all',
				'allowed'             => array(),
				'key'                 => 'permission-fixture/edit',
				'expected'            => true,
			),
			array(
				'test_condition_name' => '全許可でも初期拒否は拒否',
				'mode'                => 'all',
				'allowed'             => array(),
				'key'                 => 'permission-fixture/publish',
				'expected'            => false,
			),
			array(
				'test_condition_name' => '全許可で明示的に許可',
				'mode'                => 'all',
				'allowed'             => array( 'permission-fixture/publish' ),
				'key'                 => 'permission-fixture/publish',
				'expected'            => true,
			),
			array(
				'test_condition_name' => '選択した初期拒否も許可',
				'mode'                => 'select',
				'allowed'             => array( 'permission-fixture/publish' ),
				'key'                 => 'permission-fixture/publish',
				'expected'            => true,
			),
			array(
				'test_condition_name' => '未選択の通常操作は拒否',
				'mode'                => 'select',
				'allowed'             => array(),
				'key'                 => 'permission-fixture/edit',
				'expected'            => false,
			),
			array(
				'test_condition_name' => '全許可でも未登録は拒否',
				'mode'                => 'all',
				'allowed'             => array( 'missing/edit' ),
				'key'                 => 'missing/edit',
				'expected'            => false,
			),
			array(
				'test_condition_name' => '選択済みでも未登録は拒否',
				'mode'                => 'select',
				'allowed'             => array( 'missing/edit' ),
				'key'                 => 'missing/edit',
				'expected'            => false,
			),
		);
		foreach ( $cases as $case ) {
			AiPermissions::save( $user_id, $case['mode'], $case['allowed'] );
			$this->assertSame( $case['expected'], Permissions::allows( $user_id, $case['key'] ), $case['test_condition_name'] );
			$result = Permissions::check( $user_id, $case['key'] );
			$this->assertSame( $case['expected'], true === $result, $case['test_condition_name'] );
		}
		$error = Permissions::check( $user_id, 'missing/edit' );
		$this->assertStringNotContainsString( 'profile', $error->get_error_message() );
	}

	/**
	 * 非表示キーの保持、不正キー破棄とモード別入力を検証する。
	 *
	 * @return void
	 */
	public function test_save() {
		$user_id = self::factory()->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $user_id );
		AiPermissions::save( $user_id, 'select', array( 'missing/edit', 'BAD/edit', 'unknown', 'permission-fixture/publish' ) );
		$this->assertSame( array( 'missing/edit', 'permission-fixture/publish' ), AiPermissions::get( $user_id )['allowed'] );
		foreach ( array( 'all', 'select' ) as $mode ) {
			$_POST['vk_ai_permissions_mode']     = $mode;
			$_POST['vk_ai_permissions_nonce']    = wp_create_nonce( 'vk_ai_permissions_' . $user_id );
			$_POST['vk_ai_permissions_explicit'] = array( 'permission-fixture/publish', 'injected/edit' );
			$_POST['vk_ai_permissions_allowed']  = array( 'permission-fixture/edit' );
			PermissionsProfile::save( $user_id );
			$this->assertContains( 'missing/edit', AiPermissions::get( $user_id )['allowed'] );
			$this->assertNotContains( 'injected/edit', AiPermissions::get( $user_id )['allowed'] );
			$this->assertSame( 'all' === $mode, Permissions::allows( $user_id, 'permission-fixture/publish' ) );
		}
		// 再有効化すると保持した設定が戻る.
		remove_action( 'vk_ai_connector_core_permissions_init', 'vk_ai_connector_core_fixture_register_permissions' );
		$this->reset_items();
		$this->assertFalse( Permissions::allows( $user_id, 'permission-fixture/edit' ) );
		add_action( 'vk_ai_connector_core_permissions_init', 'vk_ai_connector_core_fixture_register_permissions' );
		$this->reset_items();
		$this->assertTrue( Permissions::allows( $user_id, 'permission-fixture/edit' ) );
	}

	/**
	 * モード変更後も通常操作を保持し、初期拒否は専用欄だけで保存する。
	 *
	 * @return void
	 */
	public function test_save_mode_changes() {
		$user_id = self::factory()->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $user_id );
		$_POST['vk_ai_permissions_nonce'] = wp_create_nonce( 'vk_ai_permissions_' . $user_id );
		$cases                            = array(
			array(
				'mode'                => 'select',
				'allowed'             => array( 'draft', 'image' ),
				'explicit'            => array(),
				'expected'            => array( 'draft', 'image' ),
				'test_condition_name' => '選択モードで下書きと画像を保存',
			),
			array(
				'mode'                => 'all',
				'allowed'             => array( 'draft', 'image' ),
				'explicit'            => array(),
				'expected'            => array( 'draft', 'image' ),
				'test_condition_name' => '全許可へ切り替えても選択を保持',
			),
			array(
				'mode'                => 'all',
				'allowed'             => array( 'draft', 'image', 'permission-fixture/publish' ),
				'explicit'            => array(),
				'expected'            => array( 'draft', 'image' ),
				'test_condition_name' => '初期拒否は通常の選択欄から許可しない',
			),
			array(
				'mode'                => 'select',
				'allowed'             => array( 'permission-fixture/publish' ),
				'explicit'            => array(),
				'expected'            => array( 'permission-fixture/publish' ),
				'test_condition_name' => '選択モードでは選択欄から初期拒否も許可',
			),
		);
		foreach ( $cases as $case ) {
			$_POST['vk_ai_permissions_mode']     = $case['mode'];
			$_POST['vk_ai_permissions_allowed']  = $case['allowed'];
			$_POST['vk_ai_permissions_explicit'] = $case['explicit'];
			PermissionsProfile::save( $user_id );
			$this->assertSame( $case['expected'], AiPermissions::get( $user_id )['allowed'], $case['test_condition_name'] );
		}
	}

	/**
	 * 公開 API で存在しないユーザーを拒否。
	 *
	 * @return void
	 */
	public function test_public_api_users() {
		$user_id = self::factory()->user->create();
		foreach ( array( $user_id, 0, $user_id + 1000000, -1 ) as $candidate ) {
			$this->assertSame( $candidate === $user_id, Permissions::allows( $candidate, 'permission-fixture/edit' ) );
			$result = Permissions::check( $candidate, 'permission-fixture/edit' );
			$this->assertSame( $candidate === $user_id, true === $result );
		}
	}

	/**
	 * 日本語の許可文で操作一覧と次の文を句点で区切る。
	 *
	 * @return void
	 */
	public function test_japanese_consent_punctuation() {
		$translation = new MO();
		$this->assertTrue( $translation->import_from_file( dirname( __DIR__ ) . '/languages/vk-ai-connector-core-ja.mo' ) );
		// 翻訳オブジェクトを隔離して生成文の文境界を確かめる.
		$source = 'The following operations remain unavailable until enabled under AI Connections on your profile: %s.';
		$this->assertSame( '次のことは、プロフィール画面の「AI との接続」でオンにするまで任せません。メニューを公開する。', sprintf( $translation->translate( $source ), 'メニューを公開する' ) );
	}

	/**
	 * 選択表、許可文と件数の登録済み項目を検証する。
	 *
	 * @return void
	 */
	public function test_summary() {
		$user_id = self::factory()->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $user_id );
		\WP_Application_Passwords::create_new_application_password(
			$user_id,
			array(
				'name'   => 'Claude',
				'app_id' => 'https://claude.ai/oauth/claude-code-client-metadata',
			)
		);
		$this->assertSame( 'All (except 1)', AiPermissions::summary( $user_id ) );
		ob_start();
		PermissionsProfile::render( get_userdata( $user_id ) );
		$html = ob_get_clean();
		$this->assertSame( 2, substr_count( $html, 'value="permission-fixture/publish"' ) );
		$this->assertStringContainsString( '確認用メニュー', $html );
		$this->assertStringContainsString( 'The following operations remain unavailable until you enable them.', $html );
		$text = OauthConsentText::vk_ai_connector_core_get_consent_text();
		$this->assertStringContainsString( 'profile: メニューを公開する.', $text );
		$this->assertStringNotContainsString( 'The following operations are not entrusted', $text );
		AiPermissions::save( $user_id, 'all', array( 'permission-fixture/publish' ) );
		$this->assertSame( 'All', AiPermissions::summary( $user_id ) );
		$this->assertStringNotContainsString( 'profile:', OauthConsentText::vk_ai_connector_core_get_consent_text() );
		AiPermissions::save( $user_id, 'select', array( 'permission-fixture/edit', 'missing/edit' ) );
		$this->assertSame( 'Some (1 of 27)', AiPermissions::summary( $user_id ) );
		$this->assertStringContainsString( 'The following operations are not entrusted', OauthConsentText::vk_ai_connector_core_get_consent_text() );
	}

	/**
	 * 登録した道具がユーザーの設定を毎回判定することを検証する。
	 *
	 * @return void
	 */
	public function test_check() {
		$user_id = self::factory()->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $user_id );
		wp_get_ability( 'vk-ai-connector-core/get-site-info' );
		if ( ! WP_Abilities_Registry::get_instance()->is_registered( 'permission-fixture/publish' ) ) {
			global $wp_filter;
			$hooks = clone $wp_filter['wp_abilities_api_init'];
			remove_all_actions( 'wp_abilities_api_init' );
			add_action( 'wp_abilities_api_init', 'vk_ai_connector_core_fixture_register_abilities' );
			try {
				do_action( 'wp_abilities_api_init' );
			} finally {
				$wp_filter['wp_abilities_api_init'] = $hooks;
			}
		}
		$ability = wp_get_ability( 'permission-fixture/publish' );
		$this->assertNotNull( $ability );
		foreach ( array( array(), array( 'permission-fixture/publish' ), array() ) as $allowed ) {
			AiPermissions::save( $user_id, 'all', $allowed );
			$result = $ability->check_permissions();
			$this->assertSame( ! empty( $allowed ), true === $result );
		}
		wp_unregister_ability( 'permission-fixture/edit' );
		wp_unregister_ability( 'permission-fixture/publish' );
	}
}
