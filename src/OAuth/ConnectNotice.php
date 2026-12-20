<?php
/**
 * まだ AI につながっていない人への、接続を促すお知らせ.
 *
 * @package vk-ai-connector-core
 */

namespace VektorInc\AiConnectorCore\OAuth;

use VektorInc\AiConnectorCore\Core;

/**
 * ダッシュボードとプラグイン一覧に、接続画面へ案内するお知らせを出す内部クラス.
 *
 * @internal
 */
class ConnectNotice {
	/**
	 * 「今は接続しない」を保存する admin-post のアクション名と nonce 名.
	 *
	 * @var string
	 */
	const DISMISS_ACTION = 'vk_ai_connector_core_dismiss_connect_notice';

	/**
	 * お知らせを出す画面の ID と、「今は接続しない」のあとに戻す画面の対応.
	 *
	 * @var array<string,string>
	 */
	const SCREENS = array(
		'dashboard' => 'index.php',
		'plugins'   => 'plugins.php',
	);

	/**
	 * 「出さない」印を保存するユーザーメタのキーを返す。マルチサイトではサイトごとに分ける.
	 *
	 * @return string ユーザーメタのキー.
	 */
	public static function get_meta_key(): string {
		return 'vk_ai_connector_core_connect_notice_dismissed_' . get_current_blog_id();
	}

	/**
	 * ユーザーに「出さない」印が付いているかを返す.
	 *
	 * @param int $user_id ユーザー ID.
	 * @return bool 印があれば true.
	 */
	public static function is_dismissed( $user_id ): bool {
		return '' !== (string) get_user_meta( (int) $user_id, self::get_meta_key(), true );
	}

	/**
	 * ユーザーに「出さない」印を付ける。期限は無い.
	 *
	 * @param int $user_id ユーザー ID.
	 * @return void
	 */
	public static function mark_dismissed( $user_id ): void {
		$user_id = (int) $user_id;
		if ( $user_id <= 0 ) {
			return;
		}
		update_user_meta( $user_id, self::get_meta_key(), '1' );
	}

	/**
	 * 今の画面で、見ている本人にお知らせを出すかを返す.
	 *
	 * @return bool すべての条件を満たせば true.
	 */
	public static function should_show(): bool {
		$user_id = get_current_user_id();
		if ( $user_id <= 0 ) {
			return false;
		}

		// 出す画面か（接続画面・プロフィール・エディター・ネットワーク管理画面には出さない）.
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || ! isset( self::SCREENS[ $screen->id ] ) ) {
			return false;
		}

		// 接続画面を開ける人か.
		if ( ! Core::can_access_connections_page() ) {
			return false;
		}

		// 本人が「今は接続しない」を押していないか.
		if ( self::is_dismissed( $user_id ) ) {
			return false;
		}

		// アプリケーションパスワードが使えるか（使えないと接続できない）.
		if ( '' !== OauthBootstrap::vk_ai_connector_core_get_application_passwords_blocked_scope( $user_id ) ) {
			return false;
		}

		// 本人の接続が 0 件か（手で作ったアプリケーションパスワードは数えない）.
		return array() === OauthConnections::vk_ai_connector_core_get_connections_of( $user_id );
	}

	/**
	 * お知らせを出す画面でだけ、お知らせ用の CSS を読み込む.
	 *
	 * @return void
	 */
	public static function enqueue_assets(): void {
		if ( ! self::should_show() ) {
			return;
		}
		wp_enqueue_style( 'vk-ai-connector-core-connect-notice', Core::asset_url( 'assets/css/connect-notice.css' ), array(), Core::VERSION );
	}

	/**
	 * 接続を促すお知らせを出力する.
	 *
	 * @return void
	 */
	public static function render(): void {
		if ( ! self::should_show() ) {
			return;
		}

		$screen = get_current_screen();
		?>
		<div class="notice notice-info vk-ai-connector-core-connect-notice">
			<p class="vk-ai-connector-core-connect-notice-name"><strong><?php echo esc_html__( 'VK AI Connector', 'vk-ai-connector-core' ); ?></strong></p>
			<p class="vk-ai-connector-core-connect-notice-text"><?php echo esc_html( OauthConsentText::vk_ai_connector_core_join_sentences( array( __( 'You are not connected to AI yet.', 'vk-ai-connector-core' ), __( 'Connect to AI from the settings screen.', 'vk-ai-connector-core' ) ) ) ); ?></p>
			<div class="vk-ai-connector-core-connect-notice-actions">
				<a class="button button-primary" href="<?php echo esc_url( Core::get_connections_url() ); ?>"><?php echo esc_html__( 'Connect to AI', 'vk-ai-connector-core' ); ?></a>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="<?php echo esc_attr( self::DISMISS_ACTION ); ?>" />
					<input type="hidden" name="return_screen" value="<?php echo esc_attr( $screen->id ); ?>" />
					<?php wp_nonce_field( self::DISMISS_ACTION ); ?>
					<button type="submit" class="button"><?php echo esc_html__( 'Do not connect for now', 'vk-ai-connector-core' ); ?></button>
				</form>
			</div>
		</div>
		<?php
	}

	/**
	 * 「今は接続しない」の送信を受け取り、押した本人にだけ印を付けて元の画面へ戻す.
	 *
	 * 送信されたユーザー ID は受け取らず、ログイン中の本人に付ける.
	 *
	 * @return void
	 */
	public static function handle_dismiss(): void {
		// nonce を確かめる.
		check_admin_referer( self::DISMISS_ACTION );

		// ログイン中の本人に印を付ける.
		self::mark_dismissed( get_current_user_id() );

		// 押した画面へ戻す（決まった画面以外は、ダッシュボードへ）.
		$screen = isset( $_POST['return_screen'] ) ? sanitize_key( wp_unslash( $_POST['return_screen'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- 上の check_admin_referer で確認済み。
		$page   = isset( self::SCREENS[ $screen ] ) ? self::SCREENS[ $screen ] : self::SCREENS['dashboard'];
		wp_safe_redirect( admin_url( $page ) );
		exit;
	}

	/**
	 * 接続が切れたとき、持ち主に「出さない」印を付ける.
	 *
	 * 手で作ったアプリケーションパスワードの削除では付けない.
	 *
	 * @param int   $user_id 削除するアプリケーションパスワードの持ち主.
	 * @param array $item    削除するアプリケーションパスワード 1 件分.
	 * @return void
	 */
	public static function mark_dismissed_on_disconnect( $user_id, $item ): void {
		if ( ! OauthConnections::vk_ai_connector_core_is_oauth_connection( $item ) ) {
			return;
		}
		self::mark_dismissed( $user_id );
	}
}
