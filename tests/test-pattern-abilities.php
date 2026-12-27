<?php
/**
 * パターン（wp_block）の道具のテスト.
 *
 * @package vk-ai-connector-core
 */

use VektorInc\AiConnectorCore\Content\PatternAbilities;
use VektorInc\AiConnectorCore\OAuth\OauthConsentText;
use VektorInc\AiConnectorCore\Permissions\AiPermissions;

/**
 * 一覧・取得・書き換えの権限、保存内容、許可の組み合わせを検査する.
 */
class PatternAbilitiesTest extends WP_UnitTestCase {

	use VK_AI_Connector_Core_Ability_Test_Helpers;

	/**
	 * パターンを作る.
	 *
	 * @param array<string, mixed> $args 投稿の指定。sync は同期の保存値（空なら保存しない）.
	 * @return int パターンの ID.
	 */
	private function create_pattern( $args = array() ) {
		$sync = isset( $args['sync'] ) ? $args['sync'] : '';
		unset( $args['sync'] );
		if ( isset( $args['post_status'] ) && 'future' === $args['post_status'] ) {
			$args['post_date'] = gmdate( 'Y-m-d H:i:s', time() + DAY_IN_SECONDS );
		}
		$post_id = self::factory()->post->create(
			array_merge(
				array(
					'post_type'    => 'wp_block',
					'post_status'  => 'publish',
					'post_title'   => 'pattern',
					'post_content' => '<!-- wp:paragraph --><p>before</p><!-- /wp:paragraph -->',
				),
				$args
			)
		);
		if ( '' !== $sync ) {
			update_post_meta( $post_id, 'wp_pattern_sync_status', $sync );
		}
		return $post_id;
	}

	/**
	 * 同期の保存値ごとの判定.
	 *
	 * @return void
	 */
	public function test_is_synced() {
		$cases = array(
			array(
				'test_condition_name' => '保存値なし => 同期',
				'sync'                => '',
				'expected'            => true,
			),
			array(
				'test_condition_name' => 'partial => 同期',
				'sync'                => 'partial',
				'expected'            => true,
			),
			array(
				'test_condition_name' => 'unsynced => 同期していない',
				'sync'                => 'unsynced',
				'expected'            => false,
			),
		);
		foreach ( $cases as $case ) {
			$post_id = $this->create_pattern( array( 'sync' => $case['sync'] ) );
			$this->assertSame( $case['expected'], PatternAbilities::is_synced( $post_id ), $case['test_condition_name'] );
		}
	}

