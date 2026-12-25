<?php
/**
 * 接続メモの AJAX の検証。
 *
 * @package vk-ai-connector-core
 */

// phpcs:disable WordPress.Security.NonceVerification.Missing -- nonce 不正を再現するテスト。

/** メモ保存の Nonce と応答のテスト。 */
class OauthNoteAjaxTest extends WP_Ajax_UnitTestCase {
	/**
	 * Nonce の不正・正常を保存結果と照合する。
	 *
	 * @return void
	 */
	public function test_save_note() {
		$user = self::factory()->user->create();
		wp_set_current_user( $user );
		$password = WP_Application_Passwords::create_new_application_password(
			$user,
			array(
				'name'   => 'Claude',
				'app_id' => 'https://claude.ai/oauth/claude-code-client-metadata',
			)
		);
		$uuid     = $password[1]['uuid'];
		foreach ( array( false, true ) as $valid ) {
			$this->_last_response = '';
			$_POST                = array(
				'nonce'   => $valid ? wp_create_nonce( 'vk_ai_connector_core_note' ) : 'invalid',
				'user_id' => $user,
				'uuid'    => $uuid,
				'note'    => '仕事',
			);
			$_REQUEST             = $_POST;
			try {
				$this->_handleAjax( 'vk_ai_connector_core_save_note' );
			} catch ( WPAjaxDieStopException $exception ) {
				$this->assertFalse( $valid );
			} catch ( WPAjaxDieContinueException $exception ) {
				$this->assertTrue( $valid );
			}
			$this->assertSame( $valid ? '仕事' : '', (string) get_user_meta( $user, \VektorInc\AiConnectorCore\OAuth\OauthConnections::LABEL_META_PREFIX . $uuid, true ) );
			if ( $valid ) {
				$response = json_decode( $this->_last_response, true );
				$this->assertTrue( $response['success'] );
				$this->assertStringContainsString( '仕事', $response['data']['confirm'] );
				$this->assertStringContainsString( '仕事', $response['data']['label'] );
			}
		}
	}
}
