<?php
/**
 * ウィジェット操作の統合テスト。
 *
 * @package vk-ai-connector-core
 */

use VektorInc\AiConnectorCore\Content\WidgetAbilities;
use VektorInc\AiConnectorCore\OAuth\OauthConsentText;
use VektorInc\AiConnectorCore\Permissions\AiPermissions;

/** 本体 REST API を通したウィジェットの読み書き・検査・権限を検証する。 */
class WidgetAbilitiesTest extends WP_UnitTestCase {
	use VK_AI_Connector_Core_Ability_Test_Helpers;

	private const PREFIX = 'vk-ai-connector-core/';
	private const AREA   = 'vkac-area';
	private const OTHER  = 'vkac-other';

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
	 * クラシックテーマとウィジェットエリアを用意する。
	 *
	 * @return void
	 */
	public function set_up() {
		parent::set_up();
		global $wp_theme_directories, $_wp_sidebars_widgets, $wp_rest_server;
		// 本体はサーバーごとに 1 回だけ配置を整理するため、テストごとに作り直す.
		$wp_rest_server             = null;
		$this->original_theme       = get_stylesheet();
		$this->original_directories = $wp_theme_directories;
		register_theme_directory( __DIR__ . '/fixtures/themes' );
		wp_clean_themes_cache();
		switch_theme( 'vkac-classic' );

		foreach ( array(
			self::AREA  => 'Test area',
			self::OTHER => 'Other area',
		) as $id => $name ) {
			register_sidebar(
				array(
					'id'          => $id,
					'name'        => $name,
					'description' => $name . ' description',
				)
			);
		}
		update_option( 'widget_block', array( '_multiwidget' => 1 ) );
		wp_set_sidebars_widgets(
			array(
				'wp_inactive_widgets' => array(),
				self::AREA            => array(),
				self::OTHER           => array(),
			)
		);
		$_wp_sidebars_widgets = null;
		$this->login_as( 'administrator' );
	}

	/**
	 * テーマ・エリア・利用者を復元する。
	 *
	 * @return void
	 */
	public function tear_down() {
		global $wp_theme_directories, $_wp_sidebars_widgets;
		unregister_sidebar( self::AREA );
		unregister_sidebar( self::OTHER );
		remove_all_filters( 'rest_pre_dispatch' );
		switch_theme( $this->original_theme );
		$wp_theme_directories = $this->original_directories;
		wp_clean_themes_cache();
		$_wp_sidebars_widgets = null;
		wp_set_current_user( 0 );
		parent::tear_down();
	}

	/**
	 * 段落ブロックのマークアップを返す。
	 *
	 * @param string $text 本文.
	 * @return string ブロックマークアップ.
	 */
	private function paragraph( $text ) {
		return '<!-- wp:paragraph --><p>' . $text . '</p><!-- /wp:paragraph -->';
	}

	/**
	 * 道具を実行する。
	 *
	 * @param string $name  名前空間を除いた道具名.
	 * @param array  $input 入力.
	 * @return mixed 結果.
	 */
	private function run_tool( $name, $input = array() ) {
		return $this->run_ability( self::PREFIX . $name, $input );
	}

	/**
	 * エリアにブロックを追加して、追加した ID を返す。
	 *
	 * @param string $content ブロックマークアップ.
	 * @return string[] ウィジェット ID.
	 */
	private function add( $content ) {
		$result = $this->run_tool(
			'add-widget-blocks',
			array(
				'area_id' => self::AREA,
				'content' => $content,
			)
		);
		$this->assertNotWPError( $result );
		return array_column( $result['added'], 'id' );
	}

	/**
	 * 旧形式のテキストウィジェットをエリアに置く。
	 *
	 * @return string ウィジェット ID.
	 */
	private function add_legacy_widget() {
		$request = new WP_REST_Request( 'POST', '/wp/v2/widgets' );
		$request->set_body_params(
			array(
				'id_base'  => 'text',
				'sidebar'  => self::AREA,
				'instance' => array(
					'raw' => array(
						'title' => 'Legacy title',
						'text'  => 'Legacy body',
					),
				),
			)
		);
		$response = rest_do_request( $request );
		$this->assertFalse( $response->is_error() );
		return $response->get_data()['id'];
	}

	/**
	 * エリアの公開画面の出力を返す。
	 *
	 * @return string HTML.
	 */
	private function sidebar_output() {
		ob_start();
		dynamic_sidebar( self::AREA );
		return ob_get_clean();
	}

	/**
	 * 保存状態を返す。
	 *
	 * @return array 配置と設定値.
	 */
	private function stored() {
		return array( get_option( 'sidebars_widgets' ), get_option( 'widget_block' ), get_option( 'widget_text' ) );
	}

