<?php
/**
 * 許可画面（同梱ライブラリの本物の画面ファイル）の表示のテスト.
 *
 * @package vk-ai-connector-core
 */

// phpcs:disable WordPress.WP.I18n.TextDomainMismatch,WordPress.WP.I18n.NonSingularStringLiteralText,WordPress.WP.I18n.MissingTranslatorsComment -- テストで、ライブラリの文言（mcp-oauth）を直接引くため。
// phpcs:disable WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- DOM のプロパティ名を使うため。

use VektorInc\AiConnectorCore\Permissions\AiPermissions;
use VektorInc\AiConnectorCore\OAuth\OauthConsentText;

/**
 * 許可画面の構造、状態ごとの出し分け、エスケープ、組み立てに失敗したときの表示を検証する.
 */
class OauthConsentTest extends WP_UnitTestCase {

	/**
	 * ライブラリの説明文の原文.
	 */
	const ORIGINAL = '%1$s is requesting access to the MCP tools of %2$s on your behalf. If you approve this request, an application password (%3$s) will be created for your user and securely shared with %1$s. %1$s will then inherit your user\'s permissions on this website. You can revoke this access at any time by revoking the application password.';

	/**
	 * 元の登録一覧.
	 *
	 * @var array
	 */
	private $original_items;

	/**
	 * 利用者を用意し、登録一覧を Core の項目だけにする.
	 *
	 * @return void
	 */
	public function set_up() {
		parent::set_up();
		$this->original_items = AiPermissions::items();
		remove_all_actions( 'vk_ai_connector_core_permissions_init' );
		$this->set_items( null );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
	}

	/**
	 * 登録一覧と翻訳を元に戻す.
	 *
	 * @return void
	 */
	public function tear_down() {
		$this->set_items( $this->original_items );
		unload_textdomain( 'vk-ai-connector-core' );
		parent::tear_down();
	}

	/**
	 * 登録一覧を差し替える.
	 *
	 * @param array|null $items 登録一覧。null なら次に使うときに作り直す.
	 * @return void
	 */
	private function set_items( $items ) {
		$property = new ReflectionProperty( AiPermissions::class, 'items' );
		$property->setAccessible( true );
		$property->setValue( null, $items );
	}

	/**
	 * 他のプラグインの操作項目を登録する.
	 *
	 * @param array[] $items 項目キーと定義の組.
	 * @return void
	 */
	private function register_items( $items ) {
		add_action(
			'vk_ai_connector_core_permissions_init',
			static function () use ( $items ) {
				foreach ( $items as $key => $item ) {
					AiPermissions::register_item( $key, $item );
				}
			}
		);
		$this->set_items( null );
	}

	/**
	 * 日本語に切り替える.
	 *
	 * @return void
	 */
	private function use_japanese() {
		add_filter(
			'locale',
			static function () {
				return 'ja';
			}
		);
		load_textdomain( 'vk-ai-connector-core', \VektorInc\AiConnectorCore\Core::root_path() . 'languages/vk-ai-connector-core-ja.mo' );
		// 分類名や補足は登録時に翻訳されるため、登録し直す.
		$this->set_items( null );
	}

	/**
	 * ライブラリの画面ファイルを描画する.
	 *
	 * @param string      $client_name AI の名前.
	 * @param string|null $directory   画面ファイルの置き場所。null ならライブラリ本来の場所.
	 * @param string      $publisher   検証済みの提供元の名前。空なら未検証.
	 * @return string 画面の HTML.
	 */
	private function render_screen( $client_name = 'Claude Code', $directory = null, $publisher = '' ) {
		$data = array(
			'state'        => 'test-state',
			'client_name'  => $client_name,
			'client_id'    => 'https://example.com/client.json',
			'client_uri'   => '',
			'verified'     => '' !== $publisher,
			'publisher'    => $publisher,
			'site_name'    => 'サンプル工務店',
			'consent_url'  => 'https://example.com/oauth/consent',
			'display_href' => 'https://example.com/client.json',
		);
		ob_start();
		( new \WPMedia\MCP\OAuth\Views\Render( $directory ) )->view( 'consent-screen', $data );
		return ob_get_clean();
	}

	/**
	 * 画面の HTML を読み取れる形にする.
	 *
	 * @param string $html 画面の HTML.
	 * @return DOMXPath 検索用のオブジェクト.
	 */
	private function xpath( $html ) {
		$document = new DOMDocument();
		$previous = libxml_use_internal_errors( true );
		$document->loadHTML( '<?xml encoding="utf-8"?>' . $html );
		libxml_clear_errors();
		libxml_use_internal_errors( $previous );
		return new DOMXPath( $document );
	}

	/**
	 * 条件に合う要素の文字列を順に返す.
	 *
	 * @param string $html  画面の HTML.
	 * @param string $query XPath.
	 * @return string[] 文字列（日本語の改行抑制の文字は除く）.
	 */
	private function texts( $html, $query ) {
		$texts = array();
		foreach ( $this->xpath( $html )->query( $query ) as $node ) {
			$texts[] = trim( str_replace( "\u{2060}", '', $node->textContent ) );
		}
		return $texts;
	}

