<?php
/**
 * 同じ対象への変更を、同時に 1 件だけにする排他。
 *
 * @package vk-ai-connector-core
 */

namespace VektorInc\AiConnectorCore\Content;

/** MySQL の名前つきロックを扱う。 */
class NamedLock {
	/**
	 * このリクエストが持っている排他の名前。
	 *
	 * @var array<string, bool>
	 */
	private static $held = array();

	/**
	 * 排他を、待たずに取る.
	 *
	 * 解放されないまま処理が終わっても、DB の接続が閉じると外れる.
	 *
	 * @param string $name 64 文字までの排他の名前.
	 * @return string|false|null 取れたら排他の名前。別の処理が持っていれば false。実行がエラーなら null。DB が名前つきロックを提供しなければ空文字列.
	 */
	public static function acquire( $name ) {
		global $wpdb;
		// 同じ接続は同じ名前を重ねて取れるため、このリクエスト内の分は別に確かめる.
		if ( isset( self::$held[ $name ] ) ) {
			return false;
		}
		$suppress = $wpdb->suppress_errors();
		$result   = $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK( %s, 0 )', $name ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- 排他はキャッシュできない.
		$wpdb->suppress_errors( $suppress );
		if ( '0' === (string) $result ) {
			return false;
		}
		// 排他なしで進めるかは、呼び出し元が決める.
		if ( null === $result ) {
			return null;
		}
		if ( '1' !== (string) $result ) {
			return '';
		}
		self::$held[ $name ] = true;
		return $name;
	}

	/**
	 * 取った排他を解放する.
	 *
	 * @param string|null $name acquire() の戻り値.
	 * @return void
	 */
	public static function release( $name ) {
		global $wpdb;
		if ( ! $name ) {
			return;
		}
		unset( self::$held[ $name ] );
		$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK( %s )', $name ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- 排他はキャッシュできない.
	}
}
