<?php
/**
 * 画像検索の認可・候補・ページ送りのテスト。
 *
 * @package vk-ai-connector-core
 */

use VektorInc\AiConnectorCore\Permissions\AiPermissions;
use VektorInc\AiConnectorCore\Media\MediaSearch;

/**
 * 実 DB と共通の道具入口で検証する。
 */
class MediaSearchTest extends WP_UnitTestCase {
	use VK_AI_Connector_Core_Ability_Test_Helpers;

	/**
	 * 画像を登録する。
	 *
	 * @param array  $args 上書き値.
	 * @param string $file ファイル名.
	 * @return int ID。
	 */
	private function image( $args = array(), $file = '2026/12/photo.png' ) {
		$id = self::factory()->post->create(
			array_merge(
				array(
					'post_type'      => 'attachment',
					'post_status'    => 'inherit',
					'post_mime_type' => 'image/png',
					'post_title'     => '画像',
					'post_author'    => get_current_user_id(),
				),
				$args
			)
		);
		update_post_meta( $id, '_wp_attached_file', $file );
		return $id;
	}

	/**
	 * 道具から検索する。
	 *
	 * @param array $input 条件.
	 * @return mixed 結果。
	 */
	private function search( $input ) {
		return $this->run_ability( 'vk-ai-connector-core/search-media', $input );
	}

	/**
	 * 全検索欄・語の結合・文字リテラル・入力境界。
	 *
	 * @return void
	 */
	public function test_search() {
		$this->login_as( 'administrator' );
		$parent = self::factory()->post->create(
			array(
				'post_status' => 'publish',
				'post_title'  => '親記事',
			)
		);
		$id     = $this->image(
			array(
				'post_parent' => $parent,
				'post_title'  => wp_slash( '青い海 100% a_b slash\\word ' ) . str_repeat( 'あ', 100 ),
			),
			'2026/12/製品.png'
		);
		update_post_meta( $id, '_wp_attachment_image_alt', '夏の写真' );
		$this->image( array( 'post_title' => '1000 axb slashword' ) );
		$cases = array(
			array( '語と欄をまたぐ全角空白', '青い　夏の 製品 親記事', array( $id ) ),
			array( 'タイトル', '青い', array( $id ) ),
			array( '代替テキスト', '夏の', array( $id ) ),
			array( 'ファイル名', '製品', array( $id ) ),
			array( '添付先タイトル', '親記事', array( $id ) ),
			array( 'パーセント', '100%', array( $id ) ),
			array( 'アンダースコア', 'a_b', array( $id ) ),
			array( 'バックスラッシュ', 'slash\\word', array( $id ) ),
			array( 'フォルダは対象外', '2026/12', array() ),
			array( '全語一致が必要', '青い 不一致', array() ),
			array( '100文字', str_repeat( 'あ', 100 ), array( $id ) ),
		);
		foreach ( $cases as $case ) {
			$result = $this->search( array( 'query' => $case[1] ) );
			$this->assertSame( $case[2], array_column( $result['images'], 'id' ), $case[0] );
		}
		foreach ( array(
			array(),
			array( 'query' => '　 ' ),
			array( 'query' => str_repeat( 'あ', 101 ) ),
			array(
				'query'   => '青い',
				'unknown' => 1,
			),
			array(
				'query' => '青い',
				'limit' => 21,
			),
		) as $input ) {
			$this->assertWPError( $this->search( $input ) );
		}
		$result = $this->search( array( 'query' => '青い 夏の 製品 親記事' ) );
		$this->assertSame( array( 'title', 'alt_text', 'filename', 'parent_title' ), $result['images'][0]['matched_fields'] );
		$this->assertNull( $result['images'][0]['aspect_ratio'] );
		$this->assertNull( $result['images'][0]['width'] );
	}

