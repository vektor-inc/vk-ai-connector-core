<?php
/**
 * パターン（wp_block）の道具のテスト.
 *
 * @package vk-ai-connector-core
 */

use VektorInc\AiConnectorCore\Content\PatternAbilities;
use VektorInc\AiConnectorCore\Content\PatternReferences;
use VektorInc\AiConnectorCore\Content\PostTypes;
use VektorInc\AiConnectorCore\OAuth\OauthConsentText;
use VektorInc\AiConnectorCore\Permissions\AiPermissions;

/**
 * 一覧・取得・書き換えの権限、保存内容、許可の組み合わせを検査する.
 */
class PatternAbilitiesTest extends WP_UnitTestCase {
	// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.SlowDBQuery -- 別のリクエストの変更を、キャッシュを消さずに模すため.
	// phpcs:disable WordPress.WP.AlternativeFunctions -- テスト用のテーマのファイルを一時フォルダーに作るため.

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
				'test_condition_name' => '自動下書き',
				'id'                  => $this->create_pattern( array( 'post_status' => 'auto-draft' ) ),
				'get'                 => 'vk_ai_connector_core_pattern_not_found',
				'update'              => 'vk_ai_connector_core_pattern_not_editable',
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
			// 説明 => 状態・同期の保存値・公開中の記事の項目が要るか・参照の有無.
			'公開中・同期'              => array( 'publish', '', true ),
			'公開中・partial'         => array( 'publish', 'partial', true ),
			'予約・同期'               => array( 'future', '', true ),
			'非公開・同期'              => array( 'private', '', true ),
			'下書き・同期'              => array( 'draft', '', false ),
			'レビュー待ち・同期'           => array( 'pending', '', false ),
			'公開中・同期していない'         => array( 'publish', 'unsynced', false ),
			'公開中・同期していない・参照あり'    => array( 'publish', 'unsynced', true, true ),
			'予約・同期していない・参照あり'     => array( 'future', 'unsynced', true, true ),
			'非公開・同期していない・参照あり'    => array( 'private', 'unsynced', true, true ),
			'下書き・同期していない・参照あり'    => array( 'draft', 'unsynced', false, true ),
			'レビュー待ち・同期していない・参照あり' => array( 'pending', 'unsynced', false, true ),
		);
		$settings = array(
			array( 'select', array( 'update_pattern', 'live' ), true, true ),
			array( 'select', array( 'update_pattern' ), true, false ),
			array( 'select', array( 'live' ), false, false ),
			array( 'select', array(), false, false ),
			array( 'all', array(), true, true ),
		);
		foreach ( $patterns as $name => $pattern ) {
			list( $status, $sync, $needs_live ) = $pattern;
			$referenced                         = ! empty( $pattern[3] );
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
					if ( $referenced ) {
						self::factory()->post->create( array( 'post_content' => '<!-- wp:block {"ref":' . $post_id . '} /-->' ) );
					}
					$input  = array(
						'id'      => $post_id,
						'content' => 'after',
					);
					$before = get_post( $post_id )->post_content;
					$result = 'ability' === $route ? $this->run_ability( PatternAbilities::UPDATE_ABILITY, $input ) : PatternAbilities::update_pattern( $input );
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
	 * 本体と同じ解釈で、参照になる書き方とならない書き方を判定する.
	 *
	 * @return void
	 */
	public function test_content_references() {
		$id    = $this->create_pattern();
		$cases = array(
			// 受理する形.
			array( 'ブロックだけ', '<!-- wp:block {"ref":%d} /-->', true ),
			array( '文字列の ID', '<!-- wp:block {"ref":"%d"} /-->', true ),
			array( '小数表記の ID', '<!-- wp:block {"ref":%d.0} /-->', true ),
			array( '名前空間つき', '<!-- wp:core/block {"ref":%d} /-->', true ),
			array( '属性の順序が後ろ', '<!-- wp:block {"content":{"a":{"content":"x"}},"ref":%d} /-->', true ),
			array( '空白と改行', "<!--   wp:block\n{ \"ref\" : %d }\n/-->", true ),
			array( '開始と終了の組', '<!-- wp:block {"ref":%d} --><!-- /wp:block -->', true ),
			array( '入れ子', '<!-- wp:group --><div><!-- wp:block {"ref":%d} /--></div><!-- /wp:group -->', true ),
			// 受理しない形.
			array( '前方一致する別の ID', '<!-- wp:block {"ref":%d0} /-->', false ),
			array( '数字の後ろに文字', '<!-- wp:block {"ref":"%dabc"} /-->', false ),
			array( '別の名前空間のブロック', '<!-- wp:my/block {"ref":%d} /-->', false ),
			array( '名前が前方一致するブロック', '<!-- wp:block-list {"ref":%d} /-->', false ),
			array( '別のブロックの ref', '<!-- wp:navigation {"ref":%d} /-->', false ),
			array( 'ref が深い階層', '<!-- wp:block {"content":{"ref":%d}} /-->', false ),
			array( 'ref が配列', '<!-- wp:block {"ref":[%d]} /-->', false ),
			array( 'コメントでない文字列', '<p>wp:block {"ref":%d}</p>', false ),
			array( '属性の後ろに空白が無く、ブロックにならない', '<!-- wp:block {"ref":%d}/-->', false ),
		);
		foreach ( $cases as list( $name, $format, $expected ) ) {
			$this->assertSame( $expected, PatternReferences::content_references( sprintf( $format, $id ), $id ), $name );
		}
	}

	/**
	 * 参照は、リビジョン以外の投稿本文・ウィジェット・テーマのテンプレートから見つける.
	 *
	 * @return void
	 */
	public function test_references_exists() {
		$this->login_as( 'administrator' );
		$id    = $this->create_pattern( array( 'sync' => 'unsynced' ) );
		$block = '<!-- wp:block {"ref":' . $id . '} /-->';
		$this->assertFalse( PatternReferences::exists( $id ), '参照なし' );

		// 投稿本文の保存場所ごと.
		$cases = array(
			'post'             => array( 'publish', true ),
			'page'             => array( 'draft', true ),
			'wp_template'      => array( 'publish', true ),
			'wp_template_part' => array( 'publish', true ),
			'wp_navigation'    => array( 'publish', true ),
			'wp_block'         => array( 'publish', true ),
			'revision'         => array( 'inherit', false ),
		);
		foreach ( $cases as $post_type => list( $status, $expected ) ) {
			$post_id = self::factory()->post->create(
				array(
					'post_type'    => $post_type,
					'post_status'  => $status,
					'post_content' => $block,
				)
			);
			$this->assertSame( $expected, PatternReferences::exists( $id ), $post_type );
			wp_delete_post( $post_id, true );
		}

		// 自分自身の本文は数えない.
		wp_update_post(
			array(
				'ID'           => $id,
				'post_content' => wp_slash( $block ),
			)
		);
		$this->assertFalse( PatternReferences::exists( $id ), '自分自身' );

		// ブロックウィジェット。形が想定外なら参照ありとする.
		$widgets = array(
			'参照あり'      => array(
				array(
					2              => array( 'content' => $block ),
					'_multiwidget' => 1,
				),
				true,
			),
			'参照なし'      => array(
				array(
					2              => array( 'content' => '<p>x</p>' ),
					3              => array(),
					'_multiwidget' => 1,
				),
				false,
			),
			'保存値が配列でない' => array( 'broken', true ),
			'本文が文字列でない' => array( array( 2 => array( 'content' => array() ) ), true ),
		);
		foreach ( $widgets as $name => list( $value, $expected ) ) {
			update_option( 'widget_block', $value );
			$this->assertSame( $expected, PatternReferences::exists( $id ), 'widget / ' . $name );
		}
		delete_option( 'widget_block' );

		// テーマファイルのテンプレート.
		$template          = new WP_Block_Template();
		$template->content = $block;
		$filter            = static function () use ( $template ) {
			return array( $template );
		};
		add_filter( 'pre_get_block_templates', $filter );
		$this->assertTrue( PatternReferences::exists( $id ), 'テーマのテンプレート' );
		remove_filter( 'pre_get_block_templates', $filter );
		$this->assertFalse( PatternReferences::exists( $id ) );
	}

	/**
	 * 100 件を超える投稿の後ろにある参照も見つけ、読み取りに失敗した場合は参照ありとする.
	 *
	 * @return void
	 */
	public function test_references_batch_and_failure() {
		global $wpdb;
		$id = $this->create_pattern( array( 'sync' => 'unsynced' ) );
		self::factory()->post->create_many( 101, array( 'post_content' => '<!-- wp:block {"ref":999999} /-->' ) );
		$this->assertFalse( PatternReferences::exists( $id ) );
		self::factory()->post->create( array( 'post_content' => '<!-- wp:block {"ref":' . $id . '} /-->' ) );
		$this->assertTrue( PatternReferences::exists( $id ), '2 回目の読み込み' );

		$other  = $this->create_pattern( array( 'sync' => 'unsynced' ) );
		$break  = static function ( $query ) {
			return false !== strpos( $query, 'SELECT ID, post_content' ) ? 'SELECT broken FROM' : $query;
		};
		$before = $wpdb->suppress_errors( true );
		add_filter( 'query', $break );
		try {
			$this->assertTrue( PatternReferences::exists( $other ) );
		} finally {
			remove_filter( 'query', $break );
			$wpdb->suppress_errors( $before );
		}
	}

	/**
	 * 参照のある同期していないパターンを断る文は、同期パターンに限らない内容にする.
	 *
	 * @return void
	 */
	public function test_update_pattern_referenced_message() {
		$user_id = $this->login_as( 'editor' );
		$id      = $this->create_pattern( array( 'sync' => 'unsynced' ) );
		self::factory()->post->create( array( 'post_content' => '<!-- wp:block {"ref":' . $id . '} /-->' ) );
		AiPermissions::save( $user_id, 'select', array( 'update_pattern' ) );
		$result = PatternAbilities::update_pattern(
			array(
				'id'      => $id,
				'content' => 'after',
			)
		);
		$this->assertStringContainsString( 'Rewriting this pattern can affect what is published on the site, so it requires both "Rewrite patterns" and "Rewrite published posts".', $result->get_error_message() );
	}

	/**
	 * 変えた文の日本語訳が読み込まれる.
	 *
	 * @return void
	 */
	public function test_translations() {
		$locale_filter = static function () {
			return 'ja';
		};
		add_filter( 'locale', $locale_filter );
		try {
			OauthConsentText::vk_ai_connector_core_load_textdomain();
			$cases = array(
				'To rewrite published synced patterns, also turn on "%s".' => '公開中の同期パターンの書き換えには、「%s」もオンにしてください。',
				'Rewriting this pattern can affect what is published on the site, so it requires both "%1$s" and "%2$s".' => 'このパターンの書き換えは公開側の表示に影響することがあるため、「%1$s」と「%2$s」の両方が必要です。',
				'Rewriting a pattern that is not synced does not change pages where its content was inserted as a copy, but pages that still reference it change immediately.' => '同期していないパターンを書き換えても、内容をコピーして挿入したページは変わりませんが、このパターンを参照しているページはすぐに変わります。',
				'The current content of the pattern %d could not be saved to the revision history, so it was not rewritten. Ask a person to rewrite it in the editor.' => 'パターン %d の今の内容を履歴に保存できなかったため、書き換えていません。編集画面で書き換えるよう人に依頼してください。',
				'The pattern %d was changed while it was being rewritten, so it was not rewritten. Call get-pattern to read it again, then retry.' => '書き換えの途中でパターン %d が変更されたため、書き換えていません。get-pattern で読み直してから、もう一度実行してください。',
				'The pattern %d is being rewritten by another request, so it was not rewritten. Call get-pattern to read it again, then retry.' => 'ID %d のパターンは別の処理が書き換えている途中のため、書き換えませんでした。get-pattern で読み直してから、もう一度実行してください。',
			);
			foreach ( $cases as $original => $expected ) {
				// phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralText -- 表の各文を順に確かめる.
				$this->assertSame( $expected, str_replace( "\u{2060}", '', __( $original, 'vk-ai-connector-core' ) ) );
			}
		} finally {
			remove_filter( 'locale', $locale_filter );
			unload_textdomain( 'vk-ai-connector-core' );
		}
	}

	/**
	 * 権限 unfiltered_html が無いユーザーでも、本文以外と更新前の履歴は保存済みの値のまま残る.
	 *
	 * @return void
	 */
	public function test_update_pattern_keeps_stored_values() {
		$admin  = $this->login_as( 'administrator' );
		$author = self::factory()->user->create( array( 'role' => 'author' ) );
		$iframe = '<iframe src="https://example.com/"></iframe>';
		// マルチサイトでは、特権管理者でないと初期データの HTML が除かれる.
		if ( is_multisite() ) {
			grant_super_admin( $admin );
			kses_init();
		}
		try {
			$post_id = $this->create_pattern(
				array(
					'post_author'  => $author,
					'post_title'   => 'title ' . $iframe,
					'post_excerpt' => 'excerpt \\ ' . $iframe,
					'post_content' => 'content \\ ' . $iframe,
				)
			);
		} finally {
			if ( is_multisite() ) {
				revoke_super_admin( $admin );
				kses_init();
			}
		}
		$before = get_post( $post_id );
		$this->assertStringContainsString( '<iframe', $before->post_content );

		wp_set_current_user( $author );
		$result = $this->run_ability(
			PatternAbilities::UPDATE_ABILITY,
			array(
				'id'      => $post_id,
				'content' => '<p>new \\ </p><script>alert(1)</script>' . $iframe,
			)
		);
		$this->assertSame( '', $this->error_code( $result ) );

		$after = get_post( $post_id );
		$this->assertSame( '<p>new \\ </p>', $after->post_content, '新しい本文は無害化する' );
		foreach ( array( 'post_title', 'post_excerpt', 'post_name', 'post_status', 'post_date', 'post_date_gmt' ) as $field ) {
			$this->assertSame( $before->$field, $after->$field, $field );
		}

		// 更新前と更新後の履歴が、保存されている値と一致する.
		$revisions = array_values( wp_get_post_revisions( $post_id ) );
		$this->assertCount( 2, $revisions );
		foreach ( array( $after, $before ) as $index => $expected ) {
			foreach ( array( 'post_title', 'post_content', 'post_excerpt' ) as $field ) {
				$this->assertSame( $expected->$field, $revisions[ $index ]->$field, $index . ' / ' . $field );
			}
		}

		// 道具の外の保存には影響しない.
		wp_update_post(
			array(
				'ID'         => $post_id,
				'post_title' => wp_slash( 'x ' . $iframe ),
			)
		);
		$this->assertStringNotContainsString( '<iframe', get_post( $post_id )->post_title );
	}

	/**
	 * 予約時刻が近い予約投稿のパターンも、公開に変わらない.
	 *
	 * @return void
	 */
	public function test_update_pattern_near_future() {
		global $wpdb;
		$this->login_as( 'administrator' );
		$post_id = $this->create_pattern( array( 'post_status' => 'future' ) );
		$wpdb->update(
			$wpdb->posts,
			array(
				'post_date'     => current_time( 'mysql' ),
				'post_date_gmt' => gmdate( 'Y-m-d H:i:s', time() + 30 ),
			),
			array( 'ID' => $post_id )
		);
		clean_post_cache( $post_id );
		PatternAbilities::update_pattern(
			array(
				'id'      => $post_id,
				'content' => 'after',
			)
		);
		$this->assertSame( 'future', get_post_status( $post_id ) );
		$this->assertSame( 'after', get_post( $post_id )->post_content );
	}

	/**
	 * リビジョンの保持数や既存のリビジョンにかかわらず、書き換え前の本文が残る.
	 *
	 * @return void
	 */
	public function test_update_pattern_revisions_to_keep() {
		global $wpdb;
		$this->login_as( 'administrator' );
		$old   = '<p>old text</p>';
		$cases = array(
			// 説明 => 保持数・事前に作るリビジョンの本文・書き換え後に残る本文（新しい順）.
			'保持数 0'               => array( 0, array(), array() ),
			'保持数 1'               => array( 1, array(), array( $old ) ),
			'保持数 1・別の版あり'         => array( 1, array( '<p>older</p>' ), array( $old ) ),
			'保持数 1・同じ版あり'         => array( 1, array( $old ), array( $old ) ),
			'保持数 2'               => array( 2, array(), array( 'after', $old ) ),
			'保持数 2・同じ版より新しい別の版あり' => array( 2, array( $old, '<p>newer</p>' ), array( 'after', $old ) ),
			'制限なし・空白だけが違う版あり'     => array( -1, array( '<p>old  text</p>' ), array( 'after', $old, '<p>old  text</p>' ) ),
		);
		foreach ( $cases as $name => list( $keep, $existing, $expected ) ) {
			$post_id = $this->create_pattern( array( 'post_content' => $old ) );
			foreach ( $existing as $content ) {
				_wp_put_post_revision(
					array_merge(
						get_post( $post_id, ARRAY_A ),
						array( 'post_content' => $content )
					)
				);
			}
			$filter = static function () use ( $keep ) {
				return $keep;
			};
			add_filter( 'wp_wp_block_revisions_to_keep', $filter );
			$result    = PatternAbilities::update_pattern(
				array(
					'id'      => $post_id,
					'content' => 'after',
				)
			);
			$revisions = wp_get_post_revisions( $post_id, array( 'check_enabled' => false ) );
			remove_filter( 'wp_wp_block_revisions_to_keep', $filter );

			$this->assertSame( '', $this->error_code( $result ), $name );
			$this->assertSame( 'after', get_post( $post_id )->post_content, $name );
			$this->assertSame( $expected, array_values( wp_list_pluck( $revisions, 'post_content' ) ), $name );
		}
	}

	/**
	 * 一致するリビジョンを用意できないときは書き換えない.
	 *
	 * @return void
	 */
	public function test_update_pattern_revision_not_saved() {
		$this->login_as( 'administrator' );
		$post_id = $this->create_pattern();
		$before  = get_post( $post_id )->post_content;
		add_filter( 'wp_save_post_revision_revisions_before_deletion', '__return_empty_array' );
		add_action(
			'_wp_put_post_revision',
			static function ( $revision_id ) {
				wp_delete_post( $revision_id, true );
			}
		);
		$result = PatternAbilities::update_pattern(
			array(
				'id'      => $post_id,
				'content' => 'after',
			)
		);
		$this->assertSame( 'vk_ai_connector_core_revision_not_saved', $this->error_code( $result ) );
		$this->assertSame( $before, get_post( $post_id )->post_content );
	}

	/**
	 * テーマのテンプレートのファイルやフォルダーを読めない場合は、参照ありとする.
	 *
	 * @return void
	 */
	public function test_references_theme_files() {
		$id    = $this->create_pattern( array( 'sync' => 'unsynced' ) );
		$block = '<!-- wp:block {"ref":' . $id . '} /-->';
		$root  = get_temp_dir() . 'vkac-theme-' . wp_generate_password( 8, false );
		wp_mkdir_p( $root . '/templates' );
		wp_mkdir_p( $root . '/parts' );
		$dir    = $root;
		$filter = static function () use ( &$dir ) {
			return $dir;
		};
		add_filter( 'stylesheet_directory', $filter );
		add_filter( 'template_directory', $filter );
		// 本体の読み込みを通さず、ファイルの直接の確認だけを検査する.
		add_filter( 'pre_get_block_templates', '__return_empty_array' );

		try {
			file_put_contents( $root . '/templates/index.html', '' );
			$this->assertFalse( PatternReferences::exists( $id ), '空のファイルは参照なし' );

			foreach ( array( 'templates', 'parts' ) as $folder ) {
				$path = $root . '/' . $folder . '/a.html';

				file_put_contents( $path, $block );
				$this->assertTrue( PatternReferences::exists( $id ), $folder . ' の参照' );
				unlink( $path );

				symlink( $root . '/missing', $path );
				$this->assertTrue( PatternReferences::exists( $id ), $folder . ' の読めないファイル' );
				unlink( $path );
			}

			$dir = $root . '/missing';
			$this->assertTrue( PatternReferences::exists( $id ), 'テーマのフォルダーが無い' );
		} finally {
			remove_filter( 'stylesheet_directory', $filter );
			remove_filter( 'template_directory', $filter );
			remove_filter( 'pre_get_block_templates', '__return_empty_array' );
			unlink( $root . '/templates/index.html' );
			rmdir( $root . '/templates' );
			rmdir( $root . '/parts' );
			rmdir( $root );
		}
	}

	/**
	 * テンプレートの本文が文字列でない場合と、ウィジェットを読めない場合は、参照ありとする.
	 *
	 * @return void
	 */
	public function test_references_unreadable() {
		global $wpdb;
		$id = $this->create_pattern( array( 'sync' => 'unsynced' ) );

		$template          = new WP_Block_Template();
		$template->content = false;
		$filter            = static function () use ( $template ) {
			return array( $template );
		};
		add_filter( 'pre_get_block_templates', $filter );
		$this->assertTrue( PatternReferences::exists( $id ), 'テンプレートの本文が false' );
		remove_filter( 'pre_get_block_templates', $filter );

		$break  = static function ( $query ) {
			return false !== strpos( $query, "option_name = 'widget_block'" ) ? 'SELECT broken FROM' : $query;
		};
		$before = $wpdb->suppress_errors( true );
		add_filter( 'query', $break );
		try {
			$this->assertTrue( PatternReferences::exists( $id ), 'ウィジェットの読み取り失敗' );
		} finally {
			remove_filter( 'query', $break );
			$wpdb->suppress_errors( $before );
		}
	}

	/**
	 * ウィジェットは、DB の保存値とフィルターで差し替えた値の両方を調べる.
	 *
	 * @return void
	 */
	public function test_references_widget_sources() {
		global $wpdb;
		$id      = $this->create_pattern( array( 'sync' => 'unsynced' ) );
		$widgets = array( 2 => array( 'content' => '<!-- wp:block {"ref":' . $id . '} /-->' ) );

		update_option( 'widget_block', array() );
		get_option( 'widget_block' );
		$wpdb->update( $wpdb->options, array( 'option_value' => maybe_serialize( $widgets ) ), array( 'option_name' => 'widget_block' ) );
		$this->assertTrue( PatternReferences::exists( $id ), 'キャッシュより新しい DB の値' );

		$wpdb->update( $wpdb->options, array( 'option_value' => maybe_serialize( array() ) ), array( 'option_name' => 'widget_block' ) );
		wp_cache_delete( 'widget_block', 'options' );
		wp_cache_delete( 'alloptions', 'options' );
		$filter = static function () use ( $widgets ) {
			return $widgets;
		};
		add_filter( 'pre_option_widget_block', $filter );
		$this->assertTrue( PatternReferences::exists( $id ), 'フィルターで差し替えた値' );
		remove_filter( 'pre_option_widget_block', $filter );
		$this->assertFalse( PatternReferences::exists( $id ) );
	}

	/**
	 * 参照の調査は、可否が変わる場合だけ行う.
	 *
	 * @return void
	 */
	public function test_update_pattern_reference_scan_count() {
		$user_id = $this->login_as( 'editor' );
		$count   = 0;
		$spy     = static function ( $query ) use ( &$count ) {
			if ( 0 === strpos( $query, 'SELECT ID, post_content' ) ) {
				++$count;
			}
			return $query;
		};
		$cases   = array(
			// 説明 => 任せる項目・状態・同期の保存値・参照・経路・エラー・調査の回数.
			'両方を任せている・道具'  => array( array( 'update_pattern', 'live' ), 'publish', 'unsynced', false, 'ability', '', 0 ),
			'両方を任せている・直接'  => array( array( 'update_pattern', 'live' ), 'publish', 'unsynced', false, 'execute', '', 0 ),
			'片方・参照なし・道具'   => array( array( 'update_pattern' ), 'publish', 'unsynced', false, 'ability', '', 2 ),
			'片方・参照なし・直接'   => array( array( 'update_pattern' ), 'publish', 'unsynced', false, 'execute', '', 2 ),
			'片方・参照あり・道具'   => array( array( 'update_pattern' ), 'publish', 'unsynced', true, 'ability', 'vk_ai_connector_core_ai_operation_denied', 1 ),
			'片方・参照あり・直接'   => array( array( 'update_pattern' ), 'publish', 'unsynced', true, 'execute', 'vk_ai_connector_core_ai_operation_denied', 1 ),
			'片方・下書き・道具'    => array( array( 'update_pattern' ), 'draft', 'unsynced', false, 'ability', '', 0 ),
			'片方・同期パターン・道具' => array( array( 'update_pattern' ), 'publish', '', false, 'ability', 'vk_ai_connector_core_ai_operation_denied', 0 ),
		);
		foreach ( $cases as $name => list( $allowed, $status, $sync, $referenced, $route, $error, $expected ) ) {
			AiPermissions::save( $user_id, 'select', $allowed );
			$post_id = $this->create_pattern(
				array(
					'post_status' => $status,
					'sync'        => $sync,
				)
			);
			if ( $referenced ) {
				self::factory()->post->create( array( 'post_content' => '<!-- wp:block {"ref":' . $post_id . '} /-->' ) );
			}
			$input = array(
				'id'      => $post_id,
				'content' => 'after',
			);
			$count = 0;
			add_filter( 'query', $spy );
			$result = 'ability' === $route ? $this->run_ability( PatternAbilities::UPDATE_ABILITY, $input ) : PatternAbilities::update_pattern( $input );
			remove_filter( 'query', $spy );
			$this->assertSame( $error, $this->error_code( $result ), $name );
			$this->assertSame( $expected, $count, $name );
		}
	}

	/**
	 * 保持数の上限に達した状態で中断・失敗しても、既存のリビジョンがすべて残る.
	 *
	 * @return void
	 */
	public function test_update_pattern_abort_keeps_revisions() {
		global $wpdb;
		$this->login_as( 'administrator' );
		foreach ( array( 1, 2 ) as $keep ) {
			foreach ( array( 'recheck', 'save' ) as $failure ) {
				$name    = $keep . ' / ' . $failure;
				$post_id = $this->create_pattern();
				for ( $i = 0; $i < $keep; $i++ ) {
					_wp_put_post_revision( array_merge( get_post( $post_id, ARRAY_A ), array( 'post_content' => 'older ' . $i ) ) );
				}
				$limit = static function () use ( $keep ) {
					return $keep;
				};
				add_filter( 'wp_wp_block_revisions_to_keep', $limit );
				$before = wp_list_pluck( wp_get_post_revisions( $post_id ), 'ID' );
				$this->assertCount( $keep, $before, $name );

				$change = static function () use ( $wpdb, $post_id ) {
					$wpdb->update( $wpdb->posts, array( 'post_status' => 'draft' ), array( 'ID' => $post_id ) );
				};
				$reject = static function ( $maybe_empty, $postarr ) {
					return 'wp_block' === $postarr['post_type'] ? true : $maybe_empty;
				};
				if ( 'recheck' === $failure ) {
					add_action( '_wp_put_post_revision', $change );
				} else {
					add_filter( 'wp_insert_post_empty_content', $reject, 10, 2 );
				}
				$result = PatternAbilities::update_pattern(
					array(
						'id'      => $post_id,
						'content' => 'after',
					)
				);
				remove_action( '_wp_put_post_revision', $change );
				remove_filter( 'wp_insert_post_empty_content', $reject );

				$this->assertWPError( $result, $name );
				$after = wp_list_pluck( wp_get_post_revisions( $post_id ), 'ID' );
				$this->assertSame( array(), array_diff( $before, $after ), $name . ' 既存の版' );
				$this->assertCount( $keep + 1, $after, $name . ' 今回の版' );

				// 次に成功した保存で、保持数に収まる.
				$content = get_post( $post_id )->post_content;
				$result  = PatternAbilities::update_pattern(
					array(
						'id'      => $post_id,
						'content' => 'next',
					)
				);
				$this->assertNotWPError( $result, $name );
				$revisions = wp_get_post_revisions( $post_id );
				$this->assertCount( $keep, $revisions, $name . ' 保持数' );
				$this->assertContains( $content, wp_list_pluck( $revisions, 'post_content' ), $name . ' 書き換え前の版' );
				remove_filter( 'wp_wp_block_revisions_to_keep', $limit );
			}
		}
	}

	/**
	 * 本文が同じ書き換えで書き換え後のリビジョンが作られなくても、保持数を適用する.
	 *
	 * @return void
	 */
	public function test_update_pattern_applies_revision_limit_without_new_revision() {
		$this->login_as( 'administrator' );
		$post_id = $this->create_pattern();
		$content = get_post( $post_id )->post_content;
		_wp_put_post_revision( array_merge( get_post( $post_id, ARRAY_A ), array( 'post_content' => 'older' ) ) );
		$limit = static function () {
			return 1;
		};
		add_filter( 'wp_wp_block_revisions_to_keep', $limit );
		PatternAbilities::update_pattern(
			array(
				'id'      => $post_id,
				'content' => $content,
			)
		);
		$this->assertSame( array( $content ), array_values( wp_list_pluck( wp_get_post_revisions( $post_id ), 'post_content' ) ) );
		remove_filter( 'wp_wp_block_revisions_to_keep', $limit );
	}

	/**
	 * 保存の直前に対象や許可が変わっていれば、書き換えず、並行した変更も取り消さない.
	 *
	 * @return void
	 */
	public function test_update_pattern_changed_before_save() {
		global $wpdb;
		$user_id = $this->login_as( 'editor' );
		$changed = 'vk_ai_connector_core_pattern_changed';
		$denied  = 'vk_ai_connector_core_ai_operation_denied';
		// 説明 => 最初の状態・同期の保存値・途中の変更・エラー.
		$cases = array(
			'公開された'         => array( 'draft', '', array( 'post_status' => 'publish' ), $changed ),
			'ゴミ箱へ移された'      => array( 'publish', '', array( 'post_status' => 'trash' ), $changed ),
			'本文が変わった'       => array( 'publish', '', array( 'post_content' => 'other' ), $changed ),
			'同期に変わった'       => array( 'publish', 'unsynced', 'sync', $changed ),
			'参照が増えた'        => array( 'publish', 'unsynced', 'reference', $denied ),
			'許可が外された'       => array( 'draft', '', 'permission', $denied ),
			'編集権限が外された'     => array( 'draft', '', 'role', 'vk_ai_connector_core_pattern_not_editable' ),
			'ウィジェットに参照が増えた' => array( 'publish', 'unsynced', 'widget', $denied ),
		);
		foreach ( $cases as $name => list( $status, $sync, $change, $expected ) ) {
			// 途中の変更の前に、ユーザーの権限とウィジェットの値を読み込ませておく.
			wp_update_user(
				array(
					'ID'   => $user_id,
					'role' => 'editor',
				)
			);
			wp_set_current_user( 0 );
			wp_set_current_user( $user_id );
			update_option( 'widget_block', array() );
			get_option( 'widget_block' );
			AiPermissions::save( $user_id, 'select', array( 'update_pattern' ) );
			if ( 'publish' === $status && 'unsynced' !== $sync ) {
				AiPermissions::save( $user_id, 'select', array( 'update_pattern', 'live' ) );
			}
			$post_id = $this->create_pattern(
				array(
					'post_status' => $status,
					'sync'        => $sync,
				)
			);
			$hook    = static function () use ( $wpdb, $post_id, $user_id, $change ) {
				// 別のリクエストの変更を模すため、キャッシュを消さずに DB を直接書き換える.
				if ( 'sync' === $change ) {
					$wpdb->delete( $wpdb->postmeta, array( 'post_id' => $post_id ) );
				} elseif ( 'reference' === $change ) {
					self::factory()->post->create( array( 'post_content' => '<!-- wp:block {"ref":' . $post_id . '} /-->' ) );
				} elseif ( 'permission' === $change ) {
					AiPermissions::save( $user_id, 'select', array() );
				} elseif ( 'role' === $change ) {
					$wpdb->update(
						$wpdb->usermeta,
						array( 'meta_value' => maybe_serialize( array( 'subscriber' => true ) ) ),
						array(
							'user_id'  => $user_id,
							'meta_key' => $wpdb->get_blog_prefix() . 'capabilities',
						)
					);
				} elseif ( 'widget' === $change ) {
					$widgets = array( 2 => array( 'content' => '<!-- wp:block {"ref":' . $post_id . '} /-->' ) );
					$wpdb->update( $wpdb->options, array( 'option_value' => maybe_serialize( $widgets ) ), array( 'option_name' => 'widget_block' ) );
				} else {
					$wpdb->update( $wpdb->posts, $change, array( 'ID' => $post_id ) );
				}
			};
			$before  = get_post( $post_id );
			add_action( '_wp_put_post_revision', $hook );
			$result = PatternAbilities::update_pattern(
				array(
					'id'      => $post_id,
					'content' => 'after',
				)
			);
			remove_action( '_wp_put_post_revision', $hook );
			clean_post_cache( $post_id );
			$after = get_post( $post_id );

			$this->assertSame( $expected, $this->error_code( $result ), $name );
			$this->assertNotSame( 'after', $after->post_content, $name );
			$this->assertSame( is_array( $change ) && isset( $change['post_status'] ) ? $change['post_status'] : $before->post_status, $after->post_status, $name );
		}
	}

	/**
	 * パターンの排他の名前を返す.
	 *
	 * @param int $post_id パターンの ID.
	 * @return string 名前.
	 */
	private function lock_name( $post_id ) {
		global $wpdb;
		return 'vkac_' . md5( $wpdb->dbname . ':' . $wpdb->posts . ':' . $post_id );
	}

	/**
	 * 別のリクエストを模す、別の DB 接続を返す.
	 *
	 * @return wpdb 接続.
	 */
	private function other_connection() {
		return new wpdb( DB_USER, DB_PASSWORD, DB_NAME, DB_HOST );
	}

	/**
	 * 本文を「after」に書き換える.
	 *
	 * @param int $post_id パターンの ID.
	 * @return array<string, mixed>|WP_Error 書き換えの結果.
	 */
	private function rewrite( $post_id ) {
		return PatternAbilities::update_pattern(
			array(
				'id'      => $post_id,
				'content' => 'after',
			)
		);
	}

	/**
	 * 別の接続が排他を持つ間は、何も書かずに 409 を返す.
	 *
	 * @return void
	 */
	public function test_update_pattern_refuses_while_locked() {
		$this->login_as( 'editor' );
		$post_id = $this->create_pattern();
		$another = $this->create_pattern();
		$before  = get_post( $post_id )->post_content;
		$other   = $this->other_connection();
		$this->assertSame( '1', $other->get_var( $other->prepare( 'SELECT GET_LOCK( %s, 0 )', $this->lock_name( $post_id ) ) ) );
		try {
			$result = $this->rewrite( $post_id );
			$this->assertSame( 'vk_ai_connector_core_pattern_locked', $this->error_code( $result ) );
			$this->assertSame( 409, $result->get_error_data()['status'] );
			$this->assertSame( $before, get_post( $post_id )->post_content );
			$this->assertSame( array(), wp_get_post_revisions( $post_id ) );
			$this->assertNotWPError( $this->rewrite( $another ), 'ほかのパターン' );
		} finally {
			$other->get_var( $other->prepare( 'SELECT RELEASE_LOCK( %s )', $this->lock_name( $post_id ) ) );
			$other->close();
		}
		$this->assertNotWPError( $this->rewrite( $post_id ) );
	}

	/**
	 * 版を作る時点から保持数の適用まで排他を持ち、その間の書き換えは断る.
	 *
	 * @return void
	 */
	public function test_update_pattern_holds_lock_until_history_is_trimmed() {
		$this->login_as( 'administrator' );
		$other = $this->other_connection();
		foreach ( array( 1, 2 ) as $keep ) {
			$post_id = $this->create_pattern();
			$before  = get_post( $post_id )->post_content;
			for ( $i = 0; $i < $keep; $i++ ) {
				_wp_put_post_revision( array_merge( get_post( $post_id, ARRAY_A ), array( 'post_content' => 'older ' . $i ) ) );
			}
			$limit = static function () use ( $keep ) {
				return $keep;
			};
			$seen  = array();
			$busy  = false;
			$probe = function () use ( &$seen, &$busy, $other, $post_id ) {
				if ( $busy ) {
					return;
				}
				$busy   = true;
				$seen[] = array(
					current_action(),
					$other->get_var( $other->prepare( 'SELECT IS_FREE_LOCK( %s )', $this->lock_name( $post_id ) ) ),
					$this->error_code( $this->rewrite( $post_id ) ),
				);
				$busy   = false;
			};
			add_filter( 'wp_wp_block_revisions_to_keep', $limit );
			add_action( '_wp_put_post_revision', $probe );
			add_action( 'wp_delete_post_revision', $probe );
			$result = $this->rewrite( $post_id );
			remove_action( '_wp_put_post_revision', $probe );
			remove_action( 'wp_delete_post_revision', $probe );
			remove_filter( 'wp_wp_block_revisions_to_keep', $limit );

			$this->assertNotWPError( $result, (string) $keep );
			$actions = array_column( $seen, 0 );
			$this->assertContains( '_wp_put_post_revision', $actions, (string) $keep );
			$this->assertContains( 'wp_delete_post_revision', $actions, (string) $keep );
			foreach ( $seen as list( $action, $free, $code ) ) {
				$this->assertSame( '0', $free, $keep . ' ' . $action );
				$this->assertSame( 'vk_ai_connector_core_pattern_locked', $code, $keep . ' ' . $action );
			}
			$this->assertContains( $before, wp_list_pluck( wp_get_post_revisions( $post_id ), 'post_content' ), (string) $keep );
		}
		$other->close();
	}

	/**
	 * 成功・中断・失敗・例外のいずれでも排他を解放する.
	 *
	 * @return void
	 */
	public function test_update_pattern_releases_lock() {
		global $wpdb;
		$this->login_as( 'administrator' );
		$other = $this->other_connection();
		foreach ( array( 'success', 'recheck', 'save', 'exception' ) as $case ) {
			$post_id = $this->create_pattern();
			$change  = static function () use ( $wpdb, $post_id ) {
				$wpdb->update( $wpdb->posts, array( 'post_status' => 'draft' ), array( 'ID' => $post_id ) );
			};
			$fail    = static function ( $maybe_empty, $postarr ) use ( $case ) {
				if ( 'wp_block' !== $postarr['post_type'] ) {
					return $maybe_empty;
				}
				if ( 'exception' === $case ) {
					throw new RuntimeException( 'stop' );
				}
				return true;
			};
			if ( 'recheck' === $case ) {
				add_action( '_wp_put_post_revision', $change );
			} elseif ( 'success' !== $case ) {
				add_filter( 'wp_insert_post_empty_content', $fail, 10, 2 );
			}
			try {
				$result = $this->rewrite( $post_id );
				$this->assertSame( 'success' !== $case, is_wp_error( $result ), $case );
			} catch ( RuntimeException $exception ) {
				$this->assertSame( 'exception', $case );
			}
			remove_action( '_wp_put_post_revision', $change );
			remove_filter( 'wp_insert_post_empty_content', $fail );
			$this->assertSame( '1', $other->get_var( $other->prepare( 'SELECT IS_FREE_LOCK( %s )', $this->lock_name( $post_id ) ) ), $case );
		}
		$other->close();
	}

	/**
	 * 名前つきロックの実行が失敗する DB では、排他なしで書き換える.
	 *
	 * @return void
	 */
	public function test_update_pattern_without_named_lock() {
		$this->login_as( 'editor' );
		$post_id = $this->create_pattern();
		$break   = static function ( $query ) {
			return false !== strpos( $query, 'GET_LOCK' ) ? 'SELECT broken FROM' : $query;
		};
		add_filter( 'query', $break );
		$result = $this->rewrite( $post_id );
		remove_filter( 'query', $break );
		$this->assertNotWPError( $result );
		$this->assertSame( 'after', get_post( $post_id )->post_content );
	}

	/**
	 * 排他を取る前にキャッシュした内容ではなく、DB の内容を書き換える.
	 *
	 * @return void
	 */
	public function test_update_pattern_reads_again_after_lock() {
		global $wpdb;
		$this->login_as( 'editor' );
		$post_id = $this->create_pattern();
		get_post( $post_id );
		$wpdb->update( $wpdb->posts, array( 'post_content' => 'saved by another request' ), array( 'ID' => $post_id ) );
		$this->assertNotWPError( $this->rewrite( $post_id ) );
		$this->assertContains( 'saved by another request', wp_list_pluck( wp_get_post_revisions( $post_id ), 'post_content' ) );
	}

	/**
	 * リビジョンを無効にしたサイトでは、既にある版を削除しない.
	 *
	 * @return void
	 */
	public function test_update_pattern_keeps_revisions_when_disabled() {
		$this->login_as( 'administrator' );
		$post_id = $this->create_pattern();
		_wp_put_post_revision( get_post( $post_id, ARRAY_A ) );
		add_filter( 'wp_wp_block_revisions_to_keep', '__return_zero' );
		$result = PatternAbilities::update_pattern(
			array(
				'id'      => $post_id,
				'content' => 'after',
			)
		);
		remove_filter( 'wp_wp_block_revisions_to_keep', '__return_zero' );
		$this->assertNotWPError( $result );
		$this->assertCount( 1, wp_get_post_revisions( $post_id ) );
	}

	/**
	 * 保存の途中で、別のリクエストが DB の値を変えた状態にして書き換える.
	 *
	 * @param int      $post_id パターンの ID.
	 * @param callable $change  キャッシュを消さずに DB を書き換える処理.
	 * @param string   $content 書き換える本文.
	 * @return array<string, mixed>|WP_Error 書き換えの結果.
	 */
	private function update_with_change( $post_id, $change, $content = 'after' ) {
		add_action( '_wp_put_post_revision', $change );
		try {
			return PatternAbilities::update_pattern(
				array(
					'id'      => $post_id,
					'content' => $content,
				)
			);
		} finally {
			remove_action( '_wp_put_post_revision', $change );
		}
	}

	/**
	 * キャッシュを消さずに、オプションの保存値を書き換える.
	 *
	 * @param string $name  オプション名.
	 * @param mixed  $value 保存する値.
	 * @return void
	 */
	private function write_option( $name, $value ) {
		global $wpdb;
		$wpdb->update( $wpdb->options, array( 'option_value' => maybe_serialize( $value ) ), array( 'option_name' => $name ) );
	}

	/**
	 * 保存の直前に、ロールの権限定義を読み直す.
	 *
	 * @return void
	 */
	public function test_update_pattern_rereads_roles() {
		global $wpdb;
		$key      = $wpdb->get_blog_prefix() . 'user_roles';
		$author   = self::factory()->user->create( array( 'role' => 'editor' ) );
		$original = get_option( $key );
		$reduced  = $original;
		unset( $reduced['editor']['capabilities']['edit_others_posts'] );
		// 説明 => 途中で保存するロール定義.
		$cases = array(
			'編集権限が減った' => $reduced,
			'定義が空になった' => array(),
		);
		foreach ( $cases as $name => $roles ) {
			wp_set_current_user( 0 );
			$this->login_as( 'editor' );
			$post_id = $this->create_pattern( array( 'post_author' => $author ) );
			$before  = get_post( $post_id )->post_content;
			$loaded  = wp_roles();
			$memory  = $loaded->get_role( 'editor' )->capabilities;

			$result = $this->update_with_change(
				$post_id,
				function () use ( $key, $roles ) {
					$this->write_option( $key, $roles );
				}
			);
			$this->write_option( $key, $original );
			wp_cache_delete( 'alloptions', 'options' );
			clean_post_cache( $post_id );

			$this->assertSame( 'vk_ai_connector_core_pattern_not_editable', $this->error_code( $result ), $name );
			$this->assertSame( $before, get_post( $post_id )->post_content, $name );
			// 読み込み済みのロールは変えない.
			$this->assertSame( $loaded, wp_roles(), $name );
			$this->assertSame( $memory, wp_roles()->get_role( 'editor' )->capabilities, $name );
		}
	}

	/**
	 * ロール定義を DB から読まない構成（$wp_user_roles）でも、読み込み済みの定義で判定する.
	 *
	 * @return void
	 */
	public function test_update_pattern_with_global_roles() {
		$loaded   = wp_roles();
		$previous = isset( $GLOBALS['wp_user_roles'] ) ? $GLOBALS['wp_user_roles'] : null;

		$GLOBALS['wp_user_roles'] = $loaded->roles;
		$GLOBALS['wp_roles']      = new WP_Roles();
		try {
			$this->assertFalse( wp_roles()->use_db );
			$this->login_as( 'editor' );
			$this->assertNotWPError( $this->rewrite( $this->create_pattern() ) );
		} finally {
			$GLOBALS['wp_user_roles'] = $previous;
			$GLOBALS['wp_roles']      = $loaded;
		}
	}

	/**
	 * 保存の直前の unfiltered_html と、KSES の登録の組み合わせ.
	 *
	 * 権限が無ければ無害化して保存する。途中で付与され、標準の KSES が登録されたままなら保存しない.
	 *
	 * @return void
	 */
	public function test_update_pattern_unfiltered_html_states() {
		global $wpdb;
		$key     = $wpdb->get_blog_prefix() . 'user_roles';
		$content = '<!-- wp:paragraph {"className":"a<b","metadata":{"name":"x -- y"}} --><p class="a" style="color:red;position:fixed">a < b & c &amp; <a href="javascript:x()">d</a></p><!-- /wp:paragraph -->'
			. '<!-- wp:html --><script>alert(1)</script><iframe src="https://example.com/"></iframe><!-- /wp:html -->';
		// 説明 => 接続するロール・KSES の登録・途中の権限の変更（付与は true、取り消しは false）・期待する結果.
		$cases = array(
			'権限なしのまま、KSES あり' => array( 'author', true, null, 'sanitized' ),
			'権限なしのまま、KSES なし' => array( 'author', false, null, 'sanitized' ),
		);
		// マルチサイトの unfiltered_html は、ロールではなく特権管理者かどうかで決まる.
		if ( ! is_multisite() ) {
			$cases += array(
				'権限ありのまま、KSES あり' => array( 'editor', true, null, 'sanitized' ),
				'権限ありのまま、KSES なし' => array( 'editor', false, null, 'raw' ),
				'途中で付与、KSES あり'   => array( 'author', true, true, 'changed' ),
				'途中で付与、KSES なし'   => array( 'author', false, true, 'raw' ),
				'途中で取り消し、KSES あり' => array( 'editor', true, false, 'sanitized' ),
				'途中で取り消し、KSES なし' => array( 'editor', false, false, 'sanitized' ),
			);
		}
		foreach ( $cases as $name => list( $role, $registered, $grant, $expected ) ) {
			wp_set_current_user( 0 );
			$user_id  = $this->login_as( $role );
			$post_id  = $this->create_pattern( array( 'post_author' => $user_id ) );
			$before   = get_post( $post_id )->post_content;
			$original = get_option( $key );
			if ( $registered ) {
				kses_init_filters();
			} else {
				kses_remove_filters();
			}

			$result = $this->update_with_change(
				$post_id,
				function () use ( $key, $original, $role, $grant ) {
					if ( null === $grant ) {
						return;
					}
					$roles = $original;
					if ( $grant ) {
						$roles[ $role ]['capabilities']['unfiltered_html'] = true;
					} else {
						unset( $roles[ $role ]['capabilities']['unfiltered_html'] );
					}
					$this->write_option( $key, $roles );
				},
				$content
			);
			$this->write_option( $key, $original );
			wp_cache_delete( 'alloptions', 'options' );
			clean_post_cache( $post_id );
			$saved = get_post( $post_id )->post_content;
			kses_init();

			if ( 'changed' === $expected ) {
				$this->assertSame( 'vk_ai_connector_core_pattern_changed', $this->error_code( $result ), $name );
				$this->assertSame( $before, $saved, $name );
				continue;
			}
			$this->assertNotWPError( $result, $name );
			$this->assertSame( 'raw' === $expected ? $content : wp_kses_post( $content ), $saved, $name );
		}
	}

	/**
	 * 単一サイトで、権限が変わる時点と、付与・取り消しの組み合わせ.
	 *
	 * @return void
	 */
	public function test_update_pattern_unfiltered_html_timing() {
		if ( is_multisite() ) {
			$this->markTestSkipped( 'マルチサイトは test_update_pattern_super_admin_timing で確かめる.' );
		}
		$this->assert_unfiltered_html_timing(
			static function ( $user, $grant ) {
				$user->add_cap( 'unfiltered_html', $grant );
			}
		);
	}

	/**
	 * マルチサイトで、特権管理者が変わる時点と、付与・取り消しの組み合わせ.
	 *
	 * @return void
	 */
	public function test_update_pattern_super_admin_timing() {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'マルチサイトで実行する（WP_MULTISITE=1）.' );
		}
		$this->assert_unfiltered_html_timing(
			static function ( $user, $grant ) {
				if ( $grant ) {
					grant_super_admin( $user->ID );
				} else {
					revoke_super_admin( $user->ID );
				}
			}
		);
	}

	/**
	 * 権限が変わる時点ごとに、書き換えの結果を確かめる.
	 *
	 * @param callable $change ユーザーと付与の有無を受け取り、unfiltered_html を変える関数.
	 * @return void
	 */
	private function assert_unfiltered_html_timing( $change ) {
		$content = '<p>new</p><script>alert(1)</script><iframe src="https://example.com/"></iframe>';
		// 説明 => 付与なら true・権限が変わる時点・期待する結果.
		$cases = array(
			'KSES の登録前に付与'        => array( true, 'before_kses', 'raw' ),
			'KSES の登録前に取り消し'      => array( false, 'before_kses', 'sanitized' ),
			'本体の登録と記録の間に付与'       => array( true, 'before_record', 'changed' ),
			'本体の登録後に別の処理が登録'      => array( true, 'after_kses', 'sanitized' ),
			'登録後、道具の実行前に付与'       => array( true, 'before_run', 'changed' ),
			'登録後、道具の実行前に取り消し'     => array( false, 'before_run', 'sanitized' ),
			'実行中、キャッシュを捨てた後に付与'   => array( true, 'during_run', 'changed' ),
			'実行中、キャッシュを捨てた後に取り消し' => array( false, 'during_run', 'sanitized' ),
		);
		foreach ( $cases as $name => list( $grant, $timing, $expected ) ) {
			wp_set_current_user( 0 );
			$user_id = self::factory()->user->create( array( 'role' => 'editor' ) );
			// 付与する行は権限なし、取り消す行は権限ありから始める.
			$change( get_userdata( $user_id ), ! $grant );
			if ( 'before_kses' === $timing ) {
				$change( get_userdata( $user_id ), $grant );
			}
			$record = array( PatternAbilities::class, 'record_kses_registration' );
			$insert = static function () use ( $change, $grant ) {
				$change( wp_get_current_user(), $grant );
			};
			if ( 'before_record' === $timing ) {
				// 本体の kses_init と記録の間になるように、同じ優先順位で記録より前に登録する.
				remove_action( 'set_current_user', $record );
				add_action( 'set_current_user', $insert );
				add_action( 'set_current_user', $record );
			}
			if ( 'after_kses' === $timing ) {
				// もともと権限があり、ほかのプラグインが KSES を登録する構成.
				$change( get_userdata( $user_id ), $grant );
				add_action( 'set_current_user', 'kses_init_filters', 11 );
			}
			wp_set_current_user( $user_id );
			remove_action( 'set_current_user', $insert );
			remove_action( 'set_current_user', 'kses_init_filters', 11 );
			$post_id = $this->create_pattern( array( 'post_author' => $user_id ) );
			$before  = get_post( $post_id )->post_content;

			if ( 'before_run' === $timing ) {
				$change( wp_get_current_user(), $grant );
			}
			$result = $this->update_with_change(
				$post_id,
				static function () use ( $change, $user_id, $grant, $timing ) {
					if ( 'during_run' === $timing ) {
						$change( get_userdata( $user_id ), $grant );
					}
				},
				$content
			);
			$saved  = get_post( $post_id )->post_content;

			if ( 'changed' === $expected ) {
				$this->assertSame( 'vk_ai_connector_core_pattern_changed', $this->error_code( $result ), $name );
				$this->assertSame( $before, $saved, $name );
				continue;
			}
			$this->assertNotWPError( $result, $name );
			$this->assertSame( 'raw' === $expected ? $content : wp_kses_post( $content ), $saved, $name );
		}
	}

	/**
	 * 本体が KSES を登録したかを、最後の 1 件として記録する.
	 *
	 * @return void
	 */
	public function test_record_kses_registration() {
		$recorded = new ReflectionProperty( PatternAbilities::class, 'core_registered_kses' );
		$recorded->setAccessible( true );
		$callback = array( PatternAbilities::class, 'record_kses_registration' );
		// 本体の kses_init と同じ優先順位で、後に登録する.
		foreach ( array( 'init', 'set_current_user' ) as $hook ) {
			$this->assertSame( 10, has_action( $hook, 'kses_init' ), $hook );
			$this->assertSame( 10, has_action( $hook, $callback ), $hook );
		}

		$admin  = self::factory()->user->create( array( 'role' => 'administrator' ) );
		$author = self::factory()->user->create( array( 'role' => 'author' ) );
		if ( is_multisite() ) {
			grant_super_admin( $admin );
		}
		// 説明 => 切り替え先のユーザー・期待する記録.
		$cases = array(
			'権限あり'        => array( $admin, false ),
			'権限なしへ切り替え'   => array( $author, true ),
			'権限ありへ戻す'     => array( $admin, false ),
			'ログインしていない状態' => array( 0, true ),
		);
		foreach ( $cases as $name => list( $user_id, $expected ) ) {
			wp_set_current_user( $user_id );
			$this->assertSame( $expected, $recorded->getValue(), $name );
		}

		// 記録が無い場合は初期値のままで、今の登録の有無だけで判断する.
		wp_set_current_user( $admin );
		$post_id  = $this->create_pattern( array( 'post_author' => $admin ) );
		$previous = $recorded->getValue();
		$defaults = ( new ReflectionClass( PatternAbilities::class ) )->getDefaultProperties();
		$recorded->setValue( null, $defaults['core_registered_kses'] );
		kses_init_filters();
		try {
			$result = $this->update_with_change( $post_id, '__return_null' );
		} finally {
			$recorded->setValue( null, $previous );
			kses_init();
		}
		$this->assertSame( 'vk_ai_connector_core_pattern_changed', $this->error_code( $result ) );
	}

	/**
	 * 読み直しても、メモリ上のロールと現在のユーザーは変わらない.
	 *
	 * @return void
	 */
	public function test_update_pattern_reread_keeps_memory_values() {
		$this->login_as( 'editor' );
		$post_id = $this->create_pattern();
		$user    = wp_get_current_user();
		$roles   = wp_roles();

		$roles->role_objects['editor']->capabilities['vkac_memory'] = true;
		$user->allcaps['vkac_memory']                               = true;

		$result = PatternAbilities::update_pattern(
			array(
				'id'      => $post_id,
				'content' => 'after',
			)
		);
		$this->assertNotWPError( $result );
		$this->assertSame( $roles, wp_roles() );
		$this->assertTrue( wp_roles()->get_role( 'editor' )->has_cap( 'vkac_memory' ) );
		$this->assertSame( $user, wp_get_current_user() );
		$this->assertTrue( wp_get_current_user()->has_cap( 'vkac_memory' ) );
		unset( $roles->role_objects['editor']->capabilities['vkac_memory'] );
	}

	/**
	 * 保存の直前に、有効なテーマの名前を読み直す.
	 *
	 * @return void
	 */
	public function test_update_pattern_rereads_theme_names() {
		$user_id = $this->login_as( 'editor' );
		AiPermissions::save( $user_id, 'select', array( 'update_pattern' ) );
		$root = get_temp_dir() . 'vkac-switch-' . wp_generate_password( 8, false );
		wp_mkdir_p( $root . '/empty' );
		wp_mkdir_p( $root . '/other/templates' );
		$dir = static function ( $path, $theme ) use ( $root ) {
			return $root . ( 'vkac-other' === $theme ? '/other' : '/empty' );
		};
		add_filter( 'stylesheet_directory', $dir, 10, 2 );
		add_filter( 'template_directory', $dir, 10, 2 );
		add_filter( 'pre_get_block_templates', '__return_empty_array' );
		try {
			foreach ( array( 'stylesheet', 'template' ) as $option ) {
				$post_id  = $this->create_pattern( array( 'sync' => 'unsynced' ) );
				$previous = get_option( $option );
				file_put_contents( $root . '/other/templates/index.html', '<!-- wp:block {"ref":' . $post_id . '} /-->' );
				$result = $this->update_with_change(
					$post_id,
					function () use ( $option ) {
						$this->write_option( $option, 'vkac-other' );
					}
				);
				$this->write_option( $option, $previous );
				wp_cache_delete( 'alloptions', 'options' );
				$this->assertSame( 'vk_ai_connector_core_ai_operation_denied', $this->error_code( $result ), $option );
			}
		} finally {
			remove_filter( 'stylesheet_directory', $dir );
			remove_filter( 'template_directory', $dir );
			remove_filter( 'pre_get_block_templates', '__return_empty_array' );
			$this->remove_path( $root );
		}
	}

	/**
	 * 保存の直前に、マルチサイトの特権管理者を読み直す.
	 *
	 * @return void
	 */
	public function test_update_pattern_rereads_super_admins() {
		global $wpdb;
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'マルチサイトで実行する（WP_MULTISITE=1）.' );
		}
		$user_id = $this->login_as( 'administrator' );
		grant_super_admin( $user_id );
		$post_id = $this->create_pattern();
		$this->assertTrue( current_user_can( 'unfiltered_html' ) );

		$result = $this->update_with_change(
			$post_id,
			static function () use ( $wpdb ) {
				$wpdb->update(
					$wpdb->sitemeta,
					array( 'meta_value' => maybe_serialize( array() ) ),
					array(
						'meta_key' => 'site_admins',
						'site_id'  => get_current_network_id(),
					)
				);
			},
			'<iframe src="https://example.com/"></iframe>'
		);
		$this->assertNotWPError( $result );
		$this->assertStringNotContainsString( '<iframe', get_post( $post_id )->post_content );
	}

	/**
	 * ファイルやフォルダーを、権限を戻しながら削除する.
	 *
	 * @param string $path 削除するパス.
	 * @return void
	 */
	private function remove_path( $path ) {
		clearstatcache();
		if ( is_link( $path ) || is_file( $path ) ) {
			unlink( $path );
		} elseif ( is_dir( $path ) ) {
			chmod( $path, 0755 );
			foreach ( array_diff( scandir( $path ), array( '.', '..' ) ) as $name ) {
				$this->remove_path( $path . '/' . $name );
			}
			rmdir( $path );
		}
	}

	/**
	 * 表の 1 行分のテーマのディレクトリを作る.
	 *
	 * 指定は「テーマのディレクトリからの相対パス => 内容」。内容は、null はフォルダー、整数は権限の変更、
	 * 配列はシンボリックリンクのリンク先、文字列はファイルの本文。「..」は 1 つ上のフォルダー.
	 *
	 * @param string               $dir   テーマのディレクトリにするパス.
	 * @param array<string, mixed> $items 作るもの.
	 * @return void
	 */
	private function build_theme( $dir, $items ) {
		foreach ( $items as $relative => $item ) {
			$path = '' === $relative ? $dir : $dir . '/' . $relative;
			// テーマのディレクトリが無くても作れるように、「..」を解決する.
			if ( 0 === strpos( $relative, '../' ) ) {
				$path = dirname( $dir ) . substr( $relative, 2 );
			}
			if ( is_int( $item ) ) {
				$path = '..' === $relative ? dirname( $dir ) : rtrim( $path, '/' );
				chmod( $path, $item );
				continue;
			}
			wp_mkdir_p( null === $item ? $path : dirname( $path ) );
			if ( is_array( $item ) ) {
				symlink( dirname( $dir ) . '/' . $item[0], $path );
			} elseif ( is_string( $item ) ) {
				file_put_contents( $path, $item );
			}
		}
		clearstatcache();
	}

	/**
	 * テーマのディレクトリ・テンプレートのフォルダー・ファイルの状態と、テーマの構成の組み合わせ.
	 *
	 * @return void
	 */
	public function test_references_theme_file_states() {
		if ( function_exists( 'posix_geteuid' ) && 0 === posix_geteuid() ) {
			$this->markTestSkipped( 'root では権限による読み取りの失敗を作れない.' );
		}
		$id  = $this->create_pattern( array( 'sync' => 'unsynced' ) );
		$ref = '<!-- wp:block {"ref":' . $id . '} /-->';

		// 説明 => 参照ありとするか・テーマのディレクトリの中身.
		$states = array(
			'ルートが無い'      => array( true, array() ),
			'ルートがリンク切れ'   => array( true, array( '' => array( 'missing' ) ) ),
			'ルートが空'       => array( false, array( '' => null ) ),
			'ルートの権限なし'    => array(
				true,
				array(
					'templates' => null,
					''          => 0000,
				),
			),
			'ルートが一覧を読めない' => array(
				true,
				array(
					'templates' => null,
					''          => 0111,
				),
			),
			'ルートをたどれない'   => array(
				true,
				array(
					'templates/a.html' => '',
					''                 => 0444,
				),
			),
			'ルートの上をたどれない' => array(
				true,
				array(
					'templates' => null,
					'..'        => 0000,
				),
			),
		);
		foreach ( array( 'templates', 'parts', 'block-templates', 'block-template-parts' ) as $f ) {
			$states += array(
				"$f に参照があり、ルートの権限なし"    => array(
					true,
					array(
						"$f/a.html" => $ref,
						''          => 0000,
					),
				),
				"$f に参照があり、ルートが一覧を読めない" => array(
					true,
					array(
						"$f/a.html" => $ref,
						''          => 0111,
					),
				),
				"$f に参照があり、ルートをたどれない"   => array(
					true,
					array(
						"$f/a.html" => $ref,
						''          => 0444,
					),
				),
				"$f が空"                 => array( false, array( $f => null ) ),
				"$f に参照のないファイル"         => array( false, array( "$f/a.html" => '' ) ),
				"$f に参照"                => array( true, array( "$f/a.html" => $ref ) ),
				"$f の下の階層に参照"           => array( true, array( "$f/sub/a.html" => $ref ) ),
				"$f の権限なし"              => array(
					true,
					array(
						$f         => null,
						"$f" . '/' => 0000,
					),
				),
				"$f が一覧を読めない"           => array(
					true,
					array(
						"$f/a.html" => '',
						$f . '/'    => 0111,
					),
				),
				"$f をたどれない"             => array(
					true,
					array(
						"$f/a.html" => '',
						$f . '/'    => 0444,
					),
				),
				"$f の下の階層だけでたどれない"      => array(
					true,
					array(
						"$f/sub/a.html" => $ref,
						$f . '/'        => 0444,
					),
				),
				"$f がリンク切れ"             => array( true, array( $f => array( 'missing' ) ) ),
				"$f のリンク先をたどれない"        => array(
					true,
					array(
						'../locked/to/a.html' => '',
						'../locked'           => 0000,
						$f                    => array( 'locked/to' ),
					),
				),
				"$f がファイル"              => array( true, array( $f => '' ) ),
				"$f のファイルを読めない"         => array(
					true,
					array(
						"$f/a.html"  => '',
						"$f/a.html/" => 0000,
					),
				),
				"$f のファイルがリンク切れ"        => array( true, array( "$f/a.html" => array( 'missing' ) ) ),
				"$f の下の階層の権限なし"         => array(
					true,
					array(
						"$f/sub/a.html" => '',
						"$f/sub" . '/'  => 0000,
					),
				),
				"$f の下の階層をたどれない"        => array(
					true,
					array(
						"$f/sub/a.html" => '',
						"$f/sub" . '/'  => 0444,
					),
				),
			);
		}

		// 構成 => テーマ名・親テーマ名・状態を作る側（null は両方が同じディレクトリ）.
		$setups = array(
			'子テーマなし'     => array( 'vkac-a', 'vkac-a', null ),
			'子テーマあり・子'   => array( 'vkac-child', 'vkac-parent', 'stylesheet' ),
			'子テーマあり・親'   => array( 'vkac-child', 'vkac-parent', 'template' ),
			'同名で子側を差し替え' => array( 'vkac-a', 'vkac-a', 'stylesheet' ),
			'同名で親側を差し替え' => array( 'vkac-a', 'vkac-a', 'template' ),
		);

		$base    = get_temp_dir() . 'vkac-states-' . wp_generate_password( 8, false );
		$dirs    = array();
		$names   = array();
		$filters = array();
		foreach ( array( 'stylesheet', 'template' ) as $side ) {
			$filters[ $side ]                = static function () use ( &$names, $side ) {
				return $names[ $side ];
			};
			$filters[ $side . '_directory' ] = static function () use ( &$dirs, $side ) {
				return $dirs[ $side ];
			};
		}
		foreach ( $filters as $hook => $filter ) {
			add_filter( $hook, $filter );
		}
		add_filter( 'pre_get_block_templates', '__return_empty_array' );
		$failures = array();

		try {
			foreach ( $setups as $setup => list( $stylesheet, $template, $side ) ) {
				foreach ( $states as $state => list( $expected, $items ) ) {
					$names  = array(
						'stylesheet' => $stylesheet,
						'template'   => $template,
					);
					$target = $base . '/case/theme';
					$other  = $base . '/other';
					wp_mkdir_p( $base . '/case' );
					$this->build_theme( $other, array( 'templates/index.html' => '' ) );
					$this->build_theme( $target, $items );
					$dirs = array(
						'stylesheet' => 'template' === $side ? $other : $target,
						'template'   => 'stylesheet' === $side ? $other : $target,
					);
					if ( PatternReferences::exists( $id ) !== $expected ) {
						$failures[] = $setup . ' / ' . $state;
					}
					$this->remove_path( $base );
				}
			}
		} finally {
			foreach ( $filters as $hook => $filter ) {
				remove_filter( $hook, $filter );
			}
			remove_filter( 'pre_get_block_templates', '__return_empty_array' );
			$this->remove_path( $base );
		}
		$this->assertSame( array(), $failures );
	}

	/**
	 * 本体が選ぶテンプレートのフォルダーが、実際のフォルダーと合わない場合も、参照を調べる.
	 *
	 * 本体の選択は、テーマのディレクトリの状態と、テーマの情報のキャッシュで決まる.
	 *
	 * @return void
	 */
	public function test_references_theme_folders_differ_from_core() {
		if ( function_exists( 'posix_geteuid' ) && 0 === posix_geteuid() ) {
			$this->markTestSkipped( 'root では権限による読み取りの失敗を作れない.' );
		}
		$id    = $this->create_pattern( array( 'sync' => 'unsynced' ) );
		$ref   = '<!-- wp:block {"ref":' . $id . '} /-->';
		$style = array(
			'style.css' => '/* Theme Name: vkac */',
			'index.php' => '',
		);

		// 説明 => 参照ありとするか・テーマの情報を読む前の中身・読んだ後の変更.
		$cases = array(
			'旧形式に参照'                    => array( true, array( 'block-templates/a.html' => $ref ), array() ),
			'旧形式に参照のないファイル'             => array( false, array( 'block-templates/a.html' => '' ), array() ),
			'旧形式に参照があり、ルートをたどれない'       => array(
				true,
				array(
					'block-templates/a.html' => $ref,
					''                       => 0444,
				),
				array(),
			),
			'旧形式のパーツに参照があり、ルートをたどれない'   => array(
				true,
				array(
					'block-template-parts/a.html' => $ref,
					''                            => 0444,
				),
				array(),
			),
			'旧形式に参照があり、style.css を読めない' => array(
				true,
				array(
					'block-templates/a.html' => $ref,
					'style.css/'             => 0000,
				),
				array(),
			),
			'現行形式の情報が残り、旧形式に参照'         => array( true, array(), array( 'block-templates/a.html' => $ref ) ),
			'旧形式の情報が残り、現行形式に参照'         => array( true, array( 'block-templates' => null ), array( 'templates/a.html' => $ref ) ),
		);

		// 権限を変えられるように、一時フォルダーを 2 つ目のテーマ置き場にする.
		global $wp_theme_directories;
		$previous = $wp_theme_directories;
		$root     = untrailingslashit( get_temp_dir() ) . '/vkac-themes-' . wp_generate_password( 8, false );
		wp_mkdir_p( $root );
		$wp_theme_directories[] = $root;

		$slug    = '';
		$filters = array();
		foreach ( array( 'stylesheet', 'template' ) as $option ) {
			$filters[ 'pre_option_' . $option ]           = static function () use ( &$slug ) {
				return $slug;
			};
			$filters[ 'pre_option_' . $option . '_root' ] = static function () use ( $root ) {
				return $root;
			};
		}
		foreach ( $filters as $hook => $filter ) {
			add_filter( $hook, $filter );
		}
		add_filter( 'pre_get_block_templates', '__return_empty_array' );
		$failures = array();
		try {
			foreach ( $cases as $case => list( $expected, $before, $after ) ) {
				// テーマの情報のキャッシュが残らないように、行ごとに別のテーマにする.
				$slug = 'vkac-real-' . wp_generate_password( 8, false );
				$dir  = $root . '/' . $slug;
				try {
					$this->build_theme( $dir, array_merge( $style, $before ) );
					$this->assertSame( $dir, get_stylesheet_directory(), $case );
					wp_get_theme( $slug )->get_block_template_folders();
					$this->build_theme( $dir, $after );
					if ( PatternReferences::exists( $id ) !== $expected ) {
						$failures[] = $case;
					}
				} finally {
					$this->remove_path( $dir );
				}
			}
		} finally {
			foreach ( $filters as $hook => $filter ) {
				remove_filter( $hook, $filter );
			}
			remove_filter( 'pre_get_block_templates', '__return_empty_array' );
			$wp_theme_directories = $previous; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- テストで足した置き場を戻す.
			$this->remove_path( $root );
		}
		$this->assertSame( array(), $failures );
	}

	/**
	 * 一覧は一定件数ずつ読み込み、読み終えた本文をキャッシュに残さない.
	 *
	 * @return void
	 */
	public function test_list_patterns_batches() {
		$this->login_as( 'editor' );
		$ids = array();
		for ( $i = 0; $i < 105; $i++ ) {
			$ids[] = $this->create_pattern( array( 'post_title' => sprintf( 'p%03d', $i ) ) );
		}
		$sizes = array();
		$spy   = static function ( $query ) use ( &$sizes ) {
			if ( 'wp_block' === $query->get( 'post_type' ) ) {
				$sizes[] = (int) $query->get( 'posts_per_page' );
			}
		};
		add_action( 'pre_get_posts', $spy );
		$result = PatternAbilities::list_patterns(
			array(
				'page'     => 2,
				'per_page' => 100,
			)
		);
		remove_action( 'pre_get_posts', $spy );

		$this->assertSame( array_slice( $ids, 100 ), array_column( $result['patterns'], 'id' ) );
		$this->assertSame( 105, $result['total'] );
		$this->assertSame( array( 100, 100 ), $sizes );
		foreach ( $ids as $id ) {
			$this->assertFalse( wp_cache_get( $id, 'posts' ) );
		}
	}

	/**
	 * 非常に大きい page は、空の一覧と総数を返す.
	 *
	 * @return void
	 */
	public function test_list_patterns_huge_page() {
		$this->login_as( 'editor' );
		$this->create_pattern();
		foreach ( array( 2, 1000000, intdiv( PHP_INT_MAX, 100 ) + 2, PHP_INT_MAX, 1.0e30 ) as $page ) {
			$result = PatternAbilities::list_patterns(
				array(
					'page'     => $page,
					'per_page' => 100,
				)
			);
			$this->assertSame( array(), $result['patterns'], (string) $page );
			$this->assertSame( 1, $result['total'], (string) $page );
		}
		$result = $this->run_ability( PatternAbilities::LIST_ABILITY, array( 'page' => PHP_INT_MAX ) );
		$this->assertSame( array(), $result['patterns'] );
	}

	/**
	 * 投稿タイプの許可リストにパターンを足しても、記事用の道具は扱わない.
	 *
	 * @return void
	 */
	public function test_post_abilities_refuse_filtered_patterns() {
		$this->login_as( 'administrator' );
		$filter = static function ( $types ) {
			$types[] = 'wp_block';
			return $types;
		};
		add_filter( 'vk_ai_connector_core_allowed_post_types', $filter );
		$this->assertNotContains( 'wp_block', PostTypes::vk_ai_connector_core_get_allowed_post_types() );
		$this->assertContains( 'post', PostTypes::vk_ai_connector_core_get_allowed_post_types() );

		$post_id = $this->create_pattern( array( 'post_status' => 'draft' ) );
		$before  = get_post( $post_id )->post_content;
		foreach ( array( 'get-post', 'update-post', 'publish-post', 'trash-post' ) as $name ) {
			$input = array( 'id' => $post_id );
			if ( 'update-post' === $name ) {
				$input['content'] = 'after';
			}
			$this->assertWPError( $this->run_ability( 'vk-ai-connector-core/' . $name, $input ), $name );
		}
		$result = $this->run_ability(
			'vk-ai-connector-core/create-draft',
			array(
				'post_type' => 'wp_block',
				'title'     => 'new',
				'content'   => 'x',
			)
		);
		$this->assertSame( 'vk_ai_connector_core_invalid_post_type', $this->error_code( $result ) );
		$types = $this->run_ability( 'vk-ai-connector-core/list-post-types', array() );
		$this->assertNotContains( 'wp_block', array_column( $types['post_types'], 'name' ) );

		$this->assertSame( $before, get_post( $post_id )->post_content );
		$this->assertSame( 'draft', get_post_status( $post_id ) );
		remove_filter( 'vk_ai_connector_core_allowed_post_types', $filter );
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
