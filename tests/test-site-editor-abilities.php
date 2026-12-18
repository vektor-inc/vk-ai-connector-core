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
			$invalid_ids = array(
				'bad'                              => 'invalid_template_id',
				'other//index'                     => 'invalid_template_id',
				'vkac-block//../index'             => 'invalid_template_id',
				'vkac-block//%2e%2e/index'         => 'invalid_template_id',
				'vkac-block//%2E%2E%2Findex'       => 'invalid_template_id',
				'vkac-block//header%2fextra'       => 'invalid_template_id',
				'vkac-block//%252e%252e%252findex' => 'invalid_template_id',
				'vkac-block//header%5c'            => 'invalid_template_id',
				'vkac-block//header%'              => 'invalid_template_id',
				'vkac-block//header%2'             => 'invalid_template_id',
				'vkac-block//header%zz'            => 'invalid_template_id',
				'vkac-block//missing'              => 'site_editor_not_found',
			);
			foreach ( $invalid_ids as $id => $expected ) {
				foreach ( array( 'get', 'update', 'reset' ) as $operation ) {
					$input = array( 'id' => $id );
					if ( 'update' === $operation ) {
						$input['content'] = '';
					}
					$this->assertSame( 'vk_ai_connector_core_' . $expected, $this->error_code( $this->run_ability( 'vk-ai-connector-core/' . $operation . '-' . $resource, $input ) ), $operation . ': ' . $id );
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
			$this->assertSame( 'vk_ai_connector_core_no_theme_template', $this->error_code( $this->run_ability( 'vk-ai-connector-core/reset-' . $resource, array( 'id' => 'vkac-block//user-created' ) ) ) );
			$this->assertNotNull( get_post( $id ) );
		}
		foreach ( array( 999999, self::factory()->post->create() ) as $id ) {
			$this->assertSame( 'vk_ai_connector_core_site_editor_not_found', $this->error_code( $this->run_ability( 'vk-ai-connector-core/get-navigation', array( 'id' => $id ) ) ) );
		}
	}

	/**
	 * プラグインの同名テンプレートがあってもテーマファイルなしの投稿と履歴を残す。
	 *
	 * @return void
	 */
	public function test_execute_reset_without_theme_file() {
		$registered = register_block_template( 'vkac-test//user-created', array( 'content' => '<!-- wp:paragraph --><p>Plugin</p><!-- /wp:paragraph -->' ) );
		$this->assertNotWPError( $registered );
		try {
			foreach ( array( 'template', 'template-part' ) as $resource ) {
				$type = SiteEditorAbilities::resources()[ $resource ]['type'];
				$id   = self::factory()->post->create(
					array(
						'post_type'    => $type,
						'post_name'    => 'user-created',
						'post_status'  => 'publish',
						'post_content' => '<!-- wp:paragraph --><p>Custom</p><!-- /wp:paragraph -->',
					)
				);
				wp_set_object_terms( $id, 'vkac-block', 'wp_theme' );
				$revision_id = wp_save_post_revision( $id );
				$this->assertNotEmpty( $revision_id );
				$this->assertNotWPError( $revision_id );
				$revisions = wp_get_post_revisions( $id );
				$template  = get_block_template( 'vkac-block//user-created', $type );
				$this->assertSame( 'custom', $template->source );
				$this->assertFalse( $template->has_theme_file );
				$this->assertNotNull( get_block_file_template( 'vkac-block//user-created', $type ) );

				$result = $this->run_ability( 'vk-ai-connector-core/reset-' . $resource, array( 'id' => 'vkac-block//user-created' ) );
				$this->assertSame( 'vk_ai_connector_core_no_theme_template', $this->error_code( $result ) );
				$this->assertSame( $template->content, get_post( $id )->post_content );
				$this->assertEquals( $revisions, wp_get_post_revisions( $id ) );
			}
		} finally {
			unregister_block_template( 'vkac-test//user-created' );
		}
	}

	/**
	 * 履歴保存の失敗で更新を止め、同じ履歴がある場合は更新を続ける。
	 *
	 * @return void
	 */
	public function test_execute_update_revision_error() {
		foreach ( SiteEditorAbilities::resources() as $resource => $definition ) {
			$post_id = self::factory()->post->create(
				array(
					'post_type'    => $definition['type'],
					'post_name'    => 'revision-test',
					'post_status'  => 'publish',
					'post_content' => '<!-- wp:paragraph --><p>Before</p><!-- /wp:paragraph -->',
				)
			);
			wp_set_object_terms( $post_id, 'vkac-block', 'wp_theme' );
			// 初期履歴を除き、次の履歴作成で確実に失敗させる.
			foreach ( wp_get_post_revisions( $post_id ) as $revision ) {
				wp_delete_post_revision( $revision->ID );
			}
			$before        = get_post( $post_id )->post_content;
			$input         = array(
				'id'      => 'navigation' === $resource ? $post_id : 'vkac-block//revision-test',
				'content' => '<!-- wp:paragraph --><p>After</p><!-- /wp:paragraph -->',
			);
			$fail_revision = static function ( $maybe_empty, $postarr ) use ( $post_id ) {
				return 'revision' === $postarr['post_type'] && $post_id === $postarr['post_parent'] ? true : $maybe_empty;
			};
			add_filter( 'wp_insert_post_empty_content', $fail_revision, 10, 2 );
			try {
				$result = $this->run_ability( 'vk-ai-connector-core/update-' . $resource, $input );
				$this->assertSame( 'empty_content', $this->error_code( $result ) );
				$this->assertSame( $before, get_post( $post_id )->post_content );
			} finally {
				remove_filter( 'wp_insert_post_empty_content', $fail_revision, 10 );
			}

			// 変更なしで履歴保存が null でも、更新は成功する.
			$this->assertNotWPError( wp_save_post_revision( $post_id ) );
			$this->assertNull( wp_save_post_revision( $post_id ) );
			$this->assertNotWPError( $this->run_ability( 'vk-ai-connector-core/update-' . $resource, $input ) );
			$this->assertSame( $input['content'], get_post( $post_id )->post_content );
		}
	}

	/**
	 * 一覧の通常スラッグと日本語のエンコード済み ID で取得・更新できる。
	 *
	 * @return void
	 */
	public function test_execute_encoded_template_id() {
		foreach ( array( 'template', 'template-part' ) as $resource ) {
			$type = SiteEditorAbilities::resources()[ $resource ]['type'];
			foreach ( array( 'header', rawurlencode( '日本語' ) ) as $slug ) {
				$post_id = self::factory()->post->create(
					array(
						'post_type'    => $type,
						'post_name'    => strtolower( $slug ),
						'post_status'  => 'publish',
						'post_content' => '<!-- wp:paragraph --><p>Encoded</p><!-- /wp:paragraph -->',
					)
				);
				wp_set_object_terms( $post_id, 'vkac-block', 'wp_theme' );
				$list = $this->run_ability( 'vk-ai-connector-core/list-' . SiteEditorAbilities::resources()[ $resource ]['route'], array() );
				$this->assertNotWPError( $list );
				$id = 'vkac-block//' . get_post( $post_id )->post_name;
				$this->assertContains( $id, wp_list_pluck( $list['items'], 'id' ) );
				$result = $this->run_ability( 'vk-ai-connector-core/get-' . $resource, array( 'id' => $id ) );
				$this->assertNotWPError( $result );
				$this->assertSame( get_post( $post_id )->post_content, $result['content']['raw'] );
				$input = array(
					'id'      => $id,
					'content' => '<!-- wp:paragraph --><p>Updated</p><!-- /wp:paragraph -->',
				);
				$this->assertNotWPError( $this->run_ability( 'vk-ai-connector-core/update-' . $resource, $input ) );
				$this->assertSame( $input['content'], get_post( $post_id )->post_content );
			}
		}
	}

	/**
	 * エンコードされた ASCII スラッグの取得・更新・リセットが別投稿に届かない。
	 *
	 * @return void
	 */
	public function test_execute_percent_encoded_ascii_template_id() {
		foreach ( array(
			'template'      => array( 'index', 'in%64ex' ),
			'template-part' => array( 'header', 'he%61der' ),
		) as $resource => $slugs ) {
			$type     = SiteEditorAbilities::resources()[ $resource ]['type'];
			$post_ids = array();
			// デコードすると同名になる二つの投稿を、異なる内容で用意する.
			foreach ( $slugs as $slug ) {
				$post_id           = self::factory()->post->create(
					array(
						'post_type'    => $type,
						'post_name'    => $slug,
						'post_status'  => 'publish',
						'post_content' => '<!-- wp:paragraph --><p>' . $slug . '</p><!-- /wp:paragraph -->',
					)
				);
				$post_ids[ $slug ] = $post_id;
				wp_set_object_terms( $post_id, 'vkac-block', 'wp_theme' );
				$this->assertSame( $slug, get_post( $post_id )->post_name );
			}
			$plain_id      = $post_ids[ $slugs[0] ];
			$encoded_id    = $post_ids[ $slugs[1] ];
			$plain_content = get_post( $plain_id )->post_content;
			$original      = get_post( $encoded_id )->post_content;
			$id            = 'vkac-block//' . $slugs[1];
			$theme_content = get_block_file_template( $id, $type )->content;
			$revisions     = array_keys( wp_get_post_revisions( $plain_id ) );

			// 取得・更新・削除の各段階で、指定した投稿だけが対象になることを確認する.
			foreach ( array( 'get', 'update', 'reset' ) as $operation ) {
				$input = array( 'id' => $id );
				if ( 'update' === $operation ) {
					$input['content'] = '<!-- wp:paragraph --><p>Updated encoded slug</p><!-- /wp:paragraph -->';
				}
				$result = $this->run_ability( 'vk-ai-connector-core/' . $operation . '-' . $resource, $input );
				$this->assertNotWPError( $result );
				$this->assertSame( $id, $result['id'] );
				$this->assertSame( $plain_content, get_post( $plain_id )->post_content );
				$this->assertSame( $revisions, array_keys( wp_get_post_revisions( $plain_id ) ) );
				if ( 'reset' === $operation ) {
					$this->assertNull( get_post( $encoded_id ) );
					$this->assertSame( 'theme', $result['source'] );
					$this->assertSame( $theme_content, $result['content']['raw'] );
				} else {
					$expected = 'get' === $operation ? $original : $input['content'];
					$this->assertSame( $encoded_id, $result['wp_id'] );
					$this->assertSame( $expected, $result['content']['raw'] );
					$this->assertSame( $expected, get_post( $encoded_id )->post_content );
				}
			}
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