	/**
	 * ページ候補、入れ子、URL、和集合と理由の統合。
	 *
	 * @return void
	 */
	public function test_page_images() {
		$this->login_as( 'administrator' );
		$first      = $this->image( array( 'post_title' => '検索語' ) );
		$body       = $this->image();
		$cover      = $this->image();
		$media      = $this->image();
		$gallery    = $this->image();
		$url_image  = $this->image( array(), '2026/12/url-only.png' );
		$query_only = $this->image( array( 'post_title' => '検索語' ) );
		$content    = '<!-- wp:group --><div><!-- wp:image {"id":' . $body . '} /--><!-- wp:cover {"id":' . $cover . '} /--><!-- wp:media-text {"mediaId":' . $media . '} /--><!-- wp:gallery {"ids":[' . $gallery . ']} /--></div><!-- /wp:group -->';
		$content   .= '<img class="wp-image-' . $first . '"><img src="' . str_replace( '.png', '-300x200.png', wp_get_attachment_url( $url_image ) ) . '">[forbidden]';
		$post       = self::factory()->post->create(
			array(
				'post_status'  => 'publish',
				'post_content' => $content,
			)
		);
		update_post_meta( $post, '_thumbnail_id', $first );
		foreach ( array( 'the_content', 'render_block', 'do_shortcode_tag' ) as $hook ) {
			add_filter( $hook, array( $this, 'fail_render' ) );
		}
		try {
			$result = $this->search(
				array(
					'post_id' => $post,
					'query'   => '検索語',
				)
			);
		} finally {
			foreach ( array( 'the_content', 'render_block', 'do_shortcode_tag' ) as $hook ) {
				remove_filter( $hook, array( $this, 'fail_render' ) );
			}
		}
		$this->assertSame( array( $first, $body, $cover, $media, $gallery, $url_image, $query_only ), array_column( $result['images'], 'id' ) );
		$this->assertSame( array( 'featured_image', 'content_image', 'query_match' ), $result['images'][0]['reasons'] );
		$this->assertCount(
			6,
			$this->search(
				array(
					'post_url' => get_permalink( $post ),
					'query'    => '　',
				)
			)['images']
		);
		$this->assertWPError( $this->search( array( 'post_url' => 'https://elsewhere.example/?p=' . $post ) ) );
		$other = self::factory()->post->create( array( 'post_status' => 'publish' ) );
		$this->assertWPError(
			$this->search(
				array(
					'post_id'  => $other,
					'post_url' => get_permalink( $post ),
				)
			)
		);
	}

	/**
	 * 投稿タイプと状態の公開判定を両経路で確認する（#67）。
	 *
	 * @return void
	 */
	public function test_viewable_post_types_and_statuses() {
		$this->login_as( 'administrator' );
		register_post_type( 'media_hidden', array( 'public' => false ) );
		register_post_type( 'media_public', array( 'public' => true ) );
		register_post_status( 'media_live', array( 'public' => true ) );
		try {
			$cases = array(
				array( '非公開の投稿タイプ', 'media_hidden', 'publish', false ),
				array( '公開の投稿タイプ', 'media_public', 'publish', true ),
				array( '独自の公開状態', 'media_public', 'media_live', true ),
			);
			foreach ( $cases as $case ) {
				$parent = self::factory()->post->create(
					array(
						'post_type'   => $case[1],
						'post_status' => $case[2],
					)
				);
				$id     = $this->image( array( 'post_parent' => $parent ) );
				wp_update_post(
					array(
						'ID'           => $parent,
						'post_content' => '<img class="wp-image-' . $id . '">',
					)
				);
				$word = $this->search( array( 'query' => '画像' ) );
				$this->assertSame( $case[3], in_array( $id, array_column( $word['images'], 'id' ), true ), $case[0] );
				$page = $this->search( array( 'post_id' => $parent ) );
				if ( $case[3] ) {
					$this->assertSame( array( $id ), array_column( $page['images'], 'id' ), $case[0] );
				} else {
					$missing = $this->search( array( 'post_id' => 99999999 ) );
					$this->assertWPError( $page );
					$this->assertSame( $missing->get_error_code(), $page->get_error_code() );
					$this->assertSame( $missing->get_error_message(), $page->get_error_message() );
				}
			}
		} finally {
			unregister_post_type( 'media_hidden' );
			unregister_post_type( 'media_public' );
			global $wp_post_statuses;
			unset( $wp_post_statuses['media_live'] );
		}
	}

