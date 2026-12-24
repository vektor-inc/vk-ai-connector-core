<?php
/**
 * 案 D: 手元から直接画像を送るための、1 回限り・短期限の送り先 URL を発行する道具（Ability）.
 *
 * @package vk-ai-connector-core
 */

namespace VektorInc\AiConnectorCore\Media;

/**
 * 内部用の機能クラス。
 *
 * @internal
 */
class UploadToken {
	/**
	 * 道具の名前（送り先 URL の発行）.
	 */
	public const VK_AI_CONNECTOR_CORE_REQUEST_MEDIA_UPLOAD_ABILITY = 'vk-ai-connector-core/request-media-upload';

	/**
	 * 送り先 URL の有効期間の既定（秒）.
	 */
	public const VK_AI_CONNECTOR_CORE_UPLOAD_TOKEN_TTL = 600;

	/**
	 * REST の名前空間.
	 */
	public const VK_AI_CONNECTOR_CORE_REST_NAMESPACE = 'vk-ai-connector-core/v1';

	/**
	 * 送り先 URL の有効期間（秒）を返す。フィルター vk_ai_connector_core_upload_token_ttl で変えられる.
	 *
	 * @return int 有効期間（秒）.
	 * @internal
	 */
	public static function vk_ai_connector_core_get_upload_token_ttl() {
		/**
		 * 画像の送り先 URL の有効期間（秒）を変更する.
		 *
		 * @param int $ttl 有効期間（秒）。既定は 600.
		 */
		return max( 1, (int) apply_filters( 'vk_ai_connector_core_upload_token_ttl', self::VK_AI_CONNECTOR_CORE_UPLOAD_TOKEN_TTL ) );
	}

	/**
	 * トークンの保存先（transient）のキーを返す.
	 *
	 * トークンの先頭 16 文字を探すための ID として使う（残りは推測できない乱数）.
	 *
	 * @param string $token トークン.
	 * @return string transient のキー.
	 * @internal
	 */
	public static function vk_ai_connector_core_get_upload_token_key( $token ) {
		return 'vk_ai_connector_core_upload_' . substr( $token, 0, 16 );
	}

	/**
	 * 推測できないトークンを作り、発行ユーザーと送る画像の情報に紐づけて保存する.
	 *
	 * トークン自体は保存せず、ハッシュだけを保存する.
	 *
	 * @param int                  $user_id 発行ユーザーの ID.
	 * @param array<string, mixed> $context filename・alt_text・title・post_id.
	 * @return string トークン（48 文字の 16 進数）.
	 * @internal
	 */
	public static function vk_ai_connector_core_create_upload_token( $user_id, $context ) {
		$token = bin2hex( random_bytes( 24 ) );

		$record = array(
			'ai_generated' => isset( $context['ai_generated'] ) && true === $context['ai_generated'],
			'user_id'      => (int) $user_id,
			'hash'         => hash( 'sha256', $token ),
			'expires_at'   => time() + self::vk_ai_connector_core_get_upload_token_ttl(),
			'filename'     => (string) $context['filename'],
			'alt_text'     => isset( $context['alt_text'] ) ? (string) $context['alt_text'] : '',
			'title'        => isset( $context['title'] ) ? (string) $context['title'] : '',
			'post_id'      => isset( $context['post_id'] ) ? (int) $context['post_id'] : 0,
		);
		set_transient( self::vk_ai_connector_core_get_upload_token_key( $token ), $record, self::vk_ai_connector_core_get_upload_token_ttl() );
		return $token;
	}

