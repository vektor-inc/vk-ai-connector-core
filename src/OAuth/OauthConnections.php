<?php
/**
 * つないである AI（接続）の一覧の取得と、接続を切る処理.
 *
 * 接続は、WordPress 標準のアプリケーションパスワードとして保存されている。
 * 同梱ライブラリ wp-media/mcp-oauth が作ったものは、app_id（AI の発行元を示す URL）が https:// で始まる。
 *
 * @package vk-ai-connector-core
 */

namespace VektorInc\AiConnectorCore\OAuth;

/**
 * 内部用の機能クラス。
 *
 * @internal
 */
class OauthConnections {
	/** メモの保存キーの接頭辞。 */
	const LABEL_META_PREFIX = '_vk_ai_connector_core_connection_label_';

	/**
	 * メモを権限・接続確認後に保存する。
	 *
	 * @param int    $user_id 持ち主.
	 * @param string $uuid 接続 UUID.
	 * @param string $note メモ.
	 * @return string|\WP_Error 保存したメモまたはエラー。
	 */
	public static function save_note( $user_id, $uuid, $note ) {
		if ( ! self::vk_ai_connector_core_can_manage_connections_of( $user_id ) ) {
			return new \WP_Error( 'forbidden', __( 'You are not allowed to edit this note.', 'vk-ai-connector-core' ) );
		}
		$item = \WP_Application_Passwords::get_user_application_password( $user_id, $uuid );
		if ( ! wp_is_uuid( $uuid ) || ! self::vk_ai_connector_core_is_oauth_connection( $item ) ) {
			return new \WP_Error( 'not_found', __( 'This connection was not found. It may have already been disconnected.', 'vk-ai-connector-core' ) );
		}
		$note = sanitize_text_field( $note );
		if ( preg_match_all( '/./us', $note ) > 40 ) {
			return new \WP_Error( 'too_long', __( 'Use no more than 40 characters.', 'vk-ai-connector-core' ) );
		}
		$key = self::LABEL_META_PREFIX . $uuid;
		if ( '' === $note ) {
			delete_user_meta( $user_id, $key );
		} else {
			update_user_meta( $user_id, $key, wp_slash( $note ) );
		}
		return $note;
	}

	/**
	 * 削除された接続のメモだけを消す。
	 *
	 * @param int   $user_id 持ち主.
	 * @param array $item 削除された接続.
	 * @return void
	 */
	public static function delete_note( $user_id, $item ) {
		delete_user_meta( $user_id, self::LABEL_META_PREFIX . $item['uuid'] );
	}

	/**
	 * メモを添えた表示名を返す。
	 *
	 * @param string $name AI の名前.
	 * @param string $note メモ.
	 * @return string 出力前の表示名。
	 */
	public static function display_name( $name, $note ) {
		/* translators: 1: AI name, 2: note. */
		return '' === $note ? $name : sprintf( __( '%1$s (%2$s)', 'vk-ai-connector-core' ), $name, $note );
	}

	/**
	 * アプリケーションパスワードが、OAuth でつないだ AI の接続かを返す.
	 *
	 * @param array $item アプリケーションパスワード 1 件分（WP_Application_Passwords の形式）.
	 * @return bool 接続なら true.
	 * @internal
	 */
	public static function vk_ai_connector_core_is_oauth_connection( $item ) {
		// 配列でなければ接続ではない.
		if ( ! is_array( $item ) ) {
			return false;
		}

		$app_id = isset( $item['app_id'] ) ? (string) $item['app_id'] : '';
		return 0 === strpos( $app_id, 'https://' );
	}

	/**
	 * ログイン中のユーザーが、指定したユーザーの接続を見たり切ったりできるかを返す.
	 *
	 * 自分の接続は誰でも扱える。ほかのユーザーの接続は、そのユーザーを編集する権限（edit_user）が必要.
	 *
	 * @param int $user_id 接続の持ち主のユーザー ID.
	 * @return bool できるなら true.
	 * @internal
	 */
	public static function vk_ai_connector_core_can_manage_connections_of( $user_id ) {
		$user_id = (int) $user_id;
		if ( $user_id <= 0 || ! is_user_logged_in() ) {
			return false;
		}
		if ( get_current_user_id() === $user_id ) {
			return true;
		}
		return current_user_can( 'edit_user', $user_id );
	}

