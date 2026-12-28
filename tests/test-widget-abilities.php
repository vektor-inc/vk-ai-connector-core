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
	 * 元の登録済みウィジェットエリア。
	 *
	 * @var array
	 */
	private $original_sidebars;

	/**
	 * クラシックテーマとウィジェットエリアを用意する。
	 *
	 * @return void
	 */
	public function set_up() {
		parent::set_up();
		global $wp_theme_directories, $_wp_sidebars_widgets, $wp_rest_server, $wp_registered_sidebars;
		$this->original_sidebars = $wp_registered_sidebars;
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
		global $wp_theme_directories, $_wp_sidebars_widgets, $wp_registered_sidebars;
		$wp_registered_sidebars = $this->original_sidebars;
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
		$added   = $this->run_tool(
			'add-widget-blocks',
			array(
				'area_id' => self::AREA,
				'content' => $this->paragraph( 'after' ),
			)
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
		$error = $this->run_tool(
			'add-widget-blocks',
			array(
				'area_id' => self::AREA,
				'content' => $this->paragraph( 'first' ) . $this->paragraph( 'second' ) . $this->paragraph( 'third' ),
			)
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
	 * ほかのプラグインが保存する値を変える組み合わせごとに、成否と保存内容を確かめる。
	 *
	 * @return void
	 */
	public function test_save_results_with_other_filters() {
		$old     = $this->paragraph( 'old' );
		$new     = $this->paragraph( 'new' );
		$other   = $this->paragraph( 'other' );
		$replace = static function ( $content ) {
			return static function ( $instance ) use ( $content ) {
				$instance['content'] = $content;
				return $instance;
			};
		};
		$filters = array(
			'何もしない'          => null,
			'false を返す'      => '__return_false',
			'旧設定を返す'         => static function ( $instance, $new_instance, $old_instance ) {
				return $old_instance;
			},
			'本文の無い値を返す'      => '__return_empty_array',
			'本文を空にする'        => $replace( '' ),
			'別の内容に変える'       => $replace( $other ),
			'オプションの保存が止められる' => 'option',
		);
		// 期待値は、書き換えと追加それぞれの保存後の本文。null は失敗して何も変わらないこと.
		$expected = array(
			'何もしない'          => array( $new, $new ),
			'false を返す'      => array( null, null ),
			'旧設定を返す'         => array( null, null ),
			'本文の無い値を返す'      => array( null, null ),
			'本文を空にする'        => array( '', '' ),
			'別の内容に変える'       => array( $other, $other ),
			'オプションの保存が止められる' => array( null, null ),
		);
		$keep     = static function ( $value, $old_value ) {
			return $old_value;
		};
		foreach ( $filters as $label => $filter ) {
			foreach ( array( 'update-block-widget', 'add-widget-blocks' ) as $index => $tool ) {
				$id     = $this->add( $old )[0];
				$before = $this->stored();
				$hook   = 'option' === $filter ? 'pre_update_option_widget_block' : 'widget_update_callback';
				$call   = 'option' === $filter ? $keep : $filter;
				if ( $call ) {
					add_filter( $hook, $call, 10, '__return_false' === $call || '__return_empty_array' === $call ? 0 : ( 'option' === $filter ? 2 : 3 ) );
				}
				$input  = 0 === $index ? array( 'widget_id' => $id ) : array( 'area_id' => self::AREA );
				$result = $this->run_tool( $tool, $input + array( 'content' => $new ) );
				if ( $call ) {
					remove_filter( $hook, $call );
				}

				$message = $label . ' / ' . $tool;
				$content = $expected[ $label ][ $index ];
				if ( null === $content ) {
					$code = 0 === $index ? 'vk_ai_connector_core_widget_not_saved' : 'vk_ai_connector_core_widget_add_incomplete';
					$this->assertSame( $code, $this->error_code( $result ), $message );
					$this->assertEquals( $before, $this->stored(), $message );
					continue;
				}
				$this->assertNotWPError( $result, $message );
				$saved = 0 === $index ? $result : $result['added'][0];
				$this->assertSame( $content, $saved['content'], $message );
				$this->assertSame( $content, get_option( 'widget_block' )[ (int) substr( $saved['id'], 6 ) ]['content'], $message );
			}
		}
	}

	/**
	 * 本文が変わらないはずの再送は、旧設定を返すフィルターがあっても成功にする。
	 *
	 * @return void
	 */
	public function test_update_widget_resend_with_old_instance_filter() {
		$content = $this->paragraph( 'same' );
		$id      = $this->add( $content )[0];
		$filter  = static function ( $instance, $new_instance, $old_instance ) {
			return $old_instance;
		};
		add_filter( 'widget_update_callback', $filter, 10, 3 );
		$result = $this->run_tool(
			'update-block-widget',
			array(
				'widget_id' => $id,
				'content'   => $content,
			)
		);
		remove_filter( 'widget_update_callback', $filter );
		$this->assertSame( $content, $result['content'] );
	}

	/**
	 * 取り消した追加は配置を一度も書き込まず、同じ処理の中の次の追加と取得が正しく動く。
	 *
	 * @return void
	 */
	public function test_add_blocks_after_cancelled_save() {
		$existing = $this->add( $this->paragraph( 'existing' ) )[0];
		$writes   = 0;
		$cancel   = false;
		$filter   = static function ( $instance, $new_instance ) use ( &$cancel ) {
			$cancel = false !== strpos( $new_instance['content'], 'second' );
			return $cancel ? false : $instance;
		};
		$count    = static function () use ( &$writes, &$cancel ) {
			$writes += $cancel ? 1 : 0;
		};
		add_filter( 'widget_update_callback', $filter, 10, 2 );
		add_action( 'update_option_sidebars_widgets', $count );
		$error = $this->run_tool(
			'add-widget-blocks',
			array(
				'area_id' => self::AREA,
				'content' => $this->paragraph( 'first' ) . $this->paragraph( 'second' ),
			)
		);
		remove_filter( 'widget_update_callback', $filter );
		remove_action( 'update_option_sidebars_widgets', $count );

		$this->assertSame( 0, $writes );
		$this->assertFalse( has_filter( 'pre_update_option_sidebars_widgets' ) );
		$first = $error->get_error_data()['added_ids'][0];
		$next  = $this->add( $this->paragraph( 'next' ) )[0];
		$got   = $this->run_tool( 'get-widget-area', array( 'area_id' => self::AREA ) );
		$this->assertSame( array( $existing, $first, $next ), array_column( $got['widgets'], 'id' ) );
		$this->assertSame( $this->paragraph( 'next' ), $got['widgets'][2]['content'] );
	}

	/**
	 * 途中で例外が起きても、保存の間だけ付けたフィルターを外す。
	 *
	 * @return void
	 */
	public function test_save_removes_filters_on_exception() {
		$filter = static function () {
			throw new RuntimeException( 'stop' );
		};
		add_filter( 'widget_update_callback', $filter );
		$level = ob_get_level();
		try {
			WidgetAbilities::add_blocks(
				array(
					'area_id' => self::AREA,
					'content' => $this->paragraph( 'a' ),
				)
			);
			$this->fail( '例外が起きること' );
		} catch ( RuntimeException $e ) {
			$this->assertSame( 'stop', $e->getMessage() );
		}
		// 本体が開始した出力の取り込みを閉じる.
		while ( ob_get_level() > $level ) {
			ob_end_clean();
		}
		remove_filter( 'widget_update_callback', $filter );
		$this->assertFalse( has_filter( 'widget_update_callback' ) );
		$this->assertFalse( has_filter( 'pre_update_option_sidebars_widgets' ) );
	}

	/**
	 * 参照先は本体が表示する条件でたどり、旧形式のウィジェットを含めば保存しない。
	 *
	 * @return void
	 */
	public function test_referenced_legacy_widget_block() {
		$legacy = '<!-- wp:legacy-widget {"idBase":"text"} /-->';
		$plain  = $this->paragraph( 'plain' );
		$group  = static function ( $inner ) {
			return '<!-- wp:group --><div class="wp-block-group">' . $inner . '</div><!-- /wp:group -->';
		};
		$post   = static function ( $content, $type = 'wp_block', $args = array() ) {
			$id = self::factory()->post->create(
				$args + array(
					'post_type'   => $type,
					'post_status' => 'publish',
				)
			);
			global $wpdb;
			// 本文を投稿の保存処理に変えられないように直接書く.
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- テストの投稿本文をそのまま置く.
			$wpdb->update( $wpdb->posts, array( 'post_content' => $content ), array( 'ID' => $id ) );
			clean_post_cache( $id );
			return $id;
		};
		$ref    = static function ( $id ) {
			return '<!-- wp:block {"ref":' . $id . '} /-->';
		};
		$part   = static function ( $slug, $content, $status = 'publish' ) use ( $post ) {
			$id = $post(
				$content,
				'wp_template_part',
				array(
					'post_name'   => $slug,
					'post_status' => $status,
				)
			);
			wp_set_object_terms( $id, get_stylesheet(), 'wp_theme' );
			return '<!-- wp:template-part {"slug":"' . $slug . '"} /-->';
		};
		$nav    = static function ( $attrs, $inner = '' ) {
			$head = '<!-- wp:navigation ' . wp_json_encode( (object) $attrs );
			return '' === $inner ? $head . ' /-->' : $head . ' -->' . $inner . '<!-- /wp:navigation -->';
		};

		register_block_pattern(
			'vkac/legacy',
			array(
				'title'   => 'Legacy',
				'content' => $group( $legacy ),
			)
		);
		register_block_pattern(
			'vkac/plain',
			array(
				'title'   => 'Plain',
				'content' => $plain,
			)
		);
		register_block_pattern(
			'vkac/loop',
			array(
				'title'   => 'Loop',
				'content' => '<!-- wp:pattern {"slug":"vkac/loop"} /-->',
			)
		);

		$bad_post  = $post( $group( $legacy ) );
		$good_post = $post( $plain );
		$loop_a    = $post( '' );
		$loop_b    = $post( $ref( $loop_a ) );
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- テストの投稿本文をそのまま置く.
		$wpdb->update( $wpdb->posts, array( 'post_content' => $ref( $loop_b ) ), array( 'ID' => $loop_a ) );
		clean_post_cache( $loop_a );

		$old_menu = $post( $plain, 'wp_navigation', array( 'post_date' => '2001-01-01 00:00:00' ) );
		$bad_menu = $post( $legacy, 'wp_navigation', array( 'post_date' => '2000-01-01 00:00:00' ) );
		$draft    = $post( $legacy, 'wp_navigation', array( 'post_status' => 'draft' ) );

		// 期待値は、true なら保存しない.
		$cases = array(
			'同期パターン'          => array( $ref( $bad_post ), true ),
			'同期パターン（旧形式なし）'   => array( $ref( $good_post ), false ),
			'入れ子の中の同期パターン'    => array( $group( $ref( $bad_post ) ), true ),
			'参照先がさらに参照'       => array( $ref( $post( $group( $ref( $bad_post ) ) ) ), true ),
			'循環（旧形式なし）'       => array( $ref( $loop_a ), false ),
			'存在しない同期パターン'     => array( $ref( 999999 ), false ),
			'下書きの同期パターン'      => array( $ref( $post( $legacy, 'wp_block', array( 'post_status' => 'draft' ) ) ), false ),
			'非公開の同期パターン'      => array( $ref( $post( $legacy, 'wp_block', array( 'post_status' => 'private' ) ) ), false ),
			'パスワード付きの同期パターン'  => array( $ref( $post( $legacy, 'wp_block', array( 'post_password' => 'x' ) ) ), false ),
			'パターン以外の投稿を参照'    => array( $ref( $post( $legacy, 'post' ) ), false ),
			'登録パターン'          => array( '<!-- wp:pattern {"slug":"vkac/legacy"} /-->', true ),
			'登録パターン（旧形式なし）'   => array( '<!-- wp:pattern {"slug":"vkac/plain"} /-->', false ),
			'登録パターンの循環'       => array( '<!-- wp:pattern {"slug":"vkac/loop"} /-->', false ),
			'未登録のパターン'        => array( '<!-- wp:pattern {"slug":"vkac/missing"} /-->', false ),
			'DB のテンプレートパーツ'   => array( $part( 'vkac-db-legacy', $legacy ), true ),
			'DB のパーツ（旧形式なし）'  => array( $part( 'vkac-db-plain', $plain ), false ),
			'DB のパーツがさらに参照'   => array( $part( 'vkac-db-nested', $ref( $bad_post ) ), true ),
			'下書きのパーツ'         => array( $part( 'vkac-db-draft', $legacy, 'draft' ), false ),
			'DB がファイルより優先'    => array( $part( 'vkac-legacy-override', $plain ), false ),
			'ファイルのテンプレートパーツ'  => array( '<!-- wp:template-part {"slug":"vkac-legacy"} /-->', true ),
			'ファイルのパーツ（旧形式なし）' => array( '<!-- wp:template-part {"slug":"vkac-plain"} /-->', false ),
			'別テーマのパーツ'        => array( '<!-- wp:template-part {"slug":"vkac-legacy","theme":"other"} /-->', false ),
			'存在しないパーツ'        => array( '<!-- wp:template-part {"slug":"vkac-missing"} /-->', false ),
			'ナビゲーションの参照'      => array( $nav( array( 'ref' => $bad_menu ) ), true ),
			'ナビゲーションの旧属性名'    => array( $nav( array( 'navigationMenuId' => $bad_menu ) ), true ),
			'ナビゲーション（旧形式なし）'  => array( $nav( array( 'ref' => $old_menu ) ), false ),
			'存在しないメニュー'       => array( $nav( array( 'ref' => 999999 ) ), false ),
			'下書きのメニューは最新で代用'  => array( $nav( array( 'ref' => $draft ) ), false ),
			'指定なしは最新のメニュー'    => array( $nav( array() ), false ),
			'オーバーレイのパーツ'      => array(
				$nav(
					array(
						'ref'     => $old_menu,
						'overlay' => 'vkac-legacy',
					)
				),
				// オーバーレイに対応しない版の本体は、オーバーレイを描画しない.
				isset( WP_Block_Type_Registry::get_instance()->get_registered( 'core/navigation' )->attributes['overlay'] ),
			),
		);

		$id = $this->assert_follows_rendering( $cases );

		// 最新のメニューが旧形式を含む場合は、指定なしと下書きの指定を断る.
		$post( $legacy, 'wp_navigation', array( 'post_date' => '2002-01-01 00:00:00' ) );
		foreach ( array( $nav( array() ), $nav( array( 'ref' => $draft ) ) ) as $content ) {
			$input = array(
				'widget_id' => $id,
				'content'   => $content,
			);
			$this->assertSame( 'vk_ai_connector_core_legacy_widget_block', $this->error_code( $this->run_tool( 'update-block-widget', $input ) ), $content );
		}
		// 中身のあるナビゲーションは最新のメニューを使わない.
		$input = array(
			'widget_id' => $id,
			'content'   => $nav( array(), '<!-- wp:navigation-link {"label":"a","url":"#"} /-->' ),
		);
		$this->assertNotWPError( $this->run_tool( 'update-block-widget', $input ) );

		foreach ( array( 'vkac/legacy', 'vkac/plain', 'vkac/loop' ) as $name ) {
			unregister_block_pattern( $name );
		}
	}

	/**
	 * 本文をそのまま持つ公開済みの投稿を作る。
	 *
	 * @param string $content ブロックマークアップ.
	 * @param string $type    投稿タイプ.
	 * @param array  $args    投稿の項目.
	 * @return int 投稿 ID.
	 */
	private function create_post_with_content( $content, $type = 'wp_block', $args = array() ) {
		global $wpdb;
		$id = self::factory()->post->create(
			$args + array(
				'post_type'   => $type,
				'post_status' => 'publish',
			)
		);
		// 本文を投稿の保存処理に変えられないように直接書く.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- テストの投稿本文をそのまま置く.
		$wpdb->update( $wpdb->posts, array( 'post_content' => $content ), array( 'ID' => $id ) );
		clean_post_cache( $id );
		return $id;
	}

	/**
	 * 有効なテーマのテンプレートパーツを DB に作る。
	 *
	 * @param string $slug    スラッグ.
	 * @param string $content ブロックマークアップ.
	 * @return void
	 */
	private function create_template_part( $slug, $content ) {
		$id = $this->create_post_with_content( $content, 'wp_template_part', array( 'post_name' => $slug ) );
		wp_set_object_terms( $id, get_stylesheet(), 'wp_theme' );
	}

	/**
	 * ブロックのマークアップを返す。
	 *
	 * @param string $name  ブロック名.
	 * @param array  $attrs 属性.
	 * @return string ブロックマークアップ.
	 */
	private function block( $name, $attrs = array() ) {
		return '<!-- wp:' . $name . ' ' . wp_json_encode( (object) $attrs ) . ' /-->';
	}

	/**
	 * 本体の描画で旧形式のウィジェットのブロックが描画される内容だけを、追加と書き換えの両方で断ることを確認する。
	 *
	 * @param array $cases ラベルをキーにした、内容と断るかどうかの組.
	 * @return string 書き換えに使ったウィジェット ID.
	 */
	private function assert_follows_rendering( $cases ) {
		// 基準は本体の描画.
		$rendered = 0;
		$spy      = static function ( $html ) use ( &$rendered ) {
			++$rendered;
			return $html;
		};
		add_filter( 'render_block_core/legacy-widget', $spy );
		foreach ( $cases as $label => list( $content, $rejected ) ) {
			$rendered = 0;
			do_blocks( $content );
			$this->assertSame( $rejected, $rendered > 0, '本体の描画: ' . $label );
		}
		remove_filter( 'render_block_core/legacy-widget', $spy );

		$id = $this->add( $this->paragraph( 'before' ) )[0];
		foreach ( $cases as $label => list( $content, $rejected ) ) {
			foreach ( array( 'add-widget-blocks', 'update-block-widget' ) as $tool ) {
				$input  = 'add-widget-blocks' === $tool ? array( 'area_id' => self::AREA ) : array( 'widget_id' => $id );
				$before = $this->stored();
				$result = $this->run_tool( $tool, $input + array( 'content' => $content ) );
				if ( $rejected ) {
					$this->assertSame( 'vk_ai_connector_core_legacy_widget_block', $this->error_code( $result ), $label );
					$this->assertSame( $before, $this->stored(), $label );
				} else {
					$this->assertNotWPError( $result, $label );
				}
			}
		}
		return $id;
	}

	/**
	 * 参照先を決める属性は、型の検証と既定値を適用した値で調べる。
	 *
	 * @return void
	 */
	public function test_referenced_attributes_follow_rendering() {
		$legacy = '<!-- wp:legacy-widget {"idBase":"text"} /-->';
		register_block_pattern(
			'vkac/legacy',
			array(
				'title'   => 'Legacy',
				'content' => $legacy,
			)
		);
		$synced = $this->create_post_with_content( $legacy );
		$this->create_template_part( '123', $legacy );

		// メニューが無い場合は、検査でメニューを作らない.
		$this->add( $this->block( 'navigation' ) );
		$this->assertCount( 0, get_posts( array( 'post_type' => 'wp_navigation' ) ) );

		$plain  = $this->create_post_with_content( $this->paragraph( 'plain' ), 'wp_navigation', array( 'post_date' => '2001-01-01 00:00:00' ) );
		$latest = $this->create_post_with_content( $legacy, 'wp_navigation', array( 'post_date' => '2002-01-01 00:00:00' ) );

		// 属性の値と、断るかどうか。値が false の組は属性なし.
		$table = array(
			'block ref'                   => array(
				'block',
				'ref',
				array(),
				array(
					'整数'     => array( $synced, true ),
					'数字の文字列' => array( (string) $synced, true ),
					'文字列'    => array( 'abc', false ),
					'配列'     => array( array( $synced ), false ),
					'null'   => array( null, false ),
					'真偽値'    => array( true, false ),
				),
				false,
			),
			'pattern slug'                => array(
				'pattern',
				'slug',
				array(),
				array(
					'文字列'  => array( 'vkac/legacy', true ),
					'数値'   => array( 5, false ),
					'配列'   => array( array( 'vkac/legacy' ), false ),
					'null' => array( null, false ),
					'真偽値'  => array( true, false ),
				),
				false,
			),
			'template-part slug'          => array(
				'template-part',
				'slug',
				array(),
				array(
					'文字列'    => array( 'vkac-legacy', true ),
					'数字の文字列' => array( '123', true ),
					'数値'     => array( 123, false ),
					'配列'     => array( array( 'vkac-legacy' ), false ),
					'null'   => array( null, false ),
					'真偽値'    => array( true, false ),
				),
				false,
			),
			'template-part theme'         => array(
				'template-part',
				'theme',
				array( 'slug' => 'vkac-legacy' ),
				array(
					'有効なテーマ' => array( 'vkac-classic', true ),
					'別のテーマ'  => array( 'other', false ),
					'数値'     => array( 5, true ),
					'配列'     => array( array( 'other' ), true ),
					'null'   => array( null, true ),
					'真偽値'    => array( false, true ),
				),
				true,
			),
			'navigation ref'              => array(
				'navigation',
				'ref',
				array(),
				array(
					'整数'       => array( $plain, false ),
					'旧形式のメニュー' => array( $latest, true ),
					'数字の文字列'   => array( (string) $plain, false ),
					'存在しない整数'  => array( 999999, false ),
					'文字列'      => array( 'abc', true ),
					'配列'       => array( array( $plain ), true ),
					'null'     => array( null, true ),
					'真偽値'      => array( true, true ),
				),
				true,
			),
			// 型の定義が無い属性は、本体も値をそのまま使う.
			'navigation navigationMenuId' => array(
				'navigation',
				'navigationMenuId',
				array(),
				array(
					'整数'       => array( $plain, false ),
					'旧形式のメニュー' => array( $latest, true ),
					'文字列'      => array( 'abc', false ),
					'配列'       => array( array( $plain ), false ),
					'null'     => array( null, false ),
					'真偽値'      => array( true, false ),
				),
				true,
			),
		);

		$cases = array();
		foreach ( $table as $group => list( $name, $key, $base, $values, $absent ) ) {
			foreach ( $values as $label => list( $value, $rejected ) ) {
				$cases[ $group . ': ' . $label ] = array( $this->block( $name, $base + array( $key => $value ) ), $rejected );
			}
			$cases[ $group . ': 属性なし' ] = array( $this->block( $name, $base ), $absent );
		}
		$id = $this->assert_follows_rendering( $cases );

		// 型が未登録のブロックは、本体が参照先を展開しないため保存できる.
		$registry = WP_Block_Type_Registry::get_instance();
		$contents = array(
			'core/block'         => $this->block( 'block', array( 'ref' => $synced ) ),
			'core/pattern'       => $this->block( 'pattern', array( 'slug' => 'vkac/legacy' ) ),
			'core/template-part' => $this->block( 'template-part', array( 'slug' => 'vkac-legacy' ) ),
			'core/navigation'    => $this->block( 'navigation' ),
		);
		foreach ( $contents as $name => $content ) {
			$type = $registry->unregister( $name );
			try {
				$this->assertStringNotContainsString( 'legacy', do_blocks( $content ), $name );
				$input = array(
					'widget_id' => $id,
					'content'   => $content,
				);
				$this->assertNotWPError( $this->run_tool( 'update-block-widget', $input ), $name );
			} finally {
				$registry->register( $type );
			}
		}
		unregister_block_pattern( 'vkac/legacy' );
	}

	/**
	 * オーバーレイは本体が読む場合だけ調べ、中のナビゲーションには本体と同じ上書きを適用する。
	 *
	 * @return void
	 */
	public function test_navigation_overlay_follows_rendering() {
		$legacy = '<!-- wp:legacy-widget {"idBase":"text"} /-->';
		$menu   = $this->create_post_with_content( $this->paragraph( 'plain' ), 'wp_navigation' );
		$nav    = function ( $attrs ) use ( $menu ) {
			return $this->block( 'navigation', $attrs + array( 'ref' => $menu ) );
		};
		$inner  = $nav( array( 'overlay' => 'vkac-ov-legacy' ) );
		$synced = $this->create_post_with_content( $inner );
		$this->create_template_part( 'vkac-ov-legacy', $legacy );
		$this->create_template_part( 'vkac-ov-nested', $inner );
		$this->create_template_part( 'vkac-ov-group', '<!-- wp:group --><div class="wp-block-group">' . $inner . '</div><!-- /wp:group -->' );
		$this->create_template_part(
			'vkac-ov-responsive',
			$nav(
				array(
					'overlay'      => 'vkac-ov-legacy',
					'isResponsive' => true,
				)
			)
		);
		$this->create_template_part( 'vkac-ov-synced', $this->block( 'block', array( 'ref' => $synced ) ) );

		$overlay = array( 'overlay' => 'vkac-ov-legacy' );
		// オーバーレイに対応しない版の本体は、オーバーレイを描画しない.
		$type = WP_Block_Type_Registry::get_instance()->get_registered( 'core/navigation' );
		if ( ! isset( $type->attributes['overlay'] ) ) {
			$this->assert_follows_rendering( array( 'オーバーレイ未対応の版' => array( $nav( $overlay ), false ) ) );
			return;
		}
		$never  = $overlay + array( 'overlayMenu' => 'never' );
		$part   = $this->block( 'template-part', array( 'slug' => 'vkac-ov-nested' ) );
		$nested = $nav( array( 'overlay' => 'vkac-ov-nested' ) );
		$cases  = array(
			'overlayMenu なし'              => array( $nav( $overlay ), true ),
			'overlayMenu mobile'          => array( $nav( $overlay + array( 'overlayMenu' => 'mobile' ) ), true ),
			'overlayMenu always'          => array( $nav( $overlay + array( 'overlayMenu' => 'always' ) ), true ),
			'overlayMenu never'           => array( $nav( $never ), false ),
			'overlayMenu 数値'              => array( $nav( $overlay + array( 'overlayMenu' => 5 ) ), true ),
			'overlayMenu 配列'              => array( $nav( $overlay + array( 'overlayMenu' => array( 'never' ) ) ), true ),
			'overlayMenu null'            => array( $nav( $overlay + array( 'overlayMenu' => null ) ), true ),
			'overlayMenu 真偽値'             => array( $nav( $overlay + array( 'overlayMenu' => false ) ), true ),
			'never で isResponsive が有効'    => array( $nav( $never + array( 'isResponsive' => true ) ), true ),
			'never で isResponsive が無効'    => array( $nav( $never + array( 'isResponsive' => false ) ), false ),
			'テーマ//スラッグ'                   => array( $nav( array( 'overlay' => 'vkac-classic//vkac-ov-legacy' ) ), true ),
			'別テーマのオーバーレイ'                 => array( $nav( array( 'overlay' => 'other//vkac-ov-legacy' ) ), false ),
			'overlay 数値'                  => array( $nav( array( 'overlay' => 5 ) ), false ),
			'overlay 配列'                  => array( $nav( array( 'overlay' => array( 'vkac-ov-legacy' ) ) ), false ),
			'overlay null'                => array( $nav( array( 'overlay' => null ) ), false ),
			'overlay 真偽値'                 => array( $nav( array( 'overlay' => true ) ), false ),
			'overlay なし'                  => array( $nav( array() ), false ),
			'オーバーレイの中のオーバーレイは読まない'        => array( $nested, false ),
			'オーバーレイの中のグループ内も読まない'         => array( $nav( array( 'overlay' => 'vkac-ov-group' ) ), false ),
			'中のナビゲーションの isResponsive は有効' => array( $nav( array( 'overlay' => 'vkac-ov-responsive' ) ), true ),
			'中の同期パターンには上書きが届かない'          => array( $nav( array( 'overlay' => 'vkac-ov-synced' ) ), true ),
			'同じパーツをオーバーレイの後に通常の参照で使う'     => array( $nested . $part, true ),
			'同じパーツを通常の参照の後にオーバーレイで使う'     => array( $part . $nested, true ),
		);
		// 追加は一番外側のブロックごとに分けるため、2 個並ぶ内容はグループで包む.
		foreach ( $cases as $label => list( $content, $rejected ) ) {
			$cases[ $label ] = array( '<!-- wp:group --><div class="wp-block-group">' . $content . '</div><!-- /wp:group -->', $rejected );
		}
		$id = $this->assert_follows_rendering( $cases );

		// オーバーレイに対応しない型では、オーバーレイを調べない.
		$attributes = $type->attributes;
		unset( $type->attributes['overlay'] );
		try {
			$input = array(
				'widget_id' => $id,
				'content'   => $nav( $overlay ),
			);
			$this->assertNotWPError( $this->run_tool( 'update-block-widget', $input ) );
		} finally {
			$type->attributes = $attributes;
		}
	}

	/**
	 * 保存されているブロックウィジェットの本文を ID ごとに返す。
	 *
	 * @return array<string, string> ID と本文.
	 */
	private function stored_blocks() {
		$contents = array();
		foreach ( get_option( 'widget_block' ) as $number => $instance ) {
			if ( isset( $instance['content'] ) ) {
				$contents[ 'block-' . $number ] = $instance['content'];
			}
		}
		return $contents;
	}

	/**
	 * 本文だけが保存された場合は、残った ID と確認先と続きの番号を返し、同じブロックの再送を案内しない。
	 *
	 * @return void
	 */
	public function test_add_blocks_placement_rejected() {
		$content = $this->paragraph( 'first' ) . $this->paragraph( 'second' );
		foreach ( array( 1, 2 ) as $fail_at ) {
			$before = array_keys( $this->stored_blocks() );
			$writes = 0;
			// 指定した番目のウィジェットを配置に加える保存だけを拒否する.
			$reject = static function ( $value, $old_value ) use ( &$writes, $fail_at ) {
				$added = count( $value[ self::AREA ] ) > count( $old_value[ self::AREA ] );
				return $added && ++$writes === $fail_at ? $old_value : $value;
			};
			add_filter( 'pre_update_option_sidebars_widgets', $reject, 10, 2 );
			$error = $this->run_tool(
				'add-widget-blocks',
				array(
					'area_id' => self::AREA,
					'content' => $content,
				)
			);
			remove_filter( 'pre_update_option_sidebars_widgets', $reject );

			$saved  = array_values( array_diff( array_keys( $this->stored_blocks() ), $before ) );
			$orphan = $saved[ $fail_at - 1 ];
			$data   = $error->get_error_data();
			$this->assertSame( 'vk_ai_connector_core_widget_add_incomplete', $this->error_code( $error ) );
			$this->assertCount( $fail_at, $saved );
			$this->assertSame( array_slice( $saved, 0, $fail_at - 1 ), $data['added_ids'] );
			$this->assertSame( array( $orphan => '' ), $data['unplaced'] );
			$this->assertSame( $fail_at, $data['failed_position'] );
			$this->assertSame( $fail_at + 1, $data['next_position'] );
			$message = $error->get_error_message();
			$this->assertStringContainsString( 'not placed in the widget area: ' . $orphan, $message );
			$this->assertStringContainsString( 'Appearance > Widgets', $message );
			$this->assertStringContainsString( 1 === $fail_at ? 'send only the blocks from number 2.' : 'There are no other blocks left to send.', $message );
			$this->assertStringNotContainsString( 'if you retry', $message );
			$this->assertStringNotContainsString( 'Reason:', $message );
		}
	}

	/**
	 * 本文と配置が保存されていれば、保存後の応答がエラーでも成功にする。
	 *
	 * @return void
	 */
	public function test_add_blocks_saved_with_error_response() {
		$fail = static function ( $response, $handler, $request ) {
			return 'POST' === $request->get_method() ? new WP_Error( 'vkac_fail', 'Response failed.' ) : $response;
		};
		add_filter( 'rest_request_after_callbacks', $fail, 10, 3 );
		$ids = $this->add( $this->paragraph( 'a' ) );
		remove_filter( 'rest_request_after_callbacks', $fail );
		$this->assertSame( $ids, wp_get_sidebars_widgets()[ self::AREA ] );
	}

	/**
	 * 指定した ID を表示用の配置からだけ除くフィルターを返す。
	 *
	 * @param callable $is_hidden ID を受け取り、隠すなら true を返す処理.
	 * @return callable フィルター.
	 */
	private function hide_widgets( $is_hidden ) {
		return static function ( $sidebars ) use ( $is_hidden ) {
			foreach ( $sidebars as $area_id => $ids ) {
				if ( is_array( $ids ) ) {
					$sidebars[ $area_id ] = array_values(
						array_filter(
							$ids,
							static function ( $id ) use ( $is_hidden ) {
								return ! $is_hidden( $id );
							}
						)
					);
				}
			}
			return $sidebars;
		};
	}

	/**
	 * 追加・書き換え・削除の結果は保存値で判定し、指定していないウィジェットの配置は変えない。
	 *
	 * @return void
	 */
	public function test_save_results_and_placement() {
		// 絞り込みの入り方（表示用・保存値の読み取り・処理の途中の後からの登録）ごとに、隠す対象を変える.
		$filters = array( array( 'none', 'none' ) );
		foreach ( array( 'sidebars_widgets', 'option_sidebars_widgets', 'late' ) as $filter ) {
			foreach ( array( 'target', 'same_area', 'other_area' ) as $hidden ) {
				$filters[] = array( $filter, $hidden );
			}
		}
		foreach ( array( 'add', 'update', 'delete' ) as $operation ) {
			foreach ( array( 'saved', 'rejected', 'error_response', 'rejected_error' ) as $outcome ) {
				foreach ( $filters as list( $filter, $hidden ) ) {
					$this->assert_save_case( $operation, $outcome, $filter, $hidden );
				}
			}
		}
	}

	/**
	 * 配置の保存値を、エリアごとの並び順にそろえる。
	 *
	 * @param array $sidebars 配置の保存値.
	 * @return array 添字を詰めた配置.
	 */
	private function ordered( $sidebars ) {
		return array_map( 'array_values', array_filter( $sidebars, 'is_array' ) );
	}

	/**
	 * 組み合わせ 1 件を確かめる。
	 *
	 * @param string $operation add / update / delete.
	 * @param string $outcome   saved / rejected / error_response / rejected_error.
	 * @param string $filter    none / sidebars_widgets / option_sidebars_widgets / late.
	 * @param string $hidden    隠す対象。none / target / same_area / other_area.
	 * @return void
	 */
	private function assert_save_case( $operation, $outcome, $filter, $hidden ) {
		$label = "$operation / $outcome / $filter / $hidden";
		wp_set_sidebars_widgets(
			array(
				'wp_inactive_widgets' => array(),
				self::AREA            => array(),
				self::OTHER           => array(),
			)
		);
		list( $first, $target, $last ) = $this->add( $this->paragraph( 'a' ) . $this->paragraph( 'target' ) . $this->paragraph( 'b' ) );
		$other                         = $this->run_tool(
			'add-widget-blocks',
			array(
				'area_id' => self::OTHER,
				'content' => $this->paragraph( 'other' ),
			)
		)['added'][0]['id'];
		$before                        = get_option( 'sidebars_widgets' );
		$contents                      = $this->stored_blocks();

		// 表示を絞るフィルター。追加の対象は、本文で見分ける.
		$hide = $this->hide_widgets(
			function ( $id ) use ( $operation, $hidden, $target, $first, $other ) {
				if ( 'target' === $hidden && 'add' === $operation ) {
					return false !== strpos( $this->stored_blocks()[ $id ] ?? '', 'new' );
				}
				$ids = array(
					'target'     => $target,
					'same_area'  => $first,
					'other_area' => $other,
				);
				return ( $ids[ $hidden ] ?? '' ) === $id;
			}
		);

		// 保存を拒否するか、保存した後の応答をエラーにする.
		$option   = 'update' === $operation ? 'pre_update_option_widget_block' : 'pre_update_option_sidebars_widgets';
		$reject   = static function ( $value, $old_value ) {
			return $old_value;
		};
		$fail     = static function ( $response, $handler, $request ) {
			return 'GET' === $request->get_method() ? $response : new WP_Error( 'vkac_fail', 'Response failed.' );
		};
		$rejected = 0 === strpos( $outcome, 'rejected' );
		$error    = 'error_response' === $outcome || 'rejected_error' === $outcome;
		// 後からの登録は、書き込みの呼び出しが始まってから同じ優先度に足す.
		$late = static function ( $response, $handler, $request ) use ( $hide ) {
			if ( 'GET' !== $request->get_method() ) {
				add_filter( 'sidebars_widgets', $hide, PHP_INT_MAX );
			}
			return $response;
		};
		if ( 'late' === $filter ) {
			add_filter( 'rest_request_before_callbacks', $late, 10, 3 );
		} elseif ( 'none' !== $filter ) {
			add_filter( $filter, $hide );
		}
		if ( $rejected ) {
			add_filter( $option, $reject, 10, 2 );
		}
		if ( $error ) {
			add_filter( 'rest_request_after_callbacks', $fail, 10, 3 );
		}

		$inputs = array(
			'add'    => array(
				'add-widget-blocks',
				array(
					'area_id' => self::AREA,
					'content' => $this->paragraph( 'new' ),
				),
			),
			'update' => array(
				'update-block-widget',
				array(
					'widget_id' => $target,
					'content'   => $this->paragraph( 'new' ),
				),
			),
			'delete' => array( 'delete-widget', array( 'widget_id' => $target ) ),
		);
		$result = $this->run_tool( ...$inputs[ $operation ] );

		remove_filter( 'sidebars_widgets', $hide );
		remove_filter( 'sidebars_widgets', $hide, PHP_INT_MAX );
		remove_filter( 'option_sidebars_widgets', $hide );
		remove_filter( 'rest_request_before_callbacks', $late );
		remove_filter( $option, $reject );
		remove_filter( 'rest_request_after_callbacks', $fail );

		$after = get_option( 'sidebars_widgets' );
		// 書き換えと削除の対象が表示から隠れている場合は、何も変えずに断る.
		if ( 'add' !== $operation && 'target' === $hidden ) {
			$this->assertWPError( $result, $label );
			$this->assertSame( $before, $after, $label );
			$this->assertSame( $contents, $this->stored_blocks(), $label );
			return;
		}

		$added    = array_values( array_diff( array_keys( $this->stored_blocks() ), array_keys( $contents ) ) );
		$expected = $before;
		$saved    = ! $rejected;
		if ( $saved && 'add' === $operation ) {
			$expected[ self::AREA ][] = $added[0];
		} elseif ( $saved && 'delete' === $operation ) {
			$expected[ self::AREA ]            = array( $first, $last );
			$expected['wp_inactive_widgets'][] = $target;
		}
		// 本体は配置から外すときに添字を詰めないため、並び順だけを比べる.
		$this->assertSame( $this->ordered( $expected ), $this->ordered( $after ), $label );

		if ( $saved ) {
			$this->assertNotWPError( $result, $label );
		} else {
			$codes = array(
				'add'    => 'vk_ai_connector_core_widget_add_incomplete',
				'update' => 'vk_ai_connector_core_widget_not_saved',
				'delete' => 'vk_ai_connector_core_widget_not_moved',
			);
			// 保存できず応答もエラーの書き換えと削除は、本体のエラーを返す.
			$code = $error && 'add' !== $operation ? 'vkac_fail' : $codes[ $operation ];
			$this->assertSame( $code, $this->error_code( $result ), $label );
		}
		if ( 'update' === $operation ) {
			$this->assertSame( $this->paragraph( $saved ? 'new' : 'target' ), $this->stored_blocks()[ $target ], $label );
		}
	}

	/**
	 * 表示から隠れる追加が先にあっても、続くブロックの保存で配置から外れない。
	 *
	 * @return void
	 */
	public function test_add_blocks_after_hidden_block() {
		$hide = $this->hide_widgets(
			function ( $id ) {
				return false !== strpos( $this->stored_blocks()[ $id ] ?? '', 'hidden' );
			}
		);
		add_filter( 'sidebars_widgets', $hide );
		$ids = $this->add( $this->paragraph( 'hidden' ) . $this->paragraph( 'b' ) );
		remove_filter( 'sidebars_widgets', $hide );
		$this->assertSame( $ids, get_option( 'sidebars_widgets' )[ self::AREA ] );
		$this->assertFalse( has_filter( 'sidebars_widgets' ) );
	}

	/**
	 * 登録されていないエリアのウィジェットは、配置を保存する操作で一度だけ使用停止中へ移る。
	 *
	 * @return void
	 */
	public function test_save_keeps_core_placement_cleanup() {
		$cases = array();
		foreach ( array( 'sidebars_widgets', 'option_sidebars_widgets' ) as $filter ) {
			foreach ( array( 'add', 'update', 'delete' ) as $operation ) {
				$cases[] = array( $filter, $operation );
			}
		}
		foreach ( $cases as list( $filter, $operation ) ) {
			$label = "$filter / $operation";
			wp_set_sidebars_widgets(
				array(
					'wp_inactive_widgets' => array(),
					self::AREA            => array(),
					self::OTHER           => array(),
				)
			);
			list( $target, $gone, $hidden ) = $this->add( $this->paragraph( 'target' ) . $this->paragraph( 'gone' ) . $this->paragraph( 'hidden' ) );
			wp_set_sidebars_widgets(
				array(
					'wp_inactive_widgets' => array(),
					self::AREA            => array( $target, $hidden ),
					self::OTHER           => array(),
					'vkac-gone'           => array( $gone ),
				)
			);
			// 本体はサーバーごとに 1 回だけ配置を整理するため、作り直す.
			$GLOBALS['wp_rest_server'] = null;

			$hide = $this->hide_widgets(
				static function ( $id ) use ( $hidden ) {
					return $id === $hidden;
				}
			);
			add_filter( $filter, $hide );
			$inputs = array(
				'add'    => array(
					'add-widget-blocks',
					array(
						'area_id' => self::AREA,
						'content' => $this->paragraph( 'new' ),
					),
				),
				'update' => array(
					'update-block-widget',
					array(
						'widget_id' => $target,
						'content'   => $this->paragraph( 'new' ),
					),
				),
				'delete' => array( 'delete-widget', array( 'widget_id' => $target ) ),
			);
			$result = $this->run_tool( ...$inputs[ $operation ] );
			remove_filter( $filter, $hide );
			$this->assertNotWPError( $result, $label );

			$after = get_option( 'sidebars_widgets' );
			// 書き換えは配置を保存しない.
			if ( 'update' === $operation ) {
				$this->assertSame( array( $gone ), $after['vkac-gone'], $label );
				$this->assertSame( array( $target, $hidden ), $after[ self::AREA ], $label );
				continue;
			}
			$this->assertArrayNotHasKey( 'vkac-gone', $after, $label );
			$this->assertSame( 1, count( array_keys( array_merge( ...array_values( array_filter( $after, 'is_array' ) ) ), $gone, true ) ), $label );
			$this->assertContains( $gone, $after['wp_inactive_widgets'], $label );
			$this->assertContains( $hidden, $after[ self::AREA ], $label );
		}
	}

	/**
	 * 移した先が表示用の配置から隠れていても、保存済みなら削除を成功にする。
	 *
	 * @return void
	 */
	public function test_delete_widget_hidden_from_display() {
		$id   = $this->add( $this->paragraph( 'a' ) )[0];
		$hide = static function ( $sidebars ) {
			$sidebars['wp_inactive_widgets'] = array();
			return $sidebars;
		};
		add_filter( 'sidebars_widgets', $hide );
		$this->assertNotWPError( $this->run_tool( 'delete-widget', array( 'widget_id' => $id ) ) );
		remove_filter( 'sidebars_widgets', $hide );
		$this->assertContains( $id, get_option( 'sidebars_widgets' )['wp_inactive_widgets'] );
	}

	/**
	 * 複数追加の途中で絞り込みが登録されても、全部の ID が保存される。
	 *
	 * @return void
	 */
	public function test_add_blocks_filtered_midway() {
		$other = $this->add( $this->paragraph( 'existing' ) )[0];
		foreach ( array( 'sidebars_widgets', 'option_sidebars_widgets' ) as $filter ) {
			$before = get_option( 'sidebars_widgets' )[ self::AREA ];
			$hide   = $this->hide_widgets(
				static function ( $id ) use ( $other ) {
					return 0 === strpos( $id, 'block-' ) && $id !== $other;
				}
			);
			$saves  = 0;
			$late   = static function ( $instance ) use ( &$saves, $filter, $hide ) {
				if ( 2 === ++$saves ) {
					add_filter( $filter, $hide, PHP_INT_MAX );
				}
				return $instance;
			};
			add_filter( 'widget_update_callback', $late );
			$ids = $this->add( $this->paragraph( 'a' ) . $this->paragraph( 'b' ) . $this->paragraph( 'c' ) );
			remove_filter( 'widget_update_callback', $late );
			remove_filter( $filter, $hide, PHP_INT_MAX );
			$this->assertSame( array_merge( $before, $ids ), get_option( 'sidebars_widgets' )[ self::AREA ], $filter );
		}
	}

	/**
	 * 追加の後で配置から外れた ID は、成功の結果に含めず案内する。次の配置の保存で、使用停止中へ移る。
	 *
	 * @return void
	 */
	public function test_add_blocks_reports_displaced_widget() {
		$saves  = 0;
		$first  = '';
		$remove = static function ( $id ) use ( &$saves, &$first ) {
			if ( 1 === ++$saves ) {
				$first = $id;
				return;
			}
			$sidebars               = get_option( 'sidebars_widgets' );
			$sidebars[ self::AREA ] = array_values( array_diff( $sidebars[ self::AREA ], array( $first ) ) );
			update_option( 'sidebars_widgets', $sidebars );
		};
		add_action( 'rest_after_save_widget', $remove );
		$error = $this->run_tool(
			'add-widget-blocks',
			array(
				'area_id' => self::AREA,
				'content' => $this->paragraph( 'a' ) . $this->paragraph( 'b' ),
			)
		);
		remove_action( 'rest_after_save_widget', $remove );

		$data = $error->get_error_data();
		$this->assertSame( 'vk_ai_connector_core_widget_add_incomplete', $this->error_code( $error ) );
		$this->assertSame( get_option( 'sidebars_widgets' )[ self::AREA ], $data['added_ids'] );
		$this->assertSame( array( $first => 'wp_inactive_widgets' ), $data['unplaced'] );
		$this->assertStringNotContainsString( 'Adding stopped', $error->get_error_message() );
		$this->assertStringContainsString( 'There are no other blocks left to send.', $error->get_error_message() );
	}

	/**
	 * 本文は保存値で判定し、取得の値が整形されても成功や本文を取り違えない。
	 *
	 * @return void
	 */
	public function test_update_widget_judged_by_stored_content() {
		list( $id, $other ) = $this->add( $this->paragraph( 'old' ) . $this->paragraph( 'other' ) );
		$shape_text         = static function ( $content ) {
			return str_replace( '</p>', ' shaped</p>', $content );
		};
		$shapers            = array(
			'rest_prepare_widget' => static function ( $response ) use ( $shape_text ) {
				$data = $response->get_data();
				if ( isset( $data['instance']['raw'] ) ) {
					$raw                     = (array) $data['instance']['raw'];
					$raw['content']          = $shape_text( $raw['content'] );
					$data['instance']['raw'] = (object) $raw;
					$response->set_data( $data );
				}
				return $response;
			},
			'option_widget_block' => static function ( $instances ) use ( $shape_text ) {
				foreach ( $instances as $number => $instance ) {
					if ( isset( $instance['content'] ) ) {
						$instances[ $number ]['content'] = $shape_text( $instance['content'] );
					}
				}
				return $instances;
			},
		);
		$reject             = static function ( $value, $old_value ) {
			return $old_value;
		};
		$fail               = static function ( $response, $handler, $request ) {
			return 'GET' === $request->get_method() ? $response : new WP_Error( 'vkac_fail', 'Response failed.' );
		};
		$others             = $this->stored_blocks()[ $other ];
		$count              = 0;
		foreach ( $shapers as $hook => $shape ) {
			foreach ( array( 'saved', 'rejected', 'error_response', 'rejected_error', 'resend', 'resend_error' ) as $outcome ) {
				$label    = "$hook / $outcome";
				$before   = $this->stored_blocks()[ $id ];
				$resend   = 0 === strpos( $outcome, 'resend' );
				$rejected = 0 === strpos( $outcome, 'rejected' );
				$content  = $resend ? $before : $this->paragraph( 'new' . ( ++$count ) );
				add_filter( $hook, $shape );
				if ( $rejected ) {
					add_filter( 'pre_update_option_widget_block', $reject, 10, 2 );
				}
				if ( false !== strpos( $outcome, 'error' ) ) {
					add_filter( 'rest_request_after_callbacks', $fail, 10, 3 );
				}
				$result = $this->run_tool(
					'update-block-widget',
					array(
						'widget_id' => $id,
						'content'   => $content,
					)
				);
				remove_filter( $hook, $shape );
				remove_filter( 'pre_update_option_widget_block', $reject );
				remove_filter( 'rest_request_after_callbacks', $fail );

				$this->assertSame( $rejected ? $before : $content, $this->stored_blocks()[ $id ], $label );
				$this->assertSame( $others, $this->stored_blocks()[ $other ], $label );
				if ( $rejected ) {
					$this->assertWPError( $result, $label );
				} else {
					$this->assertNotWPError( $result, $label );
					$this->assertSame( $content, $result['content'], $label );
				}
			}
		}
	}

	/**
	 * 設定値の読み取りが絞られても、指定していないウィジェットの本文は残り、ID は重ならない。
	 *
	 * @return void
	 */
	public function test_save_keeps_other_block_settings() {
		$target = $this->add( $this->paragraph( 'target' ) )[0];
		$hidden = $this->run_tool(
			'add-widget-blocks',
			array(
				'area_id' => self::OTHER,
				'content' => $this->paragraph( 'hidden' ),
			)
		)['added'][0]['id'];
		$number = wp_parse_widget_id( $hidden )['number'];
		$hide   = static function ( $instances ) use ( $number ) {
			unset( $instances[ $number ] );
			return $instances;
		};
		add_filter( 'option_widget_block', $hide );
		$added   = $this->add( $this->paragraph( 'new' ) )[0];
		$updated = $this->run_tool(
			'update-block-widget',
			array(
				'widget_id' => $target,
				'content'   => $this->paragraph( 'changed' ),
			)
		);
		remove_filter( 'option_widget_block', $hide );

		$this->assertNotWPError( $updated );
		$this->assertNotSame( $hidden, $added );
		$stored = $this->stored_blocks();
		$this->assertSame( $this->paragraph( 'hidden' ), $stored[ $hidden ] );
		$this->assertSame( $this->paragraph( 'changed' ), $stored[ $target ] );
		$this->assertSame( $this->paragraph( 'new' ), $stored[ $added ] );
	}

	/**
	 * 書き込みの途中でほかの処理から読む配置は、表示用に絞った値のままにする。
	 *
	 * @return void
	 */
	public function test_placement_reads_stay_filtered_during_save() {
		list( $target, $hidden ) = $this->add( $this->paragraph( 'target' ) . $this->paragraph( 'hidden' ) );
		$hide                    = $this->hide_widgets(
			static function ( $id ) use ( $hidden ) {
				return $id === $hidden;
			}
		);
		foreach ( array( 'sidebars_widgets', 'option_sidebars_widgets' ) as $filter ) {
			foreach ( array( 'add', 'update', 'delete' ) as $operation ) {
				$label = "$filter / $operation";
				$id    = 'delete' === $operation ? $this->add( $this->paragraph( 'gone' ) )[0] : $target;
				$seen  = array();
				$spy   = static function ( $value = null ) use ( &$seen ) {
					$seen[] = array_merge( array(), ...array_values( array_filter( wp_get_sidebars_widgets(), 'is_array' ) ) );
					return $value;
				};
				$hooks = array( 'rest_request_before_callbacks', 'widget_update_callback', 'rest_after_save_widget', 'update_option_sidebars_widgets', 'rest_request_after_callbacks' );
				add_filter( $filter, $hide );
				foreach ( $hooks as $hook ) {
					add_filter( $hook, $spy );
				}
				$inputs = array(
					'add'    => array(
						'add-widget-blocks',
						array(
							'area_id' => self::AREA,
							'content' => $this->paragraph( 'new' ),
						),
					),
					'update' => array(
						'update-block-widget',
						array(
							'widget_id' => $id,
							'content'   => $this->paragraph( $filter ),
						),
					),
					'delete' => array( 'delete-widget', array( 'widget_id' => $id ) ),
				);
				$result = $this->run_tool( ...$inputs[ $operation ] );
				foreach ( $hooks as $hook ) {
					remove_filter( $hook, $spy );
				}
				remove_filter( $filter, $hide );

				$this->assertNotWPError( $result, $label );
				$this->assertNotEmpty( $seen, $label );
				foreach ( $seen as $ids ) {
					$this->assertNotContains( $hidden, $ids, $label );
				}
				$this->assertContains( $hidden, get_option( 'sidebars_widgets' )[ self::AREA ], $label );
			}
		}
	}

	/**
	 * ウィジェットの排他の名前を返す。
	 *
	 * @return string 名前.
	 */
	private function lock_name() {
		global $wpdb;
		return 'vkac_' . md5( $wpdb->dbname . ':' . $wpdb->options . ':widgets' );
	}

	/**
	 * 追加・書き換え・削除の入力を返す。
	 *
	 * @param string $widget_id 書き換えと削除の対象.
	 * @return array 操作ごとの道具名と入力.
	 */
	private function write_inputs( $widget_id ) {
		return array(
			'add'    => array(
				'add-widget-blocks',
				array(
					'area_id' => self::OTHER,
					'content' => $this->paragraph( 'second' ),
				),
			),
			'update' => array(
				'update-block-widget',
				array(
					'widget_id' => $widget_id,
					'content'   => $this->paragraph( 'second' ),
				),
			),
			'delete' => array( 'delete-widget', array( 'widget_id' => $widget_id ) ),
		);
	}

	/**
	 * 別の接続が排他を持つ間は、何も書かずに 409 を返す。
	 *
	 * @return void
	 */
	public function test_writes_refuse_while_locked() {
		$id    = $this->add( $this->paragraph( 'a' ) )[0];
		$other = new wpdb( DB_USER, DB_PASSWORD, DB_NAME, DB_HOST );
		$this->assertSame( '1', $other->get_var( $other->prepare( 'SELECT GET_LOCK( %s, 0 )', $this->lock_name() ) ) );
		$before = $this->stored();
		try {
			foreach ( $this->write_inputs( $id ) as $operation => $input ) {
				$result = $this->run_tool( ...$input );
				$this->assertSame( 'vk_ai_connector_core_widgets_locked', $this->error_code( $result ), $operation );
				$this->assertSame( 409, $result->get_error_data()['status'], $operation );
				$this->assertStringContainsString( 'Nothing was saved.', $result->get_error_message(), $operation );
				$this->assertSame( $before, $this->stored(), $operation );
			}
			$this->assertNotWPError( $this->run_tool( 'get-widget-area', array( 'area_id' => self::AREA ) ) );
		} finally {
			$other->get_var( $other->prepare( 'SELECT RELEASE_LOCK( %s )', $this->lock_name() ) );
			$other->close();
		}
		$this->assertNotWPError( $this->run_tool( ...$this->write_inputs( $id )['add'] ) );
	}

	/**
	 * 追加の途中に重なった追加・書き換え・削除は断り、先の追加は残る。終了後は排他を解放する。
	 *
	 * @return void
	 */
	public function test_writes_refuse_while_adding() {
		$id    = $this->add( $this->paragraph( 'a' ) )[0];
		$codes = array();
		$busy  = false;
		$probe = function ( $instance ) use ( &$codes, &$busy, $id ) {
			if ( ! $busy ) {
				$busy = true;
				foreach ( $this->write_inputs( $id ) as $operation => $input ) {
					$codes[ $operation ] = $this->error_code( $this->run_tool( ...$input ) );
				}
				$busy = false;
			}
			return $instance;
		};
		add_filter( 'widget_update_callback', $probe );
		$added = $this->add( $this->paragraph( 'first' ) )[0];
		remove_filter( 'widget_update_callback', $probe );

		$this->assertSame( array_fill_keys( array( 'add', 'update', 'delete' ), 'vk_ai_connector_core_widgets_locked' ), $codes );
		$this->assertSame( array( $id, $added ), get_option( 'sidebars_widgets' )[ self::AREA ] );
		$this->assertSame( $this->paragraph( 'a' ), $this->stored_blocks()[ $id ] );

		global $wpdb;
		$this->assertSame( '1', $wpdb->get_var( $wpdb->prepare( 'SELECT IS_FREE_LOCK( %s )', $this->lock_name() ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- テストで排他と別の処理の保存を確かめる.
		$throw = static function () {
			throw new RuntimeException( 'stop' );
		};
		add_filter( 'widget_update_callback', $throw );
		$level = ob_get_level();
		try {
			$this->run_tool( ...$this->write_inputs( $id )['add'] );
		} catch ( RuntimeException $exception ) {
			$this->assertSame( 'stop', $exception->getMessage() );
		}
		// 本体が開いた出力バッファは、例外では閉じられない.
		while ( ob_get_level() > $level ) {
			ob_end_clean();
		}
		remove_filter( 'widget_update_callback', $throw );
		$this->assertSame( '1', $wpdb->get_var( $wpdb->prepare( 'SELECT IS_FREE_LOCK( %s )', $this->lock_name() ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- テストで排他と別の処理の保存を確かめる.
	}

	/**
	 * 読み込み済みの値が古くても、別の処理が追加したウィジェットを保ち、同じ ID を使わない。
	 *
	 * @return void
	 */
	public function test_writes_start_from_latest_state() {
		global $wpdb;
		$this->add( $this->paragraph( 'a' ) );
		foreach ( array( 'add', 'delete' ) as $operation ) {
			// キャッシュに読み込んだ後で、別の処理の保存を DB に直接書く.
			$instances = get_option( 'widget_block' );
			$sidebars  = get_option( 'sidebars_widgets' );
			// このリクエストが次に使うはずの番号を、別の処理が先に使う.
			require_once ABSPATH . 'wp-admin/includes/widgets.php';
			$number   = next_widget_id_number( 'block' );
			$external = 'block-' . $number;

			$instances[ $number ]      = array( 'content' => $this->paragraph( 'external' ) );
			$sidebars[ self::OTHER ][] = $external;
			foreach ( array(
				'widget_block'     => $instances,
				'sidebars_widgets' => $sidebars,
			) as $name => $value ) {
				$wpdb->update( $wpdb->options, array( 'option_value' => maybe_serialize( $value ) ), array( 'option_name' => $name ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- テストで排他と別の処理の保存を確かめる.
			}

			if ( 'add' === $operation ) {
				$added = $this->add( $this->paragraph( 'new' ) )[0];
				$this->assertNotSame( $external, $added );
				$this->assertContains( $external, get_option( 'sidebars_widgets' )[ self::OTHER ] );
				$this->assertSame( $this->paragraph( 'external' ), $this->stored_blocks()[ $external ] );
			} else {
				$this->assertNotWPError( $this->run_tool( 'delete-widget', array( 'widget_id' => $external ) ) );
				$this->assertContains( $external, get_option( 'sidebars_widgets' )['wp_inactive_widgets'] );
			}
		}
	}

	/**
	 * 保存値を読めない場合とロックがエラーの場合は何も書かず、ロックを提供しない DB では排他なしで進む。
	 *
	 * @return void
	 */
	public function test_writes_with_database_failures() {
		$id     = $this->add( $this->paragraph( 'a' ) )[0];
		$before = $this->stored();
		foreach ( array( array( 'sidebars_widgets', false ), array( 'widget_block', false ), array( 'sidebars_widgets', true ), array( 'widget_block', true ) ) as list( $name, $silent ) ) {
			$break = static function ( $query ) use ( $name, $silent ) {
				return false === strpos( $query, "option_name = '$name' LIMIT 1" ) ? $query : self::broken_query( $query, $silent );
			};
			foreach ( $this->write_inputs( $id ) as $operation => $input ) {
				add_filter( 'query', $break );
				$result = $this->run_tool( ...$input );
				remove_filter( 'query', $break );
				$this->assertSame( 'vk_ai_connector_core_widgets_unreadable', $this->error_code( $result ), "$name / $operation" );
				$this->assertSame( $before, $this->stored(), "$name / $operation" );
			}
		}

		// ロックの実行がエラーなら何も書かず、ロックを提供しない DB（SQLite の代用の関数）では進む.
		$before = $this->stored();
		$broken = static function ( $query ) {
			return str_replace( 'GET_LOCK', 'VKAC_MISSING_LOCK', $query );
		};
		foreach ( $this->write_inputs( $id ) as $operation => $input ) {
			add_filter( 'query', $broken );
			$result = $this->run_tool( ...$input );
			remove_filter( 'query', $broken );
			$this->assertSame( 'vk_ai_connector_core_widgets_lock_failed', $this->error_code( $result ), $operation );
			$this->assertStringContainsString( 'Nothing was saved.', $result->get_error_message(), $operation );
			$this->assertSame( $before, $this->stored(), $operation );
		}

		$dummy = static function ( $query ) {
			return 0 === strpos( $query, 'SELECT GET_LOCK' ) ? "SELECT '1=1'" : $query;
		};
		add_filter( 'query', $dummy );
		$result = $this->run_tool( ...$this->write_inputs( $id )['add'] );
		remove_filter( 'query', $dummy );
		$this->assertNotWPError( $result );
	}

	/**
	 * 保存のフックの中でほかの処理が行う書き込みは、置き換えない。
	 *
	 * @return void
	 */
	public function test_nested_writes_are_not_replaced() {
		$written = false;
		$nested  = static function () use ( &$written ) {
			if ( ! $written ) {
				$written                 = true;
				$sidebars                = get_option( 'sidebars_widgets' );
				$sidebars[ self::OTHER ] = array( 'vkac-nested-1' );
				update_option( 'sidebars_widgets', $sidebars );
			}
		};
		add_action( 'update_option_sidebars_widgets', $nested );
		$ids = $this->add( $this->paragraph( 'a' ) );
		remove_action( 'update_option_sidebars_widgets', $nested );

		$sidebars = get_option( 'sidebars_widgets' );
		$this->assertSame( array( 'vkac-nested-1' ), $sidebars[ self::OTHER ] );
		$this->assertSame( $ids, $sidebars[ self::AREA ] );
	}

	/**
	 * DB にある配置を返す。
	 *
	 * @return array 配置の保存値.
	 */
	private function database_placement() {
		global $wpdb;
		return maybe_unserialize( $wpdb->get_var( "SELECT option_value FROM {$wpdb->options} WHERE option_name = 'sidebars_widgets'" ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- 保存されていないことを確かめる.
	}

	/**
	 * 本体の整理が必要な配置を作り、次の呼び出しで整理が走るようにする。
	 *
	 * @param string $state orphan（登録から外れたエリアがある） / record（以前の配置の記録がある）.
	 * @param array  $ids   AREA に置く ID、外れたエリアか記録に置く ID.
	 * @return void
	 */
	private function prepare_placement_state( $state, $ids ) {
		list( $kept, $moved ) = $ids;
		$sidebars             = array(
			'wp_inactive_widgets' => array(),
			self::AREA            => array( $kept ),
			self::OTHER           => array(),
		);
		if ( 'orphan' === $state ) {
			$sidebars['vkac-gone'] = array( $moved );
		} else {
			$sidebars['wp_inactive_widgets'] = array( $moved );
			set_theme_mod(
				'sidebars_widgets',
				array(
					'time' => time(),
					'data' => array( self::OTHER => array( $moved ) ),
				)
			);
		}
		wp_set_sidebars_widgets( $sidebars );
		// 本体はサーバーごとに 1 回だけ配置を整理するため、作り直す.
		$GLOBALS['wp_rest_server'] = null;
	}

	/**
	 * 一覧と取得は、整理後の内容を返し、配置は保存しない。取得だけを任せた接続でも同じ。
	 *
	 * @return void
	 */
	public function test_reads_do_not_save_placement() {
		register_sidebar(
			array(
				'id'   => 456,
				'name' => 'Numeric area',
			)
		);
		$admin = $this->login_as( 'administrator' );
		foreach ( array( 'orphan', 'record' ) as $state ) {
			remove_theme_mod( 'sidebars_widgets' );
			$ids = $this->add( $this->paragraph( 'kept' ) . $this->paragraph( 'moved' ) );
			$this->prepare_placement_state( $state, $ids );
			$before = $this->database_placement();

			AiPermissions::save( $admin, 'select', array( 'list_widget_areas', 'get_widget_area' ) );
			$areas   = array_column( $this->run_tool( 'list-widget-areas' )['items'], 'widget_count', 'id' );
			$got     = $this->run_tool( 'get-widget-area', array( 'area_id' => self::OTHER ) );
			$numeric = $this->run_tool( 'get-widget-area', array( 'area_id' => '456' ) );
			$this->assertSame( $before, $this->database_placement(), $state );
			AiPermissions::save( $admin, 'select', array_keys( AiPermissions::items() ) );

			// 本体の整理を保存した場合と同じ内容を返す.
			$GLOBALS['sidebars_widgets'] = array_diff_key( $before, array( 'array_version' => 0 ) );
			$expected                    = retrieve_widgets( 'customize' );
			$this->assertNotWPError( $numeric, $state );
			$this->assertSame( array_values( $expected[ self::OTHER ] ), array_column( $got['widgets'], 'id' ), $state );
			$this->assertSame( count( $expected[ self::OTHER ] ), $areas[ self::OTHER ], $state );
			$this->assertSame( count( $expected[ self::AREA ] ), $areas[ self::AREA ], $state );
		}
		remove_theme_mod( 'sidebars_widgets' );
		unregister_sidebar( '456' );
	}

	/**
	 * 整理の手順は、本体の retrieve_widgets() が保存する値と同じになる。
	 *
	 * @return void
	 */
	public function test_cleaned_placement_matches_core() {
		$method = new ReflectionMethod( VektorInc\AiConnectorCore\Content\WidgetAbilities::class, 'cleaned_placement' );
		$method->setAccessible( true );
		$ids                    = $this->add( $this->paragraph( 'a' ) . $this->paragraph( 'b' ) . $this->paragraph( 'lost' ) );
		list( $first, $second ) = $ids;
		$cases                  = array(
			'そのまま'          => array( array( self::AREA => $ids ), null ),
			'外れたエリア'        => array(
				array(
					self::AREA  => array( $first ),
					'vkac-gone' => array( $second ),
				),
				null,
			),
			'存在しない ID と非配列' => array(
				array(
					self::AREA  => array( $first, 'block-9999' ),
					'vkac-gone' => 'x',
				),
				null,
			),
			'記録から戻る'        => array(
				array(
					self::AREA  => array( $first ),
					self::OTHER => array(),
				),
				array( self::OTHER => array( $second ) ),
			),
			'記録が使用中と重なる'    => array(
				array(
					self::AREA  => array( $first ),
					self::OTHER => array(),
				),
				array(
					self::OTHER => array( $first, $second ),
					'vkac-old'  => array( 'block-9999' ),
				),
			),
		);
		foreach ( $cases as $label => list( $areas, $record ) ) {
			remove_theme_mod( 'sidebars_widgets' );
			if ( $record ) {
				set_theme_mod(
					'sidebars_widgets',
					array(
						'time' => time(),
						'data' => $record,
					)
				);
			}
			$input                       = array_merge( array( 'wp_inactive_widgets' => array() ), $areas );
			$GLOBALS['sidebars_widgets'] = $input;
			$expected                    = retrieve_widgets( 'customize' );
			$GLOBALS['sidebars_widgets'] = array( 'untouched' => array() );

			$this->assertSame( $expected, $method->invoke( null, $input ), $label );
			$this->assertSame( array( 'untouched' => array() ), $GLOBALS['sidebars_widgets'], $label );
		}
		remove_theme_mod( 'sidebars_widgets' );
	}

	/**
	 * 外したウィジェットは、以前の配置の記録があっても元のエリアに戻らない。
	 *
	 * @return void
	 */
	public function test_deleted_widget_is_not_restored() {
		list( $gone, $kept ) = $this->add( $this->paragraph( 'gone' ) . $this->paragraph( 'kept' ) );
		$other               = $this->run_tool(
			'add-widget-blocks',
			array(
				'area_id' => self::OTHER,
				'content' => $this->paragraph( 'other' ),
			)
		)['added'][0]['id'];
		wp_set_sidebars_widgets(
			array(
				'wp_inactive_widgets' => array( $kept ),
				self::AREA            => array( $gone ),
				self::OTHER           => array( $other ),
			)
		);
		set_theme_mod(
			'sidebars_widgets',
			array(
				'time' => time(),
				'data' => array(
					self::AREA  => array( $gone ),
					'vkac-old'  => array( $gone ),
					self::OTHER => array( $other ),
				),
			)
		);
		$GLOBALS['wp_rest_server'] = null;

		$this->assertNotWPError( $this->run_tool( 'delete-widget', array( 'widget_id' => $gone ) ) );
		$record = get_theme_mod( 'sidebars_widgets' )['data'];
		$this->assertSame( array(), $record[ self::AREA ] );
		$this->assertSame( array(), $record['vkac-old'] );
		$this->assertSame( array( $other ), $record[ self::OTHER ] );

		$check = function ( $label ) use ( $gone ) {
			$sidebars = get_option( 'sidebars_widgets' );
			$this->assertNotContains( $gone, $sidebars[ self::AREA ] ?? array(), $label );
			$this->assertContains( $gone, $sidebars['wp_inactive_widgets'], $label );
		};

		$GLOBALS['wp_rest_server'] = null;
		$this->assertSame( array(), $this->run_tool( 'get-widget-area', array( 'area_id' => self::AREA ) )['widgets'] );
		$check( '一覧と取得' );

		$this->assertNotWPError(
			$this->run_tool(
				'update-block-widget',
				array(
					'widget_id' => $other,
					'content'   => $this->paragraph( 'changed' ),
				)
			)
		);
		$check( '別のウィジェットの変更' );

		// 管理画面のウィジェット画面と同じく、本体だけで整理して保存する.
		$GLOBALS['_wp_sidebars_widgets'] = null;
		$GLOBALS['sidebars_widgets']     = wp_get_sidebars_widgets();
		retrieve_widgets();
		$check( '本体の整理' );
		remove_theme_mod( 'sidebars_widgets' );
	}

	/**
	 * 記録の更新か照合だけが失敗した場合は、移したことと、元のエリアに戻る可能性を返す。
	 *
	 * @return void
	 */
	public function test_delete_widget_record_failure() {
		$option = 'theme_mods_' . get_stylesheet();
		$reject = static function ( $value, $old_value ) {
			return $old_value;
		};
		foreach ( array( '記録の更新の拒否', '記録の照合の読み取り失敗', '記録の読み取り失敗' ) as $case ) {
			$id   = $this->add( $this->paragraph( $case ) )[0];
			$mods = $this->set_record( array( self::AREA => array( $id ) ) );
			$stop = null;
			if ( '記録の更新の拒否' === $case ) {
				add_filter( 'pre_update_option_' . $option, $reject, 10, 2 );
			} else {
				// 照合の失敗は、記録を書いた直後の読み取りで起こす.
				$stop = '記録の照合の読み取り失敗' === $case
					? $this->fail_read_after( $option, 'update_option_' . $option )
					: $this->fail_read_after( $option, 'rest_request_after_callbacks', 'DELETE' );
			}
			$result = $this->run_tool( 'delete-widget', array( 'widget_id' => $id ) );
			remove_filter( 'pre_update_option_' . $option, $reject );
			if ( $stop ) {
				$stop();
			}

			$this->assertSame( 'vk_ai_connector_core_widget_record_not_updated', $this->error_code( $result ), $case );
			$message = $result->get_error_message();
			$this->assertStringContainsString( 'The widget was moved to Inactive Widgets.', $message, $case );
			$this->assertStringContainsString( 'may return to its previous widget area', $message, $case );
			$this->assertStringContainsString( 'Appearance > Widgets', $message, $case );
			$this->assertStringNotContainsString( 'Nothing was saved.', $message, $case );
			$this->assertContains( $id, $this->database_placement()['wp_inactive_widgets'], $case );
			if ( '記録の照合の読み取り失敗' !== $case ) {
				$this->assertSame( $mods, get_option( $option ), $case );
			}
		}
		remove_theme_mod( 'sidebars_widgets' );
	}

	/**
	 * 移動が拒否されるか、移動の結果を読めない場合は、以前の配置の記録を変えない。
	 *
	 * @return void
	 */
	public function test_delete_widget_keeps_record_when_not_moved() {
		$reject_option = static function ( $value, $old_value ) {
			return $old_value;
		};
		$reject_rest   = static function ( $result, $server, $request ) {
			return 'DELETE' === $request->get_method() ? new WP_Error( 'vkac_fail', 'Delete refused.' ) : $result;
		};
		$cases         = array(
			'REST のエラー'        => 'vkac_fail',
			'配置の保存のフィルター'      => 'vk_ai_connector_core_widget_not_moved',
			'移動を保存するときの読み取り失敗' => 'vk_ai_connector_core_widget_not_moved',
			'移動の照合の読み取り失敗'     => 'vk_ai_connector_core_widget_result_unknown',
		);
		foreach ( $cases as $case => $code ) {
			$id     = $this->add( $this->paragraph( $case ) )[0];
			$mods   = $this->set_record( array( self::AREA => array( $id ) ) );
			$before = $this->database_placement();
			$stop   = null;
			if ( 'REST のエラー' === $case ) {
				add_filter( 'rest_pre_dispatch', $reject_rest, 10, 3 );
			} elseif ( '配置の保存のフィルター' === $case ) {
				add_filter( 'pre_update_option_sidebars_widgets', $reject_option, 10, 2 );
			} else {
				$hook = '移動の照合の読み取り失敗' === $case ? 'rest_request_after_callbacks' : 'rest_request_before_callbacks';
				$stop = $this->fail_read_after( 'sidebars_widgets', $hook, 'DELETE' );
			}
			$result = $this->run_tool( 'delete-widget', array( 'widget_id' => $id ) );
			remove_filter( 'rest_pre_dispatch', $reject_rest );
			remove_filter( 'pre_update_option_sidebars_widgets', $reject_option );
			if ( $stop ) {
				$stop();
			}

			$this->assertSame( $code, $this->error_code( $result ), $case );
			$this->assertSame( $mods, get_option( 'theme_mods_' . get_stylesheet() ), $case );
			if ( '移動の照合の読み取り失敗' !== $case ) {
				$this->assertSame( $before, $this->database_placement(), $case );
			}
		}
		remove_theme_mod( 'sidebars_widgets' );
	}

	/**
	 * 表示中の配置を先に保存するのは、以前の配置の記録から表示しているウィジェットだけ（issue #78）。
	 *
	 * @return void
	 */
	public function test_delete_widget_saves_first_only_for_recorded_widget() {
		global $wpdb, $wp_registered_sidebars;
		$reject_option = static function ( $value, $old_value ) {
			return $old_value;
		};
		$reject_rest   = static function ( $result, $server, $request ) {
			return 'DELETE' === $request->get_method() ? new WP_Error( 'vkac_fail', 'Delete refused.' ) : $result;
		};
		$break         = static function ( $query ) {
			$is_write = 0 === strpos( $query, 'UPDATE' ) && false !== strpos( $query, "'sidebars_widgets'" );
			return $is_write ? self::broken_query( $query, false ) : $query;
		};
		// 登録エリアの構成と、置かれているエリア ID.
		$layouts = array(
			'single' => array( self::AREA, 'vkac-gone' ),
			'mapped' => array( 'vkac-footer', 'old-bottom' ),
		);
		$cases   = array(
			'rest'   => 'vkac_fail',
			'filter' => 'vk_ai_connector_core_widget_not_moved',
			'write'  => 'vk_ai_connector_core_widget_not_moved',
			'read'   => 'vk_ai_connector_core_widget_not_moved',
			'none'   => '',
		);
		foreach ( $layouts as $layout => list( $area_id, $old_area ) ) {
			foreach ( array( 'no_record', 'other_record', 'target_record' ) as $record ) {
				foreach ( $cases as $case => $code ) {
					$label = "$layout / $record / $case";
					remove_theme_mod( 'sidebars_widgets' );
					// このテストのエリアだけを登録する.
					$wp_registered_sidebars = array();
					register_sidebar( array( 'id' => self::AREA ) );
					$id = $this->add( $this->paragraph( 'target' ) )[0];
					if ( 'single' === $layout ) {
						$sidebars = array( 'wp_inactive_widgets' => array() );
					} else {
						register_sidebar( array( 'id' => self::OTHER ) );
						register_sidebar( array( 'id' => $area_id ) );
						$sidebars = array(
							'wp_inactive_widgets' => array(),
							self::AREA            => array(),
							self::OTHER           => array(),
							$area_id              => array(),
						);
					}
					$sidebars[ $old_area ] = array( $id );
					wp_set_sidebars_widgets( $sidebars );
					if ( 'no_record' !== $record ) {
						$this->set_record( array( $area_id => 'target_record' === $record ? array( $id ) : array() ) );
					}
					$GLOBALS['wp_rest_server'] = null;
					$before                    = $this->database_state();

					$stop     = null;
					$suppress = $wpdb->suppress_errors();
					if ( 'rest' === $case ) {
						add_filter( 'rest_pre_dispatch', $reject_rest, 10, 3 );
					} elseif ( 'filter' === $case ) {
						add_filter( 'pre_update_option_sidebars_widgets', $reject_option, 10, 2 );
					} elseif ( 'write' === $case ) {
						add_filter( 'query', $break );
					} elseif ( 'read' === $case ) {
						$stop = $this->fail_read_after( 'sidebars_widgets', 'rest_request_before_callbacks', 'DELETE' );
					}
					$result = $this->run_tool( 'delete-widget', array( 'widget_id' => $id ) );
					remove_filter( 'rest_pre_dispatch', $reject_rest );
					remove_filter( 'pre_update_option_sidebars_widgets', $reject_option );
					remove_filter( 'query', $break );
					$wpdb->suppress_errors( $suppress );
					if ( $stop ) {
						$stop();
					}

					if ( '' !== $code ) {
						$this->assertSame( $code, $this->error_code( $result ), $label );
						$this->assertSame( $before, $this->database_state(), $label );
						continue;
					}
					$this->assertNotWPError( $result, $label );
					$this->assertSame( $area_id, $result['previous_area_id'], $label );
					// 使用停止中だけにあり、整理をやり直しても戻らない.
					wp_get_sidebars_widgets();
					retrieve_widgets();
					$placed = array_filter(
						$this->database_placement(),
						static function ( $ids ) use ( $id ) {
							return is_array( $ids ) && in_array( $id, $ids, true );
						}
					);
					$this->assertSame( array( 'wp_inactive_widgets' ), array_keys( $placed ), $label );
				}
			}
		}
		remove_theme_mod( 'sidebars_widgets' );
	}

	/**
	 * 以前の配置の記録を作り、テーマ設定の全体を返す。
	 *
	 * @param array $data エリアごとの ID.
	 * @return array テーマ設定.
	 */
	private function set_record( $data ) {
		set_theme_mod(
			'sidebars_widgets',
			array(
				'time' => time(),
				'data' => $data,
			)
		);
		return get_option( 'theme_mods_' . get_stylesheet() );
	}

	/**
	 * 配置・本文・記録の保存値を返す。
	 *
	 * @return array 保存値.
	 */
	private function database_state() {
		return array( $this->database_placement(), get_option( 'widget_block' ), get_option( 'widget_text' ), get_theme_mod( 'sidebars_widgets' ) );
	}

	/**
	 * 整理が必要な配置でも、検証の失敗・対象なし・旧形式の書き換えでは何も保存しない。
	 *
	 * @return void
	 */
	public function test_failed_writes_do_not_save_placement() {
		foreach ( array( 'orphan', 'record' ) as $state ) {
			remove_theme_mod( 'sidebars_widgets' );
			$legacy = $this->add_legacy_widget();
			$ids    = $this->add( $this->paragraph( 'kept' ) . $this->paragraph( 'moved' ) );
			$cases  = array(
				'追加の本文が不正'   => array(
					'add-widget-blocks',
					array(
						'area_id' => self::AREA,
						'content' => 'plain',
					),
					'not_block_markup',
				),
				'追加先が無い'     => array(
					'add-widget-blocks',
					array(
						'area_id' => 'vkac-none',
						'content' => $this->paragraph( 'x' ),
					),
					'widget_area_not_found',
				),
				'旧形式の書き換え'   => array(
					'update-block-widget',
					array(
						'widget_id' => $legacy,
						'content'   => $this->paragraph( 'x' ),
					),
					'legacy_widget_update',
				),
				'書き換えの本文が不正' => array(
					'update-block-widget',
					array(
						'widget_id' => $ids[0],
						'content'   => 'plain',
					),
					'not_block_markup',
				),
				'書き換えの対象が無い' => array(
					'update-block-widget',
					array(
						'widget_id' => 'block-9999',
						'content'   => $this->paragraph( 'x' ),
					),
					'widget_not_found',
				),
				'削除の対象が無い'   => array( 'delete-widget', array( 'widget_id' => 'block-9999' ), 'widget_not_found' ),
				// どのエリアにも無い旧形式は、整理で使用停止中になる.
				'使用停止中の削除'   => array( 'delete-widget', array( 'widget_id' => $legacy ), 'inactive_widget_delete' ),
			);
			foreach ( $cases as $label => list( $tool, $input, $code ) ) {
				$this->prepare_placement_state( $state, $ids );
				$before = $this->database_state();
				$result = $this->run_tool( $tool, $input );
				$this->assertSame( 'vk_ai_connector_core_' . $code, $this->error_code( $result ), "$state / $label" );
				$this->assertSame( $before, $this->database_state(), "$state / $label" );
			}
		}
		remove_theme_mod( 'sidebars_widgets' );
	}

	/**
	 * どのエリアにも保存されていず、記録から戻って見えるウィジェットも、書き換えと削除ができる。
	 *
	 * @return void
	 */
	public function test_writes_reach_widget_restored_from_record() {
		foreach ( array( 'update-block-widget', 'delete-widget' ) as $tool ) {
			$id = $this->add( $this->paragraph( $tool ) )[0];
			wp_set_sidebars_widgets(
				array(
					'wp_inactive_widgets' => array(),
					self::AREA            => array(),
					self::OTHER           => array(),
				)
			);
			$this->set_record( array( self::OTHER => array( $id ) ) );
			$GLOBALS['wp_rest_server'] = null;

			$input  = 'delete-widget' === $tool ? array( 'widget_id' => $id ) : array(
				'widget_id' => $id,
				'content'   => $this->paragraph( 'changed' ),
			);
			$result = $this->run_tool( $tool, $input );
			$this->assertNotWPError( $result, $tool );
			$this->assertSame( self::OTHER, $result[ 'delete-widget' === $tool ? 'previous_area_id' : 'area_id' ], $tool );
			$this->assertFalse( has_filter( 'sidebars_widgets' ), $tool );
		}
		remove_theme_mod( 'sidebars_widgets' );
	}

	/**
	 * 取得・書き換え・削除は同じ配置で対象を扱い、本体のフックにも同じエリアが渡る。
	 *
	 * @return void
	 */
	public function test_tools_share_the_same_placement() {
		foreach ( array( 'area', 'inactive', 'nowhere' ) as $stored ) {
			foreach ( array( false, true ) as $record ) {
				foreach ( array( 'none', 'hide_inactive', 'hide_target', 'option_hide_target' ) as $filter ) {
					foreach ( array( 'update', 'delete', 'delete_refused', 'delete_not_saved' ) as $operation ) {
						$this->assert_shared_placement_case( $stored, $record, $filter, $operation );
					}
				}
			}
		}
		remove_theme_mod( 'sidebars_widgets' );
	}

	/**
	 * 道具に見えるエリアを返す。
	 *
	 * @param string $stored 保存値での場所。area / inactive / nowhere.
	 * @param bool   $record OTHER に置いていた記録があるか.
	 * @param string $filter 表示の絞り込み.
	 * @return string エリア ID。どこにも見えなければ空.
	 */
	private function shown_area( $stored, $record, $filter ) {
		if ( 'hide_target' === $filter ) {
			return '';
		}
		// 保存値の読み取りで隠れた分.
		if ( 'option_hide_target' === $filter && 'nowhere' !== $stored ) {
			return '';
		}
		if ( 'area' === $stored ) {
			return self::AREA;
		}
		if ( $record ) {
			return self::OTHER;
		}
		// どのエリアにも無い分は、整理で使用停止中になる.
		return 'hide_inactive' === $filter ? '' : 'wp_inactive_widgets';
	}

	/**
	 * 組み合わせ 1 件で、取得してから書き換えか削除を行う。
	 *
	 * @param string $stored    保存値での場所.
	 * @param bool   $record    記録があるか.
	 * @param string $filter    表示の絞り込み.
	 * @param string $operation 操作.
	 * @return void
	 */
	private function assert_shared_placement_case( $stored, $record, $filter, $operation ) {
		$label = "$stored / " . (int) $record . " / $filter / $operation";
		remove_theme_mod( 'sidebars_widgets' );
		$id       = $this->add( $this->paragraph( 'target' ) )[0];
		$sidebars = array(
			'wp_inactive_widgets' => 'inactive' === $stored ? array( $id ) : array(),
			self::AREA            => 'area' === $stored ? array( $id ) : array(),
			self::OTHER           => array(),
		);
		wp_set_sidebars_widgets( $sidebars );
		if ( $record ) {
			$this->set_record( array( self::OTHER => array( $id ) ) );
		}
		$GLOBALS['wp_rest_server'] = null;

		$is_target = static function ( $widget_id ) use ( $id ) {
			return $widget_id === $id;
		};
		$hooks     = array(
			'hide_inactive'      => array(
				'sidebars_widgets',
				static function ( $value ) {
					$value['wp_inactive_widgets'] = array();
					return $value;
				},
			),
			'hide_target'        => array( 'sidebars_widgets', $this->hide_widgets( $is_target ) ),
			'option_hide_target' => array( 'option_sidebars_widgets', $this->hide_widgets( $is_target ) ),
		);
		if ( isset( $hooks[ $filter ] ) ) {
			add_filter( ...$hooks[ $filter ] );
		}

		$shown = $this->shown_area( $stored, $record, $filter );
		foreach ( array( self::AREA, self::OTHER ) as $area_id ) {
			$widgets = $this->run_tool( 'get-widget-area', array( 'area_id' => $area_id ) )['widgets'];
			$this->assertSame( $area_id === $shown, in_array( $id, array_column( $widgets, 'id' ), true ), "$label / get $area_id" );
		}

		$passed = null;
		$spy    = static function ( $widget_id, $sidebar_id ) use ( &$passed, $id ) {
			if ( $widget_id === $id ) {
				$passed = $sidebar_id;
			}
		};
		$refuse = static function ( $result, $server, $request ) {
			return 'DELETE' === $request->get_method() ? new WP_Error( 'vkac_fail', 'Refused.' ) : $result;
		};
		$reject = static function ( $value, $old_value ) {
			return $old_value;
		};
		add_action( 'rest_after_save_widget', $spy, 10, 2 );
		add_action( 'rest_delete_widget', $spy, 10, 2 );
		if ( 'delete_refused' === $operation ) {
			add_filter( 'rest_pre_dispatch', $refuse, 10, 3 );
		} elseif ( 'delete_not_saved' === $operation ) {
			add_filter( 'pre_update_option_sidebars_widgets', $reject, 10, 2 );
		}
		$before = $this->database_state();
		$result = 'update' === $operation
			? $this->run_tool(
				'update-block-widget',
				array(
					'widget_id' => $id,
					'content'   => $this->paragraph( 'changed' ),
				)
			)
			: $this->run_tool( 'delete-widget', array( 'widget_id' => $id ) );
		remove_action( 'rest_after_save_widget', $spy );
		remove_action( 'rest_delete_widget', $spy );
		remove_filter( 'rest_pre_dispatch', $refuse );
		remove_filter( 'pre_update_option_sidebars_widgets', $reject );
		if ( isset( $hooks[ $filter ] ) ) {
			remove_filter( ...$hooks[ $filter ] );
		}

		if ( '' === $shown ) {
			$code = 'vk_ai_connector_core_widget_not_found';
		} elseif ( 'update' === $operation ) {
			$code = '';
		} elseif ( 'wp_inactive_widgets' === $shown ) {
			$code = 'vk_ai_connector_core_inactive_widget_delete';
		} elseif ( 'delete_refused' === $operation ) {
			$code = 'vkac_fail';
		} else {
			// 配置の保存が拒否されたら失敗にする.
			$code = 'delete_not_saved' === $operation ? 'vk_ai_connector_core_widget_not_moved' : '';
		}

		if ( '' !== $code ) {
			$this->assertSame( $code, $this->error_code( $result ), $label );
			if ( 'vkac_fail' === $code && 'area' !== $stored ) {
				$this->assertContains( $id, $this->database_placement()[ self::OTHER ], $label );
				$this->assertSame( array_slice( $before, 1 ), array_slice( $this->database_state(), 1 ), $label );
				return;
			}
			$this->assertSame( $before, $this->database_state(), $label );
			return;
		}
		$this->assertNotWPError( $result, $label );
		$this->assertSame( $shown, $passed, $label );
		if ( 'update' === $operation ) {
			$this->assertSame( $shown, $result['area_id'], $label );
			$this->assertSame( $before[0], $this->database_placement(), $label );
			$this->assertSame( $this->paragraph( 'changed' ), $this->stored_blocks()[ $id ], $label );
			return;
		}
		$this->assertSame( $shown, $result['previous_area_id'], $label );
		$this->assertContains( $id, $this->database_placement()['wp_inactive_widgets'], $label );
		if ( $record ) {
			$this->assertNotContains( $id, get_theme_mod( 'sidebars_widgets' )['data'][ self::OTHER ], $label );
		}
	}

	/**
	 * 整理は、追加と削除の配置の保存に含める。書き換えは配置を保存せず、拒否された場合は整理も残らない。
	 *
	 * @return void
	 */
	public function test_placement_cleanup_is_saved_with_the_move() {
		$reject = static function ( $value, $old_value ) {
			return $old_value;
		};
		foreach ( array( 'add', 'update', 'delete' ) as $operation ) {
			foreach ( array( false, true ) as $rejected ) {
				$label = "$operation / " . (int) $rejected;
				remove_theme_mod( 'sidebars_widgets' );
				list( $kept, $moved ) = $this->add( $this->paragraph( 'kept' ) . $this->paragraph( 'moved' ) );
				// moved は保存値では使用停止中で、記録から OTHER に戻って見える.
				$this->prepare_placement_state( 'record', array( $kept, $moved ) );
				$before = $this->database_placement();
				if ( $rejected ) {
					add_filter( 'pre_update_option_sidebars_widgets', $reject, 10, 2 );
				}
				$inputs = array(
					'add'    => array(
						'add-widget-blocks',
						array(
							'area_id' => self::OTHER,
							'content' => $this->paragraph( 'new' ),
						),
					),
					'update' => array(
						'update-block-widget',
						array(
							'widget_id' => $moved,
							'content'   => $this->paragraph( 'new' ),
						),
					),
					'delete' => array( 'delete-widget', array( 'widget_id' => $moved ) ),
				);
				$result = $this->run_tool( ...$inputs[ $operation ] );
				remove_filter( 'pre_update_option_sidebars_widgets', $reject );
				$after = $this->database_placement();

				if ( 'update' === $operation ) {
					$this->assertNotWPError( $result, $label );
					$this->assertSame( self::OTHER, $result['area_id'], $label );
					$this->assertSame( $before, $after, $label );
				} elseif ( 'add' === $operation && $rejected ) {
					$this->assertSame( 'vk_ai_connector_core_widget_add_incomplete', $this->error_code( $result ), $label );
					$this->assertSame( $before, $after, $label );
				} elseif ( 'add' === $operation ) {
					$this->assertNotWPError( $result, $label );
					$this->assertSame( array( $moved, $result['added'][0]['id'] ), array_values( $after[ self::OTHER ] ), $label );
				} elseif ( $rejected ) {
					$this->assertSame( 'vk_ai_connector_core_widget_not_moved', $this->error_code( $result ), $label );
					$this->assertSame( $before, $after, $label );
					$this->assertSame( array( $moved ), get_theme_mod( 'sidebars_widgets' )['data'][ self::OTHER ], $label );
				} else {
					$this->assertNotWPError( $result, $label );
					$this->assertSame( self::OTHER, $result['previous_area_id'], $label );
					$this->assertContains( $moved, $after['wp_inactive_widgets'], $label );
					$this->assertSame( array(), get_theme_mod( 'sidebars_widgets' )['data'][ self::OTHER ], $label );
				}
			}
		}
		remove_theme_mod( 'sidebars_widgets' );
	}

	/**
	 * 削除は、配置の保存ごとの拒否や失敗があれば成功にせず、記録を変えない。
	 *
	 * 保存値で公開エリアにある対象は移動の 1 回、記録から表示している対象は表示中の配置と移動の 2 回を保存する。
	 *
	 * @return void
	 */
	public function test_delete_widget_placement_save_rejected() {
		$refusals = array(
			'first'  => array( 'old_value', 'common_filter', 'reread', 'db_error', 'unrelated' ),
			'second' => array( 'allow', 'old_value', 'target_only', 'common_filter', 'reread', 'deep_reread', 'pre_option', 'both_areas', 'late_target', 'db_error', 'unrelated' ),
		);
		foreach ( array( 'area', 'inactive', 'nowhere' ) as $stored ) {
			foreach ( $refusals as $stage => $cases ) {
				if ( 'area' === $stored && 'first' === $stage ) {
					continue;
				}
				foreach ( $cases as $refusal ) {
					$this->assert_delete_refusal( $stored, $stage, $refusal );
				}
			}
		}
		remove_theme_mod( 'sidebars_widgets' );
	}

	/**
	 * 指定の段階の保存を拒否か失敗にして削除し、返す内容と保存値を確かめる。
	 *
	 * @param string $stored  保存値での場所。area / inactive / nowhere.
	 * @param string $stage   first（表示中の配置の保存） / second（移動の保存）.
	 * @param string $refusal 拒否か失敗の仕方.
	 * @return void
	 */
	private function assert_delete_refusal( $stored, $stage, $refusal ) {
		global $wpdb;

		$label = "$stored / $stage / $refusal";
		remove_theme_mod( 'sidebars_widgets' );
		$id = $this->add( $this->paragraph( $label ) )[0];
		wp_set_sidebars_widgets(
			array(
				'wp_inactive_widgets' => 'inactive' === $stored ? array( $id ) : array(),
				self::AREA            => array(),
				self::OTHER           => 'area' === $stored ? array( $id ) : array(),
			)
		);
		$this->set_record( array( self::OTHER => array( $id ) ) );
		$GLOBALS['wp_rest_server'] = null;
		$before                    = $this->database_state();

		// 移動の段階は、削除の REST の処理が始まってから.
		$moving    = false;
		$at_delete = null;
		$in_stage  = static function () use ( &$moving, $stage ) {
			return ( 'second' === $stage ) === $moving;
		};
		$begin     = function ( $response, $handler, $request ) use ( &$moving, &$at_delete, $refusal, $stage, &$late ) {
			if ( 'DELETE' === $request->get_method() ) {
				$moving    = true;
				$at_delete = $this->database_placement();
				// 移動の保存の値を後から変える.
				if ( 'late_target' === $refusal && 'second' === $stage ) {
					add_filter( 'pre_update_option', $late, PHP_INT_MAX, 2 );
				}
			}
			return $response;
		};
		$to_other  = static function ( $value, $keep_inactive ) use ( $id ) {
			foreach ( array( 'wp_inactive_widgets', self::AREA, self::OTHER ) as $area_id ) {
				if ( ! $keep_inactive || 'wp_inactive_widgets' !== $area_id ) {
					$value[ $area_id ] = array_values( array_diff( $value[ $area_id ], array( $id ) ) );
				}
			}
			$value[ self::OTHER ][] = $id;
			return $value;
		};
		$late      = static function ( $value, $option ) use ( $to_other ) {
			return 'sidebars_widgets' === $option ? $to_other( $value, false ) : $value;
		};
		$reread    = static function ( $depth ) use ( &$reread ) {
			return $depth ? $reread( $depth - 1 ) : get_option( 'sidebars_widgets' );
		};
		$specific  = function ( $value, $old_value ) use ( $in_stage, $refusal, $to_other, $reread ) {
			if ( ! $in_stage() ) {
				return $value;
			}
			switch ( $refusal ) {
				case 'old_value':
				case 'pre_option':
					return $old_value;
				case 'target_only':
					return $to_other( $value, false );
				case 'both_areas':
					return $to_other( $value, true );
				case 'reread':
					return $reread( 0 );
				case 'deep_reread':
					return $reread( 20 );
				case 'unrelated':
					$value[ self::AREA ][] = 'vkac-unrelated-1';
					return $value;
			}
			return $value;
		};
		$common    = static function ( $value, $option, $old_value ) use ( $in_stage, $refusal ) {
			return 'common_filter' === $refusal && 'sidebars_widgets' === $option && $in_stage() ? $old_value : $value;
		};
		$short     = function ( $value ) use ( $in_stage, $refusal ) {
			return 'pre_option' === $refusal && $in_stage() ? $this->database_placement() : $value;
		};
		$break     = static function ( $query ) use ( $in_stage, $refusal ) {
			if ( 'db_error' !== $refusal || ! $in_stage() || 0 !== strpos( $query, 'UPDATE' ) || false === strpos( $query, "`option_name` = 'sidebars_widgets'" ) ) {
				return $query;
			}
			return str_replace( '`option_value`', '`vkac_missing`', $query );
		};

		add_filter( 'rest_request_before_callbacks', $begin, 10, 3 );
		add_filter( 'pre_update_option_sidebars_widgets', $specific, 10, 2 );
		add_filter( 'pre_update_option', $common, 10, 3 );
		add_filter( 'pre_option_sidebars_widgets', $short );
		add_filter( 'query', $break );
		$suppress = $wpdb->suppress_errors();
		$result   = $this->run_tool( 'delete-widget', array( 'widget_id' => $id ) );
		$wpdb->suppress_errors( $suppress );
		remove_filter( 'rest_request_before_callbacks', $begin );
		remove_filter( 'pre_update_option_sidebars_widgets', $specific );
		remove_filter( 'pre_update_option', $common );
		remove_filter( 'pre_update_option', $late, PHP_INT_MAX );
		remove_filter( 'pre_option_sidebars_widgets', $short );
		remove_filter( 'query', $break );

		// 削除の間だけのフィルターは残さない.
		$this->assertFalse( has_filter( 'pre_update_option' ), $label );
		$after = $this->database_placement();
		if ( 'allow' === $refusal ) {
			$this->assertNotWPError( $result, $label );
			$this->assertSame( self::OTHER, $result['previous_area_id'], $label );
			$this->assertContains( $id, $after['wp_inactive_widgets'], $label );
			$this->assertNotContains( $id, $after[ self::OTHER ], $label );
			$this->assertSame( array(), get_theme_mod( 'sidebars_widgets' )['data'][ self::OTHER ], $label );
			return;
		}

		// 対象の移動だけが成立した場合は、移したことを伝えて、記録は変えない.
		$moved = 'unrelated' === $refusal && 'second' === $stage;
		$code  = $moved ? 'widget_record_not_updated' : 'widget_not_moved';
		$this->assertSame( 'vk_ai_connector_core_' . $code, $this->error_code( $result ), $label );
		$this->assertSame( array_slice( $before, 1 ), array_slice( $this->database_state(), 1 ), $label );
		if ( $moved ) {
			$this->assertContains( $id, $after['wp_inactive_widgets'], $label );
			$this->assertNotContains( $id, $after[ self::OTHER ], $label );
		} elseif ( 'late_target' === $refusal ) {
			$this->assertContains( $id, $after[ self::OTHER ], $label );
			$this->assertNotContains( $id, $after['wp_inactive_widgets'], $label );
		} elseif ( 'unrelated' === $refusal ) {
			$this->assertContains( $id, $after[ self::OTHER ], $label );
		} elseif ( 'first' === $stage ) {
			$this->assertSame( $before[0], $after, $label );
		} else {
			// 移動の保存が通らなければ、表示中の配置を保存した状態のままになる.
			$this->assertSame( $at_delete, $after, $label );
			$this->assertContains( $id, $after[ self::OTHER ], $label );
			if ( 'area' === $stored ) {
				$this->assertSame( $before[0], $after, $label );
			}
		}
	}

	/**
	 * 削除の保存のフックに渡る前の値は、get_option() の値になる。
	 *
	 * @return void
	 */
	public function test_delete_widget_save_hooks_receive_database_value() {
		list( $id, $hidden ) = $this->add( $this->paragraph( 'target' ) . $this->paragraph( 'hidden' ) );
		wp_set_sidebars_widgets(
			array(
				'wp_inactive_widgets' => array( $id ),
				self::AREA            => array( $hidden ),
				self::OTHER           => array(),
			)
		);
		$this->set_record( array( self::OTHER => array( $id ) ) );
		$GLOBALS['wp_rest_server'] = null;
		$hide                      = $this->hide_widgets(
			static function ( $widget_id ) use ( $hidden ) {
				return $widget_id === $hidden;
			}
		);
		$seen                      = array();
		$spy                       = function ( $value, $old_value ) use ( &$seen, $hide ) {
			$seen[] = array( $old_value, $hide( $this->database_placement() ) );
			return $value;
		};
		add_filter( 'option_sidebars_widgets', $hide );
		add_filter( 'pre_update_option_sidebars_widgets', $spy, 10, 2 );
		$result = $this->run_tool( 'delete-widget', array( 'widget_id' => $id ) );
		remove_filter( 'pre_update_option_sidebars_widgets', $spy );
		remove_filter( 'option_sidebars_widgets', $hide );

		$this->assertNotWPError( $result );
		$this->assertGreaterThanOrEqual( 2, count( $seen ) );
		foreach ( $seen as $index => list( $old_value, $database ) ) {
			$this->assertSame( $database, $old_value, (string) $index );
			$this->assertNotContains( $hidden, $old_value[ self::AREA ], (string) $index );
		}
		remove_theme_mod( 'sidebars_widgets' );
	}

	/**
	 * 整理した配置を保存してもエリアに現れない対象は、何も保存せずに失敗にする。
	 *
	 * @return void
	 */
	public function test_delete_widget_shown_only_by_display_filter() {
		$id = $this->add( $this->paragraph( 'shown' ) )[0];
		wp_set_sidebars_widgets(
			array(
				'wp_inactive_widgets' => array( $id ),
				self::AREA            => array(),
				self::OTHER           => array(),
			)
		);
		$GLOBALS['wp_rest_server'] = null;
		$before                    = $this->database_state();
		$show                      = static function ( $sidebars ) use ( $id ) {
			$sidebars['wp_inactive_widgets'] = array_values( array_diff( $sidebars['wp_inactive_widgets'], array( $id ) ) );
			$sidebars[ self::OTHER ]         = array( $id );
			return $sidebars;
		};
		add_filter( 'sidebars_widgets', $show );
		$result = $this->run_tool( 'delete-widget', array( 'widget_id' => $id ) );
		remove_filter( 'sidebars_widgets', $show );

		$this->assertSame( 'vk_ai_connector_core_widget_not_moved', $this->error_code( $result ) );
		$this->assertSame( $before, $this->database_state() );
	}

	/**
	 * 保存値の配置を読めない場合は、どの道具もエラーを返して何も変えない。
	 *
	 * @return void
	 */
	public function test_tools_with_unreadable_placement() {
		foreach ( array( 'list-widget-areas', 'get-widget-area', 'update-block-widget', 'delete-widget' ) as $tool ) {
			foreach ( array( false, true ) as $silent ) {
				$label  = "$tool / " . (int) $silent;
				$id     = $this->add( $this->paragraph( $label ) )[0];
				$inputs = array(
					'list-widget-areas'   => array(),
					'get-widget-area'     => array( 'area_id' => self::AREA ),
					'update-block-widget' => array(
						'widget_id' => $id,
						'content'   => $this->paragraph( 'changed' ),
					),
					'delete-widget'       => array( 'widget_id' => $id ),
				);
				$before = $this->database_state();
				$reads  = 0;
				$break  = $this->break_placement_read( 1, $silent, $reads );
				add_filter( 'query', $break );
				$result = $this->run_tool( $tool, $inputs[ $tool ] );
				remove_filter( 'query', $break );

				$this->assertSame( 'vk_ai_connector_core_widgets_unreadable', $this->error_code( $result ), $label );
				$this->assertSame( $before, $this->database_state(), $label );
				$this->assertFalse( has_filter( 'sidebars_widgets' ), $label );
			}
		}

		// 書き換えは、ロックを取った後に読んだ配置を使う.
		$id = $this->add( $this->paragraph( 'hidden' ) )[0];
		$this->set_record( array( self::OTHER => array( $id ) ) );
		$hide  = $this->hide_widgets(
			static function ( $widget_id ) use ( $id ) {
				return $widget_id === $id;
			}
		);
		$reads = 0;
		$break = $this->break_placement_read( 2, false, $reads );
		add_filter( 'option_sidebars_widgets', $hide );
		add_filter( 'query', $break );
		$result = $this->run_tool(
			'update-block-widget',
			array(
				'widget_id' => $id,
				'content'   => $this->paragraph( 'changed' ),
			)
		);
		remove_filter( 'query', $break );
		remove_filter( 'option_sidebars_widgets', $hide );
		$this->assertSame( 'vk_ai_connector_core_widget_not_found', $this->error_code( $result ) );
		remove_theme_mod( 'sidebars_widgets' );
	}

	/**
	 * 配置の保存値の読み取りを、指定の回だけ失敗させるフィルターを返す。
	 *
	 * @param int  $nth    失敗させる回.
	 * @param bool $silent last_error を残さずに失敗させるか.
	 * @param int  $reads  読み取りの回数を数える変数.
	 * @return callable query フィルター.
	 */
	private function break_placement_read( $nth, $silent, &$reads ) {
		return static function ( $query ) use ( $nth, $silent, &$reads ) {
			if ( false === strpos( $query, "option_name = 'sidebars_widgets' LIMIT 1" ) || ++$reads !== $nth ) {
				return $query;
			}
			return self::broken_query( $query, $silent );
		};
	}

	/**
	 * 指定の時点の後で、オプションの保存値の読み取りを 1 回だけ失敗させる。
	 *
	 * @param string $option オプション名.
	 * @param string $hook   失敗を仕掛けるフック.
	 * @param string $method 対象の HTTP メソッド。空ならフックの呼び出し回数だけで決める.
	 * @param int    $nth    何回目の呼び出しで仕掛けるか.
	 * @param int    $skip   仕掛けた後、成功させる読み取りの回数.
	 * @param bool   $silent last_error を残さずに失敗させるか.
	 * @return callable 解除する処理.
	 */
	private function fail_read_after( $option, $hook, $method = '', $nth = 1, $skip = 0, $silent = false ) {
		$count = 0;
		$armed = false;
		$arm   = static function ( $value, $handler = null, $request = null ) use ( &$count, &$armed, $method, $nth ) {
			if ( ( '' === $method || $method === $request->get_method() ) && ++$count === $nth ) {
				$armed = true;
			}
			return $value;
		};
		$break = static function ( $query ) use ( &$armed, &$skip, $option, $silent ) {
			if ( ! $armed || false === strpos( $query, "option_name = '$option' LIMIT 1" ) || $skip-- > 0 ) {
				return $query;
			}
			$armed = false;
			return self::broken_query( $query, $silent );
		};
		add_filter( $hook, $arm, 1, 3 );
		add_filter( 'query', $break );
		return static function () use ( $hook, $arm, $break ) {
			remove_filter( $hook, $arm, 1 );
			remove_filter( 'query', $break );
		};
	}

	/**
	 * 追加の途中で本文が旧形式のブロックに変わった場合、追加済みの案内に「何も保存していません」を続けない。
	 *
	 * @return void
	 */
	public function test_add_blocks_stopped_by_legacy_block() {
		$saves  = 0;
		$change = static function ( $instance ) use ( &$saves ) {
			if ( 2 === ++$saves ) {
				$instance['content'] = '<!-- wp:legacy-widget {"idBase":"text"} /-->';
			}
			return $instance;
		};
		add_filter( 'widget_update_callback', $change );
		$error = $this->run_tool(
			'add-widget-blocks',
			array(
				'area_id' => self::AREA,
				'content' => $this->paragraph( 'a' ) . $this->paragraph( 'b' ),
			)
		);
		remove_filter( 'widget_update_callback', $change );

		$this->assertSame( 'vk_ai_connector_core_widget_add_incomplete', $this->error_code( $error ) );
		$this->assertStringContainsString( 'Blocks that contain a legacy widget cannot be saved.', $error->get_error_message() );
		$this->assertStringNotContainsString( 'Nothing was saved.', $error->get_error_message() );
	}

	/**
	 * 失敗するクエリーを返す。
	 *
	 * @param string $query  元のクエリー.
	 * @param bool   $silent true なら、接続できない DB のように last_error を残さず false にする.
	 * @return string クエリー.
	 */
	private static function broken_query( $query, $silent ) {
		global $wpdb;
		if ( $silent ) {
			// 空のクエリーは、wpdb::query() が何も記録せずに false を返す.
			$wpdb->last_error = '';
			return '';
		}
		return str_replace( 'option_value', 'vkac_missing', $query );
	}

	/**
	 * 追加の途中で読めない場合は、確かめられない ID と位置を返し、その位置からの再送を案内しない。
	 *
	 * @return void
	 */
	public function test_add_blocks_unreadable() {
		$content = $this->paragraph( 'r1' ) . $this->paragraph( 'r2' ) . $this->paragraph( 'r3' );
		// 時点, オプション, フック, メソッド, 読み取りを成功させる回数.
		$cases = array(
			'保存前'   => array( 'widget_block', 'widget_update_callback', '', 0 ),
			'本文の照合' => array( 'widget_block', 'rest_request_after_callbacks', 'POST', 0 ),
			'配置の照合' => array( 'sidebars_widgets', 'rest_request_after_callbacks', 'POST', 0 ),
		);
		// last_error が残る失敗と、残らない失敗の両方を確かめる.
		foreach ( $cases as $label => $case ) {
			$cases[ $label ]        = array_merge( $case, array( false ) );
			$cases[ "{$label}・無言" ] = array_merge( $case, array( true ) );
		}
		foreach ( $cases as $label => list( $option, $hook, $method, $skip, $silent ) ) {
			foreach ( array( 1, 2, 3 ) as $position ) {
				$case   = "$label / $position";
				$before = array_keys( $this->stored_blocks() );
				$stop   = $this->fail_read_after( $option, $hook, $method, $position, $skip, $silent );
				$error  = $this->run_tool(
					'add-widget-blocks',
					array(
						'area_id' => self::AREA,
						'content' => $content,
					)
				);
				$stop();

				$saved = array_values( array_diff( array_keys( $this->stored_blocks() ), $before ) );
				$data  = $error->get_error_data();
				$this->assertSame( 'vk_ai_connector_core_widget_add_incomplete', $this->error_code( $error ), $case );
				$this->assertSame( array_slice( $saved, 0, $position - 1 ), $data['added_ids'], $case );
				$this->assertSame( $position, $data['failed_position'], $case );
				if ( 0 === strpos( $label, '保存前' ) ) {
					$this->assertCount( $position - 1, $saved, $case );
					$this->assertSame( array(), $data['unconfirmed'], $case );
					$this->assertSame( $position, $data['next_position'], $case );
					$this->assertStringContainsString( 'could not be read', $error->get_error_message(), $case );
					$this->assertStringNotContainsString( 'Nothing was saved.', $error->get_error_message(), $case );
					continue;
				}
				$this->assertCount( $position, $saved, $case );
				$this->assertSame( array( $saved[ $position - 1 ] => $position ), $data['unconfirmed'], $case );
				$this->assertSame( $position + 1, $data['next_position'], $case );
				$this->assertStringContainsString( 'could not be checked: ' . $saved[ $position - 1 ], $error->get_error_message(), $case );
				$this->assertStringContainsString( 3 === $position ? 'There are no other blocks left to send.' : 'send only the blocks from number ' . ( $position + 1 ), $error->get_error_message(), $case );
			}
		}

		// 最後の照合が読めなければ、全部の ID を確かめられないものにする.
		foreach ( array( false, true ) as $silent ) {
			$before = array_keys( $this->stored_blocks() );
			$stop   = $this->fail_read_after( 'sidebars_widgets', 'rest_request_after_callbacks', 'POST', 3, 1, $silent );
			$error  = $this->run_tool(
				'add-widget-blocks',
				array(
					'area_id' => self::AREA,
					'content' => $content,
				)
			);
			$stop();
			$saved = array_values( array_diff( array_keys( $this->stored_blocks() ), $before ) );
			$data  = $error->get_error_data();
			$this->assertSame( array(), $data['added_ids'] );
			$this->assertSame( array_combine( $saved, array( 1, 2, 3 ) ), $data['unconfirmed'] );
			$this->assertSame( 4, $data['next_position'] );
		}
	}

	/**
	 * 書き換えと削除は、保存前に読めなければ何も書かず、保存後に読めなければ結果を確かめられないと返す。
	 *
	 * @return void
	 */
	public function test_update_and_delete_unreadable() {
		// 操作, オプション, フック, メソッド, 保存されるか.
		$cases = array(
			array( 'update', 'widget_block', 'rest_request_after_callbacks', 'GET', false ),
			array( 'update', 'widget_block', 'widget_update_callback', '', false ),
			array( 'update', 'widget_block', 'rest_request_after_callbacks', 'POST', true ),
			array( 'delete', 'sidebars_widgets', 'rest_request_after_callbacks', 'DELETE', true ),
		);
		// 保存の拒否と重なっても、読み取りの失敗を成功にしない.
		foreach ( $cases as list( $operation, $option, $hook, $method, $saved ) ) {
			foreach ( array( array( false, false ), array( true, false ), array( false, true ), array( true, true ) ) as list( $rejected, $silent ) ) {
				$label  = "$operation / $option / $method / " . (int) $rejected . (int) $silent;
				$id     = $this->add( $this->paragraph( 'before' ) )[0];
				$before = $this->stored();
				$reject = static function ( $value, $old_value ) {
					return $old_value;
				};
				$filter = 'update' === $operation ? 'pre_update_option_widget_block' : 'pre_update_option_sidebars_widgets';
				if ( $rejected ) {
					add_filter( $filter, $reject, 10, 2 );
				}
				$stop   = $this->fail_read_after( $option, $hook, $method, 1, 0, $silent );
				$result = $this->run_tool( ...$this->write_inputs( $id )[ $operation ] );
				$stop();
				remove_filter( $filter, $reject );

				if ( ! $saved ) {
					$this->assertSame( 'vk_ai_connector_core_widgets_unreadable', $this->error_code( $result ), $label );
					$this->assertSame( $before, $this->stored(), $label );
					continue;
				}
				$this->assertSame( 'vk_ai_connector_core_widget_result_unknown', $this->error_code( $result ), $label );
				$this->assertSame( $id, $result->get_error_data()['unconfirmed_id'], $label );
				$this->assertStringContainsString( $id, $result->get_error_message(), $label );
				$this->assertStringContainsString( 'Appearance > Widgets', $result->get_error_message(), $label );
				$this->assertStringNotContainsString( 'Nothing was saved.', $result->get_error_message(), $label );
			}
		}
	}

	/**
	 * 読み取りを振り分ける DB では、排他と読み取りの前に書き込み先へ固定する。
	 *
	 * @return void
	 */
	public function test_writes_pin_to_write_server() {
		global $wpdb;
		require_once __DIR__ . '/fixtures/class-hyperdbstandin.php';
		require_once __DIR__ . '/fixtures/class-ludicrousdbstandin.php';
		$id       = $this->add( $this->paragraph( 'a' ) )[0];
		$original = $wpdb;
		foreach ( array(
			VektorInc\AiConnectorCore\Tests\HyperDbStandIn::class     => 'send_reads_to_masters',
			VektorInc\AiConnectorCore\Tests\LudicrousDbStandIn::class => 'send_reads_to_primaries',
		) as $class => $expected ) {
			$router = $class::from( $original );
			$log    = static function ( $query ) use ( $router ) {
				if ( preg_match( '/GET_LOCK|^SELECT option_value/', $query ) ) {
					$router->calls[] = 'query';
				}
				return $query;
			};
			$wpdb   = $router; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- テストで DB を差し替える.
			add_filter( 'query', $log );
			$result = $this->run_tool(
				'update-block-widget',
				array(
					'widget_id' => $id,
					'content'   => $this->paragraph( $expected ),
				)
			);
			remove_filter( 'query', $log );
			$wpdb = $original; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- 元に戻す.

			$this->assertNotWPError( $result, $class );
			$this->assertSame( $expected, $router->calls[0], $class );
			$this->assertContains( 'query', $router->calls, $class );
			$this->assertNotContains( 'deprecated', $router->calls, $class );
		}
	}

	/**
	 * 保存のフックの中で別のブロックウィジェットを保存しても、対象の判定は変わらず、両方の本文が残る。
	 *
	 * @return void
	 */
	public function test_nested_block_save_does_not_change_target() {
		$other  = $this->run_tool(
			'add-widget-blocks',
			array(
				'area_id' => self::OTHER,
				'content' => $this->paragraph( 'other' ),
			)
		)['added'][0]['id'];
		$target = $this->add( $this->paragraph( 'target' ) )[0];
		foreach ( array( 'add', 'update' ) as $operation ) {
			$busy   = false;
			$nested = function ( $instance ) use ( &$busy, $other, $operation ) {
				if ( ! $busy ) {
					$busy    = true;
					$request = new WP_REST_Request( 'POST', '/wp/v2/widgets/' . $other );
					$request->set_body_params( array( 'instance' => array( 'raw' => array( 'content' => $this->paragraph( 'nested ' . $operation ) ) ) ) );
					rest_do_request( $request );
					$busy = false;
				}
				return $instance;
			};
			add_filter( 'widget_update_callback', $nested );
			$result = 'add' === $operation
				? $this->run_tool(
					'add-widget-blocks',
					array(
						'area_id' => self::AREA,
						'content' => $this->paragraph( 'new' ),
					)
				)
				: $this->run_tool(
					'update-block-widget',
					array(
						'widget_id' => $target,
						'content'   => $this->paragraph( 'new' ),
					)
				);
			remove_filter( 'widget_update_callback', $nested );

			$this->assertNotWPError( $result, $operation );
			$id = 'add' === $operation ? $result['added'][0]['id'] : $target;
			$this->assertNotSame( $other, $id, $operation );
			$this->assertSame( $this->paragraph( 'new' ), $this->stored_blocks()[ $id ], $operation );
			$this->assertSame( $this->paragraph( 'nested ' . $operation ), $this->stored_blocks()[ $other ], $operation );
		}
	}

	/**
	 * 整理の途中で呼ばれるフックに、絞っていない配置を見せない。
	 *
	 * @return void
	 */
	public function test_cleanup_does_not_expose_unfiltered_placement() {
		list( $target, $hidden ) = $this->add( $this->paragraph( 'target' ) . $this->paragraph( 'hidden' ) );
		set_theme_mod(
			'sidebars_widgets',
			array(
				'time' => time(),
				'data' => array(),
			)
		);
		$GLOBALS['wp_rest_server'] = null;
		$hide                      = $this->hide_widgets(
			static function ( $id ) use ( $hidden ) {
				return $id === $hidden;
			}
		);
		$seen                      = array();
		$spy                       = static function ( $value ) use ( &$seen ) {
			$global = array_filter( (array) ( $GLOBALS['sidebars_widgets'] ?? array() ), 'is_array' );
			$seen   = array_merge( $seen, ...array_values( $global ) );
			return $value;
		};
		add_filter( 'option_sidebars_widgets', $hide );
		$GLOBALS['sidebars_widgets'] = array();
		add_filter( 'theme_mod_sidebars_widgets', $spy );
		$result = $this->run_tool( ...$this->write_inputs( $target )['update'] );
		remove_filter( 'theme_mod_sidebars_widgets', $spy );
		remove_filter( 'option_sidebars_widgets', $hide );
		remove_theme_mod( 'sidebars_widgets' );

		$this->assertNotWPError( $result );
		$this->assertContains( $target, $seen );
		$this->assertNotContains( $hidden, $seen );
	}
}