	/**
	 * 開始タグと終了タグの対応と、段落の中に節が入っていないことを確かめ、問題を返す.
	 *
	 * @param string $html 画面の HTML.
	 * @return string[] 見つかった問題.
	 */
	private function structure_errors( $html ) {
		$html = preg_replace( '#<style>.*?</style>#s', '', $html );
		preg_match_all( '#<(/?)([a-z][a-z0-9]*)\b[^>]*>#i', $html, $tags, PREG_SET_ORDER );
		$stack  = array();
		$errors = array();
		foreach ( $tags as $tag ) {
			$name = strtolower( $tag[2] );
			if ( in_array( $name, array( 'meta', 'input', 'br' ), true ) ) {
				continue;
			}
			if ( '/' === $tag[1] ) {
				if ( array_pop( $stack ) !== $name ) {
					$errors[] = '対応しない終了タグ: ' . $name;
				}
				continue;
			}
			if ( 'p' === end( $stack ) && in_array( $name, array( 'p', 'div', 'section', 'ul', 'h2', 'h3', 'form', 'style' ), true ) ) {
				$errors[] = '段落の中の要素: ' . $name;
			}
			$stack[] = $name;
		}
		return array_merge( $errors, $stack );
	}

	/**
	 * 許可と拒否の操作が、ライブラリのまま使えることを確かめる.
	 *
	 * @param string $html    画面の HTML.
	 * @param string $message 失敗時の説明.
	 * @return void
	 */
	private function assert_form_usable( $html, $message ) {
		$xpath = $this->xpath( $html );
		$form  = '//form[@method="post"][@action="https://example.com/oauth/consent"]';
		$this->assertSame( 1, $xpath->query( $form )->length, $message . ': 送信先' );
		$this->assertSame( 'test-state', $xpath->query( $form . '/input[@name="state"]/@value' )->item( 0 )->nodeValue, $message . ': state' );
		$nonce = $xpath->query( $form . '/input[@name="mcp_consent_nonce"]/@value' )->item( 0 )->nodeValue;
		$this->assertSame( 1, wp_verify_nonce( $nonce, 'mcp_consent_test-state' ), $message . ': nonce' );
		foreach ( array( 'allow', 'deny' ) as $value ) {
			$this->assertSame( 1, $xpath->query( $form . '//button[@type="submit"][@name="mcp_action"][@value="' . $value . '"]' )->length, $message . ': ' . $value );
		}
		$this->assertSame( array(), $this->structure_errors( $html ), $message . ': HTML の構造' );
	}

	/**
	 * 関数 OauthConsentMarkup::vk_ai_connector_core_render() のテスト（節の区切りと重複）.
	 *
	 * @return void
	 */
	public function test_vk_ai_connector_core_render() {
		$test_cases = array(
			array(
				'test_condition_name' => '英語 => 見出しで節が区切られ、重複文が無い',
				'japanese'            => false,
				'headings'            => array( 'What it can do', 'What it cannot do', 'Operations that cannot be undone', 'To change this later' ),
				'lead'                => 'can do the following',
				'removed'             => 'The following operations are allowed',
				'future'              => 'Future AI operations will also be allowed.',
				'link'                => '"AI Connections" on your profile screen (opens in a new tab)',
			),
			array(
				'test_condition_name' => '日本語 => 見出しで節が区切られ、重複文が無い',
				'japanese'            => true,
				'headings'            => array( 'できること', 'できないこと', '元に戻せない操作', 'あとから変えるとき' ),
				'lead'                => '次のことができるようになります',
				'removed'             => '次のことができます。',
				'future'              => '今後、AI にできる操作が増えたときも任せます。',
				'link'                => 'プロフィール画面の「AI との接続」（新しいタブで開きます）',
			),
		);

		// プロフィール画面へのリンクは、接続がある人にだけ出る.
		$this->connect_current_user();

		foreach ( $test_cases as $case ) {
			if ( $case['japanese'] ) {
				$this->use_japanese();
			}
			$html = $this->render_screen();
			$name = $case['test_condition_name'];
			$this->assert_form_usable( $html, $name );
			$this->assertSame( $case['headings'], $this->texts( $html, '//section/h2' ), $name );
			$this->assertSame( 1, substr_count( $html, $case['lead'] ), $name );
			$this->assertStringNotContainsString( $case['removed'], $html, $name );
			$this->assertSame( array( $case['future'] ), $this->texts( $html, '//section[1]/*[last()]' ), $name . ': できることの最後' );
			$this->assertSame( array( $case['link'] ), $this->texts( $html, '//a[@class="link"][@target="_blank"][@href="' . admin_url( 'profile.php#vk-ai-connector-core-connections' ) . '"]' ), $name );
			$this->assertStringNotContainsString( "\u{2060}", implode( '', $this->xpath_texts_raw( $html, '//section' ) ), $name . ': HTML は CSS で禁則処理する' );
			$this->assertStringContainsString( 'max-width: 600px;', $html, $name . ': カード幅' );
		}
	}