	/**
	 * 登録と annotations を確認する。
	 *
	 * @return void
	 */
	public function test_register() {
		$cases = array(
			'list-widget-areas'   => array( true, false, true ),
			'get-widget-area'     => array( true, false, true ),
			'add-widget-blocks'   => array( false, false, false ),
			'update-block-widget' => array( false, true, true ),
			'delete-widget'       => array( false, true, false ),
		);
		foreach ( $cases as $name => $expected ) {
			$annotations = wp_get_ability( self::PREFIX . $name )->get_meta()['annotations'];
			$this->assertSame( $expected, array( $annotations['readonly'], $annotations['destructive'], $annotations['idempotent'] ), $name );
		}
	}

	/**
	 * 登録済みのエリアだけを返すことを確認する。
	 *
	 * @return void
	 */
	public function test_list_areas() {
		$this->add( $this->paragraph( 'one' ) );
		$result = $this->run_tool( 'list-widget-areas' );
		$items  = array_column( $result['items'], null, 'id' );
		$this->assertSame( count( $items ), $result['total'] );
		$this->assertSame(
			array(
				'id'           => self::AREA,
				'name'         => 'Test area',
				'description'  => 'Test area description',
				'widget_count' => 1,
			),
			$items[ self::AREA ]
		);
		$this->assertSame( 0, $items[ self::OTHER ]['widget_count'] );
		$this->assertArrayNotHasKey( 'wp_inactive_widgets', $items );
	}

	/**
	 * 一度も配置が保存されていないエリアも一覧に出ることを確認する。
	 *
	 * @return void
	 */
	public function test_list_areas_includes_unsaved_area() {
		register_sidebar(
			array(
				'id'   => 'vkac-new',
				'name' => 'New area',
			)
		);
		$result = $this->run_tool( 'list-widget-areas' );
		unregister_sidebar( 'vkac-new' );
		$this->assertContains( 'vkac-new', array_column( $result['items'], 'id' ) );
	}

	/**
	 * 同じ処理の中で追加のあとに一覧を取得しても、追加した内容が消えないことを確認する。
	 *
	 * @return void
	 */
	public function test_list_areas_keeps_added_widgets() {
		$ids = $this->add( $this->paragraph( 'one' ) );
		$this->run_tool( 'list-widget-areas' );
		$this->assertSame( $ids, get_option( 'sidebars_widgets' )[ self::AREA ] );
	}

	/**
	 * ブロックと旧形式を並び順で返し、存在しないエリアを拒否する。
	 *
	 * @return void
	 */
	public function test_get_area() {
		$content  = $this->paragraph( 'block \\ "quoted"' );
		$block_id = $this->add( $content )[0];
		$text_id  = $this->add_legacy_widget();
		$result   = $this->run_tool( 'get-widget-area', array( 'area_id' => self::AREA ) );

		$this->assertSame( array( $block_id, $text_id ), array_column( $result['widgets'], 'id' ) );
		$this->assertSame( 'block', $result['widgets'][0]['format'] );
		$this->assertSame( $content, $result['widgets'][0]['content'] );
		$legacy = $result['widgets'][1];
		$this->assertSame( 'legacy', $legacy['format'] );
		$this->assertSame( 'text', $legacy['type'] );
		$this->assertSame( 'Text', $legacy['name'] );
		$this->assertSame( 'Legacy title', $legacy['settings']->title );
		$this->assertStringContainsString( 'Legacy body', $legacy['rendered'] );
		$this->assertSame( array(), $this->run_tool( 'get-widget-area', array( 'area_id' => self::OTHER ) )['widgets'] );

		foreach ( array( 'missing', 'wp_inactive_widgets' ) as $area_id ) {
			$this->assertSame( 'vk_ai_connector_core_widget_area_not_found', $this->error_code( $this->run_tool( 'get-widget-area', array( 'area_id' => $area_id ) ) ), $area_id );
		}
	}

	/**
	 * 複数ブロックが別々のウィジェットになり、末尾に渡した順で入ることを確認する。
	 *
	 * @return void
	 */
	public function test_add_blocks() {
		$existing = $this->add( $this->paragraph( 'existing' ) )[0];
		$second   = $this->paragraph( 'second' );
		$third    = '<!-- wp:group --><div class="wp-block-group">' . $this->paragraph( 'inner' ) . '</div><!-- /wp:group -->';
		$result   = $this->run_tool(
			'add-widget-blocks',
			array(
				'area_id' => self::AREA,
				'content' => "\n" . $second . "\n\n" . $third . "\n",
			)
		);

		$ids = array_column( $result['added'], 'id' );
		$this->assertCount( 2, $ids );
		$this->assertSame( array( $second, $third ), array_column( $result['added'], 'content' ) );
		$this->assertSame( array_merge( array( $existing ), $ids ), wp_get_sidebars_widgets()[ self::AREA ] );
		$output = $this->sidebar_output();
		$this->assertLessThan( strpos( $output, 'second' ), strpos( $output, 'existing' ) );
		$this->assertLessThan( strpos( $output, 'inner' ), strpos( $output, 'second' ) );
	}

