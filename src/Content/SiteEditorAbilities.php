<?php
/**
 * サイトエディターの既存コンテンツを操作する道具。
 *
 * @package vk-ai-connector-core
 */

namespace VektorInc\AiConnectorCore\Content;

use VektorInc\AiConnectorCore\Mcp\AbilityCategory;

/** サイトエディターの保存処理を本体 REST API に委譲する。 */
class SiteEditorAbilities {
	/**
	 * 対象と REST コレクションの対応を返す。
	 *
	 * @return array 対象の定義。
	 */
	public static function resources() {
		return array(
			'template'      => array(
				'route' => 'templates',
				'type'  => 'wp_template',
			),
			'template-part' => array(
				'route' => 'template-parts',
				'type'  => 'wp_template_part',
			),
			'navigation'    => array(
				'route' => 'navigation',
				'type'  => 'wp_navigation',
			),
		);
	}

	/**
	 * 一覧・取得・更新とテンプレートのリセットを登録する。
	 *
	 * @return void
	 */
	public static function register() {
		$descriptions = array(
			'list'   => __( 'Lists existing site editor content with raw block markup; navigation is paginated, templates return the complete current-theme collection.', 'vk-ai-connector-core' ),
			'get'    => __( 'Gets existing site editor content with raw block markup.', 'vk-ai-connector-core' ),
			'update' => __( 'Replaces existing block markup; changes appear on the live site immediately.', 'vk-ai-connector-core' ),
			'reset'  => __( 'Permanently deletes template customizations and revision history and restores the theme file content; this cannot be undone.', 'vk-ai-connector-core' ),
		);
		foreach ( self::resources() as $entity => $definition ) {
			$operations = 'navigation' === $entity ? array( 'list', 'get', 'update' ) : array( 'list', 'get', 'update', 'reset' );
			foreach ( $operations as $operation ) {
				$name     = $operation . '-' . ( 'list' === $operation ? $definition['route'] : $entity );
				$readonly = in_array( $operation, array( 'list', 'get' ), true );
				$fields   = array();
				$required = array();
				if ( 'list' === $operation ) {
					$fields = 'navigation' !== $entity ? array() : array(
						'page'     => array(
							'type'    => 'integer',
							'minimum' => 1,
							'default' => 1,
						),
						'per_page' => array(
							'type'    => 'integer',
							'minimum' => 1,
							'maximum' => 100,
							'default' => 100,
						),
					);
				} else {
					$fields['id'] = 'navigation' === $entity ? array(
						'type'    => 'integer',
						'minimum' => 1,
					) : array(
						'type'        => 'string',
						'description' => 'Current theme ID in theme//slug format, returned by the list operation.',
					);
					$required[]   = 'id';
				}
				if ( 'update' === $operation ) {
					$fields['content'] = array(
						'type'        => 'string',
						'description' => 'Complete block markup replacing the existing content. Changes appear immediately.',
					);
					$required[]        = 'content';
				}
				AbilityCategory::vk_ai_connector_core_register_ability(
					'vk-ai-connector-core/' . $name,
					array(
						'label'               => \VektorInc\AiConnectorCore\Permissions\AiPermissions::items()[ str_replace( '-', '_', $name ) ]['label'],
						'description'         => $descriptions[ $operation ],
						'input_schema'        => array(
							'type'                 => 'object',
							'additionalProperties' => false,
							'properties'           => $fields,
							'required'             => $required,
						),
						'output_schema'       => array(
							'type'       => 'object',
							'properties' => 'list' === $operation ? array(
								'items' => array(
									'type'  => 'array',
									'items' => array( 'type' => 'object' ),
								),
								'total' => array( 'type' => 'integer' ),
							) : array(
								'id'      => array( 'type' => 'navigation' === $entity ? 'integer' : 'string' ),
								'content' => array( 'type' => 'object' ),
								'source'  => array( 'type' => 'string' ),
							),
						),
						'permission_callback' => array( self::class, 'can_operate' ),
						'execute_callback'    => static function ( $input ) use ( $entity, $operation ) {
							return self::execute( $input, $entity, $operation );
						},
						'meta'                => array(
							'annotations' => array(
								'readonly'    => $readonly,
								'destructive' => ! $readonly,
								'idempotent'  => true,
							),
						),
					)
				);
			}
		}
	}

	/**
	 * 読み取りも含めて外観の編集権限を確認する。
	 *
	 * @return true|\WP_Error 許可またはエラー。
	 */
	public static function can_operate() {
		return current_user_can( 'edit_theme_options' ) ? true : AbilityCategory::vk_ai_connector_core_error( 'site_editor_forbidden', __( 'You cannot edit the site appearance; ask an administrator to perform this operation.', 'vk-ai-connector-core' ), 403 );
	}

