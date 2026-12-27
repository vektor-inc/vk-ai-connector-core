<?php
/**
 * ファイル inc/oauth/ のテスト（起動・信頼する発行元・文言・つなげない場合の停止）.
 *
 * @package vk-ai-connector-core
 */

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped,WordPress.WP.I18n.TextDomainMismatch -- テストでは、例外の文を画面に出さず、検知のためだけに使う。ライブラリの文言（mcp-oauth）を直接引くため。

/**
 * OAuth の起動と、許可画面の文言・つなぐ前のチェックのテスト.
 */
class OauthTest extends WP_UnitTestCase {

	/**
	 * 各テストのあとに、読み込んだ翻訳と、設定した値を元に戻す.
	 *
	 * @return void
	 */
	public function tear_down() {
		unload_textdomain( 'vk-ai-connector-core' );
		set_query_var( 'mcp_oauth_endpoint', '' );
		parent::tear_down();
	}

	/**
	 * Wp_die を例外にして、止まったことを検知できるようにする.
	 *
	 * @return void
	 */
	private function make_wp_die_throw() {
		add_filter(
			'wp_die_handler',
			static function () {
				return static function ( $message ) {
					throw new RuntimeException( wp_strip_all_tags( (string) $message ) );
				};
			}
		);
	}

	/**
	 * 日本語の翻訳ファイルを読み込む.
	 *
	 * @return void
	 */
	private function load_japanese() {
		load_textdomain( 'vk-ai-connector-core', \VektorInc\AiConnectorCore\Core::root_path() . 'languages/vk-ai-connector-core-ja.mo' );
	}

	/**
	 * 関数 \VektorInc\AiConnectorCore\OAuth\OauthBootstrap::vk_ai_connector_core_boot_oauth() の配線のテスト.
	 *
	 * @return void
	 */
	public function test_vk_ai_connector_core_boot_oauth() {
		// MCP Adapter の読み込み（優先度 10）より後の 11 で起動する.
		$this->assertSame( 11, has_action( 'plugins_loaded', array( \VektorInc\AiConnectorCore\OAuth\OauthBootstrap::class, 'vk_ai_connector_core_boot_oauth' ) ), '起動は plugins_loaded の優先度 11' );
		$this->assertTrue( \VektorInc\AiConnectorCore\OAuth\OauthBootstrap::vk_ai_connector_core_boot_oauth(), 'ライブラリがあれば起動できる' );

		// ライブラリが自分の手続きを WordPress に結びつけている.
		$this->assertNotFalse( has_action( 'wp_delete_application_password' ), '接続を消したときの後始末が結びついている' );
		$this->assertContains( 'mcp_oauth_endpoint', apply_filters( 'query_vars', array() ), '手続き用の URL の目印がある' );
		$this->assertSame( 5, has_action( 'template_redirect', array( \VektorInc\AiConnectorCore\OAuth\OauthBootstrap::class, 'vk_ai_connector_core_block_oauth_when_unavailable' ) ), '停止の確認はライブラリより先に動く' );
	}

	/**
	 * 窓口（認証つきの MCP サーバー）が登録されることのテスト.
	 *
	 * @return void
	 */
	public function test_oauth_server_is_registered() {
		do_action( 'rest_api_init' );
		$this->assertArrayHasKey( '/mcp/mcp-oauth-server', rest_get_server()->get_routes(), '認証つきの窓口が登録されている' );
	}