	/**
	 * 保存できない内容と対象を拒否し、何も保存しないことを確認する。
	 *
	 * @return void
	 */
	public function test_add_blocks_rejects() {
		$this->add( $this->paragraph( 'existing' ) );
		$before = $this->stored();
		$cases  = array(
			'空'             => array( self::AREA, '', 'vk_ai_connector_core_empty_widget_content' ),
			'空白だけ'          => array( self::AREA, " \n\n ", 'vk_ai_connector_core_empty_widget_content' ),
			'生の HTML'       => array( self::AREA, '<p>raw</p>', 'vk_ai_connector_core_not_block_markup' ),
			'ブロックの後ろに HTML' => array( self::AREA, $this->paragraph( 'ok' ) . '<p>raw</p>', 'vk_ai_connector_core_not_block_markup' ),
			'存在しないエリア'      => array( 'missing', $this->paragraph( 'ok' ), 'vk_ai_connector_core_widget_area_not_found' ),
			'使用停止中'         => array( 'wp_inactive_widgets', $this->paragraph( 'ok' ), 'vk_ai_connector_core_inactive_widgets_add' ),
		);
		foreach ( $cases as $label => list( $area_id, $content, $code ) ) {
			$result = $this->run_tool(
				'add-widget-blocks',
				array(
					'area_id' => $area_id,
					'content' => $content,
				)
			);
			$this->assertSame( $code, $this->error_code( $result ), $label );
			$this->assertSame( $before, $this->stored(), $label );
		}
	}

	/**
	 * 途中で失敗したときに、追加できた ID と失敗位置を返すことを確認する。
	 *
	 * @return void
	 */
	public function test_add_blocks_partial_failure() {
		$content = $this->paragraph( 'first' ) . $this->paragraph( 'second' ) . $this->paragraph( 'third' );
		foreach ( array( 1, 2 ) as $fail_at ) {
			$before = wp_get_sidebars_widgets()[ self::AREA ];
			$posts  = 0;
			remove_all_filters( 'rest_pre_dispatch' );
			add_filter(
				'rest_pre_dispatch',
				static function ( $result, $server, $request ) use ( &$posts, $fail_at ) {
					if ( 'POST' === $request->get_method() && '/wp/v2/widgets' === $request->get_route() && ++$posts === $fail_at ) {
						return new WP_Error( 'vkac_fail', 'Save failed.' );
					}
					return $result;
				},
				10,
				3
			);
			$error = $this->run_tool(
				'add-widget-blocks',
				array(
					'area_id' => self::AREA,
					'content' => $content,
				)
			);

			$added = array_values( array_diff( wp_get_sidebars_widgets()[ self::AREA ], $before ) );
			$this->assertSame( 'vk_ai_connector_core_widget_add_incomplete', $this->error_code( $error ) );
			$this->assertSame( $fail_at, $posts, '失敗した後は保存を続けない' );
			$this->assertCount( $fail_at - 1, $added );
			$this->assertSame( $added, $error->get_error_data()['added_ids'] );
			$this->assertSame( $fail_at, $error->get_error_data()['failed_position'] );
			$message = $error->get_error_message();
			$this->assertStringContainsString( 'block ' . $fail_at . ' of 3', $message );
			$this->assertStringContainsString( $added ? implode( ', ', $added ) : 'No widgets were added.', $message );
			$this->assertStringContainsString( 'Save failed.', $message );
		}
	}

	/**
	 * 無制限の HTML を書けない利用者の内容は本体が無害化し、保存後の内容を返す。
	 *
	 * @return void
	 */
	public function test_add_blocks_sanitizes() {
		add_filter(
			'map_meta_cap',
			static function ( $caps, $cap ) {
				return 'unfiltered_html' === $cap ? array( 'do_not_allow' ) : $caps;
			},
			10,
			2
		);
		$result = $this->run_tool(
			'add-widget-blocks',
			array(
				'area_id' => self::AREA,
				'content' => '<!-- wp:html --><script>alert(1)</script><p>safe</p><!-- /wp:html -->',
			)
		);
		remove_all_filters( 'map_meta_cap' );
		$this->assertStringNotContainsString( '<script', $result['added'][0]['content'] );
		$this->assertStringContainsString( '<p>safe</p>', $result['added'][0]['content'] );
		$this->assertSame( $result['added'][0]['content'], get_option( 'widget_block' )[ (int) substr( $result['added'][0]['id'], 6 ) ]['content'] );
	}

	/**
	 * 変更が公開画面の出力に反映されることを確認する。
	 *
	 * @return void
	 */
	public function test_update_widget() {
		$ids = $this->add( $this->paragraph( 'before' ) . $this->paragraph( 'keep' ) );
		foreach ( array( $this->paragraph( 'after \\ "quoted"' ), '<!-- wp:search /-->' ) as $content ) {
			$result = $this->run_tool(
				'update-block-widget',
				array(
					'widget_id' => $ids[0],
					'content'   => "\n" . $content . "\n",
				)
			);
			$this->assertSame(
				array(
					'id'      => $ids[0],
					'area_id' => self::AREA,
					'content' => $content,
				),
				$result
			);
		}
		$output = $this->sidebar_output();
		$this->assertStringContainsString( 'wp-block-search', $output );
		$this->assertStringNotContainsString( 'before', $output );
		$this->assertStringContainsString( 'keep', $output );
		$this->assertSame( $ids, wp_get_sidebars_widgets()[ self::AREA ] );
	}

