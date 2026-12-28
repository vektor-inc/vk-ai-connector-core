<?php
/**
 * ウィジェットエリアの中身を操作する道具。
 *
 * @package vk-ai-connector-core
 */

namespace VektorInc\AiConnectorCore\Content;

use VektorInc\AiConnectorCore\Mcp\AbilityCategory;
use VektorInc\AiConnectorCore\OAuth\OauthConsentText;
use VektorInc\AiConnectorCore\Permissions\AiPermissions;

/** ウィジェットの読み書きを本体 REST API に委譲する。 */
class WidgetAbilities {
	/**
	 * 使用停止中のウィジェットを入れておくエリアの ID。
	 *
	 * @var string
	 */
	private const INACTIVE_AREA = 'wp_inactive_widgets';

	/**
	 * 旧形式のウィジェットを参照するブロックの名前。
	 *
	 * @var string
	 */
	private const LEGACY_BLOCK = 'core/legacy-widget';

	/**
	 * 一覧・取得・追加・変更・削除の道具を登録する。
	 *
	 * @return void
	 */
	public static function register() {
		$area_id   = array(
			'type'        => 'string',
			'description' => 'Widget area ID returned by list-widget-areas.',
		);
		$widget_id = array(
			'type'        => 'string',
			'description' => 'Widget ID returned by get-widget-area.',
		);
		$tools     = array(
			'list-widget-areas'   => array(
				'description' => array(
					__( 'Lists the registered widget areas of this site with their IDs and widget counts.', 'vk-ai-connector-core' ),
				),
				'fields'      => array(),
				'output'      => array(
					'items' => array(
						'type'  => 'array',
						'items' => array( 'type' => 'object' ),
					),
					'total' => array( 'type' => 'integer' ),
				),
				'callback'    => 'list_areas',
				'annotations' => array( true, false, true ),
			),
			'get-widget-area'     => array(
				'description' => array(
					__( 'Gets the widgets in a widget area in display order.', 'vk-ai-connector-core' ),
					__( 'Block widgets include their raw block markup, and legacy widgets include their type and what they display.', 'vk-ai-connector-core' ),
				),
				'fields'      => array( 'area_id' => $area_id ),
				'output'      => array(
					'area_id' => array( 'type' => 'string' ),
					'widgets' => array(
						'type'  => 'array',
						'items' => array( 'type' => 'object' ),
					),
				),
				'callback'    => 'get_area',
				'annotations' => array( true, false, true ),
			),
			'add-widget-blocks'   => array(
				'description' => array(
					__( 'Adds blocks to the end of a widget area.', 'vk-ai-connector-core' ),
					__( 'Each top-level block is saved as a separate block widget in the given order, so do not wrap them in a group block.', 'vk-ai-connector-core' ),
					__( 'Changes appear on the live site immediately.', 'vk-ai-connector-core' ),
					__( 'Adding to an empty widget area can replace the default content the theme shows there.', 'vk-ai-connector-core' ),
					__( 'If it stops partway, do not send the blocks that were already added again.', 'vk-ai-connector-core' ),
				),
				'fields'      => array(
					'area_id' => $area_id,
					'content' => array(
						'type'        => 'string',
						'description' => 'Block markup to add. Each top-level block becomes one widget.',
					),
				),
				'output'      => array(
					'area_id' => array( 'type' => 'string' ),
					'added'   => array(
						'type'  => 'array',
						'items' => array( 'type' => 'object' ),
					),
				),
				'callback'    => 'add_blocks',
				'annotations' => array( false, false, false ),
			),
			'update-block-widget' => array(
				'description' => array(
					__( 'Replaces the whole content of one block widget with exactly one top-level block.', 'vk-ai-connector-core' ),
					__( 'Changes appear on the live site immediately.', 'vk-ai-connector-core' ),
					__( 'Widgets have no revision history, so rewritten content (text, images, links, and so on) cannot be undone.', 'vk-ai-connector-core' ),
					__( 'Tell the user this before you change a widget.', 'vk-ai-connector-core' ),
					__( 'Legacy widgets cannot be changed.', 'vk-ai-connector-core' ),
				),
				'fields'      => array(
					'widget_id' => $widget_id,
					'content'   => array(
						'type'        => 'string',
						'description' => 'Complete block markup of exactly one top-level block, replacing the existing content.',
					),
				),
				'output'      => array(
					'id'      => array( 'type' => 'string' ),
					'area_id' => array( 'type' => 'string' ),
					'content' => array( 'type' => 'string' ),
				),
				'callback'    => 'update_widget',
				'annotations' => array( false, true, true ),
			),
			'delete-widget'       => array(
				'description' => array(
					__( 'Removes a block or legacy widget from its widget area and moves it to Inactive Widgets, where a person can restore it.', 'vk-ai-connector-core' ),
					__( 'Changes appear on the live site immediately.', 'vk-ai-connector-core' ),
					__( 'Removing the last widget in a widget area can make the theme show its default content there.', 'vk-ai-connector-core' ),
				),
				'fields'      => array( 'widget_id' => $widget_id ),
				'output'      => array(
					'id'               => array( 'type' => 'string' ),
					'area_id'          => array( 'type' => 'string' ),
					'previous_area_id' => array( 'type' => 'string' ),
				),
				'callback'    => 'delete_widget',
				'annotations' => array( false, true, false ),
			),
		);

		foreach ( $tools as $name => $tool ) {
			list( $readonly, $destructive, $idempotent ) = $tool['annotations'];
			AbilityCategory::vk_ai_connector_core_register_ability(
				'vk-ai-connector-core/' . $name,
				array(
					'label'               => AiPermissions::items()[ str_replace( '-', '_', $name ) ]['label'],
					'description'         => OauthConsentText::vk_ai_connector_core_join_sentences( $tool['description'] ),
					'input_schema'        => array(
						'type'                 => 'object',
						'additionalProperties' => false,
						'properties'           => $tool['fields'],
						'required'             => array_keys( $tool['fields'] ),
					),
					'output_schema'       => array(
						'type'       => 'object',
						'properties' => $tool['output'],
					),
					'permission_callback' => array( self::class, 'can_operate' ),
					'execute_callback'    => array( self::class, $tool['callback'] ),
					'meta'                => array(
						'annotations' => array(
							'readonly'    => $readonly,
							'destructive' => $destructive,
							'idempotent'  => $idempotent,
						),
					),
				)
			);
		}
	}

