<?php
/**
 * ファイル inc/diagnostics/ のテスト（接続の診断の判定・REST API・保存）.
 *
 * @package vk-ai-connector-core
 */

/**
 * 接続の診断のテスト.
 */
class DiagnosticsTest extends WP_UnitTestCase {

	/**
	 * 各テストのあとに、保存した結果と REST API のサーバーを元に戻す.
	 *
	 * @return void
	 */
	public function tear_down() {
		delete_option( \VektorInc\AiConnectorCore\Diagnostics\DiagnosticsRest::VK_AI_CONNECTOR_CORE_DIAGNOSTICS_OPTION );
		delete_option( 'permalink_structure' );
		parent::tear_down();
	}

	/**
	 * 窓口が、ログイン情報なしのリクエストに返す結果（正常）を作る.
	 *
	 * @return array 観測結果.
	 */
	private function observation_bearer() {
		return array(
			'status'           => 401,
			'www_authenticate' => 'Bearer realm="https://example.com", resource_metadata="https://example.com/.well-known/oauth-protected-resource"',
			'body'             => '{"code":"mcp_unauthorized"}',
		);
	}

	/**
	 * 窓口が、無効なトークンのリクエストに返す結果（正常）を作る.
	 *
	 * @return array 観測結果.
	 */
	private function observation_invalid_token() {
		return array(
			'status'           => 401,
			'www_authenticate' => 'Bearer realm="https://example.com", error="invalid_token", error_description="JWT signature invalid or token expired."',
			'body'             => '{"code":"mcp_unauthorized"}',
		);
	}

	/**
	 * JSON を返した結果を作る.
	 *
	 * @param array $json 返した JSON.
	 * @return array 観測結果.
	 */
	private function observation_json( $json ) {
		return array(
			'status'           => 200,
			'www_authenticate' => '',
			'body'             => wp_json_encode( $json ),
		);
	}

	/**
	 * 窓口のアドレス（テスト用）.
	 */
	const ENDPOINT = 'https://example.com/wp-json/mcp/mcp-oauth-server';

	/**
	 * 値が null でないかを返す（上書きで null を入れた項目を消すために使う）.
	 *
	 * @param mixed $value 値.
	 * @return bool null でなければ true.
	 */
	public function is_not_null( $value ) {
		return null !== $value;
	}

	/**
	 * 同梱ライブラリ（mcp-oauth）が /.well-known/oauth-protected-resource で返す JSON と同じ形の観測結果を作る.
	 *
	 * @param array  $override 上書きする値（null を入れた項目は消す）.
	 * @param string $issuer  認可サーバーのアドレス.
	 * @return array 観測結果.
	 */
	private function observation_protected_resource( $override = array(), $issuer = 'https://example.com' ) {
		$json = array_merge(
			array(
				'resource'                 => self::ENDPOINT,
				'authorization_servers'    => array( $issuer ),
				'bearer_methods_supported' => array( 'header' ),
				'scopes_supported'         => array( 'mcp' ),
			),
			$override
		);
		return $this->observation_json( array_filter( $json, array( $this, 'is_not_null' ) ) );
	}

	/**
	 * 同梱ライブラリ（mcp-oauth）が認可サーバーの文書として返す JSON と同じ形の観測結果を作る.
	 *
	 * @param string $issuer   発行元.
	 * @param array  $override 上書きする値（null を入れた項目は消す）.
	 * @return array 観測結果.
	 */
	private function observation_authorization_server( $issuer, $override = array() ) {
		$base = untrailingslashit( $issuer );
		$json = array_merge(
			array(
				'issuer'                                => $issuer,
				'authorization_endpoint'                => $base . '/oauth/authorize',
				'token_endpoint'                        => $base . '/oauth/token',
				'revocation_endpoint'                   => $base . '/oauth/revoke',
				'response_types_supported'              => array( 'code' ),
				'grant_types_supported'                 => array( 'authorization_code', 'refresh_token' ),
				'code_challenge_methods_supported'      => array( 'S256' ),
				'scopes_supported'                      => array( 'mcp' ),
				'token_endpoint_auth_methods_supported' => array( 'none' ),
			),
			$override
		);
		return $this->observation_json( array_filter( $json, array( $this, 'is_not_null' ) ) );
	}

	/**
	 * 問題の無いサイトの状態と、すべて正常の観測結果を作る.
	 *
	 * @return array state と observations を持つ配列.
	 */
	private function healthy_case() {
		return array(
			'state'        => array(
				'home_url'                    => 'https://example.com',
				'is_ssl'                      => true,
				'behind_cloudflare'           => false,
				'permalink_structure'         => '/%postname%/',
				'app_passwords_blocked_scope' => '',
				'issuer'                      => 'https://example.com',
				'endpoint'                    => self::ENDPOINT,
			),
			'observations' => array(
				'endpoint_anonymous'   => $this->observation_bearer(),
				'endpoint_token'       => $this->observation_invalid_token(),
				'protected_resource'   => $this->observation_protected_resource(),
				'authorization_server' => $this->observation_authorization_server( 'https://example.com/' ),
			),
		);
	}

	/**
	 * 関数 \VektorInc\AiConnectorCore\Diagnostics\DiagnosticsChecks::vk_ai_connector_core_classify_diagnostic_observation() のテスト.
	 *
	 * @return void
	 */
	public function test_vk_ai_connector_core_classify_diagnostic_observation() {
		// テストの配列.
		$test_cases = array(
			array(
				'test_condition_name' => '送信に失敗した => failed',
				'observation'         => array( 'failed' => true ),
				'expected'            => 'failed',
			),
			array(
				'test_condition_name' => '配列でない => failed',
				'observation'         => null,
				'expected'            => 'failed',
			),
			array(
				'test_condition_name' => '管理画面とサイトのアドレスが違い送らなかった => cross_origin',
				'observation'         => array( 'cross_origin' => true ),
				'expected'            => 'cross_origin',
			),
			array(
				'test_condition_name' => '転送された => redirect',
				'observation'         => array( 'redirected' => true ),
				'expected'            => 'redirect',
			),
			array(
				'test_condition_name' => '401 で Basic を求められた => basic_auth',
				'observation'         => array(
					'status'           => 401,
					'www_authenticate' => 'Basic realm="Restricted"',
				),
				'expected'            => 'basic_auth',
			),
			array(
				'test_condition_name' => '401 で Bearer（エラー無し） => bearer',
				'observation'         => $this->observation_bearer(),
				'expected'            => 'bearer',
			),
			array(
				'test_condition_name' => '401 で Bearer に invalid_token が付く => bearer_invalid_token',
				'observation'         => $this->observation_invalid_token(),
				'expected'            => 'bearer_invalid_token',
			),
			array(
				'test_condition_name' => 'rest_no_route の JSON => rest_no_route',
				'observation'         => array(
					'status' => 404,
					'body'   => '{"code":"rest_no_route"}',
				),
				'expected'            => 'rest_no_route',
			),
			array(
				'test_condition_name' => 'rest_ で始まる別のエラー => rest_error',
				'observation'         => array(
					'status' => 401,
					'body'   => '{"code":"rest_cannot_access"}',
				),
				'expected'            => 'rest_error',
			),
			array(
				'test_condition_name' => '200 の JSON => json',
				'observation'         => $this->observation_json( array( 'a' => 1 ) ),
				'expected'            => 'json',
			),
			array(
				'test_condition_name' => '200 だが JSON でない => not_json',
				'observation'         => array(
					'status' => 200,
					'body'   => '<html></html>',
				),
				'expected'            => 'not_json',
			),
			array(
				'test_condition_name' => 'JSON でない 403 => forbidden',
				'observation'         => array(
					'status' => 403,
					'body'   => 'Forbidden',
				),
				'expected'            => 'forbidden',
			),
			array(
				'test_condition_name' => 'JSON でない 404 => not_found',
				'observation'         => array(
					'status' => 404,
					'body'   => 'Not Found',
				),
				'expected'            => 'not_found',
			),
			array(
				'test_condition_name' => '500 => other',
				'observation'         => array( 'status' => 500 ),
				'expected'            => 'other',
			),
		);

		foreach ( $test_cases as $case ) {
			$this->assertSame( $case['expected'], \VektorInc\AiConnectorCore\Diagnostics\DiagnosticsChecks::vk_ai_connector_core_classify_diagnostic_observation( $case['observation'] ), $case['test_condition_name'] );
		}
	}

	/**
	 * 関数 \VektorInc\AiConnectorCore\Diagnostics\DiagnosticsChecks::vk_ai_connector_core_is_private_host() のテスト.
	 *
	 * @return void
	 */
	public function test_vk_ai_connector_core_is_private_host() {
		// テストの配列.
		$test_cases = array(
			array(
				'test_condition_name' => 'localhost => 見えない場所',
				'host'                => 'localhost',
				'expected'            => true,
			),
			array(
				'test_condition_name' => '.local の名前 => 見えない場所',
				'host'                => 'mysite.local',
				'expected'            => true,
			),
			array(
				'test_condition_name' => '.test の名前 => 見えない場所',
				'host'                => 'mysite.test',
				'expected'            => true,
			),
			array(
				'test_condition_name' => '社内向けの IP => 見えない場所',
				'host'                => '192.168.0.10',
				'expected'            => true,
			),
			array(
				'test_condition_name' => 'ループバックの IP => 見えない場所',
				'host'                => '127.0.0.1',
				'expected'            => true,
			),
			array(
				'test_condition_name' => '公開されているドメイン => 見える場所',
				'host'                => 'example.com',
				'expected'            => false,
			),
			array(
				'test_condition_name' => '公開されている IP => 見える場所',
				'host'                => '8.8.8.8',
				'expected'            => false,
			),
			array(
				'test_condition_name' => '空文字 => 見える場所として扱う',
				'host'                => '',
				'expected'            => false,
			),
		);

		foreach ( $test_cases as $case ) {
			$this->assertSame( $case['expected'], \VektorInc\AiConnectorCore\Diagnostics\DiagnosticsChecks::vk_ai_connector_core_is_private_host( $case['host'] ), $case['test_condition_name'] );
		}
	}