	/**
	 * 関数 \VektorInc\AiConnectorCore\OAuth\OauthBootstrap::vk_ai_connector_core_add_trusted_publishers() のテスト.
	 *
	 * @return void
	 */
	public function test_vk_ai_connector_core_add_trusted_publishers() {
		$publishers = apply_filters( 'wpmedia_mcp_oauth_trusted_publishers', array() );
		$this->assertSame( 'chatgpt.com', $publishers['openai-codex']['host'], 'Codex の発行元が加わる' );
		$this->assertSame( array( 'https://chatgpt.com/oauth/codex/client.json' ), $publishers['openai-codex']['client_ids'], 'Codex の client_id が加わる' );
		$this->assertSame( 'chatgpt.com', $publishers['openai-chatgpt']['host'], 'ChatGPT のアプリの発行元が加わる' );
		$this->assertSame( array( 'https://chatgpt.com/oauth/client.json' ), $publishers['openai-chatgpt']['client_ids'], 'ChatGPT のアプリの client_id が加わる' );

		// 既にある発行元は消さない。配列以外が来ても壊れない.
		$kept = \VektorInc\AiConnectorCore\OAuth\OauthBootstrap::vk_ai_connector_core_add_trusted_publishers( array( 'claude' => array( 'host' => 'claude.ai' ) ) );
		$this->assertArrayHasKey( 'claude', $kept, '既存の発行元は残る' );
		$this->assertArrayHasKey( 'openai-codex', \VektorInc\AiConnectorCore\OAuth\OauthBootstrap::vk_ai_connector_core_add_trusted_publishers( null ), '配列以外でも加わる' );

		// ライブラリが実際に Codex を信頼する.
		$verifier = new \WPMedia\MCP\OAuth\Auth\ClaudeClientVerifier();
		$this->assertTrue( $verifier->is_trusted_host( 'https://chatgpt.com/oauth/codex/client.json' ), 'Codex を信頼する' );
		$this->assertTrue( $verifier->is_trusted_host( 'https://claude.ai/oauth/claude-code-client-metadata' ), 'Claude Code も信頼したまま' );
		$this->assertFalse( $verifier->is_trusted_host( 'https://example.com/client.json' ), '知らない発行元は信頼しない' );
	}

	/**
	 * 関数 \VektorInc\AiConnectorCore\OAuth\OauthBootstrap::vk_ai_connector_core_accept_chatgpt_public_client() のテスト.
	 *
	 * @return void
	 */
	public function test_vk_ai_connector_core_accept_chatgpt_public_client() {
		$chatgpt_doc = array(
			'client_id'                             => 'https://chatgpt.com/oauth/client.json',
			'token_endpoint_auth_method'            => 'private_key_jwt',
			'token_endpoint_auth_methods_supported' => array( 'none', 'private_key_jwt' ),
		);
		$make        = static function ( $doc ) {
			return array( 'body' => wp_json_encode( $doc ) );
		};
		$filter      = array( \VektorInc\AiConnectorCore\OAuth\OauthBootstrap::class, 'vk_ai_connector_core_accept_chatgpt_public_client' );

		// ChatGPT のアプリの文書は、none に書き換わる.
		$result = call_user_func( $filter, $make( $chatgpt_doc ), array(), 'https://chatgpt.com/oauth/client.json' );
		$doc    = json_decode( $result['body'], true );
		$this->assertSame( 'none', $doc['token_endpoint_auth_method'], 'ChatGPT のアプリは none に揃う' );
		$this->assertSame( 'https://chatgpt.com/oauth/client.json', $doc['client_id'], 'ほかの項目は変わらない' );

		// 一覧に none が無ければ書き換えない.
		$no_none = array_merge( $chatgpt_doc, array( 'token_endpoint_auth_methods_supported' => array( 'private_key_jwt' ) ) );
		$this->assertSame( $make( $no_none ), call_user_func( $filter, $make( $no_none ), array(), 'https://chatgpt.com/oauth/client.json' ), 'none に対応していなければそのまま' );

		// ほかの URL・取得の失敗・JSON でない本文は触らない.
		$this->assertSame( $make( $chatgpt_doc ), call_user_func( $filter, $make( $chatgpt_doc ), array(), 'https://example.com/client.json' ), 'ほかの URL はそのまま' );
		$error = new WP_Error( 'http_request_failed', 'failed' );
		$this->assertSame( $error, call_user_func( $filter, $error, array(), 'https://chatgpt.com/oauth/client.json' ), '取得の失敗はそのまま' );
		$this->assertSame( array( 'body' => 'not json' ), call_user_func( $filter, array( 'body' => 'not json' ), array(), 'https://chatgpt.com/oauth/client.json' ), 'JSON でなければそのまま' );

		// フックに登録され、ライブラリが書き換え後の文書で ChatGPT のアプリを信頼する.
		$this->assertSame( 10, has_filter( 'http_response', $filter ), 'http_response に登録されている' );
		$verifier = new \WPMedia\MCP\OAuth\Auth\ClaudeClientVerifier();
		$this->assertTrue( $verifier->verify( 'https://chatgpt.com/oauth/client.json', $doc )['verified'], '書き換え後は検証済みになる' );
		$this->assertFalse( $verifier->verify( 'https://chatgpt.com/oauth/client.json', $chatgpt_doc )['verified'], '書き換え前は検証されない' );
	}