	/**
	 * 役割・自分と他人・状態ごとに、読み取りと書き換えの可否を確かめる.
	 *
	 * @return void
	 */
	public function test_get_pattern() {
		$all = array( 'publish', 'draft', 'pending', 'private', 'future' );
		// 役割ごとの、読める状態と書き換えられる状態.
		$cases = array(
			'administrator' => array(
				'own_read'   => $all,
				'own_edit'   => $all,
				'other_read' => array( 'publish', 'draft', 'pending', 'future' ),
				'other_edit' => array( 'publish', 'draft', 'pending', 'future' ),
			),
			'editor'        => array(
				'own_read'   => $all,
				'own_edit'   => $all,
				'other_read' => array( 'publish', 'draft', 'pending', 'future' ),
				'other_edit' => array( 'publish', 'draft', 'pending', 'future' ),
			),
			'author'        => array(
				'own_read'   => $all,
				'own_edit'   => $all,
				'other_read' => array( 'publish' ),
				'other_edit' => array(),
			),
			'contributor'   => array(
				'own_read'   => $all,
				'own_edit'   => array( 'draft', 'pending', 'private' ),
				'other_read' => array( 'publish' ),
				'other_edit' => array(),
			),
			'subscriber'    => array(
				'own_read'   => array(),
				'own_edit'   => array(),
				'other_read' => array(),
				'other_edit' => array(),
			),
		);
		$other = self::factory()->user->create( array( 'role' => 'author' ) );
		foreach ( $cases as $role => $expected ) {
			$user_id = $this->login_as( $role );
			foreach ( array( 'own', 'other' ) as $owner ) {
				foreach ( $all as $status ) {
					$name    = $role . ' / ' . $owner . ' / ' . $status;
					$post_id = $this->create_pattern(
						array(
							'post_author' => 'own' === $owner ? $user_id : $other,
							'post_status' => $status,
						)
					);

					// 読み取り.
					$result   = $this->run_ability( PatternAbilities::GET_ABILITY, array( 'id' => $post_id ) );
					$can_read = in_array( $status, $expected[ $owner . '_read' ], true );
					$this->assertSame( $can_read ? '' : 'vk_ai_connector_core_pattern_not_found', $this->error_code( $result ), $name . ' : 読み取り' );
					if ( $can_read ) {
						$this->assertSame( in_array( $status, $expected[ $owner . '_edit' ], true ), $result['can_edit'], $name . ' : can_edit' );
						$this->assertStringContainsString( 'before', $result['content'], $name );
						$this->assertSame( $status, $result['status'], $name );
					}

					// 書き換え。断る場合は本文が変わらない.
					$before   = get_post( $post_id )->post_content;
					$result   = $this->run_ability(
						PatternAbilities::UPDATE_ABILITY,
						array(
							'id'      => $post_id,
							'content' => 'after',
						)
					);
					$can_edit = in_array( $status, $expected[ $owner . '_edit' ], true );
					$this->assertSame( $can_edit ? '' : 'vk_ai_connector_core_pattern_not_editable', $this->error_code( $result ), $name . ' : 書き換え' );
					$this->assertSame( $can_edit ? 'after' : $before, get_post( $post_id )->post_content, $name . ' : 保存内容' );
					$this->assertSame( $status, get_post_status( $post_id ), $name . ' : 状態は変えない' );
				}
			}
		}
	}

	/**
	 * 一覧は読めるものだけを返し、総数と一致し、本文を含まない.
	 *
	 * @return void
	 */
	public function test_list_patterns() {
		$other  = self::factory()->user->create( array( 'role' => 'editor' ) );
		$public = $this->create_pattern(
			array(
				'post_title'  => 'A public',
				'post_author' => $other,
				'sync'        => 'unsynced',
			)
		);
		foreach ( array( 'draft', 'private', 'trash' ) as $status ) {
			$this->create_pattern(
				array(
					'post_title'  => 'B ' . $status,
					'post_status' => $status,
					'post_author' => $other,
				)
			);
		}
		self::factory()->post->create( array( 'post_title' => 'not a pattern' ) );
		$author = $this->login_as( 'author' );
		$own    = $this->create_pattern(
			array(
				'post_title'  => 'C own',
				'post_status' => 'draft',
				'post_author' => $author,
			)
		);

		$result = $this->run_ability( PatternAbilities::LIST_ABILITY, array() );
		$this->assertSame( array( $public, $own ), array_column( $result['patterns'], 'id' ) );
		$this->assertSame( 2, $result['total'] );
		$this->assertSame( array( false, true ), array_column( $result['patterns'], 'synced' ) );
		$this->assertSame( array( false, true ), array_column( $result['patterns'], 'can_edit' ) );
		$this->assertArrayNotHasKey( 'content', $result['patterns'][0] );

		// ページ分割しても総数は変わらない.
		$cases = array(
			1 => array( $public ),
			2 => array( $own ),
			3 => array(),
		);
		foreach ( $cases as $page => $expected ) {
			$result = $this->run_ability(
				PatternAbilities::LIST_ABILITY,
				array(
					'page'     => $page,
					'per_page' => 1,
				)
			);
			$this->assertSame( $expected, array_column( $result['patterns'], 'id' ), 'page ' . $page );
			$this->assertSame( 2, $result['total'], 'page ' . $page );
		}
	}

