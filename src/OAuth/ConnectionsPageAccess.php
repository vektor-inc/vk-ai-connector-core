<?php
/**
 * 接続画面専用の権限判定。
 *
 * @package vk-ai-connector-core
 */

namespace VektorInc\AiConnectorCore\OAuth;

/**
 * 接続画面へのアクセスを判定する内部クラス。
 *
 * @internal
 */
class ConnectionsPageAccess {
	/**
	 * 現在の利用者の接続画面を登録する親メニューを返す。
	 *
	 * @return string 親メニューのスラッグ。
	 */
	public static function get_parent_slug(): string {
		return current_user_can( 'manage_options' ) ? 'options-general.php' : 'profile.php';
	}

	/**
	 * 今の利用者が持つ、許可された能力を一つ返す。
	 *
	 * @return string|null 許可する能力名。未ログインまたは能力がなければ null。
	 */
	public static function get_capability(): ?string {
		if ( ! is_user_logged_in() ) {
			return null;
		}

		/**
		 * 接続画面を開ける能力を追加する。管理者の能力は削除できない。
		 *
		 * @param string[] $capabilities いずれかを持つ利用者に許可する能力名。
		 */
		$capabilities = apply_filters( 'vk_ai_connector_core_connections_page_capabilities', array( 'manage_options' ) );
		$capabilities = is_array( $capabilities ) ? $capabilities : array();
		array_unshift( $capabilities, 'manage_options' );

		// 不正な要素は能力判定に渡さない.
		foreach ( $capabilities as $capability ) {
			if ( is_string( $capability ) && '' !== trim( $capability ) && current_user_can( $capability ) ) {
				return $capability;
			}
		}
		return null;
	}
}
