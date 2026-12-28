<?php
/**
 * 記事を取得する・下書きを作る・記事を書き換える・公開する・ゴミ箱に移す道具（Ability）.
 *
 * @package vk-ai-connector-core
 */

namespace VektorInc\AiConnectorCore\Content;

/**
 * 内部用の機能クラス。
 *
 * @internal
 */
class PostAbilities {
	/**
	 * 道具の名前（記事の取得）.
	 */
	public const VK_AI_CONNECTOR_CORE_GET_POST_ABILITY = 'vk-ai-connector-core/get-post';

	/**
	 * 道具の名前（下書きの作成）.
	 */
	public const VK_AI_CONNECTOR_CORE_CREATE_DRAFT_ABILITY = 'vk-ai-connector-core/create-draft';

	/**
	 * 道具の名前（記事の書き換え）.
	 */
	public const VK_AI_CONNECTOR_CORE_UPDATE_POST_ABILITY = 'vk-ai-connector-core/update-post';

	/**
	 * 道具の名前（下書き・レビュー待ちの記事の公開）.
	 */
	public const VK_AI_CONNECTOR_CORE_PUBLISH_POST_ABILITY = 'vk-ai-connector-core/publish-post';

	/**
	 * 道具の名前（記事をゴミ箱に移す）.
	 */
	public const VK_AI_CONNECTOR_CORE_TRASH_POST_ABILITY = 'vk-ai-connector-core/trash-post';

	/**
	 * 記事の取得・下書きの作成・記事の書き換え・公開・ゴミ箱への移動の5つの道具を登録する.
	 *
	 * @return void
	 * @internal
	 */
	public static function vk_ai_connector_core_register_post_abilities() {
		$fields = \VektorInc\AiConnectorCore\Content\PostFields::vk_ai_connector_core_get_post_field_properties();

		// 取得用の戻り値の形（作成・書き換えの戻り値は、この一部）.
		$summary_properties = array(
			'id'          => array( 'type' => 'integer' ),
			'post_type'   => array( 'type' => 'string' ),
			'status'      => array( 'type' => 'string' ),
			'edit_url'    => array( 'type' => 'string' ),
			'preview_url' => array( 'type' => 'string' ),
		);

		\VektorInc\AiConnectorCore\Mcp\AbilityCategory::vk_ai_connector_core_register_ability(
			self::VK_AI_CONNECTOR_CORE_GET_POST_ABILITY,
			array(
				'label'               => __( 'Get post', 'vk-ai-connector-core' ),
				'description'         => implode(
					' ',
					array(
						__( 'Returns one post by ID: title, content (block editor saved format), status, excerpt, slug, featured image ID, assigned term IDs, and the edit and preview URLs.', 'vk-ai-connector-core' ),
						__( 'Read-only: it changes nothing.', 'vk-ai-connector-core' ),
						__( 'Use it before update-post to read the current content; the connected user must be allowed to edit the post.', 'vk-ai-connector-core' ),
						__( 'The "ref" of a wp:block block in the content is a pattern ID; read it with get-pattern.', 'vk-ai-connector-core' ),
					)
				),
				'input_schema'        => array(
					'type'                 => 'object',
					'additionalProperties' => false,
					'required'             => array( 'id' ),
					'properties'           => array(
						'id' => array(
							'type'        => 'integer',
							'minimum'     => 1,
							'description' => 'Post ID.',
						),
					),
				),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array_merge(
						$summary_properties,
						array(
							'title'          => array( 'type' => 'string' ),
							'content'        => array( 'type' => 'string' ),
							'excerpt'        => array( 'type' => 'string' ),
							'slug'           => array( 'type' => 'string' ),
							'featured_media' => array( 'type' => 'integer' ),
							'terms'          => array( 'type' => 'object' ),
						)
					),
				),
				'execute_callback'    => array( self::class, 'vk_ai_connector_core_get_post' ),
				'permission_callback' => array( self::class, 'vk_ai_connector_core_can_get_post_input' ),
				'meta'                => array(
					'annotations' => array(
						'readonly'    => true,
						'destructive' => false,
						'idempotent'  => true,
					),
				),
			)
		);