	/**
	 * パスワードで保護されたパターンは、編集できないユーザーには一覧にも出さない.
	 *
	 * @return void
	 */
	public function test_list_patterns_password() {
		$post_id = $this->create_pattern( array( 'post_password' => 'secret' ) );
		$cases   = array(
			'editor' => true,
			'author' => false,
		);
		foreach ( $cases as $role => $expected ) {
			$this->login_as( $role );
			$list = $this->run_ability( PatternAbilities::LIST_ABILITY, array() );
			$this->assertSame( $expected ? array( $post_id ) : array(), array_column( $list['patterns'], 'id' ), $role );
			$this->assertSame( $expected ? 1 : 0, $list['total'], $role );
			$result = $this->run_ability( PatternAbilities::GET_ABILITY, array( 'id' => $post_id ) );
			$this->assertSame( $expected ? '' : 'vk_ai_connector_core_pattern_not_found', $this->error_code( $result ), $role );
		}
	}

	/**
	 * 投稿を編集できないユーザーは一覧を使えない.
	 *
	 * @return void
	 */
	public function test_can_list() {
		$cases = array(
			'editor'      => true,
			'contributor' => true,
			'subscriber'  => false,
			''            => false,
		);
		foreach ( $cases as $role => $expected ) {
			$this->login_as( $role );
			$permission = PatternAbilities::can_list();
			$this->assertSame( $expected, ! is_wp_error( $permission ), $role );
			$this->assertSame( $expected, ! is_wp_error( PatternAbilities::list_patterns() ), $role );
		}
	}

	/**
	 * ゴミ箱・別の投稿タイプ・存在しない ID は、読み取りも書き換えも断る.
	 *
	 * @return void
	 */
	public function test_can_get() {
		$this->login_as( 'administrator' );
		$cases = array(
			array(
				'test_condition_name' => 'ゴミ箱',
				'id'                  => $this->create_pattern( array( 'post_status' => 'trash' ) ),
				'get'                 => 'vk_ai_connector_core_pattern_in_trash',
				'update'              => 'vk_ai_connector_core_pattern_in_trash',
			),
			array(
				'test_condition_name' => '記事',
				'id'                  => self::factory()->post->create( array( 'post_content' => 'post body' ) ),
				'get'                 => 'vk_ai_connector_core_pattern_not_found',
				'update'              => 'vk_ai_connector_core_pattern_not_editable',
			),
			array(
				'test_condition_name' => '存在しない ID',
				'id'                  => 999999,
				'get'                 => 'vk_ai_connector_core_pattern_not_found',
				'update'              => 'vk_ai_connector_core_pattern_not_editable',
			),
		);
		foreach ( $cases as $case ) {
			$input  = array( 'id' => $case['id'] );
			$before = get_post( $case['id'] );
			$this->assertSame( $case['get'], $this->error_code( $this->run_ability( PatternAbilities::GET_ABILITY, $input ) ), $case['test_condition_name'] );
			$input['content'] = 'after';
			$this->assertSame( $case['update'], $this->error_code( $this->run_ability( PatternAbilities::UPDATE_ABILITY, $input ) ), $case['test_condition_name'] );
			$this->assertSame( $case['update'], $this->error_code( PatternAbilities::update_pattern( $input ) ), $case['test_condition_name'] . ' : 直接実行' );
			if ( $before ) {
				$this->assertSame( $before->post_content, get_post( $case['id'] )->post_content, $case['test_condition_name'] );
			}
		}
	}