	/**
	 * 2 個以上・空・生の HTML・旧形式・存在しない ID は保存内容を変えずに断る。
	 *
	 * @return void
	 */
	public function test_update_widget_rejects() {
		$block_id = $this->add( $this->paragraph( 'before' ) )[0];
		$text_id  = $this->add_legacy_widget();
		$before   = $this->stored();
		$ok       = $this->paragraph( 'ok' );
		$cases    = array(
			'2個'         => array( $block_id, $ok . $ok, 'vk_ai_connector_core_multiple_widget_blocks' ),
			'空'          => array( $block_id, '', 'vk_ai_connector_core_empty_widget_content' ),
			'生の HTML'    => array( $block_id, '<p>raw</p>', 'vk_ai_connector_core_not_block_markup' ),
			'旧形式'        => array( $text_id, $ok, 'vk_ai_connector_core_legacy_widget_update' ),
			'存在しない ID'   => array( 'block-999', $ok, 'vk_ai_connector_core_widget_not_found' ),
			'パスの区切り'     => array( $block_id . '/../../posts', $ok, 'vk_ai_connector_core_widget_not_found' ),
			'クエリーの区切り'   => array( $block_id . '?force=1', $ok, 'vk_ai_connector_core_widget_not_found' ),
			'エンコードした区切り' => array( $block_id . '%2F', $ok, 'vk_ai_connector_core_widget_not_found' ),
			'末尾の改行'      => array( $block_id . "\n", $ok, 'vk_ai_connector_core_widget_not_found' ),
		);
		foreach ( $cases as $label => list( $widget_id, $content, $code ) ) {
			$result = $this->run_tool(
				'update-block-widget',
				array(
					'widget_id' => $widget_id,
					'content'   => $content,
				)
			);
			$this->assertSame( $code, $this->error_code( $result ), $label );
			$this->assertSame( $before, $this->stored(), $label );
		}
	}

	/**
	 * ブロックと旧形式を使用停止中へ移し、設定値を残すことを確認する。
	 *
	 * @return void
	 */
	public function test_delete_widget() {
		$block_id = $this->add( $this->paragraph( 'removed' ) )[0];
		$text_id  = $this->add_legacy_widget();
		$settings = array( get_option( 'widget_block' ), get_option( 'widget_text' ) );

		foreach ( array( $block_id, $text_id ) as $widget_id ) {
			$this->assertSame(
				array(
					'id'               => $widget_id,
					'area_id'          => 'wp_inactive_widgets',
					'previous_area_id' => self::AREA,
				),
				$this->run_tool( 'delete-widget', array( 'widget_id' => $widget_id ) )
			);
		}
		$inactive = wp_get_sidebars_widgets()['wp_inactive_widgets'];
		$this->assertContains( $block_id, $inactive );
		$this->assertContains( $text_id, $inactive );
		$this->assertSame( array(), wp_get_sidebars_widgets()[ self::AREA ] );
		$this->assertSame( $settings, array( get_option( 'widget_block' ), get_option( 'widget_text' ) ) );
		$this->assertSame( '', $this->sidebar_output() );

		// 使用停止中のウィジェットと存在しない ID は削除しない.
		$before = $this->stored();
		foreach ( array(
			$block_id   => 'vk_ai_connector_core_inactive_widget_delete',
			'block-999' => 'vk_ai_connector_core_widget_not_found',
			'../posts'  => 'vk_ai_connector_core_widget_not_found',
		) as $widget_id => $code ) {
			$this->assertSame( $code, $this->error_code( $this->run_tool( 'delete-widget', array( 'widget_id' => $widget_id ) ) ), $widget_id );
			$this->assertSame( $before, $this->stored(), $widget_id );
		}
	}