	/**
	 * 関数 \VektorInc\AiConnectorCore\Diagnostics\DiagnosticsChecks::vk_ai_connector_core_is_behind_cloudflare() のテスト.
	 *
	 * @return void
	 */
	public function test_vk_ai_connector_core_is_behind_cloudflare() {
		// テストの配列.
		$test_cases = array(
			array(
				'test_condition_name' => 'CF-Ray のヘッダーがある => Cloudflare 経由',
				'server'              => array( 'HTTP_CF_RAY' => 'abc-NRT' ),
				'expected'            => true,
			),
			array(
				'test_condition_name' => 'CF-Connecting-IP のヘッダーがある => Cloudflare 経由',
				'server'              => array( 'HTTP_CF_CONNECTING_IP' => '1.2.3.4' ),
				'expected'            => true,
			),
			array(
				'test_condition_name' => 'どちらも無い => 経由していない',
				'server'              => array( 'HTTP_HOST' => 'example.com' ),
				'expected'            => false,
			),
		);

		foreach ( $test_cases as $case ) {
			$this->assertSame( $case['expected'], \VektorInc\AiConnectorCore\Diagnostics\DiagnosticsChecks::vk_ai_connector_core_is_behind_cloudflare( $case['server'] ), $case['test_condition_name'] );
		}
	}

	/**
	 * 関数 \VektorInc\AiConnectorCore\OAuth\OauthConnectionsPage::vk_ai_connector_core_is_plain_permalink() のテスト.
	 *
	 * @return void
	 */
	public function test_vk_ai_connector_core_is_plain_permalink() {
		// テストの配列.
		$test_cases = array(
			array(
				'test_condition_name' => '空文字（基本） => true',
				'structure'           => '',
				'expected'            => true,
			),
			array(
				'test_condition_name' => '投稿名 => false',
				'structure'           => '/%postname%/',
				'expected'            => false,
			),
			array(
				'test_condition_name' => 'false（オプション未設定） => true',
				'structure'           => false,
				'expected'            => true,
			),
		);

		foreach ( $test_cases as $case ) {
			$this->assertSame( $case['expected'], \VektorInc\AiConnectorCore\OAuth\OauthConnectionsPage::vk_ai_connector_core_is_plain_permalink( $case['structure'] ), $case['test_condition_name'] );
		}
	}

	/**
	 * 関数 \VektorInc\AiConnectorCore\OAuth\OauthBootstrap::vk_ai_connector_core_get_application_passwords_blocked_scope() のテスト.
	 *
	 * @return void
	 */
	public function test_vk_ai_connector_core_get_application_passwords_blocked_scope() {
		$user_id = self::factory()->user->create( array( 'role' => 'administrator' ) );

		// 使える状態.
		$this->assertSame( '', \VektorInc\AiConnectorCore\OAuth\OauthBootstrap::vk_ai_connector_core_get_application_passwords_blocked_scope( $user_id ), '使える => 空文字' );

		// ユーザー単位で使えない状態.
		add_filter( 'wp_is_application_passwords_available_for_user', '__return_false' );
		$this->assertSame( 'user', \VektorInc\AiConnectorCore\OAuth\OauthBootstrap::vk_ai_connector_core_get_application_passwords_blocked_scope( $user_id ), 'ユーザーだけ使えない => user' );
		$this->assertSame( '', \VektorInc\AiConnectorCore\OAuth\OauthBootstrap::vk_ai_connector_core_get_application_passwords_blocked_scope( 0 ), 'ユーザーを指定しない場合はサイト全体だけを見る => 空文字' );
		remove_filter( 'wp_is_application_passwords_available_for_user', '__return_false' );

		// サイト全体で使えない状態.
		add_filter( 'wp_is_application_passwords_available', '__return_false' );
		$this->assertSame( 'site', \VektorInc\AiConnectorCore\OAuth\OauthBootstrap::vk_ai_connector_core_get_application_passwords_blocked_scope( $user_id ), 'サイト全体で使えない => site' );
		remove_filter( 'wp_is_application_passwords_available', '__return_false' );
	}

	/**
	 * 関数 \VektorInc\AiConnectorCore\Diagnostics\DiagnosticsChecks::vk_ai_connector_core_check_visibility() のテスト.
	 *
	 * @return void
	 */
	public function test_vk_ai_connector_core_check_visibility() {
		// テストの配列.
		$test_cases = array(
			array(
				'test_condition_name' => '公開されているドメインで問題なし => ok',
				'home_url'            => 'https://example.com',
				'observations'        => array( 'endpoint_anonymous' => $this->observation_bearer() ),
				'expected'            => 'ok',
			),
			array(
				'test_condition_name' => 'localhost => warning',
				'home_url'            => 'http://localhost:9516',
				'observations'        => array(),
				'expected'            => 'warning',
			),
			array(
				'test_condition_name' => '社内向けの IP => warning',
				'home_url'            => 'http://192.168.1.5',
				'observations'        => array(),
				'expected'            => 'warning',
			),
			array(
				'test_condition_name' => 'どれかの確認で Basic 認証を求められた => warning',
				'home_url'            => 'https://example.com',
				'observations'        => array(
					'protected_resource' => array(
						'status'           => 401,
						'www_authenticate' => 'Basic realm="x"',
					),
				),
				'expected'            => 'warning',
			),
			array(
				'test_condition_name' => '送信に失敗した確認だけ（見える場所と判定できないが、要確認にはしない） => ok',
				'home_url'            => 'https://example.com',
				'observations'        => array( 'endpoint_anonymous' => array( 'failed' => true ) ),
				'expected'            => 'ok',
			),
		);

		foreach ( $test_cases as $case ) {
			$result = \VektorInc\AiConnectorCore\Diagnostics\DiagnosticsChecks::vk_ai_connector_core_check_visibility( $case['home_url'], $case['observations'] );
			$this->assertSame( $case['expected'], $result['status'], $case['test_condition_name'] );
		}
	}

	/**
	 * 関数 \VektorInc\AiConnectorCore\Diagnostics\DiagnosticsChecks::vk_ai_connector_core_check_https() のテスト.
	 *
	 * @return void
	 */
	public function test_vk_ai_connector_core_check_https() {
		// テストの配列.
		$test_cases = array(
			array(
				'test_condition_name' => 'https で WordPress も https と認識 => ok',
				'home_url'            => 'https://example.com',
				'is_ssl'              => true,
				'cloudflare'          => false,
				'expected'            => 'ok',
			),
			array(
				'test_condition_name' => 'http の公開サイト => warning',
				'home_url'            => 'http://example.com',
				'is_ssl'              => false,
				'cloudflare'          => false,
				'expected'            => 'warning',
			),
			array(
				'test_condition_name' => 'localhost の http は暗号化の項目では許す（上部の警告と同じ判定） => ok',
				'home_url'            => 'http://localhost:9516',
				'is_ssl'              => false,
				'cloudflare'          => false,
				'expected'            => 'ok',
			),
			array(
				'test_condition_name' => 'アドレスは https なのに WordPress が https と認識していない => warning',
				'home_url'            => 'https://example.com',
				'is_ssl'              => false,
				'cloudflare'          => false,
				'expected'            => 'warning',
			),
			array(
				'test_condition_name' => '同じ食い違いが Cloudflare 経由 => warning',
				'home_url'            => 'https://example.com',
				'is_ssl'              => false,
				'cloudflare'          => true,
				'expected'            => 'warning',
			),
		);

		foreach ( $test_cases as $case ) {
			$result = \VektorInc\AiConnectorCore\Diagnostics\DiagnosticsChecks::vk_ai_connector_core_check_https( $case['home_url'], $case['is_ssl'], $case['cloudflare'] );
			$this->assertSame( $case['expected'], $result['status'], $case['test_condition_name'] );
		}

		// http のままのときも、直せない人向けの引き渡しの案内がある（サーバー会社への問い合わせは書かない）.
		$http = \VektorInc\AiConnectorCore\Diagnostics\DiagnosticsChecks::vk_ai_connector_core_check_https( 'http://example.com', false, false );
		$this->assertStringContainsString( 'server side', $http['action'] );
		$this->assertStringContainsString( 'ask the person who built the site', $http['action'] );
		$this->assertStringNotContainsStringIgnoringCase( 'hosting', $http['action'] );

		// Cloudflare 経由のときだけ、Cloudflare の設定を案内する.
		$with    = \VektorInc\AiConnectorCore\Diagnostics\DiagnosticsChecks::vk_ai_connector_core_check_https( 'https://example.com', false, true );
		$without = \VektorInc\AiConnectorCore\Diagnostics\DiagnosticsChecks::vk_ai_connector_core_check_https( 'https://example.com', false, false );
		$this->assertStringContainsString( 'Cloudflare', $with['action'] );
		$this->assertStringNotContainsString( 'Cloudflare', $without['action'] );
	}