	/**
	 * 公開中の同期パターンは 2 項目、それ以外は 1 項目を任せていれば書き換えられる.
	 *
	 * @return void
	 */
	public function test_update_pattern() {
		$user_id  = $this->login_as( 'editor' );
		$patterns = array(
			// 説明 => 状態・同期の保存値・公開中の記事の項目が要るか.
			'公開中・同期'      => array( 'publish', '', true ),
			'公開中・partial' => array( 'publish', 'partial', true ),
			'予約・同期'       => array( 'future', '', true ),
			'非公開・同期'      => array( 'private', '', true ),
			'下書き・同期'      => array( 'draft', '', false ),
			'レビュー待ち・同期'   => array( 'pending', '', false ),
			'公開中・同期していない' => array( 'publish', 'unsynced', false ),
		);
		$settings = array(
			array( 'select', array( 'update_pattern', 'live' ), true, true ),
			array( 'select', array( 'update_pattern' ), true, false ),
			array( 'select', array( 'live' ), false, false ),
			array( 'select', array(), false, false ),
			array( 'all', array(), true, true ),
		);
		foreach ( $patterns as $name => list( $status, $sync, $needs_live ) ) {
			foreach ( $settings as list( $mode, $allowed, $one_item_result, $two_items_result ) ) {
				$label    = $name . ' / ' . $mode . ' / ' . implode( '+', $allowed );
				$expected = $needs_live ? $two_items_result : $one_item_result;
				AiPermissions::save( $user_id, $mode, $allowed );

				// 道具の権限チェックを通る経路と、実行を直接呼ぶ経路の両方.
				foreach ( array( 'ability', 'execute' ) as $route ) {
					$post_id = $this->create_pattern(
						array(
							'post_author' => $user_id,
							'post_status' => $status,
							'sync'        => $sync,
						)
					);
					$input   = array(
						'id'      => $post_id,
						'content' => 'after',
					);
					$before  = get_post( $post_id )->post_content;
					$result  = 'ability' === $route ? $this->run_ability( PatternAbilities::UPDATE_ABILITY, $input ) : PatternAbilities::update_pattern( $input );
					$this->assertSame( $expected ? '' : 'vk_ai_connector_core_ai_operation_denied', $this->error_code( $result ), $label . ' / ' . $route );
					$this->assertSame( $expected ? 'after' : $before, get_post( $post_id )->post_content, $label . ' / ' . $route );
					$this->assertSame( $status, get_post_status( $post_id ), $label . ' / 状態' );
					$this->assertSame( 'pattern', get_post( $post_id )->post_title, $label . ' / タイトル' );
					$this->assertSame( $sync, get_post_meta( $post_id, 'wp_pattern_sync_status', true ), $label . ' / 同期' );

					// 一覧と読み取りは設定に関係なく使える.
					$this->assertSame( '', $this->error_code( $this->run_ability( PatternAbilities::GET_ABILITY, array( 'id' => $post_id ) ) ), $label );
					$this->assertSame( '', $this->error_code( $this->run_ability( PatternAbilities::LIST_ABILITY, array() ) ), $label );
				}
			}
		}
	}

	/**
	 * 初回の書き換えでも、書き換え前の内容を履歴から復元できる.
	 *
	 * @return void
	 */
	public function test_update_pattern_revision() {
		$this->login_as( 'administrator' );
		$post_id = $this->create_pattern();
		$before  = get_post( $post_id )->post_content;
		$this->assertCount( 0, wp_get_post_revisions( $post_id ) );
		$this->assertSame(
			'',
			$this->error_code(
				$this->run_ability(
					PatternAbilities::UPDATE_ABILITY,
					array(
						'id'      => $post_id,
						'content' => 'after',
					)
				)
			)
		);
		$revisions = array_filter(
			wp_get_post_revisions( $post_id ),
			static function ( $revision ) use ( $before ) {
				return $revision->post_content === $before;
			}
		);
		$this->assertNotEmpty( $revisions );
		wp_restore_post_revision( reset( $revisions )->ID );
		$this->assertSame( $before, get_post( $post_id )->post_content );
	}

	/**
	 * 履歴を保存できないときは書き換えない.
	 *
	 * @return void
	 */
	public function test_update_pattern_revision_failure() {
		$this->login_as( 'administrator' );
		$post_id = $this->create_pattern();
		$before  = get_post( $post_id )->post_content;
		add_filter(
			'wp_insert_post_empty_content',
			static function ( $maybe_empty, $postarr ) {
				return 'revision' === $postarr['post_type'] ? true : $maybe_empty;
			},
			10,
			2
		);
		$result = PatternAbilities::update_pattern(
			array(
				'id'      => $post_id,
				'content' => 'after',
			)
		);
		$this->assertWPError( $result );
		$this->assertSame( $before, get_post( $post_id )->post_content );
	}

