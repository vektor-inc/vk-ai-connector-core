<?php
/**
 * パターン（wp_block）を一覧・読み取り・書き換える道具（Ability）.
 *
 * @package vk-ai-connector-core
 */

namespace VektorInc\AiConnectorCore\Content;

use VektorInc\AiConnectorCore\Mcp\AbilityCategory;
use VektorInc\AiConnectorCore\Permissions\AiPermissions;

/**
 * 内部用の機能クラス。
 *
 * @internal
 */
class PatternAbilities {
	/**
	 * 道具の名前（パターンの一覧）.
	 */
	public const LIST_ABILITY = 'vk-ai-connector-core/list-patterns';

	/**
	 * 道具の名前（パターンの取得）.
	 */
	public const GET_ABILITY = 'vk-ai-connector-core/get-pattern';

	/**
	 * 道具の名前（パターンの書き換え）.
	 */
	public const UPDATE_ABILITY = 'vk-ai-connector-core/update-pattern';

	/**
	 * パターンの投稿タイプ.
	 */
	private const POST_TYPE = 'wp_block';

	/**
	 * 一覧の 1 ページの既定の件数.
	 */
	private const DEFAULT_PER_PAGE = 20;

	/**
	 * 一覧・取得・書き換えの 3 つの道具を登録する.
	 *
	 * @return void
	 */
	public static function register() {
		$id_property = array(
			'type'        => 'integer',
			'minimum'     => 1,
			'description' => 'Pattern ID.',
		);

		// 一覧の 1 件分と、取得・書き換えの戻り値の形.
		$summary_properties = array(
			'id'       => array( 'type' => 'integer' ),
			'title'    => array( 'type' => 'string' ),
			'synced'   => array( 'type' => 'boolean' ),
			'status'   => array( 'type' => 'string' ),
			'can_edit' => array( 'type' => 'boolean' ),
		);
		$detail_schema      = array(
			'type'       => 'object',
			'properties' => array_merge(
				$summary_properties,
				array(
					'content'  => array( 'type' => 'string' ),
					'edit_url' => array( 'type' => 'string' ),
				)
			),
		);

		AbilityCategory::vk_ai_connector_core_register_ability(
			self::LIST_ABILITY,
			array(
				'label'               => __( 'List patterns', 'vk-ai-connector-core' ),
				'description'         => implode(
					' ',
					array(
						__( 'Lists the patterns saved on this site (ID, title, whether it is synced, status, and whether the connected user can edit it) and the total number.', 'vk-ai-connector-core' ),
						__( 'Read-only: it changes nothing.', 'vk-ai-connector-core' ),
						__( 'Content is not included; use get-pattern to read one.', 'vk-ai-connector-core' ),
						__( 'Patterns bundled with themes or plugins are not listed.', 'vk-ai-connector-core' ),
					)
				),
				'input_schema'        => array(
					'type'                 => 'object',
					'default'              => array(),
					'additionalProperties' => false,
					'properties'           => array(
						'page'     => array(
							'type'    => 'integer',
							'minimum' => 1,
							'default' => 1,
						),
						'per_page' => array(
							'type'    => 'integer',
							'minimum' => 1,
							'maximum' => 100,
							'default' => self::DEFAULT_PER_PAGE,
						),
					),
				),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array(
						'patterns' => array(
							'type'  => 'array',
							'items' => array(
								'type'       => 'object',
								'properties' => $summary_properties,
							),
						),
						'total'    => array( 'type' => 'integer' ),
					),
				),
				'execute_callback'    => array( self::class, 'list_patterns' ),
				'permission_callback' => array( self::class, 'can_list' ),
				'meta'                => array(
					'annotations' => array(
						'readonly'    => true,
						'destructive' => false,
						'idempotent'  => true,
					),
				),
			)
		);

