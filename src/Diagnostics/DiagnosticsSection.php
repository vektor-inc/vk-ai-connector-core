<?php
/**
 * 接続の診断: 「設定 > VK AI Connector」画面の節の表示と、画面用の CSS・JavaScript の読み込み.
 *
 * @package vk-ai-connector-core
 */

namespace VektorInc\AiConnectorCore\Diagnostics;

/**
 * 内部用の機能クラス。
 *
 * @internal
 */
class DiagnosticsSection {
	/**
	 * 診断の節の見出しの id（画面内リンクの行き先）.
	 */
	public const VK_AI_CONNECTOR_CORE_DIAGNOSE_ANCHOR = 'diagnose';

	/**
	 * 診断の節へ飛ぶ、1 文のリンクの HTML を返す.
	 *
	 * @return string リンクを含む 1 文（<a> だけを含む HTML）.
	 * @internal
	 */
	public static function vk_ai_connector_core_get_diagnose_link_sentence() {
		return sprintf(
		/* translators: %s: link to the connection diagnosis section. */
			esc_html__( 'If the AI cannot connect, see %s.', 'vk-ai-connector-core' ),
			'<a href="#' . esc_attr( self::VK_AI_CONNECTOR_CORE_DIAGNOSE_ANCHOR ) . '">' . esc_html__( 'the connection diagnosis', 'vk-ai-connector-core' ) . '</a>'
		);
	}

	/**
	 * 画面を開いたときに、ログイン情報（Authorization）の確認を自動で実行するかを返す.
	 *
	 * パーマリンクが「基本」のときは実行しない（「基本以外を選ぶ」注意が出ていて、「何も変えずに保存」の案内と食い違うため）.
	 *
	 * @return bool 診断を実行できる権限があり、パーマリンクが「基本」でなければ true.
	 * @internal
	 */
	public static function vk_ai_connector_core_should_auto_check_authorization() {
		return \VektorInc\AiConnectorCore\Diagnostics\DiagnosticsRest::vk_ai_connector_core_can_run_diagnostics()
			&& ! \VektorInc\AiConnectorCore\OAuth\OauthConnectionsPage::vk_ai_connector_core_is_plain_permalink( get_option( 'permalink_structure' ) );
	}