	/**
	 * 原寸・縮小版・scaled と URL 解決の対象を確認する（#67）。
	 *
	 * @return void
	 */
	public function test_upload_url_resolution() {
		$this->login_as( 'administrator' );
		$plain  = $this->image( array(), '2026/12/plain.jpg' );
		$scaled = $this->image( array(), '2026/12/large-scaled.jpg' );
		$base   = wp_get_upload_dir()['baseurl'];
		$cases  = array(
			array( '原寸', $base . '/2026/12/plain.jpg', array( $plain ), 1 ),
			array( '通常の縮小版', $base . '/2026/12/plain-300x200.jpg', array( $plain ), 2 ),
			array( '大きな画像の縮小版', $base . '/2026/12/large-300x200.jpg', array( $scaled ), 3 ),
			array( '大きな画像の原寸', $base . '/2026/12/large.jpg', array( $scaled ), 2 ),
			array( 'HTTPS の違い', set_url_scheme( $base, 'https' ) . '/2026/12/plain.jpg', array( $plain ), 1 ),
			array( '外部 URL', 'https://external.example/plain.jpg', array(), 0 ),
			array( 'パスの境界', $base . '-other/plain.jpg', array(), 0 ),
		);
		$post   = self::factory()->post->create( array( 'post_status' => 'publish' ) );
		foreach ( $cases as $case ) {
			$content = '';
			for ( $i = 0; $i < 55; ++$i ) {
				$content .= '<img src="https://external.example/' . $i . '.jpg">';
			}
			$content .= '<img src="' . $case[1] . '"><img src="' . $case[1] . '">';
			wp_update_post(
				array(
					'ID'           => $post,
					'post_content' => $content,
				)
			);
			$calls   = 0;
			$counter = static function ( $value ) use ( &$calls ) {
				++$calls;
				return $value;
			};
			add_filter( 'attachment_url_to_postid', $counter );
			try {
				$result = $this->search( array( 'post_id' => $post ) );
			} finally {
				remove_filter( 'attachment_url_to_postid', $counter );
			}
			$this->assertSame( $case[2], array_column( $result['images'], 'id' ), $case[0] );
			$this->assertSame( $case[3], $calls, $case[0] );
		}
	}

	/**
	 * SQL の事前絞り込みと画像・添付先の一括取得を確認する（#67）。
	 *
	 * @return void
	 */
	public function test_candidate_prefilter_and_batch_queries() {
		$this->login_as( 'administrator' );
		$good = array();
		for ( $i = 0; $i < 105; ++$i ) {
			$parent = self::factory()->post->create( array( 'post_status' => 'publish' ) );
			$good[] = $this->image(
				array(
					'post_title'  => '一括検索',
					'post_parent' => $parent,
				)
			);
			$this->image(
				array(
					'post_title'  => '一括検索',
					'post_status' => 'private',
				)
			);
			wp_cache_delete( $parent, 'posts' );
		}
		foreach ( $good as $id ) {
			wp_cache_delete( $id, 'posts' );
		}
		$queries = array();
		$counter = static function ( $sql ) use ( &$queries ) {
			$queries[] = $sql;
			return $sql;
		};
		$method  = new ReflectionMethod( MediaSearch::class, 'candidates' );
		$method->setAccessible( true );
		foreach ( array( array(), array_fill_keys( $good, array( 'content_image' ) ) ) as $page ) {
			foreach ( $good as $id ) {
				wp_cache_delete( get_post( $id )->post_parent, 'posts' );
				wp_cache_delete( $id, 'posts' );
			}
			$queries = array();
			add_filter( 'query', $counter );
			try {
				$candidates = iterator_to_array( $method->invoke( null, $page, array( '一括検索' ), array( 0, 0, array() ) ) );
			} finally {
				remove_filter( 'query', $counter );
			}
			$this->assertSame( $good, array_column( $candidates, 0 ) );
			$this->assertLessThanOrEqual( 6, count( $queries ), '画像と添付先は各バッチで一括取得する' );
		}
	}

	/**
	 * 表示フィルターの実行を検出する。
	 *
	 * @return void
	 */
	public function fail_render() {
		$this->fail( '本文の表示処理を呼んではいけない' );
	}