	/**
	 * 関数 \VektorInc\AiConnectorCore\Diagnostics\DiagnosticsChecks::vk_ai_connector_core_check_permalink() のテスト.
	 *
	 * @return void
	 */
	public function test_vk_ai_connector_core_check_permalink() {
		// テストの配列.
		$test_cases = array(
			array(
				'test_condition_name' => '投稿名 => ok',
				'structure'           => '/%postname%/',
				'expected'            => 'ok',
			),
			array(
				'test_condition_name' => '日付と投稿名 => ok',
				'structure'           => '/%year%/%monthnum%/%postname%/',
				'expected'            => 'ok',
			),
			array(
				'test_condition_name' => '基本（空文字） => warning',
				'structure'           => '',
				'expected'            => 'warning',
			),
		);

		foreach ( $test_cases as $case ) {
			$result = \VektorInc\AiConnectorCore\Diagnostics\DiagnosticsChecks::vk_ai_connector_core_check_permalink( $case['structure'] );
			$this->assertSame( $case['expected'], $result['status'], $case['test_condition_name'] );
		}

		// 要確認のときは、パーマリンク設定へのリンクを持つ.
		$result = \VektorInc\AiConnectorCore\Diagnostics\DiagnosticsChecks::vk_ai_connector_core_check_permalink( '' );
		$this->assertStringContainsString( 'options-permalink.php', $result['link']['url'] );
		$this->assertStringContainsString( '{link}', $result['action'] );
	}

	/**
	 * 関数 \VektorInc\AiConnectorCore\Diagnostics\DiagnosticsChecks::vk_ai_connector_core_check_application_passwords() のテスト.
	 *
	 * @return void
	 */
	public function test_vk_ai_connector_core_check_application_passwords() {
		// テストの配列.
		$test_cases = array(
			array(
				'test_condition_name' => '使える => ok',
				'scope'               => '',
				'expected'            => 'ok',
			),
			array(
				'test_condition_name' => 'サイト全体で使えない => warning',
				'scope'               => 'site',
				'expected'            => 'warning',
			),
			array(
				'test_condition_name' => 'ユーザーが使えない => warning',
				'scope'               => 'user',
				'expected'            => 'warning',
			),
		);

		foreach ( $test_cases as $case ) {
			$result = \VektorInc\AiConnectorCore\Diagnostics\DiagnosticsChecks::vk_ai_connector_core_check_application_passwords( $case['scope'] );
			$this->assertSame( $case['expected'], $result['status'], $case['test_condition_name'] );
		}
	}

	/**
	 * 関数 \VektorInc\AiConnectorCore\Diagnostics\DiagnosticsChecks::vk_ai_connector_core_check_rest_api() のテスト.
	 *
	 * @return void
	 */
	public function test_vk_ai_connector_core_check_rest_api() {
		// テストの配列.
		$test_cases = array(
			array(
				'test_condition_name' => '窓口が 401 + Bearer を返した => ok',
				'observation'         => $this->observation_bearer(),
				'expected'            => 'ok',
			),
			array(
				'test_condition_name' => '送信に失敗した => unknown',
				'observation'         => array( 'failed' => true ),
				'expected'            => 'unknown',
			),
			array(
				'test_condition_name' => '窓口が rest_no_route => warning',
				'observation'         => array(
					'status' => 404,
					'body'   => '{"code":"rest_no_route"}',
				),
				'expected'            => 'warning',
			),
			array(
				'test_condition_name' => 'REST API を止める rest_ のエラー => warning',
				'observation'         => array(
					'status' => 401,
					'body'   => '{"code":"rest_cannot_access"}',
				),
				'expected'            => 'warning',
			),
			array(
				'test_condition_name' => 'JSON でない 403（不正アクセスを止める仕組み） => warning',
				'observation'         => array(
					'status' => 403,
					'body'   => 'Forbidden',
				),
				'expected'            => 'warning',
			),
			array(
				'test_condition_name' => 'Basic 認証に止められた => warning',
				'observation'         => array(
					'status'           => 401,
					'www_authenticate' => 'Basic realm="x"',
				),
				'expected'            => 'warning',
			),
		);

		foreach ( $test_cases as $case ) {
			$result = \VektorInc\AiConnectorCore\Diagnostics\DiagnosticsChecks::vk_ai_connector_core_check_rest_api( $case['observation'] );
			$this->assertSame( $case['expected'], $result['status'], $case['test_condition_name'] );
		}
	}

	/**
	 * 関数 \VektorInc\AiConnectorCore\Diagnostics\DiagnosticsChecks::vk_ai_connector_core_check_well_known() のテスト.
	 *
	 * @return void
	 */
	public function test_vk_ai_connector_core_check_well_known() {
		$resource      = $this->observation_protected_resource();
		$resource_blog = $this->observation_protected_resource( array(), 'https://example.com/blog' );

		// テストの配列.
		$test_cases = array(
			array(
				'test_condition_name' => 'ドメイン直下で、両方の文書が正常（issuer は末尾のスラッシュ違い） => ok',
				'issuer'              => 'https://example.com',
				'observations'        => array(
					'protected_resource'   => $resource,
					'authorization_server' => $this->observation_authorization_server( 'https://example.com/' ),
				),
				'expected'            => 'ok',
			),
			array(
				'test_condition_name' => 'サブディレクトリで openid-configuration が正常 => ok',
				'issuer'              => 'https://example.com/blog',
				'observations'        => array(
					'protected_resource'   => $resource_blog,
					'openid_configuration' => $this->observation_authorization_server( 'https://example.com/blog' ),
				),
				'expected'            => 'ok',
			),
			array(
				'test_condition_name' => 'サブディレクトリで openid-configuration が 404 => warning',
				'issuer'              => 'https://example.com/blog',
				'observations'        => array(
					'protected_resource'   => $resource_blog,
					'openid_configuration' => array(
						'status' => 404,
						'body'   => 'Not Found',
					),
				),
				'expected'            => 'warning',
			),
			array(
				'test_condition_name' => 'サブディレクトリでは oauth-authorization-server が正常でも見ない（openid-configuration が無い） => warning',
				'issuer'              => 'https://example.com/blog',
				'observations'        => array(
					'protected_resource'   => $resource_blog,
					'authorization_server' => $this->observation_authorization_server( 'https://example.com/blog' ),
					'openid_configuration' => array( 'status' => 404 ),
				),
				'expected'            => 'warning',
			),
			array(
				'test_condition_name' => 'protected-resource が 404 => warning',
				'issuer'              => 'https://example.com',
				'observations'        => array(
					'protected_resource'   => array( 'status' => 404 ),
					'authorization_server' => $this->observation_authorization_server( 'https://example.com' ),
				),
				'expected'            => 'warning',
			),
			array(
				'test_condition_name' => '転送された（301 など） => warning',
				'issuer'              => 'https://example.com',
				'observations'        => array(
					'protected_resource'   => array( 'redirected' => true ),
					'authorization_server' => $this->observation_authorization_server( 'https://example.com' ),
				),
				'expected'            => 'warning',
			),
			array(
				'test_condition_name' => '発行元がサイトと違う => warning',
				'issuer'              => 'https://example.com',
				'observations'        => array(
					'protected_resource'   => $resource,
					'authorization_server' => $this->observation_authorization_server( 'https://www.example.com' ),
				),
				'expected'            => 'warning',
			),
			array(
				'test_condition_name' => 'protected-resource が 200 の {"message":"maintenance"} => warning',
				'issuer'              => 'https://example.com',
				'observations'        => array(
					'protected_resource'   => $this->observation_json( array( 'message' => 'maintenance' ) ),
					'authorization_server' => $this->observation_authorization_server( 'https://example.com' ),
				),
				'expected'            => 'warning',
			),
			array(
				'test_condition_name' => 'protected-resource の resource が別サイトの窓口 => warning',
				'issuer'              => 'https://example.com',
				'observations'        => array(
					'protected_resource'   => $this->observation_protected_resource( array( 'resource' => 'https://other.example/wp-json/mcp/mcp-oauth-server' ) ),
					'authorization_server' => $this->observation_authorization_server( 'https://example.com' ),
				),
				'expected'            => 'warning',
			),
			array(
				'test_condition_name' => 'protected-resource の authorization_servers に issuer が無い => warning',
				'issuer'              => 'https://example.com',
				'observations'        => array(
					'protected_resource'   => $this->observation_protected_resource( array(), 'https://other.example' ),
					'authorization_server' => $this->observation_authorization_server( 'https://example.com' ),
				),
				'expected'            => 'warning',
			),
			array(
				'test_condition_name' => 'protected-resource の authorization_servers が配列でない => warning',
				'issuer'              => 'https://example.com',
				'observations'        => array(
					'protected_resource'   => $this->observation_protected_resource( array( 'authorization_servers' => 'https://example.com' ) ),
					'authorization_server' => $this->observation_authorization_server( 'https://example.com' ),
				),
				'expected'            => 'warning',
			),
			array(
				'test_condition_name' => 'protected-resource の resource が文字列でない => warning',
				'issuer'              => 'https://example.com',
				'observations'        => array(
					'protected_resource'   => $this->observation_protected_resource( array( 'resource' => array( self::ENDPOINT ) ) ),
					'authorization_server' => $this->observation_authorization_server( 'https://example.com' ),
				),
				'expected'            => 'warning',
			),
			array(
				'test_condition_name' => '認可サーバーの文書に authorization_endpoint が無い => warning',
				'issuer'              => 'https://example.com',
				'observations'        => array(
					'protected_resource'   => $this->observation_protected_resource(),
					'authorization_server' => $this->observation_authorization_server( 'https://example.com', array( 'authorization_endpoint' => null ) ),
				),
				'expected'            => 'warning',
			),
			array(
				'test_condition_name' => '認可サーバーの文書に token_endpoint が無い => warning',
				'issuer'              => 'https://example.com',
				'observations'        => array(
					'protected_resource'   => $this->observation_protected_resource(),
					'authorization_server' => $this->observation_authorization_server( 'https://example.com', array( 'token_endpoint' => null ) ),
				),
				'expected'            => 'warning',
			),
			array(
				'test_condition_name' => '認可サーバーの文書の token_endpoint が文字列でない => warning',
				'issuer'              => 'https://example.com',
				'observations'        => array(
					'protected_resource'   => $this->observation_protected_resource(),
					'authorization_server' => $this->observation_authorization_server( 'https://example.com', array( 'token_endpoint' => array( 'x' ) ) ),
				),
				'expected'            => 'warning',
			),
			array(
				'test_condition_name' => '認可サーバーの文書が 200 の {"issuer":...} だけ（必須項目の欠落） => warning',
				'issuer'              => 'https://example.com',
				'observations'        => array(
					'protected_resource'   => $this->observation_protected_resource(),
					'authorization_server' => $this->observation_json( array( 'issuer' => 'https://example.com' ) ),
				),
				'expected'            => 'warning',
			),
			array(
				'test_condition_name' => '送信に失敗しただけで、ほかに問題なし => unknown',
				'issuer'              => 'https://example.com',
				'observations'        => array(
					'protected_resource'   => array( 'failed' => true ),
					'authorization_server' => array( 'failed' => true ),
				),
				'expected'            => 'unknown',
			),
		);

		foreach ( $test_cases as $case ) {
			$result = \VektorInc\AiConnectorCore\Diagnostics\DiagnosticsChecks::vk_ai_connector_core_check_well_known( $case['observations'], $case['issuer'], self::ENDPOINT );
			$this->assertSame( $case['expected'], $result['status'], $case['test_condition_name'] );
		}
	}

