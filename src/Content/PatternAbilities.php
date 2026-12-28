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
	 * 一覧を作るときに一度に読み込む件数.
	 */
	private const LIST_BATCH = 100;

	/**
	 * このリクエストが持っている、パターンの排他の名前.
	 *
	 * @var array<string, true>
	 */
	private static $held_locks = array();

	/**
	 * 本体が最後に KSES の登録を決めた時点で、unfiltered_html があったか。記録が無ければ null.
	 *
	 * KSES の登録はリクエスト全体で 1 つのため、ユーザーやサイトごとには持たない.
	 *
	 * @var bool|null
	 */
	private static $could_post_any_html_at_kses_init = null;

	/**
	 * KSES の登録と同じ時点の権限を記録するフックを登録する.
	 *
	 * @return void
	 */
	public static function init() {
		// 本体の kses_init と同じフック・優先順位で後に登録し、直後に実行する（優先順位を変えないこと）.
		add_action( 'init', array( self::class, 'record_kses_permission' ) );
		add_action( 'set_current_user', array( self::class, 'record_kses_permission' ) );
	}

	/**
	 * 本体の kses_init が判定に使ったものと同じ権限の有無を記録する.
	 *
	 * @return void
	 */
	public static function record_kses_permission() {
		self::$could_post_any_html_at_kses_init = current_user_can( 'unfiltered_html' );
	}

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
						__( 'Rewriting a pattern that is not synced does not change pages where its content was inserted as a copy, but pages that still reference it change immediately.', 'vk-ai-connector-core' ),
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
		$per_page = min( 100, max( 1, isset( $input['per_page'] ) ? (int) $input['per_page'] : self::DEFAULT_PER_PAGE ) );

		// 整数の範囲を超える指定は上限にそろえ、掛け算があふれる場合は範囲外の開始位置にする.
		$page  = isset( $input['page'] ) ? $input['page'] : 1;
		$page  = $page >= PHP_INT_MAX ? PHP_INT_MAX : max( 1, (int) $page );
		$start = $page - 1 > intdiv( PHP_INT_MAX, $per_page ) ? PHP_INT_MAX : ( $page - 1 ) * $per_page;

		// ゴミ箱と自動下書き以外を一定件数ずつ読み、読めるものを数えながら、要求されたページの要約だけを残す.
		$statuses  = array_values( array_diff( get_post_stati(), array( 'trash', 'auto-draft', 'inherit' ) ) );
		$summaries = array();
		$total     = 0;
		$offset    = 0;
		do {
			$posts = get_posts(
				array(
					'post_type'              => self::POST_TYPE,
					'post_status'            => $statuses,
					'posts_per_page'         => self::LIST_BATCH,
					'offset'                 => $offset,
					'update_post_term_cache' => false,
					'orderby'                => array(
						'title' => 'ASC',
						'ID'    => 'ASC',
					),
				)
			);
			foreach ( $posts as $post ) {
				if ( ! self::is_readable( $post ) ) {
					continue;
				}
				if ( $total >= $start && $total - $start < $per_page ) {
					$summaries[] = self::format_summary( $post );
				}
				++$total;
			}

			// 読み終えた分の本文とメタを、オブジェクトキャッシュに溜めない.
			$ids     = wp_list_pluck( $posts, 'ID' );
			$fetched = count( $ids );
			wp_cache_delete_multiple( $ids, 'posts' );
			wp_cache_delete_multiple( $ids, 'post_meta' );
			$offset += self::LIST_BATCH;
		} while ( self::LIST_BATCH === $fetched );

		return array(
			'patterns' => $summaries,
			'total'    => $total,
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
	 * パターンの本文だけを書き換える。同じパターンの書き換えは、同時に 1 件だけ行う.
	 *
	 * @param array<string, mixed> $input id と content を含む入力.
	 * @return array<string, mixed>|\WP_Error 保存後の内容.
	 */
	public static function update_pattern( $input ) {
		$post_id = isset( $input['id'] ) ? (int) $input['id'] : 0;
		$lock    = self::acquire_lock( $post_id );
		if ( false === $lock ) {
			return AbilityCategory::vk_ai_connector_core_error(
				'pattern_locked',
				sprintf(
					/* translators: %d: pattern ID. */
					__( 'The pattern %d is being rewritten by another request, so it was not rewritten. Call get-pattern to read it again, then retry.', 'vk-ai-connector-core' ),
					$post_id
				),
				409
			);
		}
		try {
			// KSES の登録の記録が無い場合に使うため、キャッシュを捨てる前の権限を控える.
			$could_post_any_html = current_user_can( 'unfiltered_html' );
			// 排他を取る前に読み込んだ値は使わない.
			self::forget_cached_values( $post_id, get_current_user_id() );
			return self::rewrite_pattern( $post_id, $input, $could_post_any_html );
		} finally {
			self::release_lock( $lock );
		}
	}

	/**
	 * サイトとパターンごとの排他を、待たずに取る.
	 *
	 * MySQL の名前つきロックを使う。解放されないまま処理が終わっても、DB の接続が閉じると外れる.
	 *
	 * @param int $post_id パターンの ID.
	 * @return string|false 取れたら排他の名前。別の処理が持っていれば false。DB が名前つきロックを扱えなければ空文字列.
	 */
	private static function acquire_lock( $post_id ) {
		global $wpdb;
		// ロック名は DB サーバー全体で共有され 64 文字までのため、DB・テーブル・ID をハッシュにする.
		$name = 'vkac_' . md5( $wpdb->dbname . ':' . $wpdb->posts . ':' . $post_id );
		// 同じ接続は同じ名前を重ねて取れるため、このリクエスト内の分は別に確かめる.
		if ( isset( self::$held_locks[ $name ] ) ) {
			return false;
		}
		$suppress = $wpdb->suppress_errors();
		$result   = $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK( %s, 0 )', $name ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- 排他はキャッシュできない.
		$wpdb->suppress_errors( $suppress );
		if ( '0' === (string) $result ) {
			return false;
		}
		// 失敗した場合は、書き換えを止めずに排他なしで進む.
		if ( '1' !== (string) $result ) {
			return '';
		}
		self::$held_locks[ $name ] = true;
		return $name;
	}

	/**
	 * 取った排他を解放する.
	 *
	 * @param string $name acquire_lock() の戻り値.
	 * @return void
	 */
	private static function release_lock( $name ) {
		global $wpdb;
		if ( '' === $name ) {
			return;
		}
		unset( self::$held_locks[ $name ] );
		$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK( %s )', $name ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- 排他はキャッシュできない.
	}

	/**
	 * 排他の中で、権限と許可を確かめて本文を書き換える。書き換える前の内容は履歴に残す.
	 *
	 * @param int                  $post_id             パターンの ID.
	 * @param array<string, mixed> $input               道具の入力.
	 * @param bool                 $could_post_any_html キャッシュを捨てる前に unfiltered_html があったか.
	 * @return array<string, mixed>|\WP_Error 保存後の内容.
	 */
	private static function rewrite_pattern( $post_id, $input, $could_post_any_html ) {
		$post = self::get_editable_pattern( $post_id );
		if ( is_wp_error( $post ) ) {
			return $post;
		}
		$synced = self::is_synced( $post->ID );

		// 参照を含めた AI の許可を、履歴を作る前に確かめる.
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

		// 履歴の保存から本文の保存までの間だけ、履歴の内容と削除の順番を調整する.
		$keep_revision_values = self::get_revision_values_filter( $post->ID );
		$keep_previous        = self::get_revision_pruning_filter( $post );
		add_filter( 'wp_insert_post_data', $keep_revision_values, PHP_INT_MAX );
		add_filter( 'wp_save_post_revision_revisions_before_deletion', $keep_previous, PHP_INT_MAX, 2 );
		try {
			$preserved = self::preserve_content( $post );
			if ( is_wp_error( $preserved ) ) {
				return $preserved;
			}
			$user    = null;
			$current = self::recheck_before_save( $post, $synced, $could_post_any_html, $input, $user );
			if ( is_wp_error( $current ) ) {
				return $current;
			}
			// 保存時の KSES はリクエスト開始時の権限で登録されるため、読み直した権限に無ければここでも無害化する.
			$content = $user->has_cap( 'unfiltered_html' ) ? $input['content'] : wp_kses_post( $input['content'] );
			$result  = self::save_content( $current, $content );
			if ( is_wp_error( $result ) ) {
				return $result;
			}
			self::apply_revision_limit( $post );
		} finally {
			remove_filter( 'wp_insert_post_data', $keep_revision_values, PHP_INT_MAX );
			remove_filter( 'wp_save_post_revision_revisions_before_deletion', $keep_previous, PHP_INT_MAX );
		}

		return self::format_detail( get_post( $post->ID ) );
	}

	/**
	 * 今の本文と一致するリビジョンがある状態にする。リビジョンが無効なら何もしない.
	 *
	 * 保持数を超えた古いリビジョンは、ここでは削除しない.
	 * 作ったリビジョンは、書き換えを中断・失敗しても残す。同時に行われた書き換えが、書き換え前の版として使う場合があるため.
	 *
	 * @param \WP_Post $post 書き換える前のパターン.
	 * @return true|\WP_Error 一致するリビジョンがある、またはリビジョンが無効なら true.
	 */
	private static function preserve_content( $post ) {
		if ( ! wp_revisions_enabled( $post ) || self::has_revision_of( $post ) ) {
			return true;
		}

		$keep_all = static function ( $revisions, $post_id ) use ( $post ) {
			return (int) $post_id === (int) $post->ID ? array() : $revisions;
		};
		// 空白だけが違うリビジョンがあると本体は保存を省くため、差分の確認を外して保存する.
		add_filter( 'wp_save_post_revision_check_for_changes', '__return_false', PHP_INT_MAX );
		add_filter( 'wp_save_post_revision_revisions_before_deletion', $keep_all, PHP_INT_MAX, 2 );
		try {
			$revision = wp_save_post_revision( $post->ID );
		} finally {
			remove_filter( 'wp_save_post_revision_check_for_changes', '__return_false', PHP_INT_MAX );
			remove_filter( 'wp_save_post_revision_revisions_before_deletion', $keep_all, PHP_INT_MAX );
		}
		if ( is_wp_error( $revision ) ) {
			return $revision;
		}
		if ( self::has_revision_of( $post ) ) {
			return true;
		}
		return AbilityCategory::vk_ai_connector_core_error(
			'revision_not_saved',
			sprintf(
				/* translators: %d: pattern ID. */
				__( 'The current content of the pattern %d could not be saved to the revision history, so it was not rewritten. Ask a person to rewrite it in the editor.', 'vk-ai-connector-core' ),
				$post->ID
			),
			500
		);
	}

	/**
	 * パターンの本文と一致するリビジョン（自動保存を除く）があるかを返す.
	 *
	 * @param \WP_Post $post パターン.
	 * @return bool あれば true.
	 */
	private static function has_revision_of( $post ) {
		foreach ( wp_get_post_revisions( $post->ID ) as $revision ) {
			if ( self::is_revision_of( $revision, $post ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * リビジョンが、自動保存ではなく、本文がパターンと一致するものかを返す.
	 *
	 * @param \WP_Post $revision リビジョン.
	 * @param \WP_Post $post     パターン.
	 * @return bool 一致すれば true.
	 */
	private static function is_revision_of( $revision, $post ) {
		return false !== strpos( $revision->post_name, $post->ID . '-revision' ) && $revision->post_content === $post->post_content;
	}

	/**
	 * パターンのリビジョンに、保存済みの値をそのまま書くフィルターを返す.
	 *
	 * 権限 unfiltered_html を持たないユーザーでは、リビジョンの保存時にも HTML が除かれるため.
	 *
	 * @param int $post_id パターンの ID.
	 * @return callable wp_insert_post_data に付ける関数.
	 */
	private static function get_revision_values_filter( $post_id ) {
		return static function ( $data ) use ( $post_id ) {
			if ( 'revision' !== $data['post_type'] || (int) $data['post_parent'] !== (int) $post_id ) {
				return $data;
			}
			$source = get_post( $post_id );
			foreach ( array( 'post_title', 'post_content', 'post_excerpt' ) as $field ) {
				$data[ $field ] = wp_slash( $source->$field );
			}
			return $data;
		};
	}

	/**
	 * 保持数を超えたリビジョンを削除するときに、書き換え前の版を 1 件残すフィルターを返す.
	 *
	 * 本体は一覧の先頭から削除するため、残す版を末尾へ移す.
	 *
	 * @param \WP_Post $post 書き換える前のパターン.
	 * @return callable wp_save_post_revision_revisions_before_deletion に付ける関数.
	 */
	private static function get_revision_pruning_filter( $post ) {
		return static function ( $revisions, $post_id ) use ( $post ) {
			if ( (int) $post_id !== (int) $post->ID ) {
				return $revisions;
			}
			foreach ( array_reverse( $revisions, true ) as $key => $revision ) {
				if ( self::is_revision_of( $revision, $post ) ) {
					unset( $revisions[ $key ] );
					$revisions[ $key ] = $revision;
					break;
				}
			}
			return $revisions;
		};
	}

	/**
	 * 保持数を超えたリビジョンを、本体と同じ方法で削除する.
	 *
	 * 書き換え後のリビジョンが作られない場合にも、保持数を適用するために使う.
	 *
	 * @param \WP_Post $post パターン.
	 * @return void
	 */
	private static function apply_revision_limit( $post ) {
		// 0 はリビジョンが無効、負の数は無制限。どちらも削除しない.
		$keep = wp_revisions_to_keep( $post );
		if ( $keep < 1 ) {
			return;
		}
		$revisions = wp_get_post_revisions( $post->ID, array( 'order' => 'ASC' ) );
		$revisions = apply_filters( 'wp_save_post_revision_revisions_before_deletion', $revisions, $post->ID ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- 本体のフック.
		$excess    = count( $revisions ) - $keep;
		if ( $excess < 1 ) {
			return;
		}
		foreach ( array_slice( $revisions, 0, $excess ) as $revision ) {
			if ( false === strpos( $revision->post_name, 'autosave' ) ) {
				wp_delete_post_revision( $revision->ID );
			}
		}
	}

	/**
	 * 保存の直前に、パターンを読み直して編集の可否と AI の許可を確かめ直す.
	 *
	 * @param \WP_Post             $before              最初に読んだパターン.
	 * @param bool                 $synced              最初に読んだ同期の有無.
	 * @param bool                 $could_post_any_html KSES の登録の記録が無い場合に使う、unfiltered_html の有無.
	 * @param array<string, mixed> $input               道具の入力.
	 * @param \WP_User|null        $user                読み直した接続ユーザーを受け取る.
	 * @return \WP_Post|\WP_Error 読み直したパターン。状態・同期の設定・本文が変わっていた場合、
	 *                            unfiltered_html が付与されたが標準の KSES が登録されたままの場合、許可が無い場合はエラー.
	 */
	private static function recheck_before_save( $before, $synced, $could_post_any_html, $input, &$user ) {
		$user_id = get_current_user_id();
		self::forget_cached_values( $before->ID, $user_id );

		$post = get_post( $before->ID );
		if ( ! $post || $post->post_status !== $before->post_status || self::is_synced( $post->ID ) !== $synced || $post->post_content !== $before->post_content ) {
			return self::get_changed_error( $before->ID );
		}
		// 現在のユーザーのオブジェクトはリクエスト開始時の権限を持つため、作り直して判定する.
		$user = self::get_reloaded_user( $user_id );
		// 付与された権限があっても、登録済みの KSES が本文を削るため保存しない.
		// 実行中にユーザーが切り替わると KSES が登録し直されるため、記録はこの時点で読む.
		$could_at_kses_init = self::$could_post_any_html_at_kses_init ?? $could_post_any_html;
		if ( ! $could_at_kses_init && $user->has_cap( 'unfiltered_html' ) && false !== has_filter( 'content_save_pre', 'wp_filter_post_kses' ) ) {
			return self::get_changed_error( $post->ID );
		}
		$editable = self::get_editable_pattern( $post->ID, $user );
		if ( is_wp_error( $editable ) ) {
			return $editable;
		}
		$allowed = AiPermissions::check_items( $user_id, AiPermissions::items_for_ability( self::UPDATE_ABILITY, $input ) );
		return true === $allowed ? $editable : $allowed;
	}

	/**
	 * 書き換えの途中で状況が変わったため、保存しなかったことを伝えるエラーを返す.
	 *
	 * @param int $post_id パターンの ID.
	 * @return \WP_Error エラー.
	 */
	private static function get_changed_error( $post_id ) {
		return AbilityCategory::vk_ai_connector_core_error(
			'pattern_changed',
			sprintf(
				/* translators: %d: pattern ID. */
				__( 'The pattern %d was changed while it was being rewritten, so it was not rewritten. Call get-pattern to read it again, then retry.', 'vk-ai-connector-core' ),
				$post_id
			),
			409
		);
	}

	/**
	 * 別のリクエストが DB に保存した変更を読めるように、判定に使う値のキャッシュを捨てる.
	 *
	 * プラグインがメモリ上で登録した値（フィルター・テンプレート・権限）は対象にしない.
	 *
	 * @param int $post_id パターンの ID.
	 * @param int $user_id 接続ユーザーの ID.
	 * @return void
	 */
	private static function forget_cached_values( $post_id, $user_id ) {
		global $wpdb;
		wp_cache_delete( $post_id, 'posts' );
		wp_cache_delete( $post_id, 'post_meta' );
		wp_cache_delete( $user_id, 'users' );
		wp_cache_delete( $user_id, 'user_meta' );

		// 自動読み込みのオプションはまとめて、そうでないものは 1 件ずつキャッシュされる.
		$options = array( 'alloptions', 'notoptions', $wpdb->get_blog_prefix() . 'user_roles', 'stylesheet', 'template', 'stylesheet_root', 'template_root', 'widget_block', 'wp_page_for_privacy_policy' );
		foreach ( $options as $option ) {
			wp_cache_delete( $option, 'options' );
		}
		if ( is_multisite() ) {
			$network_id = get_current_network_id();
			wp_cache_delete( $network_id . ':site_admins', 'site-options' );
			wp_cache_delete( $network_id . ':notoptions', 'site-options' );
		}
	}

	/**
	 * 保存されているロールの権限定義から、ユーザーを作り直す.
	 *
	 * 読み込み済みのロールは同じリクエストのほかの処理が使うため、複製を読み直して使い、終わったら元に戻す.
	 *
	 * @param int $user_id ユーザーの ID.
	 * @return \WP_User 作り直したユーザー.
	 */
	private static function get_reloaded_user( $user_id ) {
		$loaded_roles = wp_roles();
		// phpcs:disable WordPress.WP.GlobalVariablesOverride.Prohibited -- 本体の WP_User は wp_roles() から権限を作るため、一時的に差し替える.
		$GLOBALS['wp_roles'] = clone $loaded_roles;
		try {
			// 保存値が空だと本体は一覧を作り直さないため、DB から読む構成では先に空にする.
			if ( $GLOBALS['wp_roles']->use_db ) {
				$GLOBALS['wp_roles']->role_objects = array();
				$GLOBALS['wp_roles']->role_names   = array();
			}
			$GLOBALS['wp_roles']->for_site();
			return new \WP_User( $user_id );
		} finally {
			$GLOBALS['wp_roles'] = $loaded_roles;
		}
		// phpcs:enable WordPress.WP.GlobalVariablesOverride.Prohibited
	}

	/**
	 * 本文だけを保存する。ほかの項目は保存済みの値のままにする.
	 *
	 * WordPress は更新のたびに全項目を無害化し、予約時刻が近い予約投稿は公開に変えるため、本文以外を元の値に戻す.
	 *
	 * @param \WP_Post $post    保存前のパターン.
	 * @param string   $content 新しい本文.
	 * @return int|\WP_Error パターンの ID。失敗したらエラー.
	 */
	private static function save_content( $post, $content ) {
		$restored    = false;
		$keep_values = static function ( $data, $postarr ) use ( $post, &$restored ) {
			// 保存中に別のフックが同じパターンを保存し直す場合は、対象にしない.
			if ( $restored || self::POST_TYPE !== $data['post_type'] || ! isset( $postarr['ID'] ) || (int) $postarr['ID'] !== (int) $post->ID ) {
				return $data;
			}
			$restored = true;
			foreach ( array_diff( array_keys( $data ), array( 'post_content', 'post_modified', 'post_modified_gmt' ) ) as $field ) {
				$data[ $field ] = wp_slash( $post->$field );
			}
			return $data;
		};
		add_filter( 'wp_insert_post_data', $keep_values, PHP_INT_MAX, 2 );

		// 保存が失敗しても必ずフィルターを外す.
		try {
			return wp_update_post(
				wp_slash(
					array(
						'ID'           => $post->ID,
						'post_content' => $content,
					)
				),
				true
			);
		} finally {
			remove_filter( 'wp_insert_post_data', $keep_values, PHP_INT_MAX );
		}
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
	 * 現在のユーザーが読める、ゴミ箱に無いパターンを返す。自動下書きは扱わない.
	 *
	 * @param int $post_id パターンの ID.
	 * @return \WP_Post|\WP_Error パターン。無い・別の投稿タイプ・読めないときは同じ文言のエラー.
	 */
	private static function get_readable_pattern( $post_id ) {
		$post = get_post( $post_id );
		if ( ! $post || self::POST_TYPE !== $post->post_type || 'auto-draft' === $post->post_status || ! current_user_can( 'edit_posts' ) || ! self::is_readable( $post ) ) {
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
	 * 現在のユーザーが編集できる、ゴミ箱に無いパターンを返す。自動下書きは扱わない.
	 *
	 * @param int           $post_id パターンの ID.
	 * @param \WP_User|null $user    権限を確かめるユーザー。省略時は現在のユーザー.
	 * @return \WP_Post|\WP_Error パターン。無い・別の投稿タイプ・編集できないときは同じ文言のエラー.
	 */
	private static function get_editable_pattern( $post_id, $user = null ) {
		$post = get_post( $post_id );
		if ( ! $post || self::POST_TYPE !== $post->post_type || 'auto-draft' === $post->post_status || ! user_can( $user ? $user : wp_get_current_user(), 'edit_post', $post->ID ) ) {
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
