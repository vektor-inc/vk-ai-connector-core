<?php
/**
 * ユーザーごとの AI 操作許可のテスト。
 *
 * @package vk-ai-connector-core
 */

/**
 * 設定と道具の対応を検査する。
 */
class AiPermissionsTest extends WP_UnitTestCase {
	use VK_AI_Connector_Core_Ability_Test_Helpers;

	/**
	 * 未保存、選択、破損した設定を検査する。
	 *
	 * @return void
	 */
	public function test_settings() {
		$permissions = \VektorInc\AiConnectorCore\Permissions\AiPermissions::class;
		$user_id     = self::factory()->user->create( array( 'role' => 'editor' ) );
		$this->assertTrue( $permissions::allows( $user_id, 'publish' ) );
		$permissions::save( $user_id, 'select', array( 'draft', 'unknown' ) );
		$this->assertTrue( $permissions::allows( $user_id, 'draft' ) );
		$this->assertFalse( $permissions::allows( $user_id, 'publish' ) );
		$this->assertFalse( $permissions::allows( $user_id, 'unknown' ) );
		$this->assertSame( array( 'draft' ), $permissions::get( $user_id )['allowed'] );
		update_user_meta( $user_id, $permissions::meta_key(), 'broken' );
		$this->assertFalse( $permissions::allows( $user_id, 'draft' ) );
	}

	/**
	 * 記事状態と道具を項目に対応づける。
	 *
	 * @return void
	 */
	public function test_item_for_ability() {
		$permissions = \VektorInc\AiConnectorCore\Permissions\AiPermissions::class;
		foreach ( array(
			'draft'   => 'draft',
			'pending' => 'draft',
			'publish' => 'live',
			'future'  => 'live',
			'private' => 'live',
		) as $status => $expected ) {
			$post_id = self::factory()->post->create( array( 'post_status' => $status ) );
			$this->assertSame( $expected, $permissions::item_for_ability( 'vk-ai-connector-core/update-post', array( 'id' => $post_id ) ) );
		}
		$this->assertNull( $permissions::item_for_ability( 'vk-ai-connector-core/get-post', array() ) );
		$this->assertSame( '', $permissions::item_for_ability( 'vk-ai-connector-core/unknown', array() ) );
	}

	/**
	 * 道具ごとに必要な項目をすべて返す。
	 *
	 * @return void
	 */
	public function test_items_for_ability() {
		$permissions = \VektorInc\AiConnectorCore\Permissions\AiPermissions::class;
		$draft       = self::factory()->post->create(
			array(
				'post_type'   => 'wp_block',
				'post_status' => 'draft',
			)
		);
		$published   = self::factory()->post->create( array( 'post_type' => 'wp_block' ) );
		$cases       = array(
			array( 'list-patterns', array(), array() ),
			array( 'get-pattern', array( 'id' => $published ), array() ),
			array( 'update-pattern', array( 'id' => $draft ), array( 'update_pattern' ) ),
			array( 'update-pattern', array( 'id' => $published ), array( 'update_pattern', 'live' ) ),
			array( 'update-pattern', array(), array( 'update_pattern', 'live' ) ),
			array( 'update-post', array( 'id' => $published ), array( 'live' ) ),
			array( 'unknown', array(), array( '' ) ),
		);
		foreach ( $cases as list( $name, $input, $expected ) ) {
			$this->assertSame( $expected, $permissions::items_for_ability( 'vk-ai-connector-core/' . $name, $input ), $name );
		}
	}