	/**
	 * 読み取りも含めて外観の編集権限を確認する。
	 *
	 * @return true|\WP_Error 許可またはエラー。
	 */
	public static function can_operate() {
		return current_user_can( 'edit_theme_options' ) ? true : AbilityCategory::vk_ai_connector_core_error( 'widgets_forbidden', __( 'You cannot manage widgets; ask an administrator to perform this operation.', 'vk-ai-connector-core' ), 403 );
	}

	/**
	 * 登録されているウィジェットエリアを一覧で返す。
	 *
	 * @return array|\WP_Error エリアの一覧またはエラー。
	 */
	public static function list_areas() {
		global $wp_registered_sidebars;

		$sidebars = self::request( 'GET', '/wp/v2/sidebars' );
		if ( is_wp_error( $sidebars ) ) {
			return $sidebars;
		}

		// 本体の一覧には使用停止中のウィジェットも含まれるため、登録済みのエリアに絞る.
		$items = array();
		foreach ( $sidebars as $sidebar ) {
			if ( isset( $sidebar['id'] ) && self::is_area( $sidebar['id'] ) ) {
				$items[ $sidebar['id'] ] = self::area_item( $sidebar );
			}
		}
		// 数字だけの ID のエリアは本体の一覧に正しく出ないため、個別に取得して足す.
		foreach ( array_keys( $wp_registered_sidebars ) as $area_id ) {
			if ( ! is_int( $area_id ) ) {
				continue;
			}
			$sidebar = self::numeric_area( (string) $area_id );
			if ( is_wp_error( $sidebar ) ) {
				return $sidebar;
			}
			$items[ $area_id ] = self::area_item( $sidebar );
		}
		$items = array_values( $items );
		return array(
			'items' => $items,
			'total' => count( $items ),
		);
	}

	/**
	 * 指定したエリアのウィジェットを並び順で返す。
	 *
	 * @param array $input 入力.
	 * @return array|\WP_Error エリアの中身またはエラー。
	 */
	public static function get_area( $input ) {
		global $wp_registered_widgets;

		$area_id = $input['area_id'];
		if ( ! self::is_area( $area_id ) ) {
			return self::area_not_found();
		}
		$widgets = self::area_widgets( $area_id );
		if ( is_wp_error( $widgets ) ) {
			return $widgets;
		}

		// ブロックは生のマークアップ、旧形式は種類と表示内容を返す.
		$items = array();
		foreach ( $widgets as $widget ) {
			if ( 'block' === $widget['id_base'] ) {
				$items[] = array(
					'id'      => $widget['id'],
					'format'  => 'block',
					'content' => self::block_content( $widget ),
				);
				continue;
			}
			$item = array(
				'id'       => $widget['id'],
				'format'   => 'legacy',
				'type'     => $widget['id_base'],
				'name'     => $wp_registered_widgets[ $widget['id'] ]['name'] ?? '',
				'rendered' => $widget['rendered'],
			);
			if ( isset( $widget['instance']['raw'] ) ) {
				$item['settings'] = (object) $widget['instance']['raw'];
			}
			$items[] = $item;
		}
		return array(
			'area_id' => $area_id,
			'widgets' => $items,
		);
	}

	/**
	 * 一番外側のブロックごとに、ブロックウィジェットをエリアの末尾へ追加する。
	 *
	 * @param array $input 入力.
	 * @return array|\WP_Error 追加したウィジェット、または追加できた分と失敗位置を示すエラー。
	 */
	public static function add_blocks( $input ) {
		$area_id = $input['area_id'];
		if ( self::INACTIVE_AREA === $area_id ) {
			return AbilityCategory::vk_ai_connector_core_error( 'inactive_widgets_add', __( 'Widgets cannot be added to Inactive Widgets; choose a widget area from list-widget-areas.', 'vk-ai-connector-core' ) );
		}
		if ( ! self::is_area( $area_id ) ) {
			return self::area_not_found();
		}
		$blocks = self::parse_content( $input['content'] );
		if ( is_wp_error( $blocks ) ) {
			return $blocks;
		}

		// 本体はウィジェット取得時に配置を整理するため、追加の前に一度読み込む.
		$current = self::request( 'GET', '/wp/v2/widgets', array( 'sidebar' => $area_id ) );
		if ( is_wp_error( $current ) ) {
			return $current;
		}

		$added = array();
		foreach ( $blocks as $index => $block ) {
			$widget = self::create_block_widget( $area_id, $block );
			if ( is_wp_error( $widget ) ) {
				return self::partial_add_error( $widget, array_column( $added, 'id' ), $index + 1, count( $blocks ) );
			}
			$added[] = array(
				'id'      => $widget['id'],
				'content' => $widget['content'],
			);
		}
		return array(
			'area_id' => $area_id,
			'added'   => $added,
		);
	}