	/**
	 * トークンを照合して、紐づく情報を返す（使い切りにはしない）.
	 *
	 * ハッシュの比較は定数時間（hash_equals）で行う。存在しない・使用済み・期限切れ・不一致は、区別せず同じエラーにする.
	 *
	 * @param string $token 送られてきたトークン.
	 * @return array<string, mixed>|\WP_Error 保存してある情報。無効ならエラー.
	 * @internal
	 */
	public static function vk_ai_connector_core_find_upload_token( $token ) {
		$invalid = \VektorInc\AiConnectorCore\Mcp\AbilityCategory::vk_ai_connector_core_error(
			'invalid_upload_token',
			__( 'This upload URL is invalid, expired or already used. Each URL works once and only for a few minutes. Call request-media-upload again to get a new one.', 'vk-ai-connector-core' ),
			403
		);

		if ( ! is_string( $token ) || ! preg_match( '/^[0-9a-f]{48}$/', $token ) ) {
			return $invalid;
		}
		$record = get_transient( self::vk_ai_connector_core_get_upload_token_key( $token ) );
		if ( ! is_array( $record ) || ! isset( $record['hash'], $record['expires_at'], $record['user_id'] ) ) {
			return $invalid;
		}
		if ( ! hash_equals( (string) $record['hash'], hash( 'sha256', $token ) ) || (int) $record['expires_at'] < time() ) {
			return $invalid;
		}
		return $record;
	}

	/**
	 * トークンを使用済みにする（保存してある情報を消す）.
	 *
	 * @param string $token トークン.
	 * @return bool 消せたら true。既に無ければ false（別のリクエストが先に使った）.
	 * @internal
	 */
	public static function vk_ai_connector_core_consume_upload_token( $token ) {
		return (bool) delete_transient( self::vk_ai_connector_core_get_upload_token_key( $token ) );
	}

	/**
	 * 画像の送り先 URL を返す.
	 *
	 * @param string $token トークン.
	 * @return string 送り先の URL.
	 * @internal
	 */
	public static function vk_ai_connector_core_get_upload_url( $token ) {
		return rest_url( self::VK_AI_CONNECTOR_CORE_REST_NAMESPACE . '/media-upload/' . $token );
	}