		\VektorInc\AiConnectorCore\Mcp\AbilityCategory::vk_ai_connector_core_register_ability(
			self::VK_AI_CONNECTOR_CORE_CREATE_DRAFT_ABILITY,
			array(
				'label'               => __( 'Create draft', 'vk-ai-connector-core' ),
				'description'         => implode(
					' ',
					array(
						__( 'Creates a new post as a draft and returns its ID, edit URL and preview URL.', 'vk-ai-connector-core' ),
						__( 'It always creates a draft and never publishes: there is no status input, and a person must publish it in the editor.', 'vk-ai-connector-core' ),
						__( 'Use search-media to find existing site images before uploading new ones.', 'vk-ai-connector-core' ),
						__( 'Use create-term for missing terms and upload-media or request-media-upload for images.', 'vk-ai-connector-core' ),
						__( 'Call list-post-types first for valid post types and term IDs, and upload-media or request-media-upload first if you need a featured image.', 'vk-ai-connector-core' ),
						__( 'The connected user must be allowed to create posts of that type.', 'vk-ai-connector-core' ),
					)
				),
				'input_schema'        => array(
					'type'                 => 'object',
					'additionalProperties' => false,
					'required'             => array( 'title' ),
					'properties'           => array_merge(
						array(
							'post_type' => array(
								'type'        => 'string',
								'default'     => 'post',
								'description' => 'Post type name, for example post or page. Defaults to post.',
							),
						),
						$fields
					),
				),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => $summary_properties,
				),
				'execute_callback'    => array( self::class, 'vk_ai_connector_core_create_draft' ),
				'permission_callback' => array( self::class, 'vk_ai_connector_core_can_create_draft' ),
				'meta'                => array(
					'annotations' => array(
						'readonly'    => false,
						'destructive' => false,
						'idempotent'  => false,
					),
				),
			)
		);

		\VektorInc\AiConnectorCore\Mcp\AbilityCategory::vk_ai_connector_core_register_ability(
			self::VK_AI_CONNECTOR_CORE_UPDATE_POST_ABILITY,
			array(
				'label'               => __( 'Update post', 'vk-ai-connector-core' ),
				'description'         => implode(
					' ',
					array(
						__( 'Rewrites an existing post, including a published one, and returns its ID, status, edit URL and preview URL.', 'vk-ai-connector-core' ),
						__( 'Fields you omit are left unchanged.', 'vk-ai-connector-core' ),
						__( 'The post status does not change: a draft stays a draft and a published post stays published, and its new content is live immediately.', 'vk-ai-connector-core' ),
						__( 'There is no status input and this tool never publishes or unpublishes.', 'vk-ai-connector-core' ),
						__( 'On post types with revisions enabled, a person can restore the earlier title, content and excerpt from the revision history; the slug, terms and featured image are not restored.', 'vk-ai-connector-core' ),
						__( 'Use search-media to find existing site images before uploading new ones.', 'vk-ai-connector-core' ),
						__( 'Use create-term for missing terms and upload-media or request-media-upload for images. Call get-post first to read the current content.', 'vk-ai-connector-core' ),
					)
				),
				'input_schema'        => array(
					'type'                 => 'object',
					'additionalProperties' => false,
					'required'             => array( 'id' ),
					'properties'           => array_merge(
						array(
							'id' => array(
								'type'        => 'integer',
								'minimum'     => 1,
								'description' => 'ID of the post to rewrite.',
							),
						),
						$fields
					),
				),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array_merge(
						$summary_properties,
						array(
							'updated_fields' => array(
								'type'  => 'array',
								'items' => array( 'type' => 'string' ),
							),
						)
					),
				),
				'execute_callback'    => array( self::class, 'vk_ai_connector_core_update_post' ),
				'permission_callback' => array( self::class, 'vk_ai_connector_core_can_edit_post_input' ),
				'meta'                => array(
					'annotations' => array(
						'readonly'    => false,
						'destructive' => true,
						'idempotent'  => true,
					),
				),
			)
		);

		\VektorInc\AiConnectorCore\Mcp\AbilityCategory::vk_ai_connector_core_register_ability(
			self::VK_AI_CONNECTOR_CORE_PUBLISH_POST_ABILITY,
			array(
				'label'               => __( 'Publish post', 'vk-ai-connector-core' ),
				'description'         => implode(
					' ',
					array(
						__( 'Publishes a post that is a draft or pending review, and returns its ID, status, edit URL, preview URL and public URL.', 'vk-ai-connector-core' ),
						__( 'The post goes live on the site immediately. Posts that are already published, scheduled, private or in the trash are refused, and so is a draft whose date is set in the future.', 'vk-ai-connector-core' ),
						__( 'It cannot schedule a post or unpublish one. If the post has no date yet, WordPress sets the publish date to now.', 'vk-ai-connector-core' ),
						__( 'The connected user must be allowed to edit the post and to publish posts of its type; for example a Contributor cannot.', 'vk-ai-connector-core' ),
						__( 'Confirm with the person before calling it, and call get-post first to check the content.', 'vk-ai-connector-core' ),
					)
				),
				'input_schema'        => array(
					'type'                 => 'object',
					'additionalProperties' => false,
					'required'             => array( 'id' ),
					'properties'           => array(
						'id' => array(
							'type'        => 'integer',
							'minimum'     => 1,
							'description' => 'ID of the draft or pending post to publish.',
						),
					),
				),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array_merge(
						$summary_properties,
						array(
							'permalink' => array( 'type' => 'string' ),
						)
					),
				),
				'execute_callback'    => array( self::class, 'vk_ai_connector_core_publish_post' ),
				'permission_callback' => array( self::class, 'vk_ai_connector_core_can_publish_post_input' ),
				'meta'                => array(
					'annotations' => array(
						'readonly'    => false,
						'destructive' => true,
						'idempotent'  => true,
					),
				),
			)
		);

		\VektorInc\AiConnectorCore\Mcp\AbilityCategory::vk_ai_connector_core_register_ability(
			self::VK_AI_CONNECTOR_CORE_TRASH_POST_ABILITY,
			array(
				'label'               => __( 'Move post to trash', 'vk-ai-connector-core' ),
				'description'         => implode(
					' ',
					array(
						__( 'Moves a post to the trash and returns its ID, the status it had before, and how to restore it.', 'vk-ai-connector-core' ),
						__( 'It never deletes a post permanently. A person can restore it from the trash in the admin screen; it comes back as a draft.', 'vk-ai-connector-core' ),
						__( 'If the post was published, it disappears from the site. Posts already in the trash and media files are refused.', 'vk-ai-connector-core' ),
						__( 'It is refused when the site has the trash disabled, because the post would be deleted for good.', 'vk-ai-connector-core' ),
						__( 'The connected user must be allowed to delete the post. Confirm with the person before calling it.', 'vk-ai-connector-core' ),
					)
				),
				'input_schema'        => array(
					'type'                 => 'object',
					'additionalProperties' => false,
					'required'             => array( 'id' ),
					'properties'           => array(
						'id' => array(
							'type'        => 'integer',
							'minimum'     => 1,
							'description' => 'ID of the post to move to the trash.',
						),
					),
				),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array(
						'id'              => array( 'type' => 'integer' ),
						'post_type'       => array( 'type' => 'string' ),
						'previous_status' => array( 'type' => 'string' ),
						'status'          => array( 'type' => 'string' ),
						'restore'         => array( 'type' => 'string' ),
					),
				),
				'execute_callback'    => array( self::class, 'vk_ai_connector_core_trash_post' ),
				'permission_callback' => array( self::class, 'vk_ai_connector_core_can_trash_post_input' ),
				'meta'                => array(
					'annotations' => array(
						'readonly'    => false,
						'destructive' => true,
						'idempotent'  => false,
					),
				),
			)
		);
	}

	/**
	 * 入力の id の記事を編集してよいユーザーかを返す（記事の取得・書き換えの権限チェック）.
	 *
	 * @param array<string, mixed>|null $input 道具の入力.
	 * @return true|\WP_Error 編集できるなら true。記事が無い・権限が無いときは同じ文言のエラー.
	 * @internal
	 */
	public static function vk_ai_connector_core_can_edit_post_input( $input = null ) {
		$post_id = isset( $input['id'] ) ? (int) $input['id'] : 0;
		$post    = \VektorInc\AiConnectorCore\Content\PostFields::vk_ai_connector_core_get_editable_post( $post_id );
		return is_wp_error( $post ) ? $post : true;
	}

	/**
	 * 記事を取得してよいユーザーかを返す。
	 *
	 * @param array<string, mixed>|null $input 道具の入力.
	 * @return true|\WP_Error 取得できれば true。
	 */
	public static function vk_ai_connector_core_can_get_post_input( $input = null ) {
		return self::vk_ai_connector_core_can_edit_post_input( $input );
	}

	/**
	 * 入力の投稿タイプで、下書きを作ってよいユーザーかを返す.
	 *
	 * @param array<string, mixed>|null $input 道具の入力.
	 * @return true|\WP_Error 作成できるなら true.
	 * @internal
	 */
	public static function vk_ai_connector_core_can_create_draft( $input = null ) {
		$post_type = \VektorInc\AiConnectorCore\Content\PostFields::vk_ai_connector_core_validate_post_type( isset( $input['post_type'] ) ? $input['post_type'] : 'post' );
		if ( is_wp_error( $post_type ) ) {
			return $post_type;
		}

		$post_type_object = get_post_type_object( $post_type );
		if ( ! current_user_can( $post_type_object->cap->create_posts ) ) {
			return \VektorInc\AiConnectorCore\Mcp\AbilityCategory::vk_ai_connector_core_error(
				'forbidden',
				sprintf(
				/* translators: 1: roles of the connected user, 2: post type. */
					__( 'The connected user (roles: %1$s) is not allowed to create posts of the type "%2$s". Connect with a user whose role can create it, such as Author or Editor.', 'vk-ai-connector-core' ),
					\VektorInc\AiConnectorCore\Content\PostTypes::vk_ai_connector_core_get_current_roles_label(),
					$post_type
				),
				403
			);
		}
		return true;
	}

	/**
	 * 記事を1件返す.
	 *
	 * @param array<string, mixed> $input id（記事 ID）を含む入力.
	 * @return array<string, mixed>|\WP_Error 記事の内容。取得できなければエラー.
	 * @internal
	 */
	public static function vk_ai_connector_core_get_post( $input ) {
		$post = \VektorInc\AiConnectorCore\Content\PostFields::vk_ai_connector_core_get_editable_post( isset( $input['id'] ) ? (int) $input['id'] : 0 );
		if ( is_wp_error( $post ) ) {
			return $post;
		}
		return \VektorInc\AiConnectorCore\Content\PostFields::vk_ai_connector_core_format_post_detail( $post );
	}

	/**
	 * 下書きを作る。公開状態は入力で受け取らず、常に draft にする.
	 *
	 * @param array<string, mixed> $input title などを含む入力.
	 * @return array<string, mixed>|\WP_Error 作った記事の ID・状態・URL。失敗したらエラー.
	 * @internal
	 */
	public static function vk_ai_connector_core_create_draft( $input ) {
		// 投稿タイプ・分類・アイキャッチを、記事を作る前に検査する.
		$post_type = \VektorInc\AiConnectorCore\Content\PostFields::vk_ai_connector_core_validate_post_type( isset( $input['post_type'] ) ? $input['post_type'] : 'post' );
		if ( is_wp_error( $post_type ) ) {
			return $post_type;
		}
		$terms = \VektorInc\AiConnectorCore\Content\PostFields::vk_ai_connector_core_validate_terms( $post_type, isset( $input['terms'] ) ? $input['terms'] : array() );
		if ( is_wp_error( $terms ) ) {
			return $terms;
		}
		$media_id = null;
		if ( isset( $input['featured_media'] ) ) {
			$media_id = \VektorInc\AiConnectorCore\Content\PostFields::vk_ai_connector_core_validate_featured_media( $post_type, $input['featured_media'] );
			if ( is_wp_error( $media_id ) ) {
				return $media_id;
			}
		}

		// 下書きとして保存する。本文の \ を壊さないよう wp_slash してから渡す.
		$postarr                = \VektorInc\AiConnectorCore\Content\PostFields::vk_ai_connector_core_build_postarr( $input );
		$postarr['post_type']   = $post_type;
		$postarr['post_status'] = 'draft';
		$post_id                = wp_insert_post( wp_slash( $postarr ), true );
		if ( is_wp_error( $post_id ) ) {
			return $post_id;
		}

		// 分類とアイキャッチを設定する.
		$assigned = \VektorInc\AiConnectorCore\Content\PostFields::vk_ai_connector_core_assign_terms( $post_id, $terms );
		if ( is_wp_error( $assigned ) ) {
			return $assigned;
		}
		if ( null !== $media_id ) {
			\VektorInc\AiConnectorCore\Content\PostFields::vk_ai_connector_core_apply_featured_media( $post_id, $media_id );
		}

		return \VektorInc\AiConnectorCore\Content\PostFields::vk_ai_connector_core_format_post_summary( $post_id );
	}

	/**
	 * 記事を書き換える。指定された項目だけを変え、記事の状態は変えない.
	 *
	 * @param array<string, mixed> $input id と、変えたい項目を含む入力.
	 * @return array<string, mixed>|\WP_Error 記事の ID・状態・URL と変えた項目名。失敗したらエラー.
	 * @internal
	 */
	public static function vk_ai_connector_core_update_post( $input ) {
		$post = \VektorInc\AiConnectorCore\Content\PostFields::vk_ai_connector_core_get_editable_post( isset( $input['id'] ) ? (int) $input['id'] : 0 );
		if ( is_wp_error( $post ) ) {
			return $post;
		}

		// ごみ箱の記事は書き換えない.
		if ( 'trash' === $post->post_status ) {
			return \VektorInc\AiConnectorCore\Mcp\AbilityCategory::vk_ai_connector_core_error(
				'post_in_trash',
				sprintf(
				/* translators: %d: post ID. */
					__( 'The post %d is in the trash, so it cannot be rewritten. Ask a person to restore it from the trash first.', 'vk-ai-connector-core' ),
					$post->ID
				)
			);
		}

		// 指定された分類・アイキャッチを、書き換える前に検査する.
		$terms = \VektorInc\AiConnectorCore\Content\PostFields::vk_ai_connector_core_validate_terms( $post->post_type, isset( $input['terms'] ) ? $input['terms'] : array() );
		if ( is_wp_error( $terms ) ) {
			return $terms;
		}
		$media_id = null;
		if ( isset( $input['featured_media'] ) ) {
			$media_id = \VektorInc\AiConnectorCore\Content\PostFields::vk_ai_connector_core_validate_featured_media( $post->post_type, $input['featured_media'] );
			if ( is_wp_error( $media_id ) ) {
				return $media_id;
			}
		}

		// 指定された項目だけを渡し、保存の前後で記事の状態が変わらないようにする.
		$postarr = \VektorInc\AiConnectorCore\Content\PostFields::vk_ai_connector_core_build_postarr( $input );
		if ( ! empty( $postarr ) ) {
			$postarr['ID'] = $post->ID;
			$result        = self::vk_ai_connector_core_update_post_keeping_status( $postarr, $post );
			if ( is_wp_error( $result ) ) {
				return $result;
			}
		}
		$assigned = \VektorInc\AiConnectorCore\Content\PostFields::vk_ai_connector_core_assign_terms( $post->ID, $terms );
		if ( is_wp_error( $assigned ) ) {
			return $assigned;
		}
		if ( null !== $media_id ) {
			\VektorInc\AiConnectorCore\Content\PostFields::vk_ai_connector_core_apply_featured_media( $post->ID, $media_id );
		}

		// 変えた項目の名前を、入力の指定順で返す.
		$updated_fields = array_values( array_intersect( array( 'title', 'content', 'excerpt', 'slug', 'terms', 'featured_media' ), array_keys( $input ) ) );
		return array_merge(
			\VektorInc\AiConnectorCore\Content\PostFields::vk_ai_connector_core_format_post_summary( $post->ID ),
			array( 'updated_fields' => $updated_fields )
		);
	}

	/**
	 * 記事の状態を変えずに、記事を更新する.
	 *
	 * 注意: post_status を渡さなくても、WordPress は予約時刻が近い（60 秒未満）予約投稿を公開に変える。
	 * それを防ぐため、この記事を保存している間だけ、保存前の状態に戻すフィルターを付ける.
	 *
	 * @param array<string, mixed> $postarr スラッシュ処理前の投稿データ（ID を含む）.
	 * @param WP_Post              $post    更新前の記事.
	 * @return int|\WP_Error 記事 ID。失敗したらエラー.
	 * @internal
	 */
	public static function vk_ai_connector_core_update_post_keeping_status( $postarr, $post ) {
		$keep_status = static function ( $data, $parsed_postarr ) use ( $post ) {
			if ( isset( $parsed_postarr['ID'] ) && (int) $parsed_postarr['ID'] === (int) $post->ID ) {
				$data['post_status'] = $post->post_status;
			}
			return $data;
		};
		add_filter( 'wp_insert_post_data', $keep_status, 100, 2 );

		// 保存が失敗しても必ずフィルターを外す.
		try {
			return wp_update_post( wp_slash( $postarr ), true );
		} finally {
			remove_filter( 'wp_insert_post_data', $keep_status, 100 );
		}
	}

	/**
	 * 入力の id の記事を公開してよいユーザーかを返す（公開の権限チェック）.
	 *
	 * その記事を編集でき、かつ投稿タイプの公開の権限（publish_posts）を持つときだけ許す.
	 *
	 * @param array<string, mixed>|null $input 道具の入力.
	 * @return true|\WP_Error 公開できるなら true。記事が無い・権限が無いときはエラー.
	 * @internal
	 */
	public static function vk_ai_connector_core_can_publish_post_input( $input = null ) {
		$post = \VektorInc\AiConnectorCore\Content\PostFields::vk_ai_connector_core_get_editable_post( isset( $input['id'] ) ? (int) $input['id'] : 0 );
		if ( is_wp_error( $post ) ) {
			return $post;
		}

		$post_type_object = get_post_type_object( $post->post_type );
		if ( ! $post_type_object || ! current_user_can( $post_type_object->cap->publish_posts ) ) {
			return \VektorInc\AiConnectorCore\Mcp\AbilityCategory::vk_ai_connector_core_error(
				'forbidden',
				sprintf(
				/* translators: 1: roles of the connected user, 2: post type. */
					__( 'The connected user (roles: %1$s) is not allowed to publish posts of the type "%2$s". A person with a role that can publish, such as Editor, must publish it, or connect with such a user.', 'vk-ai-connector-core' ),
					\VektorInc\AiConnectorCore\Content\PostTypes::vk_ai_connector_core_get_current_roles_label(),
					$post->post_type
				),
				403
			);
		}
		return true;
	}

	/**
	 * 下書き・レビュー待ちの記事を公開する.
	 *
	 * @param array<string, mixed> $input id（記事 ID）を含む入力.
	 * @return array<string, mixed>|\WP_Error 記事の ID・状態・URL と公開 URL。公開できなければエラー.
	 * @internal
	 */
	public static function vk_ai_connector_core_publish_post( $input ) {
		$post = \VektorInc\AiConnectorCore\Content\PostFields::vk_ai_connector_core_get_editable_post( isset( $input['id'] ) ? (int) $input['id'] : 0 );
		if ( is_wp_error( $post ) ) {
			return $post;
		}

		// 下書きとレビュー待ちだけを公開する。それ以外は、状態を添えて断る.
		if ( ! in_array( $post->post_status, array( 'draft', 'pending' ), true ) ) {
			return \VektorInc\AiConnectorCore\Mcp\AbilityCategory::vk_ai_connector_core_error(
				'post_not_publishable',
				sprintf(
				/* translators: 1: post ID, 2: current post status. */
					__( 'The post %1$d has the status "%2$s", so it cannot be published with this tool. Only posts that are a draft or pending review can be published; scheduling, unpublishing and restoring from the trash are done by a person in the editor.', 'vk-ai-connector-core' ),
					$post->ID,
					$post->post_status
				)
			);
		}

		// 日時が未来に設定された記事は、公開すると WordPress 本体が予約投稿に変えてしまう。予約はしない仕様のため、変更せずに断る.
		if ( self::vk_ai_connector_core_is_scheduled_date( $post ) ) {
			return \VektorInc\AiConnectorCore\Mcp\AbilityCategory::vk_ai_connector_core_error(
				'post_date_in_future',
				sprintf(
				/* translators: 1: post ID, 2: publish date (UTC). */
					__( 'The post %1$d has its date set in the future (%2$s UTC), so publishing it would only schedule it, and this tool does not schedule posts. Nothing was changed. Ask a person to schedule it or change its date in the editor.', 'vk-ai-connector-core' ),
					$post->ID,
					$post->post_date_gmt
				)
			);
		}

		// 日付が未設定の下書きの公開日時は、WordPress 本体に任せる.
		$result = wp_update_post(
			array(
				'ID'          => $post->ID,
				'post_status' => 'publish',
			),
			true
		);
		if ( is_wp_error( $result ) ) {
			return $result;
		}

		// 他のプラグインのフィルターなどで公開されなかったときに、成功と報告しない.
		if ( 'publish' !== get_post_status( $post->ID ) ) {
			return \VektorInc\AiConnectorCore\Mcp\AbilityCategory::vk_ai_connector_core_error(
				'publish_failed',
				sprintf(
				/* translators: %d: post ID. */
					__( 'The post %d could not be confirmed as published. Check the post in the admin screen, or ask a person to publish it.', 'vk-ai-connector-core' ),
					$post->ID
				),
				500
			);
		}

		$permalink = get_permalink( $post->ID );
		return array_merge(
			\VektorInc\AiConnectorCore\Content\PostFields::vk_ai_connector_core_format_post_summary( $post->ID ),
			array( 'permalink' => $permalink ? $permalink : '' )
		);
	}

	/**
	 * 記事の日時が、公開すると予約投稿になる未来に設定されているかを返す.
	 *
	 * 日付が未設定の下書き（post_date_gmt が 0000-00-00 00:00:00）は、公開時に WordPress が今の日時を入れるため対象外.
	 *
	 * @param WP_Post $post 記事.
	 * @return bool 予約投稿になる日時なら true.
	 * @internal
	 */
	public static function vk_ai_connector_core_is_scheduled_date( $post ) {
		if ( empty( $post->post_date_gmt ) || 0 === strpos( $post->post_date_gmt, '0000-00-00' ) ) {
			return false;
		}
		$timestamp = strtotime( $post->post_date_gmt . ' UTC' );
		return false !== $timestamp && $timestamp - time() >= MINUTE_IN_SECONDS;
	}

	/**
	 * 入力の id の記事を、ゴミ箱に移してよいユーザーかを返す（権限チェック）.
	 *
	 * @param array<string, mixed>|null $input 道具の入力.
	 * @return true|\WP_Error 移せるなら true。記事が無い・対象外・権限が無いときは同じ文言のエラー.
	 * @internal
	 */
	public static function vk_ai_connector_core_can_trash_post_input( $input = null ) {
		$post = self::vk_ai_connector_core_get_trashable_post( isset( $input['id'] ) ? (int) $input['id'] : 0 );
		return is_wp_error( $post ) ? $post : true;
	}

	/**
	 * 現在のユーザーが削除してよい、AI の扱える対象の記事を取得する.
	 *
	 * 添付ファイル（許可リストに加えられていても）と、AI の扱える投稿タイプでない記事は対象外.
	 *
	 * @param int $post_id 記事 ID.
	 * @return WP_Post|\WP_Error 記事。無い・対象外・削除の権限が無いときは同じ文言のエラー.
	 * @internal
	 */
	public static function vk_ai_connector_core_get_trashable_post( $post_id ) {
		$post = get_post( (int) $post_id );
		// 添付ファイルは、許可リストの設定にかかわらずゴミ箱の対象外にする.
		if ( ! $post || 'attachment' === $post->post_type || ! \VektorInc\AiConnectorCore\Content\PostTypes::vk_ai_connector_core_is_allowed_post_type( $post->post_type ) || ! current_user_can( 'delete_post', $post->ID ) ) {
			return \VektorInc\AiConnectorCore\Mcp\AbilityCategory::vk_ai_connector_core_error(
				'post_not_deletable',
				sprintf(
				/* translators: %d: post ID. */
					__( 'No post with ID %d exists, or the connected user is not allowed to delete it. Check the ID, or connect with a user whose role can delete this post (for example Editor).', 'vk-ai-connector-core' ),
					(int) $post_id
				),
				404
			);
		}
		return $post;
	}

	/**
	 * このサイトでゴミ箱が使えるかを確かめる.
	 *
	 * ゴミ箱が無効（EMPTY_TRASH_DAYS が 0）だと、WordPress の wp_trash_post() は記事を完全に削除してしまう.
	 *
	 * @param int|null $trash_days ゴミ箱に置く日数。null なら定数 EMPTY_TRASH_DAYS を使う（テストで値を渡すための引数）.
	 * @return true|\WP_Error 使えるなら true。無効ならエラー.
	 * @internal
	 */
	public static function vk_ai_connector_core_check_trash_enabled( $trash_days = null ) {
		if ( null === $trash_days ) {
			$trash_days = defined( 'EMPTY_TRASH_DAYS' ) ? (int) EMPTY_TRASH_DAYS : 0;
		}
		if ( (int) $trash_days > 0 ) {
			return true;
		}
		return \VektorInc\AiConnectorCore\Mcp\AbilityCategory::vk_ai_connector_core_error(
			'trash_disabled',
			__( 'This site has the trash disabled, so a post moved to the trash would be deleted permanently. Nothing was changed. Ask a person to delete it in the admin screen if that is really intended.', 'vk-ai-connector-core' )
		);
	}

	/**
	 * 記事をゴミ箱に移す。完全な削除はしない.
	 *
	 * @param array<string, mixed> $input id（記事 ID）を含む入力.
	 * @return array<string, mixed>|\WP_Error 記事の ID・移す前の状態・元に戻す方法。移せなければエラー.
	 * @internal
	 */
	public static function vk_ai_connector_core_trash_post( $input ) {
		$post = self::vk_ai_connector_core_get_trashable_post( isset( $input['id'] ) ? (int) $input['id'] : 0 );
		if ( is_wp_error( $post ) ) {
			return $post;
		}

		if ( 'trash' === $post->post_status ) {
			return \VektorInc\AiConnectorCore\Mcp\AbilityCategory::vk_ai_connector_core_error(
				'post_in_trash',
				sprintf(
				/* translators: %d: post ID. */
					__( 'The post %d is already in the trash. Nothing was changed and no action is needed.', 'vk-ai-connector-core' ),
					$post->ID
				)
			);
		}

		// ゴミ箱が無効だと wp_trash_post() が完全に削除するため、呼ぶ前に断る.
		$enabled = self::vk_ai_connector_core_check_trash_enabled();
		if ( is_wp_error( $enabled ) ) {
			return $enabled;
		}

		$previous_status = $post->post_status;
		wp_trash_post( $post->ID );

		// フィルターなどで移されなかったときに、成功と報告しないよう、実際の状態を読み直して確かめる.
		if ( 'trash' !== get_post_status( $post->ID ) ) {
			return \VektorInc\AiConnectorCore\Mcp\AbilityCategory::vk_ai_connector_core_error(
				'trash_failed',
				sprintf(
				/* translators: %d: post ID. */
					__( 'The post %d could not be confirmed as moved to the trash. Check the post in the admin screen, or ask a person to move it to the trash.', 'vk-ai-connector-core' ),
					$post->ID
				),
				500
			);
		}

		return array(
			'id'              => (int) $post->ID,
			'post_type'       => $post->post_type,
			'previous_status' => $previous_status,
			'status'          => 'trash',
			'restore'         => __( 'A person can restore it from the trash in the admin screen. It comes back as a draft, and must be published again.', 'vk-ai-connector-core' ),
		);
	}
}