		AbilityCategory::vk_ai_connector_core_register_ability(
			self::GET_ABILITY,
			array(
				'label'               => __( 'Get pattern', 'vk-ai-connector-core' ),
				'description'         => implode(
					' ',
					array(
						__( 'Returns one pattern by ID: title, content (block editor saved format), whether it is synced, status, and the edit URL.', 'vk-ai-connector-core' ),
						__( 'Read-only: it changes nothing.', 'vk-ai-connector-core' ),
						__( 'The ID is the "ref" value of a wp:block block in post content.', 'vk-ai-connector-core' ),
					)
				),
				'input_schema'        => array(
					'type'                 => 'object',
					'additionalProperties' => false,
					'required'             => array( 'id' ),
					'properties'           => array( 'id' => $id_property ),
				),
				'output_schema'       => $detail_schema,
				'execute_callback'    => array( self::class, 'get_pattern' ),
				'permission_callback' => array( self::class, 'can_get' ),
				'meta'                => array(
					'annotations' => array(
						'readonly'    => true,
						'destructive' => false,
						'idempotent'  => true,
					),
				),
			)
		);

		AbilityCategory::vk_ai_connector_core_register_ability(
			self::UPDATE_ABILITY,
			array(
				'label'               => __( 'Update pattern', 'vk-ai-connector-core' ),
				'description'         => implode(
					' ',
					array(
						__( 'Rewrites the content of an existing pattern and returns the saved pattern.', 'vk-ai-connector-core' ),
						__( 'The title, status and sync setting do not change.', 'vk-ai-connector-core' ),
						__( 'Changes to a synced pattern appear immediately on every page that uses it.', 'vk-ai-connector-core' ),
						__( 'If you want to change only one page, do not rewrite the pattern; ask a person first.', 'vk-ai-connector-core' ),
						__( 'Rewriting a pattern that is not synced does not change the pages where it was already inserted.', 'vk-ai-connector-core' ),
						__( 'Do not remove block names (metadata.name), because the content overridden on each page would stop being applied.', 'vk-ai-connector-core' ),
						__( 'Call get-pattern first to read the current content.', 'vk-ai-connector-core' ),
					)
				),
				'input_schema'        => array(
					'type'                 => 'object',
					'additionalProperties' => false,
					'required'             => array( 'id', 'content' ),
					'properties'           => array(
						'id'      => $id_property,
						'content' => array(
							'type'        => 'string',
							'description' => 'New content in the block editor saved format. It replaces the whole content.',
						),
					),
				),
				'output_schema'       => $detail_schema,
				'execute_callback'    => array( self::class, 'update_pattern' ),
				'permission_callback' => array( self::class, 'can_update' ),
				'meta'                => array(
					'annotations' => array(
						'readonly'    => false,
						'destructive' => true,
						'idempotent'  => true,
					),
				),
			)
		);
	}

	/**
	 * パターンが同期パターンかを返す.
	 *
	 * @param int $post_id パターンの ID.
	 * @return bool 同期していないと保存されている場合だけ false.
	 */
	public static function is_synced( $post_id ) {
		return 'unsynced' !== get_post_meta( $post_id, 'wp_pattern_sync_status', true );
	}

	/**
	 * パターンの一覧を見てよいユーザーかを返す.
	 *
	 * @return true|\WP_Error 見られるなら true.
	 */
	public static function can_list() {
		if ( current_user_can( 'edit_posts' ) ) {
			return true;
		}
		return AbilityCategory::vk_ai_connector_core_error(
			'forbidden',
			sprintf(
				/* translators: %s: roles of the connected user. */
				__( 'The connected user (roles: %s) is not allowed to read patterns. Connect with a user whose role can edit posts, such as Author or Editor.', 'vk-ai-connector-core' ),
				PostTypes::vk_ai_connector_core_get_current_roles_label()
			),
			403
		);
	}

	/**
	 * 入力の id のパターンを読んでよいユーザーかを返す.
	 *
	 * @param array<string, mixed>|null $input 道具の入力.
	 * @return true|\WP_Error 読めるなら true.
	 */
	public static function can_get( $input = null ) {
		$post = self::get_readable_pattern( isset( $input['id'] ) ? (int) $input['id'] : 0 );
		return is_wp_error( $post ) ? $post : true;
	}

	/**
	 * 入力の id のパターンを書き換えてよいユーザーかを返す（WordPress の権限）.
	 *
	 * @param array<string, mixed>|null $input 道具の入力.
	 * @return true|\WP_Error 書き換えられるなら true.
	 */
	public static function can_update( $input = null ) {
		$post = self::get_editable_pattern( isset( $input['id'] ) ? (int) $input['id'] : 0 );
		return is_wp_error( $post ) ? $post : true;
	}

	/**
	 * 読めるパターンの一覧を、タイトル順で返す.
	 *
	 * @param array<string, mixed>|null $input page と per_page.
	 * @return array<string, mixed>|\WP_Error 一覧と、読めるパターンの総数.
	 */
	public static function list_patterns( $input = null ) {
		$permission = self::can_list();
		if ( true !== $permission ) {
			return $permission;
		}
		$page     = max( 1, isset( $input['page'] ) ? (int) $input['page'] : 1 );
		$per_page = min( 100, max( 1, isset( $input['per_page'] ) ? (int) $input['per_page'] : self::DEFAULT_PER_PAGE ) );

		// ゴミ箱と自動下書き以外の全件から、読めるものだけに絞ってからページに分ける（総数を一覧と一致させる）.
		$posts = get_posts(
			array(
				'post_type'      => self::POST_TYPE,
				'post_status'    => array_values( array_diff( get_post_stati(), array( 'trash', 'auto-draft', 'inherit' ) ) ),
				'posts_per_page' => -1,
				'orderby'        => array(
					'title' => 'ASC',
					'ID'    => 'ASC',
				),
			)
		);
		$posts = array_values( array_filter( $posts, array( self::class, 'is_readable' ) ) );

		return array(
			'patterns' => array_map( array( self::class, 'format_summary' ), array_slice( $posts, ( $page - 1 ) * $per_page, $per_page ) ),
			'total'    => count( $posts ),
		);
	}

	/**
	 * パターンを 1 件返す.
	 *
	 * @param array<string, mixed> $input id を含む入力.
	 * @return array<string, mixed>|\WP_Error パターンの内容.
	 */
	public static function get_pattern( $input ) {
		$post = self::get_readable_pattern( isset( $input['id'] ) ? (int) $input['id'] : 0 );
		return is_wp_error( $post ) ? $post : self::format_detail( $post );
	}

	/**
	 * パターンの本文だけを書き換える。書き換える前の内容は履歴に残す.
	 *
	 * @param array<string, mixed> $input id と content を含む入力.
	 * @return array<string, mixed>|\WP_Error 保存後の内容.
	 */
	public static function update_pattern( $input ) {
		$post = self::get_editable_pattern( isset( $input['id'] ) ? (int) $input['id'] : 0 );
		if ( is_wp_error( $post ) ) {
			return $post;
		}

		// 道具の権限チェックを通らずに呼ばれた場合や、確認後に状態が変わった場合に備え、AI の許可も確かめ直す.
		$allowed = AiPermissions::check_items( get_current_user_id(), AiPermissions::items_for_ability( self::UPDATE_ABILITY, $input ) );
		if ( true !== $allowed ) {
			return $allowed;
		}
		if ( ! isset( $input['content'] ) || ! is_string( $input['content'] ) ) {
			return AbilityCategory::vk_ai_connector_core_error(
				'missing_content',
				__( 'The "content" input is required.', 'vk-ai-connector-core' )
			);
		}

		// 作ったばかりのパターンには履歴が無いため、上書きの前に今の内容を残す。残せなければ書き換えない.
		$revision = wp_save_post_revision( $post->ID );
		if ( is_wp_error( $revision ) ) {
			return $revision;
		}

		$result = PostAbilities::vk_ai_connector_core_update_post_keeping_status(
			array(
				'ID'           => $post->ID,
				'post_content' => $input['content'],
			),
			$post
		);
		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return self::format_detail( get_post( $post->ID ) );
	}

	/**
	 * 現在のユーザーがパターンを読めるかを返す.
	 *
	 * パスワード保護は read_post で判定されないため、パスワードがあるものは編集できるユーザーに限る.
	 *
	 * @param \WP_Post $post パターン.
	 * @return bool 読めるなら true.
	 */
	private static function is_readable( $post ) {
		return current_user_can( 'read_post', $post->ID ) && ( '' === $post->post_password || current_user_can( 'edit_post', $post->ID ) );
	}

	/**
	 * 現在のユーザーが読める、ゴミ箱に無いパターンを返す.
	 *
	 * @param int $post_id パターンの ID.
	 * @return \WP_Post|\WP_Error パターン。無い・別の投稿タイプ・読めないときは同じ文言のエラー.
	 */
	private static function get_readable_pattern( $post_id ) {
		$post = get_post( $post_id );
		if ( ! $post || self::POST_TYPE !== $post->post_type || ! current_user_can( 'edit_posts' ) || ! self::is_readable( $post ) ) {
			return AbilityCategory::vk_ai_connector_core_error(
				'pattern_not_found',
				sprintf(
					/* translators: %d: pattern ID. */
					__( 'No pattern with ID %d exists, or the connected user is not allowed to read it. Call list-patterns to see the available patterns.', 'vk-ai-connector-core' ),
					(int) $post_id
				),
				404
			);
		}
		return self::refuse_trashed( $post );
	}

	/**
	 * 現在のユーザーが編集できる、ゴミ箱に無いパターンを返す.
	 *
	 * @param int $post_id パターンの ID.
	 * @return \WP_Post|\WP_Error パターン。無い・別の投稿タイプ・編集できないときは同じ文言のエラー.
	 */
	private static function get_editable_pattern( $post_id ) {
		$post = get_post( $post_id );
		if ( ! $post || self::POST_TYPE !== $post->post_type || ! current_user_can( 'edit_post', $post->ID ) ) {
			return AbilityCategory::vk_ai_connector_core_error(
				'pattern_not_editable',
				sprintf(
					/* translators: %d: pattern ID. */
					__( 'No pattern with ID %d exists, or the connected user is not allowed to edit it. Call list-patterns and check can_edit.', 'vk-ai-connector-core' ),
					(int) $post_id
				),
				404
			);
		}
		return self::refuse_trashed( $post );
	}

	/**
	 * ゴミ箱のパターンを断る.
	 *
	 * @param \WP_Post $post 権限を確かめたパターン.
	 * @return \WP_Post|\WP_Error ゴミ箱に無ければそのまま返す.
	 */
	private static function refuse_trashed( $post ) {
		if ( 'trash' !== $post->post_status ) {
			return $post;
		}
		return AbilityCategory::vk_ai_connector_core_error(
			'pattern_in_trash',
			sprintf(
				/* translators: %d: pattern ID. */
				__( 'The pattern %d is in the trash. Ask a person to restore it from the trash first.', 'vk-ai-connector-core' ),
				$post->ID
			)
		);
	}

	/**
	 * 一覧の 1 件分の形にする.
	 *
	 * @param \WP_Post $post パターン.
	 * @return array<string, mixed> ID・タイトル・同期の有無・状態・編集できるか.
	 */
	private static function format_summary( $post ) {
		return array(
			'id'       => (int) $post->ID,
			'title'    => $post->post_title,
			'synced'   => self::is_synced( $post->ID ),
			'status'   => $post->post_status,
			'can_edit' => current_user_can( 'edit_post', $post->ID ),
		);
	}

	/**
	 * 取得・書き換えの戻り値の形にする.
	 *
	 * @param \WP_Post $post パターン.
	 * @return array<string, mixed> 一覧の項目に、本文と編集画面の URL を足したもの.
	 */
	private static function format_detail( $post ) {
		return array_merge(
			self::format_summary( $post ),
			array(
				'content'  => $post->post_content,
				'edit_url' => (string) get_edit_post_link( $post->ID, 'raw' ),
			)
		);
	}
}