	/**
	 * ブロックウィジェット 1 個の中身を差し替える。
	 *
	 * @param array $input 入力.
	 * @return array|\WP_Error 保存後の内容またはエラー。
	 */
	public static function update_widget( $input ) {
		$widget = self::find_widget( $input['widget_id'] );
		if ( is_wp_error( $widget ) ) {
			return $widget;
		}
		if ( 'block' !== $widget['id_base'] ) {
			return AbilityCategory::vk_ai_connector_core_error( 'legacy_widget_update', __( 'This is a legacy widget, so its content cannot be changed; nothing was changed.', 'vk-ai-connector-core' ) );
		}
		$blocks = self::parse_content( $input['content'] );
		if ( is_wp_error( $blocks ) ) {
			return $blocks;
		}
		// 管理画面のウィジェット画面で保存すると 2 個目以降が消えるため、1 個だけを受け付ける.
		if ( 1 !== count( $blocks ) ) {
			return AbilityCategory::vk_ai_connector_core_error( 'multiple_widget_blocks', __( 'A block widget can contain only one top-level block; add the other blocks with add-widget-blocks.', 'vk-ai-connector-core' ) );
		}

		$saved = self::update_block_content( $widget, $blocks[0] );
		if ( is_wp_error( $saved ) ) {
			return $saved;
		}
		return array(
			'id'      => $saved['id'],
			'area_id' => $saved['sidebar'],
			'content' => self::block_content( $saved ),
		);
	}

	/**
	 * ウィジェットを使用停止中のウィジェットへ移す。
	 *
	 * @param array $input 入力.
	 * @return array|\WP_Error 移動の結果またはエラー。
	 */
	public static function delete_widget( $input ) {
		$widget = self::find_widget( $input['widget_id'] );
		if ( is_wp_error( $widget ) ) {
			return $widget;
		}
		// 移動元は、呼び出しの前に保存値で控える.
		$previous = self::stored_area( $widget['id'] );
		if ( self::INACTIVE_AREA === $widget['sidebar'] || self::INACTIVE_AREA === $previous ) {
			return AbilityCategory::vk_ai_connector_core_error( 'inactive_widget_delete', __( 'This widget is already in Inactive Widgets, so nothing was deleted.', 'vk-ai-connector-core' ) );
		}

		// force を渡すと完全に削除されるため、引数なしで呼ぶ.
		$response = self::request( 'DELETE', '/wp/v2/widgets/' . $widget['id'] );
		// 移動が保存されていれば、応答がエラーでも成功にする.
		if ( self::INACTIVE_AREA !== self::stored_area( $widget['id'] ) ) {
			if ( is_wp_error( $response ) ) {
				return $response;
			}
			return AbilityCategory::vk_ai_connector_core_error( 'widget_not_moved', __( 'The widget was not moved to Inactive Widgets; check the widget area before trying again.', 'vk-ai-connector-core' ), 500 );
		}
		return array(
			'id'               => $widget['id'],
			'area_id'          => self::INACTIVE_AREA,
			'previous_area_id' => $previous,
		);
	}

	/**
	 * 道具で扱うウィジェットエリアかを返す。
	 *
	 * @param mixed $area_id エリア ID.
	 * @return bool 登録済みで、使用停止中のウィジェットではなければ true。
	 */
	private static function is_area( $area_id ) {
		return self::INACTIVE_AREA !== $area_id && is_registered_sidebar( $area_id );
	}

	/**
	 * ID のウィジェットを本体 REST API で取得する。
	 *
	 * @param string $widget_id ウィジェット ID.
	 * @return array|\WP_Error ウィジェットまたはエラー。
	 */
	private static function find_widget( $widget_id ) {
		$not_found = AbilityCategory::vk_ai_connector_core_error( 'widget_not_found', __( 'The widget does not exist; list the widget areas and get the widgets first.', 'vk-ai-connector-core' ), 404 );
		// REST のパスに入れるため、区切りや別経路として読まれる文字は受け付けない.
		if ( ! is_string( $widget_id ) || ! preg_match( '/^[A-Za-z0-9_-]+$/D', $widget_id ) ) {
			return $not_found;
		}
		$widget = self::request( 'GET', '/wp/v2/widgets/' . $widget_id );
		if ( is_wp_error( $widget ) && 404 === ( $widget->get_error_data()['status'] ?? 0 ) ) {
			return $not_found;
		}
		return $widget;
	}

	/**
	 * 保存できるブロックマークアップかを確かめて、一番外側のブロックを返す。
	 *
	 * ブロックを組み立て直すと属性の書き方が変わるため、受け取った文字列から切り出して返す。
	 * 本体は閉じていないブロックも 1 個として読むため、開始と終了の対応はここで確かめる。
	 *
	 * @param string $content ブロックマークアップ.
	 * @return string[]|\WP_Error 一番外側のブロックごとの文字列、またはエラー。
	 */
	private static function parse_content( $content ) {
		$blocks  = array();
		$open    = array();
		$outside = '';
		$start   = 0;
		$end     = 0;
		foreach ( self::tokens( $content ) as list( $type, $name, $attrs, $offset, $length ) ) {
			if ( 'block-closer' !== $type && null === $attrs ) {
				return AbilityCategory::vk_ai_connector_core_error( 'invalid_block_attributes', __( 'The content has a block with invalid attribute JSON, so nothing was saved.', 'vk-ai-connector-core' ) );
			}
			// 一番外側のブロックが始まる位置を覚え、手前の文字列を集める.
			if ( ! $open ) {
				$outside .= substr( $content, $end, $offset - $end );
				$start    = $offset;
			}
			if ( 'block-opener' === $type ) {
				$open[] = $name;
			} elseif ( 'block-closer' === $type && array_pop( $open ) !== $name ) {
				return self::unbalanced_error();
			}
			// 一番外側のブロックが閉じたら、そこまでを切り出す.
			if ( ! $open ) {
				$end      = $offset + $length;
				$blocks[] = substr( $content, $start, $end - $start );
			}
		}
		if ( $open ) {
			return self::unbalanced_error();
		}
		$outside .= substr( $content, $end );
		if ( '' !== trim( $outside ) ) {
			return AbilityCategory::vk_ai_connector_core_error( 'not_block_markup', __( 'The content has HTML outside of blocks; send block markup only, and nothing was saved.', 'vk-ai-connector-core' ) );
		}
		if ( ! $blocks ) {
			return AbilityCategory::vk_ai_connector_core_error( 'empty_widget_content', __( 'The content is empty; send at least one block, and nothing was saved.', 'vk-ai-connector-core' ) );
		}
		if ( self::has_legacy_block( $content ) ) {
			return self::legacy_block_error();
		}
		return $blocks;
	}

