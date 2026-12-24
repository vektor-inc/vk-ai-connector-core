<?php
/**
 * ファイル inc/core/plugin-info.php のテスト.
 *
 * @package vk-ai-connector-core
 */

/**
 * プラグイン情報のテスト.
 */
class PluginInfoTest extends WP_UnitTestCase {

	/**
	 * 関数 \VektorInc\AiConnectorCore\Core\PluginInfo::vk_ai_connector_core_get_version() のテスト.
	 *
	 * @return void
	 */
	public function test_vk_ai_connector_core_get_version() {
		// プラグインヘッダーのバージョンを取得.
		$header = get_file_data( \VektorInc\AiConnectorCore\Core::root_path() . 'vk-ai-connect.php', array( 'Version' => 'Version' ) );

		// テストの配列.
		$test_cases = array(
			array(
				'test_condition_name' => '現在のバージョンの場合 => 0.10.0',
				'expected'            => '0.10.0',
			),
			array(
				'test_condition_name' => 'プラグインヘッダーのバージョンと比べる場合 => ヘッダーと同じ値',
				'expected'            => $header['Version'],
			),
		);

		foreach ( $test_cases as $case ) {
			$this->assertSame( $case['expected'], \VektorInc\AiConnectorCore\Core\PluginInfo::vk_ai_connector_core_get_version(), $case['test_condition_name'] );
		}
	}

	/**
	 * 関数 \VektorInc\AiConnectorCore\Core\PluginInfo::vk_ai_connector_core_is_loaded() のテスト.
	 *
	 * @return void
	 */
	public function test_vk_ai_connector_core_is_loaded() {
		// テストの配列.
		$test_cases = array(
			array(
				'test_condition_name' => 'プラグインが読み込まれている場合 => true',
				'expected'            => true,
			),
		);

		foreach ( $test_cases as $case ) {
			$actual = \VektorInc\AiConnectorCore\Core\PluginInfo::vk_ai_connector_core_is_loaded();
			$this->assertSame( $case['expected'], $actual, $case['test_condition_name'] );
		}
	}
}
