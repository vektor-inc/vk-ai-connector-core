<?php
/**
 * 管理画面「設定 > VK AI Connector」: AI に伝えるアドレスと、つないである AI の一覧・切断.
 *
 * @package vk-ai-connector-core
 */

namespace VektorInc\AiConnectorCore\OAuth;

/**
 * 内部用の機能クラス。
 *
 * @internal
 */
class OauthConnectionsPage {
	/**
	 * 管理画面のメモ保存を受け付ける。
	 *
	 * @return void
	 */
	public static function save_note() {
		check_ajax_referer( 'vk_ai_connector_core_note', 'nonce' );
		$user_id = isset( $_POST['user_id'] ) ? absint( $_POST['user_id'] ) : 0;
		$uuid    = isset( $_POST['uuid'] ) && is_string( $_POST['uuid'] ) ? sanitize_text_field( wp_unslash( $_POST['uuid'] ) ) : '';
		$note    = isset( $_POST['note'] ) && is_string( $_POST['note'] ) ? sanitize_text_field( wp_unslash( $_POST['note'] ) ) : '';
		$result  = OauthConnections::save_note( $user_id, $uuid, $note );
		if ( is_wp_error( $result ) ) {
			wp_send_json_error( $result->get_error_message(), 400 );
		}
		$item = \WP_Application_Passwords::get_user_application_password( $user_id, $uuid );
		$name = OauthConnections::display_name( $item['name'], $result );
		/* translators: %s: AI name. */
		$label = sprintf( __( 'Disconnect %s', 'vk-ai-connector-core' ), $name );
		if ( get_current_user_id() !== $user_id ) {
			/* translators: 1: AI name, 2: user name. */
			$label = sprintf( __( 'Disconnect %1$s (%2$s)', 'vk-ai-connector-core' ), $name, get_userdata( $user_id )->display_name );
		}
		wp_send_json_success(
			array(
				'note'    => $result,
				'label'   => $label,
				/* translators: %s: AI name. */
				'confirm' => sprintf( __( 'Disconnect "%s"? This AI will no longer be able to use your site.', 'vk-ai-connector-core' ), $name ),
			)
		);
	}

	/**
	 * 「設定 > VK AI Connector」のページのスラッグ.
	 *
	 * @return string ページのスラッグ.
	 * @internal
	 */
	public static function vk_ai_connector_core_get_connections_page_slug() {
		return 'vk-ai-connector-core-connections';
	}

	/**
	 * 接続管理の入口の URL を返す.
	 *
	 * 許可された利用者には接続画面、それ以外にはプロフィール欄の URL を返す.
	 *
	 * @return string 管理画面の URL.
	 * @internal
	 */
	public static function vk_ai_connector_core_get_connections_page_url() {
		return \VektorInc\AiConnectorCore\Core::get_connections_url();
	}

	/**
	 * AI に伝えるアドレス（OAuth でつなぐ窓口の URL）を返す.
	 *
	 * @return string 窓口の URL.
	 * @internal
	 */
	public static function vk_ai_connector_core_get_connect_address() {
		return rest_url( 'mcp/mcp-oauth-server' );
	}

	/**
	 * このサイトのホスト名（home_url() のホスト部分）を返す.
	 *
	 * @return string ホスト名。取れないときは空文字.
	 * @internal
	 */
	public static function vk_ai_connector_core_get_site_host() {
		$host = wp_parse_url( home_url(), PHP_URL_HOST );
		return is_string( $host ) ? $host : '';
	}

	/**
	 * アドレスが、暗号化されていない（http で、かつ自分のパソコンの中ではない）かを返す.
	 *
	 * @param string $url 確かめるアドレス.
	 * @return bool http かつ localhost 系でなければ true.
	 * @internal
	 */
	public static function vk_ai_connector_core_is_insecure_address( $url ) {
		$parts  = wp_parse_url( (string) $url );
		$scheme = isset( $parts['scheme'] ) ? strtolower( $parts['scheme'] ) : '';
		$host   = isset( $parts['host'] ) ? strtolower( trim( $parts['host'], '[]' ) ) : '';

		// https なら問題なし.
		if ( 'http' !== $scheme ) {
			return false;
		}

		// 自分のパソコンの中のアドレスは許す.
		if ( in_array( $host, array( 'localhost', '127.0.0.1', '::1' ), true ) || '.localhost' === substr( $host, -10 ) ) {
			return false;
		}
		return true;
	}

	/**
	 * OAuth の issuer（認証サーバーの名前になる URL）を返す.
	 *
	 * ライブラリ wp-media/mcp-oauth が、認証情報（AS Metadata）の issuer に出す値（home_url()）の、末尾のスラッシュを外したもの.
	 * ライブラリの値は home_url() そのままなので、末尾のスラッシュだけが違うことがある.
	 *
	 * @return string issuer の URL（末尾のスラッシュなし）.
	 * @internal
	 */
	public static function vk_ai_connector_core_get_oauth_issuer() {
		return untrailingslashit( home_url() );
	}

	/**
	 * OAuth の issuer にパスがあるか（サブディレクトリに設置されているか）を返す.
	 *
	 * @param string $issuer issuer の URL.
	 * @return bool パスがあれば true.
	 * @internal
	 */
	public static function vk_ai_connector_core_issuer_has_path( $issuer ) {
		$path = wp_parse_url( (string) $issuer, PHP_URL_PATH );
		return is_string( $path ) && '' !== trim( $path, '/' );
	}