	/**
	 * 本体のブロックパーサーと同じ区切り判定で、ブロックの区切りを順に返す。
	 *
	 * @param string $content ブロックマークアップ.
	 * @return \Generator 種類・ブロック名・属性・開始位置（バイト）・長さ（バイト）の配列。
	 */
	private static function tokens( $content ) {
		$parser           = new \WP_Block_Parser();
		$parser->document = $content;
		$parser->offset   = 0;
		while ( true ) {
			$token = $parser->next_token();
			if ( 'no-more-tokens' === $token[0] ) {
				return;
			}
			// WordPress 6.9 のパーサーは、読む位置を呼び出し側で進める.
			$parser->offset = $token[3] + $token[4];
			yield $token;
		}
	}

	/**
	 * 旧形式のウィジェットのブロックが、どこかの階層か参照先にあるかを返す。
	 *
	 * @param string $content ブロックマークアップ.
	 * @return bool あれば true。
	 */
	private static function has_legacy_block( $content ) {
		$seen = array();
		return self::tree_has_legacy_block( parse_blocks( $content ), $seen );
	}

	/**
	 * 解析済みのブロックを、入れ子と参照先までたどって旧形式のウィジェットを探す。
	 *
	 * @param array $blocks 解析済みのブロック.
	 * @param array $seen   調べた参照先。同じ参照先は一度だけ調べるため、循環しても終わる.
	 * @return bool あれば true。
	 */
	private static function tree_has_legacy_block( $blocks, &$seen ) {
		foreach ( $blocks as $block ) {
			if ( self::LEGACY_BLOCK === $block['blockName'] || self::tree_has_legacy_block( $block['innerBlocks'], $seen ) ) {
				return true;
			}
			foreach ( self::referenced_blocks( $block ) as $key => $referenced ) {
				if ( isset( $seen[ $key ] ) ) {
					continue;
				}
				$seen[ $key ] = true;
				if ( self::tree_has_legacy_block( $referenced, $seen ) ) {
					return true;
				}
			}
		}
		return false;
	}

	/**
	 * ブロックの表示時に本体が展開する参照先のブロックを返す。
	 *
	 * 参照先を解決する属性と条件は、本体の各ブロックの描画処理にそろえる。
	 *
	 * @param array $block 解析済みのブロック.
	 * @return array<string, array> 参照先を区別するキーと解析済みのブロック。描画されない参照先は含めない。
	 */
	private static function referenced_blocks( $block ) {
		$name = $block['blockName'];
		if ( ! in_array( $name, array( 'core/block', 'core/pattern', 'core/template-part', 'core/navigation' ), true ) ) {
			return array();
		}
		// 型が未登録のブロックは描画の関数が無いため、参照先は展開されない.
		$type = \WP_Block_Type_Registry::get_instance()->get_registered( $name );
		if ( ! $type ) {
			return array();
		}
		// 型の合わない属性は本体が取り除いて既定の参照先を使うため、描画と同じ属性で調べる.
		$attrs = $type->prepare_attributes_for_render( (array) $block['attrs'] );

		if ( 'core/navigation' === $name ) {
			return self::navigation_blocks( $attrs, $type, empty( $block['innerBlocks'] ) );
		}
		if ( 'core/block' === $name ) {
			$contents = self::synced_pattern_contents( $attrs );
		} elseif ( 'core/pattern' === $name ) {
			$contents = self::pattern_contents( $attrs );
		} else {
			$contents = array();
			$theme    = $attrs['theme'] ?? get_stylesheet();
			if ( isset( $attrs['slug'] ) && is_scalar( $attrs['slug'] ) && get_stylesheet() === $theme ) {
				// テーマのファイルは、本体と同じくパスとして安全なスラッグだけを読む.
				$slug     = (string) $attrs['slug'];
				$safe     = validate_file( $slug );
				$contents = self::template_part_contents( $slug, 0 === $safe );
			}
		}
		return array_map( 'parse_blocks', $contents );
	}

	/**
	 * 登録パターンの本文を返す。
	 *
	 * @param array $attrs ブロックの属性.
	 * @return array<string, string> 本文。登録されていなければ空。
	 */
	private static function pattern_contents( $attrs ) {
		$slug     = $attrs['slug'] ?? null;
		$registry = \WP_Block_Patterns_Registry::get_instance();
		if ( empty( $slug ) || ! is_string( $slug ) || ! $registry->is_registered( $slug ) ) {
			return array();
		}
		return array( 'pattern:' . $slug => (string) ( $registry->get_registered( $slug )['content'] ?? '' ) );
	}