	/**
	 * 管理者でも未公開の添付先や画像自身の保護を越えられない。
	 *
	 * @return void
	 */
	public function test_visible_image() {
		$this->login_as( 'administrator' );
		$page    = self::factory()->post->create( array( 'post_status' => 'publish' ) );
		$blocked = array();
		foreach ( array( 'private', 'draft', 'pending', 'future', 'trash', 'auto-draft', 'password' ) as $status ) {
			$parent    = self::factory()->post->create(
				array(
					'post_status'   => 'password' === $status ? 'publish' : $status,
					'post_password' => 'password' === $status ? 'secret' : '',
					'post_date'     => 'future' === $status ? '2030-01-01 00:00:00' : '2020-01-01 00:00:00',
				)
			);
			$blocked[] = $this->image(
				array(
					'post_parent' => $parent,
					'post_title'  => '候補',
				)
			);
			$missing   = $this->search( array( 'post_id' => 99999999 ) );
			$hidden    = $this->search( array( 'post_id' => $parent ) );
			$this->assertSame( $missing->get_error_code(), $hidden->get_error_code(), $status );
			$this->assertSame( $missing->get_error_message(), $hidden->get_error_message(), $status );
		}
		foreach ( array(
			array( 'post_status' => 'private' ),
			array( 'post_status' => 'trash' ),
			array( 'post_password' => 'secret' ),
			array( 'post_mime_type' => 'image/svg+xml' ),
			array( 'post_mime_type' => 'application/pdf' ),
			array(
				'post_type'   => 'post',
				'post_status' => 'publish',
			),
		) as $args ) {
			$blocked[] = $this->image( array_merge( array( 'post_title' => '候補' ), $args ) );
		}
		$good = $this->image(
			array(
				'post_title'  => '候補',
				'post_parent' => $page,
			)
		);
		wp_update_post(
			array(
				'ID'           => $page,
				'post_content' => implode(
					'',
					array_map(
						static function ( $id ) {
							return '<img class="wp-image-' . $id . '">';
						},
						array_merge( $blocked, array( $good ) )
					)
				),
			)
		);
		// 最終判定だけでなく SQL でも公開条件に合わない候補を除く.
		$method = new ReflectionMethod( MediaSearch::class, 'candidates' );
		$method->setAccessible( true );
		$candidates = iterator_to_array( $method->invoke( null, array(), array( '候補' ), array( 0, 0, array() ) ) );
		$this->assertSame( array( $good ), array_column( $candidates, 0 ) );
		foreach ( array(
			array( 'query' => '候補' ),
			array( 'post_id' => $page ),
			array(
				'post_id' => $page,
				'query'   => '候補',
			),
		) as $input ) {
			$this->assertSame( array( $good ), array_column( $this->search( $input )['images'], 'id' ) );
		}
	}

	/**
	 * 添付先なし・消えた添付先と操作許可の境界。
	 *
	 * @return void
	 */
	public function test_permission() {
		$author = $this->login_as( 'author' );
		$own    = $this->image( array( 'post_title' => '独立' ) );
		$orphan = $this->image(
			array(
				'post_title'  => '独立',
				'post_parent' => 99999999,
			)
		);
		$other  = $this->login_as( 'author' );
		$this->assertSame( array(), $this->search( array( 'query' => '独立' ) )['images'] );
		$this->login_as( 'editor' );
		$this->assertCount( 2, $this->search( array( 'query' => '独立' ) )['images'] );
		wp_set_current_user( $author );
		$this->assertSame( array( $own, $orphan ), array_column( $this->search( array( 'query' => '独立' ) )['images'], 'id' ) );
		$this->assertTrue( AiPermissions::allows( $author, 'search_media' ) );
		AiPermissions::save( $author, 'select', array( 'image' ) );
		$this->assertTrue( AiPermissions::allows( $author, 'image' ) );
		$this->assertWPError( $this->search( array( 'query' => '独立' ) ) );
		AiPermissions::save( $author, 'select', array( 'search_media' ) );
		$this->assertFalse( AiPermissions::allows( $author, 'image' ) );
		$this->assertCount( 2, $this->search( array( 'query' => '独立' ) )['images'] );
		AiPermissions::save( $author, 'all', array() );
		$this->assertCount( 2, $this->search( array( 'query' => '独立' ) )['images'] );
		$this->login_as( 'subscriber' );
		$this->assertWPError( $this->search( array( 'query' => '独立' ) ) );
	}

