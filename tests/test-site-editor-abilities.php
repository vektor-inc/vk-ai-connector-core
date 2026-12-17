<?php
/**
 * サイトエディター操作の統合テスト。
 *
 * @package vk-ai-connector-core
 */

use VektorInc\AiConnectorCore\Content\SiteEditorAbilities;
use VektorInc\AiConnectorCore\Permissions\AiPermissions;

/** 本体 REST API と同じ保存・履歴・権限を検証する。 */
class SiteEditorAbilitiesTest extends WP_UnitTestCase {
	use VK_AI_Connector_Core_Ability_Test_Helpers;

	/**
	 * 元のテーマ。
	 *
	 * @var string
	 */
	private $original_theme;

	/**
	 * 元のテーマ検索先。
	 *
	 * @var array
	 */
	private $original_directories;

	/**
	 * 最小ブロックテーマを有効化する。
	 *
	 * @return void
	 */
	public function set_up() {
		parent::set_up();
		global $wp_theme_directories;
		$this->original_theme       = get_stylesheet();
		$this->original_directories = $wp_theme_directories;
		register_theme_directory( __DIR__ . '/fixtures/themes' );
		wp_clean_themes_cache();
		switch_theme( 'vkac-block' );
		$this->login_as( 'administrator' );
	}

	/**
	 * テーマと利用者を復元する。
	 *
	 * @return void
	 */
	public function tear_down() {
		global $wp_theme_directories;
		switch_theme( $this->original_theme );
		$wp_theme_directories = $this->original_directories;
		wp_clean_themes_cache();
		wp_set_current_user( 0 );
		parent::tear_down();
	}

	/**
	 * テーマの初回保存、既存更新、履歴からの復元とリセットを確認する。
	 *
	 * @return void
	 */
	public function test_execute_templates() {
		foreach ( array(
			'template'      => 'index',
			'template-part' => 'header',
		) as $resource => $slug ) {
			$type     = SiteEditorAbilities::resources()[ $resource ]['type'];
			$id       = 'vkac-block//' . $slug;
			$original = get_block_template( $id, $type )->content;
			$input    = array(
				'id'      => $id,
				'content' => '<!-- wp:paragraph --><p>First \\ " edit</p><!-- /wp:paragraph -->',
			);
			$updated  = $this->run_ability( 'vk-ai-connector-core/update-' . $resource, $input );
			$this->assertNotWPError( $updated );
			$this->assertSame( 'custom', $updated['source'] );
			$fetched = $this->run_ability( 'vk-ai-connector-core/get-' . $resource, array( 'id' => $id ) );
			$this->assertSame( $input['content'], $fetched['content']['raw'] );
			$template = get_block_template( $id, $type );
			$this->assertSame( $input['content'], $template->content );
			$this->assertContains( 'vkac-block', wp_get_object_terms( $template->wp_id, 'wp_theme', array( 'fields' => 'names' ) ) );
			if ( 'template-part' === $resource ) {
				$this->assertSame( 'header', $template->area );
				$this->assertContains( 'header', wp_get_object_terms( $template->wp_id, 'wp_template_part_area', array( 'fields' => 'names' ) ) );
			}

			// 本体の初回保存では履歴を作らず、ファイルの原本をリセット元として扱う.
			$this->assertEmpty( wp_get_post_revisions( $template->wp_id ) );
			$first_content    = $input['content'];
			$input['content'] = '<!-- wp:paragraph --><p>Second edit</p><!-- /wp:paragraph -->';
			$this->assertNotWPError( $this->run_ability( 'vk-ai-connector-core/update-' . $resource, $input ) );
			$revisions = wp_get_post_revisions( $template->wp_id );
			$this->assertContains( $first_content, wp_list_pluck( $revisions, 'post_content' ) );
			$this->assertNotContains( $original, wp_list_pluck( $revisions, 'post_content' ) );
			$count            = count( $revisions );
			$input['content'] = '<!-- wp:paragraph --><p>Third edit</p><!-- /wp:paragraph -->';
			$this->assertNotWPError( $this->run_ability( 'vk-ai-connector-core/update-' . $resource, $input ) );
			$this->assertGreaterThan( $count, count( wp_get_post_revisions( $template->wp_id ) ) );
			foreach ( $revisions as $revision ) {
				if ( $revision->post_content === $first_content ) {
					$this->assertSame( $template->wp_id, wp_restore_post_revision( $revision->ID ) );
				}
			}
			$this->assertSame( $first_content, get_post( $template->wp_id )->post_content );

			$reset = $this->run_ability( 'vk-ai-connector-core/reset-' . $resource, array( 'id' => $id ) );
			$this->assertNotWPError( $reset );
			$this->assertSame( 'theme', $reset['source'] );
			$this->assertSame( $original, $reset['content']['raw'] );
			$this->assertNull( get_post( $template->wp_id ) );
			$reset_again = $this->run_ability( 'vk-ai-connector-core/reset-' . $resource, array( 'id' => $id ) );
			$this->assertNotWPError( $reset_again );
			$this->assertSame( $original, $reset_again['content']['raw'] );
		}
	}