	/**
	 * 同期パターンの参照先の本文を返す。
	 *
	 * @param array $attrs ブロックの属性.
	 * @return array<string, string> 公開中でパスワードの無いパターンの本文。
	 */
	private static function synced_pattern_contents( $attrs ) {
		if ( empty( $attrs['ref'] ) || ! is_scalar( $attrs['ref'] ) ) {
			return array();
		}
		$post = get_post( $attrs['ref'] );
		if ( ! $post || 'wp_block' !== $post->post_type || 'publish' !== $post->post_status || ! empty( $post->post_password ) ) {
			return array();
		}
		return array( 'post:' . $post->ID => $post->post_content );
	}

	/**
	 * 有効なテーマのテンプレートパーツの本文を返す。
	 *
	 * @param string $slug     スラッグ.
	 * @param bool   $use_file DB に無い場合にテーマのファイルを読むか.
	 * @return array<string, string> 本文。見つからなければ空。
	 */
	private static function template_part_contents( $slug, $use_file ) {
		$theme = get_stylesheet();
		$query = new \WP_Query(
			array(
				'post_type'           => 'wp_template_part',
				'post_status'         => 'publish',
				'post_name__in'       => array( $slug ),
				'tax_query'           => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- 本体の描画と同じ条件で探す.
					array(
						'taxonomy' => 'wp_theme',
						'field'    => 'name',
						'terms'    => $theme,
					),
				),
				'posts_per_page'      => 1,
				'no_found_rows'       => true,
				'lazy_load_term_meta' => false,
			)
		);
		$part  = $query->posts ? _build_block_template_result_from_post( $query->posts[0] ) : null;
		if ( ( ! $part || is_wp_error( $part ) ) && $use_file ) {
			$part = get_block_file_template( $theme . '//' . $slug, 'wp_template_part' );
		}
		if ( ! isset( $part->content ) ) {
			return array();
		}
		return array( 'part:' . $slug => $part->content );
	}

	/**
	 * ナビゲーションブロックが展開する参照先のブロックを返す。
	 *
	 * @param array          $attrs    本体が描画に使う属性.
	 * @param \WP_Block_Type $type     登録済みのナビゲーションブロックの型.
	 * @param bool           $is_empty 中身のブロックが無いか.
	 * @return array<string, array> メニューとオーバーレイの解析済みのブロック。
	 */
	private static function navigation_blocks( $attrs, $type, $is_empty ) {
		if ( array_key_exists( 'navigationMenuId', $attrs ) ) {
			$attrs['ref'] = $attrs['navigationMenuId'];
		}

		$blocks     = array();
		$menu       = null;
		$use_latest = $is_empty;
		if ( array_key_exists( 'ref', $attrs ) ) {
			$menu = get_post( $attrs['ref'] );
			// 参照先が無い場合は何も表示せず、公開中でない場合は代わりのメニューを表示する.
			$use_latest = $menu && 'publish' !== $menu->post_status;
			$menu       = $menu && 'publish' === $menu->post_status ? $menu : null;
		}
		if ( $use_latest ) {
			// 本体と同じ条件で探す。本体の取得処理は、メニューが無いと自動で作るため呼ばない.
			$query = new \WP_Query(
				array(
					'post_type'              => 'wp_navigation',
					'no_found_rows'          => true,
					'update_post_meta_cache' => false,
					'update_post_term_cache' => false,
					'order'                  => 'DESC',
					'orderby'                => 'date',
					'post_status'            => 'publish',
					'posts_per_page'         => 1,
				)
			);
			$menu  = $query->posts[0] ?? null;
		}
		if ( $menu ) {
			$blocks[ 'post:' . $menu->ID ] = parse_blocks( $menu->post_content );
		}

		// 本体は、型がオーバーレイに対応し、メニューを折りたたむ設定のときだけオーバーレイを読む.
		$is_responsive = 'never' !== ( $attrs['overlayMenu'] ?? 'mobile' ) || ! empty( $attrs['isResponsive'] );
		if ( ! isset( $type->attributes['overlay'] ) || ! $is_responsive || empty( $attrs['overlay'] ) || ! is_string( $attrs['overlay'] ) ) {
			return $blocks;
		}
		// オーバーレイは「テーマ//スラッグ」かスラッグで指定する.
		$parts = explode( '//', $attrs['overlay'], 2 );
		if ( 1 === count( $parts ) ) {
			array_unshift( $parts, get_stylesheet() );
		}
		if ( get_stylesheet() === $parts[0] ) {
			foreach ( self::template_part_contents( $parts[1], true ) as $content ) {
				// 同じパーツを通常の参照で調べる場合とは属性が違うため、キーを分ける.
				$blocks[ 'overlay:' . $parts[1] ] = self::disable_nested_overlays( parse_blocks( $content ) );
			}
		}
		return $blocks;
	}

	/**
	 * オーバーレイの中のナビゲーションを、本体の描画と同じく折りたたまない設定にする。
	 *
	 * @param array $blocks 解析済みのブロック.
	 * @return array 属性を上書きしたブロック。
	 */
	private static function disable_nested_overlays( $blocks ) {
		foreach ( $blocks as &$block ) {
			if ( 'core/navigation' === $block['blockName'] ) {
				$block['attrs']['overlayMenu'] = 'never';
			}
			$block['innerBlocks'] = self::disable_nested_overlays( $block['innerBlocks'] );
		}
		return $blocks;
	}

	/**
	 * ブロックウィジェット 1 個をエリアの末尾へ作り、保存されたことを確かめる。
	 *
	 * @param string $area_id エリア ID.
	 * @param string $content ブロックマークアップ.
	 * @return array|\WP_Error 追加した ID（id）と保存後の本文（content）、またはエラー。本文だけが保存された場合、エラーデータの saved_id に ID、saved_area に配置先を持つ。
	 */
	private static function create_block_widget( $area_id, $content ) {
		global $wp_registered_widgets;

		$save = self::save_block(
			'/wp/v2/widgets',
			array(
				'id_base'  => 'block',
				'sidebar'  => $area_id,
				'instance' => array( 'raw' => array( 'content' => $content ) ),
				// 保存を取り消された設定を本体が応答のために読まないように、項目を絞る.
				'_fields'  => 'id,sidebar',
			)
		);

		$response = $save['response'];
		$id       = ! $save['error'] && ! is_wp_error( $response ) ? $response['id'] : $save['id'];
		$stored   = '' === $id ? null : self::stored_content( $id );
		if ( null === $stored ) {
			// この処理の中に残る登録を外す（本体の登録解除の関数は、同じ種類の保存処理まで外す）.
			unset( $wp_registered_widgets[ $id ] );
			if ( $save['error'] ) {
				return $save['error'];
			}
			return is_wp_error( $response ) ? $response : self::not_saved_error( true );
		}

		// 本文と配置の両方が保存されていれば成功とする（表示だけ絞るフィルターは見ない）.
		if ( self::stored_area( $id ) === $area_id ) {
			return array(
				'id'      => $id,
				'content' => $stored,
			);
		}

		// 本文だけが残ったことを、呼び出し元が案内できるようにする.
		$error = is_wp_error( $response )
			? $response
			: AbilityCategory::vk_ai_connector_core_error( 'widget_not_placed', __( 'The new widget was not placed in the widget area.', 'vk-ai-connector-core' ), 500 );
		return new \WP_Error(
			$error->get_error_code(),
			$error->get_error_message(),
			array(
				'status'     => 500,
				'saved_id'   => $id,
				'saved_area' => self::stored_area( $id ),
			)
		);
	}

	/**
	 * ブロックウィジェットの本文を書き換え、保存されたことを確かめる。
	 *
	 * @param array  $widget  書き換える前のウィジェットの応答.
	 * @param string $content ブロックマークアップ.
	 * @return array|\WP_Error 本体の応答またはエラー。
	 */
	private static function update_block_content( $widget, $content ) {
		$before = self::block_content( $widget );
		$save   = self::save_block( '/wp/v2/widgets/' . $widget['id'], array( 'instance' => array( 'raw' => array( 'content' => $content ) ) ) );
		if ( $save['error'] ) {
			return $save['error'];
		}
		$response = $save['response'];
		$stored   = self::stored_content( $widget['id'] );
		// 同じ内容の再送と区別するため、変わるはずの本文が前のままの場合だけを失敗にする.
		$unchanged = ( $save['expected'] ?? $content ) !== $before && $stored === $before;
		if ( is_wp_error( $response ) ) {
			// 本体が本文を保存しようとした後のエラーで、保存できていれば成功にする.
			if ( null === $save['expected'] || null === $stored || $unchanged ) {
				return $response;
			}
			$widget['instance']['raw'] = array( 'content' => $stored );
			return $widget;
		}
		return $unchanged ? self::not_saved_error( false ) : $response;
	}

	/**
	 * 本体 REST API で保存する間だけ、保存する値を確かめる。
	 *
	 * 旧形式のウィジェットを含むブロックは、参照先を含めて保存しない。
	 * 追加では、本文が保存されなかったウィジェットを配置にも書き込まない。
	 *
	 * @param string $route  ルート.
	 * @param array  $params パラメーター.
	 * @return array 本体の応答（response）、対象の ID（id）、本体が保存しようとした本文（expected）、保存を止めた場合のエラー（error）。
	 */
	private static function save_block( $route, $params ) {
		$save     = array(
			'id'       => '',
			'expected' => null,
			'error'    => null,
		);
		$creating = isset( $params['id_base'] );

		// ほかのプラグインが変える前の、本体が保存しようとした本文を控える.
		$remember = static function ( $instance, $new_instance, $old_instance, $widget ) use ( &$save ) {
			if ( 'block' === $widget->id_base ) {
				$save['expected'] = $instance['content'] ?? null;
			}
			return $instance;
		};
		// ほかのプラグインが変えた後の最終値を確かめる.
		$check = static function ( $instance, $new_instance, $old_instance, $widget ) use ( &$save, $creating ) {
			if ( 'block' !== $widget->id_base ) {
				return $instance;
			}
			$save['id'] = $widget->id_base . '-' . $widget->number;
			if ( ! isset( $instance['content'] ) ) {
				$save['error'] = self::not_saved_error( $creating );
				return false;
			}
			if ( self::has_legacy_block( (string) $instance['content'] ) ) {
				$save['error'] = self::legacy_block_error();
				return false;
			}
			return $instance;
		};
		// 本文の無い新しいウィジェットを含む配置は書き込まない.
		$keep_placement = static function ( $value, $old_value ) {
			foreach ( array_diff( self::placed_ids( $value ), self::placed_ids( $old_value ) ) as $id ) {
				if ( 0 === strpos( $id, 'block-' ) && null === self::stored_content( $id ) ) {
					return $old_value;
				}
			}
			return $value;
		};

		add_filter( 'widget_update_callback', $remember, PHP_INT_MIN, 4 );
		add_filter( 'widget_update_callback', $check, PHP_INT_MAX, 4 );
		if ( $creating ) {
			add_filter( 'pre_update_option_sidebars_widgets', $keep_placement, PHP_INT_MAX, 2 );
		}
		try {
			$save['response'] = self::request( 'POST', $route, $params );
		} finally {
			remove_filter( 'widget_update_callback', $remember, PHP_INT_MIN );
			remove_filter( 'widget_update_callback', $check, PHP_INT_MAX );
			remove_filter( 'pre_update_option_sidebars_widgets', $keep_placement, PHP_INT_MAX );
		}
		return $save;
	}

	/**
	 * 配置の保存値に含まれるウィジェット ID を返す。
	 *
	 * @param mixed $sidebars 配置の保存値.
	 * @return string[] ウィジェット ID.
	 */
	private static function placed_ids( $sidebars ) {
		$areas = array_values( array_filter( (array) $sidebars, 'is_array' ) );
		return array_merge( array(), ...$areas );
	}

	/**
	 * 保存されている配置で、ウィジェットが置かれているエリアを返す。
	 *
	 * @param string $widget_id ウィジェット ID.
	 * @return string エリア ID。どこにも置かれていなければ空。
	 */
	private static function stored_area( $widget_id ) {
		foreach ( (array) get_option( 'sidebars_widgets', array() ) as $area_id => $widget_ids ) {
			if ( is_array( $widget_ids ) && in_array( $widget_id, $widget_ids, true ) ) {
				return (string) $area_id;
			}
		}
		return '';
	}

	/**
	 * 保存されているブロックウィジェットの本文を返す。
	 *
	 * @param string $widget_id ウィジェット ID.
	 * @return string|null 本文。設定が保存されていなければ null。
	 */
	private static function stored_content( $widget_id ) {
		global $wp_widget_factory;

		$parsed    = wp_parse_widget_id( $widget_id );
		$instances = $wp_widget_factory->get_widget_object( 'block' )->get_settings();
		return $instances[ $parsed['number'] ]['content'] ?? null;
	}

	/**
	 * 一覧に返すエリアの情報を組み立てる。
	 *
	 * @param array $sidebar サイドバーの情報.
	 * @return array エリアの情報。
	 */
	private static function area_item( $sidebar ) {
		return array(
			'id'           => (string) $sidebar['id'],
			'name'         => $sidebar['name'],
			'description'  => $sidebar['description'],
			'widget_count' => count( $sidebar['widgets'] ),
		);
	}

	/**
	 * エリアのウィジェットを本体 REST API で並び順に取得する。
	 *
	 * @param string $area_id エリア ID.
	 * @return array|\WP_Error ウィジェットの配列またはエラー。
	 */
	private static function area_widgets( $area_id ) {
		// 配列のキーが整数になる ID は、本体がエリアで絞り込めない.
		if ( ! is_int( key( array( $area_id => true ) ) ) ) {
			return self::request( 'GET', '/wp/v2/widgets', array( 'sidebar' => $area_id ) );
		}
		$sidebar = self::numeric_area( $area_id );
		if ( is_wp_error( $sidebar ) ) {
			return $sidebar;
		}
		$widgets = array();
		foreach ( $sidebar['widgets'] as $widget_id ) {
			$widget = self::find_widget( $widget_id );
			if ( is_wp_error( $widget ) ) {
				return $widget;
			}
			$widgets[] = $widget;
		}
		return $widgets;
	}

	/**
	 * 数字だけの ID のエリアを取得する。
	 *
	 * @param string $area_id 登録済みのエリア ID.
	 * @return array|\WP_Error サイドバーの情報またはエラー。
	 */
	private static function numeric_area( $area_id ) {
		global $wp_registered_sidebars, $wp_registered_widgets;

		$sidebar = self::request( 'GET', '/wp/v2/sidebars/' . $area_id );
		if ( ! is_wp_error( $sidebar ) || 404 !== ( $sidebar->get_error_data()['status'] ?? 0 ) ) {
			return $sidebar;
		}

		// ID を整数で登録したエリアは本体 REST API で取得できないため、登録内容と配置から組み立てる.
		$placed = wp_get_sidebars_widgets()[ $area_id ] ?? array();
		return array(
			'id'          => $area_id,
			'name'        => $wp_registered_sidebars[ $area_id ]['name'] ?? '',
			'description' => (string) wp_sidebar_description( $area_id ),
			'widgets'     => array_values( array_intersect( $placed, array_keys( $wp_registered_widgets ) ) ),
		);
	}

	/**
	 * 開始と終了が対応していないブロックのエラーを返す。
	 *
	 * @return \WP_Error エラー。
	 */
	private static function unbalanced_error() {
		return AbilityCategory::vk_ai_connector_core_error( 'unbalanced_blocks', __( 'The content has a block that is not opened and closed correctly, so nothing was saved.', 'vk-ai-connector-core' ) );
	}

	/**
	 * 旧形式のウィジェットを含むブロックのエラーを返す。
	 *
	 * @return \WP_Error エラー。
	 */
	private static function legacy_block_error() {
		return AbilityCategory::vk_ai_connector_core_error(
			'legacy_widget_block',
			OauthConsentText::vk_ai_connector_core_join_sentences(
				array(
					__( 'Blocks that contain a legacy widget cannot be saved.', 'vk-ai-connector-core' ),
					__( 'Nothing was saved.', 'vk-ai-connector-core' ),
				)
			)
		);
	}

	/**
	 * 本体が本文を保存しなかったエラーを返す。
	 *
	 * @param bool $creating 追加中なら true、書き換え中なら false.
	 * @return \WP_Error エラー。
	 */
	private static function not_saved_error( $creating ) {
		$message = $creating
			? __( 'WordPress did not save the content of the new widget.', 'vk-ai-connector-core' )
			: __( 'WordPress did not save the new content, so the widget was not changed.', 'vk-ai-connector-core' );
		return AbilityCategory::vk_ai_connector_core_error( 'widget_not_saved', $message, 500 );
	}

	/**
	 * REST の応答からブロックウィジェットの本文を取り出す。
	 *
	 * @param array $widget ウィジェットの応答.
	 * @return string ブロックマークアップ。
	 */
	private static function block_content( $widget ) {
		$instance = (array) ( $widget['instance']['raw'] ?? array() );
		return $instance['content'] ?? '';
	}

	/**
	 * 追加が途中で止まったことを、AI が続きから判断できるエラーにする。
	 *
	 * @param \WP_Error $error     そのブロックの追加で起きたエラー.
	 * @param string[]  $added_ids 追加できたウィジェット ID.
	 * @param int       $position  失敗したブロックの位置（1 始まり）.
	 * @param int       $total     ブロックの総数.
	 * @return \WP_Error エラー。
	 */
	private static function partial_add_error( $error, $added_ids, $position, $total ) {
		// 本文だけが保存されたウィジェットと、その配置先.
		$data     = $error->get_error_data();
		$saved_id = $data['saved_id'] ?? '';
		$unplaced = '' === $saved_id ? array() : array( $saved_id => $data['saved_area'] );
		// 本文を保存できたブロックは、続きから送る対象に含めない.
		$next      = '' === $saved_id ? $position : $position + 1;
		$separator = __( ', ', 'vk-ai-connector-core' );

		/* translators: 1: position of the failed block, 2: total number of blocks. */
		$sentences = array( sprintf( __( 'Adding stopped at block %1$d of %2$d.', 'vk-ai-connector-core' ), $position, $total ) );
		if ( $added_ids ) {
			/* translators: %s: list of widget IDs. */
			$sentences[] = sprintf( __( 'These widgets were already added: %s.', 'vk-ai-connector-core' ), implode( $separator, $added_ids ) );
		}
		if ( $unplaced ) {
			/* translators: %s: list of widget IDs. */
			$sentences[] = sprintf( __( 'The content of these widgets was saved, but they are not placed in the widget area: %s.', 'vk-ai-connector-core' ), implode( $separator, array_keys( $unplaced ) ) );
			$sentences[] = __( 'Before adding them again, check Appearance > Widgets in the WordPress admin screen.', 'vk-ai-connector-core' );
			if ( $next <= $total ) {
				/* translators: %d: position of the first block that was not sent to WordPress. */
				$sentences[] = sprintf( __( 'If you continue, send only the blocks from number %d.', 'vk-ai-connector-core' ), $next );
			} else {
				$sentences[] = __( 'There are no other blocks left to send.', 'vk-ai-connector-core' );
			}
		} elseif ( $added_ids ) {
			/* translators: %d: position of the failed block. */
			$sentences[] = sprintf( __( 'Do not add them again, and send only the blocks from number %d if you retry.', 'vk-ai-connector-core' ), $next );
		} else {
			$sentences[] = __( 'No widgets were added.', 'vk-ai-connector-core' );
		}
		// 配置できなかったことだけが理由の場合は、上の文と重なるため付けない.
		if ( 'vk_ai_connector_core_widget_not_placed' !== $error->get_error_code() ) {
			/* translators: %s: error message from WordPress. */
			$sentences[] = sprintf( __( 'Reason: %s', 'vk-ai-connector-core' ), $error->get_error_message() );
		}

		return new \WP_Error(
			'vk_ai_connector_core_widget_add_incomplete',
			OauthConsentText::vk_ai_connector_core_join_sentences( $sentences ),
			array(
				'status'          => 500,
				'added_ids'       => $added_ids,
				'unplaced'        => $unplaced,
				'failed_position' => $position,
				'next_position'   => $next,
				'total'           => $total,
			)
		);
	}

	/**
	 * 存在しないエリアのエラーを返す。
	 *
	 * @return \WP_Error エラー。
	 */
	private static function area_not_found() {
		return AbilityCategory::vk_ai_connector_core_error( 'widget_area_not_found', __( 'The widget area does not exist; list the widget areas first.', 'vk-ai-connector-core' ), 404 );
	}

	/**
	 * 本体 REST API を内部で呼び、本体の権限・入力検証・保存フックを通す。
	 *
	 * 書き込みの呼び出し中は、本体が読む配置を保存値にする。
	 *
	 * @param string $method HTTP メソッド.
	 * @param string $route  ルート.
	 * @param array  $params 追加のパラメーター.
	 * @return array|\WP_Error 応答データまたはエラー。
	 */
	private static function request( $method, $route, $params = array() ) {
		$request = new \WP_REST_Request( $method, $route );
		// 生の本文と設定値は編集コンテキストでだけ返る.
		if ( 'GET' === $method ) {
			$request->set_query_params( array_merge( array( 'context' => 'edit' ), $params ) );
		} else {
			$request->set_body_params( $params );
		}
		// 本体の取得処理はグローバルの配置を保存し直すことがあるため、古い値で追加や削除が消えないように読み直す.
		wp_get_sidebars_widgets();
		// 本体は取得した配置を土台に保存するため、表示を絞るフィルターを通すと指定外のウィジェットが配置から外れる.
		$use_stored = static function () {
			$sidebars = (array) get_option( 'sidebars_widgets', array() );
			unset( $sidebars['array_version'] );
			return $sidebars;
		};
		if ( 'GET' !== $method ) {
			add_filter( 'sidebars_widgets', $use_stored, PHP_INT_MAX );
		}
		try {
			$response = rest_do_request( $request );
		} finally {
			remove_filter( 'sidebars_widgets', $use_stored, PHP_INT_MAX );
		}
		return $response->is_error() ? $response->as_error() : $response->get_data();
	}
}
