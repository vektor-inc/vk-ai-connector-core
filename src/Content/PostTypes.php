<?php
/**
 * AI が扱える投稿タイプの判定と、投稿タイプ・分類の一覧を返す道具（Ability）.
 *
 * @package vk-ai-connector-core
 */

namespace VektorInc\AiConnectorCore\Content;

/**
 * 内部用の機能クラス。
 *
 * @internal
 */
class PostTypes {
	/**
	 * 道具の名前（投稿タイプと分類の一覧）.
	 */
	public const VK_AI_CONNECTOR_CORE_LIST_POST_TYPES_ABILITY = 'vk-ai-connector-core/list-post-types';

	/**
	 * 分類ごとに返す項目数の既定の上限.
	 */
	public const VK_AI_CONNECTOR_CORE_DEFAULT_TERMS_LIMIT = 100;

	/**
	 * AI が扱える投稿タイプの名前の一覧を返す.
	 *
	 * 公開されていて、REST に出ていて、本文エディターを使う投稿タイプ（attachment を除く）が対象。
	 * フィルター vk_ai_connector_core_allowed_post_types で変えられる。ただしパターン（wp_block）は加えられない.
	 *
	 * @return string[] 投稿タイプの名前の一覧.
	 * @internal
	 */
	public static function vk_ai_connector_core_get_allowed_post_types() {
		$post_types = get_post_types(
			array(
				'public'       => true,
				'show_in_rest' => true,
			)
		);

		// 添付ファイルと、本文エディターを使わないものを除く.
		$allowed = array();
		foreach ( $post_types as $post_type ) {
			if ( 'attachment' === $post_type || ! post_type_supports( $post_type, 'editor' ) ) {
				continue;
			}
			$allowed[] = $post_type;
		}

		/**
		 * AI が扱える投稿タイプを変更する.
		 *
		 * @param string[] $allowed 投稿タイプの名前の一覧.
		 */
		$allowed = apply_filters( 'vk_ai_connector_core_allowed_post_types', $allowed );

		// フィルターの結果から、実在するものだけを残す。パターンは専用の道具と許可項目で扱うため除く.
		return array_values( array_filter( array_diff( (array) $allowed, array( 'wp_block' ) ), 'post_type_exists' ) );
	}

	/**
	 * 投稿タイプが AI の扱える対象かを返す.
	 *
	 * @param string $post_type 投稿タイプの名前.
	 * @return bool 対象なら true.
	 * @internal
	 */
	public static function vk_ai_connector_core_is_allowed_post_type( $post_type ) {
		return is_string( $post_type ) && in_array( $post_type, self::vk_ai_connector_core_get_allowed_post_types(), true );
	}

	/**
	 * 現在のユーザーの役割を、エラーメッセージ用の文字列にする.
	 *
	 * @return string 役割をカンマ区切りにした文字列。無ければ none.
	 * @internal
	 */
	public static function vk_ai_connector_core_get_current_roles_label() {
		$user = wp_get_current_user();
		if ( ! $user->exists() || empty( $user->roles ) ) {
			return 'none';
		}
		return implode( ', ', $user->roles );
	}