	/**
	 * 関数 \VektorInc\AiConnectorCore\OAuth\OauthConsentText::vk_ai_connector_core_filter_oauth_text() のテスト（日本語）.
	 *
	 * @return void
	 */
	public function test_vk_ai_connector_core_filter_oauth_text_japanese() {
		$this->load_japanese();

		$consent = '%1$s is requesting access to the MCP tools of %2$s on your behalf. If you approve this request, an application password (%3$s) will be created for your user and securely shared with %1$s. %1$s will then inherit your user\'s permissions on this website. You can revoke this access at any time by revoking the application password.';

		// テストの配列.
		$test_cases = array(
			array(
				'test_condition_name' => '許可ボタン => 許可する',
				'text'                => 'Allow',
				'expected'            => '許可する',
			),
			array(
				'test_condition_name' => '拒否ボタン => 拒否する',
				'text'                => 'Deny',
				'expected'            => '拒否する',
			),
			array(
				'test_condition_name' => '見出し => 日本語',
				'text'                => 'Authorize access to your site?',
				'expected'            => 'この AI をつなぎますか？',
			),
		);

		foreach ( $test_cases as $case ) {
			$this->assertSame( $case['expected'], __( $case['text'], 'mcp-oauth' ), $case['test_condition_name'] ); // phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralText -- テストで原文を変数で渡すため.
		}

		// 説明文は、AI の名前・サイトの名前を差し込め、できることと公開中の記事への影響を伝える.
		$text = sprintf( __( $consent, 'mcp-oauth' ), 'Claude', 'サンプル工務店', 'Claude' ); // phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralText,WordPress.WP.I18n.MissingTranslatorsComment -- テストで原文を変数で渡すため.
		$this->assertStringContainsString( 'Claude が、あなたの代わりに サンプル工務店 へつなぐ', $text, '許可を求めている AI の名前とサイトの名前が入る' );
		$this->assertStringContainsString( '記事とパターン（下書きを含む）を読み、サイト情報を知る', $text );
		$this->assertStringContainsString( '下書きを作る・書き換える', $text );
		$this->assertStringContainsString( '公開中の記事を書き換える', $text );
		$this->assertStringContainsString( '下書きを公開する', $text );
		$this->assertStringContainsString( '記事をゴミ箱に移す', $text );
		$this->assertStringContainsString( '画像を登録する', $text );
		$this->assertStringContainsString( '完全に削除することはできません', $text );
		$this->assertStringNotContainsString( 'MCP', $text, '専門用語を使わない' );
		$this->assertStringNotContainsString( 'アプリケーションパスワード', $text, '専門用語を使わない' );
	}