	/**
	 * Claude Code・Codex など、自分でつなげる AI に貼るメッセージを組み立てる.
	 *
	 * サブディレクトリのサイトでは、認証情報の場所を指定する行を足す.
	 *
	 * @param string $site_name サイト名.
	 * @param string $address   窓口のアドレス.
	 * @param string $issuer    OAuth の issuer.
	 * @return string メッセージ（行ごとに改行で区切る）.
	 * @internal
	 */
	public static function vk_ai_connector_core_build_connect_message( $site_name, $address, $issuer ) {
		$lines = array(
			/* translators: %s: site name. */
			sprintf( __( 'I want to connect my WordPress site "%s" as an MCP server so that I can use it.', 'vk-ai-connector-core' ), $site_name ),
			/* translators: %s: MCP server address. */
			sprintf( __( 'Server address: %s', 'vk-ai-connector-core' ), $address ),
			__( 'Authentication is OAuth (log in to WordPress in the browser and press "Allow").', 'vk-ai-connector-core' ),
			__( 'After connecting, use the tools of this MCP server, not browser operation, to read and write posts on this site.', 'vk-ai-connector-core' ),
		);

		if ( self::vk_ai_connector_core_issuer_has_path( $issuer ) ) {
			$lines[] = sprintf(
			/* translators: %s: URL of the OAuth authorization server metadata. */
				__( 'This site is in a subdirectory, so the authentication information may not be found automatically. In that case, specify %s as the location of the authentication information (oauth.authServerMetadataUrl in Claude Code).', 'vk-ai-connector-core' ),
				untrailingslashit( $issuer ) . '/.well-known/oauth-authorization-server'
			);
		}

		return implode( "\n", $lines );
	}

	/**
	 * メニュー「設定 > VK AI Connector」を登録する.
	 *
	 * @return void
	 * @internal
	 */
	public static function vk_ai_connector_core_register_connections_page() {
		add_submenu_page(
			ConnectionsPageAccess::get_parent_slug(),
			__( 'VK AI Connector', 'vk-ai-connector-core' ),
			__( 'VK AI Connector', 'vk-ai-connector-core' ),
			ConnectionsPageAccess::get_capability() ?? 'do_not_allow',
			self::vk_ai_connector_core_get_connections_page_slug(),
			array( self::class, 'vk_ai_connector_core_render_connections_page' )
		);
	}

	/**
	 * 設定画面とプロフィール・ユーザー編集画面で、接続欄用の CSS と JavaScript を読み込む.
	 *
	 * @param string $hook_suffix 表示中の管理画面のフック名.
	 * @return void
	 * @internal
	 */
	public static function vk_ai_connector_core_enqueue_connections_assets( $hook_suffix ) {
		$slug = self::vk_ai_connector_core_get_connections_page_slug();
		if ( ! in_array( $hook_suffix, array( 'settings_page_' . $slug, 'profile_page_' . $slug, 'users_page_' . $slug, 'profile.php', 'user-edit.php' ), true ) ) {
			return;
		}
		if ( ! in_array( $hook_suffix, array( 'profile.php', 'user-edit.php' ), true ) && ! \VektorInc\AiConnectorCore\Core::can_access_connections_page() ) {
			return;
		}
		wp_enqueue_style( 'vk-ai-connector-core-connections', \VektorInc\AiConnectorCore\Core::asset_url( 'assets/css/connections.css' ), array(), \VektorInc\AiConnectorCore\Core::VERSION );
		wp_enqueue_script( 'vk-ai-connector-core-connections', \VektorInc\AiConnectorCore\Core::asset_url( 'assets/js/connections.js' ), array(), \VektorInc\AiConnectorCore\Core::VERSION, true );
	}

	/**
	 * プラグイン一覧の行に「VK AI Connector」へのリンクを足す.
	 *
	 * @param string[] $links 既存のリンクの HTML の配列.
	 * @return string[] リンクを足した配列.
	 * @internal
	 */
	public static function vk_ai_connector_core_add_plugin_action_link( $links ) {
		$link = sprintf(
			'<a href="%1$s">%2$s</a>',
			esc_url( self::vk_ai_connector_core_get_connections_page_url() ),
			esc_html__( 'VK AI Connector', 'vk-ai-connector-core' )
		);
		array_unshift( $links, $link );
		return $links;
	}

	/**
	 * 切断のあとに出すお知らせを、次の画面表示のために保存する.
	 *
	 * @param array  $destination 戻り先（vk_ai_connector_core_get_return_destination() の戻り値）.
	 * @param string $message     お知らせの文.
	 * @param string $type        お知らせの種類（success・error・info）.
	 * @return void
	 * @internal
	 */
	public static function vk_ai_connector_core_set_connections_notice( $destination, $message, $type = 'success' ) {
		set_transient(
			'vk_ai_connector_core_notice_' . get_current_user_id(),
			array(
				'message' => $message,
				'type'    => $type,
				'screen'  => $destination['screen'],
				'user_id' => $destination['user_id'],
			),
			MINUTE_IN_SECONDS
		);
	}

	/**
	 * 表示中の画面に向けて保存してあるお知らせを取り出して消す.
	 *
	 * 画面の種類か対象ユーザーが違うお知らせは、戻り先の画面で出せるように残す.
	 *
	 * @param string $screen  表示中の画面の種類（settings・profile・user-edit）.
	 * @param int    $user_id 表示中の対象ユーザー ID。設定画面は 0.
	 * @return array|null message・type・screen・user_id を持つ配列。無ければ null.
	 * @internal
	 */
	public static function vk_ai_connector_core_pop_connections_notice( $screen, $user_id = 0 ) {
		$key    = 'vk_ai_connector_core_notice_' . get_current_user_id();
		$notice = get_transient( $key );
		if ( ! is_array( $notice ) || ! isset( $notice['screen'], $notice['user_id'] ) || $screen !== $notice['screen'] || (int) $user_id !== (int) $notice['user_id'] ) {
			return null;
		}
		delete_transient( $key );
		return $notice;
	}