	/**
	 * 足りない項目の名前を拒否文に示す。
	 *
	 * @return void
	 */
	public function test_check_items() {
		$permissions = \VektorInc\AiConnectorCore\Permissions\AiPermissions::class;
		$user_id     = self::factory()->user->create();
		$required    = array( 'update_pattern', 'live' );
		$both        = 'Rewriting this pattern can affect what is published on the site, so it requires both "Rewrite patterns" and "Rewrite published posts".';
		$cases       = array(
			array( array( 'update_pattern' ), 'can enable "Rewrite published posts" under' ),
			array( array( 'live' ), 'can enable "Rewrite patterns" under' ),
			array( array(), 'on the user edit screen: Rewrite patterns, Rewrite published posts.' ),
		);
		foreach ( $cases as list( $allowed, $expected ) ) {
			$permissions::save( $user_id, 'select', $allowed );
			$message = $permissions::check_items( $user_id, $required )->get_error_message();
			$this->assertStringContainsString( $expected, $message );
			$this->assertStringContainsString( $both, $message );
		}
		$permissions::save( $user_id, 'select', $required );
		$this->assertTrue( $permissions::check_items( $user_id, $required ) );
		$this->assertTrue( $permissions::check_items( $user_id, array() ) );
		$this->assertSame( 'vk_ai_connector_core_unregistered_operation', $permissions::check_items( $user_id, array( '' ) )->get_error_code() );
	}

	/**
	 * 道具の実行時に WordPress 権限と AI 許可を確認する。
	 *
	 * @return void
	 */
	public function test_ability_permission() {
		$permissions = \VektorInc\AiConnectorCore\Permissions\AiPermissions::class;
		$author_id   = self::factory()->user->create( array( 'role' => 'author' ) );
		wp_set_current_user( $author_id );
		$post_id = self::factory()->post->create(
			array(
				'post_author' => $author_id,
				'post_status' => 'draft',
			)
		);
		$permissions::save( $author_id, 'select', array() );
		$this->assertSame(
			'vk_ai_connector_core_ai_operation_denied',
			$this->error_code(
				$this->run_ability(
					'vk-ai-connector-core/update-post',
					array(
						'id'    => $post_id,
						'title' => 'Changed',
					)
				)
			)
		);
		$this->assertSame( '', $this->error_code( $this->run_ability( 'vk-ai-connector-core/get-post', array( 'id' => $post_id ) ) ) );
		$this->assertSame( 'draft', get_post_status( $post_id ) );
	}

	/**
	 * 本人の保存と nonce 不正による拒否を検査する。
	 *
	 * @return void
	 */
	public function test_profile_save() {
		$permissions = \VektorInc\AiConnectorCore\Permissions\AiPermissions::class;
		$user_id     = self::factory()->user->create( array( 'role' => 'author' ) );
		wp_set_current_user( $user_id );
		$_POST['vk_ai_permissions_mode']    = 'select';
		$_POST['vk_ai_permissions_allowed'] = array( 'image', 'unknown' );
		$_POST['vk_ai_permissions_nonce']   = 'invalid';
		\VektorInc\AiConnectorCore\Permissions\PermissionsProfile::save( $user_id );
		$this->assertTrue( $permissions::allows( $user_id, 'draft' ) );
		$_POST['vk_ai_permissions_nonce'] = wp_create_nonce( 'vk_ai_permissions_' . $user_id );
		\VektorInc\AiConnectorCore\Permissions\PermissionsProfile::save( $user_id );
		$this->assertFalse( $permissions::allows( $user_id, 'draft' ) );
		$this->assertTrue( $permissions::allows( $user_id, 'image' ) );
		unset( $_POST['vk_ai_permissions_mode'], $_POST['vk_ai_permissions_allowed'], $_POST['vk_ai_permissions_nonce'] );
	}