	/**
	 * 関数 \VektorInc\AiConnectorCore\OAuth\OauthConsentText::vk_ai_connector_core_filter_oauth_text() のテスト（対象外・英語）.
	 *
	 * @return void
	 */
	public function test_vk_ai_connector_core_filter_oauth_text_other() {
		// テストの配列.
		$test_cases = array(
			array(
				'test_condition_name' => '別のテキストドメイン => そのまま',
				'args'                => array( 'そのまま', 'Allow', 'other-domain' ),
				'expected'            => 'そのまま',
			),
			array(
				'test_condition_name' => 'ライブラリの対象外の文言 => そのまま',
				'args'                => array( 'そのまま', 'Method not allowed.', 'mcp-oauth' ),
				'expected'            => 'そのまま',
			),
			array(
				'test_condition_name' => '翻訳が無い言語の許可ボタン => 英語のまま',
				'args'                => array( 'Allow', 'Allow', 'mcp-oauth' ),
				'expected'            => 'Allow',
			),
		);

		foreach ( $test_cases as $case ) {
			$this->assertSame( $case['expected'], \VektorInc\AiConnectorCore\OAuth\OauthConsentText::vk_ai_connector_core_filter_oauth_text( ...$case['args'] ), $case['test_condition_name'] );
		}

		// 日本語以外でも、許可する項目を英語で伝える.
		$this->assertStringContainsString( 'Rewrite published posts', \VektorInc\AiConnectorCore\OAuth\OauthConsentText::vk_ai_connector_core_get_consent_text() );
		$this->assertStringContainsString( 'Deleting terms such as categories and tags cannot be undone.', \VektorInc\AiConnectorCore\OAuth\OauthConsentText::vk_ai_connector_core_get_consent_text() );
		$this->assertStringContainsString( 'It cannot permanently delete posts or images.', \VektorInc\AiConnectorCore\OAuth\OauthConsentText::vk_ai_connector_core_get_consent_text() );
		$user_id = self::factory()->user->create();
		wp_set_current_user( $user_id );
		\VektorInc\AiConnectorCore\Permissions\AiPermissions::save( $user_id, 'select', array( 'draft' ) );
		$text = \VektorInc\AiConnectorCore\OAuth\OauthConsentText::vk_ai_connector_core_get_consent_text();
		$this->assertStringContainsString( 'It cannot permanently delete posts or images.', $text );
		$this->assertStringNotContainsString( 'Deleting terms such as categories and tags cannot be undone.', $text );
	}

	/**
	 * 許可・不許可の両一覧で、項目操作の対象を英語と日本語で明示する.
	 *
	 * @return void
	 */
	public function test_vk_ai_connector_core_get_consent_text_terms() {
		$user_id = self::factory()->user->create();
		wp_set_current_user( $user_id );
		foreach ( array( 'en_US', 'ja' ) as $language ) {
			$locale_filter = static function () use ( $language ) {
				return $language;
			};
			add_filter( 'locale', $locale_filter );
			if ( 'ja' === $language ) {
				$this->load_japanese();
			}
			$write  = 'ja' === $language ? "カテゴリ\u{2060}ー・タグなどの項目の作成・編集" : 'Create or edit terms such as categories and tags';
			$delete = 'ja' === $language ? "カテゴリ\u{2060}ー・タグなどの項目の削除" : 'Delete terms such as categories and tags';
			foreach ( array( true, false ) as $allowed ) {
				\VektorInc\AiConnectorCore\Permissions\AiPermissions::save( $user_id, 'select', $allowed ? array( 'term_write', 'term_delete' ) : array() );
				$text      = \VektorInc\AiConnectorCore\OAuth\OauthConsentText::vk_ai_connector_core_get_consent_text();
				$separator = __( ', ', 'vk-ai-connector-core' );
				$this->assertStringContainsString( $write . $separator . $delete, $text );
				if ( $allowed ) {
					$warning = 'ja' === $language ? "カテゴリ\u{2060}ー・タグなどの項目の削除は元に戻せません。" : 'Deleting terms such as categories and tags cannot be undone.';
					$this->assertStringContainsString( $warning, $text );
				}
			}
			remove_filter( 'locale', $locale_filter );
		}
	}