	/**
	 * ナビゲーションの更新・履歴復元と、取得内容・ページ指定を確認する。
	 *
	 * @return void
	 */
	public function test_execute_navigation() {
		$before = '<!-- wp:navigation-link {"label":"Home","url":"/"} /-->';
		$id     = self::factory()->post->create(
			array(
				'post_type'    => 'wp_navigation',
				'post_status'  => 'publish',
				'post_content' => $before,
			)
		);
		$after  = $before . '<!-- wp:navigation-link {"label":"News","url":"/news/"} /-->';
		$result = $this->run_ability(
			'vk-ai-connector-core/update-navigation',
			array(
				'id'      => $id,
				'content' => $after,
			)
		);
		$this->assertNotWPError( $result );
		$this->assertSame( $after, get_post( $id )->post_content );
		$revisions = wp_get_post_revisions( $id );
		$this->assertContains( $before, wp_list_pluck( $revisions, 'post_content' ) );
		foreach ( $revisions as $revision ) {
			if ( $before === $revision->post_content ) {
				wp_restore_post_revision( $revision->ID );
			}
		}
		$this->assertSame( $before, get_post( $id )->post_content );
		$result = $this->run_ability( 'vk-ai-connector-core/get-navigation', array( 'id' => $id ) );
		$this->assertNotWPError( $result );
		$this->assertSame( $before, $result['content']['raw'] );

		// 取得件数とページが効くことを、異なる内容の2件で確認する.
		$second_id = self::factory()->post->create(
			array(
				'post_type'    => 'wp_navigation',
				'post_status'  => 'publish',
				'post_date'    => '2000-01-01 00:00:00',
				'post_content' => $after,
			)
		);
		$list      = $this->run_ability( 'vk-ai-connector-core/list-navigation', array( 'per_page' => 1 ) );
		$this->assertNotWPError( $list );
		$this->assertCount( 1, $list['items'] );
		$this->assertSame( 2, $list['total'] );
		$this->assertSame( $id, $list['items'][0]['id'] );
		$this->assertSame( $before, $list['items'][0]['content']['raw'] );
		$list = $this->run_ability(
			'vk-ai-connector-core/list-navigation',
			array(
				'per_page' => 1,
				'page'     => 2,
			)
		);
		$this->assertNotWPError( $list );
		$this->assertCount( 1, $list['items'] );
		$this->assertSame( 2, $list['total'] );
		$this->assertSame( $second_id, $list['items'][0]['id'] );
		$this->assertSame( $after, $list['items'][0]['content']['raw'] );
		$this->assertWPError(
			$this->run_ability(
				'vk-ai-connector-core/list-navigation',
				array(
					'per_page' => 1,
					'page'     => 3,
				)
			)
		);
	}