	/**
	 * 許可設定の出力に選択肢を残し、インラインスクリプトを含めない。
	 *
	 * @return void
	 */
	public function test_render() {
		$user_id = self::factory()->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $user_id );
		\WP_Application_Passwords::create_new_application_password(
			$user_id,
			array(
				'name'   => 'Claude',
				'app_id' => 'https://claude.ai/oauth/claude-code-client-metadata',
			)
		);
		ob_start();
		\VektorInc\AiConnectorCore\Permissions\PermissionsProfile::render( get_userdata( $user_id ) );
		$output = ob_get_clean();
		$this->assertSame( 6, substr_count( $output, 'scope="rowgroup"' ) );
		foreach ( array( 'Posts', 'Patterns', 'Rewrite patterns', 'Images', 'Categories and tags', 'Create or edit terms', 'Delete terms', 'This cannot be undone.' ) as $label ) {
			$this->assertStringContainsString( $label, $output );
		}
		$this->assertStringContainsString( 'id="vk-ai-permissions-choices"', $output );
		$this->assertSame( 2, substr_count( $output, 'class="vk-ai-permissions-option"' ) );
		$this->assertSame( 0, substr_count( $output, '<br><span class="description"' ) );
		$overview_position = strpos( $output, 'class="description vk-ai-permissions-overview"' );
		$all_position      = strpos( $output, 'value="all"' );
		$select_position   = strpos( $output, 'value="select"' );
		$choices_position  = strpos( $output, 'id="vk-ai-permissions-choices"' );
		$this->assertLessThan( $all_position, $overview_position );
		$this->assertLessThan( $select_position, $all_position );
		$this->assertLessThan( $choices_position, $select_position );
		$this->assertStringNotContainsString( '<script', $output );
		// 表の対象、項目、読み上げの参照先を検証する.
		$document = new DOMDocument();
		$document->loadHTML( '<?xml encoding="UTF-8">' . $output );
		$xpath = new DOMXPath( $document );
		$this->assertSame( 6, $xpath->query( '//table[contains(@class, "vk-ai-permissions-table")]/tbody' )->length );
		$this->assertSame( 1, $xpath->query( '//caption[text()="Choose operations to allow"]' )->length );
		$this->assertSame( 1, $xpath->query( '//*[@role="status"]' )->length );
		$buttons = $xpath->query( '//div[@class="vk-ai-permissions-bulk"][@hidden]/button' );
		$this->assertSame( 2, $buttons->length );
		foreach ( $buttons as $button ) {
			$this->assertSame( 'button', $button->getAttribute( 'type' ) );
			$this->assertNotEmpty( $button->getAttribute( 'data-message' ) );
		}
		$checkboxes = $xpath->query( '//input[@name="vk_ai_permissions_allowed[]"]' );
		$items      = \VektorInc\AiConnectorCore\Permissions\AiPermissions::items();
		$this->assertCount( count( $items ), $checkboxes );
		$values = array();
		foreach ( $checkboxes as $checkbox ) {
			$this->assertSame( 'checkbox', $checkbox->getAttribute( 'type' ) );
			$key      = $checkbox->getAttribute( 'value' );
			$values[] = $key;
			$this->assertArrayHasKey( $key, $items );
			$ids = explode( ' ', $checkbox->getAttribute( 'aria-describedby' ) );
			$this->assertCount( $items[ $key ]['note'] ? 2 : 1, $ids );
			foreach ( $ids as $id ) {
				$this->assertSame( 1, $xpath->query( '//*[@id="' . $id . '"]' )->length );
			}
		}
		$this->assertSame( array_keys( $items ), $values );
		foreach ( array_count_values( array_column( $items, 'group' ) ) as $group => $count ) {
			$headings = $xpath->query( '//th[@id="vk-ai-permissions-group-' . sanitize_key( $group ) . '"][@scope="rowgroup"]' );
			$this->assertSame( 1, $headings->length );
			$this->assertSame( (string) $count, $headings->item( 0 )->getAttribute( 'rowspan' ) );
		}
	}

	/**
	 * 管理者は他人を保存でき、編集権限のない人は保存できない。
	 *
	 * @return void
	 */
	public function test_profile_save_permissions() {
		$permissions = \VektorInc\AiConnectorCore\Permissions\AiPermissions::class;
		$admin_id    = self::factory()->user->create( array( 'role' => 'administrator' ) );
		$author_id   = self::factory()->user->create( array( 'role' => 'author' ) );
		$target_id   = self::factory()->user->create( array( 'role' => 'editor' ) );
		wp_set_current_user( $admin_id );
		$_POST['vk_ai_permissions_mode']    = 'select';
		$_POST['vk_ai_permissions_allowed'] = array( 'trash' );
		$_POST['vk_ai_permissions_nonce']   = wp_create_nonce( 'vk_ai_permissions_' . $target_id );
		\VektorInc\AiConnectorCore\Permissions\PermissionsProfile::save( $target_id );
		$this->assertTrue( $permissions::allows( $target_id, 'trash' ) );
		wp_set_current_user( $author_id );
		$_POST['vk_ai_permissions_allowed'] = array( 'image' );
		\VektorInc\AiConnectorCore\Permissions\PermissionsProfile::save( $target_id );
		$this->assertFalse( $permissions::allows( $target_id, 'image' ) );
		unset( $_POST['vk_ai_permissions_mode'], $_POST['vk_ai_permissions_allowed'], $_POST['vk_ai_permissions_nonce'] );
	}

	/**
	 * 拒否文に本人と管理者それぞれの設定画面を示す。
	 *
	 * @return void
	 */
	public function test_denied_links_to_both_edit_screens() {
		$user_id = self::factory()->user->create();
		$error   = \VektorInc\AiConnectorCore\Permissions\AiPermissions::denied( $user_id, 'publish' );
		$this->assertStringContainsString( admin_url( 'profile.php#vk-ai-connector-core-connections' ), $error->get_error_message() );
		$this->assertStringContainsString( admin_url( 'user-edit.php?user_id=' . $user_id . '#vk-ai-connector-core-connections' ), $error->get_error_message() );
	}

	/**
	 * ネットワーク管理画面では表示も保存も行わない。
	 *
	 * @return void
	 */
	public function test_network_admin_does_not_render_or_save() {
		$user_id = self::factory()->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $user_id );
		\WP_Application_Passwords::create_new_application_password(
			$user_id,
			array(
				'name'   => 'Claude',
				'app_id' => 'https://claude.ai/oauth/claude-code-client-metadata',
			)
		);
		$previous_screen = get_current_screen();
		set_current_screen( 'user-edit-network' );
		ob_start();
		\VektorInc\AiConnectorCore\Permissions\PermissionsProfile::render( get_userdata( $user_id ) );
		$this->assertSame( '', ob_get_clean() );
		$_POST['vk_ai_permissions_mode']  = 'select';
		$_POST['vk_ai_permissions_nonce'] = wp_create_nonce( 'vk_ai_permissions_' . $user_id );
		\VektorInc\AiConnectorCore\Permissions\PermissionsProfile::save( $user_id );
		$this->assertSame( 'all', \VektorInc\AiConnectorCore\Permissions\AiPermissions::get( $user_id )['mode'] );
		unset( $_POST['vk_ai_permissions_mode'], $_POST['vk_ai_permissions_nonce'] );
		set_current_screen( $previous_screen ? $previous_screen->id : 'front' );
	}
	/**
	 * WordPress 権限不足は AI 設定による拒否より先に返す。
	 *
	 * @return void
	 */
	public function test_wordpress_permission_precedes_ai_permission() {
		$permissions    = \VektorInc\AiConnectorCore\Permissions\AiPermissions::class;
		$contributor_id = self::factory()->user->create( array( 'role' => 'contributor' ) );
		wp_set_current_user( $contributor_id );
		$post_id = self::factory()->post->create(
			array(
				'post_author' => $contributor_id,
				'post_status' => 'draft',
			)
		);
		$permissions::save( $contributor_id, 'select', array() );
		$result = $this->run_ability( 'vk-ai-connector-core/publish-post', array( 'id' => $post_id ) );
		$this->assertTrue( is_wp_error( $result ) );
		$this->assertNotSame( 'vk_ai_connector_core_ai_operation_denied', $result->get_error_code() );
	}
}