	/**
	 * 各リセットの許可時だけ、履歴も失われる警告を英語と日本語で示す。
	 *
	 * @return void
	 */
	public function test_consent_reset_warning() {
		$user_id = self::factory()->user->create();
		wp_set_current_user( $user_id );
		foreach ( array( 'en_US', 'ja' ) as $language ) {
			$locale_filter = static function () use ( $language ) {
				return $language;
			};
			add_filter( 'locale', $locale_filter );
			try {
				if ( 'ja' === $language ) {
					$this->load_japanese();
				}
				$warning = 'ja' === $language ? 'テンプレートやテンプレートパーツを元に戻す操作は、カスタマイズと編集履歴を完全に削除し、元に戻せません。' : 'Resetting templates or template parts permanently deletes customizations and revision history and cannot be undone.';
				foreach ( array( array(), array( 'reset_template' ), array( 'reset_template_part' ), array( 'reset_template', 'reset_template_part' ) ) as $allowed ) {
					\VektorInc\AiConnectorCore\Permissions\AiPermissions::save( $user_id, 'select', $allowed );
					$text = str_replace( "\u{2060}", '', \VektorInc\AiConnectorCore\OAuth\OauthConsentText::vk_ai_connector_core_get_consent_text() );
					if ( $allowed ) {
						$this->assertSame( 1, substr_count( $text, $warning ) );
					} else {
						$this->assertStringNotContainsString( $warning, $text );
					}
				}
			} finally {
				remove_filter( 'locale', $locale_filter );
				unload_textdomain( 'vk-ai-connector-core' );
			}
		}
	}

	/**
	 * 日本語の禁則文字と書式の保持を確かめる.
	 *
	 * @return void
	 */
	public function test_vk_ai_connector_core_prevent_japanese_line_breaks() {
		// 長音と小書き文字を全件確認し、他言語では同じ入力を変更しない.
		$characters = preg_split( '//u', 'ーぁぃぅぇぉっゃゅょゎゕゖァィゥェォッャュョヮヵヶㇰㇱㇲㇳㇴㇵㇶㇷㇸㇹㇺㇻㇼㇽㇾㇿ', -1, PREG_SPLIT_NO_EMPTY );
		foreach ( array( 'ja', 'ja_JP', 'en_US' ) as $locale ) {
			$locale_filter = static function () use ( $locale ) {
				return $locale;
			};
			add_filter( 'locale', $locale_filter );
			try {
				foreach ( $characters as $character ) {
					$text     = '%1$s カテゴリ' . $character . ' %2$s';
					$expected = 'en_US' === $locale ? $text : '%1$s カテゴリ' . "\u{2060}" . $character . ' %2$s';
					$actual   = \VektorInc\AiConnectorCore\OAuth\OauthConsentText::vk_ai_connector_core_prevent_japanese_line_breaks( $text );
					$this->assertSame( $expected, $actual, $locale . ': ' . $character );
					$this->assertSame( str_replace( array( '%1$s', '%2$s' ), array( 'AI', 'サイト' ), $expected ), sprintf( $actual, 'AI', 'サイト' ) );
				}
				$this->assertSame( '', \VektorInc\AiConnectorCore\OAuth\OauthConsentText::vk_ai_connector_core_prevent_japanese_line_breaks( '' ) );
			} finally {
				remove_filter( 'locale', $locale_filter );
			}
		}
	}