	/**
	 * 指定ユーザーに、アプリケーションパスワードを 1 件作る.
	 *
	 * @param int    $user_id ユーザー ID.
	 * @param string $app_id  接続の app_id。空なら手で作ったもの.
	 * @return void
	 */
	private function connect_user( $user_id, $app_id = 'https://claude.ai/oauth/claude-code-client-metadata' ) {
		WP_Application_Passwords::create_new_application_password(
			$user_id,
			array(
				'name'   => 'AI ' . wp_generate_password( 6, false ),
				'app_id' => $app_id,
			)
		);
	}

	/**
	 * ログイン中のユーザーに OAuth 接続を 1 件作る.
	 *
	 * @return void
	 */
	private function connect_current_user() {
		$this->connect_user( get_current_user_id() );
	}

	/**
	 * 関数 OauthConsentMarkup::vk_ai_connector_core_render() のテスト（プロフィール画面へのリンクの有無）.
	 *
	 * @return void
	 */
	public function test_vk_ai_connector_core_render_profile_link() {
		$label      = '"AI Connections" on your profile screen';
		$test_cases = array(
			array(
				'test_condition_name' => '本人の接続が無い => 文字だけ',
				'own_app_ids'         => array(),
				'other_connected'     => false,
				'expected'            => false,
			),
			array(
				'test_condition_name' => '手で作ったアプリケーションパスワードだけ => 文字だけ',
				'own_app_ids'         => array( '' ),
				'other_connected'     => false,
				'expected'            => false,
			),
			array(
				'test_condition_name' => 'ほかの人だけ接続あり => 文字だけ',
				'own_app_ids'         => array(),
				'other_connected'     => true,
				'expected'            => false,
			),
			array(
				'test_condition_name' => '本人の接続が 1 件 => リンク',
				'own_app_ids'         => array( 'https://claude.ai/oauth/claude-code-client-metadata' ),
				'other_connected'     => false,
				'expected'            => true,
			),
			array(
				'test_condition_name' => '本人の接続が 2 件 => リンク',
				'own_app_ids'         => array( 'https://claude.ai/oauth/claude-code-client-metadata', 'https://example.com/client.json' ),
				'other_connected'     => false,
				'expected'            => true,
			),
		);

		foreach ( $test_cases as $case ) {
			$user_id = self::factory()->user->create( array( 'role' => 'administrator' ) );
			wp_set_current_user( $user_id );
			foreach ( $case['own_app_ids'] as $app_id ) {
				$this->connect_user( $user_id, $app_id );
			}
			if ( $case['other_connected'] ) {
				$this->connect_user( self::factory()->user->create( array( 'role' => 'author' ) ) );
			}
			$html = $this->render_screen();
			$name = $case['test_condition_name'];
			$this->assert_form_usable( $html, $name );
			$links = $this->texts( $html, '//a[@href="' . admin_url( 'profile.php#vk-ai-connector-core-connections' ) . '"]' );
			$this->assertSame( $case['expected'] ? array( $label . ' (opens in a new tab)' ) : array(), $links, $name );
			$this->assertStringContainsString( $label, implode( '', $this->texts( $html, '//section[last()]/p' ) ), $name . ': 文言は残る' );
			$this->assertSame( $case['expected'], str_contains( $html, '(opens in a new tab)' ), $name . ': 新しいタブの案内' );
		}
	}

	/**
	 * 条件に合う要素の文字列を、加工せずに返す.
	 *
	 * @param string $html  画面の HTML.
	 * @param string $query XPath.
	 * @return string[] 文字列.
	 */
	private function xpath_texts_raw( $html, $query ) {
		$texts = array();
		foreach ( $this->xpath( $html )->query( $query ) as $node ) {
			$texts[] = $node->textContent;
		}
		return $texts;
	}