	/**
	 * 権限の無い利用者と、任せていない利用者は全道具を使えない。
	 *
	 * @return void
	 */
	public function test_can_operate() {
		$widget_id = $this->add( $this->paragraph( 'before' ) )[0];
		$before    = $this->stored();
		$content   = $this->paragraph( 'denied' );
		$inputs    = array(
			'list-widget-areas'   => array(),
			'get-widget-area'     => array( 'area_id' => self::AREA ),
			'add-widget-blocks'   => array(
				'area_id' => self::AREA,
				'content' => $content,
			),
			'update-block-widget' => array(
				'widget_id' => $widget_id,
				'content'   => $content,
			),
			'delete-widget'       => array( 'widget_id' => $widget_id ),
		);

		$this->login_as( 'editor' );
		foreach ( $inputs as $name => $input ) {
			$this->assertSame( 'vk_ai_connector_core_widgets_forbidden', $this->error_code( $this->run_tool( $name, $input ) ), $name );
		}

		$admin = $this->login_as( 'administrator' );
		foreach ( $inputs as $name => $input ) {
			// 対象の項目だけを外すと、その道具が断られる.
			$item = str_replace( '-', '_', $name );
			AiPermissions::save( $admin, 'select', array_values( array_diff( array_keys( AiPermissions::items() ), array( $item ) ) ) );
			$this->assertSame( 'vk_ai_connector_core_ai_operation_denied', $this->error_code( $this->run_tool( $name, $input ) ), $name );
		}
		$this->assertSame( $before, $this->stored() );

		// 対象の項目だけを任せれば実行できる.
		foreach ( $inputs as $name => $input ) {
			AiPermissions::save( $admin, 'select', array( str_replace( '-', '_', $name ) ) );
			$this->assertNotWPError( $this->run_tool( $name, $input ), $name );
		}
	}

	/**
	 * 道具の説明・許可項目の注記・許可画面の注意書きを確認する。
	 *
	 * @return void
	 */
	public function test_cautions() {
		$undo  = 'Widgets have no revision history, so rewritten content (text, images, links, and so on) cannot be undone.';
		$cases = array(
			'add-widget-blocks'   => array( 'Changes appear on the live site immediately.', 'can replace the default content the theme shows there.' ),
			'update-block-widget' => array( $undo, 'Tell the user this before you change a widget.', 'Changes appear on the live site immediately.' ),
			'delete-widget'       => array( 'a person can restore it', 'show its default content there.', 'Changes appear on the live site immediately.' ),
		);
		foreach ( $cases as $name => $sentences ) {
			foreach ( $sentences as $sentence ) {
				$this->assertStringContainsString( $sentence, wp_get_ability( self::PREFIX . $name )->get_description(), $name );
			}
		}
		$items = AiPermissions::items();
		$this->assertStringContainsString( $undo, $items['update_block_widget']['note'] );
		$this->assertStringContainsString( 'Changes appear on the site immediately.', $items['add_widget_blocks']['note'] );
		$this->assertStringContainsString( 'Removed widgets move to Inactive Widgets. You can restore them under Appearance > Widgets.', $items['delete_widget']['note'] );

		// 許可画面の注意は、書き換えを任せている場合だけ出す.
		$admin   = get_current_user_id();
		$warning = 'Rewriting block widgets cannot be undone.';
		AiPermissions::save( $admin, 'all', array() );
		$this->assertStringContainsString( $warning, OauthConsentText::vk_ai_connector_core_get_consent_text() );
		AiPermissions::save( $admin, 'select', array( 'add_widget_blocks' ) );
		$this->assertStringNotContainsString( $warning, OauthConsentText::vk_ai_connector_core_get_consent_text() );

		// 外したウィジェットを戻せることは、外すことを任せている場合だけ出す.
		$restore = 'Widgets removed by the AI are kept in Inactive Widgets and can be restored.';
		$this->assertStringNotContainsString( $restore, OauthConsentText::vk_ai_connector_core_get_consent_text() );
		AiPermissions::save( $admin, 'select', array( 'delete_widget' ) );
		$this->assertStringContainsString( $restore, OauthConsentText::vk_ai_connector_core_get_consent_text() );
	}

	/**
	 * 本体 REST API のエラーはそのまま返す。
	 *
	 * @return void
	 */
	public function test_list_areas_returns_rest_error() {
		add_filter(
			'rest_pre_dispatch',
			static function () {
				return new WP_Error( 'vkac_fail', 'REST failed.' );
			}
		);
		$this->assertSame( 'vkac_fail', $this->error_code( WidgetAbilities::list_areas() ) );
	}