	/**
	 * 可視結果だけでページを埋め、続きの改変を拒否する。
	 *
	 * @return void
	 */
	public function test_candidates() {
		$this->login_as( 'administrator' );
		$good = array();
		for ( $i = 0; $i < 105; ++$i ) {
			$this->image(
				array(
					'post_title'  => 'ページ送り',
					'post_status' => 'private',
				)
			);
			if ( 0 === $i % 30 ) {
				$good[] = $this->image( array( 'post_title' => 'ページ送り' ) );
			}
		}
		$input = array(
			'query' => 'ページ送り',
			'limit' => 2,
		);
		$first = $this->search( $input );
		$this->assertSame( array_slice( $good, 0, 2 ), array_column( $first['images'], 'id' ) );
		$this->assertArrayHasKey( 'next_cursor', $first );
		$this->assertWPError(
			$this->search(
				array_merge(
					$input,
					array(
						'cursor' => $first['next_cursor'],
						'query'  => '別条件',
					)
				)
			)
		);
		$this->assertWPError( $this->search( array_merge( $input, array( 'cursor' => str_repeat( 'a', 36 ) ) ) ) );
		wp_delete_post( $good[0], true );
		$last = $this->search( array_merge( $input, array( 'cursor' => $first['next_cursor'] ) ) );
		$this->assertSame( array_slice( $good, 2 ), array_column( $last['images'], 'id' ) );
		$this->assertArrayNotHasKey( 'next_cursor', $last );
		wp_delete_post( $good[3], true );
		$last = $this->search( array_merge( $input, array( 'cursor' => $first['next_cursor'] ) ) );
		$this->assertCount( 1, $last['images'] );
		$this->assertArrayNotHasKey( 'next_cursor', $last );
	}
	/**
	 * 本文の順序、URL 解決の上限とページ候補の削除後の継続。
	 *
	 * @return void
	 */
	public function test_page_cursor_and_url_limit() {
		$this->login_as( 'administrator' );
		$first   = $this->image();
		$second  = $this->image();
		$third   = $this->image();
		$last    = $this->image();
		$content = '<img class="wp-image-' . $first . '"><!-- wp:group --><div><img class="wp-image-' . $second . '"><!-- wp:image {"id":' . $third . '} /--></div><!-- /wp:group -->';
		for ( $i = 0; $i < 55; ++$i ) {
			$content .= '<img src="https://invalid.example/' . $i . '.png">';
			$content .= '<img src="' . wp_get_upload_dir()['baseurl'] . '/missing-' . $i . '.png">';
		}
		$content .= '<img class="wp-image-' . $last . '">';
		$post     = self::factory()->post->create(
			array(
				'post_status'  => 'publish',
				'post_content' => $content,
			)
		);
		$calls    = 0;
		$counter  = static function ( $value ) use ( &$calls ) {
			++$calls;
			return $value;
		};
		add_filter( 'attachment_url_to_postid', $counter );
		try {
			$result = $this->search(
				array(
					'post_id' => $post,
					'limit'   => 2,
				)
			);
		} finally {
			remove_filter( 'attachment_url_to_postid', $counter );
		}
		$this->assertSame( 100, $calls );
		$this->assertSame( array( $first, $second ), array_column( $result['images'], 'id' ) );
		wp_delete_post( $second, true );
		$next = $this->search(
			array(
				'post_id' => $post,
				'limit'   => 2,
				'cursor'  => $result['next_cursor'],
			)
		);
		$this->assertSame( array( $third, $last ), array_column( $next['images'], 'id' ) );
		$this->assertArrayNotHasKey( 'next_cursor', $next );
	}

	/**
	 * 本人の未公開添付先、read_post 拒否、正常な寸法と画像形式。
	 *
	 * @return void
	 */
	public function test_visibility_and_metadata() {
		$author = $this->login_as( 'author' );
		$parent = self::factory()->post->create(
			array(
				'post_status' => 'pending',
				'post_author' => $author,
			)
		);
		$hidden = $this->image(
			array(
				'post_parent' => $parent,
				'post_title'  => '寸法',
			)
		);
		$ids    = array();
		foreach ( array( 'image/jpeg', 'image/png', 'image/gif', 'image/webp' ) as $mime ) {
			$ids[] = $this->image(
				array(
					'post_mime_type' => $mime,
					'post_title'     => '寸法',
				)
			);
		}
		update_post_meta(
			$ids[0],
			'_wp_attachment_metadata',
			array(
				'width'  => 600,
				'height' => 400,
				'file'   => '2026/12/photo.png',
			)
		);
		$result = $this->search( array( 'query' => '寸法' ) );
		$this->assertSame( $ids, array_column( $result['images'], 'id' ) );
		$this->assertSame( 1.5, $result['images'][0]['aspect_ratio'] );
		$this->assertSame( 600, $result['images'][0]['width'] );
		$this->assertNull( $result['images'][0]['parent'] );
		$denied_id = $ids[0];
		$deny      = static function ( $caps, $cap, $user_id, $args ) use ( $denied_id ) {
			return 'read_post' === $cap && ( $args[0] ?? 0 ) === $denied_id ? array( 'do_not_allow' ) : $caps;
		};
		add_filter( 'map_meta_cap', $deny, 10, 4 );
		try {
			$this->assertSame( array_slice( $ids, 1 ), array_column( $this->search( array( 'query' => '寸法' ) )['images'], 'id' ) );
		} finally {
			remove_filter( 'map_meta_cap', $deny, 10 );
		}
		$consent = \VektorInc\AiConnectorCore\OAuth\OauthConsentText::vk_ai_connector_core_get_consent_text();
		$this->assertStringContainsString( 'Search site images', $consent );
		$this->assertSame( 'image', AiPermissions::item_for_ability( 'vk-ai-connector-core/upload-media', array() ) );
		$this->assertSame( 'search_media', AiPermissions::item_for_ability( 'vk-ai-connector-core/search-media', array() ) );
	}
}
