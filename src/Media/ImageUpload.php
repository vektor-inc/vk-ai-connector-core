<?php
/**
 * 画像をメディアライブラリに登録する処理（案 A: base64 で直接送る道具と、案 D と共用する検査・登録）.
 *
 * @package vk-ai-connector-core
 */

namespace VektorInc\AiConnectorCore\Media;

/**
 * 内部用の機能クラス。
 *
 * @internal
 */
class ImageUpload {
	/**
	 * 道具の名前（画像の登録。base64 で直接送る）.
	 */
	public const VK_AI_CONNECTOR_CORE_UPLOAD_MEDIA_ABILITY = 'vk-ai-connector-core/upload-media';

	/**
	 * Base64 で送る画像の、既定の上限（バイト）.
	 */
	public const VK_AI_CONNECTOR_CORE_INLINE_IMAGE_MAX_BYTES = 102400;

	/**
	 * 手元から直接送る画像の、既定の上限（バイト）.
	 */
	public const VK_AI_CONNECTOR_CORE_DIRECT_IMAGE_MAX_BYTES = 20971520;

	/**
	 * 登録できる画像の MIME タイプを返す.
	 *
	 * JPEG・PNG・GIF・WebP のうち、WordPress が許可しているものだけ。SVG は含まない.
	 *
	 * @return string[] MIME タイプの一覧.
	 * @internal
	 */
	public static function vk_ai_connector_core_get_allowed_image_mime_types() {
		$candidates = array( 'image/jpeg', 'image/png', 'image/gif', 'image/webp' );
		return array_values( array_intersect( $candidates, get_allowed_mime_types() ) );
	}

	/**
	 * 画像のサイズ上限（バイト）を返す.
	 *
	 * 既定値と、サーバーのアップロード上限（wp_max_upload_size）の小さいほう。フィルター vk_ai_connector_core_max_image_bytes で変えられる.
	 *
	 * @param string $method 送り方。inline（base64 で直接）か direct（手元から直接）.
	 * @return int 上限のバイト数.
	 * @internal
	 */
	public static function vk_ai_connector_core_get_max_image_bytes( $method ) {
		$default = 'inline' === $method ? self::VK_AI_CONNECTOR_CORE_INLINE_IMAGE_MAX_BYTES : self::VK_AI_CONNECTOR_CORE_DIRECT_IMAGE_MAX_BYTES;
		$limit   = min( (int) wp_max_upload_size(), $default );

		/**
		 * 画像のサイズ上限（バイト）を変更する.
		 *
		 * @param int    $limit  上限のバイト数。既定は既定値とサーバーのアップロード上限の小さいほう.
		 * @param string $method 送り方。inline か direct.
		 */
		return (int) apply_filters( 'vk_ai_connector_core_max_image_bytes', $limit, $method );
	}

	/**
	 * バイト数を、メッセージ用の読みやすい文字列にする.
	 *
	 * @param int $bytes バイト数.
	 * @return string 例: 100 KB.
	 * @internal
	 */
	public static function vk_ai_connector_core_format_bytes( $bytes ) {
		return size_format( $bytes, 1 );
	}

	/**
	 * 画像の登録先として、現在のユーザーに必要な権限を確かめる.
	 *
	 * @param int $post_id 画像を紐づける記事 ID。0 なら紐づけない.
	 * @return true|\WP_Error 問題なければ true.
	 * @internal
	 */
	public static function vk_ai_connector_core_check_image_permission( $post_id = 0 ) {
		if ( ! current_user_can( 'upload_files' ) ) {
			return \VektorInc\AiConnectorCore\Mcp\AbilityCategory::vk_ai_connector_core_error(
				'cannot_upload',
				sprintf(
				/* translators: %s: comma-separated role names of the connected user. */
					__( 'The connected user (roles: %s) is not allowed to upload files. Connect with a user whose role can upload files, such as Author or Editor (Contributor cannot).', 'vk-ai-connector-core' ),
					\VektorInc\AiConnectorCore\Content\PostTypes::vk_ai_connector_core_get_current_roles_label()
				),
				403
			);
		}
		if ( $post_id > 0 ) {
			$post = \VektorInc\AiConnectorCore\Content\PostFields::vk_ai_connector_core_get_editable_post( $post_id );
			if ( is_wp_error( $post ) ) {
				return $post;
			}
		}
		return true;
	}