	/**
	 * 受け付ける形は元の文字列を保って切り出し、受け付けない形は何も保存しない。
	 *
	 * @return void
	 */
	public function test_add_blocks_content_shapes() {
		$p       = $this->paragraph( 'ok' );
		$group   = static function ( $inner ) {
			return '<!-- wp:group --><div class="wp-block-group">' . $inner . '</div><!-- /wp:group -->';
		};
		$objects = '<!-- wp:vkac/box {"empty":{},"list":[],"nested":{"a":{}}} --><div></div><!-- /wp:vkac/box -->';
		$mb      = '<!-- wp:paragraph {"title":"日本語😀"} --><p>マルチバイト😀</p><!-- /wp:paragraph -->';
		$void    = '<!-- wp:search {"query":{}} /-->';
		$spaced  = "<!--\twp:paragraph\n--><p>tab</p><!--\n/wp:paragraph\t-->";
		$full    = '<!-- wp:core/paragraph --><p>core</p><!-- /wp:paragraph -->';
		$bad     = 'vk_ai_connector_core_unbalanced_blocks';
		$json    = 'vk_ai_connector_core_invalid_block_attributes';
		$html    = 'vk_ai_connector_core_not_block_markup';
		$empty   = 'vk_ai_connector_core_empty_widget_content';

		// 期待値は、受け付ける場合は切り出した文字列の配列、断る場合はエラーコード.
		$cases = array(
			'1個'                   => array( $p, array( $p ) ),
			'空白・改行を挟む 2 個'         => array( " \n" . $p . "\r\n\t " . $void . "\n", array( $p, $void ) ),
			'間を空けない 2 個'           => array( $void . $p, array( $void, $p ) ),
			'入れ子'                  => array( $group( $p . $void ) . $p, array( $group( $p . $void ), $p ) ),
			'同じ名前の入れ子'             => array( $group( $group( $p ) ), array( $group( $group( $p ) ) ) ),
			'空のオブジェクトと配列・名前空間'     => array( $objects, array( $objects ) ),
			'マルチバイト文字'             => array( $mb . "\n" . $mb, array( $mb, $mb ) ),
			'区切りの中のタブと改行'          => array( $spaced, array( $spaced ) ),
			'core/ の有無が開始と終了で違う'   => array( $full, array( $full ) ),
			'中の HTML に区切りでないコメント'  => array( $group( '<!-- note -->' ), array( $group( '<!-- note -->' ) ) ),
			'終了が足りない'              => array( '<!-- wp:paragraph --><p>a</p>', $bad ),
			'2個目が閉じていない'           => array( $p . '<!-- wp:paragraph --><p>a</p>', $bad ),
			'入れ子の内側が閉じていない'        => array( $group( '<!-- wp:paragraph --><p>a</p>' ), $bad ),
			'同じ名前の入れ子で終了が 1 つ足りない' => array( '<!-- wp:group -->' . $group( $p ), $bad ),
			'終了が余る'                => array( $p . '<!-- /wp:paragraph -->', $bad ),
			'終了だけ'                 => array( '<!-- /wp:paragraph -->', $bad ),
			'終了の名前が違う'             => array( '<!-- wp:paragraph --><p>a</p><!-- /wp:heading -->', $bad ),
			'終了の名前空間が違う'           => array( '<!-- wp:vkac/box -->a<!-- /wp:other/box -->', $bad ),
			'入れ子の終了の順が違う'          => array( '<!-- wp:group --><!-- wp:quote --><!-- /wp:group --><!-- /wp:quote -->', $bad ),
			'属性の JSON が壊れている'      => array( '<!-- wp:paragraph {"a":} --><p>a</p><!-- /wp:paragraph -->', $json ),
			'自己終了の属性の JSON が壊れている' => array( '<!-- wp:search {"a":} /-->', $json ),
			'属性の括弧が閉じていない'         => array( '<!-- wp:search {"a":1 /-->', $html ),
			'大文字のブロック名'            => array( '<!-- wp:Paragraph /-->', $html ),
			'前に HTML'              => array( '<p>raw</p>' . $p, $html ),
			'間に HTML'              => array( $p . '<p>raw</p>' . $p, $html ),
			'後ろに HTML'             => array( $p . '<p>raw</p>', $html ),
			'前に区切りでないコメント'         => array( '<!-- note -->' . $p, $html ),
			'空'                    => array( '', $empty ),
			'空白と改行だけ'              => array( " \n\t ", $empty ),
		);
		foreach ( $cases as $label => list( $content, $expected ) ) {
			$before = $this->stored();
			$result = $this->run_tool(
				'add-widget-blocks',
				array(
					'area_id' => self::AREA,
					'content' => $content,
				)
			);
			if ( is_string( $expected ) ) {
				$this->assertSame( $expected, $this->error_code( $result ), $label );
				$this->assertSame( $before, $this->stored(), $label );
				continue;
			}
			$this->assertNotWPError( $result, $label );
			$this->assertSame( $expected, array_column( $result['added'], 'content' ), $label );

			// 切り出した 1 個ずつの解析結果が、全体の解析結果と一致することを確かめる.
			$whole = array_values( array_filter( parse_blocks( $content ), static fn( $block ) => null !== $block['blockName'] ) );
			$this->assertEquals( $whole, array_merge( ...array_map( 'parse_blocks', $expected ) ), $label );
		}
	}

	/**
	 * 書き換えでも壊れたブロックは断り、元の本文を残す。受け付ける本文は書き方を変えない。
	 *
	 * @return void
	 */
	public function test_update_widget_content_shapes() {
		$id     = $this->add( $this->paragraph( 'before' ) )[0];
		$before = $this->stored();
		$cases  = array(
			'閉じていない'   => array( '<!-- wp:paragraph --><p>a</p>', 'vk_ai_connector_core_unbalanced_blocks' ),
			'終了の名前が違う' => array( '<!-- wp:paragraph --><p>a</p><!-- /wp:heading -->', 'vk_ai_connector_core_unbalanced_blocks' ),
			'属性の JSON' => array( '<!-- wp:search {"a":} /-->', 'vk_ai_connector_core_invalid_block_attributes' ),
		);
		foreach ( $cases as $label => list( $content, $code ) ) {
			$input = array(
				'widget_id' => $id,
				'content'   => $content,
			);
			$this->assertSame( $code, $this->error_code( $this->run_tool( 'update-block-widget', $input ) ), $label );
			$this->assertSame( $before, $this->stored(), $label );
		}

		$content = '<!-- wp:vkac/box {"empty":{},"list":[]} /-->';
		$result  = $this->run_tool(
			'update-block-widget',
			array(
				'widget_id' => $id,
				'content'   => $content,
			)
		);
		$this->assertSame( $content, $result['content'] );
		$this->assertSame( $content, get_option( 'widget_block' )[ (int) substr( $id, 6 ) ]['content'] );
	}