	/**
	 * 自動の確認の警告を差し込む、空の領域を表示する。自動の確認をしないときは何も出さない.
	 *
	 * 読み上げに伝わるように、警告が入る前から role="alert" の領域を置いておく.
	 *
	 * @param bool $with_diagnose_link 警告と一緒に出す、接続の診断へのリンクの雛形を持たせるか（画面に他の注意が無いとき true）.
	 * @return void
	 * @internal
	 */
	public static function vk_ai_connector_core_render_authorization_warning_slot( $with_diagnose_link ) {
		if ( ! self::vk_ai_connector_core_should_auto_check_authorization() ) {
			return;
		}
		?>
		<div id="vk-ai-connector-core-authorization-warning" role="alert">
			<?php if ( $with_diagnose_link ) : ?>
			<template><p class="vk-ai-connector-core-warnings-link"><?php echo wp_kses( self::vk_ai_connector_core_get_diagnose_link_sentence(), array( 'a' => array( 'href' => array() ) ) ); ?></p></template>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * 診断の画面用の CSS と JavaScript を、管理者にだけ読み込む.
	 *
	 * 画面用の connections.js（コピーのボタン）の後に読み込む.
	 *
	 * @param string $hook_suffix 表示中の管理画面のフック名.
	 * @return void
	 * @internal
	 */
	public static function vk_ai_connector_core_enqueue_diagnostics_assets( $hook_suffix ) {
		$slug = \VektorInc\AiConnectorCore\OAuth\OauthConnectionsPage::vk_ai_connector_core_get_connections_page_slug();
		if ( ! in_array( $hook_suffix, array( 'settings_page_' . $slug ), true ) || ! \VektorInc\AiConnectorCore\Diagnostics\DiagnosticsRest::vk_ai_connector_core_can_run_diagnostics() ) {
			return;
		}

		wp_enqueue_style( 'vk-ai-connector-core-diagnostics', \VektorInc\AiConnectorCore\Core::asset_url( 'assets/css/diagnostics.css' ), array( 'vk-ai-connector-core-connections', 'dashicons' ), \VektorInc\AiConnectorCore\Core::VERSION );
		wp_enqueue_script( 'vk-ai-connector-core-diagnostics', \VektorInc\AiConnectorCore\Core::asset_url( 'assets/js/diagnostics.js' ), array( 'vk-ai-connector-core-connections' ), \VektorInc\AiConnectorCore\Core::VERSION, true );

		// 確かめる先・判定用の REST API・項目の見出し・画面に出す文言を渡す.
		$titles = array();
		foreach ( \VektorInc\AiConnectorCore\Diagnostics\DiagnosticsChecks::vk_ai_connector_core_get_diagnostic_titles() as $id => $title ) {
			$titles[] = array(
				'id'    => $id,
				'title' => $title,
			);
		}
		wp_localize_script(
			'vk-ai-connector-core-diagnostics',
			'vkAiConnectorCoreDiagnostics',
			array(
				'evaluateUrl'      => rest_url( 'vk-ai-connector-core/v1/diagnostics/evaluate' ),
				// 自動の確認をしないときは空文字.
				'authorizationUrl' => self::vk_ai_connector_core_should_auto_check_authorization() ? rest_url( 'vk-ai-connector-core/v1/diagnostics/authorization' ) : '',
				'nonce'            => wp_create_nonce( 'wp_rest' ),
				'timeoutMs'        => 10000,
				'probes'           => \VektorInc\AiConnectorCore\Diagnostics\DiagnosticsRest::vk_ai_connector_core_get_diagnostic_probes( \VektorInc\AiConnectorCore\OAuth\OauthConnectionsPage::vk_ai_connector_core_get_oauth_issuer() ),
				'items'            => $titles,
				'last'             => \VektorInc\AiConnectorCore\Diagnostics\DiagnosticsRest::vk_ai_connector_core_get_last_diagnostics(),
				'i18n'             => array(
					'run'        => __( 'Run diagnosis', 'vk-ai-connector-core' ),
					'runAgain'   => __( 'Run diagnosis again', 'vk-ai-connector-core' ),
					'running'    => __( 'Checking…', 'vk-ai-connector-core' ),
					'ok'         => __( 'OK', 'vk-ai-connector-core' ),
					'warning'    => __( 'Needs checking', 'vk-ai-connector-core' ),
					'unknown'    => __( 'Could not be checked', 'vk-ai-connector-core' ),
					'checking'   => __( 'Checking', 'vk-ai-connector-core' ),
					/* translators: %s: date and time of the last diagnosis. */
					'lastRun'    => __( 'Last diagnosis: %s', 'vk-ai-connector-core' ),
					'failed'     => __( 'Could not get the result of the diagnosis. Please try again.', 'vk-ai-connector-core' ),
					'itemsLabel' => __( 'Items to check:', 'vk-ai-connector-core' ),
				),
			)
		);
	}

	/**
	 * 診断の節の「それでもつながらないとき」の案内を表示する.
	 *
	 * @return void
	 * @internal
	 */
	public static function vk_ai_connector_core_render_diagnostics_tips() {
		?>
	<section class="vk-ai-connector-core-section">
		<h3><?php esc_html_e( 'If it still does not connect', 'vk-ai-connector-core' ); ?></h3>
		<p class="vk-ai-connector-core-description"><?php esc_html_e( 'Even when every item is OK, there are causes that cannot be checked from inside the site.', 'vk-ai-connector-core' ); ?></p>
		<ul class="ul-disc vk-ai-connector-core-notes">
			<?php if ( \VektorInc\AiConnectorCore\Diagnostics\DiagnosticsChecks::vk_ai_connector_core_is_behind_cloudflare( $_SERVER ) ) : ?>
				<li><?php esc_html_e( 'Cloudflare is in front of this site. Please check that its security settings do not block access from the servers of AI companies.', 'vk-ai-connector-core' ); ?></li>
			<?php endif; ?>
			<li><?php esc_html_e( 'If the rental server\'s restriction on access from overseas is on, only Claude (web and app) may fail to connect (Claude Code and Codex can connect).', 'vk-ai-connector-core' ); ?></li>
			<li>
				<?php
				printf(
					/* translators: %s: link to the plugins screen. */
					esc_html__( 'The settings of a security plugin may be stopping the connection. Please check the plugins on the %s screen.', 'vk-ai-connector-core' ),
					'<a href="' . esc_url( admin_url( 'plugins.php' ) ) . '">' . esc_html__( 'Plugins', 'vk-ai-connector-core' ) . '</a>'
				);
				?>
			</li>
			<li><?php esc_html_e( 'If a connector failed in Claude (web and app), delete it and add it again.', 'vk-ai-connector-core' ); ?></li>
			<li>
				<?php
				printf(
					/* translators: %s: the host name of this site (example.com). */
					esc_html__( 'To have Claude register a large image, add this site\'s domain (%s) to "Settings > Capabilities > Allowed websites" in Claude.', 'vk-ai-connector-core' ),
					esc_html( \VektorInc\AiConnectorCore\OAuth\OauthConnectionsPage::vk_ai_connector_core_get_site_host() )
				);
				?>
			</li>
		</ul>
	</section>
		<?php
	}

	/**
	 * 「つながらないとき（接続の診断）」の節を表示する.
	 *
	 * 診断の実行と結果は、サイトの設定を変えられる人（manage_options）だけに出す。ほかの人には、管理者に見てもらう案内の 1 文だけを出す.
	 *
	 * @return void
	 * @internal
	 */
	public static function vk_ai_connector_core_render_diagnostics_section() {
		?>
	<h2 id="<?php echo esc_attr( self::VK_AI_CONNECTOR_CORE_DIAGNOSE_ANCHOR ); ?>" class="vk-ai-connector-core-diagnose-heading"><?php esc_html_e( 'If it does not connect (connection diagnosis)', 'vk-ai-connector-core' ); ?></h2>
		<?php if ( ! \VektorInc\AiConnectorCore\Diagnostics\DiagnosticsRest::vk_ai_connector_core_can_run_diagnostics() ) : ?>
		<p><?php esc_html_e( 'Please ask the site administrator to look at the connection diagnosis on this screen.', 'vk-ai-connector-core' ); ?></p>
			<?php return; ?>
	<?php endif; ?>

	<section class="vk-ai-connector-core-section vk-ai-connector-core-diagnose">
		<p class="vk-ai-connector-core-description"><?php esc_html_e( 'If the AI cannot connect, press "Run diagnosis". It sends requests to the entrance of this site from this browser, the way an AI does, and looks for the cause.', 'vk-ai-connector-core' ); ?></p>
		<p class="vk-ai-connector-core-diagnose-actions">
			<button type="button" class="button button-primary" id="vk-ai-connector-core-diagnose-run"><?php esc_html_e( 'Run diagnosis', 'vk-ai-connector-core' ); ?></button>
			<span class="vk-ai-connector-core-muted" id="vk-ai-connector-core-diagnose-last"></span>
		</p>
		<div id="vk-ai-connector-core-diagnose-summary" class="vk-ai-connector-core-diagnose-summary" role="status" aria-live="polite"></div>
		<ul class="vk-ai-connector-core-diagnose-list" id="vk-ai-connector-core-diagnose-list" hidden></ul>
		<div class="vk-ai-connector-core-copy-row vk-ai-connector-core-diagnose-copy" id="vk-ai-connector-core-diagnose-copy-row" hidden>
			<label for="vk-ai-connector-core-diagnose-copy" class="screen-reader-text"><?php esc_html_e( 'Result of the diagnosis', 'vk-ai-connector-core' ); ?></label>
			<textarea id="vk-ai-connector-core-diagnose-copy" class="large-text code" rows="4" readonly></textarea>
			<button type="button" class="button vk-ai-connector-core-copy" data-target="vk-ai-connector-core-diagnose-copy" aria-describedby="vk-ai-connector-core-diagnose-copy" data-copied="<?php esc_attr_e( 'Copied.', 'vk-ai-connector-core' ); ?>" data-failed="<?php esc_attr_e( 'Could not copy. Please select the text and copy it.', 'vk-ai-connector-core' ); ?>"><?php esc_html_e( 'Copy the result', 'vk-ai-connector-core' ); ?></button>
			<span class="vk-ai-connector-core-copy-status" role="status" aria-live="polite"></span>
		</div>
	</section>

		<?php self::vk_ai_connector_core_render_diagnostics_tips(); ?>
		<?php
	}
}