	/**
	 * 接続を 1 件切る送信（POST）を受け取る.
	 *
	 * 不正な送信（nonce の不一致）と権限の無い送信は、切らずに断る。切ったあとは画面へ戻してお知らせを出す.
	 *
	 * @return void
	 * @internal
	 */
	public static function vk_ai_connector_core_handle_revoke_connection() {
		// 送信された値を取り出す.
		$user_id = isset( $_REQUEST['user_id'] ) ? absint( wp_unslash( $_REQUEST['user_id'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- 次の行で nonce を確かめる（nonce には UUID を含めるため先に取り出す）.
		$uuid    = isset( $_REQUEST['uuid'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['uuid'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- 次の行で nonce を確かめる.

		// nonce を確かめる.
		check_admin_referer( 'vk_ai_connector_core_revoke_' . $uuid );

		// 切って、結果を戻り先の画面向けのお知らせにする.
		$result      = \VektorInc\AiConnectorCore\OAuth\OauthConnections::vk_ai_connector_core_revoke_connection( $user_id, $uuid );
		$destination = self::vk_ai_connector_core_get_return_destination( $user_id );
		if ( is_wp_error( $result ) ) {
			self::vk_ai_connector_core_set_connections_notice( $destination, $result->get_error_message(), 'error' );
		} else {
			/* translators: %s: AI name. */
			self::vk_ai_connector_core_set_connections_notice( $destination, sprintf( __( 'Disconnected %s. To use it again, connect it again from the AI.', 'vk-ai-connector-core' ), $result ) );
		}

		wp_safe_redirect( $destination['url'] );
		exit;
	}

	/**
	 * 自分の接続をすべて切る送信（POST）を受け取る.
	 *
	 * @return void
	 * @internal
	 */
	public static function vk_ai_connector_core_handle_revoke_own_connections() {
		// nonce を確かめる.
		check_admin_referer( 'vk_ai_connector_core_revoke_own_connections' );

		// 切って、結果を戻り先の画面向けのお知らせにする.
		$result      = \VektorInc\AiConnectorCore\OAuth\OauthConnections::vk_ai_connector_core_revoke_own_connections();
		$destination = self::vk_ai_connector_core_get_return_destination( get_current_user_id() );
		if ( is_wp_error( $result ) ) {
			self::vk_ai_connector_core_set_connections_notice( $destination, $result->get_error_message(), 'error' );
		} elseif ( $result['failed'] > 0 && 0 === $result['revoked'] ) {
			self::vk_ai_connector_core_set_connections_notice( $destination, __( 'Could not disconnect the connections. Please try again.', 'vk-ai-connector-core' ), 'error' );
		} elseif ( $result['failed'] > 0 ) {
			/* translators: 1: number of connections disconnected, 2: number of connections that could not be disconnected. */
			self::vk_ai_connector_core_set_connections_notice( $destination, sprintf( __( 'Disconnected %1$d, but %2$d could not be disconnected. Please try again.', 'vk-ai-connector-core' ), $result['revoked'], $result['failed'] ), 'error' );
		} elseif ( 0 === $result['revoked'] ) {
			self::vk_ai_connector_core_set_connections_notice( $destination, __( 'There was no connection to disconnect.', 'vk-ai-connector-core' ), 'info' );
		} else {
			/* translators: %d: number of connections. */
			self::vk_ai_connector_core_set_connections_notice( $destination, sprintf( _n( 'Disconnected %d AI. To use it again, connect it again from the AI.', 'Disconnected %d AIs. To use them again, connect them again from the AI.', $result['revoked'], 'vk-ai-connector-core' ), $result['revoked'] ) );
		}

		wp_safe_redirect( $destination['url'] );
		exit;
	}

	/**
	 * パーマリンクの設定が「基本」か（AI をつなげない設定か）を返す.
	 *
	 * 設定画面の警告と接続の診断が、同じ判定を使うための関数.
	 *
	 * @param string $permalink_structure パーマリンク構造（オプション permalink_structure の値）.
	 * @return bool 「基本」（空文字）なら true.
	 * @internal
	 */
	public static function vk_ai_connector_core_is_plain_permalink( $permalink_structure ) {
		return '' === (string) $permalink_structure;
	}

	/**
	 * 日時（UNIX 時間）を、サイトの設定の書式にした文字列を返す.
	 *
	 * @param int $timestamp UNIX 時間.
	 * @return string 書式にした日時.
	 * @internal
	 */
	public static function vk_ai_connector_core_format_datetime( $timestamp ) {
		return wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $timestamp );
	}

	/**
	 * 設定画面の上に出す、つなげない理由・設定の注意を返す.
	 *
	 * @return array[] 注意の配列。各要素は type（error か warning）と message を持つ.
	 * @internal
	 */
	public static function vk_ai_connector_core_get_connections_page_warnings() {
		$warnings = array();

		// アプリケーションパスワードが使えないと、AI はつなげない.
		$reason = \VektorInc\AiConnectorCore\OAuth\OauthBootstrap::vk_ai_connector_core_get_oauth_blocked_reason( get_current_user_id() );
		if ( '' !== $reason ) {
			$warnings[] = array(
				'type'    => 'error',
				'message' => $reason,
			);
		}

		// パーマリンクが「基本」なら、設定画面への案内を出す.
		if ( self::vk_ai_connector_core_is_plain_permalink( get_option( 'permalink_structure' ) ) ) {
			if ( current_user_can( 'manage_options' ) ) {
				$message = sprintf(
					/* translators: %s: link to the permalink settings screen. */
					__( 'AI cannot connect while the permalink setting is "Plain". Please choose another setting on the %s screen.', 'vk-ai-connector-core' ),
					'<a href="' . esc_url( admin_url( 'options-permalink.php' ) ) . '">' . esc_html__( 'Permalink Settings', 'vk-ai-connector-core' ) . '</a>'
				);
			} else {
				$message = OauthConsentText::vk_ai_connector_core_join_sentences(
					array(
						__( 'AI cannot connect while the permalink setting is "Plain".', 'vk-ai-connector-core' ),
						__( 'Please ask the site administrator to check.', 'vk-ai-connector-core' ),
					)
				);
			}
			$warnings[] = array(
				'type'    => 'error',
				'message' => $message,
			);
		}

		return $warnings;
	}

	/**
	 * 窓口のアドレスの読み取り専用の欄と、コピーボタン・読み上げ領域を表示する.
	 *
	 * 同じ画面に複数置くため、欄の id は呼び出し側が重ならないように渡す.
	 *
	 * @param string $field_id 欄の id（コピーボタンの data-target と aria-describedby にも使う）.
	 * @param string $address  窓口のアドレス.
	 * @return void
	 */
	private static function vk_ai_connector_core_render_address_field( $field_id, $address ) {
		?>
		<div class="vk-ai-connector-core-copy-row">
			<label for="<?php echo esc_attr( $field_id ); ?>" class="screen-reader-text"><?php esc_html_e( 'Address to give to the AI', 'vk-ai-connector-core' ); ?></label>
			<input type="text" id="<?php echo esc_attr( $field_id ); ?>" class="regular-text code" readonly value="<?php echo esc_url( $address ); ?>">
			<button type="button" class="button vk-ai-connector-core-copy" data-target="<?php echo esc_attr( $field_id ); ?>" aria-describedby="<?php echo esc_attr( $field_id ); ?>" data-copied="<?php esc_attr_e( 'Copied.', 'vk-ai-connector-core' ); ?>" data-failed="<?php esc_attr_e( 'Could not copy. Please select the address and copy it.', 'vk-ai-connector-core' ); ?>"><?php esc_html_e( 'Copy', 'vk-ai-connector-core' ); ?></button>
			<span class="vk-ai-connector-core-copy-status" role="status" aria-live="polite"></span>
		</div>
		<?php
	}

	/**
	 * 画面「設定 > VK AI Connector」を表示する.
	 *
	 * @return void
	 * @internal
	 */
	public static function vk_ai_connector_core_render_connections_page() {
		if ( ! \VektorInc\AiConnectorCore\Core::can_access_connections_page() ) {
			wp_die( esc_html__( 'You are not allowed to access this page.', 'vk-ai-connector-core' ) );
		}
		$address     = self::vk_ai_connector_core_get_connect_address();
		$message     = self::vk_ai_connector_core_build_connect_message( wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ), $address, self::vk_ai_connector_core_get_oauth_issuer() );
		$connections = \VektorInc\AiConnectorCore\OAuth\OauthConnections::vk_ai_connector_core_get_connections();
		$notice      = self::vk_ai_connector_core_pop_connections_notice( 'settings' );

		$is_admin  = current_user_can( 'manage_options' );
		$show_user = $is_admin || current_user_can( 'edit_users' );
		?>
	<div class="wrap vk-ai-connector-core-connections">
		<h1><?php esc_html_e( 'VK AI Connector', 'vk-ai-connector-core' ); ?></h1>

		<?php if ( $notice ) : ?>
			<div class="notice notice-<?php echo esc_attr( $notice['type'] ); ?> is-dismissible" role="status"><p><?php echo esc_html( $notice['message'] ); ?></p></div>
		<?php endif; ?>

		<?php $warnings = self::vk_ai_connector_core_get_connections_page_warnings(); ?>
		<?php if ( ! empty( $warnings ) ) : ?>
			<div class="vk-ai-connector-core-warnings">
				<?php foreach ( $warnings as $warning ) : ?>
					<div class="notice inline notice-<?php echo esc_attr( $warning['type'] ); ?>"><p><?php echo wp_kses( $warning['message'], array( 'a' => array( 'href' => array() ) ) ); ?></p></div>
				<?php endforeach; ?>
				<?php \VektorInc\AiConnectorCore\Diagnostics\DiagnosticsSection::vk_ai_connector_core_render_authorization_warning_slot( false ); ?>
				<?php if ( $is_admin ) : ?>
				<p class="vk-ai-connector-core-warnings-link"><?php echo wp_kses( \VektorInc\AiConnectorCore\Diagnostics\DiagnosticsSection::vk_ai_connector_core_get_diagnose_link_sentence(), array( 'a' => array( 'href' => array() ) ) ); ?></p>
				<?php endif; ?>
			</div>
		<?php else : ?>
			<?php \VektorInc\AiConnectorCore\Diagnostics\DiagnosticsSection::vk_ai_connector_core_render_authorization_warning_slot( true ); ?>
		<?php endif; ?>

		<h2><?php esc_html_e( 'Connect an AI', 'vk-ai-connector-core' ); ?></h2>
		<?php if ( self::vk_ai_connector_core_is_insecure_address( $address ) ) : ?>
			<div class="notice notice-warning inline"><p>
			<?php
					echo esc_html(
						\VektorInc\AiConnectorCore\OAuth\OauthConsentText::vk_ai_connector_core_join_sentences(
							array(
								__( 'This site is not served over HTTPS, so the connection is not encrypted.', 'vk-ai-connector-core' ),
								$is_admin ? __( 'Unless you are only trying it on your own computer, please use a site served over HTTPS.', 'vk-ai-connector-core' ) : __( 'Please ask the site administrator to check.', 'vk-ai-connector-core' ),
							)
						)
					);
			?>
					</p></div>
		<?php endif; ?>

		<section class="vk-ai-connector-core-section">
			<h3><?php esc_html_e( 'ChatGPT (web and app)', 'vk-ai-connector-core' ); ?></h3>
			<p class="vk-ai-connector-core-description"><?php esc_html_e( 'In ChatGPT, add this address as a custom MCP server yourself.', 'vk-ai-connector-core' ); ?></p>
			<?php self::vk_ai_connector_core_render_address_field( 'vk-ai-connector-core-address-chatgpt', $address ); ?>
			<h4 class="vk-ai-connector-core-steps-heading"><?php esc_html_e( 'How to connect', 'vk-ai-connector-core' ); ?></h4>
			<ol class="ol-decimal vk-ai-connector-core-steps">
				<li><?php esc_html_e( 'Open "Plugins" in the left menu of ChatGPT, choose "Add > Add custom MCP server", and paste the address into the server URL.', 'vk-ai-connector-core' ); ?></li>
				<li><?php esc_html_e( 'Leave the authentication as "OAuth", check "I understand and want to continue", and choose "Create as plugin".', 'vk-ai-connector-core' ); ?></li>
				<li><?php esc_html_e( 'Choose "Connect" on the added plugin, log in and allow.', 'vk-ai-connector-core' ); ?></li>
			</ol>
		</section>

		<section class="vk-ai-connector-core-section">
			<h3><?php esc_html_e( 'Claude (web and app)', 'vk-ai-connector-core' ); ?></h3>
			<p class="vk-ai-connector-core-description"><?php esc_html_e( 'In claude.ai or the desktop app, add this address as a connector yourself.', 'vk-ai-connector-core' ); ?></p>
			<?php self::vk_ai_connector_core_render_address_field( 'vk-ai-connector-core-address', $address ); ?>
			<h4 class="vk-ai-connector-core-steps-heading"><?php esc_html_e( 'How to connect', 'vk-ai-connector-core' ); ?></h4>
			<ul class="ul-disc vk-ai-connector-core-steps">
				<li><?php esc_html_e( 'Personal account: Open "Plugins" in the left menu of Claude, choose "Add > Custom connector", and paste the address. Then choose "Connect" on the added connector, log in and allow.', 'vk-ai-connector-core' ); ?></li>
				<li><?php esc_html_e( 'Team (organization) account: An administrator registers the address in "Organization settings > Connectors > Add connector > Add custom connector". The administrator connects from "Connect" in the "Tool permissions" tab of the added connector, and each member then chooses "Connect" on their own.', 'vk-ai-connector-core' ); ?></li>
			</ul>
			<p class="vk-ai-connector-core-description"><?php esc_html_e( 'To reduce the approvals asked for each use of a tool, set it to "Always allow". On a personal account, use "Plugins > the added connector > Permissions" in Claude. On a team account, an administrator sets it in "Organization settings > Connectors > the added connector > Tool permissions".', 'vk-ai-connector-core' ); ?></p>
			<p class="vk-ai-connector-core-description">
				<?php
				printf(
					/* translators: %s: the host name of this site (example.com). */
					esc_html__( 'On a personal account, to have Claude register a large image such as a photo (about 100 KB or more), add this site\'s domain (%s) to "Settings > Capabilities > Allowed websites" in Claude. Registering the image may take a few minutes.', 'vk-ai-connector-core' ),
					esc_html( self::vk_ai_connector_core_get_site_host() )
				);
				?>
			</p>
		</section>

		<section class="vk-ai-connector-core-section">
			<h3><?php esc_html_e( 'Claude Code, Codex and similar AI', 'vk-ai-connector-core' ); ?></h3>
			<p class="vk-ai-connector-core-description"><?php esc_html_e( 'Paste this message into the AI. The AI connects itself, and you only choose "Allow" in your browser.', 'vk-ai-connector-core' ); ?></p>
			<div class="vk-ai-connector-core-copy-row">
				<label for="vk-ai-connector-core-message" class="screen-reader-text"><?php esc_html_e( 'Message to paste into the AI', 'vk-ai-connector-core' ); ?></label>
				<textarea id="vk-ai-connector-core-message" class="large-text code" rows="4" readonly><?php echo esc_textarea( $message ); ?></textarea>
				<button type="button" class="button vk-ai-connector-core-copy" data-target="vk-ai-connector-core-message" aria-describedby="vk-ai-connector-core-message" data-copied="<?php esc_attr_e( 'Copied.', 'vk-ai-connector-core' ); ?>" data-failed="<?php esc_attr_e( 'Could not copy. Please select the text and copy it.', 'vk-ai-connector-core' ); ?>"><?php esc_html_e( 'Copy', 'vk-ai-connector-core' ); ?></button>
				<span class="vk-ai-connector-core-copy-status" role="status" aria-live="polite"></span>
			</div>
		</section>

		<section class="vk-ai-connector-core-section vk-ai-connector-core-section-last">
			<h3><?php esc_html_e( 'After connecting', 'vk-ai-connector-core' ); ?></h3>
			<ul class="ul-disc vk-ai-connector-core-notes">
				<li><?php esc_html_e( 'After you allow, if a screen such as "Authentication complete" appears in the browser, you can close it.', 'vk-ai-connector-core' ); ?></li>
				<li><?php esc_html_e( 'Right after connecting, restart the AI or start a new conversation to use the tools.', 'vk-ai-connector-core' ); ?></li>
				<li><?php echo wp_kses( \VektorInc\AiConnectorCore\Diagnostics\DiagnosticsSection::vk_ai_connector_core_get_diagnose_link_sentence(), array( 'a' => array( 'href' => array() ) ) ); ?></li>
			</ul>
		</section>

		<h2><?php esc_html_e( 'Connected AI', 'vk-ai-connector-core' ); ?></h2>
			<?php if ( empty( $connections ) ) : ?>
			<p>
				<?php
				echo esc_html(
					\VektorInc\AiConnectorCore\OAuth\OauthConsentText::vk_ai_connector_core_join_sentences(
						array(
							__( 'No AI is connected yet.', 'vk-ai-connector-core' ),
							__( 'Use the message or address above to connect an AI.', 'vk-ai-connector-core' ),
						)
					)
				);
				?>
				<?php echo ' ' . wp_kses( \VektorInc\AiConnectorCore\Diagnostics\DiagnosticsSection::vk_ai_connector_core_get_diagnose_link_sentence(), array( 'a' => array( 'href' => array() ) ) ); ?>
				</p>
		<?php else : ?>
			<div class="vk-ai-connector-core-table-wrap" role="region" tabindex="0" aria-label="<?php esc_attr_e( 'List of connected AI', 'vk-ai-connector-core' ); ?>">
				<table class="widefat striped vk-ai-connector-core-table vk-ai-connector-core-table-settings">
					<caption class="screen-reader-text"><?php esc_html_e( 'List of connected AI', 'vk-ai-connector-core' ); ?></caption>
					<thead>
						<tr>
							<th scope="col"><?php esc_html_e( 'AI name', 'vk-ai-connector-core' ); ?></th>
							<?php if ( $show_user ) : ?>
								<th scope="col"><?php esc_html_e( 'User', 'vk-ai-connector-core' ); ?></th>
							<?php endif; ?>
							<th scope="col"><?php esc_html_e( 'Operations entrusted to AI', 'vk-ai-connector-core' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Allowed on', 'vk-ai-connector-core' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Last used', 'vk-ai-connector-core' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Action', 'vk-ai-connector-core' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $connections as $connection ) : ?>
							<?php self::vk_ai_connector_core_render_connection_row( $connection, $show_user ); ?>
						<?php endforeach; ?>
					</tbody>
				</table>
			</div>
			<p><?php echo esc_html( OauthConsentText::vk_ai_connector_core_join_sentences( array( __( 'When the same AI name appears more than once, choose "Add note" and enter the account or device you connected.', 'vk-ai-connector-core' ), __( 'You can then tell the connections apart in the list.', 'vk-ai-connector-core' ) ) ) ); ?></p>
			<p><?php echo esc_html( $show_user ? __( 'Entrusted operations are set per user and apply to every AI connected as that user. Choose Change to open AI Connections on the user’s profile.', 'vk-ai-connector-core' ) : __( 'Entrusted operations apply to every AI you connect. Choose Change to open AI Connections on your profile.', 'vk-ai-connector-core' ) ); ?></p>
		<?php endif; ?>

			<?php \VektorInc\AiConnectorCore\Diagnostics\DiagnosticsSection::vk_ai_connector_core_render_diagnostics_section(); ?>
	</div>
		<?php
	}

	/**
	 * 切断後の戻り先（URL と画面の種類）を、許可済みの種類から組み立てる。
	 *
	 * お知らせの保存先と実際の行き先が食い違わないように、両方をここでまとめて決める.
	 *
	 * @param int $user_id 接続の持ち主.
	 * @return array url、screen（settings・profile・user-edit）、user_id（画面の対象ユーザー。設定画面は 0）を持つ配列。
	 * @internal
	 */
	public static function vk_ai_connector_core_get_return_destination( $user_id ) {
		$screen  = isset( $_REQUEST['return_screen'] ) ? sanitize_key( wp_unslash( $_REQUEST['return_screen'] ) ) : 'settings'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- 呼び出し元で nonce を検証する。
		$user_id = absint( $user_id );

		// ユーザー編集画面。自分の分は WordPress がプロフィールへ転送するため、プロフィールとして扱う.
		if ( 'user-edit' === $screen && current_user_can( 'edit_user', $user_id ) ) {
			if ( get_current_user_id() !== $user_id ) {
				return array(
					'url'     => admin_url( 'user-edit.php?user_id=' . $user_id . '#vk-ai-connector-core-connections' ),
					'screen'  => 'user-edit',
					'user_id' => $user_id,
				);
			}
			$screen = 'profile';
		}

		// 接続画面を開ける人の、プロフィール以外からの操作は接続画面へ.
		if ( 'profile' !== $screen && \VektorInc\AiConnectorCore\Core::can_access_connections_page() ) {
			return array(
				'url'     => \VektorInc\AiConnectorCore\Core::get_connections_url(),
				'screen'  => 'settings',
				'user_id' => 0,
			);
		}

		// 残りは自分のプロフィール（接続の持ち主が別の人でも、行き先は自分の画面）.
		return array(
			'url'     => admin_url( 'profile.php#vk-ai-connector-core-connections' ),
			'screen'  => 'profile',
			'user_id' => get_current_user_id(),
		);
	}

	/**
	 * 切断後に戻す画面の URL を返す。
	 *
	 * @param int $user_id 接続の持ち主.
	 * @return string 戻り先 URL。
	 * @internal
	 */
	public static function vk_ai_connector_core_get_return_url( $user_id ) {
		return self::vk_ai_connector_core_get_return_destination( $user_id )['url'];
	}

	/**
	 * 旧メニュー URL から新しい入口へ案内する。
	 *
	 * @return void
	 * @internal
	 */
	public static function vk_ai_connector_core_redirect_legacy_page() {
		global $pagenow;
		$page                = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- 読み取りだけ。
		$is_legacy_page      = in_array( $pagenow, array( 'users.php', 'profile.php' ), true ) && self::vk_ai_connector_core_get_connections_page_slug() === $page;
		$is_own_profile_page = 'profile.php' === $pagenow && \VektorInc\AiConnectorCore\Core::can_access_connections_page() && ! current_user_can( 'manage_options' );
		if ( $is_legacy_page && ! $is_own_profile_page ) {
			wp_safe_redirect( \VektorInc\AiConnectorCore\Core::get_connections_url() );
			exit;
		}
	}

	/**
	 * プロフィールの対象ユーザーの接続だけを表示する。
	 *
	 * 接続が無ければ何も出さない。切断直後のお知らせがあるときは、見出しとお知らせだけを出す.
	 *
	 * @param \WP_User $user 表示中のユーザー.
	 * @return void
	 * @internal
	 */
	public static function vk_ai_connector_core_render_profile_connections( $user ) {
		if ( ! $user instanceof \WP_User || ! OauthConnections::vk_ai_connector_core_can_manage_connections_of( $user->ID ) ) {
			return;
		}
		$has_connections = OauthConnections::vk_ai_connector_core_has_connections( $user->ID );
		$is_own          = get_current_user_id() === $user->ID;
		$notice          = self::vk_ai_connector_core_pop_connections_notice( $is_own ? 'profile' : 'user-edit', $user->ID );
		if ( ! $has_connections && ! $notice ) {
			return;
		}
		?>
		<h2 id="vk-ai-connector-core-connections"><?php esc_html_e( 'AI Connections', 'vk-ai-connector-core' ); ?></h2>
		<?php if ( $notice ) : ?>
			<div class="notice notice-<?php echo esc_attr( $notice['type'] ); ?> inline" role="status"><p><?php echo esc_html( $notice['message'] ); ?></p></div>
		<?php endif; ?>
		<?php
		if ( ! $has_connections ) {
			return;
		}
		$connections = OauthConnections::vk_ai_connector_core_get_connections_of( $user->ID );
		$bulk_url    = wp_nonce_url(
			add_query_arg(
				array(
					'action'        => 'vk_ai_connector_core_revoke_own_connections',
					'return_screen' => 'profile',
				),
				admin_url( 'admin-post.php' )
			),
			'vk_ai_connector_core_revoke_own_connections'
		);
		?>
		<div class="vk-ai-connector-core-connections">
			<div class="vk-ai-connector-core-table-wrap" role="region" tabindex="0" aria-label="<?php esc_attr_e( 'List of connected AI', 'vk-ai-connector-core' ); ?>">
			<table class="widefat striped vk-ai-connector-core-table"><thead><tr>
				<th scope="col"><?php esc_html_e( 'AI name', 'vk-ai-connector-core' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Allowed on', 'vk-ai-connector-core' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Last used', 'vk-ai-connector-core' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Action', 'vk-ai-connector-core' ); ?></th>
			</tr></thead><tbody>
			<?php foreach ( $connections as $connection ) : ?>
				<?php self::vk_ai_connector_core_render_connection_row( $connection, false, $is_own ? 'profile' : 'user-edit' ); ?>
			<?php endforeach; ?>
			</tbody></table>
			</div>
			<p><?php echo esc_html( OauthConsentText::vk_ai_connector_core_join_sentences( array( __( 'When the same AI name appears more than once, choose "Add note" and enter the account or device you connected.', 'vk-ai-connector-core' ), __( 'You can then tell the connections apart in the list.', 'vk-ai-connector-core' ) ) ) ); ?></p>
			<?php if ( $is_own && count( $connections ) >= 2 ) : ?>
				<p><a class="button vk-ai-connector-core-revoke" data-confirm="<?php esc_attr_e( 'Disconnect all of your AI connections? These AI will no longer be able to use your site.', 'vk-ai-connector-core' ); ?>" href="<?php echo esc_url( $bulk_url ); ?>"><?php esc_html_e( 'Disconnect all of my connections', 'vk-ai-connector-core' ); ?></a></p>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * つないである AI の表の 1 行を表示する.
	 *
	 * @param array  $connection 接続 1 件分（\VektorInc\AiConnectorCore\OAuth\OauthConnections::vk_ai_connector_core_get_connections() の要素）.
	 * @param bool   $show_user  ユーザーの列を出すか.
	 * @param string $return_screen 戻り先の画面種別.
	 * @return void
	 * @internal
	 */
	public static function vk_ai_connector_core_render_connection_row( $connection, $show_user, $return_screen = 'settings' ) {
		$note   = $connection['note'] ?? '';
		$name   = OauthConnections::display_name( $connection['name'], $note );
		$is_own = get_current_user_id() === $connection['user_id'];

		// ボタンの読み上げ名と、確認の文を作る。ほかの人の分は、誰の接続かも含める.
		if ( $is_own ) {
			/* translators: %s: AI name. */
			$label = sprintf( __( 'Disconnect %s', 'vk-ai-connector-core' ), $name );
		} else {
			/* translators: 1: AI name, 2: user name. */
			$label = sprintf( __( 'Disconnect %1$s (%2$s)', 'vk-ai-connector-core' ), $name, $connection['user_name'] );
		}
		/* translators: %s: AI name. */
		$confirm    = sprintf( __( 'Disconnect "%s"? This AI will no longer be able to use your site.', 'vk-ai-connector-core' ), $name );
		$revoke_url = wp_nonce_url(
			add_query_arg(
				array(
					'action'        => 'vk_ai_connector_core_revoke_connection',
					'user_id'       => $connection['user_id'],
					'uuid'          => $connection['uuid'],
					'return_screen' => $return_screen,
				),
				admin_url( 'admin-post.php' )
			),
			'vk_ai_connector_core_revoke_' . $connection['uuid']
		);
		?>
	<tr>
		<th scope="row" class="vk-ai-connector-core-name" data-label="<?php echo esc_attr__( 'AI name', 'vk-ai-connector-core' ); ?>"><strong><?php echo esc_html( $connection['name'] ); ?></strong>
			<?php
			if ( ! empty( $connection['product'] ) ) :
				?>
				<span class="vk-ai-note-product vk-ai-connector-core-muted"><?php echo esc_html( $connection['product'] ); ?></span>
			<?php endif; ?>
			<div class="vk-ai-note" data-user="<?php echo esc_attr( $connection['user_id'] ); ?>" data-uuid="<?php echo esc_attr( $connection['uuid'] ); ?>" data-nonce="<?php echo esc_attr( wp_create_nonce( 'vk_ai_connector_core_note' ) ); ?>">
				<span class="vk-ai-note-text"><?php echo esc_html( $note ); ?></span>
				<button hidden type="button" class="button button-compact vk-ai-note-edit" data-add="<?php esc_attr_e( 'Add note', 'vk-ai-connector-core' ); ?>" data-edit="<?php esc_attr_e( 'Edit note', 'vk-ai-connector-core' ); ?>" data-add-label="<?php echo esc_attr( sprintf( /* translators: %s: AI name. */ __( 'Add note for %s', 'vk-ai-connector-core' ), $connection['name'] ) ); ?>" data-edit-label="<?php echo esc_attr( sprintf( /* translators: %s: AI name. */ __( 'Edit note for %s', 'vk-ai-connector-core' ), $connection['name'] ) ); ?>"><?php echo esc_html( '' === $note ? __( 'Add note', 'vk-ai-connector-core' ) : __( 'Edit note', 'vk-ai-connector-core' ) ); ?></button>
				<span class="vk-ai-note-status" role="status" data-saved="<?php esc_attr_e( 'Saved.', 'vk-ai-connector-core' ); ?>" data-failed="<?php esc_attr_e( 'Could not save the note. Please try again.', 'vk-ai-connector-core' ); ?>"></span>
				<div class="vk-ai-note-editor" hidden>
					<input type="text" maxlength="40" value="<?php echo esc_attr( $note ); ?>" aria-label="<?php echo esc_attr( sprintf( /* translators: %s: AI name. */ __( 'Note for %s', 'vk-ai-connector-core' ), $connection['name'] ) ); ?>" placeholder="<?php esc_attr_e( 'e.g. Work account', 'vk-ai-connector-core' ); ?>">
					<span class="vk-ai-note-error" role="alert"></span>
					<button type="button" class="button button-primary button-compact vk-ai-note-save"><?php esc_html_e( 'Save', 'vk-ai-connector-core' ); ?></button>
					<button type="button" class="button button-compact vk-ai-note-cancel"><?php esc_html_e( 'Cancel', 'vk-ai-connector-core' ); ?></button>
				</div>
			</div>
		</th>
		<?php if ( $show_user ) : ?>
			<td class="vk-ai-connector-core-user" data-label="<?php echo esc_attr__( 'User', 'vk-ai-connector-core' ); ?>"><?php echo esc_html( $connection['user_name'] ); ?></td>
		<?php endif; ?>
		<?php if ( 'settings' === $return_screen ) : ?>
			<td data-label="<?php echo esc_attr__( 'Operations entrusted to AI', 'vk-ai-connector-core' ); ?>"><span class="vk-ai-connector-core-permissions-control"><span><?php echo esc_html( \VektorInc\AiConnectorCore\Permissions\AiPermissions::summary( $connection['user_id'] ) ); ?></span>
			<?php $edit_url = $is_own ? admin_url( 'profile.php#vk-ai-connector-core-connections' ) : admin_url( 'user-edit.php?user_id=' . $connection['user_id'] . '#vk-ai-connector-core-connections' ); ?>
			<a class="button button-compact" href="<?php echo esc_url( $edit_url ); ?>"><?php esc_html_e( 'Change', 'vk-ai-connector-core' ); ?></a></span></td>
		<?php endif; ?>
		<td class="vk-ai-connector-core-date" data-label="<?php echo esc_attr__( 'Allowed on', 'vk-ai-connector-core' ); ?>"><time datetime="<?php echo esc_attr( gmdate( 'c', $connection['created'] ) ); ?>"><span><?php echo esc_html( wp_date( get_option( 'date_format' ), (int) $connection['created'] ) ); ?></span> <span><?php echo esc_html( wp_date( get_option( 'time_format' ), (int) $connection['created'] ) ); ?></span></time></td>
		<td class="vk-ai-connector-core-date" data-label="<?php echo esc_attr__( 'Last used', 'vk-ai-connector-core' ); ?>">
			<?php if ( $connection['last_used'] > 0 ) : ?>
				<time datetime="<?php echo esc_attr( gmdate( 'c', $connection['last_used'] ) ); ?>"><span><?php echo esc_html( wp_date( get_option( 'date_format' ), (int) $connection['last_used'] ) ); ?></span> <span><?php echo esc_html( wp_date( get_option( 'time_format' ), (int) $connection['last_used'] ) ); ?></span></time>
			<?php else : ?>
				<span class="vk-ai-connector-core-muted"><?php esc_html_e( 'Not used yet', 'vk-ai-connector-core' ); ?></span>
			<?php endif; ?>
		</td>
		<td class="vk-ai-connector-core-action">
			<?php if ( 'settings' === $return_screen ) : ?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="vk-ai-connector-core-revoke-form" data-confirm="<?php echo esc_attr( $confirm ); ?>">
				<input type="hidden" name="action" value="vk_ai_connector_core_revoke_connection">
				<input type="hidden" name="user_id" value="<?php echo esc_attr( (string) $connection['user_id'] ); ?>">
				<input type="hidden" name="uuid" value="<?php echo esc_attr( $connection['uuid'] ); ?>">
				<input type="hidden" name="_wpnonce" value="<?php echo esc_attr( wp_create_nonce( 'vk_ai_connector_core_revoke_' . $connection['uuid'] ) ); ?>">
				<button type="submit" class="button button-compact vk-ai-connector-core-revoke" aria-label="<?php echo esc_attr( $label ); ?>"><?php esc_html_e( 'Disconnect', 'vk-ai-connector-core' ); ?></button>
			</form>
			<?php else : ?>
				<a class="button button-compact vk-ai-connector-core-revoke" data-confirm="<?php echo esc_attr( $confirm ); ?>" aria-label="<?php echo esc_attr( $label ); ?>" href="<?php echo esc_url( $revoke_url ); ?>"><?php esc_html_e( 'Disconnect', 'vk-ai-connector-core' ); ?></a>
			<?php endif; ?>
		</td>
	</tr>
		<?php
	}
}