	/**
	 * 全操作の登録・WordPress 権限・個別 AI 許可を確認する。
	 *
	 * @return void
	 */
	public function test_register_and_can_operate() {
		$admin = get_current_user_id();
		foreach ( SiteEditorAbilities::resources() as $resource => $definition ) {
			foreach ( 'navigation' === $resource ? array( 'list', 'get', 'update' ) : array( 'list', 'get', 'update', 'reset' ) as $operation ) {
				$name    = $operation . '-' . ( 'list' === $operation ? $definition['route'] : $resource );
				$ability = wp_get_ability( 'vk-ai-connector-core/' . $name );
				$input   = 'list' === $operation ? array() : array( 'id' => 'navigation' === $resource ? 1 : 'vkac-block//index' );
				$this->assertNotNull( $ability );
				$item = AiPermissions::items()[ str_replace( '-', '_', $name ) ];
				if ( 'update' === $operation ) {
					$this->assertStringContainsString( 'immediately', $ability->get_description() );
					$this->assertStringContainsString( 'immediately', $item['note'] );
				} elseif ( 'reset' === $operation ) {
					$this->assertStringContainsString( 'revision history', $ability->get_description() );
					$this->assertStringContainsString( 'cannot be undone', $ability->get_description() );
					$this->assertStringContainsString( 'revision history', $item['note'] );
					$this->assertStringContainsString( 'cannot be undone', $item['note'] );
					$this->assertFalse( $item['default_denied'] );
				} else {
					$this->assertSame( '', $item['note'] );
				}
				$this->assertTrue( $ability->get_meta()['mcp']['public'] );
				$this->assertSame( in_array( $operation, array( 'list', 'get' ), true ), $ability->get_meta()['annotations']['readonly'] );
				$this->assertTrue( $ability->check_permissions( $input ) );
				$this->login_as( 'editor' );
				$this->assertWPError( $ability->check_permissions( $input ) );
				wp_set_current_user( $admin );
				AiPermissions::save( $admin, 'select', array() );
				$this->assertSame( 'vk_ai_connector_core_ai_operation_denied', $this->error_code( $ability->check_permissions( $input ) ) );
				AiPermissions::save( $admin, 'select', array( str_replace( '-', '_', $name ) ) );
				$this->assertTrue( $ability->check_permissions( $input ) );
				AiPermissions::save( $admin, 'all', array() );
			}
		}
	}

	/**
	 * 不正 ID、他テーマ、存在しない対象とリセット元なしを拒否する。
	 *
	 * @return void
	 */
	public function test_execute_errors_and_lists() {
		foreach ( array( 'template', 'template-part' ) as $resource ) {
			$list = $this->run_ability( 'vk-ai-connector-core/list-' . SiteEditorAbilities::resources()[ $resource ]['route'], array() );
			$this->assertNotWPError( $list );
			$this->assertNotEmpty( $list['items'] );
			$this->assertArrayHasKey( 'raw', $list['items'][0]['content'] );
			foreach ( array( 'bad', 'other//index', 'vkac-block//../index', 'vkac-block//missing' ) as $id ) {
				foreach ( array( 'get', 'update', 'reset' ) as $operation ) {
					$this->assertWPError(
						$this->run_ability(
							'vk-ai-connector-core/' . $operation . '-' . $resource,
							array(
								'id'      => $id,
								'content' => '',
							)
						)
					);
				}
			}
			$type = SiteEditorAbilities::resources()[ $resource ]['type'];
			$id   = self::factory()->post->create(
				array(
					'post_type'   => $type,
					'post_name'   => 'user-created',
					'post_status' => 'publish',
				)
			);
			wp_set_object_terms( $id, 'vkac-block', 'wp_theme' );
			$this->assertWPError( $this->run_ability( 'vk-ai-connector-core/reset-' . $resource, array( 'id' => 'vkac-block//user-created' ) ) );
			$this->assertNotNull( get_post( $id ) );
		}
		foreach ( array( 999999, self::factory()->post->create() ) as $id ) {
			$this->assertWPError( $this->run_ability( 'vk-ai-connector-core/get-navigation', array( 'id' => $id ) ) );
		}
	}
	/**
	 * クラシックテーマでテンプレート操作を明確に拒否する。
	 *
	 * @return void
	 */
	public function test_execute_classic_theme() {
		switch_theme( 'vkac-classic' );
		$this->assertFalse( wp_is_block_theme() );
		foreach ( array( 'template', 'template-part' ) as $entity ) {
			foreach ( array( 'list', 'get', 'update', 'reset' ) as $operation ) {
				$name  = $operation . '-' . ( 'list' === $operation ? SiteEditorAbilities::resources()[ $entity ]['route'] : $entity );
				$input = 'list' === $operation ? array() : array( 'id' => 'vkac-classic//index' );
				if ( 'update' === $operation ) {
					$input['content'] = '';
				}
				$this->assertSame( 'vk_ai_connector_core_block_theme_required', $this->error_code( $this->run_ability( 'vk-ai-connector-core/' . $name, $input ) ) );
			}
		}
		$this->assertNotWPError( $this->run_ability( 'vk-ai-connector-core/list-navigation', array() ) );
	}
}
