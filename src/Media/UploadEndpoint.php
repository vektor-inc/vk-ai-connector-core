<?php
/**
 * 案 D: curl で送られた画像を受け取る REST の受け口.
 *
 * @package vk-ai-connector-core
 */

namespace VektorInc\AiConnectorCore\Media;

/**
 * 内部用の機能クラス。
 *
 * @internal
 */
class UploadEndpoint {
	/**
	 * 受け口の REST ルートを登録する.
	 *
	 * @return void
	 * @internal
	 */
	public static function vk_ai_connector_core_register_upload_route() {
		register_rest_route(
			\VektorInc\AiConnectorCore\Media\UploadToken::VK_AI_CONNECTOR_CORE_REST_NAMESPACE,
			'/media-upload/(?P<token>[0-9a-f]{48})',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( self::class, 'vk_ai_connector_core_handle_upload_request' ),
				'permission_callback' => array( self::class, 'vk_ai_connector_core_check_upload_request' ),
			)
		);
	}

	/**
	 * 受け口の認可: トークンの照合と、発行ユーザーの権限の再確認を行う.
	 *
	 * ログイン済みの別ユーザーが他人のトークンを使うことは断る（発行ユーザーにだけ紐づけるため）.
	 *
	 * @param \WP_REST_Request $request リクエスト.
	 * @return true|\WP_Error 受け付けてよければ true.
	 * @internal
	 */
	public static function vk_ai_connector_core_check_upload_request( $request ) {
		$record = \VektorInc\AiConnectorCore\Media\UploadToken::vk_ai_connector_core_find_upload_token( $request['token'] );
		if ( is_wp_error( $record ) ) {
			return $record;
		}

		// 別のユーザーでログインしている場合は断る.
		$current_user_id = get_current_user_id();
		if ( 0 !== $current_user_id && $current_user_id !== (int) $record['user_id'] ) {
			return \VektorInc\AiConnectorCore\Mcp\AbilityCategory::vk_ai_connector_core_error(
				'upload_token_user_mismatch',
				__( 'This upload URL was issued to another user. Call request-media-upload with the connected user and use the URL it returns.', 'vk-ai-connector-core' ),
				403
			);
		}

		// 発行したユーザーが、今も画像を登録できるかを再確認する.
		if ( ! user_can( (int) $record['user_id'], 'upload_files' ) ) {
			return \VektorInc\AiConnectorCore\Mcp\AbilityCategory::vk_ai_connector_core_error(
				'cannot_upload',
				__( 'The user who requested this upload URL is no longer allowed to upload files. Ask an administrator to check the role of the connected user.', 'vk-ai-connector-core' ),
				403
			);
		}
		if ( ! \VektorInc\AiConnectorCore\Permissions\AiPermissions::allows( (int) $record['user_id'], 'image' ) ) {
			return \VektorInc\AiConnectorCore\Permissions\AiPermissions::denied( (int) $record['user_id'], 'image' );
		}
		return true;
	}

	/**
	 * 受け取った画像を登録する.
	 *
	 * トークンを使い切りにしてから、発行ユーザーとして登録する。案 A と同じサイズ上限・形式検査を使う.
	 *
	 * @param \WP_REST_Request $request リクエスト（本文が画像のバイト列）.
	 * @return \WP_REST_Response|\WP_Error 登録した画像の情報。問題があればエラー.
	 * @internal
	 */
	public static function vk_ai_connector_core_handle_upload_request( $request ) {
		$token  = $request['token'];
		$record = \VektorInc\AiConnectorCore\Media\UploadToken::vk_ai_connector_core_find_upload_token( $token );
		if ( is_wp_error( $record ) ) {
			return $record;
		}

		// 先に使用済みにする。別のリクエストが先に使っていたら断る.
		if ( ! \VektorInc\AiConnectorCore\Media\UploadToken::vk_ai_connector_core_consume_upload_token( $token ) ) {
			return \VektorInc\AiConnectorCore\Media\UploadToken::vk_ai_connector_core_find_upload_token( '' );
		}

		// 登録の間だけ、発行ユーザーとして動かす（添付ファイルの作成者を正しくするため）.
		$previous_user_id = get_current_user_id();
		wp_set_current_user( (int) $record['user_id'] );

		$result = self::vk_ai_connector_core_register_uploaded_image( $request->get_body(), $record );

		wp_set_current_user( $previous_user_id );

		if ( is_wp_error( $result ) ) {
			return $result;
		}
		return new \WP_REST_Response( $result, 201 );
	}

	/**
	 * 発行ユーザーの権限を確かめたうえで、受け取ったバイト列を画像として登録する.
	 *
	 * @param string               $binary 受け取った本文（画像のバイト列）.
	 * @param array<string, mixed> $record トークンに紐づく情報.
	 * @return array<string, mixed>|\WP_Error 登録した画像の情報。問題があればエラー.
	 * @internal
	 */
	public static function vk_ai_connector_core_register_uploaded_image( $binary, $record ) {
		$permission = \VektorInc\AiConnectorCore\Media\ImageUpload::vk_ai_connector_core_check_image_permission( (int) $record['post_id'] );
		if ( is_wp_error( $permission ) ) {
			return $permission;
		}
		return \VektorInc\AiConnectorCore\Media\ImageUpload::vk_ai_connector_core_register_image(
			$binary,
			$record['filename'],
			array(
				'max_bytes'    => \VektorInc\AiConnectorCore\Media\ImageUpload::vk_ai_connector_core_get_max_image_bytes( 'direct' ),
				'ai_generated' => isset( $record['ai_generated'] ) && true === $record['ai_generated'],
				'alt_text'     => $record['alt_text'],
				'title'        => $record['title'],
				'post_id'      => (int) $record['post_id'],
			)
		);
	}
}