	/**
	 * 関数 \VektorInc\AiConnectorCore\Diagnostics\DiagnosticsChecks::vk_ai_connector_core_check_authorization() のテスト.
	 *
	 * @return void
	 */
	public function test_vk_ai_connector_core_check_authorization() {
		// テストの配列.
		$test_cases = array(
			array(
				'test_condition_name' => '試しのトークンが届き、窓口が invalid_token を返した => ok',
				'token'               => $this->observation_invalid_token(),
				'anonymous'           => $this->observation_bearer(),
				'expected'            => 'ok',
			),
			array(
				'test_condition_name' => 'トークンを付けたのに invalid_token が付かない（ヘッダーが削られた） => warning',
				'token'               => $this->observation_bearer(),
				'anonymous'           => $this->observation_bearer(),
				'expected'            => 'warning',
			),
			array(
				'test_condition_name' => '送信に失敗した => unknown',
				'token'               => array( 'failed' => true ),
				'anonymous'           => $this->observation_bearer(),
				'expected'            => 'unknown',
				'reason'              => 'failed',
			),
			array(
				'test_condition_name' => '窓口に届いていない（REST API が要確認）ので判定できない => unknown',
				'token'               => array(
					'status' => 403,
					'body'   => 'Forbidden',
				),
				'anonymous'           => array(
					'status' => 403,
					'body'   => 'Forbidden',
				),
				'expected'            => 'unknown',
				'reason'              => 'unreachable',
			),
			array(
				'test_condition_name' => '窓口は応答しているが、トークン付きの応答だけ読み取れない（403） => unknown（読み取れない）',
				'token'               => array(
					'status' => 403,
					'body'   => 'Forbidden',
				),
				'anonymous'           => $this->observation_bearer(),
				'expected'            => 'unknown',
				'reason'              => 'unjudged',
			),
		);

		foreach ( $test_cases as $case ) {
			$result = \VektorInc\AiConnectorCore\Diagnostics\DiagnosticsChecks::vk_ai_connector_core_check_authorization( $case['token'], $case['anonymous'] );
			$this->assertSame( $case['expected'], $result['status'], $case['test_condition_name'] );
			if ( isset( $case['reason'] ) ) {
				$this->assertSame( $case['reason'], $result['reason'], $case['test_condition_name'] );
			}
		}
	}

	/**
	 * 関数 \VektorInc\AiConnectorCore\Diagnostics\DiagnosticsChecks::vk_ai_connector_core_evaluate_diagnostics() のテスト（わざとつながらない状態を作る）.
	 *
	 * @return void
	 */
	public function test_vk_ai_connector_core_evaluate_diagnostics() {
		$healthy = $this->healthy_case();

		// 状態と観測結果を変えて、要確認になる項目を見る.
		$plain                                 = $healthy;
		$plain['state']['permalink_structure'] = '';

		$no_authorization                                   = $healthy;
		$no_authorization['observations']['endpoint_token'] = $this->observation_bearer();

		$rest_blocked                                       = $healthy;
		$rest_blocked['observations']['endpoint_anonymous'] = array(
			'status' => 401,
			'body'   => '{"code":"rest_cannot_access"}',
		);

		$well_known_missing                                       = $healthy;
		$well_known_missing['observations']['protected_resource'] = array( 'status' => 404 );

		$flexible_ssl                    = $healthy;
		$flexible_ssl['state']['is_ssl'] = false;

		$all_failed                 = $healthy;
		$all_failed['observations'] = array(
			'endpoint_anonymous'   => array( 'failed' => true ),
			'endpoint_token'       => array( 'failed' => true ),
			'protected_resource'   => array( 'failed' => true ),
			'authorization_server' => array( 'failed' => true ),
		);

		// テストの配列.
		$test_cases = array(
			array(
				'test_condition_name' => '問題の無いサイト => 7 項目とも ok',
				'case'                => $healthy,
				'expected'            => array(
					'visibility'    => 'ok',
					'https'         => 'ok',
					'permalink'     => 'ok',
					'app_passwords' => 'ok',
					'rest_api'      => 'ok',
					'well_known'    => 'ok',
					'authorization' => 'ok',
				),
			),
			array(
				'test_condition_name' => 'パーマリンクが基本 => permalink が warning',
				'case'                => $plain,
				'expected'            => array(
					'visibility'    => 'ok',
					'https'         => 'ok',
					'permalink'     => 'warning',
					'app_passwords' => 'ok',
					'rest_api'      => 'ok',
					'well_known'    => 'ok',
					'authorization' => 'ok',
				),
			),
			array(
				'test_condition_name' => 'Authorization ヘッダーが削られる => authorization が warning',
				'case'                => $no_authorization,
				'expected'            => array(
					'visibility'    => 'ok',
					'https'         => 'ok',
					'permalink'     => 'ok',
					'app_passwords' => 'ok',
					'rest_api'      => 'ok',
					'well_known'    => 'ok',
					'authorization' => 'warning',
				),
			),
			array(
				'test_condition_name' => 'REST API を止められている（試しのトークンは届く） => rest_api だけが warning',
				'case'                => $rest_blocked,
				'expected'            => array(
					'visibility'    => 'ok',
					'https'         => 'ok',
					'permalink'     => 'ok',
					'app_passwords' => 'ok',
					'rest_api'      => 'warning',
					'well_known'    => 'ok',
					'authorization' => 'ok',
				),
			),
			array(
				'test_condition_name' => '/.well-known/ が 404 => well_known が warning',
				'case'                => $well_known_missing,
				'expected'            => array(
					'visibility'    => 'ok',
					'https'         => 'ok',
					'permalink'     => 'ok',
					'app_passwords' => 'ok',
					'rest_api'      => 'ok',
					'well_known'    => 'warning',
					'authorization' => 'ok',
				),
			),
			array(
				'test_condition_name' => 'https なのに WordPress が https と認識していない => https が warning',
				'case'                => $flexible_ssl,
				'expected'            => array(
					'visibility'    => 'ok',
					'https'         => 'warning',
					'permalink'     => 'ok',
					'app_passwords' => 'ok',
					'rest_api'      => 'ok',
					'well_known'    => 'ok',
					'authorization' => 'ok',
				),
			),
			array(
				'test_condition_name' => '送信がすべて失敗 => 送信に頼る 3 項目が unknown',
				'case'                => $all_failed,
				'expected'            => array(
					'visibility'    => 'ok',
					'https'         => 'ok',
					'permalink'     => 'ok',
					'app_passwords' => 'ok',
					'rest_api'      => 'unknown',
					'well_known'    => 'unknown',
					'authorization' => 'unknown',
				),
			),
		);

		foreach ( $test_cases as $case ) {
			$result = \VektorInc\AiConnectorCore\Diagnostics\DiagnosticsChecks::vk_ai_connector_core_evaluate_diagnostics( $case['case']['observations'], $case['case']['state'] );
			$actual = array();
			foreach ( $result['items'] as $item ) {
				$actual[ $item['id'] ] = $item['status'];
			}
			$this->assertSame( $case['expected'], $actual, $case['test_condition_name'] );
		}

		// 項目は 7 つで、AI がサイトに届くまでの順に並ぶ.
		$result = \VektorInc\AiConnectorCore\Diagnostics\DiagnosticsChecks::vk_ai_connector_core_evaluate_diagnostics( $healthy['observations'], $healthy['state'] );
		$this->assertSame( array( 'visibility', 'https', 'permalink', 'app_passwords', 'rest_api', 'well_known', 'authorization' ), wp_list_pluck( $result['items'], 'id' ) );
	}

