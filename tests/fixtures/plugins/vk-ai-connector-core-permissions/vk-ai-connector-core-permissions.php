<?php
/**
 * Plugin Name: VK AI Connector Permissions Fixture
 * Description: 操作許可 API の確認用。
 *
 * @package vk-ai-connector-core
 */

/**
 * 確認用の操作を登録する。
 *
 * @return void
 */
function vk_ai_connector_core_fixture_register_permissions() {
	foreach ( array(
		'edit'    => false,
		'publish' => true,
	) as $operation => $default_denied ) {
		\VektorInc\AiConnectorCore\Permissions::register_item(
			'permission-fixture/' . $operation,
			array(
				'group'          => 'fixture-menu',
				'group_label'    => '確認用メニュー',
				'label'          => 'publish' === $operation ? 'メニューを公開する' : 'メニューを編集する',
				'note'           => 'publish' === $operation ? 'サイトにメニューを表示します。' : '',
				'ability'        => 'permission-fixture/' . $operation,
				'default_denied' => $default_denied,
			)
		);
	}
}
add_action( 'vk_ai_connector_core_permissions_init', 'vk_ai_connector_core_fixture_register_permissions' );

/**
 * 確認用の道具を登録する。
 *
 * @return void
 */
function vk_ai_connector_core_fixture_register_abilities() {
	foreach ( array( 'edit', 'publish' ) as $operation ) {
		wp_register_ability(
			'permission-fixture/' . $operation,
			array(
				'label'               => '確認用メニュー操作',
				'description'         => '操作許可の判定を確認します。',
				'category'            => 'vk-ai-connector-core',
				'execute_callback'    => '__return_true',
				'permission_callback' => static function () use ( $operation ) {
					if ( ! current_user_can( 'edit_posts' ) ) {
						return false;
					}
					return \VektorInc\AiConnectorCore\Permissions::check( get_current_user_id(), 'permission-fixture/' . $operation );
				},
			)
		);
	}
}
add_action( 'wp_abilities_api_init', 'vk_ai_connector_core_fixture_register_abilities' );