	/**
	 * 送り先 URL を発行する道具（request-media-upload）を登録する.
	 *
	 * @return void
	 * @internal
	 */
	public static function vk_ai_connector_core_register_request_media_upload_ability() {
		\VektorInc\AiConnectorCore\Mcp\AbilityCategory::vk_ai_connector_core_register_ability(
			self::VK_AI_CONNECTOR_CORE_REQUEST_MEDIA_UPLOAD_ABILITY,
			array(
				'label'               => __( 'Request media upload URL', 'vk-ai-connector-core' ),
				'description'         => implode(
					' ',
					array(
						__( 'Issues a one-time, short-lived upload URL for an image of any size up to the server limit, for photos that are too big for upload-media.', 'vk-ai-connector-core' ),
						__( 'It does not upload anything itself: after calling it, run the returned curl_command in a shell on the machine that has the file (replace the path placeholder), and the server responds with the attachment ID and URL.', 'vk-ai-connector-core' ),
						__( 'The URL works once, only for the user who requested it, and expires after the returned number of seconds; if the upload fails you must request a new URL.', 'vk-ai-connector-core' ),
						__( 'Only JPEG, PNG, GIF and WebP are accepted. Set alt_text here, because the curl step cannot carry it.', 'vk-ai-connector-core' ),
						__( 'Pass the returned attachment ID as featured_media to create-draft or update-post. The connected user must be allowed to upload files.', 'vk-ai-connector-core' ),
					)
				),
				'input_schema'        => array(
					'type'                 => 'object',
					'additionalProperties' => false,
					'required'             => array( 'filename' ),
					'properties'           => array(
						'ai_generated' => array(
							'type'        => 'boolean',
							'description' => 'Set true only when you generated the image yourself. Omit for user-provided images or images of unknown origin.',
						),
						'filename'     => array(
							'type'        => 'string',
							'minLength'   => 1,
							'maxLength'   => 200,
							'description' => 'File name of the image you will send, with an extension that matches the content, for example photo.jpg.',
						),
						'alt_text'     => array(
							'type'        => 'string',
							'maxLength'   => 1000,
							'description' => 'Alternative text describing the image, for accessibility. Strongly recommended.',
						),
						'title'        => array(
							'type'        => 'string',
							'maxLength'   => 200,
							'description' => 'Media library title. Defaults to the file name.',
						),
						'post_id'      => array(
							'type'        => 'integer',
							'minimum'     => 1,
							'description' => 'Optional ID of a post to attach the image to (the user must be allowed to edit it).',
						),
					),
				),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array(
						'upload_url'    => array( 'type' => 'string' ),
						'method'        => array( 'type' => 'string' ),
						'expires_in'    => array( 'type' => 'integer' ),
						'max_bytes'     => array( 'type' => 'integer' ),
						'curl_command'  => array( 'type' => 'string' ),
						'result_fields' => array( 'type' => 'string' ),
					),
				),
				'execute_callback'    => array( self::class, 'vk_ai_connector_core_request_media_upload' ),
				'permission_callback' => array( \VektorInc\AiConnectorCore\Media\ImageUpload::class, 'vk_ai_connector_core_can_upload_media' ),
				'meta'                => array(
					'annotations' => array(
						'readonly'    => false,
						'destructive' => false,
						'idempotent'  => false,
					),
				),
			)
		);
	}

	/**
	 * 送り先 URL を発行する.
	 *
	 * @param array<string, mixed> $input filename・alt_text・title・post_id を含む入力.
	 * @return array<string, mixed> upload_url・method・expires_in・max_bytes・curl_command・result_fields.
	 * @internal
	 */
	public static function vk_ai_connector_core_request_media_upload( $input ) {
		// ファイル名の拡張子が登録できる形式かを、送る前に確かめる.
		$name     = sanitize_file_name( wp_basename( (string) $input['filename'] ) );
		$filetype = wp_check_filetype( $name );
		$allowed  = \VektorInc\AiConnectorCore\Media\ImageUpload::vk_ai_connector_core_get_allowed_image_mime_types();
		if ( ! $filetype['type'] || ! in_array( $filetype['type'], $allowed, true ) ) {
			return \VektorInc\AiConnectorCore\Mcp\AbilityCategory::vk_ai_connector_core_error(
				'unsupported_image',
				sprintf(
				/* translators: 1: file name, 2: allowed types. */
					__( 'The file name "%1$s" does not have an extension of a supported image. Only %2$s are accepted. Use a name such as photo.jpg.', 'vk-ai-connector-core' ),
					$name,
					implode( ', ', $allowed )
				),
				415
			);
		}

		// トークンを発行して、実行できる curl のコマンドを組み立てる.
		$token = self::vk_ai_connector_core_create_upload_token(
			get_current_user_id(),
			array(
				'ai_generated' => isset( $input['ai_generated'] ) && true === $input['ai_generated'],
				'filename'     => $name,
				'alt_text'     => isset( $input['alt_text'] ) ? $input['alt_text'] : '',
				'title'        => isset( $input['title'] ) ? $input['title'] : '',
				'post_id'      => isset( $input['post_id'] ) ? (int) $input['post_id'] : 0,
			)
		);
		$url   = self::vk_ai_connector_core_get_upload_url( $token );
		return array(
			'upload_url'    => $url,
			'method'        => 'POST',
			'expires_in'    => self::vk_ai_connector_core_get_upload_token_ttl(),
			'max_bytes'     => \VektorInc\AiConnectorCore\Media\ImageUpload::vk_ai_connector_core_get_max_image_bytes( 'direct' ),
			'curl_command'  => sprintf( "curl -sS -X POST -H 'Content-Type: application/octet-stream' --data-binary @/path/to/%s %s", $name, escapeshellarg( $url ) ),
			'result_fields' => 'The response is JSON with id (attachment ID), url, alt_text, ai_generated (boolean), mime_type, width and height. On failure it is JSON with code and message.',
		);
	}
}
