<?php
/**
 * 道具（Ability）のカテゴリと、道具の登録・エラー生成の共通処理.
 *
 * @package vk-ai-connector-core
 */

namespace VektorInc\AiConnectorCore\Mcp;

/**
 * 内部用の機能クラス。
 *
 * @internal
 */
class AbilityCategory {
	/**
	 * 道具のカテゴリ名.
	 *
	 * @api
	 */
	public const VK_AI_CONNECTOR_CORE_ABILITY_CATEGORY = 'vk-ai-connector-core';

	/**
	 * 道具のカテゴリを登録する.
	 *
	 * @return void
	 * @internal
	 */
	public static function vk_ai_connector_core_register_ability_category() {
		wp_register_ability_category(
			self::VK_AI_CONNECTOR_CORE_ABILITY_CATEGORY,
			array(
				'label'       => __( 'VK AI Connect', 'vk-ai-connector-core' ),
				'description' => __( 'Abilities provided by VK AI Connect.', 'vk-ai-connector-core' ),
			)
		);
	}

	/**
	 * このプラグインの道具を、カテゴリと MCP 公開の設定を付けて登録する.
	 *
	 * @param string               $name 道具の名前.
	 * @param array<string, mixed> $args wp_register_ability() に渡す設定。category と meta.mcp.public・meta.show_in_rest は自動で付く。meta.annotations は呼び出し側で指定する.
	 * @return void
	 * @internal
	 */
	public static function vk_ai_connector_core_register_ability( $name, $args ) {
		$args['category'] = self::VK_AI_CONNECTOR_CORE_ABILITY_CATEGORY;

		// WordPress の権限判定を先に行い、その後でユーザーの AI 許可を確かめる。本体は実行の中でも権限確認を呼ぶため、参照の調査は道具の実行側で行う.
		$permission_callback         = $args['permission_callback'];
		$args['permission_callback'] = static function ( $input = null ) use ( $permission_callback, $name ) {
			$permission = call_user_func( $permission_callback, $input );
			if ( true !== $permission ) {
				return $permission;
			}
			$items = \VektorInc\AiConnectorCore\Permissions\AiPermissions::items_for_ability( $name, is_array( $input ) ? $input : array(), false );
			return \VektorInc\AiConnectorCore\Permissions\AiPermissions::check_items( get_current_user_id(), $items );
		};

		// 呼び出し側の annotations を残しつつ、公開設定を足す.
		$meta                 = isset( $args['meta'] ) ? $args['meta'] : array();
		$meta['show_in_rest'] = true;
		$meta['mcp']          = array( 'public' => true );
		$args['meta']         = $meta;

		wp_register_ability( $name, $args );
	}

	/**
	 * このプラグインのエラー（\WP_Error）を作る.
	 *
	 * エラーコードは vk_ai_connector_core_ で始まる。メッセージは AI にそのまま届くため「何が起きたか＋実際の値＋次にすること」で書く.
	 *
	 * @param string $code    vk_ai_connector_core_ を除いたエラーコード.
	 * @param string $message AI に届くメッセージ.
	 * @param int    $status  REST で使う HTTP ステータス.
	 * @return \WP_Error エラー.
	 * @internal
	 */
	public static function vk_ai_connector_core_error( $code, $message, $status = 400 ) {
		return new \WP_Error( 'vk_ai_connector_core_' . $code, $message, array( 'status' => $status ) );
	}
}