	/**
	 * 関数 OauthConsentText::vk_ai_connector_core_get_consent_content() のテスト（設定ごとの出し分け）.
	 *
	 * @return void
	 */
	public function test_vk_ai_connector_core_get_consent_content() {
		$this->register_items(
			array(
				'consent-test/price' => array(
					'group'          => 'price',
					'group_label'    => 'Prices',
					'label'          => 'Rewrite prices',
					'note'           => 'Deleted prices cannot be restored.',
					'default_denied' => true,
				),
			)
		);
		$core_count = count( AiPermissions::items() ) - 1;
		$partial    = array_diff( array_keys( AiPermissions::items() ), array( 'live', 'publish', 'term_delete', 'reset_template', 'reset_template_part', 'delete_widget', 'consent-test/price' ) );
		$reset_both = 'Reset a template, Reset a template part';

		// allowed_count は読み取りを除く「できること」の件数.
		$test_cases = array(
			array(
				'test_condition_name' => '初期設定 => 初期拒否の項目だけが任せていない操作に出る',
				'mode'                => 'all',
				'allowed'             => array(),
				'allowed_count'       => $core_count,
				'denied'              => array( 'Rewrite prices' ),
				'irreversible'        => array( 'Delete terms such as categories and tags', $reset_both, 'Rewrite block widgets' ),
				'future'              => true,
				'intro'               => true,
				'external_note'       => false,
			),
			array(
				'test_condition_name' => 'すべて任せて初期拒否の項目も任せる => 任せていない操作が無く、他のプラグインの補足の案内が出る',
				'mode'                => 'all',
				'allowed'             => array( 'consent-test/price' ),
				'allowed_count'       => $core_count + 1,
				'denied'              => array(),
				'irreversible'        => array( 'Delete terms such as categories and tags', $reset_both, 'Rewrite block widgets' ),
				'future'              => true,
				'intro'               => false,
				'external_note'       => true,
			),
			array(
				'test_condition_name' => '一部オフ => オフの操作は任せていない操作に出て、元に戻せない操作には出ない',
				'mode'                => 'select',
				'allowed'             => $partial,
				'allowed_count'       => $core_count - 6,
				'denied'              => array( 'Rewrite published posts', 'Publish drafts', 'Delete terms such as categories and tags', 'Reset a template', 'Reset a template part', 'Remove widgets from widget areas', 'Rewrite prices' ),
				'irreversible'        => array( 'Rewrite block widgets' ),
				'future'              => false,
				'intro'               => false,
				'external_note'       => false,
			),
			array(
				'test_condition_name' => 'テンプレートの元に戻すだけ任せる => その項目だけが元に戻せない操作に出る',
				'mode'                => 'select',
				'allowed'             => array( 'reset_template' ),
				'allowed_count'       => 1,
				'denied'              => null,
				'irreversible'        => array( 'Reset a template' ),
				'future'              => false,
				'intro'               => false,
				'external_note'       => false,
			),
			array(
				'test_condition_name' => '全部オフ => 読み取りだけで、元に戻せない操作の囲みが無い',
				'mode'                => 'select',
				'allowed'             => array(),
				'allowed_count'       => 0,
				'denied'              => null,
				'irreversible'        => array(),
				'future'              => false,
				'intro'               => false,
				'external_note'       => false,
			),
		);

		foreach ( $test_cases as $case ) {
			$name = $case['test_condition_name'];
			AiPermissions::save( get_current_user_id(), $case['mode'], $case['allowed'] );
			$html   = $this->render_screen();
			$denied = null === $case['denied'] ? $core_count + 1 - $case['allowed_count'] : count( $case['denied'] );

			$this->assert_form_usable( $html, $name );
			$this->assertCount( $case['allowed_count'] + 1, $this->texts( $html, '//section[h2="What it can do"]//li' ), $name );
			$actual_denied = $this->texts( $html, '//section[h2="Operations not entrusted"]//li' );
			$this->assertCount( $denied, $actual_denied, $name );
			if ( null !== $case['denied'] ) {
				$this->assertSame( $case['denied'], $actual_denied, $name );
			}
			// 補足を除いた項目名だけを比べる.
			$this->assertSame( $case['irreversible'], $this->texts( $html, '//section[contains(@class,"consent-warning")]//li/text()' ), $name );
			$this->assertSame( $case['irreversible'] ? 1 : 0, $this->xpath( $html )->query( '//section[contains(@class,"consent-warning")]' )->length, $name );
			$this->assertSame( $case['future'], str_contains( $html, 'Future AI operations will also be allowed.' ), $name );
			$this->assertSame( $case['intro'], str_contains( $html, 'The following operations remain unavailable until you enable them.' ), $name );
			$this->assertSame( $case['external_note'], str_contains( $html, 'Notes on operations added by other plugins' ), $name );
		}
	}

	/**
	 * 分類名・項目名・補足・AI の名前の記号が、文字のまま表示されることを確かめる.
	 *
	 * @return void
	 */
	public function test_vk_ai_connector_core_render_escaping() {
		$this->register_items(
			array(
				'consent-test/unsafe' => array(
					'group'       => 'unsafe',
					'group_label' => '50% <script>group()</script>',
					'label'       => '100% %s %9$s <script>label()</script>',
					'note'        => '%d <img src=x onerror=note()> %',
				),
			)
		);
		$test_cases = array(
			array(
				'test_condition_name' => 'AI の名前にタグと % がある => 文字のまま表示',
				'client_name'         => '<script>name()</script> 100% %s %3$s %',
			),
			array(
				'test_condition_name' => '通常の AI の名前 => 他のプラグインの文字列だけを文字のまま表示',
				'client_name'         => 'Claude Code',
			),
		);

		foreach ( $test_cases as $case ) {
			$name = $case['test_condition_name'];
			$html = $this->render_screen( $case['client_name'] );
			$this->assert_form_usable( $html, $name );
			$this->assertSame( 0, $this->xpath( $html )->query( '//script|//img' )->length, $name );
			$this->assertContains( '50% <script>group()</script>', $this->texts( $html, '//section//h3' ), $name );
			$this->assertContains( '100% %s %9$s <script>label()</script>%d <img src=x onerror=note()> %', $this->texts( $html, '//section//li' ), $name );
			$this->assertSame( array( $case['client_name'], $case['client_name'] ), $this->texts( $html, '//p//strong[not(.="サンプル工務店")]' ), $name );
		}
	}

