<?php
/**
 * 道具（Ability）の登録内容のテスト.
 *
 * @package vk-ai-connector-core
 */

/**
 * 全道具が登録され、MCP に公開され、スキーマと宣言が仕様どおりであることのテスト.
 */
class AbilitiesRegistrationTest extends WP_UnitTestCase {

	use VK_AI_Connector_Core_Ability_Test_Helpers;

	/**
	 * 道具の登録内容のテスト.
	 *
	 * @return void
	 */
	public function test_vk_ai_connector_core_register_ability() {
		// テストの配列.
		$test_cases = array(
			array(
				'test_condition_name' => 'search-media => 読み取り専用',
				'name'                => 'vk-ai-connector-core/search-media',
				'readonly'            => true,
				'destructive'         => false,
				'idempotent'          => true,
			),
			array(
				'test_condition_name' => 'list-patterns => 読み取り専用',
				'name'                => 'vk-ai-connector-core/list-patterns',
				'readonly'            => true,
				'destructive'         => false,
				'idempotent'          => true,
			),
			array(
				'test_condition_name' => 'get-pattern => 読み取り専用',
				'name'                => 'vk-ai-connector-core/get-pattern',
				'readonly'            => true,
				'destructive'         => false,
				'idempotent'          => true,
			),
			array(
				'test_condition_name' => 'update-pattern => 書き込み・破壊的',
				'name'                => 'vk-ai-connector-core/update-pattern',
				'readonly'            => false,
				'destructive'         => true,
				'idempotent'          => true,
			),
			array(
				'test_condition_name' => 'list-post-types => 読み取り専用',
				'name'                => 'vk-ai-connector-core/list-post-types',
				'readonly'            => true,
				'destructive'         => false,
			),
			array(
				'test_condition_name' => 'get-post => 読み取り専用',
				'name'                => 'vk-ai-connector-core/get-post',
				'readonly'            => true,
				'destructive'         => false,
			),
			array(
				'test_condition_name' => 'create-draft => 書き込み・破壊的ではない',
				'name'                => 'vk-ai-connector-core/create-draft',
				'readonly'            => false,
				'destructive'         => false,
			),
			array(
				'test_condition_name' => 'update-post => 書き込み・破壊的',
				'name'                => 'vk-ai-connector-core/update-post',
				'readonly'            => false,
				'destructive'         => true,
			),
			array(
				'test_condition_name' => 'publish-post => 書き込み・破壊的',
				'name'                => 'vk-ai-connector-core/publish-post',
				'readonly'            => false,
				'destructive'         => true,
				'idempotent'          => true,
			),
			array(
				'test_condition_name' => 'trash-post => 書き込み・破壊的・繰り返すと結果が変わる',
				'name'                => 'vk-ai-connector-core/trash-post',
				'readonly'            => false,
				'destructive'         => true,
				'idempotent'          => false,
			),
			array(
				'test_condition_name' => 'upload-media => 書き込み・破壊的ではない',
				'name'                => 'vk-ai-connector-core/upload-media',
				'readonly'            => false,
				'destructive'         => false,
			),
			array(
				'test_condition_name' => 'request-media-upload => 書き込み・破壊的ではない',
				'name'                => 'vk-ai-connector-core/request-media-upload',
				'readonly'            => false,
				'destructive'         => false,
			),
			array(
				'test_condition_name' => 'request-images => 書き込み・破壊的ではない',
				'name'                => 'vk-ai-connector-core/request-images',
				'readonly'            => false,
				'destructive'         => false,
			),
			array(
				'test_condition_name' => 'get-requested-images => 読み取り専用',
				'name'                => 'vk-ai-connector-core/get-requested-images',
				'readonly'            => true,
				'destructive'         => false,
			),
		);

		foreach ( $test_cases as $case ) {
			$ability = wp_get_ability( $case['name'] );
			$this->assertNotNull( $ability, $case['test_condition_name'] . ' : 登録されている' );

			$meta   = $ability->get_meta();
			$schema = $ability->get_input_schema();
			$this->assertTrue( $meta['mcp']['public'], $case['test_condition_name'] . ' : meta.mcp.public' );
			$this->assertSame( $case['readonly'], $meta['annotations']['readonly'], $case['test_condition_name'] . ' : readonly' );
			$this->assertSame( $case['destructive'], $meta['annotations']['destructive'], $case['test_condition_name'] . ' : destructive' );
			if ( isset( $case['idempotent'] ) ) {
				$this->assertSame( $case['idempotent'], $meta['annotations']['idempotent'], $case['test_condition_name'] . ' : idempotent' );
			}
			$this->assertFalse( $schema['additionalProperties'], $case['test_condition_name'] . ' : additionalProperties false' );
			$this->assertArrayNotHasKey( 'status', $schema['properties'], $case['test_condition_name'] . ' : 公開状態を受け取らない' );
		}
	}

