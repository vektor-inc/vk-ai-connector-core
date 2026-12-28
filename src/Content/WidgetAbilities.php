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
		return self::with_cleaned_view(
			static function () {
				return self::collect_areas();
			}
		);
	}

	/**
	 * 本体の一覧と、数字だけの ID のエリアを合わせて返す。
	 *
	 * @return array|\WP_Error エリアの一覧またはエラー。
	 */
	private static function collect_areas() {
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
		return self::with_cleaned_view(
			static function () use ( $input ) {
				return self::collect_widgets( $input );
			}
		);
	}

	/**
	 * エリアを確かめて、ウィジェットの内容を組み立てる。
	 *
	 * @param array $input 入力.
	 * @return array|\WP_Error エリアの中身またはエラー。
	 */
	private static function collect_widgets( $input ) {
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

		return self::run_exclusively(
			static function () use ( $area_id, $blocks ) {
				return self::append_blocks( $area_id, $blocks );
			}
		);
	}

	/**
	 * 検査済みのブロックを順に追加し、最後に全部の配置を保存値で確かめる。
	 *
	 * @param string   $area_id エリア ID.
	 * @param string[] $blocks  一番外側のブロック.
	 * @return array|\WP_Error 追加したウィジェットまたはエラー。
	 */
	private static function append_blocks( $area_id, $blocks ) {
		$added       = array();
		$unconfirmed = array();
		$error       = null;
		$position    = count( $blocks );
		foreach ( $blocks as $index => $block ) {
			$widget = self::create_block_widget( $area_id, $block );
			if ( is_wp_error( $widget ) ) {
				$error    = $widget;
				$position = $index + 1;
				$data     = $widget->get_error_data();
				if ( isset( $data['unconfirmed_id'] ) ) {
					$unconfirmed[ $data['unconfirmed_id'] ] = $position;
				}
				break;
			}
			$added[] = $widget;
		}

		// 追加した全部の ID を、最後に 1 回読んだ配置と照合する.
		$sidebars = self::stored_option( 'sidebars_widgets' );
		$placed   = array();
		$unplaced = array();
		foreach ( array_column( $added, 'id' ) as $index => $id ) {
			if ( is_wp_error( $sidebars ) ) {
				$unconfirmed[ $id ] = $index + 1;
				continue;
			}
			$saved_area = self::area_of( $sidebars, $id );
			if ( $saved_area === $area_id ) {
				$placed[] = $id;
			} else {
				$unplaced[ $id ] = $saved_area;
			}
		}
		if ( $error || $unplaced || $unconfirmed ) {
			return self::partial_add_error( $error, $placed, $unplaced, $unconfirmed, $position, count( $blocks ) );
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
		return self::run_exclusively(
			static function ( $stored ) use ( $input ) {
				return self::with_cleaned_view(
					static function () use ( $input ) {
						return self::replace_block( $input );
					},
					$stored
				);
			}
		);
	}

	/**
	 * 対象と本文を確かめて、ブロックウィジェット 1 個を書き換える。
	 *
	 * @param array $input 入力.
	 * @return array|\WP_Error 保存後の内容またはエラー。
	 */
	private static function replace_block( $input ) {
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

		$content = self::update_block_content( $widget['id'], $blocks[0] );
		if ( is_wp_error( $content ) ) {
			return $content;
		}
		return array(
			'id'      => $widget['id'],
			// 配置は変えないため、取得の道具と同じエリアを返す.
			'area_id' => $widget['sidebar'],
			'content' => $content,
		);
	}

	/**
	 * ウィジェットを使用停止中のウィジェットへ移す。
	 *
	 * @param array $input 入力.
	 * @return array|\WP_Error 移動の結果またはエラー。
	 */
	public static function delete_widget( $input ) {
		return self::run_exclusively(
			static function ( $stored ) use ( $input ) {
				return self::with_cleaned_view(
					static function () use ( $input, $stored ) {
						return self::deactivate_widget( $input, $stored );
					},
					$stored
				);
			}
		);
	}

	/**
	 * 対象を使用停止中へ移し、保存値で確かめてから、以前の配置の記録を除く。
	 *
	 * @param array $input  入力.
	 * @param array $stored 削除の前の配置の保存値.
	 * @return array|\WP_Error 移動の結果またはエラー。
	 */
	private static function deactivate_widget( $input, $stored ) {
		$widget = self::find_widget( $input['widget_id'] );
		if ( is_wp_error( $widget ) ) {
			return $widget;
		}
		$previous = $widget['sidebar'];
		if ( self::INACTIVE_AREA === $previous ) {
			return AbilityCategory::vk_ai_connector_core_error( 'inactive_widget_delete', __( 'This widget is already in Inactive Widgets, so nothing was deleted.', 'vk-ai-connector-core' ) );
		}

		// 表示中の配置を先に保存するのは、以前の配置の記録から表示しているウィジェット（保存値では使用停止中か、どこにも無い）だけ.
		$non_inactive_areas = array_filter(
			self::areas_of( $stored, $widget['id'] ),
			static function ( $area_id ) {
				return self::INACTIVE_AREA !== $area_id && 0 !== strpos( $area_id, 'orphaned_widgets' );
			}
		);
		if ( ! $non_inactive_areas ) {
			$stored = self::save_shown_placement( $stored, $widget['id'] );
			if ( is_wp_error( $stored ) ) {
				return $stored;
			}
		}

		$expected = self::placement_to_save( $stored, $widget['id'], self::INACTIVE_AREA );
		$response = self::request_deactivation( $widget['id'] );
		$saved    = self::stored_option( 'sidebars_widgets' );
		if ( is_wp_error( $saved ) ) {
			return self::unknown_result_error( $widget['id'] );
		}
		// 対象が使用停止中だけに無ければ失敗にする.
		if ( array( self::INACTIVE_AREA ) !== self::areas_of( $saved, $widget['id'] ) ) {
			return is_wp_error( $response ) ? $response : self::not_moved_error();
		}
		// 保存した配置が保存しようとした配置と同じ場合だけ、記録を除いて成功にする（応答がエラーでも同じ）.
		if ( $saved !== $expected || ! self::forget_previous_placement( $widget['id'] ) ) {
			return AbilityCategory::vk_ai_connector_core_error(
				'widget_record_not_updated',
				OauthConsentText::vk_ai_connector_core_join_sentences(
					array(
						__( 'The widget was moved to Inactive Widgets.', 'vk-ai-connector-core' ),
						__( 'The record of the previous widget placement could not be updated.', 'vk-ai-connector-core' ),
						__( 'The widget may return to its previous widget area.', 'vk-ai-connector-core' ),
						__( 'Check Appearance > Widgets in the WordPress admin screen before you try again.', 'vk-ai-connector-core' ),
					)
				),
				500
			);
		}
		return array(
			'id'               => $widget['id'],
			'area_id'          => self::INACTIVE_AREA,
			'previous_area_id' => $previous,
		);
	}

	/**
	 * 削除の前に、整理した配置を保存して、保存されたことを確かめる。
	 *
	 * @param array  $stored    配置の保存値.
	 * @param string $widget_id 削除するウィジェット ID.
	 * @return array|\WP_Error 保存した配置。対象がエリアに現れないか、保存を確かめられなければエラー。
	 */
	private static function save_shown_placement( $stored, $widget_id ) {
		$next = self::placement_to_save( $stored );
		if ( ! array_filter( self::areas_of( $next, $widget_id ), array( __CLASS__, 'is_area' ) ) ) {
			return self::not_moved_error();
		}
		wp_set_sidebars_widgets( $next );
		$saved = self::stored_option( 'sidebars_widgets' );
		if ( is_wp_error( $saved ) ) {
			return self::unknown_result_error( $widget_id );
		}
		return $saved === $next ? $saved : self::not_moved_error();
	}

	/**
	 * 使用停止中へ移せなかったエラーを返す。
	 *
	 * @return \WP_Error エラー。
	 */
	private static function not_moved_error() {
		return AbilityCategory::vk_ai_connector_core_error( 'widget_not_moved', __( 'The widget was not moved to Inactive Widgets; check the widget area before trying again.', 'vk-ai-connector-core' ), 500 );
	}

	/**
	 * 本体 REST API で、ウィジェットを使用停止中へ移す。
	 *
	 * 移動を保存する値の対象が使用停止中だけに無い場合は、書き込まない。
	 * このチェックで確かめるのは、ここまでに渡された値だけ。移動の最後の結果は、呼び出し元が DB の保存値で判定する。
	 *
	 * @param string $widget_id ウィジェット ID.
	 * @return array|\WP_Error 本体の応答。
	 */
	private static function request_deactivation( $widget_id ) {
		// ほかのプラグインのフィルターを通った後の値を確かめる.
		$confirm = static function ( $value, $option, $old_value ) use ( $widget_id ) {
			if ( 'sidebars_widgets' !== $option ) {
				return $value;
			}
			$frame = self::option_writer( 'wp_set_sidebars_widgets' );
			if ( 'wp_assign_widget_to_sidebar' !== ( $frame['function'] ?? '' ) || array( $widget_id, self::INACTIVE_AREA ) !== $frame['args'] ) {
				return $value;
			}
			return is_array( $value ) && array( self::INACTIVE_AREA ) === self::areas_of( $value, $widget_id ) ? $value : $old_value;
		};

		add_filter( 'pre_update_option', $confirm, PHP_INT_MAX, 3 );
		try {
			// force を渡すと完全に削除されるため、引数なしで呼ぶ.
			return self::request(
				'DELETE',
				'/wp/v2/widgets/' . $widget_id,
				array(),
				static function ( $id, $area_id ) use ( $widget_id ) {
					return $id === $widget_id && self::INACTIVE_AREA === $area_id ? true : null;
				}
			);
		} finally {
			remove_filter( 'pre_update_option', $confirm, PHP_INT_MAX );
		}
	}

	/**
	 * テーマが持つ以前の配置の記録から、ウィジェットを除く。
	 *
	 * 本体の整理は、この記録を使って空のエリアにウィジェットを戻すことがある。
	 * 記録は別のテーマに切り替えるときに今の配置で作り直されるため、今のテーマの記録だけを変える。
	 *
	 * @param string $widget_id ウィジェット ID.
	 * @return bool 記録に残っていなければ true。読めないか、保存を確かめられなければ false。
	 */
	private static function forget_previous_placement( $widget_id ) {
		$name = 'theme_mods_' . get_option( 'stylesheet' );
		$mods = self::stored_option( $name );
		if ( is_wp_error( $mods ) ) {
			return false;
		}
		$record = $mods['sidebars_widgets']['data'] ?? null;
		if ( ! is_array( $record ) ) {
			return true;
		}
		$next = $record;
		foreach ( $next as $area_id => $widget_ids ) {
			if ( self::INACTIVE_AREA !== $area_id && is_array( $widget_ids ) && in_array( $widget_id, $widget_ids, true ) ) {
				$next[ $area_id ] = array_values( array_diff( $widget_ids, array( $widget_id ) ) );
			}
		}
		if ( $next === $record ) {
			return true;
		}

		$mods['sidebars_widgets']['data'] = $next;
		update_option( $name, $mods );
		$saved = self::stored_option( $name );
		return ! is_wp_error( $saved ) && ( $saved['sidebars_widgets']['data'] ?? null ) === $next;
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

		if ( $save['error'] ) {
			// この処理の中に残る登録を外す（本体の登録解除の関数は、同じ種類の保存処理まで外す）.
			unset( $wp_registered_widgets[ $save['id'] ] );
			return $save['error'];
		}
		$response = $save['response'];
		$id       = is_wp_error( $response ) ? $save['id'] : $response['id'];
		if ( '' === $id ) {
			return is_wp_error( $response ) ? $response : self::not_saved_error( true );
		}
		$stored = self::stored_content( $id );
		if ( is_wp_error( $stored ) ) {
			return self::unknown_result_error( $id );
		}
		if ( null === $stored ) {
			unset( $wp_registered_widgets[ $id ] );
			return is_wp_error( $response ) ? $response : self::not_saved_error( true );
		}

		// 本文と配置の両方が保存されていれば成功とする（表示だけ絞るフィルターは見ない）.
		$saved_area = self::stored_area( $id );
		if ( is_wp_error( $saved_area ) ) {
			return self::unknown_result_error( $id );
		}
		if ( $saved_area === $area_id ) {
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
				'saved_area' => $saved_area,
			)
		);
	}

	/**
	 * ブロックウィジェットの本文を書き換え、保存されたことを確かめる。
	 *
	 * @param string $widget_id ウィジェット ID.
	 * @param string $content   ブロックマークアップ.
	 * @return string|\WP_Error 保存後の本文またはエラー。
	 */
	private static function update_block_content( $widget_id, $content ) {
		// 前後の本文は、同じ保存値の読み方で比べる。直前に読めなければ保存しない.
		$before = self::stored_content( $widget_id );
		if ( is_wp_error( $before ) ) {
			return $before;
		}
		$save = self::save_block( '/wp/v2/widgets/' . $widget_id, array( 'instance' => array( 'raw' => array( 'content' => $content ) ) ), $widget_id );
		if ( $save['error'] ) {
			return $save['error'];
		}
		$response = $save['response'];
		$stored   = self::stored_content( $widget_id );
		if ( is_wp_error( $stored ) ) {
			return self::unknown_result_error( $widget_id );
		}
		// 同じ内容の再送と区別するため、変わるはずの本文が前のままの場合だけを失敗にする.
		$saved = null !== $stored && ( $stored !== $before || ( $save['expected'] ?? $content ) === $before );
		if ( is_wp_error( $response ) ) {
			// 本体が本文を保存しようとした後のエラーで、保存できていれば成功にする.
			return $saved && null !== $save['expected'] ? $stored : $response;
		}
		return $saved ? $stored : self::not_saved_error( false );
	}

	/**
	 * 本体 REST API で保存する間だけ、保存する値を確かめる。
	 *
	 * 旧形式のウィジェットを含むブロックは、参照先を含めて保存しない。
	 * 本体は設定値の全体を書き戻すため、保存値を土台にする。
	 * 追加では、本文が保存されなかったウィジェットを配置にも書き込まない。
	 *
	 * @param string $route     ルート.
	 * @param array  $params    パラメーター.
	 * @param string $widget_id 書き換える対象の ID。追加では空.
	 * @return array 本体の応答（response）、対象の ID（id）、本体が保存しようとした本文（expected）と入力（input）、確認を通った設定（accepted）、保存を止めた場合のエラー（error）。
	 */
	private static function save_block( $route, $params, $widget_id = '' ) {
		$save       = array(
			'id'       => $widget_id,
			'input'    => null,
			'expected' => null,
			'accepted' => null,
			'error'    => null,
		);
		$creating   = isset( $params['id_base'] );
		$dispatched = false;

		// 追加する ID は本体が決めるため、呼び出しが始まって最初の保存を対象にする.
		$start = static function ( $response ) use ( &$dispatched ) {
			$dispatched = true;
			return $response;
		};
		// ほかのプラグインが変える前の、本体が保存しようとした本文を控える.
		$remember = static function ( $instance, $new_instance, $old_instance, $widget ) use ( &$save, &$dispatched, $creating ) {
			if ( 'block' !== $widget->id_base ) {
				return $instance;
			}
			$id = $widget->id_base . '-' . $widget->number;
			if ( $creating && $dispatched && '' === $save['id'] ) {
				$save['id'] = $id;
			}
			if ( null === $save['input'] && $id === $save['id'] ) {
				$save['input']    = $new_instance;
				$save['expected'] = $instance['content'] ?? null;
			}
			return $instance;
		};
		// ほかのプラグインが変えた後の最終値を確かめる。フックの中の別の保存で番号が変わるため、入力で対象を見分ける.
		$check         = static function ( $instance, $new_instance, $old_instance, $widget ) use ( &$save, $creating ) {
			if ( 'block' !== $widget->id_base || $new_instance !== $save['input'] ) {
				return $instance;
			}
			if ( ! isset( $instance['content'] ) ) {
				$save['error'] = self::not_saved_error( $creating );
				return false;
			}
			if ( self::has_legacy_block( (string) $instance['content'] ) ) {
				$save['error'] = self::legacy_block_error();
				return false;
			}
			$save['accepted'] = $instance;
			return $instance;
		};
		$keep_settings = static function ( $value, $old_value ) use ( &$save ) {
			// ほかの処理による書き込みは変えない.
			if ( 'update_callback' !== ( self::option_writer( 'save_settings' )['function'] ?? '' ) ) {
				return $value;
			}
			$stored = self::stored_option( 'widget_block' );
			if ( is_wp_error( $stored ) ) {
				$save['error'] = $stored;
				return $old_value;
			}
			return self::settings_from_stored( $stored, $value, $old_value, $save );
		};
		// 追加で配置を書き換えてよいのは、作った 1 個を指定のエリアに置く操作だけ。本文が無ければ置かない.
		$is_target = static function ( $id, $area_id ) use ( &$save, $creating, $params ) {
			if ( ! $creating || $id !== $save['id'] || $area_id !== $params['sidebar'] ) {
				return null;
			}
			return is_string( self::stored_content( $id ) );
		};

		add_filter( 'rest_request_before_callbacks', $start, PHP_INT_MAX );
		add_filter( 'widget_update_callback', $remember, PHP_INT_MIN, 4 );
		add_filter( 'widget_update_callback', $check, PHP_INT_MAX, 4 );
		// ほかのプラグインが保存を拒否できるように、差し替えは最初に行う.
		add_filter( 'pre_update_option_widget_block', $keep_settings, PHP_INT_MIN, 2 );
		try {
			$save['response'] = self::request( 'POST', $route, $params, $is_target );
		} finally {
			remove_filter( 'rest_request_before_callbacks', $start, PHP_INT_MAX );
			remove_filter( 'widget_update_callback', $remember, PHP_INT_MIN );
			remove_filter( 'widget_update_callback', $check, PHP_INT_MAX );
			remove_filter( 'pre_update_option_widget_block', $keep_settings, PHP_INT_MIN );
		}
		return $save;
	}

	/**
	 * 本体が保存しようとした設定値を、保存値を土台にして組み立て直す。
	 *
	 * 対象を確認した後の保存は対象の 1 個だけを、それ以外の保存は本体が変えた分だけを反映する。
	 *
	 * @param array $stored    保存値.
	 * @param array $value     本体が保存しようとした値.
	 * @param mixed $old_value 本体が読み取った現在の値.
	 * @param array $save      save_block() が控えた対象の情報.
	 * @return array 保存する値。
	 */
	private static function settings_from_stored( $stored, $value, $old_value, $save ) {
		$old    = (array) $old_value;
		$target = null === $save['accepted'] ? null : wp_parse_widget_id( $save['id'] )['number'];
		foreach ( null === $target ? array_keys( $value + $old ) : array( $target ) as $number ) {
			if ( ! array_key_exists( $number, $value ) ) {
				// 対象を決めていない保存で無くなった分は、削除として反映する.
				if ( null === $target ) {
					unset( $stored[ $number ] );
				}
				continue;
			}
			// 読み取った値のままの分は、表示用に変わった値を書き戻さないように保存値を残す.
			$changed = ! array_key_exists( $number, $old ) || $old[ $number ] !== $value[ $number ];
			if ( $changed || ( null !== $target && $save['accepted'] === $value[ $number ] ) ) {
				$stored[ $number ] = $value[ $number ];
			}
		}
		$stored['_multiwidget'] = 1;
		return $stored;
	}

	/**
	 * 保存されている配置で、ウィジェットが置かれているエリアを返す。
	 *
	 * @param string $widget_id ウィジェット ID.
	 * @return string|\WP_Error エリア ID。どこにも置かれていなければ空。読めなければエラー。
	 */
	private static function stored_area( $widget_id ) {
		$sidebars = self::stored_option( 'sidebars_widgets' );
		return is_wp_error( $sidebars ) ? $sidebars : self::area_of( $sidebars, $widget_id );
	}

	/**
	 * 配置の中で、ウィジェットが置かれているエリアを返す。
	 *
	 * @param array  $sidebars  配置.
	 * @param string $widget_id ウィジェット ID.
	 * @return string エリア ID。どこにも置かれていなければ空。
	 */
	private static function area_of( $sidebars, $widget_id ) {
		return self::areas_of( $sidebars, $widget_id )[0] ?? '';
	}

	/**
	 * 配置の中で、ウィジェットが置かれているすべてのエリアを返す。
	 *
	 * @param array  $sidebars  配置.
	 * @param string $widget_id ウィジェット ID.
	 * @return string[] エリア ID。どこにも置かれていなければ空。
	 */
	private static function areas_of( $sidebars, $widget_id ) {
		$areas = array();
		foreach ( $sidebars as $area_id => $widget_ids ) {
			if ( is_array( $widget_ids ) && in_array( $widget_id, $widget_ids, true ) ) {
				$areas[] = (string) $area_id;
			}
		}
		return $areas;
	}

	/**
	 * 保存されているブロックウィジェットの本文を返す。
	 *
	 * @param string $widget_id ウィジェット ID.
	 * @return string|null|\WP_Error 本文。設定が保存されていなければ null。読めなければエラー。
	 */
	private static function stored_content( $widget_id ) {
		$parsed    = wp_parse_widget_id( $widget_id );
		$instances = self::stored_option( 'widget_block' );
		if ( is_wp_error( $instances ) ) {
			return $instances;
		}
		return $instances[ $parsed['number'] ]['content'] ?? null;
	}

	/**
	 * オプションの保存値を、フィルターとキャッシュを通さずに DB から読む。
	 *
	 * @param string $name オプション名.
	 * @return array|\WP_Error 保存値。行が無ければ空の配列。読めないか配列でなければエラー。
	 */
	private static function stored_option( $name ) {
		global $wpdb;

		$suppress = $wpdb->suppress_errors();
		$count    = $wpdb->query( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s LIMIT 1", $name ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- 保存値そのものを確かめるため.
		$wpdb->suppress_errors( $suppress );
		// 接続できない場合は last_error が空のことがあるため、戻り値で判定する（失敗時は前の結果が残る）.
		if ( false !== $count ) {
			$value = $count ? maybe_unserialize( $wpdb->last_result[0]->option_value ) : array();
			if ( is_array( $value ) ) {
				return $value;
			}
		}
		return self::nothing_saved_error( 'widgets_unreadable', __( 'The saved widget data could not be read.', 'vk-ai-connector-core' ), 500 );
	}

	/**
	 * 理由の文に「何も保存していません」を続けたエラーを返す。
	 *
	 * @param string $code   エラーコード.
	 * @param string $reason 理由の文.
	 * @param int    $status HTTP ステータス.
	 * @return \WP_Error エラー。データの reason に理由の文だけを持つ。
	 */
	private static function nothing_saved_error( $code, $reason, $status = 400 ) {
		return new \WP_Error(
			'vk_ai_connector_core_' . $code,
			OauthConsentText::vk_ai_connector_core_join_sentences(
				array( $reason, __( 'Nothing was saved.', 'vk-ai-connector-core' ) )
			),
			array(
				'status' => $status,
				'reason' => $reason,
			)
		);
	}

	/**
	 * 保存した後に読み取れず、結果を確かめられなかったエラーを返す。
	 *
	 * @param string $widget_id 書き込みを試みたウィジェット ID.
	 * @return \WP_Error エラー。データの unconfirmed_id に ID を持つ。
	 */
	private static function unknown_result_error( $widget_id ) {
		return new \WP_Error(
			'vk_ai_connector_core_widget_result_unknown',
			OauthConsentText::vk_ai_connector_core_join_sentences(
				array(
					/* translators: %s: widget ID. */
					sprintf( __( 'Whether the change to the widget %s was saved could not be checked.', 'vk-ai-connector-core' ), $widget_id ),
					__( 'Check Appearance > Widgets in the WordPress admin screen before you try again.', 'vk-ai-connector-core' ),
				)
			),
			array(
				'status'         => 500,
				'unconfirmed_id' => $widget_id,
			)
		);
	}

	/**
	 * ウィジェットの変更を、サイト単位で 1 件ずつ、最新の状態から行う。
	 *
	 * @param callable $operation 変更の処理。引数に、ロックを取った後の配置の保存値を受け取る.
	 * @return array|\WP_Error 処理の結果またはエラー。
	 */
	private static function run_exclusively( $operation ) {
		global $wpdb;

		// 排他と読み取りが別の DB サーバーに分かれないように、先に書き込み先へ固定する.
		self::read_from_write_server();
		// ロック名は DB サーバー全体で共有されるため、DB とサイトのテーブルを含める.
		$lock = NamedLock::acquire( 'vkac_' . md5( $wpdb->dbname . ':' . $wpdb->options . ':widgets' ) );
		if ( false === $lock ) {
			return AbilityCategory::vk_ai_connector_core_error(
				'widgets_locked',
				OauthConsentText::vk_ai_connector_core_join_sentences(
					array(
						__( 'Another request is changing the widgets of this site.', 'vk-ai-connector-core' ),
						__( 'Nothing was saved.', 'vk-ai-connector-core' ),
						__( 'Wait a moment, then try again.', 'vk-ai-connector-core' ),
					)
				),
				409
			);
		}
		if ( null === $lock ) {
			return AbilityCategory::vk_ai_connector_core_error(
				'widgets_lock_failed',
				OauthConsentText::vk_ai_connector_core_join_sentences(
					array(
						__( 'The lock for changing widgets could not be taken on the database.', 'vk-ai-connector-core' ),
						__( 'Nothing was saved.', 'vk-ai-connector-core' ),
						__( 'Ask the site administrator to check the database.', 'vk-ai-connector-core' ),
					)
				),
				500
			);
		}
		try {
			$prepared = self::prepare_saved_state();
			return is_wp_error( $prepared ) ? $prepared : $operation( $prepared );
		} finally {
			NamedLock::release( $lock );
		}
	}

	/**
	 * 読み取りを複製の DB へ振り分ける構成では、書き込み先から読むように固定する。
	 *
	 * HyperDB と LudicrousDB が持つ方法を使う。標準の wpdb では何もしない。
	 *
	 * @return void
	 */
	private static function read_from_write_server() {
		global $wpdb;

		// LudicrousDB の新しい名前を先に使う.
		foreach ( array( 'send_reads_to_primaries', 'send_reads_to_masters' ) as $method ) {
			if ( is_callable( array( $wpdb, $method ) ) ) {
				$wpdb->$method();
				return;
			}
		}
	}

	/**
	 * 排他を取る前に読み込んだ値を捨て、変更の土台になる状態を整える。
	 *
	 * 失敗する操作で配置が変わらないように、ここでは何も保存しない。
	 *
	 * @return array|\WP_Error 整えば配置の保存値。保存値が読めなければエラー。
	 */
	private static function prepare_saved_state() {
		global $wp_widget_factory, $_wp_sidebars_widgets;

		$keys = array( 'alloptions', 'notoptions', 'sidebars_widgets', 'theme_mods_' . get_option( 'stylesheet' ) );
		foreach ( array_merge( $keys, wp_list_pluck( $wp_widget_factory->widgets, 'option_name' ) ) as $key ) {
			wp_cache_delete( $key, 'options' );
		}
		$_wp_sidebars_widgets = null; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- 本体が持つ読み込み済みの配置を捨てる.

		$registered = self::register_stored_widgets();
		if ( is_wp_error( $registered ) ) {
			return $registered;
		}
		// 配置を読めない場合は、何も変える前に中止する.
		return self::stored_option( 'sidebars_widgets' );
	}

	/**
	 * 保存されていて未登録のウィジェットを登録する。
	 *
	 * 採番と配置の整理は登録状態を使うため、古いままだと ID の重複や配置の欠落が起きる。
	 *
	 * @return true|\WP_Error 登録できれば true。設定値が読めなければエラー。
	 */
	private static function register_stored_widgets() {
		global $wp_widget_factory, $wp_registered_widgets;

		foreach ( $wp_widget_factory->widgets as $widget ) {
			$instances = self::stored_option( $widget->option_name );
			if ( is_wp_error( $instances ) ) {
				return $instances;
			}
			foreach ( array_keys( $instances ) as $number ) {
				if ( is_int( $number ) && ! isset( $wp_registered_widgets[ $widget->id_base . '-' . $number ] ) ) {
					$widget->_set( $number );
					$widget->_register_one( $number );
				}
			}
		}
		return true;
	}

	/**
	 * 本体の配置の整理が保存する値を、保存せずに組み立てる。
	 *
	 * 本体の retrieve_widgets() と同じ手順を、グローバルの配置を使わずに指定の値へ適用する。
	 *
	 * @param array $sidebars 配置（array_version を除く）.
	 * @return array 整理後の配置。本体が保存しない場合は、指定の値のまま。
	 */
	private static function cleaned_placement( $sidebars ) {
		global $wp_registered_sidebars, $wp_registered_widgets;

		// 以前の配置の記録が無く、エリアの顔ぶれが登録と同じなら、本体は保存しない.
		if ( ! is_array( get_theme_mod( 'sidebars_widgets' ) ) ) {
			$areas      = array_keys( $sidebars );
			$registered = array_keys( $wp_registered_sidebars );
			sort( $areas );
			sort( $registered );
			if ( ! $sidebars || $areas === $registered ) {
				return $sidebars;
			}
		}

		$widget_ids = array_keys( $wp_registered_widgets );
		$sidebars   = wp_map_sidebars_widgets( _wp_remove_unregistered_widgets( $sidebars, $widget_ids ) );
		foreach ( $sidebars as $area_id => $ids ) {
			if ( ! is_array( $ids ) ) {
				$sidebars[ $area_id ] = array();
			}
		}

		// どのエリアにも無いウィジェットは、使用停止中へ移す（番号が 1 以下の初期登録は除く）.
		$lost = array_diff( $widget_ids, array_merge( ...array_values( $sidebars ) ) );
		foreach ( $lost as $key => $widget_id ) {
			$number = preg_replace( '/.+?-([0-9]+)$/', '$1', $widget_id );
			if ( is_numeric( $number ) && (int) $number < 2 ) {
				unset( $lost[ $key ] );
			}
		}
		$sidebars[ self::INACTIVE_AREA ] = array_merge( $lost, (array) $sidebars[ self::INACTIVE_AREA ] );
		return $sidebars;
	}

	/**
	 * 道具の処理の間だけ、配置の整理をメモリの中で反映して見せる。
	 *
	 * 取得・書き換え・削除で、対象を同じ配置から探すために共有する。
	 * 保存値の読み取りの絞り込みは、整理の後にも効かせる。
	 *
	 * @param callable   $operation 道具の処理.
	 * @param array|null $stored    読み取り済みの配置の保存値。null なら読む.
	 * @return mixed 処理の結果。保存値が読めなければ処理を呼ばずにエラー。
	 */
	private static function with_cleaned_view( $operation, $stored = null ) {
		$stored = $stored ?? self::stored_option( 'sidebars_widgets' );
		if ( is_wp_error( $stored ) ) {
			return $stored;
		}
		$placed  = self::placed_ids( $stored );
		$running = false;
		$view    = static function ( $sidebars ) use ( &$running, $placed ) {
			// 整理の中のフックから読み直された場合は、そのまま返す.
			if ( $running || ! is_array( $sidebars ) ) {
				return $sidebars;
			}
			$running = true;
			try {
				$cleaned = self::cleaned_placement( $sidebars );
				$hidden  = array_diff( $placed, self::placed_ids( $sidebars ) );
				if ( $hidden ) {
					foreach ( $cleaned as $area_id => $widget_ids ) {
						if ( is_array( $widget_ids ) ) {
							$cleaned[ $area_id ] = array_values( array_diff( $widget_ids, $hidden ) );
						}
					}
				}
				return $cleaned;
			} finally {
				$running = false;
			}
		};

		// ほかのプラグインの絞り込みは、整理した値に対して働かせる.
		add_filter( 'sidebars_widgets', $view, PHP_INT_MIN );
		try {
			return $operation();
		} finally {
			remove_filter( 'sidebars_widgets', $view, PHP_INT_MIN );
		}
	}

	/**
	 * 配置のどこかのエリアにある ID を返す。
	 *
	 * @param array $sidebars 配置.
	 * @return array ウィジェット ID.
	 */
	private static function placed_ids( $sidebars ) {
		return array_merge( array(), ...array_values( array_filter( $sidebars, 'is_array' ) ) );
	}

	/**
	 * 保存中のオプションについて、指定の保存関数を呼んだ処理を返す。
	 *
	 * 保存のフックの中で行われた別の書き込みを取り違えないように、一番内側の update_option() だけを見る。
	 *
	 * @param string $saver update_option() を呼ぶ保存関数の名前.
	 * @return array 呼び出し元のフレーム。指定の保存関数からの書き込みでなければ空の配列。
	 */
	private static function option_writer( $saver ) {
		$frames = debug_backtrace( 0, 12 ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_debug_backtrace -- 呼び出し元と引数の確認に使う.
		foreach ( $frames as $index => $frame ) {
			if ( 'update_option' === $frame['function'] ) {
				return ( $frames[ $index + 1 ]['function'] ?? '' ) === $saver ? ( $frames[ $index + 2 ] ?? array() ) : array();
			}
		}
		return array();
	}

	/**
	 * 対象の移動を保存するときの配置を、保存値を土台にして組み立てる。
	 *
	 * 本体は表示用に絞られることがある値を土台に配置の全体を保存するため、保存値の整理と対象の移動だけを適用する。
	 * 整理は別に保存せず、この書き込みに含める。
	 *
	 * @param mixed    $value     本体が保存しようとした配置.
	 * @param mixed    $old_value 本体が読み取った現在の配置.
	 * @param callable $is_target ID と移動先を受け取り、対象でなければ null、保存してよければ true を返す処理.
	 * @return mixed 保存する配置。保存してはいけない場合は現在の配置。
	 */
	private static function placement_from_stored( $value, $old_value, $is_target ) {
		$frame = self::option_writer( 'wp_set_sidebars_widgets' );
		if ( 'wp_assign_widget_to_sidebar' !== ( $frame['function'] ?? '' ) ) {
			return $value;
		}
		list( $widget_id, $area_id ) = $frame['args'];

		$allowed = $is_target( $widget_id, $area_id );
		if ( null === $allowed ) {
			return $value;
		}
		$stored = $allowed ? self::stored_option( 'sidebars_widgets' ) : null;
		if ( ! is_array( $stored ) ) {
			return $old_value;
		}
		return self::placement_to_save( $stored, $widget_id, $area_id );
	}

	/**
	 * 保存値を整理して、保存する配置を組み立てる。
	 *
	 * @param array  $stored    配置の保存値.
	 * @param string $widget_id 移すウィジェット ID。移さなければ空.
	 * @param string $area_id   移動先のエリア ID.
	 * @return array 保存する配置。
	 */
	private static function placement_to_save( $stored, $widget_id = '', $area_id = '' ) {
		unset( $stored['array_version'] );
		$next = self::cleaned_placement( $stored );
		if ( '' !== $widget_id ) {
			$next = self::moved_placement( $next, $widget_id, $area_id );
		}
		$next['array_version'] = 3;
		return $next;
	}

	/**
	 * 配置の中の 1 個だけを、指定のエリアの末尾へ移す。
	 *
	 * @param array  $sidebars  配置.
	 * @param string $widget_id ウィジェット ID.
	 * @param string $area_id   移動先のエリア ID.
	 * @return array 移動後の配置。
	 */
	private static function moved_placement( $sidebars, $widget_id, $area_id ) {
		foreach ( $sidebars as $id => $widget_ids ) {
			if ( is_array( $widget_ids ) && in_array( $widget_id, $widget_ids, true ) ) {
				$sidebars[ $id ] = array_values( array_diff( $widget_ids, array( $widget_id ) ) );
			}
		}
		$sidebars[ $area_id ][] = $widget_id;
		return $sidebars;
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
		return self::nothing_saved_error( 'legacy_widget_block', __( 'Blocks that contain a legacy widget cannot be saved.', 'vk-ai-connector-core' ) );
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
	 * 追加が途中で止まったか、配置や結果を確かめられなかったことを、AI が続きから判断できるエラーにする。
	 *
	 * @param \WP_Error|null        $error       追加が止まった原因。最後まで送った場合は null.
	 * @param string[]              $added_ids   追加できたウィジェット ID.
	 * @param array<string, string> $unplaced    本文は保存したが指定のエリアに無い ID と、その配置先.
	 * @param array<string, int>    $unconfirmed 保存できたかを確かめられない ID と、ブロックの位置.
	 * @param int                   $position    失敗したブロックの位置（1 始まり）。失敗が無ければ総数.
	 * @param int                   $total       ブロックの総数.
	 * @return \WP_Error エラー。
	 */
	private static function partial_add_error( $error, $added_ids, $unplaced, $unconfirmed, $position, $total ) {
		// 失敗したブロックの本文だけが保存された場合も、配置できなかった分に含める.
		$data     = $error ? $error->get_error_data() : array();
		$saved_id = $data['saved_id'] ?? '';
		if ( '' !== $saved_id ) {
			$unplaced[ $saved_id ] = $data['saved_area'];
		}
		// 本文を保存できたブロックと、結果を確かめられないブロックは、続きから送る対象に含めない.
		$sent      = '' !== $saved_id || isset( $data['unconfirmed_id'] );
		$next      = $error && ! $sent ? $position : $position + 1;
		$separator = __( ', ', 'vk-ai-connector-core' );

		$sentences = array();
		if ( $error ) {
			/* translators: 1: position of the failed block, 2: total number of blocks. */
			$sentences[] = sprintf( __( 'Adding stopped at block %1$d of %2$d.', 'vk-ai-connector-core' ), $position, $total );
		}
		if ( $added_ids ) {
			/* translators: %s: list of widget IDs. */
			$sentences[] = sprintf( __( 'These widgets were already added: %s.', 'vk-ai-connector-core' ), implode( $separator, $added_ids ) );
		}
		if ( $unplaced ) {
			/* translators: %s: list of widget IDs. */
			$sentences[] = sprintf( __( 'The content of these widgets was saved, but they are not placed in the widget area: %s.', 'vk-ai-connector-core' ), implode( $separator, array_keys( $unplaced ) ) );
			$sentences[] = __( 'Before adding them again, check Appearance > Widgets in the WordPress admin screen.', 'vk-ai-connector-core' );
		}
		if ( $unconfirmed ) {
			/* translators: %s: list of widget IDs. */
			$sentences[] = sprintf( __( 'Whether these widgets were saved could not be checked: %s.', 'vk-ai-connector-core' ), implode( $separator, array_keys( $unconfirmed ) ) );
			$sentences[] = __( 'Check Appearance > Widgets in the WordPress admin screen before you try again.', 'vk-ai-connector-core' );
		}
		if ( $unplaced || $unconfirmed ) {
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
		$explained = array( 'vk_ai_connector_core_widget_not_placed', 'vk_ai_connector_core_widget_result_unknown' );
		if ( $error && ! in_array( $error->get_error_code(), $explained, true ) ) {
			// 追加済みの分がある場合に「何も保存していません」と続かないように、理由の文だけを使う.
			$reason = $data['reason'] ?? $error->get_error_message();
			/* translators: %s: error message from WordPress. */
			$sentences[] = sprintf( __( 'Reason: %s', 'vk-ai-connector-core' ), $reason );
		}

		return new \WP_Error(
			'vk_ai_connector_core_widget_add_incomplete',
			OauthConsentText::vk_ai_connector_core_join_sentences( $sentences ),
			array(
				'status'          => 500,
				'added_ids'       => $added_ids,
				'unplaced'        => $unplaced,
				'unconfirmed'     => $unconfirmed,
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
	 * 呼び出し中は本体の配置の整理を保存させず、対象の移動は保存値を土台にする。読み取りの値は変えない。
	 *
	 * @param string        $method    HTTP メソッド.
	 * @param string        $route     ルート.
	 * @param array         $params    追加のパラメーター.
	 * @param callable|null $is_target 対象の移動かを判定する処理。移動を伴わなければ null.
	 * @return array|\WP_Error 応答データまたはエラー。
	 */
	private static function request( $method, $route, $params = array(), $is_target = null ) {
		$request = new \WP_REST_Request( $method, $route );
		// 生の本文と設定値は編集コンテキストでだけ返る.
		if ( 'GET' === $method ) {
			$request->set_query_params( array_merge( array( 'context' => 'edit' ), $params ) );
		} else {
			$request->set_body_params( $params );
		}
		// 本体の取得処理はグローバルの配置を保存し直すことがあるため、古い値で追加や削除が消えないように読み直す.
		wp_get_sidebars_widgets();
		// 本体の整理は単独では保存させない（追加と削除は、移動の保存に含める）.
		$skip_cleanup = static function ( $value, $old_value ) {
			return 'retrieve_widgets' === ( self::option_writer( 'wp_set_sidebars_widgets' )['function'] ?? '' ) ? $old_value : $value;
		};
		// ほかのプラグインが保存を拒否できるように、移動の組み立て直しは最初に行う.
		$move = static function ( $value, $old_value ) use ( $is_target ) {
			return $is_target ? self::placement_from_stored( $value, $old_value, $is_target ) : $value;
		};
		add_filter( 'pre_update_option_sidebars_widgets', $move, PHP_INT_MIN, 2 );
		add_filter( 'pre_update_option_sidebars_widgets', $skip_cleanup, PHP_INT_MAX, 2 );
		try {
			$response = rest_do_request( $request );
		} finally {
			remove_filter( 'pre_update_option_sidebars_widgets', $move, PHP_INT_MIN );
			remove_filter( 'pre_update_option_sidebars_widgets', $skip_cleanup, PHP_INT_MAX );
		}
		return $response->is_error() ? $response->as_error() : $response->get_data();
	}
}