	/**
	 * ログイン中のユーザーが見られる、つないである AI の一覧を返す.
	 *
	 * 管理者などほかのユーザーを編集できる人は、その人たちの分も含む。そうでなければ自分の分だけ.
	 * 許可した日時の新しい順に並べる.
	 *
	 * @return array[] 接続の配列。各要素は user_id・user_name・uuid・name・created・last_used を持つ.
	 * @internal
	 */
	public static function vk_ai_connector_core_get_connections() {
		if ( ! is_user_logged_in() ) {
			return array();
		}

		// 見られるユーザーの ID を集める。ほかのユーザーを編集できる人は、接続を持つユーザーを探す.
		$user_ids = array( get_current_user_id() );
		if ( current_user_can( 'edit_users' ) ) {
			$holders  = get_users(
				array(
					'meta_key' => \WP_Application_Passwords::USERMETA_KEY_APPLICATION_PASSWORDS, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- 接続を持つユーザーだけに絞るため.
				'meta_compare' => 'EXISTS',
				'fields'       => 'ID',
				)
			);
			$user_ids = array_unique( array_merge( $user_ids, array_map( 'intval', $holders ) ) );
		}

		// ユーザーごとに、OAuth の接続だけを取り出す.
		$connections = array();
		foreach ( $user_ids as $user_id ) {
			if ( ! self::vk_ai_connector_core_can_manage_connections_of( $user_id ) ) {
				continue;
			}
			$connections = array_merge( $connections, self::vk_ai_connector_core_get_connections_of( $user_id ) );
		}

		// 許可した日時の新しい順に並べる.
		usort(
			$connections,
			static function ( $a, $b ) {
				return $b['created'] <=> $a['created'];
			}
		);
		return $connections;
	}

	/**
	 * 指定ユーザーの OAuth 接続だけを権限確認後に返す.
	 *
	 * @param int $user_id 接続の持ち主.
	 * @return array[] 許可日時の新しい順の接続一覧.
	 * @internal
	 */
	public static function vk_ai_connector_core_get_connections_of( $user_id ) {
		$user_id = (int) $user_id;
		if ( ! self::vk_ai_connector_core_can_manage_connections_of( $user_id ) ) {
			return array();
		}
		$user = get_userdata( $user_id );
		if ( ! $user ) {
			return array();
		}
		$connections = array();
		foreach ( \WP_Application_Passwords::get_user_application_passwords( $user_id ) as $item ) {
			if ( ! self::vk_ai_connector_core_is_oauth_connection( $item ) ) {
				continue;
			}
			$connections[] = array(
				'user_id'   => $user_id,
				'user_name' => $user->display_name,
				'uuid'      => (string) $item['uuid'],
				'name'      => (string) $item['name'],
				'note'      => (string) get_user_meta( $user_id, self::LABEL_META_PREFIX . $item['uuid'], true ),
				'product'   => OauthBootstrap::connection_product( $item['app_id'], $item['name'] ),
				'created'   => (int) $item['created'],
				'last_used' => empty( $item['last_used'] ) ? 0 : (int) $item['last_used'],
			);
		}
		usort(
			$connections,
			static function ( $a, $b ) {
				return $b['created'] <=> $a['created'];
			}
		);
		return $connections;
	}

	/**
	 * 指定ユーザーに OAuth 接続が 1 件以上あるかを返す.
	 *
	 * @param int $user_id 接続の持ち主.
	 * @return bool 接続があれば true。接続が無いか、扱う権限が無ければ false.
	 * @internal
	 */
	public static function vk_ai_connector_core_has_connections( $user_id ) {
		return array() !== self::vk_ai_connector_core_get_connections_of( $user_id );
	}

	/**
	 * 接続を 1 件切る.
	 *
	 * 持ち主を扱える権限があり、かつ OAuth の接続であるものだけを削除する.
	 * 削除するとライブラリが、その接続のトークンも使えなくする.
	 *
	 * @param int    $user_id 接続の持ち主のユーザー ID.
	 * @param string $uuid    切る接続（アプリケーションパスワード）の UUID.
	 * @return string|\WP_Error 切った接続の名前。切れなかった場合は \WP_Error.
	 * @internal
	 */
	public static function vk_ai_connector_core_revoke_connection( $user_id, $uuid ) {
		// 権限を確かめる.
		if ( ! self::vk_ai_connector_core_can_manage_connections_of( $user_id ) ) {
			return new \WP_Error( 'vk_ai_connector_core_forbidden', __( 'You are not allowed to disconnect this AI.', 'vk-ai-connector-core' ) );
		}

		// 存在して、OAuth の接続であることを確かめる.
		$item = \WP_Application_Passwords::get_user_application_password( (int) $user_id, (string) $uuid );
		if ( ! self::vk_ai_connector_core_is_oauth_connection( $item ) ) {
			return new \WP_Error( 'vk_ai_connector_core_not_found', __( 'This connection was not found. It may have already been disconnected.', 'vk-ai-connector-core' ) );
		}

		$name   = self::display_name( $item['name'], (string) get_user_meta( $user_id, self::LABEL_META_PREFIX . $uuid, true ) );
		$result = \WP_Application_Passwords::delete_application_password( (int) $user_id, (string) $uuid );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		return $name;
	}