	/**
	 * 説明文に必要な記述が入っていることのテスト.
	 *
	 * @return void
	 */
	public function test_ability_descriptions() {
		// テストの配列.
		$test_cases = array(
			array(
				'test_condition_name' => 'get-post => パターンの読み方を示す',
				'name'                => 'vk-ai-connector-core/get-post',
				'expected_text'       => 'read it with get-pattern.',
			),
			array(
				'test_condition_name' => 'update-pattern => 使っている全ページに反映される',
				'name'                => 'vk-ai-connector-core/update-pattern',
				'expected_text'       => 'Changes to a synced pattern appear immediately on every page that uses it.',
			),
			array(
				'test_condition_name' => 'update-pattern => ブロック名を消さない',
				'name'                => 'vk-ai-connector-core/update-pattern',
				'expected_text'       => 'Do not remove block names (metadata.name)',
			),
			array(
				'test_condition_name' => 'update-post => 指定しない項目は変わらない',
				'name'                => 'vk-ai-connector-core/update-post',
				'expected_text'       => 'Fields you omit are left unchanged.',
			),
			array(
				'test_condition_name' => 'update-post => 状態は変わらない',
				'name'                => 'vk-ai-connector-core/update-post',
				'expected_text'       => 'The post status does not change',
			),
			array(
				'test_condition_name' => 'upload-media => サイズ上限を明記',
				'name'                => 'vk-ai-connector-core/upload-media',
				'expected_text'       => size_format( \VektorInc\AiConnectorCore\Media\ImageUpload::vk_ai_connector_core_get_max_image_bytes( 'inline' ), 1 ),
			),
			array(
				'test_condition_name' => 'create-draft => 公開しない',
				'name'                => 'vk-ai-connector-core/create-draft',
				'expected_text'       => 'never publishes',
			),
		);

		foreach ( $test_cases as $case ) {
			$description = wp_get_ability( $case['name'] )->get_description();
			$this->assertStringContainsString( $case['expected_text'], $description, $case['test_condition_name'] );
		}
	}

	/**
	 * WP_Error のメッセージが MCP Adapter 経由で AI に届くことのテスト.
	 *
	 * @return void
	 */
	public function test_error_message_reaches_mcp_adapter() {
		$author_id = $this->login_as( 'author' );
		$post_id   = self::factory()->post->create( array( 'post_author' => $author_id ) );

		// 他人の記事を、別の投稿者が書き換えようとする（権限チェックの段階）.
		$this->login_as( 'author' );
		$expected_permission = \VektorInc\AiConnectorCore\Content\PostFields::vk_ai_connector_core_post_not_editable_error( $post_id )->get_error_message();
		$permission          = \WP\MCP\Abilities\ExecuteAbilityAbility::check_permission(
			array(
				'ability_name' => 'vk-ai-connector-core/update-post',
				'parameters'   => array(
					'id'    => $post_id,
					'title' => 'x',
				),
			)
		);

		// 自分の記事に存在しない分類の項目を指定する（実行の段階）.
		wp_set_current_user( $author_id );
		$executed = \WP\MCP\Abilities\ExecuteAbilityAbility::execute(
			array(
				'ability_name' => 'vk-ai-connector-core/update-post',
				'parameters'   => array(
					'id'    => $post_id,
					'terms' => array( 'category' => array( 99999999 ) ),
				),
			)
		);

		// テストの配列.
		$test_cases = array(
			array(
				'test_condition_name' => '権限チェックの段階 => 文言がそのまま届く',
				'actual'              => is_wp_error( $permission ) ? $permission->get_error_message() : '',
				'expected'            => $expected_permission,
			),
			array(
				'test_condition_name' => '実行の段階 => 失敗として文言が届く',
				'actual'              => isset( $executed['success'] ) && false === $executed['success'] && isset( $executed['error'] ) && false !== strpos( $executed['error'], 'The term ID 99999999 does not exist' ),
				'expected'            => true,
			),
		);

		foreach ( $test_cases as $case ) {
			$this->assertSame( $case['expected'], $case['actual'], $case['test_condition_name'] );
		}
	}
}