	/**
	 * 関数 \VektorInc\AiConnectorCore\Diagnostics\DiagnosticsChecks::vk_ai_connector_core_build_diagnostic_summary() のテスト.
	 *
	 * @return void
	 */
	public function test_vk_ai_connector_core_build_diagnostic_summary() {
		$item = static function ( $id, $status, $reason = 'failed' ) {
			return array(
				'id'     => $id,
				'status' => $status,
				'reason' => $reason,
			);
		};

		// テストの配列.
		$test_cases = array(
			array(
				'test_condition_name' => 'すべて ok => status ok、要確認の項目なし',
				'items'               => array( $item( 'a', 'ok' ), $item( 'b', 'ok' ) ),
				'expected_status'     => 'ok',
				'expected_ids'        => array(),
				'expected_contains'   => '2',
			),
			array(
				'test_condition_name' => '2 項目が warning => status warning、その 2 項目の ID を持つ',
				'items'               => array( $item( 'a', 'warning' ), $item( 'b', 'ok' ), $item( 'c', 'warning' ) ),
				'expected_status'     => 'warning',
				'expected_ids'        => array( 'a', 'c' ),
				'expected_contains'   => '2',
			),
			array(
				'test_condition_name' => 'unknown が複数あっても、サイトが止めている説明は 1 回だけ',
				'items'               => array( $item( 'a', 'unknown' ), $item( 'b', 'unknown' ), $item( 'c', 'ok' ) ),
				'expected_status'     => 'warning',
				'expected_ids'        => array(),
				'expected_contains'   => 'blocking communication',
			),
			array(
				'test_condition_name' => '窓口に届かず判定できない（unreachable）だけなら、通信を止めている説明は出さず、REST API を直す案内を出す',
				'items'               => array( $item( 'a', 'warning' ), $item( 'b', 'unknown', 'unreachable' ) ),
				'expected_status'     => 'warning',
				'expected_ids'        => array( 'a' ),
				'expected_contains'   => 'after the "REST API (the entrance AI uses)" item is fixed',
				'expected_not'        => 'blocking communication',
			),
			array(
				'test_condition_name' => '応答が想定と違い判定できない（unjudged）なら、通信の失敗とは言わず、引き渡しの案内を出す',
				'items'               => array( $item( 'a', 'unknown', 'unjudged' ) ),
				'expected_status'     => 'warning',
				'expected_ids'        => array(),
				'expected_contains'   => 'ask the person who built the site',
				'expected_not'        => 'communication itself failed',
			),
		);

		foreach ( $test_cases as $case ) {
			$summary = \VektorInc\AiConnectorCore\Diagnostics\DiagnosticsChecks::vk_ai_connector_core_build_diagnostic_summary( $case['items'] );
			$this->assertSame( $case['expected_status'], $summary['status'], $case['test_condition_name'] );
			$this->assertSame( $case['expected_ids'], $summary['warning_ids'], $case['test_condition_name'] );
			$this->assertStringContainsString( $case['expected_contains'], $summary['message'], $case['test_condition_name'] );
			if ( isset( $case['expected_not'] ) ) {
				$this->assertStringNotContainsString( $case['expected_not'], $summary['message'], $case['test_condition_name'] );
			}
		}

		// サイトが止めている説明は 1 回だけ出る.
		$summary = \VektorInc\AiConnectorCore\Diagnostics\DiagnosticsChecks::vk_ai_connector_core_build_diagnostic_summary( array( $item( 'a', 'unknown' ), $item( 'b', 'unknown' ) ) );
		$this->assertSame( 1, substr_count( $summary['message'], 'blocking communication' ) );
	}

	/**
	 * 窓口が 403 で応答するとき、ログイン情報の項目は「通信の失敗」ではなく「REST API を直してから」と案内することのテスト.
	 *
	 * @return void
	 */
	public function test_evaluate_diagnostics_explains_unreachable_authorization_without_blaming_communication() {
		$case                                       = $this->healthy_case();
		$forbidden                                  = array(
			'status' => 403,
			'body'   => 'Forbidden',
		);
		$case['observations']['endpoint_anonymous'] = $forbidden;
		$case['observations']['endpoint_token']     = $forbidden;

		$result = \VektorInc\AiConnectorCore\Diagnostics\DiagnosticsChecks::vk_ai_connector_core_evaluate_diagnostics( $case['observations'], $case['state'] );
		$this->assertSame( 'unknown', $result['items'][6]['status'] );
		$this->assertSame( 'unreachable', $result['items'][6]['reason'] );
		$this->assertStringNotContainsString( 'communication', $result['summary']['message'] );
		$this->assertStringNotContainsString( 'communication', $result['copy_text'] );
		$this->assertStringContainsString( 'REST API', $result['summary']['message'] );
	}

	/**
	 * 発見用の文書が 200 でも中身が違う（メンテナンス中の表示）とき、well_known が要確認になることのテスト.
	 *
	 * @return void
	 */
	public function test_evaluate_diagnostics_detects_maintenance_page_as_well_known() {
		$case                                       = $this->healthy_case();
		$case['observations']['protected_resource'] = $this->observation_json( array( 'message' => 'maintenance' ) );

		$result = \VektorInc\AiConnectorCore\Diagnostics\DiagnosticsChecks::vk_ai_connector_core_evaluate_diagnostics( $case['observations'], $case['state'] );
		$this->assertSame( 'warning', $result['items'][5]['status'] );
		$this->assertSame( 'well_known', $result['items'][5]['id'] );
	}

	/**
	 * 要確認の文に、サーバー会社への問い合わせを促す文が入らないことのテスト.
	 *
	 * @return void
	 */
	public function test_evaluate_diagnostics_does_not_tell_to_contact_the_hosting_company() {
		$case                                       = $this->healthy_case();
		$case['state']['permalink_structure']       = '';
		$case['state']['is_ssl']                    = false;
		$case['observations']['endpoint_token']     = $this->observation_bearer();
		$case['observations']['protected_resource'] = array( 'status' => 404 );

		$result = \VektorInc\AiConnectorCore\Diagnostics\DiagnosticsChecks::vk_ai_connector_core_evaluate_diagnostics( $case['observations'], $case['state'] );
		foreach ( $result['items'] as $item ) {
			$text = $item['problem'] . $item['action'];
			$this->assertStringNotContainsStringIgnoringCase( 'hosting', $text, $item['id'] );
			$this->assertStringNotContainsString( 'server company', $text, $item['id'] );
		}
		$this->assertStringNotContainsString( 'hosting', $result['copy_text'] );
	}

	/**
	 * 関数 \VektorInc\AiConnectorCore\Diagnostics\DiagnosticsChecks::vk_ai_connector_core_build_diagnostic_copy_text() のテスト.
	 *
	 * @return void
	 */
	public function test_vk_ai_connector_core_build_diagnostic_copy_text() {
		$items = array(
			\VektorInc\AiConnectorCore\Diagnostics\DiagnosticsChecks::vk_ai_connector_core_build_diagnostic_result(
				'permalink',
				'warning',
				'PROBLEM',
				'Open {link} now.',
				array(
					'label' => 'Permalinks',
					'url'   => 'https://example.com/wp-admin/options-permalink.php',
				)
			),
			\VektorInc\AiConnectorCore\Diagnostics\DiagnosticsChecks::vk_ai_connector_core_build_diagnostic_result( 'https', 'ok' ),
		);

		$text = \VektorInc\AiConnectorCore\Diagnostics\DiagnosticsChecks::vk_ai_connector_core_build_diagnostic_copy_text( $items, 'SUMMARY', 'https://example.com' );

		$this->assertStringContainsString( 'https://example.com', $text, 'サイトのアドレスを含む' );
		$this->assertStringContainsString( 'SUMMARY', $text, 'まとめを含む' );
		$this->assertStringContainsString( 'PROBLEM', $text, '要確認の項目は何が起きているかを含む' );
		$this->assertStringContainsString( 'Open Permalinks (https://example.com/wp-admin/options-permalink.php) now.', $text, '{link} を画面名と URL に置き換える' );
	}

	/**
	 * 関数 \VektorInc\AiConnectorCore\Diagnostics\DiagnosticsRest::vk_ai_connector_core_get_diagnostic_probes() のテスト.
	 *
	 * @return void
	 */
	public function test_vk_ai_connector_core_get_diagnostic_probes() {
		// テストの配列.
		$test_cases = array(
			array(
				'test_condition_name' => 'ドメイン直下 => oauth-authorization-server を確かめる',
				'issuer'              => 'http://example.org',
				'expected'            => array( 'endpoint_anonymous', 'endpoint_token', 'protected_resource', 'authorization_server' ),
			),
			array(
				'test_condition_name' => 'サブディレクトリ => openid-configuration を確かめる',
				'issuer'              => 'http://example.org/blog',
				'expected'            => array( 'endpoint_anonymous', 'endpoint_token', 'protected_resource', 'openid_configuration' ),
			),
		);

		foreach ( $test_cases as $case ) {
			$probes = \VektorInc\AiConnectorCore\Diagnostics\DiagnosticsRest::vk_ai_connector_core_get_diagnostic_probes( $case['issuer'] );
			$this->assertSame( $case['expected'], wp_list_pluck( $probes, 'id' ), $case['test_condition_name'] );
		}

		// 試しのトークンは、トークン付きの確認にだけ付く.
		$probes = wp_list_pluck( \VektorInc\AiConnectorCore\Diagnostics\DiagnosticsRest::vk_ai_connector_core_get_diagnostic_probes( 'http://example.org' ), 'headers', 'id' );
		$this->assertArrayNotHasKey( 'Authorization', $probes['endpoint_anonymous'] );
		$this->assertStringStartsWith( 'Bearer ', $probes['endpoint_token']['Authorization'] );
	}

