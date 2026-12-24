<?php
/**
 * 公開条件を満たす画像の読み取り専用検索。
 *
 * @package vk-ai-connector-core
 */

namespace VektorInc\AiConnectorCore\Media;

use VektorInc\AiConnectorCore\Mcp\AbilityCategory;

/**
 * 画像の検索、候補抽出、ページ送りを管理する。
 *
 * @internal
 */
class MediaSearch {
	/**
	 * 道具を共通の認可処理に登録する。
	 *
	 * @return void
	 */
	public static function register() {
		AbilityCategory::vk_ai_connector_core_register_ability(
			'vk-ai-connector-core/search-media',
			array(
				'label'               => __( 'Search site images', 'vk-ai-connector-core' ),
				'description'         => implode(
					' ',
					array(
						__( 'Read-only search of existing site images by words or a same-site page.', 'vk-ai-connector-core' ),
						__( 'Returns image IDs, titles, alt text, filenames, dimensions, aspect ratios, MIME types, thumbnail URLs, candidate reasons, matched fields and parent posts.', 'vk-ai-connector-core' ),
						__( 'Use returned IDs as featured_media or in post content.', 'vk-ai-connector-core' ),
						__( 'Does not return image binary data.', 'vk-ai-connector-core' ),
						__( 'Page images come first; query matches are added, not intersected.', 'vk-ai-connector-core' ),
						__( 'All whitespace-separated words must match across the searchable fields.', 'vk-ai-connector-core' ),
						__( 'To continue, pass the returned next_cursor as cursor and keep the same search conditions.', 'vk-ai-connector-core' ),
					)
				),
				'input_schema'        => array(
					'type'                 => 'object',
					'properties'           => array(
						'query'    => array(
							'type'      => 'string',
							'maxLength' => 100,
						),
						'post_id'  => array(
							'type'    => 'integer',
							'minimum' => 1,
						),
						'post_url' => array(
							'type'      => 'string',
							'minLength' => 1,
						),
						'limit'    => array(
							'type'    => 'integer',
							'minimum' => 1,
							'maximum' => 20,
							'default' => 8,
						),
						'cursor'   => array(
							'type'      => 'string',
							'minLength' => 1,
							'maxLength' => 36,
						),
					),
					'additionalProperties' => false,
				),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array(
						'images'      => array(
							'type'  => 'array',
							'items' => array(
								'type'       => 'object',
								'properties' => array( 'ai_generated' => array( 'type' => 'boolean' ) ),
							),
						),
						'next_cursor' => array( 'type' => 'string' ),
					),
					'required'   => array( 'images' ),
				),
				'permission_callback' => array( self::class, 'permission' ),
				'execute_callback'    => array( self::class, 'search' ),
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
	 * アップロード権限を検索の入口で確認する。
	 *
	 * @return true|\WP_Error 権限判定。
	 */
	public static function permission() {
		return ImageUpload::vk_ai_connector_core_check_image_permission();
	}

	/**
	 * 入力の不備を同じ形式で返す。
	 *
	 * @return \WP_Error 入力エラー。
	 */
	private static function invalid_input() {
		return AbilityCategory::vk_ai_connector_core_error( 'invalid_media_search', __( 'Provide query (up to 100 characters), post_id or a same-site post_url, and valid search options.', 'vk-ai-connector-core' ) );
	}

	/**
	 * 公開済みで読める投稿か確認する。
	 *
	 * @param \WP_Post|null $post 投稿.
	 * @return bool 公開条件を満たすか。
	 */
	private static function visible_post( $post ) {
		return $post && is_post_status_viewable( $post->post_status ) && is_post_type_viewable( $post->post_type ) && '' === $post->post_password && current_user_can( 'read_post', $post->ID );
	}

	/**
	 * すべての候補経路に共通の画像公開判定。
	 *
	 * @param \WP_Post|null $image 候補.
	 * @return bool 返せる画像か。
	 */
	private static function visible_image( $image ) {
		if ( ! $image || 'attachment' !== $image->post_type || ! in_array( $image->post_mime_type, array( 'image/jpeg', 'image/png', 'image/gif', 'image/webp' ), true ) || ! in_array( $image->post_status, array( 'inherit', 'publish' ), true ) || '' !== $image->post_password || ! current_user_can( 'read_post', $image->ID ) ) {
			return false;
		}
		$parent = $image->post_parent ? get_post( $image->post_parent ) : null;
		return $parent ? self::visible_post( $parent ) : ( get_current_user_id() === (int) $image->post_author || current_user_can( 'edit_others_posts' ) );
	}

	/**
	 * 条件を検証し、可視画像だけでページを埋める。
	 *
	 * @param array $input 検索条件.
	 * @return array|\WP_Error 画像と任意の続き値。
	 */
	public static function search( $input ) {
		// コールバックを直接呼んだ場合も権限を確認する.
		$permission = ImageUpload::vk_ai_connector_core_check_image_permission();
		if ( is_wp_error( $permission ) ) {
			return $permission;
		}
		if ( ! is_array( $input ) || array_diff( array_keys( $input ), array( 'query', 'post_id', 'post_url', 'limit', 'cursor' ) ) ) {
			return self::invalid_input();
		}
		if ( in_array( null, $input, true ) ) {
			return self::invalid_input();
		}
		foreach ( array( 'query', 'post_url', 'cursor' ) as $key ) {
			if ( isset( $input[ $key ] ) && ! is_string( $input[ $key ] ) ) {
				return self::invalid_input();
			}
		}
		$query = isset( $input['query'] ) ? $input['query'] : '';
		if ( ! preg_match( '//u', $query ) || preg_match_all( '/./us', $query ) > 100 ) {
			return self::invalid_input();
		}
		$words = preg_split( '/[\s\p{Z}]+/u', $query, -1, PREG_SPLIT_NO_EMPTY );
		$limit = isset( $input['limit'] ) ? $input['limit'] : 8;
		if ( ! is_int( $limit ) || $limit < 1 || $limit > 20 || ( isset( $input['post_id'] ) && ( ! is_int( $input['post_id'] ) || $input['post_id'] < 1 ) ) ) {
			return self::invalid_input();
		}
		$post_id = isset( $input['post_id'] ) ? $input['post_id'] : 0;
		if ( isset( $input['post_url'] ) ) {
			$url  = wp_parse_url( $input['post_url'] );
			$home = wp_parse_url( home_url( '/' ) );
			if ( ! $url || empty( $url['host'] ) || ! in_array( $url['scheme'] ?? '', array( 'http', 'https' ), true ) || strtolower( $url['host'] ) !== strtolower( $home['host'] ) || ( $url['port'] ?? null ) !== ( $home['port'] ?? null ) || isset( $url['user'] ) || isset( $url['pass'] ) ) {
				return self::invalid_input();
			}
			$url_id = url_to_postid( $input['post_url'] );
			if ( ! self::visible_post( get_post( $url_id ? $url_id : -1 ) ) || ( $post_id && ! self::visible_post( get_post( $post_id ) ) ) ) {
				return self::unavailable_page();
			}
			if ( $post_id && $url_id && $post_id !== $url_id ) {
				return self::invalid_input();
			}
			$post_id = $url_id;
		}
		if ( ! $words && ! $post_id ) {
			return self::invalid_input();
		}
		$post = $post_id ? get_post( $post_id ) : null;
		if ( $post_id && ! self::visible_post( $post ) ) {
			return self::unavailable_page();
		}

		// 続き値は利用者と正規化した条件に束縛し、可視画像の位置だけを保存する.
		$conditions = array( get_current_blog_id(), get_current_user_id(), $words, $post_id, $limit );
		$after      = array( 0, 0, array() );
		if ( isset( $input['cursor'] ) ) {
			if ( ! preg_match( '/^[a-f0-9-]{36}$/D', $input['cursor'] ) ) {
				return self::invalid_cursor();
			}
			$state = get_transient( 'vkac_media_' . $input['cursor'] );
			if ( ! is_array( $state ) || $state['conditions'] !== $conditions ) {
				return self::invalid_cursor();
			}
			$after = $state['after'];
		}
		$page      = $post ? self::page_images( $post ) : array();
		$images    = array();
		$positions = array();
		foreach ( self::candidates( $page, $words, $after ) as $candidate ) {
			list( $id, $position ) = $candidate;
			$image                 = get_post( $id );
			if ( ! self::visible_image( $image ) ) {
				continue;
			}
			if ( count( $images ) === $limit ) {
				$token = wp_generate_uuid4();
				set_transient(
					'vkac_media_' . $token,
					array(
						'conditions' => $conditions,
						'after'      => end( $positions ),
					),
					HOUR_IN_SECONDS
				);
				return array(
					'images'      => $images,
					'next_cursor' => $token,
				);
			}
			$fields  = self::matched_fields( $id, $words );
			$reasons = $page[ $id ] ?? array();
			if ( $fields ) {
				$reasons[] = 'query_match';
			}
			$images[] = self::format_image( $image, $reasons, $fields );
			if ( 0 === $position[0] ) {
				$after[2][] = $id;
			}
			$position[2] = $after[2];
			$positions[] = $position;
		}
		return array( 'images' => $images );
	}

	/**
	 * ページの存在を明かさず拒否する。
	 *
	 * @return \WP_Error 共通エラー。
	 */
	private static function unavailable_page() {
		return AbilityCategory::vk_ai_connector_core_error( 'media_page_unavailable', __( 'Images cannot be searched from the specified page; choose another public page or omit the page and search by words.', 'vk-ai-connector-core' ) );
	}

	/**
	 * 無効な続き値を拒否する。
	 *
	 * @return \WP_Error 共通エラー。
	 */
	private static function invalid_cursor() {
		return AbilityCategory::vk_ai_connector_core_error( 'invalid_media_cursor', __( 'The cursor is invalid or expired; restart this image search.', 'vk-ai-connector-core' ) );
	}

	/**
	 * 本文を実行せずブロック属性と画像タグを読む。
	 *
	 * @param \WP_Post $post 公開ページ.
	 * @return array ID ごとの理由。
	 */
	private static function page_images( $post ) {
		$images   = array();
		$featured = (int) get_post_thumbnail_id( $post );
		if ( $featured ) {
			$images[ $featured ] = array( 'featured_image' );
		}
		$image_references = array();
		self::block_images( parse_blocks( $post->post_content ), $image_references );
		// アップロード先の URL だけを最大 50 件、各 3 候補まで解決する.
		$urls        = array();
		$upload_base = trailingslashit( preg_replace( '#^https?://#i', '', wp_get_upload_dir()['baseurl'] ) );
		foreach ( $image_references as $reference ) {
			$id = $reference;
			if ( is_string( $reference ) ) {
				if ( ! preg_match( '#^https?://#i', $reference ) || 0 !== strpos( preg_replace( '#^https?://#i', '', $reference ), $upload_base ) ) {
					continue;
				}
				if ( ! array_key_exists( $reference, $urls ) && count( $urls ) < 50 ) {
					$original   = preg_replace( '/-\d+x\d+(?=\.[a-zA-Z]+$)/', '', $reference );
					$scaled     = preg_replace( '/(?=\.[a-zA-Z]+$)/', '-scaled', $original );
					$candidates = array_unique( array( $reference, $original, $scaled ) );
					$id         = 0;
					foreach ( $candidates as $candidate ) {
						$id = attachment_url_to_postid( $candidate );
						if ( $id ) {
							break;
						}
					}
					$urls[ $reference ] = $id;
				}
				$id = $urls[ $reference ] ?? 0;
			}
			if ( $id && ! in_array( 'content_image', $images[ $id ] ?? array(), true ) ) {
				$images[ $id ] = array_merge( $images[ $id ] ?? array(), array( 'content_image' ) );
			}
		}
		return $images;
	}

	/**
	 * 入れ子を含む画像ブロックから画像 ID または画像 URL を収集する。
	 *
	 * @param array $blocks ブロック.
	 * @param array $image_references 画像 ID（int）または画像 URL（string）の格納先.
	 * @return void
	 */
	private static function block_images( $blocks, &$image_references ) {
		$attributes = array(
			'core/image'      => 'id',
			'core/cover'      => 'id',
			'core/media-text' => 'mediaId',
		);
		foreach ( $blocks as $block ) {
			$name = $block['blockName'];
			if ( isset( $attributes[ $name ], $block['attrs'][ $attributes[ $name ] ] ) ) {
				$image_references[] = (int) $block['attrs'][ $attributes[ $name ] ];
			}
			if ( 'core/gallery' === $name && ! empty( $block['attrs']['ids'] ) && is_array( $block['attrs']['ids'] ) ) {
				$image_references = array_merge( $image_references, array_map( 'absint', $block['attrs']['ids'] ) );
			}
			$child = 0;
			foreach ( $block['innerContent'] as $fragment ) {
				if ( null === $fragment ) {
					self::block_images( array( $block['innerBlocks'][ $child++ ] ), $image_references );
					continue;
				}
				$html = new \WP_HTML_Tag_Processor( $fragment );
				while ( $html->next_tag( 'IMG' ) ) {
					if ( preg_match( '/\bwp-image-(\d+)\b/', (string) $html->get_attribute( 'class' ), $match ) ) {
						$image_references[] = (int) $match[1];
					} else {
						$url = $html->get_attribute( 'src' );
						if ( is_string( $url ) ) {
							$image_references[] = $url;
						}
					}
				}
			}
		}
	}

	/**
	 * SQL の一致条件を作る。語間は AND、欄間は OR。
	 *
	 * @param array $words 検索語.
	 * @return string 準備済みの条件。
	 */
	private static function match_sql( $words ) {
		$clauses = array();
		foreach ( $words as $word ) {
			$clauses[] = '(' . implode( ' OR ', self::field_matches_sql( $word ) ) . ')';
		}
		return $clauses ? implode( ' AND ', $clauses ) : '1=0';
	}

	/**
	 * 一語について各検索欄の準備済み SQL を作る。
	 *
	 * @param string $word 語.
	 * @return array 欄名をキーにした条件。
	 */
	private static function field_matches_sql( $word ) {
		global $wpdb;
		$like = '%' . $wpdb->esc_like( $word ) . '%';
		return array(
			'title'        => $wpdb->prepare( 'a.post_title LIKE %s', $like ),
			'alt_text'     => $wpdb->prepare( "EXISTS (SELECT 1 FROM {$wpdb->postmeta} m WHERE m.post_id=a.ID AND m.meta_key='_wp_attachment_image_alt' AND m.meta_value LIKE %s)", $like ),
			'filename'     => $wpdb->prepare( "EXISTS (SELECT 1 FROM {$wpdb->postmeta} f WHERE f.post_id=a.ID AND f.meta_key='_wp_attached_file' AND SUBSTRING_INDEX(f.meta_value, '/', -1) LIKE %s)", $like ),
			'parent_title' => $wpdb->prepare( 'p.post_title LIKE %s', $like ),
		);
	}

	/**
	 * 画像と添付先をまとめてキャッシュへ読み込む。
	 *
	 * @param array $batch 画像 ID（最大 100 件）.
	 * @return void
	 */
	private static function prime_images( $batch ) {
		_prime_post_caches( $batch, false, false );
		$parents = array();
		foreach ( $batch as $id ) {
			$image = get_post( $id );
			if ( $image && $image->post_parent ) {
				$parents[] = (int) $image->post_parent;
			}
		}
		_prime_post_caches( array_unique( $parents ), false, false );
	}

	/**
	 * 最終の権限判定の前に、SQL で公開条件に合う候補へ絞る。
	 *
	 * @return string 準備済みの条件。
	 */
	private static function visibility_sql() {
		global $wpdb;
		$statuses = array_filter( get_post_stati(), 'is_post_status_viewable' );
		$types    = array_filter( get_post_types(), 'is_post_type_viewable' );
		$parent   = '1=0';
		if ( $statuses && $types ) {
			$status_slots = implode( ',', array_fill( 0, count( $statuses ), '%s' ) );
			$type_slots   = implode( ',', array_fill( 0, count( $types ), '%s' ) );
			$parent       = $wpdb->prepare( "p.post_status IN ($status_slots) AND p.post_type IN ($type_slots) AND p.post_password=''", array_merge( array_values( $statuses ), array_values( $types ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- 件数に合わせた %s だけを組み立て、全値を prepare する.
		}
		$owner = current_user_can( 'edit_others_posts' ) ? '1=1' : $wpdb->prepare( 'a.post_author=%d', get_current_user_id() );
		return "a.post_type='attachment' AND a.post_mime_type IN ('image/jpeg','image/png','image/gif','image/webp') AND a.post_status IN ('inherit','publish') AND a.post_password='' AND ((p.ID IS NOT NULL AND ($parent)) OR (p.ID IS NULL AND ($owner)))";
	}

	/**
	 * 全メディアを保持せず、ページ候補と ID 昇順の検索候補を逐次返す。
	 *
	 * @param array $page ページ候補.
	 * @param array $words 検索語.
	 * @param array $after 最後の可視位置（段階、ID、既出ページ画像 ID）.
	 * @return \Generator 候補。
	 */
	private static function candidates( $page, $words, $after ) {
		global $wpdb;
		$match    = self::match_sql( $words );
		$page_ids = array_keys( $page );
		if ( 0 === $after[0] ) {
			foreach ( array_chunk( $page_ids, 100 ) as $batch ) {
				self::prime_images( $batch );
				foreach ( $batch as $id ) {
					if ( ! in_array( $id, $after[2], true ) ) {
						yield array( $id, array( 0, $id ) );
					}
				}
			}
		}
		$last = 1 === $after[0] ? $after[1] : 0;
		if ( ! $words ) {
			return;
		}
		$visibility = self::visibility_sql();
		do {
			// ID によるページ送りなので、削除でオフセットがずれることはない.
			$sql   = $wpdb->prepare( "SELECT a.ID FROM {$wpdb->posts} a LEFT JOIN {$wpdb->posts} p ON p.ID=a.post_parent WHERE ($visibility) AND a.ID>%d AND ($match) ORDER BY a.ID ASC LIMIT 100", $last ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- visibility と match は prepare 済みの条件のみ.
			$batch = $wpdb->get_col( $sql ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery -- 語の条件を含めて prepare 済み。全件を取得しない.
			self::prime_images( $batch );
			foreach ( $batch as $id ) {
				$last = (int) $id;
				if ( ! isset( $page[ $last ] ) && ! in_array( $last, $after[2], true ) ) {
					yield array( $last, array( 1, $last ) );
				}
			}
			$batch_count = count( $batch );
		} while ( 100 === $batch_count );
	}

	/**
	 * SQL と同じ照合順序で、一致欄と全語の一致を調べる。
	 *
	 * @param int   $id 画像 ID.
	 * @param array $words 語.
	 * @return array 一致欄（全語一致しなければ空）。
	 */
	private static function matched_fields( $id, $words ) {
		global $wpdb;
		if ( ! $words ) {
			return array();
		}
		$expressions = array();
		foreach ( $words as $word ) {
			foreach ( self::field_matches_sql( $word ) as $key => $expression ) {
				$expressions[] = $expression . ' AS match_' . count( $expressions );
			}
		}
		// 元の列で比較して、検索 SQL と照合順序を一致させる.
		$columns = implode( ', ', $expressions );
		$sql     = $wpdb->prepare( "SELECT $columns FROM {$wpdb->posts} a LEFT JOIN {$wpdb->posts} p ON p.ID=a.post_parent WHERE a.ID=%d", $id ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- 比較式はすべて prepare 済み.
		$matches = $wpdb->get_row( $sql, ARRAY_N ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery -- 各比較と ID は prepare 済み.

		$fields = array();
		$index  = 0;
		foreach ( $words as $word ) {
			$found = false;
			foreach ( array( 'title', 'alt_text', 'filename', 'parent_title' ) as $key ) {
				if ( ! empty( $matches[ $index ] ) ) {
					$fields[ $key ] = true;
					$found          = true;
				}
				++$index;
			}
			if ( ! $found ) {
				return array();
			}
		}
		return array_keys( $fields );
	}

	/**
	 * 可視画像のメタデータだけを整形する。
	 *
	 * @param \WP_Post $image 画像.
	 * @param array    $reasons 候補の理由.
	 * @param array    $fields 一致欄.
	 * @return array 画像情報。
	 */
	private static function format_image( $image, $reasons, $fields ) {
		$meta      = wp_get_attachment_metadata( $image->ID );
		$width     = ! empty( $meta['width'] ) ? (int) $meta['width'] : null;
		$height    = ! empty( $meta['height'] ) ? (int) $meta['height'] : null;
		$parent    = $image->post_parent ? get_post( $image->post_parent ) : null;
		$thumbnail = wp_get_attachment_image_src( $image->ID, 'thumbnail' );
		return array(
			'ai_generated'   => AiGenerated::is_marked( $image->ID ),
			'id'             => $image->ID,
			'title'          => $image->post_title,
			'alt_text'       => get_post_meta( $image->ID, '_wp_attachment_image_alt', true ),
			'filename'       => wp_basename( get_post_meta( $image->ID, '_wp_attached_file', true ) ),
			'width'          => $width,
			'height'         => $height,
			'aspect_ratio'   => $width && $height ? $width / $height : null,
			'mime_type'      => $image->post_mime_type,
			'thumbnail_url'  => $thumbnail ? $thumbnail[0] : null,
			'reasons'        => $reasons,
			'matched_fields' => $fields,
			'parent'         => $parent ? array(
				'id'    => $parent->ID,
				'title' => $parent->post_title,
			) : null,
		);
	}
}