	/**
	 * ログイン中のユーザー自身の接続を、すべて切る.
	 *
	 * 1 件ずつ切り、切れた件数と切れなかった件数を数える.
	 *
	 * @return array|\WP_Error revoked（切れた件数）と failed（切れなかった件数）を持つ配列。ログインしていない場合は \WP_Error.
	 * @internal
	 */
	public static function vk_ai_connector_core_revoke_own_connections() {
		if ( ! is_user_logged_in() ) {
			return new \WP_Error( 'vk_ai_connector_core_forbidden', __( 'You are not allowed to disconnect this AI.', 'vk-ai-connector-core' ) );
		}

		// 自分の接続を 1 件ずつ切る.
		$user_id = get_current_user_id();
		$revoked = 0;
		$failed  = 0;
		foreach ( \WP_Application_Passwords::get_user_application_passwords( $user_id ) as $item ) {
			if ( ! self::vk_ai_connector_core_is_oauth_connection( $item ) ) {
				continue;
			}
			if ( is_wp_error( self::vk_ai_connector_core_revoke_connection( $user_id, (string) $item['uuid'] ) ) ) {
				++$failed;
			} else {
				++$revoked;
			}
		}
		return array(
			'revoked' => $revoked,
			'failed'  => $failed,
		);
	}

	/**
	 * 認証つきの窓口へのリクエストが成功したら、使った接続の「最後に使った日時」を記録する.
	 *
	 * ライブラリの Bearer 認証は、アプリケーションパスワードの利用を記録しないため、こちらで記録する。
	 * 記録は WordPress 本体の処理（1 日に 1 回まで）に任せる.
	 *
	 * @param \WP_REST_Response|\WP_HTTP_Response|\WP_Error|mixed $response 処理の結果.
	 * @param array                                               $handler  使われたハンドラー.
	 * @param \WP_REST_Request                                    $request  リクエスト.
	 * @return \WP_REST_Response|\WP_HTTP_Response|\WP_Error|mixed 受け取った結果をそのまま返す.
	 * @internal
	 */
	public static function vk_ai_connector_core_record_connection_usage( $response, $handler, $request ) {
		// 認証つきの窓口以外、認証に失敗したものは対象外.
		if ( ! $request instanceof \WP_REST_Request || '/mcp/mcp-oauth-server' !== $request->get_route() ) {
			return $response;
		}
		if ( is_wp_error( $response ) || ( $response instanceof \WP_HTTP_Response && $response->get_status() >= 400 ) ) {
			return $response;
		}
		if ( ! class_exists( '\WPMedia\MCP\OAuth\Auth\JWT' ) || ! class_exists( '\WPMedia\MCP\OAuth\Auth\SecretManager' ) ) {
			return $response;
		}

		// Bearer トークンから、ユーザーと接続を取り出す（署名と期限はライブラリの検証と同じ方法で確かめる）.
		$authorization = (string) $request->get_header( 'authorization' );
		if ( 0 !== stripos( $authorization, 'Bearer ' ) ) {
			return $response;
		}
		$claims = \WPMedia\MCP\OAuth\Auth\JWT::decode( substr( $authorization, 7 ), \WPMedia\MCP\OAuth\Auth\SecretManager::get_secret() );
		if ( ! is_array( $claims ) ) {
			return $response;
		}

		// 認証で確定したユーザーの接続だけを記録する.
		$user_id = (int) ( $claims['sub'] ?? 0 );
		$uuid    = (string) ( $claims['app_pass_id'] ?? '' );
		if ( $user_id > 0 && '' !== $uuid && get_current_user_id() === $user_id ) {
			\WP_Application_Passwords::record_application_password_usage( $user_id, $uuid );
		}
		return $response;
	}
}
