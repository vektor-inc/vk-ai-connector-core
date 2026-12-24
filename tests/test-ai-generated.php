<?php
/**
 * AI 生成の印のテスト。
 *
 * @package vk-ai-connector-core
 */

// phpcs:disable WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- 問い合わせ条件の保持を検証.
use VektorInc\AiConnectorCore\Media\AiGenerated;
use VektorInc\AiConnectorCore\Media\AiGeneratedAdmin;
use VektorInc\AiConnectorCore\Media\ImageUpload;
use VektorInc\AiConnectorCore\Media\UploadToken;
use VektorInc\AiConnectorCore\Media\UploadEndpoint;

/** 由来を保持する経路の検証。 */
class AiGeneratedTest extends WP_UnitTestCase {
	use VK_AI_Connector_Core_Ability_Test_Helpers;

	/**
	 * 翻訳 API を明示した依存関係で読み込む。
	 *
	 * @return void
	 */
	public function test_enqueue() {
		set_current_screen( 'upload' );
		AiGeneratedAdmin::enqueue( 'upload.php' );
		$this->assertContains( 'wp-i18n', wp_scripts()->registered['vk-ai-image-source']->deps );
	}

	/**
	 * 両経路で指定した場合だけ保存する。
	 *
	 * @return void
	 */
	public function test_vk_ai_connector_core_upload_media() {
		$user = $this->login_as( 'administrator' );
		foreach ( array( true, false, null, 'true', 1 ) as $value ) {
			$input = array(
				'filename' => 'source.png',
				'data'     => $this->png_base64(),
				'title'    => '画像名',
				'alt_text' => '代替文',
			);
			if ( null !== $value ) {
				$input['ai_generated'] = $value;
			}
			$token  = UploadToken::vk_ai_connector_core_create_upload_token( $user, $input );
			$record = UploadToken::vk_ai_connector_core_find_upload_token( $token );
			foreach ( array( ImageUpload::vk_ai_connector_core_upload_media( $input ), UploadEndpoint::vk_ai_connector_core_register_uploaded_image( base64_decode( $input['data'] ), $record ) ) as $result ) { // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- テスト画像.
				$this->assertIsArray( $result );
				$this->assertSame( true === $value, $result['ai_generated'] );
				$search = $this->run_ability( 'vk-ai-connector-core/search-media', array( 'query' => '画像名' ) );
				$this->assertSame( true === $value, $search['images'][0]['ai_generated'] );
				update_post_meta( $result['id'], \VektorInc\AiConnectorCore\Media\ImageRequest::META_REQUEST, 'source-test' );
				update_post_meta( $result['id'], \VektorInc\AiConnectorCore\Media\ImageRequest::META_SLOT, 'image' );
				$requested = \VektorInc\AiConnectorCore\Media\ImageRequest::get_requested_images( array( 'request_id' => 'source-test' ) );
				$this->assertSame( true === $value, $requested['images'][0]['image']['ai_generated'] );
				$this->assertSame( '画像名', get_the_title( $result['id'] ) );
				$this->assertSame( '代替文', $result['alt_text'] );
				$this->assertSame( '', get_post( $result['id'] )->post_excerpt );
				$this->assertArrayNotHasKey( AiGenerated::META_KEY, get_registered_meta_keys( 'post', 'attachment' ) );
				$this->assertTrue( is_protected_meta( AiGenerated::META_KEY, 'post' ) );
				wp_delete_attachment( $result['id'], true );
			}
		}
		// 値のない旧記録を処理する.
		unset( $record['ai_generated'] );
		$result = UploadEndpoint::vk_ai_connector_core_register_uploaded_image( base64_decode( $input['data'] ), $record ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- テスト画像.
		$this->assertFalse( $result['ai_generated'] );
		wp_delete_attachment( $result['id'], true );
	}

	/**
	 * 保存だけの失敗でも添付を残す。
	 *
	 * @return void
	 */
	public function test_is_marked() {
		$this->login_as( 'administrator' );
		$reject = static function ( $check, $id, $key ) {
			return AiGenerated::META_KEY === $key ? false : $check;
		};
		add_filter( 'add_post_metadata', $reject, 10, 3 );
		try {
			$result = ImageUpload::vk_ai_connector_core_upload_media(
				array(
					'filename'     => 'failure.png',
					'data'         => $this->png_base64(),
					'ai_generated' => true,
				)
			);
			$this->assertFalse( $result['ai_generated'] );
			$this->assertNotNull( get_post( $result['id'] ) );
			wp_delete_attachment( $result['id'], true );
		} finally {
			remove_filter( 'add_post_metadata', $reject, 10 );
		}
	}

	/**
	 * OR 条件を AND の内側に維持する。
	 *
	 * @return void
	 */
	public function test_filter_grid() {
		$old  = $_REQUEST; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- テストの状態を退避.
		$meta = array(
			'relation' => 'OR',
			array(
				'key'   => 'one',
				'value' => '1',
			),
			array(
				'key'   => 'two',
				'value' => '2',
			),
		);
		try {
			foreach ( array( 'ai', '', 'invalid', array( 'ai' ) ) as $value ) {
				$_REQUEST['query']['vk_ai_source'] = $value;
				$args                              = array(
					'meta_query' => $meta,
					's'          => '画像',
				); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- 条件の保持を検証.
				$result                            = AiGeneratedAdmin::filter_grid( $args );
				$this->assertSame( '画像', $result['s'] );
				if ( 'ai' === $value ) {
					$this->assertSame( 'AND', $result['meta_query']['relation'] );
					$this->assertSame( $meta, $result['meta_query'][1] );
				} else {
					$this->assertSame( $args, $result );
				}
			}
		} finally {
			$_REQUEST = $old;
		}
	}
	/**
	 * メディアの主問い合わせだけを絞る。
	 *
	 * @return void
	 */
	public function test_filter_list() {
		$old_get    = $_GET; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- 状態を退避.
		$old_main   = $GLOBALS['wp_the_query'];
		$old_screen = get_current_screen();
		try {
			foreach ( array( array( 'upload', true, 'ai', true ), array( 'upload', false, 'ai', false ), array( 'edit-post', true, 'ai', false ), array( 'upload', true, 'invalid', false ) ) as $case ) {
				set_current_screen( $case[0] );
				$_GET['vk_ai_source'] = $case[2];
				$query                = new WP_Query();
				$query->set( 'post_type', 'attachment' );
				$meta = array(
					'relation' => 'OR',
					array( 'key' => 'one' ),
					array( 'key' => 'two' ),
				);
				$query->set( 'meta_query', $meta );
				$GLOBALS['wp_the_query'] = $case[1] ? $query : new WP_Query();
				AiGeneratedAdmin::filter_list( $query );
				$this->assertSame( $case[3] ? 'AND' : 'OR', $query->get( 'meta_query' )['relation'] );
				if ( $case[3] ) {
					$this->assertSame( $meta, $query->get( 'meta_query' )[1] );
				}
			}
		} finally {
			$_GET                      = $old_get;
			$GLOBALS['wp_the_query']   = $old_main;
			$GLOBALS['current_screen'] = $old_screen;
		}
	}

	/**
	 * Core の再初期化でフックを増やさない。
	 *
	 * @return void
	 */
	public function test_init() {
		$before = $GLOBALS['wp_filter']['media_row_actions']->callbacks;
		\VektorInc\AiConnectorCore\Core::init();
		$this->assertSame( $before, $GLOBALS['wp_filter']['media_row_actions']->callbacks );
		$this->assertSame( 'boolean', ImageUpload::vk_ai_connector_core_get_attachment_output_schema()['properties']['ai_generated']['type'] );
	}
}
