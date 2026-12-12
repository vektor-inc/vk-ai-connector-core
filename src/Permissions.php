<?php
/**
 * 他プラグイン向けの AI 操作許可 API。
 *
 * @package vk-ai-connector-core
 */

namespace VektorInc\AiConnectorCore;

use VektorInc\AiConnectorCore\Permissions\AiPermissions;

/**
 * 操作の登録と、ユーザーが任せた操作の判定。
 *
 * @api
 */
class Permissions {
	/**
	 * 専用アクション内で操作を登録する。
	 *
	 * @param string $key  plugin/operation 形式のキー.
	 * @param array  $args group、group_label、label、note と任意の ability、default_denied.
	 * @return true|\WP_Error 登録結果。
	 */
	public static function register_item( $key, $args ) {
		return AiPermissions::register_item( $key, $args );
	}

	/**
	 * ユーザーが操作を任せているか調べる。
	 *
	 * @param int    $user_id ユーザー ID.
	 * @param string $key 操作キー.
	 * @return bool 許可されているか。
	 */
	public static function allows( $user_id, $key ) {
		return $user_id > 0 && false !== get_userdata( (int) $user_id ) && AiPermissions::allows( $user_id, $key );
	}

	/**
	 * アビリティの権限コールバック用の判定を返す。
	 *
	 * WordPress の権限判定を通過した後で呼び出す。
	 *
	 * @param int    $user_id ユーザー ID.
	 * @param string $key 操作キー.
	 * @return true|\WP_Error 許可または拒否の説明。
	 */
	public static function check( $user_id, $key ) {
		return self::allows( $user_id, $key ) ? true : AiPermissions::denied( $user_id, $key );
	}
}