	/**
	 * Base64 の文字列を、厳密に画像のバイト列へ戻す.
	 *
	 * 文字数の上限を先に確かめ、不正な文字や、パディング（末尾の =）の欠けた文字列は断る.
	 *
	 * @param string $data      base64 の文字列.
	 * @param int    $max_bytes 戻したあとの上限（バイト）.
	 * @return string|\WP_Error 画像のバイト列。不正ならエラー.
	 * @internal
	 */
	public static function vk_ai_connector_core_decode_base64_image( $data, $max_bytes ) {
		// 空白や改行は取り除く.
		$clean = preg_replace( '/\s+/', '', (string) $data );

		// 戻す前に、文字数で大きすぎるものを断る（4 文字で 3 バイトになる）.
		$max_chars = (int) ceil( $max_bytes / 3 ) * 4;
		if ( strlen( $clean ) > $max_chars ) {
			return \VektorInc\AiConnectorCore\Mcp\AbilityCategory::vk_ai_connector_core_error(
				'image_too_large',
				sprintf(
				/* translators: 1: base64 text length, 2: allowed length, 3: allowed size. */
					__( 'The base64 text is %1$d characters, but this tool accepts at most %2$d characters (about %3$s). Use request-media-upload and send the file with curl for larger images, or shrink the image.', 'vk-ai-connector-core' ),
					strlen( $clean ),
					$max_chars,
					self::vk_ai_connector_core_format_bytes( $max_bytes )
				),
				413
			);
		}

		// 厳密に戻し、もう一度 base64 にして元の文字列と一致するかで、不正な文字・パディングの欠けを検出する.
		$binary = base64_decode( $clean, true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- 厳密なデコードで画像を取り出す.
		if ( false === $binary || '' === $binary || base64_encode( $binary ) !== $clean ) { // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- 厳密なデコードの検査に使う.
			return \VektorInc\AiConnectorCore\Mcp\AbilityCategory::vk_ai_connector_core_error(
				'invalid_base64',
				__( 'The "data" value is not valid base64 (it contains characters outside the base64 alphabet, or its "=" padding is missing). Send standard base64 of the raw image file, without a "data:" prefix.', 'vk-ai-connector-core' )
			);
		}
		return $binary;
	}

	/**
	 * 画像のバイト列を検査して、メディアライブラリに登録する（案 A と案 D で共用）.
	 *
	 * サイズ上限・形式（JPEG/PNG/GIF/WebP）・中身と拡張子の照合を行い、問題なければ登録する。
	 * 権限の確認は呼び出し側で済ませておくこと.
	 *
	 * @param string               $binary  画像のバイト列.
	 * @param string               $filename 元のファイル名（拡張子で形式を照合する）.
	 * @param array<string, mixed> $options max_bytes（サイズ上限）・alt_text・title・post_id.
	 * @return array<string, mixed>|\WP_Error 登録した画像の情報。問題があればエラー.
	 * @internal
	 */
	public static function vk_ai_connector_core_register_image( $binary, $filename, $options = array() ) {
		$max_bytes = isset( $options['max_bytes'] ) ? (int) $options['max_bytes'] : self::vk_ai_connector_core_get_max_image_bytes( 'direct' );
		$post_id   = isset( $options['post_id'] ) ? (int) $options['post_id'] : 0;
		$size      = strlen( $binary );

		// サイズを検査する.
		if ( 0 === $size ) {
			return \VektorInc\AiConnectorCore\Mcp\AbilityCategory::vk_ai_connector_core_error( 'empty_image', __( 'The image data is empty. Send the raw bytes of the image file.', 'vk-ai-connector-core' ) );
		}
		if ( $size > $max_bytes ) {
			return \VektorInc\AiConnectorCore\Mcp\AbilityCategory::vk_ai_connector_core_error(
				'image_too_large',
				sprintf(
				/* translators: 1: actual size, 2: allowed size. */
					__( 'The image is %1$s, but the limit is %2$s. Shrink or resize the image and try again.', 'vk-ai-connector-core' ),
					self::vk_ai_connector_core_format_bytes( $size ),
					self::vk_ai_connector_core_format_bytes( $max_bytes )
				),
				413
			);
		}

		// 通常の REST リクエストでは未読み込みの管理画面用ファイルを、wp_tempnam() などを呼ぶ前に読み込む.
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';

		// 一時ファイルに書き出す.
		$name     = sanitize_file_name( wp_basename( (string) $filename ) );
		$tmp_file = wp_tempnam( $name );
		if ( ! $tmp_file || false === file_put_contents( $tmp_file, $binary ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- 登録前の一時ファイル.
			return \VektorInc\AiConnectorCore\Mcp\AbilityCategory::vk_ai_connector_core_error( 'temp_file_failed', __( 'The server could not create a temporary file for the image. Check that the temporary directory is writable and try again.', 'vk-ai-connector-core' ), 500 );
		}

		// 形式と、中身・拡張子の照合を行う。通らなければ一時ファイルを消して断る.
		$type_error = self::vk_ai_connector_core_check_image_type( $tmp_file, $name );
		if ( is_wp_error( $type_error ) ) {
			wp_delete_file( $tmp_file );
			return $type_error;
		}

		// メディアライブラリに登録する（成功しても失敗しても一時ファイルは WordPress が処理する）.
		$post_data = array();
		if ( ! empty( $options['title'] ) ) {
			$post_data['post_title'] = sanitize_text_field( $options['title'] );
		}
		$attachment_id = media_handle_sideload(
			array(
				'name'     => $name,
				'tmp_name' => $tmp_file,
			),
			$post_id,
			null,
			$post_data
		);
		if ( is_wp_error( $attachment_id ) ) {
			wp_delete_file( $tmp_file );
			return \VektorInc\AiConnectorCore\Mcp\AbilityCategory::vk_ai_connector_core_error(
				'register_failed',
				sprintf(
				/* translators: %s: error message from WordPress. */
					__( 'WordPress could not register the image: %s', 'vk-ai-connector-core' ),
					$attachment_id->get_error_message()
				),
				500
			);
		}

		// 代替テキストを保存する（メタは wp_slash した値を渡す決まり）.
		$alt_text = isset( $options['alt_text'] ) ? sanitize_text_field( $options['alt_text'] ) : '';
		if ( '' !== $alt_text ) {
			update_post_meta( $attachment_id, '_wp_attachment_image_alt', wp_slash( $alt_text ) );
		}

		if ( isset( $options['ai_generated'] ) && true === $options['ai_generated'] ) {
			update_post_meta( $attachment_id, AiGenerated::META_KEY, '1' );
		}
		return self::vk_ai_connector_core_format_attachment( $attachment_id );
	}

	/**
	 * 一時ファイルの中身と拡張子を照合し、登録してよい画像か検査する.
	 *
	 * JPEG/PNG/GIF/WebP 以外（SVG を含む）と、中身が画像でないもの、拡張子と中身の形式が食い違うものを断る.
	 *
	 * @param string $file_path 一時ファイルのパス.
	 * @param string $name      元のファイル名.
	 * @return true|\WP_Error 登録してよければ true.
	 * @internal
	 */
	public static function vk_ai_connector_core_check_image_type( $file_path, $name ) {
		$allowed = self::vk_ai_connector_core_get_allowed_image_mime_types();

		// 中身が実際に画像かを、ファイルの先頭の情報で確かめる.
		$real_mime = wp_get_image_mime( $file_path );
		if ( ! $real_mime || ! in_array( $real_mime, $allowed, true ) ) {
			return \VektorInc\AiConnectorCore\Mcp\AbilityCategory::vk_ai_connector_core_error(
				'unsupported_image',
				sprintf(
				/* translators: 1: file name, 2: detected type, 3: allowed types. */
					__( 'The file "%1$s" is not a supported image (detected type: %2$s). Only %3$s are accepted; SVG and files that are not really images are refused. Convert the image and try again.', 'vk-ai-connector-core' ),
					$name,
					$real_mime ? $real_mime : 'not an image',
					implode( ', ', $allowed )
				),
				415
			);
		}

		// 拡張子と中身が食い違う（WordPress が名前を直す提案をする）ものは断る.
		$check = wp_check_filetype_and_ext( $file_path, $name );
		if ( empty( $check['ext'] ) || empty( $check['type'] ) || ! empty( $check['proper_filename'] ) || $check['type'] !== $real_mime ) {
			$declared = wp_check_filetype( $name );
			return \VektorInc\AiConnectorCore\Mcp\AbilityCategory::vk_ai_connector_core_error(
				'image_type_mismatch',
				sprintf(
				/* translators: 1: file name, 2: declared type, 3: actual type. */
					__( 'The file name "%1$s" suggests %2$s but the content is %3$s. Use a file name whose extension matches the content (for example .jpg for JPEG) and try again.', 'vk-ai-connector-core' ),
					$name,
					$declared['type'] ? $declared['type'] : 'an unknown type',
					$real_mime
				),
				415
			);
		}
		return true;
	}

	/**
	 * 登録した画像の情報（ID・URL など）を返す.
	 *
	 * @param int $attachment_id 添付ファイルの ID.
	 * @return array<string, mixed> id・url・alt_text・mime_type・file_size・width・height・edit_url.
	 * @internal
	 */
	public static function vk_ai_connector_core_format_attachment( $attachment_id ) {
		$file     = get_attached_file( $attachment_id );
		$metadata = wp_get_attachment_metadata( $attachment_id );
		$edit_url = get_edit_post_link( $attachment_id, 'raw' );
		return array(
			'ai_generated' => AiGenerated::is_marked( $attachment_id ),
			'id'           => (int) $attachment_id,
			'url'          => (string) wp_get_attachment_url( $attachment_id ),
			'alt_text'     => (string) get_post_meta( $attachment_id, '_wp_attachment_image_alt', true ),
			'mime_type'    => (string) get_post_mime_type( $attachment_id ),
			'file_size'    => ( $file && file_exists( $file ) ) ? (int) filesize( $file ) : 0,
			'width'        => isset( $metadata['width'] ) ? (int) $metadata['width'] : 0,
			'height'       => isset( $metadata['height'] ) ? (int) $metadata['height'] : 0,
			'edit_url'     => $edit_url ? $edit_url : '',
		);
	}

	/**
	 * 画像を base64 で直接送る道具（upload-media）を登録する.
	 *
	 * @return void
	 * @internal
	 */
	public static function vk_ai_connector_core_register_upload_media_ability() {
		$limit = self::vk_ai_connector_core_get_max_image_bytes( 'inline' );

		\VektorInc\AiConnectorCore\Mcp\AbilityCategory::vk_ai_connector_core_register_ability(
			self::VK_AI_CONNECTOR_CORE_UPLOAD_MEDIA_ABILITY,
			array(
				'label'               => __( 'Upload media (base64)', 'vk-ai-connector-core' ),
				'description'         => implode(
					' ',
					array(
						__( 'Registers one image in the media library from base64 data and returns its attachment ID and URL.', 'vk-ai-connector-core' ),
						sprintf(
							/* translators: %s: size limit such as 100 KB. */
							__( 'Only for small images: the decoded image must be at most %s, so photos do not fit.', 'vk-ai-connector-core' ),
							self::vk_ai_connector_core_format_bytes( $limit )
						),
						__( 'For larger images use request-media-upload and send the file with curl.', 'vk-ai-connector-core' ),
						__( 'Only JPEG, PNG, GIF and WebP are accepted; SVG and files that are not really images are refused.', 'vk-ai-connector-core' ),
						__( 'It does not attach the image to any post body or featured image: pass the returned ID as featured_media to create-draft or update-post.', 'vk-ai-connector-core' ),
						__( 'The connected user must be allowed to upload files.', 'vk-ai-connector-core' ),
					)
				),
				'input_schema'        => array(
					'type'                 => 'object',
					'additionalProperties' => false,
					'required'             => array( 'data', 'filename' ),
					'properties'           => array(
						'data'         => array(
							'type'        => 'string',
							'description' => 'Standard base64 of the raw image file (no "data:" prefix).',
						),
						'ai_generated' => array(
							'type'        => 'boolean',
							'description' => 'Set true only when you generated the image yourself. Omit for user-provided images or images of unknown origin.',
						),
						'filename'     => array(
							'type'        => 'string',
							'minLength'   => 1,
							'maxLength'   => 200,
							'description' => 'File name with an extension that matches the content, for example logo.png.',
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
				'output_schema'       => self::vk_ai_connector_core_get_attachment_output_schema(),
				'execute_callback'    => array( self::class, 'vk_ai_connector_core_upload_media' ),
				'permission_callback' => array( self::class, 'vk_ai_connector_core_can_upload_media' ),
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
	 * 登録した画像の情報を返す道具の、戻り値のスキーマを返す.
	 *
	 * @return array<string, mixed> JSON Schema.
	 * @internal
	 */
	public static function vk_ai_connector_core_get_attachment_output_schema() {
		return array(
			'type'       => 'object',
			'properties' => array(
				'ai_generated' => array( 'type' => 'boolean' ),
				'id'           => array( 'type' => 'integer' ),
				'url'          => array( 'type' => 'string' ),
				'alt_text'     => array( 'type' => 'string' ),
				'mime_type'    => array( 'type' => 'string' ),
				'file_size'    => array( 'type' => 'integer' ),
				'width'        => array( 'type' => 'integer' ),
				'height'       => array( 'type' => 'integer' ),
				'edit_url'     => array( 'type' => 'string' ),
			),
		);
	}

	/**
	 * 画像を登録してよいユーザーかを返す（upload-media と request-media-upload の権限チェック）.
	 *
	 * @param array<string, mixed>|null $input 道具の入力.
	 * @return true|\WP_Error 登録してよければ true.
	 * @internal
	 */
	public static function vk_ai_connector_core_can_upload_media( $input = null ) {
		return self::vk_ai_connector_core_check_image_permission( isset( $input['post_id'] ) ? (int) $input['post_id'] : 0 );
	}

	/**
	 * Base64 の画像を登録する.
	 *
	 * @param array<string, mixed> $input data・filename・alt_text・title・post_id を含む入力.
	 * @return array<string, mixed>|\WP_Error 登録した画像の情報。問題があればエラー.
	 * @internal
	 */
	public static function vk_ai_connector_core_upload_media( $input ) {
		$max_bytes = self::vk_ai_connector_core_get_max_image_bytes( 'inline' );
		$binary    = self::vk_ai_connector_core_decode_base64_image( $input['data'], $max_bytes );
		if ( is_wp_error( $binary ) ) {
			return $binary;
		}
		return self::vk_ai_connector_core_register_image(
			$binary,
			$input['filename'],
			array(
				'ai_generated' => isset( $input['ai_generated'] ) && true === $input['ai_generated'],
				'max_bytes'    => $max_bytes,
				'alt_text'     => isset( $input['alt_text'] ) ? $input['alt_text'] : '',
				'title'        => isset( $input['title'] ) ? $input['title'] : '',
				'post_id'      => isset( $input['post_id'] ) ? (int) $input['post_id'] : 0,
			)
		);
	}
}