	/**
	 * 関数 \VektorInc\AiConnectorCore\Diagnostics\DiagnosticsRest::vk_ai_connector_core_sanitize_diagnostic_observations() のテスト.
	 *
	 * @return void
	 */
	public function test_vk_ai_connector_core_sanitize_diagnostic_observations() {
		$long = str_repeat( 'a', 30000 );

		$clean = \VektorInc\AiConnectorCore\Diagnostics\DiagnosticsRest::vk_ai_connector_core_sanitize_diagnostic_observations(
			array(
				'endpoint_anonymous' => array(
					'status'           => '401',
					'www_authenticate' => 'Bearer realm="x"',
					'body'             => $long,
					'unexpected'       => 'dropped',
				),
				'unknown_id'         => array( 'status' => 200 ),
				'endpoint_token'     => 'not-an-array',
			)
		);

		$this->assertSame( array( 'endpoint_anonymous' ), array_keys( $clean ), '知らない ID と配列でない値は捨てる' );
		$this->assertSame( 401, $clean['endpoint_anonymous']['status'], '状態コードは整数にする' );
		$this->assertSame( 20000, strlen( $clean['endpoint_anonymous']['body'] ), '本文は 20000 文字までにする' );
		$this->assertArrayNotHasKey( 'unexpected', $clean['endpoint_anonymous'], '知らないキーは捨てる' );
		$this->assertSame( array(), \VektorInc\AiConnectorCore\Diagnostics\DiagnosticsRest::vk_ai_connector_core_sanitize_diagnostic_observations( 'text' ), '配列でない入力 => 空配列' );

		// 送らなかった印と、管理画面のアドレスを受け取る。アドレスは origin の形のものだけ通す.
		$clean = \VektorInc\AiConnectorCore\Diagnostics\DiagnosticsRest::vk_ai_connector_core_sanitize_diagnostic_observations(
			array(
				'endpoint_anonymous' => array(
					'cross_origin' => true,
					'origin'       => 'http://www.example.com/path',
				),
				'endpoint_token'     => array(
					'cross_origin' => true,
					'origin'       => 'javascript:alert(1)',
				),
			)
		);
		$this->assertTrue( $clean['endpoint_anonymous']['cross_origin'] );
		$this->assertSame( 'http://www.example.com', $clean['endpoint_anonymous']['origin'] );
		$this->assertSame( '', $clean['endpoint_token']['origin'], 'アドレスでない値は捨てる' );
	}

	/**
	 * 関数 \VektorInc\AiConnectorCore\Diagnostics\DiagnosticsRest::vk_ai_connector_core_can_run_diagnostics() のテスト（権限チェック）.
	 *
	 * @return void
	 */
	public function test_vk_ai_connector_core_can_run_diagnostics() {
		// テストの配列.
		$test_cases = array(
			array(
				'test_condition_name' => '管理者 => 実行できる',
				'role'                => 'administrator',
				'expected'            => true,
			),
			array(
				'test_condition_name' => '編集者 => 実行できない',
				'role'                => 'editor',
				'expected'            => false,
			),
			array(
				'test_condition_name' => '購読者 => 実行できない',
				'role'                => 'subscriber',
				'expected'            => false,
			),
		);

		foreach ( $test_cases as $case ) {
			wp_set_current_user( self::factory()->user->create( array( 'role' => $case['role'] ) ) );
			$this->assertSame( $case['expected'], \VektorInc\AiConnectorCore\Diagnostics\DiagnosticsRest::vk_ai_connector_core_can_run_diagnostics(), $case['test_condition_name'] );
		}

		wp_set_current_user( 0 );
		$this->assertFalse( \VektorInc\AiConnectorCore\Diagnostics\DiagnosticsRest::vk_ai_connector_core_can_run_diagnostics(), 'ログインしていない => 実行できない' );
	}