	/**
	 * 投稿タイプの一覧を返す道具を登録する.
	 *
	 * @return void
	 * @internal
	 */
	public static function vk_ai_connector_core_register_list_post_types_ability() {
		\VektorInc\AiConnectorCore\Mcp\AbilityCategory::vk_ai_connector_core_register_ability(
			self::VK_AI_CONNECTOR_CORE_LIST_POST_TYPES_ABILITY,
			array(
				'label'               => __( 'List post types', 'vk-ai-connector-core' ),
				'description'         => implode(
					' ',
					array(
						__( 'Lists the post types the connected user can create, with the taxonomies (such as categories) usable on each and their terms (ID, name, slug, parent ID).', 'vk-ai-connector-core' ),
						__( 'Read-only: it changes nothing; use create-term to create missing terms.', 'vk-ai-connector-core' ),
						__( 'Call this first to learn the valid post_type values and the term IDs to pass as "terms" to create-draft or update-post.', 'vk-ai-connector-core' ),
						__( 'A taxonomy with many terms is cut off at max_terms_per_taxonomy and marked truncated.', 'vk-ai-connector-core' ),
					)
				),
				'input_schema'        => array(
					'type'                 => 'object',
					'default'              => array(),
					'additionalProperties' => false,
					'properties'           => array(
						'max_terms_per_taxonomy' => array(
							'type'        => 'integer',
							'minimum'     => 1,
							'maximum'     => 500,
							'default'     => self::VK_AI_CONNECTOR_CORE_DEFAULT_TERMS_LIMIT,
							'description' => 'Maximum number of terms returned per taxonomy.',
						),
					),
				),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array(
						'post_types' => array(
							'type'        => 'array',
							'description' => 'Post types the connected user can create.',
							'items'       => array( 'type' => 'object' ),
						),
					),
				),
				'execute_callback'    => array( self::class, 'vk_ai_connector_core_list_post_types' ),
				'permission_callback' => array( self::class, 'vk_ai_connector_core_can_list_post_types' ),
				'meta'                => array(
					'annotations' => array(
						'readonly'    => true,
						'destructive' => false,
						'idempotent'  => true,
					),
				),
			)
		);
	}

	/**
	 * 投稿タイプの一覧を返してよいユーザーかを返す.
	 *
	 * @return true|\WP_Error 作成できる投稿タイプが1つでもあれば true。無ければエラー.
	 * @internal
	 */
	public static function vk_ai_connector_core_can_list_post_types() {
		foreach ( self::vk_ai_connector_core_get_allowed_post_types() as $post_type ) {
			$post_type_object = get_post_type_object( $post_type );
			if ( $post_type_object && current_user_can( $post_type_object->cap->create_posts ) ) {
				return true;
			}
		}
		return \VektorInc\AiConnectorCore\Mcp\AbilityCategory::vk_ai_connector_core_error(
			'forbidden',
			sprintf(
			/* translators: %s: comma-separated role names of the connected user. */
				__( 'The connected user (roles: %s) cannot create posts of any type, so there is nothing to list. Connect with a user whose role can create posts, such as Author or Editor.', 'vk-ai-connector-core' ),
				self::vk_ai_connector_core_get_current_roles_label()
			),
			403
		);
	}

	/**
	 * ユーザーが作成できる投稿タイプと、使える分類・項目を返す.
	 *
	 * @param array<string, mixed>|null $input max_terms_per_taxonomy（分類ごとの項目数の上限）を含む入力.
	 * @return array{post_types: array<int, array<string, mixed>>} 投稿タイプの一覧.
	 * @internal
	 */
	public static function vk_ai_connector_core_list_post_types( $input = null ) {
		$limit = isset( $input['max_terms_per_taxonomy'] ) ? (int) $input['max_terms_per_taxonomy'] : self::VK_AI_CONNECTOR_CORE_DEFAULT_TERMS_LIMIT;

		$result = array();
		foreach ( self::vk_ai_connector_core_get_allowed_post_types() as $post_type ) {
			$post_type_object = get_post_type_object( $post_type );
			if ( ! $post_type_object || ! current_user_can( $post_type_object->cap->create_posts ) ) {
				continue;
			}
			$result[] = array(
				'name'                    => $post_type,
				'label'                   => $post_type_object->labels->singular_name,
				'supports_featured_image' => post_type_supports( $post_type, 'thumbnail' ),
				'supports_excerpt'        => post_type_supports( $post_type, 'excerpt' ),
				'taxonomies'              => self::vk_ai_connector_core_get_assignable_taxonomies( $post_type, $limit ),
			);
		}
		return array( 'post_types' => $result );
	}

	/**
	 * 投稿タイプで、現在のユーザーが割り当てられる分類と、その項目を返す.
	 *
	 * @param string $post_type 投稿タイプの名前.
	 * @param int    $limit     分類ごとの項目数の上限.
	 * @return array<int, array<string, mixed>> 分類の一覧。項目が上限を超える分類は truncated が true.
	 * @internal
	 */
	public static function vk_ai_connector_core_get_assignable_taxonomies( $post_type, $limit ) {
		$taxonomies = array();
		$allowed    = TermAbilities::allowed_taxonomies();
		foreach ( get_object_taxonomies( $post_type, 'objects' ) as $taxonomy ) {
			if ( ! in_array( $taxonomy->name, $allowed, true ) || ! current_user_can( $taxonomy->cap->assign_terms ) ) {
				continue;
			}

			// 上限の件数までの項目と、全体の件数を取る.
			$terms = get_terms(
				array(
					'taxonomy'   => $taxonomy->name,
					'hide_empty' => false,
					'number'     => $limit,
					'orderby'    => 'name',
				)
			);
			$total = (int) wp_count_terms(
				array(
					'taxonomy'   => $taxonomy->name,
					'hide_empty' => false,
				)
			);

			$items = array();
			if ( is_array( $terms ) ) {
				foreach ( $terms as $term ) {
					$items[] = array(
						'id'     => (int) $term->term_id,
						'name'   => $term->name,
						'slug'   => $term->slug,
						'parent' => (int) $term->parent,
					);
				}
			}

			$taxonomies[] = array(
				'name'         => $taxonomy->name,
				'label'        => $taxonomy->labels->singular_name,
				'hierarchical' => (bool) $taxonomy->hierarchical,
				'total_terms'  => $total,
				'truncated'    => $total > count( $items ),
				'terms'        => $items,
			);
		}
		return $taxonomies;
	}
}