	/**
	 * 旧形式のウィジェットを含むブロックは、どの階層にあっても保存しない。
	 *
	 * @return void
	 */
	public function test_legacy_widget_block_rejected() {
		$id     = $this->add( $this->paragraph( 'before' ) )[0];
		$before = $this->stored();
		$legacy = '<!-- wp:legacy-widget {"idBase":"text"} /-->';
		$cases  = array(
			'自己終了'        => $legacy,
			'core/ を付ける'  => '<!-- wp:core/legacy-widget /-->',
			'区切りの中のタブと改行' => "<!--\twp:legacy-widget\n/-->",
			'開始と終了'       => '<!-- wp:legacy-widget -->a<!-- /wp:legacy-widget -->',
			'入れ子'         => '<!-- wp:group --><div><!-- wp:group --><div>' . $legacy . '</div><!-- /wp:group --></div><!-- /wp:group -->',
			'2個目'         => $this->paragraph( 'ok' ) . $legacy,
		);
		foreach ( $cases as $label => $content ) {
			$inputs = array(
				'add-widget-blocks'   => array(
					'area_id' => self::AREA,
					'content' => $content,
				),
				'update-block-widget' => array(
					'widget_id' => $id,
					'content'   => $content,
				),
			);
			foreach ( $inputs as $tool => $input ) {
				$this->assertSame( 'vk_ai_connector_core_legacy_widget_block', $this->error_code( $this->run_tool( $tool, $input ) ), $label );
				$this->assertSame( $before, $this->stored(), $label );
			}
		}
	}

	/**
	 * 保存直前の本文が旧形式のウィジェットを含む場合も保存しない。
	 *
	 * @return void
	 */
	public function test_legacy_widget_block_rejected_before_save() {
		$id     = $this->add( $this->paragraph( 'before' ) )[0];
		$placed = wp_get_sidebars_widgets()[ self::AREA ];
		$filter = static function ( $instance ) {
			$instance['content'] = '<!-- wp:legacy-widget {"idBase":"text"} /-->';
			return $instance;
		};
		add_filter( 'widget_update_callback', $filter );
		$updated = $this->run_tool(
			'update-block-widget',
			array(
				'widget_id' => $id,
				'content'   => $this->paragraph( 'after' ),
			)
		);
		$added   = $this->without_core_warning(
			function () {
				return $this->run_tool(
					'add-widget-blocks',
					array(
						'area_id' => self::AREA,
						'content' => $this->paragraph( 'after' ),
					)
				);
			}
		);
		remove_filter( 'widget_update_callback', $filter );

		$this->assertSame( 'vk_ai_connector_core_legacy_widget_block', $this->error_code( $updated ) );
		$this->assertSame( 'vk_ai_connector_core_widget_add_incomplete', $this->error_code( $added ) );
		$this->assertSame( $placed, array_values( wp_get_sidebars_widgets()[ self::AREA ] ) );
		$this->assertSame( $this->paragraph( 'before' ), get_option( 'widget_block' )[ (int) substr( $id, 6 ) ]['content'] );
	}

	/**
	 * 保存が取り消された追加は、本文の無い配置を残さず、追加できた分を返す。
	 *
	 * @return void
	 */
	public function test_add_blocks_cancelled_save() {
		$existing = $this->add( $this->paragraph( 'existing' ) )[0];
		$seen     = array();
		$filter   = static function ( $instance, $new_instance ) use ( &$seen ) {
			$seen[] = $new_instance['content'];
			return false !== strpos( $new_instance['content'], 'second' ) ? false : $instance;
		};
		add_filter( 'widget_update_callback', $filter, 10, 2 );
		$error = $this->without_core_warning(
			function () {
				return $this->run_tool(
					'add-widget-blocks',
					array(
						'area_id' => self::AREA,
						'content' => $this->paragraph( 'first' ) . $this->paragraph( 'second' ) . $this->paragraph( 'third' ),
					)
				);
			}
		);
		remove_filter( 'widget_update_callback', $filter );

		$this->assertSame( 'vk_ai_connector_core_widget_add_incomplete', $this->error_code( $error ) );
		$this->assertSame( 2, $error->get_error_data()['failed_position'] );
		$added = $error->get_error_data()['added_ids'];
		$this->assertCount( 1, $added );
		$this->assertCount( 2, $seen, '3 個目は保存しない' );
		$this->assertSame( array( $existing, $added[0] ), array_values( wp_get_sidebars_widgets()[ self::AREA ] ) );
		// 取り消した ID は、設定も配置も残らない.
		$cancelled = 'block-' . ( (int) substr( $added[0], 6 ) + 1 );
		$this->assertArrayNotHasKey( (int) substr( $cancelled, 6 ), get_option( 'widget_block' ) );
		$this->assertNull( wp_find_widgets_sidebar( $cancelled ) );
		$this->assertFalse( has_filter( 'widget_update_callback' ), '確認用のフィルターを残さない' );
	}