	/**
	 * 関数 \VektorInc\AiConnectorCore\OAuth\OauthConsentText::vk_ai_connector_core_join_sentences() のテスト.
	 *
	 * @return void
	 */
	public function test_vk_ai_connector_core_join_sentences() {
		$this->assertSame( 'A. B.', \VektorInc\AiConnectorCore\OAuth\OauthConsentText::vk_ai_connector_core_join_sentences( array( 'A.', 'B.' ) ), '英語は半角スペースでつなぐ' );
		$this->assertSame( '', \VektorInc\AiConnectorCore\OAuth\OauthConsentText::vk_ai_connector_core_join_sentences( array() ), '空なら空文字' );

		// 日本語のサイトでは、区切りなしでつなぐ.
		add_filter(
			'locale',
			static function () {
				return 'ja';
			}
		);
		$this->assertSame( 'あ。い。', \VektorInc\AiConnectorCore\OAuth\OauthConsentText::vk_ai_connector_core_join_sentences( array( 'あ。', 'い。' ) ), '日本語は区切りなしでつなぐ' );
	}

	/**
	 * 関数 \VektorInc\AiConnectorCore\OAuth\OauthBootstrap::vk_ai_connector_core_skip_oauth_canonical_redirect() のテスト.
	 *
	 * @return void
	 */
	public function test_vk_ai_connector_core_skip_oauth_canonical_redirect() {
		$to = 'http://example.org/x/';

		// テストの配列.
		$test_cases = array(
			array(
				'test_condition_name' => '発見用の文書（protected-resource） => 転送しない',
				'requested'           => 'http://example.org/.well-known/oauth-protected-resource',
				'expected'            => false,
			),
			array(
				'test_condition_name' => '発見用の文書（authorization-server） => 転送しない',
				'requested'           => 'http://example.org/.well-known/oauth-authorization-server',
				'expected'            => false,
			),
			array(
				'test_condition_name' => '発見用の文書（openid-configuration） => 転送しない',
				'requested'           => 'http://example.org/.well-known/openid-configuration',
				'expected'            => false,
			),
			array(
				'test_condition_name' => '通常のページの下の openid-configuration => 転送先のまま',
				'requested'           => 'http://example.org/archive/.well-known/openid-configuration',
				'expected'            => $to,
			),
			array(
				'test_condition_name' => '許可の手続き（authorize） => 転送しない',
				'requested'           => 'http://example.org/oauth/authorize?state=x',
				'expected'            => false,
			),
			array(
				'test_condition_name' => '通常のページの下の同じ名前（/news/oauth/token） => 転送先のまま',
				'requested'           => 'http://example.org/news/oauth/token',
				'expected'            => $to,
			),
			array(
				'test_condition_name' => '通常のページの下の同じ名前（/archive/.well-known/oauth-protected-resource） => 転送先のまま',
				'requested'           => 'http://example.org/archive/.well-known/oauth-protected-resource',
				'expected'            => $to,
			),
			array(
				'test_condition_name' => '末尾にスラッシュが付いた形 => 転送先のまま',
				'requested'           => 'http://example.org/oauth/token/',
				'expected'            => $to,
			),
			array(
				'test_condition_name' => '通常のページ => 転送先のまま',
				'requested'           => 'http://example.org/about',
				'expected'            => $to,
			),
			array(
				'test_condition_name' => '似た名前のページ => 転送先のまま',
				'requested'           => 'http://example.org/my-oauth/token',
				'expected'            => $to,
			),
		);

		foreach ( $test_cases as $case ) {
			$this->assertSame( $case['expected'], \VektorInc\AiConnectorCore\OAuth\OauthBootstrap::vk_ai_connector_core_skip_oauth_canonical_redirect( $to, $case['requested'] ), $case['test_condition_name'] );
		}

		// サブディレクトリに設置したサイトでは、サイトのパスを除いたパスで照合する.
		add_filter(
			'home_url',
			static function () {
				return 'http://example.org/blog';
			}
		);
		$this->assertFalse( \VektorInc\AiConnectorCore\OAuth\OauthBootstrap::vk_ai_connector_core_skip_oauth_canonical_redirect( $to, 'http://example.org/blog/oauth/token' ), 'サブディレクトリの手続き => 転送しない' );
		$this->assertFalse( \VektorInc\AiConnectorCore\OAuth\OauthBootstrap::vk_ai_connector_core_skip_oauth_canonical_redirect( $to, 'http://example.org/blog/.well-known/oauth-protected-resource' ), 'サブディレクトリの発見用の文書 => 転送しない' );
		$this->assertFalse( \VektorInc\AiConnectorCore\OAuth\OauthBootstrap::vk_ai_connector_core_skip_oauth_canonical_redirect( $to, 'http://example.org/blog/.well-known/openid-configuration' ), 'サブディレクトリの openid-configuration => 転送しない' );
		$this->assertSame( $to, \VektorInc\AiConnectorCore\OAuth\OauthBootstrap::vk_ai_connector_core_skip_oauth_canonical_redirect( $to, 'http://example.org/.well-known/openid-configuration/blog' ), 'ドメイン直下の /.well-known/openid-configuration/<パス> => 転送先のまま' );
		$this->assertSame( $to, \VektorInc\AiConnectorCore\OAuth\OauthBootstrap::vk_ai_connector_core_skip_oauth_canonical_redirect( $to, 'http://example.org/blog/news/oauth/token' ), 'サブディレクトリの通常のページ => 転送先のまま' );
		$this->assertSame( $to, \VektorInc\AiConnectorCore\OAuth\OauthBootstrap::vk_ai_connector_core_skip_oauth_canonical_redirect( $to, 'http://example.org/oauth/token' ), 'サイトの外のパス => 転送先のまま' );
		$this->assertSame( 10, has_filter( 'redirect_canonical', array( \VektorInc\AiConnectorCore\OAuth\OauthBootstrap::class, 'vk_ai_connector_core_skip_oauth_canonical_redirect' ) ), 'redirect_canonical に結びついている' );
	}