	/**
	 * 対象と復元元を検証し、更新前の履歴を確保して本体の REST 操作を実行する。
	 *
	 * @param array  $input 入力.
	 * @param string $entity 対象.
	 * @param string $operation 操作.
	 * @return array|\WP_Error REST データまたはエラー。
	 */
	public static function execute( $input, $entity, $operation ) {
		$definition  = self::resources()[ $entity ];
		$is_template = 'navigation' !== $entity;
		if ( $is_template && ! wp_is_block_theme() ) {
			return AbilityCategory::vk_ai_connector_core_error( 'block_theme_required', __( 'Template operations require an active block theme.', 'vk-ai-connector-core' ) );
		}

		// 作成や他テーマへの書き込みに流れないよう、既存の対象だけを受け付ける.
		if ( 'list' !== $operation ) {
			$id = $input['id'];
			if ( $is_template ) {
				// 一覧の日本語スラッグを受け付け、デコードで経路になる文字は拒否する.
				$parts = is_string( $id ) ? explode( '//', $id ) : array();
				if ( 2 !== count( $parts ) || get_stylesheet() !== $parts[0]
					|| ! preg_match( '/^(?:[a-zA-Z0-9_\/-]|%[0-9a-fA-F]{2})+$/D', $parts[1] )
					|| ! preg_match( '/^[a-zA-Z0-9_\/\x80-\xff-]+$/D', rawurldecode( $parts[1] ) )
					|| preg_match( '/%2f/i', $parts[1] ) ) {
					return AbilityCategory::vk_ai_connector_core_error( 'invalid_template_id', __( 'Use an ID returned by the current theme template list.', 'vk-ai-connector-core' ) );
				}
				$template = get_block_template( $id, $definition['type'] );
				$exists   = null !== $template;
			} else {
				$post   = get_post( $id );
				$exists = $post && 'wp_navigation' === $post->post_type && 'trash' !== $post->post_status;
			}
			if ( ! $exists ) {
				return AbilityCategory::vk_ai_connector_core_error( 'site_editor_not_found', __( 'The requested site editor content does not exist; list the available items first.', 'vk-ai-connector-core' ), 404 );
			}
			// ファイル取得関数はプラグイン登録にもフォールバックするため、実在情報で判定する.
			if ( 'reset' === $operation && ! $template->has_theme_file ) {
				return AbilityCategory::vk_ai_connector_core_error( 'no_theme_template', __( 'This template has no theme file to restore; nothing was deleted.', 'vk-ai-connector-core' ) );
			}
		}

		// 初回 DB 保存には更新前の履歴が無いため、既存投稿の現在値を保存しておく.
		if ( 'update' === $operation ) {
			$post_id = $is_template ? $template->wp_id : $post->ID;
			if ( $post_id ) {
				$revision = wp_save_post_revision( $post_id );
				if ( is_wp_error( $revision ) ) {
					return $revision;
				}
			}
		}

		// 本体 REST のデコード後も事前確認と同じ ID になるよう、既存の % を保護する.
		$route = '/wp/v2/' . $definition['route'];
		if ( 'list' !== $operation ) {
			$route .= '/' . ( $is_template ? str_replace( '%', '%25', $input['id'] ) : $input['id'] );
		}
		// 内部 REST リクエストでも本体の権限・入力検証・保存フックを通す.
		$reset_custom = 'reset' === $operation && 'custom' === $template->source;
		$request      = new \WP_REST_Request( 'update' === $operation || $reset_custom ? 'POST' : 'GET', $route );
		$params       = array( 'context' => 'edit' );
		if ( 'list' === $operation && ! $is_template ) {
			$params['page']     = $input['page'] ?? 1;
			$params['per_page'] = $input['per_page'] ?? 100;
		} elseif ( 'update' === $operation ) {
			$params['content'] = $input['content'];
		} elseif ( $reset_custom ) {
			$params['source'] = 'theme';
		}
		// GET は本文を参照しないため、取得条件をクエリーに渡す.
		if ( 'GET' === $request->get_method() ) {
			$request->set_query_params( $params );
		} else {
			$request->set_body_params( $params );
		}
		$response = rest_do_request( $request );
		if ( $response->is_error() ) {
			return $response->as_error();
		}
		$data = $response->get_data();
		return 'list' === $operation ? array(
			'items' => $data,
			'total' => (int) ( $response->get_headers()['X-WP-Total'] ?? count( $data ) ),
		) : $data;
	}
}