	/**
	 * 取り消された書き換えはエラーにし、同じ内容の再送と本体の無害化は成功にする。
	 *
	 * @return void
	 */
	public function test_update_widget_cancelled_save() {
		$content = $this->paragraph( 'before' );
		$id      = $this->add( $content )[0];
		$input   = array(
			'widget_id' => $id,
			'content'   => $this->paragraph( 'after' ),
		);
		$before  = $this->stored();

		// フィルターで false を返す場合と、オプションの保存が止められる場合.
		$cancels = array(
			'widget_update_callback'         => '__return_false',
			'pre_update_option_widget_block' => static function ( $value, $old_value ) {
				return $old_value;
			},
		);
		foreach ( $cancels as $hook => $callback ) {
			add_filter( $hook, $callback, 10, 2 );
			$result = $this->run_tool( 'update-block-widget', $input );
			remove_filter( $hook, $callback );
			$this->assertSame( 'vk_ai_connector_core_widget_not_saved', $this->error_code( $result ), $hook );
			$this->assertSame( $before, $this->stored(), $hook );
		}

		$input['content'] = $content;
		$this->assertSame( $content, $this->run_tool( 'update-block-widget', $input )['content'] );

		// 無害化した結果が今の本文と同じになる再送も成功にする.
		add_filter(
			'map_meta_cap',
			static function ( $caps, $cap ) {
				return 'unfiltered_html' === $cap ? array( 'do_not_allow' ) : $caps;
			},
			10,
			2
		);
		$input['content'] = '<!-- wp:paragraph --><p>before<script></script></p><!-- /wp:paragraph -->';
		$result           = $this->run_tool( 'update-block-widget', $input );
		remove_all_filters( 'map_meta_cap' );
		$this->assertSame( $content, $result['content'] );
	}

	/**
	 * 数字だけの ID のエリアでも、件数・ID・順序が一致する。
	 *
	 * @return void
	 */
	public function test_numeric_area_id() {
		foreach ( array( '123', 456 ) as $registered_id ) {
			$area_id = (string) $registered_id;
			register_sidebar(
				array(
					'id'          => $registered_id,
					'name'        => 'Numeric area',
					'description' => 'Numeric description',
				)
			);
			$added  = $this->run_tool(
				'add-widget-blocks',
				array(
					'area_id' => $area_id,
					'content' => $this->paragraph( 'one' ) . $this->paragraph( 'two' ),
				)
			);
			$ids    = array_column( $added['added'], 'id' );
			$listed = array_column( $this->run_tool( 'list-widget-areas' )['items'], null, 'id' );
			$got    = $this->run_tool( 'get-widget-area', array( 'area_id' => $area_id ) );

			$this->assertSame( $area_id, $added['area_id'] );
			$this->assertSame(
				array(
					'id'           => $area_id,
					'name'         => 'Numeric area',
					'description'  => 'Numeric description',
					'widget_count' => 2,
				),
				$listed[ $registered_id ]
			);
			$this->assertSame( $ids, array_column( $got['widgets'], 'id' ) );

			$updated = $this->run_tool(
				'update-block-widget',
				array(
					'widget_id' => $ids[0],
					'content'   => $this->paragraph( 'changed' ),
				)
			);
			$this->assertSame( $area_id, $updated['area_id'] );
			$deleted = $this->run_tool( 'delete-widget', array( 'widget_id' => $ids[0] ) );
			$this->assertSame( $area_id, $deleted['previous_area_id'] );
			$this->assertSame( array( $ids[1] ), array_column( $this->run_tool( 'get-widget-area', array( 'area_id' => $area_id ) )['widgets'], 'id' ) );
			unregister_sidebar( $area_id );
		}
	}

	/**
	 * 保存を取り消した追加で本体が出す、設定が無いことの警告を除いて実行する。
	 *
	 * @param callable $callback 実行する処理.
	 * @return mixed 結果.
	 */
	private function without_core_warning( $callback ) {
		set_error_handler( // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_set_error_handler -- 本体の警告だけを抑える.
			static function ( $severity, $message, $file ) {
				return false !== strpos( $file, 'class-wp-rest-widgets-controller.php' );
			}
		);
		try {
			return $callback();
		} finally {
			restore_error_handler();
		}
	}
}