	/**
	 * 本文のバックスラッシュとブロックの metadata は保ち、投稿者の script は除く.
	 *
	 * @return void
	 */
	public function test_update_pattern_content() {
		$block = '<!-- wp:paragraph {"metadata":{"name":"catch","bindings":{"__default":{"source":"core/pattern-overrides"}}}} --><p>C:\\temp\\new \\\\ "quote"</p><!-- /wp:paragraph -->';
		$cases = array(
			array(
				'test_condition_name' => 'バックスラッシュと metadata を保つ',
				'role'                => 'editor',
				'content'             => $block,
				'expected'            => $block,
			),
			array(
				'test_condition_name' => '投稿者の script は除く',
				'role'                => 'author',
				'content'             => '<p>safe</p><script>alert(1)</script>',
				'expected'            => '<p>safe</p>',
			),
		);
		foreach ( $cases as $case ) {
			$user_id = $this->login_as( $case['role'] );
			$post_id = $this->create_pattern( array( 'post_author' => $user_id ) );
			$result  = $this->run_ability(
				PatternAbilities::UPDATE_ABILITY,
				array(
					'id'      => $post_id,
					'content' => $case['content'],
				)
			);
			$this->assertSame( $case['expected'], $result['content'], $case['test_condition_name'] );
			$this->assertSame( $case['expected'], get_post( $post_id )->post_content, $case['test_condition_name'] );
		}
	}

	/**
	 * 記事用の道具は、引き続きパターンを扱わない.
	 *
	 * @return void
	 */
	public function test_post_abilities_refuse_patterns() {
		$this->login_as( 'administrator' );
		$post_id = $this->create_pattern( array( 'post_status' => 'draft' ) );
		$before  = get_post( $post_id )->post_content;
		foreach ( array( 'get-post', 'update-post', 'publish-post', 'trash-post' ) as $name ) {
			$input = array( 'id' => $post_id );
			if ( 'update-post' === $name ) {
				$input['content'] = 'after';
			}
			$this->assertWPError( $this->run_ability( 'vk-ai-connector-core/' . $name, $input ), $name );
		}
		$this->assertSame( $before, get_post( $post_id )->post_content );
		$this->assertSame( 'draft', get_post_status( $post_id ) );
	}

	/**
	 * 許可画面の文は、任せている項目で出し分ける.
	 *
	 * @return void
	 */
	public function test_consent_text() {
		$user_id = self::factory()->user->create();
		wp_set_current_user( $user_id );
		foreach ( array( 'en_US', 'ja' ) as $language ) {
			$locale_filter = static function () use ( $language ) {
				return $language;
			};
			add_filter( 'locale', $locale_filter );
			try {
				if ( 'ja' === $language ) {
					OauthConsentText::vk_ai_connector_core_load_textdomain();
				}
				$ja    = 'ja' === $language;
				$label = $ja ? 'パターン（複数のページで使い回すブロックのまとまり）を書き換える' : 'Rewrite patterns (reusable groups of blocks used on multiple pages)';
				$both  = $ja ? '同期パターンを書き換えると、使っているすべてのページにすぐ反映されます。' : 'Rewriting a synced pattern immediately changes every page that uses it.';
				$only  = $ja ? '公開中の同期パターンは、「公開中の記事を書き換える」も任せるまで書き換えられません。' : 'Published synced patterns cannot be rewritten until "Rewrite published posts" is also entrusted.';
				$read  = $ja ? '記事とパターン（下書きを含む）を読み、サイト情報を知る' : 'Read posts and patterns (including drafts) and site information';
				$cases = array(
					array( array( 'update_pattern', 'live' ), true, false ),
					array( array( 'update_pattern' ), false, true ),
					array( array( 'live' ), false, false ),
					array( array(), false, false ),
				);
				foreach ( $cases as list( $allowed, $has_both, $has_only ) ) {
					AiPermissions::save( $user_id, 'select', $allowed );
					// 日本語の改行抑制の不可視文字を除いて比べる.
					$text = str_replace( "\u{2060}", '', OauthConsentText::vk_ai_connector_core_get_consent_text() );
					$name = $language . ' / ' . implode( '+', $allowed );
					$this->assertStringContainsString( $read, $text, $name );
					$this->assertStringContainsString( $label, $text, $name );
					$this->assertSame( $has_both ? 1 : 0, substr_count( $text, $both ), $name );
					$this->assertSame( $has_only ? 1 : 0, substr_count( $text, $only ), $name );
				}
			} finally {
				remove_filter( 'locale', $locale_filter );
				unload_textdomain( 'vk-ai-connector-core' );
			}
		}
	}
}