	/**
	 * 関数 \VektorInc\AiConnectorCore\OAuth\OauthConsentText::vk_ai_connector_core_load_textdomain() のテスト.
	 *
	 * @return void
	 */
	public function test_vk_ai_connector_core_load_textdomain() {
		$this->assertSame( 10, has_action( 'init', array( \VektorInc\AiConnectorCore\OAuth\OauthConsentText::class, 'vk_ai_connector_core_load_textdomain' ) ), '起動時に翻訳を読み込む' );

		// 日本語のサイトでは、翻訳ファイルを読み込む.
		add_filter(
			'locale',
			static function () {
				return 'ja';
			}
		);
		$this->assertTrue( \VektorInc\AiConnectorCore\OAuth\OauthConsentText::vk_ai_connector_core_load_textdomain(), '日本語の翻訳ファイルが読み込める' );

		// 接続画面と診断の文言を、生成済みの翻訳ファイルから引ける.
		$translations = array(
			'ChatGPT (web and app)' => 'ChatGPT（ウェブ版・アプリ）',
			'Claude (web and app)'  => 'Claude（ウェブ版・アプリ）',
			'If the rental server\'s restriction on access from overseas is on, only Claude (web and app) may fail to connect (Claude Code and Codex can connect).' => 'レンタルサーバーの「国外からのアクセス制限」が有効だと、Claude（ウェブ版・アプリ）だけがつながらないことがあります（Claude Code や Codex はつながります）。',
			'If a connector failed in Claude (web and app), delete it and add it again.' => 'Claude（ウェブ版・アプリ）でつなげなかったコネクタは、削除してから追加し直してください。',
		);
		foreach ( $translations as $source => $expected ) {
			$this->assertSame( $expected, __( $source, 'vk-ai-connector-core' ) ); // phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralText -- テストで原文を変数で渡すため.
		}
	}