	/**
	 * 画面ファイルの写しを一時ディレクトリに置いて描画する.
	 *
	 * @param string $search  画面ファイルの中で置き換える文字列.
	 * @param string $replace 置き換え後の文字列.
	 * @return string 画面の HTML.
	 */
	private function render_copied_screen( $search = '', $replace = '' ) {
		$directory = trailingslashit( get_temp_dir() ) . uniqid( 'consent-', true ) . '/';
		wp_mkdir_p( $directory );
		$template = file_get_contents( dirname( __DIR__ ) . '/vendor/wp-media/mcp-oauth/inc/Views/templates/consent-screen.php' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- 同梱ファイルを読むだけ.
		if ( '' !== $search ) {
			$this->assertStringContainsString( $search, $template, '置き換える文字列がある' );
			$template = str_replace( $search, $replace, $template );
		}
		file_put_contents( $directory . 'consent-screen.php', $template ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- テスト用の一時ファイル.

		$html = $this->render_screen( 'Claude Code', $directory );
		wp_delete_file( $directory . 'consent-screen.php' );
		rmdir( $directory ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- テスト用の一時ディレクトリ.
		return $html;
	}

	/**
	 * 関数 OauthConsentText::vk_ai_connector_core_filter_consent_output() のテスト（対象の限定）.
	 *
	 * @return void
	 */
	public function test_vk_ai_connector_core_filter_consent_output() {
		$filter = array( OauthConsentText::class, 'vk_ai_connector_core_filter_consent_output' );

		// 許可画面の外で同じ訳を引いて出力しても、HTML にならない.
		$paragraph  = __( self::ORIGINAL, 'mcp-oauth' );
		$expected   = htmlspecialchars( $paragraph, ENT_QUOTES, 'UTF-8' );
		$test_cases = array(
			array(
				'test_condition_name' => '訳を引いてから esc_html() => 1 段落の文',
				'actual'              => esc_html( $paragraph ),
			),
			array(
				'test_condition_name' => '画面ファイル以外から esc_html__() => 1 段落の文',
				'actual'              => esc_html__( self::ORIGINAL, 'mcp-oauth' ),
			),
		);
		__( 'Verified publisher: %s', 'mcp-oauth' );
		$this->assertFalse( has_filter( 'esc_html', $filter ), '画面の外で提供元の訳を引く: 登録しない' );
		foreach ( $test_cases as $case ) {
			$this->assertSame( $expected, $case['actual'], $case['test_condition_name'] );
			$this->assertFalse( has_filter( 'esc_html', $filter ), $case['test_condition_name'] . ': 登録しない' );
		}

		// 内容は同じでも、ライブラリ以外の場所の画面ファイルは対象にしない.
		$html = $this->render_copied_screen();
		$this->assert_form_usable( $html, '写しの画面ファイル' );
		$this->assertSame( array(), $this->texts( $html, '//section' ), '写しの画面ファイルは 1 段落' );
		$this->assertFalse( has_filter( 'esc_html', $filter ), '写しの画面ファイルでは登録しない' );

		// 翻訳の途中で別のフィルターが esc_html() を呼んでも、説明文は差し替える.
		$other = static function ( $translation, $text ) {
			if ( self::ORIGINAL === $text ) {
				esc_html( 'other' );
				esc_html__( 'other', 'default' );
			}
			return $translation;
		};
		add_filter( 'gettext', $other, 20, 2 );
		$html = $this->render_screen();
		remove_filter( 'gettext', $other, 20 );
		$this->assert_form_usable( $html, '別の出力が挟まる' );
		$this->assertNotEmpty( $this->texts( $html, '//section' ), '別の出力が挟まっても HTML' );
		$this->assertFalse( has_filter( 'esc_html', $filter ), '差し替えた後は外す' );

		// 後続のフィルターが文言を変えた場合は差し替えず、登録も残さない.
		$append = static function ( $translation, $text ) {
			return self::ORIGINAL === $text ? $translation . ' (appended)' : $translation;
		};
		add_filter( 'gettext', $append, 20, 2 );
		$html = $this->render_screen();
		remove_filter( 'gettext', $append, 20 );
		$this->assert_form_usable( $html, '文言が変わる' );
		$this->assertSame( array(), $this->texts( $html, '//section' ), '文言が変われば 1 段落' );
		$this->assertStringContainsString( '(appended)', $html, '後続のフィルターの文言を表示' );
		$this->assertFalse( has_filter( 'esc_html', $filter ), '一致しなくても外す' );
	}

	/**
	 * 翻訳文に % があるときや書式が壊れているときも、説明と許可・拒否が出ることを確かめる.
	 *
	 * @return void
	 */
	public function test_vk_ai_connector_core_get_consent_content_broken_translation() {
		$this->register_items(
			array(
				'consent-test/price' => array(
					'group'          => 'price',
					'group_label'    => 'Prices',
					'label'          => 'Rewrite prices',
					'note'           => '',
					'default_denied' => true,
				),
			)
		);

		// すべての訳の末尾に足す文字列.
		$suffixes = array(
			'文字としての % がある' => ' 100%',
			'%% がある'       => ' 100%%',
			'指定子が不正'       => ' %9$s %y %',
			'差し込みが引数より多い'  => ' %s %s %s %s %4$s',
			'幅の指定が極端に大きい'  => ' %99999999999s',
		);
		// 任せ方で、画面に出る文が変わる.
		$settings = array(
			'すべて任せる'        => array( 'all', array() ),
			'同期パターンの書き換えだけ' => array( 'select', array( 'update_pattern' ) ),
		);

		foreach ( $suffixes as $suffix_name => $suffix ) {
			$append = static function ( $translation ) use ( $suffix ) {
				$domain = func_get_arg( func_num_args() - 1 );
				return 'vk-ai-connector-core' === $domain ? $translation . $suffix : $translation;
			};
			add_filter( 'gettext', $append, 20, 3 );
			add_filter( 'gettext_with_context', $append, 20, 4 );
			$this->set_items( null );

			foreach ( $settings as $setting_name => $setting ) {
				AiPermissions::save( get_current_user_id(), $setting[0], $setting[1] );
				foreach ( array( false, true ) as $fails ) {
					$name  = $suffix_name . ' / ' . $setting_name . ( $fails ? ' / 1 段落' : ' / HTML' );
					$break = static function ( $translation, $text ) use ( $fails ) {
						if ( $fails && 'What it can do' === $text ) {
							throw new RuntimeException( 'broken' );
						}
						return $translation;
					};
					add_filter( 'gettext', $break, 30, 2 );
					$html = $this->render_screen( 'Claude Code', null, 'Example Inc.' );
					remove_filter( 'gettext', $break, 30 );

					$this->assert_form_usable( $html, $name );
					$this->assertSame( $fails, array() === $this->texts( $html, '//section' ), $name . ': 表示の形' );
					$this->assertContains( 'Claude Code', $this->texts( $html, '//p//strong' ), $name . ': 説明' );
					$this->assertStringContainsString( 'Example Inc.', $this->texts( $html, '//div[@class="verified-badge"]' )[0], $name . ': 提供元' );
				}
			}
			remove_filter( 'gettext', $append, 20 );
			remove_filter( 'gettext_with_context', $append, 20 );
		}

		// 日本語の訳でも同じ.
		$this->use_japanese();
		$append = static function ( $translation, $text, $domain ) {
			return 'vk-ai-connector-core' === $domain ? $translation . '%' : $translation;
		};
		add_filter( 'gettext', $append, 20, 3 );
		$this->set_items( null );
		$html = $this->render_screen();
		$this->assert_form_usable( $html, '日本語の訳に % がある' );
		$this->assertNotEmpty( $this->texts( $html, '//section' ), '日本語の訳に % がある: HTML' );
	}

	/**
	 * 翻訳した書式の受け付け方の表.
	 *
	 * 各行は、訳文の書式（format）と、差し込む値の数（1: 前置きと提供元、2: 依頼の文、3: 説明文全体）ごとの、そろえた後の書式（expected）.
	 * 最後の printf は、そろえる前の書式を素の sprintf に渡した場合との関係（same: 同じ表示、error: 例外、differs: 別の表示）.
	 *
	 * @return array[] 条件名をキーにした、format, expected, printf の組.
	 */
	public function data_formats() {
		$same  = array( 'same', 'same', 'same' );
		$error = array( 'error', 'error', 'error' );
		// 幅や型の指定はこの画面の文では使わないため、文字として扱う.
		$differs = array( 'differs', 'differs', 'differs' );

		// 値の数によらず同じ書式になる行.
		$row = static function ( $format, $expected, $printf ) {
			return array(
				$format,
				array(
					1 => $expected,
					2 => $expected,
					3 => $expected,
				),
				$printf,
			);
		};

		return array(
			'%1$s => そのまま'                   => $row( '%1$s', '%1$s', $same ),
			'番号なし 1 個 => %1$s'               => $row( '[%s]', '[%1$s]', $same ),
			'番号なし 2 個 => 値が 1 つなら同じ値、複数なら順番' => array(
				'%s / %s',
				array(
					1 => '%1$s / %1$s',
					2 => '%1$s / %2$s',
					3 => '%1$s / %2$s',
				),
				array( 'error', 'same', 'same' ),
			),
			'番号なしが引数より多い => 超えた分は文字'         => array(
				'%s %s %s %s',
				array(
					1 => '%1$s %1$s %1$s %1$s',
					2 => '%1$s %2$s %%s %%s',
					3 => '%1$s %2$s %3$s %%s',
				),
				$error,
			),
			'番号付きの後に番号なし => 番号なしは 1 から'      => array(
				'%2$s %s',
				array(
					1 => '%%2$s %1$s',
					2 => '%2$s %1$s',
					3 => '%2$s %1$s',
				),
				array( 'error', 'same', 'same' ),
			),
			'番号なしと番号付きの混在 => 別々に数える'         => array(
				'%s %2$s %s',
				array(
					1 => '%1$s %%2$s %1$s',
					2 => '%1$s %2$s %2$s',
					3 => '%1$s %2$s %2$s',
				),
				array( 'error', 'same', 'same' ),
			),
			'%3$s => 値が 3 つのときだけ差し込み先'       => array(
				'%3$s',
				array(
					1 => '%%3$s',
					2 => '%%3$s',
					3 => '%3$s',
				),
				array( 'error', 'error', 'same' ),
			),
			'%% => そのまま'                     => $row( '100%%', '100%%', $same ),
			'%%s => 文字の %s'                  => $row( '%%s', '%%s', $same ),
			'%%1$s => 文字の %1$s'              => $row( '%%1$s', '%%1$s', $same ),
			'単独の % => 文字（printf は %b と解釈する）' => $row( 'a % b', 'a %% b', $differs ),
			'文末の % => 文字'                    => $row( 'end %', 'end %%', $error ),
			'100% => 文字'                     => $row( '100%', '100%%', $error ),
			'(100%) => 文字'                   => $row( '(100%)', '(100%%)', $error ),
			'差し込み先の後ろに (100%) => 差し込み先は残す'   => $row( '%1$s (100%)', '%1$s (100%%)', $error ),
			'不正な指定子 => 文字'                   => $row( '%y', '%%y', $error ),
			'範囲外の番号 => 文字'                   => $row( '%9$s', '%%9$s', $error ),
			'2 桁の番号 => 文字'                   => $row( '%10$s', '%%10$s', $error ),
			'番号 0 => 文字'                     => $row( '%0$s', '%%0$s', $error ),
			'極端な幅指定 => 文字'                   => $row( '%99999999999s', '%%99999999999s', $error ),
			'幅の指定 => 文字'                     => $row( '%1$10s', '%%1$10s', $differs ),
			'別の型 => 文字'                      => $row( '%d', '%%d', $differs ),
			'差し込み先が無い => そのまま'               => $row( 'no placeholder', 'no placeholder', $same ),
		);
	}

	/**
	 * 関数 OauthConsentText::vk_ai_connector_core_normalize_format() のテスト.
	 *
	 * @dataProvider data_formats
	 *
	 * @param string   $format   訳文の書式.
	 * @param string[] $expected 差し込む値の数ごとの、そろえた後の書式.
	 * @param string[] $printf   素の sprintf との関係.
	 * @return void
	 */
	public function test_vk_ai_connector_core_normalize_format( $format, $expected, $printf ) {
		foreach ( array( 1, 2, 3 ) as $count ) {
			$name   = '差し込む値が ' . $count . ' 個';
			$args   = array_slice( array( 'A', 'B', 'C' ), 0, $count );
			$actual = OauthConsentText::vk_ai_connector_core_normalize_format( $format, $count );
			$this->assertSame( $expected[ $count ], $actual, $name );
			$this->assertSame( $actual, OauthConsentText::vk_ai_connector_core_normalize_format( $actual, $count ), $name . ': 2 回通しても同じ' );

			// 素の printf を基準にして、同じになるかを確かめる.
			$rendered = vsprintf( $actual, $args );
			try {
				$relation = vsprintf( $format, $args ) === $rendered ? 'same' : 'differs';
			} catch ( \Throwable $error ) {
				$relation = 'error';
			}
			$this->assertSame( $printf[ $count - 1 ], $relation, $name . ': printf との関係' );
		}
	}

	/**
	 * どの段階で訳文の書式が変わっても、実際の画面で説明と許可・拒否が出ることを確かめる.
	 *
	 * @dataProvider data_formats
	 *
	 * @param string   $format   訳文の書式.
	 * @param string[] $expected 差し込む値の数ごとの、そろえた後の書式.
	 * @return void
	 */
	public function test_vk_ai_connector_core_filter_consent_output_formats( $format, $expected ) {
		$client = 'Claude Code';
		$site   = 'サンプル工務店';
		$badge  = '//div[@class="verified-badge"]';
		$scope  = '(//p[@class="scope-text"])[1]';
		$hint   = ' If you do not recognize this request, choose "Deny".';
		$filter = array( OauthConsentText::class, 'vk_ai_connector_core_filter_consent_output' );

		// このプラグインの訳を変える場合。原文、表示する場所、期待する文字列.
		$cases = array(
			'自分の訳: 依頼の文' => array( 'gettext', 'vk-ai-connector-core', '%1$s is asking to connect to %2$s on your behalf.', $scope, sprintf( $expected[2], $client, $site ) . $hint ),
			'自分の訳: 前置き'  => array( 'gettext', 'vk-ai-connector-core', 'If you choose "Allow", %1$s can do the following, within the permissions of your user.', '//section[1]/p[1]', sprintf( $expected[1], $client ) ),
			'自分の訳: 提供元'  => array( 'gettext', 'vk-ai-connector-core', 'Verified publisher: %s', $badge, sprintf( $expected[1], 'Example Inc.' ) ),
		);
		// ライブラリの原文の訳を、後から別のフィルターが変える場合.
		foreach ( array( 'gettext', 'gettext_mcp-oauth', 'esc_html' ) as $hook ) {
			$cases[ $hook . ': 説明文' ] = array( $hook, 'mcp-oauth', self::ORIGINAL, $scope, sprintf( $expected[3], $client, $site, $client ) );
			$cases[ $hook . ': 提供元' ] = array( $hook, 'mcp-oauth', 'Verified publisher: %s', $badge, sprintf( $expected[1], 'Example Inc.' ) );
		}

		foreach ( $cases as $name => $case ) {
			list( $hook, $domain, $original, $query, $display ) = $case;

			// esc_html のフィルターには原文が渡らないため、画面に渡る訳で対象を見分ける.
			$target  = 'esc_html' === $hook ? translate( $original, $domain ) : $original; // phpcs:ignore WordPress.WP.I18n -- テストで対象の訳を引くため.
			$replace = static function ( $translation, $text ) use ( $hook, $domain, $target, $format ) {
				if ( $text !== $target ) {
					return $translation;
				}
				// gettext は全部の文言を通るため、テキストドメインも確かめる.
				if ( 'gettext' === $hook && func_get_arg( 2 ) !== $domain ) {
					return $translation;
				}
				return $format;
			};
			add_filter( $hook, $replace, 20, 3 );
			$html = $this->render_screen( $client, null, 'Example Inc.' );
			remove_filter( $hook, $replace, 20 );

			$this->assert_form_usable( $html, $name );
			$this->assertSame( array( trim( $display ) ), $this->texts( $html, $query ), $name );
			$this->assertFalse( has_filter( 'esc_html', $filter ), $name . ': 登録が残らない' );
		}
	}

	/**
	 * 組み立てた HTML が不正な書式になった場合は、事前の確認で 1 段落の文に戻ることを確かめる.
	 *
	 * @return void
	 */
	public function test_vk_ai_connector_core_filter_consent_output_invalid_html() {
		$test_cases = array(
			array(
				'test_condition_name' => '依頼の文のエスケープに範囲外の番号が足される => 1 段落',
				'target'              => '%1$s is asking to connect to %2$s on your behalf.',
				'suffix'              => ' %9$s',
			),
			array(
				'test_condition_name' => '前置きのエスケープに (100%) が足される => 1 段落',
				'target'              => 'If you choose "Allow", %1$s can do the following, within the permissions of your user.',
				'suffix'              => ' (100%)',
			),
		);

		foreach ( $test_cases as $case ) {
			$name    = $case['test_condition_name'];
			$applied = 0;
			// HTML の組み立ての中のエスケープだけに当たるフィルター.
			$append = static function ( $safe_text, $text ) use ( $case, &$applied ) {
				if ( $case['target'] !== $text ) {
					return $safe_text;
				}
				++$applied;
				return $safe_text . $case['suffix'];
			};
			add_filter( 'esc_html', $append, 20, 2 );
			$html = $this->render_screen();
			remove_filter( 'esc_html', $append, 20 );

			$this->assertSame( 1, $applied, $name . ': HTML を組み立てた' );
			$this->assert_form_usable( $html, $name );
			$this->assertSame( array(), $this->texts( $html, '//section' ), $name );
			$this->assertSame( array( 'Claude Code', 'サンプル工務店', 'Claude Code' ), $this->texts( $html, '//p[@class="scope-text"]/strong' ), $name . ': AI とサイトの名前' );
		}
	}

	/**
	 * 関数 OauthConsentText::vk_ai_connector_core_fill_placeholder() のテスト.
	 *
	 * @return void
	 */
	public function test_vk_ai_connector_core_fill_placeholder() {
		$test_cases = array(
			array(
				'test_condition_name' => '%s => 値',
				'format'              => 'A %s B',
				'value'               => 'x',
				'expected'            => 'A x B',
			),
			array(
				'test_condition_name' => '%1$s と %% => 値と %',
				'format'              => '100%% %1$s',
				'value'               => 'x',
				'expected'            => '100% x',
			),
			array(
				'test_condition_name' => '値の中の % => 解釈しない',
				'format'              => '%s %9$s %',
				'value'               => '%s %% %',
				'expected'            => '%s %% % %9$s %',
			),
		);
		foreach ( $test_cases as $case ) {
			$this->assertSame( $case['expected'], OauthConsentText::vk_ai_connector_core_fill_placeholder( $case['format'], $case['value'] ), $case['test_condition_name'] );
		}
	}

	/**
	 * 組み立てに失敗したときと、ライブラリの原文が違うときも、許可と拒否が使えることを確かめる.
	 *
	 * @return void
	 */
	public function test_vk_ai_connector_core_filter_consent_output_fallback() {
		// 画面ファイルの原文を 1 語変えた写しを描画する.
		$html = $this->render_copied_screen( 'is requesting access', 'requests access' );
		$this->assert_form_usable( $html, '原文が違う' );
		$this->assertStringContainsString( 'requests access to the MCP tools', $html, '原文が違えばライブラリ本来の文' );
		$this->assertSame( array(), $this->texts( $html, '//section' ), '原文が違えば差し替えない' );

		// HTML の組み立てだけで使う文言で例外を起こす.
		$break = static function ( $translation, $text ) {
			if ( 'What it can do' === $text ) {
				throw new RuntimeException( 'broken' );
			}
			return $translation;
		};
		add_filter( 'gettext', $break, 20, 2 );
		$html = $this->render_screen();
		remove_filter( 'gettext', $break, 20 );
		$this->assert_form_usable( $html, '組み立て失敗' );
		$this->assertSame( array(), $this->texts( $html, '//section' ), '組み立て失敗なら 1 段落' );
		$this->assertStringContainsString( 'can do the following, within the permissions of your user. Read posts and patterns', str_replace( array( '&quot;', "\n" ), array( '"', ' ' ), $html ), '1 段落にも重複した前置きが無い' );
	}
}