	/**
	 * REST API POST /vk-ai-connector-core/v1/diagnostics/evaluate のテスト.
	 *
	 * @return void
	 */
	public function test_diagnostics_evaluate_route() {
		update_option( 'permalink_structure', '/%postname%/' );

		// ルートを登録した REST サーバーを用意する.
		$server = rest_get_server();
		do_action( 'rest_api_init' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress 本体のフック.

		$observations = array(
			'endpoint_anonymous'   => $this->observation_bearer(),
			'endpoint_token'       => $this->observation_bearer(),
			'protected_resource'   => array( 'status' => 404 ),
			'authorization_server' => array( 'status' => 404 ),
		);

		// テストの配列.
		$test_cases = array(
			array(
				'test_condition_name' => '管理者 => 200',
				'role'                => 'administrator',
				'expected'            => 200,
			),
			array(
				'test_condition_name' => '編集者 => 403',
				'role'                => 'editor',
				'expected'            => 403,
			),
			array(
				'test_condition_name' => '購読者 => 403',
				'role'                => 'subscriber',
				'expected'            => 403,
			),
			array(
				'test_condition_name' => 'ログインしていない => 401',
				'role'                => '',
				'expected'            => 401,
			),
		);

		foreach ( $test_cases as $case ) {
			wp_set_current_user( '' === $case['role'] ? 0 : self::factory()->user->create( array( 'role' => $case['role'] ) ) );

			$request = new WP_REST_Request( 'POST', '/vk-ai-connector-core/v1/diagnostics/evaluate' );
			$request->set_header( 'Content-Type', 'application/json' );
			$request->set_body( wp_json_encode( array( 'observations' => $observations ) ) );
			$response = $server->dispatch( $request );

			$this->assertSame( $case['expected'], $response->get_status(), $case['test_condition_name'] );
		}

		// 管理者の結果は、判定と前回の結果の保存まで行われる.
		delete_option( \VektorInc\AiConnectorCore\Diagnostics\DiagnosticsRest::VK_AI_CONNECTOR_CORE_DIAGNOSTICS_OPTION );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$request = new WP_REST_Request( 'POST', '/vk-ai-connector-core/v1/diagnostics/evaluate' );
		$request->set_header( 'Content-Type', 'application/json' );
		$request->set_body( wp_json_encode( array( 'observations' => $observations ) ) );
		$data = $server->dispatch( $request )->get_data();

		$statuses = wp_list_pluck( $data['items'], 'status', 'id' );
		$this->assertSame( 'warning', $statuses['well_known'], '/.well-known/ が 404 => 要確認' );
		$this->assertArrayHasKey( 'time_label', $data );
		$this->assertNotNull( \VektorInc\AiConnectorCore\Diagnostics\DiagnosticsRest::vk_ai_connector_core_get_last_diagnostics(), '前回の結果が保存される' );
	}

	/**
	 * 関数 \VektorInc\AiConnectorCore\Diagnostics\DiagnosticsRest::vk_ai_connector_core_get_last_diagnostics() のテスト.
	 *
	 * @return void
	 */
	public function test_vk_ai_connector_core_get_last_diagnostics() {
		// 保存が無い.
		$this->assertNull( \VektorInc\AiConnectorCore\Diagnostics\DiagnosticsRest::vk_ai_connector_core_get_last_diagnostics(), '保存が無い => null' );

		// 壊れた値.
		update_option( \VektorInc\AiConnectorCore\Diagnostics\DiagnosticsRest::VK_AI_CONNECTOR_CORE_DIAGNOSTICS_OPTION, 'broken' );
		$this->assertNull( \VektorInc\AiConnectorCore\Diagnostics\DiagnosticsRest::vk_ai_connector_core_get_last_diagnostics(), '壊れた値 => null' );

		// 正しい値.
		update_option(
			\VektorInc\AiConnectorCore\Diagnostics\DiagnosticsRest::VK_AI_CONNECTOR_CORE_DIAGNOSTICS_OPTION,
			array(
				'items' => array( \VektorInc\AiConnectorCore\Diagnostics\DiagnosticsChecks::vk_ai_connector_core_build_diagnostic_result( 'https', 'ok' ) ),
				'time'  => 1700000000,
			)
		);
		$last = \VektorInc\AiConnectorCore\Diagnostics\DiagnosticsRest::vk_ai_connector_core_get_last_diagnostics();
		$this->assertNotEmpty( $last['time_label'], '日時の文字列が付く' );
	}

	/**
	 * 関数 \VektorInc\AiConnectorCore\Diagnostics\DiagnosticsSection::vk_ai_connector_core_render_diagnostics_section() のテスト（権限による出し分け）.
	 *
	 * @return void
	 */
	public function test_vk_ai_connector_core_render_diagnostics_section() {
		// テストの配列.
		$test_cases = array(
			array(
				'test_condition_name' => '管理者 => 診断するボタンと、それでもつながらないときの案内が出る',
				'role'                => 'administrator',
				'contains'            => array( 'id="diagnose"', 'vk-ai-connector-core-diagnose-run', 'role="status"' ),
				'not_contains'        => array( 'look at the connection diagnosis on this screen' ),
			),
			array(
				'test_condition_name' => '編集者 => 管理者に見てもらう 1 文だけが出る',
				'role'                => 'editor',
				'contains'            => array( 'id="diagnose"', 'look at the connection diagnosis on this screen' ),
				'not_contains'        => array( 'vk-ai-connector-core-diagnose-run', 'Cloudflare', 'security plugin' ),
			),
		);

		foreach ( $test_cases as $case ) {
			wp_set_current_user( self::factory()->user->create( array( 'role' => $case['role'] ) ) );
			ob_start();
			\VektorInc\AiConnectorCore\Diagnostics\DiagnosticsSection::vk_ai_connector_core_render_diagnostics_section();
			$html = ob_get_clean();

			foreach ( $case['contains'] as $needle ) {
				$this->assertStringContainsString( $needle, $html, $case['test_condition_name'] );
			}
			foreach ( $case['not_contains'] as $needle ) {
				$this->assertStringNotContainsString( $needle, $html, $case['test_condition_name'] );
			}
		}
	}

	/**
	 * 関数 \VektorInc\AiConnectorCore\Diagnostics\DiagnosticsChecks::vk_ai_connector_core_get_origin() のテスト.
	 *
	 * @return void
	 */
	public function test_vk_ai_connector_core_get_origin() {
		// テストの配列.
		$test_cases = array(
			array(
				'test_condition_name' => 'パスは落とす',
				'url'                 => 'https://example.com/wp-json/mcp/x?a=1',
				'expected'            => 'https://example.com',
			),
			array(
				'test_condition_name' => '標準のポートは省き、ホストは小文字にする',
				'url'                 => 'HTTPS://Example.com:443/',
				'expected'            => 'https://example.com',
			),
			array(
				'test_condition_name' => 'http の 80 も省く',
				'url'                 => 'http://example.com:80',
				'expected'            => 'http://example.com',
			),
			array(
				'test_condition_name' => '標準でないポートは残す',
				'url'                 => 'http://localhost:9516/x',
				'expected'            => 'http://localhost:9516',
			),
			array(
				'test_condition_name' => 'www の有無は別のアドレス',
				'url'                 => 'https://www.example.com',
				'expected'            => 'https://www.example.com',
			),
			array(
				'test_condition_name' => 'http・https 以外は空',
				'url'                 => 'javascript:alert(1)',
				'expected'            => '',
			),
			array(
				'test_condition_name' => '読めない値は空',
				'url'                 => 'not a url',
				'expected'            => '',
			),
		);

		foreach ( $test_cases as $case ) {
			$this->assertSame( $case['expected'], \VektorInc\AiConnectorCore\Diagnostics\DiagnosticsChecks::vk_ai_connector_core_get_origin( $case['url'] ), $case['test_condition_name'] );
		}
	}

	/**
	 * 管理画面とサイトのアドレスが違い、送らなかった（cross_origin）ときの判定と説明のテスト.
	 *
	 * @return void
	 */
	public function test_evaluate_diagnostics_explains_cross_origin() {
		$case = $this->healthy_case();
		$skip = array(
			'cross_origin' => true,
			'origin'       => 'http://www.example.com',
		);
		foreach ( array( 'endpoint_anonymous', 'endpoint_token', 'protected_resource', 'authorization_server' ) as $id ) {
			$case['observations'][ $id ] = $skip;
		}

		$result = \VektorInc\AiConnectorCore\Diagnostics\DiagnosticsChecks::vk_ai_connector_core_evaluate_diagnostics( $case['observations'], $case['state'] );
		$items  = array_column( $result['items'], null, 'id' );

		// 確かめられない 3 項目が、理由 cross_origin の「確認できませんでした」になる.
		foreach ( array( 'rest_api', 'well_known', 'authorization' ) as $id ) {
			$this->assertSame( 'unknown', $items[ $id ]['status'], $id );
			$this->assertSame( 'cross_origin', $items[ $id ]['reason'], $id );
		}
		$this->assertSame( 'http://www.example.com', $items['rest_api']['origins']['admin'] );
		$this->assertSame( 'https://example.com', $items['well_known']['origins']['site'] );

		// まとめには、比べた 2 つのアドレスと、次にやることが出る。通信を止めている説明は出さない.
		$message = $result['summary']['message'];
		$this->assertStringContainsString( 'http://www.example.com', $message );
		$this->assertStringContainsString( 'https://example.com', $message );
		$this->assertStringContainsString( '"WordPress Address (URL)"', $message );
		$this->assertStringContainsString( '{link}', $message, '一般設定へのリンクの位置を持つ' );
		$this->assertStringContainsString( 'options-general.php', $result['summary']['link']['url'] );
		$this->assertStringContainsString( 'ask the person who built the site', $message, '自分で直せないときの行き先を伝える' );
		$this->assertStringNotContainsString( '{link}', $result['copy_text'], 'コピー用の文は画面名と URL に置き換える' );
		$this->assertStringContainsString( 'options-general.php', $result['copy_text'] );
		$this->assertStringNotContainsString( 'communication', $message );
		$this->assertSame( 'warning', $result['summary']['status'] );

		// コピー用の文にも、確認できなかった理由が入る.
		$this->assertStringContainsString( 'differs from the address of the site', $result['copy_text'] );
	}

	/**
	 * 一部だけ送らなかった（cross_origin）とき、要確認の項目はそのまま要確認になることのテスト.
	 *
	 * @return void
	 */
	public function test_check_well_known_prefers_warning_over_cross_origin() {
		$observations = array(
			'protected_resource'   => array( 'cross_origin' => true ),
			'authorization_server' => array( 'redirected' => true ),
		);
		$result       = \VektorInc\AiConnectorCore\Diagnostics\DiagnosticsChecks::vk_ai_connector_core_check_well_known( $observations, 'https://example.com', self::ENDPOINT, 'https://example.com' );
		$this->assertSame( 'warning', $result['status'] );
	}

	/**
	 * 関数 \VektorInc\AiConnectorCore\Diagnostics\DiagnosticsChecks::vk_ai_connector_core_get_unknown_reason_text() のテスト（コピー用の文に入る 1 行）.
	 *
	 * @return void
	 */
	public function test_vk_ai_connector_core_get_unknown_reason_text() {
		// テストの配列.
		$test_cases = array(
			array(
				'test_condition_name' => 'failed',
				'item'                => array( 'reason' => 'failed' ),
				'expected'            => 'communication itself failed',
			),
			array(
				'test_condition_name' => 'reason が無い => 通信の失敗',
				'item'                => array(),
				'expected'            => 'communication itself failed',
			),
			array(
				'test_condition_name' => 'unreachable',
				'item'                => array( 'reason' => 'unreachable' ),
				'expected'            => 'REST API did not answer',
			),
			array(
				'test_condition_name' => 'unjudged',
				'item'                => array( 'reason' => 'unjudged' ),
				'expected'            => 'response was not what was expected',
			),
			array(
				'test_condition_name' => 'cross_origin => 2 つのアドレスを含む',
				'item'                => array(
					'reason'  => 'cross_origin',
					'origins' => array(
						'admin' => 'http://a.example',
						'site'  => 'https://b.example',
					),
				),
				'expected'            => 'http://a.example',
			),
		);

		foreach ( $test_cases as $case ) {
			$this->assertStringContainsString( $case['expected'], \VektorInc\AiConnectorCore\Diagnostics\DiagnosticsChecks::vk_ai_connector_core_get_unknown_reason_text( $case['item'] ), $case['test_condition_name'] );
		}

		// コピー用の文に、確認できなかった項目の理由が入る.
		$text = \VektorInc\AiConnectorCore\Diagnostics\DiagnosticsChecks::vk_ai_connector_core_build_diagnostic_copy_text( array( \VektorInc\AiConnectorCore\Diagnostics\DiagnosticsChecks::vk_ai_connector_core_build_unknown_result( 'rest_api', 'unreachable' ) ), 'SUMMARY', 'https://example.com' );
		$this->assertStringContainsString( '[Could not be checked] REST API', $text );
		$this->assertStringContainsString( 'REST API did not answer', $text );
	}

	/**
	 * 診断の画面の JavaScript が、サイトと別のアドレスへ送らず、判定用の送り先をこの画面のアドレスに合わせていることのテスト.
	 *
	 * @return void
	 */
	public function test_diagnostics_script_guards_origin_and_fits_copy_field() {
		$script = file_get_contents( \VektorInc\AiConnectorCore\Core::root_path() . 'assets/js/diagnostics.js' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- 同梱の JavaScript を読むだけ。
		$this->assertStringContainsString( 'cross_origin: true', $script, '別のアドレスへは送らない' );
		$this->assertStringContainsString( 'window.location.origin + evaluateUrl.pathname', $script, '判定の送り先はこの画面のアドレス' );
		$this->assertStringContainsString( 'fitCopyField();', $script, 'コピー欄の高さを中身に合わせる' );
	}

	/**
	 * 項目の一覧の CSS が、状態の列を一覧で共有し、項目に枠を付けず、コピー欄の高さに上限を付けていないことのテスト.
	 *
	 * @return void
	 */
	public function test_diagnostics_stylesheet_layout() {
		$css = file_get_contents( \VektorInc\AiConnectorCore\Core::root_path() . 'assets/css/diagnostics.css' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- 同梱の CSS を読むだけ。
		$this->assertStringContainsString( 'subgrid', $css, '状態の列は一覧全体で共有する' );
		$this->assertStringNotContainsString( 'border-top', $css, '項目の要素に枠を付けない' );
		$this->assertStringNotContainsString( 'max-height', $css, 'コピー欄の高さに上限を付けない' );
	}

	/**
	 * 関数 \VektorInc\AiConnectorCore\Diagnostics\DiagnosticsRest::vk_ai_connector_core_handle_diagnostics_authorization() のテスト（権限・判定・前回の結果を保存しないこと）.
	 *
	 * @return void
	 */
	public function test_vk_ai_connector_core_handle_diagnostics_authorization() {
		update_option( 'permalink_structure', '/%postname%/' );

		// ルートを登録した REST サーバーを用意し、保存済みの前回の結果を置く.
		$server = rest_get_server();
		do_action( 'rest_api_init' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress 本体のフック.
		$option = \VektorInc\AiConnectorCore\Diagnostics\DiagnosticsRest::VK_AI_CONNECTOR_CORE_DIAGNOSTICS_OPTION;
		$last   = array(
			'items' => array( \VektorInc\AiConnectorCore\Diagnostics\DiagnosticsChecks::vk_ai_connector_core_build_diagnostic_result( 'https', 'ok' ) ),
			'time'  => 1700000000,
		);
		update_option( $option, $last );

		$both = static function ( $anonymous, $token ) {
			return array(
				'endpoint_anonymous' => $anonymous,
				'endpoint_token'     => $token,
			);
		};

		// テストの配列.
		$test_cases = array(
			array(
				'test_condition_name' => 'トークンを付けても bearer のまま => warning',
				'role'                => 'administrator',
				'observations'        => $both( $this->observation_bearer(), $this->observation_bearer() ),
				'expected_code'       => 200,
				'expected_status'     => 'warning',
			),
			array(
				'test_condition_name' => 'invalid_token が返る => ok',
				'role'                => 'administrator',
				'observations'        => $both( $this->observation_bearer(), $this->observation_invalid_token() ),
				'expected_code'       => 200,
				'expected_status'     => 'ok',
			),
			array(
				'test_condition_name' => '通信の失敗 => unknown',
				'role'                => 'administrator',
				'observations'        => $both( array( 'failed' => true ), array( 'failed' => true ) ),
				'expected_code'       => 200,
				'expected_status'     => 'unknown',
			),
			array(
				'test_condition_name' => '別のアドレスで送らなかった => unknown',
				'role'                => 'administrator',
				'observations'        => $both( array( 'cross_origin' => true ), array( 'cross_origin' => true ) ),
				'expected_code'       => 200,
				'expected_status'     => 'unknown',
			),
			array(
				'test_condition_name' => '観測結果が空 => unknown',
				'role'                => 'administrator',
				'observations'        => array(),
				'expected_code'       => 200,
				'expected_status'     => 'unknown',
			),
			array(
				'test_condition_name' => '編集者 => 403',
				'role'                => 'editor',
				'observations'        => $both( $this->observation_bearer(), $this->observation_bearer() ),
				'expected_code'       => 403,
				'expected_status'     => null,
			),
			array(
				'test_condition_name' => 'ログインしていない => 401',
				'role'                => '',
				'observations'        => $both( $this->observation_bearer(), $this->observation_bearer() ),
				'expected_code'       => 401,
				'expected_status'     => null,
			),
		);

		foreach ( $test_cases as $case ) {
			wp_set_current_user( '' === $case['role'] ? 0 : self::factory()->user->create( array( 'role' => $case['role'] ) ) );

			$request = new WP_REST_Request( 'POST', '/vk-ai-connector-core/v1/diagnostics/authorization' );
			$request->set_header( 'Content-Type', 'application/json' );
			$request->set_body( wp_json_encode( array( 'observations' => (object) $case['observations'] ) ) );
			$response = $server->dispatch( $request );
			$data     = $response->get_data();

			$this->assertSame( $case['expected_code'], $response->get_status(), $case['test_condition_name'] );
			if ( 200 === $case['expected_code'] ) {
				$this->assertSame( $case['expected_status'], $data['status'], $case['test_condition_name'] );
				// 画面に出す文は warning のときだけ返す.
				$this->assertSame( 'warning' === $case['expected_status'], isset( $data['message'] ), $case['test_condition_name'] );
			}
			if ( 'warning' === $case['expected_status'] ) {
				$this->assertStringContainsString( 'is not reaching WordPress', $data['message'] );
				$this->assertStringContainsString( 'AI will fail to connect', $data['message'] );
				$this->assertStringContainsString( '{link}', $data['action'] );
				$this->assertStringContainsString( 'options-permalink.php', $data['link']['url'] );
			}
			$this->assertSame( $last, get_option( $option ), $case['test_condition_name'] . '（前回の結果は変わらない）' );
		}
	}

	/**
	 * 関数 \VektorInc\AiConnectorCore\Diagnostics\DiagnosticsSection::vk_ai_connector_core_should_auto_check_authorization() のテスト.
	 *
	 * @return void
	 */
	public function test_vk_ai_connector_core_should_auto_check_authorization() {
		foreach ( $this->auto_check_cases() as $case ) {
			update_option( 'permalink_structure', $case['permalink'] );
			wp_set_current_user( self::factory()->user->create( array( 'role' => $case['role'] ) ) );
			$this->assertSame( $case['expected'], \VektorInc\AiConnectorCore\Diagnostics\DiagnosticsSection::vk_ai_connector_core_should_auto_check_authorization(), $case['test_condition_name'] );
		}
	}

	/**
	 * 関数 \VektorInc\AiConnectorCore\Diagnostics\DiagnosticsSection::vk_ai_connector_core_render_authorization_warning_slot() のテスト.
	 *
	 * @return void
	 */
	public function test_vk_ai_connector_core_render_authorization_warning_slot() {
		foreach ( $this->auto_check_cases() as $case ) {
			update_option( 'permalink_structure', $case['permalink'] );
			wp_set_current_user( self::factory()->user->create( array( 'role' => $case['role'] ) ) );

			foreach ( array( true, false ) as $with_link ) {
				ob_start();
				\VektorInc\AiConnectorCore\Diagnostics\DiagnosticsSection::vk_ai_connector_core_render_authorization_warning_slot( $with_link );
				$html = ob_get_clean();

				$has_slot      = false !== strpos( $html, 'id="vk-ai-connector-core-authorization-warning" role="alert"' );
				$has_template  = false !== strpos( $html, '<template>' );
				$want_template = $case['expected'] && $with_link;
				$this->assertSame( $case['expected'], $has_slot, $case['test_condition_name'] );
				$this->assertSame( $want_template, $has_template, $case['test_condition_name'] );
				if ( ! $case['expected'] ) {
					$this->assertSame( '', $html, $case['test_condition_name'] );
				}
			}
		}
	}

	/**
	 * 関数 \VektorInc\AiConnectorCore\OAuth\OauthConnectionsPage::vk_ai_connector_core_render_connections_page() のテスト（警告の領域の位置）.
	 *
	 * @return void
	 */
	public function test_vk_ai_connector_core_render_connections_page() {
		foreach ( $this->auto_check_cases() as $case ) {
			// 編集者は画面そのものを開けないため、対象外.
			if ( 'administrator' !== $case['role'] ) {
				continue;
			}
			update_option( 'permalink_structure', $case['permalink'] );
			wp_set_current_user( self::factory()->user->create( array( 'role' => $case['role'] ) ) );

			ob_start();
			\VektorInc\AiConnectorCore\OAuth\OauthConnectionsPage::vk_ai_connector_core_render_connections_page();
			$html = ob_get_clean();

			$slot = strpos( $html, 'id="vk-ai-connector-core-authorization-warning"' );
			$this->assertSame( $case['expected'], false !== $slot, $case['test_condition_name'] );
			if ( $case['expected'] ) {
				$this->assertGreaterThan( strpos( $html, '</h1>' ), $slot, $case['test_condition_name'] );
				$this->assertLessThan( strpos( $html, '<h2' ), $slot, $case['test_condition_name'] );
			}
		}
	}

	/**
	 * 関数 \VektorInc\AiConnectorCore\Diagnostics\DiagnosticsSection::vk_ai_connector_core_enqueue_diagnostics_assets() のテスト（自動の確認の送り先）.
	 *
	 * @return void
	 */
	public function test_vk_ai_connector_core_enqueue_diagnostics_assets() {
		$hook = 'settings_page_' . \VektorInc\AiConnectorCore\OAuth\OauthConnectionsPage::vk_ai_connector_core_get_connections_page_slug();

		foreach ( $this->auto_check_cases() as $case ) {
			update_option( 'permalink_structure', $case['permalink'] );
			wp_set_current_user( self::factory()->user->create( array( 'role' => $case['role'] ) ) );
			wp_dequeue_script( 'vk-ai-connector-core-diagnostics' );
			wp_deregister_script( 'vk-ai-connector-core-diagnostics' );

			\VektorInc\AiConnectorCore\Diagnostics\DiagnosticsSection::vk_ai_connector_core_enqueue_diagnostics_assets( $hook );
			$localized = (string) wp_scripts()->get_data( 'vk-ai-connector-core-diagnostics', 'data' );

			// 権限が無ければ、スクリプトもデータも出ない.
			$this->assertSame( 'administrator' === $case['role'], '' !== $localized, $case['test_condition_name'] );
			$has_url = false !== strpos( str_replace( '\/', '/', $localized ), 'diagnostics/authorization' );
			$this->assertSame( $case['expected'], $has_url, $case['test_condition_name'] );
		}
	}

	/**
	 * 自動の確認をするかどうかの条件と期待値の一覧を返す.
	 *
	 * @return array[] テストの配列.
	 */
	private function auto_check_cases() {
		return array(
			array(
				'test_condition_name' => '管理者・投稿名のパーマリンク => する',
				'role'                => 'administrator',
				'permalink'           => '/%postname%/',
				'expected'            => true,
			),
			array(
				'test_condition_name' => '管理者・日付のパーマリンク => する',
				'role'                => 'administrator',
				'permalink'           => '/%year%/%postname%/',
				'expected'            => true,
			),
			array(
				'test_condition_name' => '管理者・基本のパーマリンク => しない',
				'role'                => 'administrator',
				'permalink'           => '',
				'expected'            => false,
			),
			array(
				'test_condition_name' => '編集者 => しない',
				'role'                => 'editor',
				'permalink'           => '/%postname%/',
				'expected'            => false,
			),
		);
	}
}