	/**
	 * 関数 \VektorInc\AiConnectorCore\OAuth\OauthBootstrap::vk_ai_connector_core_get_oauth_blocked_reason() のテスト.
	 *
	 * @return void
	 */
	public function test_vk_ai_connector_core_get_oauth_blocked_reason() {
		$user_id = self::factory()->user->create( array( 'role' => 'administrator' ) );

		// アプリケーションパスワードが使えるとき.
		add_filter( 'wp_is_application_passwords_available', '__return_true' );
		$this->assertSame( '', \VektorInc\AiConnectorCore\OAuth\OauthBootstrap::vk_ai_connector_core_get_oauth_blocked_reason( 0 ), 'サイトで使える => 理由なし' );
		$this->assertSame( '', \VektorInc\AiConnectorCore\OAuth\OauthBootstrap::vk_ai_connector_core_get_oauth_blocked_reason( $user_id ), 'ユーザーでも使える => 理由なし' );

		// ユーザー単位で使えないとき.
		add_filter( 'wp_is_application_passwords_available_for_user', '__return_false' );
		$this->assertSame( '', \VektorInc\AiConnectorCore\OAuth\OauthBootstrap::vk_ai_connector_core_get_oauth_blocked_reason( 0 ), 'ユーザーを指定しなければ、ユーザー単位は見ない' );
		$this->assertStringContainsString( 'あなたのユーザー', $this->japanese_reason( $user_id ), 'ユーザーで使えない => その理由' );

		// サイト全体で使えないとき.
		add_filter( 'wp_is_application_passwords_available', '__return_false', 20 );
		$this->assertStringContainsString( 'このサイトでは', $this->japanese_reason( 0 ), 'サイトで使えない => その理由' );
		$this->assertNotSame( '', \VektorInc\AiConnectorCore\OAuth\OauthBootstrap::vk_ai_connector_core_get_oauth_blocked_reason( $user_id ), '英語でも理由が出る' );
	}

	/**
	 * 日本語に切り替えて、つなげない理由を返す.
	 *
	 * @param int $user_id ユーザー ID.
	 * @return string 理由.
	 */
	private function japanese_reason( $user_id ) {
		$this->load_japanese();
		return \VektorInc\AiConnectorCore\OAuth\OauthBootstrap::vk_ai_connector_core_get_oauth_blocked_reason( $user_id );
	}

	/**
	 * 関数 \VektorInc\AiConnectorCore\OAuth\OauthBootstrap::vk_ai_connector_core_block_oauth_when_unavailable() のテスト.
	 *
	 * @return void
	 */
	public function test_vk_ai_connector_core_block_oauth_when_unavailable() {
		$this->make_wp_die_throw();
		add_filter( 'wp_is_application_passwords_available', '__return_false' );

		// 許可の手続きの画面では、止めて理由を出す.
		foreach ( array( 'authorize', 'authorize-callback', 'consent' ) as $endpoint ) {
			set_query_var( 'mcp_oauth_endpoint', $endpoint );
			try {
				\VektorInc\AiConnectorCore\OAuth\OauthBootstrap::vk_ai_connector_core_block_oauth_when_unavailable();
				$this->fail( $endpoint . ' は止まるはず' );
			} catch ( RuntimeException $e ) {
				$this->assertStringContainsString( 'application passwords', $e->getMessage(), $endpoint . ' => 理由が出る' );
			}
		}

		// トークンの受け渡しや、手続きと関係のない画面は止めない.
		foreach ( array( 'token', 'revoke', '' ) as $endpoint ) {
			set_query_var( 'mcp_oauth_endpoint', $endpoint );
			\VektorInc\AiConnectorCore\OAuth\OauthBootstrap::vk_ai_connector_core_block_oauth_when_unavailable();
		}
		$this->assertTrue( true, '手続きと関係のない画面は止めない' );

		// 使える設定なら、止めない.
		remove_filter( 'wp_is_application_passwords_available', '__return_false' );
		add_filter( 'wp_is_application_passwords_available', '__return_true' );
		set_query_var( 'mcp_oauth_endpoint', 'authorize' );
		\VektorInc\AiConnectorCore\OAuth\OauthBootstrap::vk_ai_connector_core_block_oauth_when_unavailable();
		$this->assertTrue( true, '使える設定なら止めない' );
	}
}
