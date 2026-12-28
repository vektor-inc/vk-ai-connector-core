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
					__( 'Text changes cannot be undone because widgets have no revision history.', 'vk-ai-connector-core' ),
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
		$sidebars = self::request( 'GET', '/wp/v2/sidebars' );
		if ( is_wp_error( $sidebars ) ) {
			return $sidebars;
		}

		// 本体の一覧には使用停止中のウィジェットも含まれるため、登録済みのエリアに絞る.
		$items = array();
		foreach ( $sidebars as $sidebar ) {
			if ( ! self::is_area( $sidebar['id'] ) ) {
				continue;
			}
			$items[] = array(
				'id'           => (string) $sidebar['id'],
				'name'         => $sidebar['name'],
				'description'  => $sidebar['description'],
				'widget_count' => count( $sidebar['widgets'] ),
			);
		}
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
		$widgets = self::request( 'GET', '/wp/v2/widgets', array( 'sidebar' => $area_id ) );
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
			$widget = self::request(
				'POST',
				'/wp/v2/widgets',
				array(
					'id_base'  => 'block',
					'sidebar'  => $area_id,
					'instance' => array( 'raw' => array( 'content' => serialize_block( $block ) ) ),
				)
			);
			if ( is_wp_error( $widget ) ) {
				return self::partial_add_error( $widget, array_column( $added, 'id' ), $index + 1, count( $blocks ) );
			}
			$added[] = array(
				'id'      => $widget['id'],
				'content' => self::block_content( $widget ),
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

		$saved = self::request(
			'POST',
			'/wp/v2/widgets/' . $widget['id'],
			array( 'instance' => array( 'raw' => array( 'content' => trim( $input['content'] ) ) ) )
		);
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
		if ( self::INACTIVE_AREA === $widget['sidebar'] ) {
			return AbilityCategory::vk_ai_connector_core_error( 'inactive_widget_delete', __( 'This widget is already in Inactive Widgets, so nothing was deleted.', 'vk-ai-connector-core' ) );
		}

		// force を渡すと完全に削除されるため、引数なしで呼ぶ.
		$response = self::request( 'DELETE', '/wp/v2/widgets/' . $widget['id'] );
		if ( is_wp_error( $response ) ) {
			return $response;
		}
		if ( self::INACTIVE_AREA !== wp_find_widgets_sidebar( $widget['id'] ) ) {
			return AbilityCategory::vk_ai_connector_core_error( 'widget_not_moved', __( 'The widget was not moved to Inactive Widgets; check the widget area before trying again.', 'vk-ai-connector-core' ), 500 );
		}
		return array(
			'id'               => $widget['id'],
			'area_id'          => self::INACTIVE_AREA,
			'previous_area_id' => $widget['sidebar'],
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
	 * @param string $content ブロックマークアップ.
	 * @return array|\WP_Error ブロックの配列またはエラー。
	 */
	private static function parse_content( $content ) {
		$blocks = array();
		foreach ( parse_blocks( $content ) as $block ) {
			if ( null !== $block['blockName'] ) {
				$blocks[] = $block;
			} elseif ( '' !== trim( $block['innerHTML'] ) ) {
				return AbilityCategory::vk_ai_connector_core_error( 'not_block_markup', __( 'The content has HTML outside of blocks; send block markup only, and nothing was saved.', 'vk-ai-connector-core' ) );
			}
		}
		if ( ! $blocks ) {
			return AbilityCategory::vk_ai_connector_core_error( 'empty_widget_content', __( 'The content is empty; send at least one block, and nothing was saved.', 'vk-ai-connector-core' ) );
		}
		return $blocks;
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
	 * @param \WP_Error $error    本体 REST API のエラー.
	 * @param string[]  $added_ids 追加できたウィジェット ID.
	 * @param int       $position 失敗したブロックの位置（1 始まり）.
	 * @param int       $total    ブロックの総数.
	 * @return \WP_Error エラー。
	 */
	private static function partial_add_error( $error, $added_ids, $position, $total ) {
		/* translators: 1: position of the failed block, 2: total number of blocks. */
		$sentences = array( sprintf( __( 'Adding stopped at block %1$d of %2$d.', 'vk-ai-connector-core' ), $position, $total ) );
		if ( $added_ids ) {
			/* translators: %s: list of widget IDs. */
			$sentences[] = sprintf( __( 'These widgets were already added: %s.', 'vk-ai-connector-core' ), implode( __( ', ', 'vk-ai-connector-core' ), $added_ids ) );
			/* translators: %d: position of the failed block. */
			$sentences[] = sprintf( __( 'Do not add them again, and send only the blocks from number %d if you retry.', 'vk-ai-connector-core' ), $position );
		} else {
			$sentences[] = __( 'No widgets were added.', 'vk-ai-connector-core' );
		}
		/* translators: %s: error message from WordPress. */
		$sentences[] = sprintf( __( 'Reason: %s', 'vk-ai-connector-core' ), $error->get_error_message() );

		return new \WP_Error(
			'vk_ai_connector_core_widget_add_incomplete',
			OauthConsentText::vk_ai_connector_core_join_sentences( $sentences ),
			array(
				'status'          => 500,
				'added_ids'       => $added_ids,
				'failed_position' => $position,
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
		$response = rest_do_request( $request );
		return $response->is_error() ? $response->as_error() : $response->get_data();
	}
}
