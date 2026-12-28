<?php
/**
 * ライブラリの起動入口。
 *
 * @package vk-ai-connector-core
 */

namespace VektorInc\AiConnectorCore;

/**
 * 共有ライブラリの公開入口。
 *
 * @api
 */
class Core {
	/**
	 * キャッシュ用の版。
	 *
	 * @var string
	 */
	public const VERSION = '0.10.0';

	/**
	 * フックを登録したか。
	 *
	 * @var bool
	 */
	private static $initialized = false;

	/**
	 * 起動に必要な Abilities API の関数名。MCP Adapter が呼ぶものを並べる。
	 *
	 * @var string[]
	 */
	private static $required_functions = array( 'wp_register_ability', 'wp_get_abilities' );

	/**
	 * 必要なフックを一度だけ登録する。
	 *
	 * 公開拡張点は vk_ai_connector_core_ で始まるフィルターと Ability カテゴリ。
	 *
	 * Abilities API（WordPress 6.9 以降）が無い環境では、フックを一つも登録せずに戻る。
	 * この場合は $initialized を立てない。何も登録していないので、再度呼ばれても害は無いため。
	 *
	 * @api
	 * @return void
	 */
	public static function init() {
		if ( self::$initialized ) {
			return;
		}
		if ( ! self::is_abilities_api_available() ) {
			return;
		}
		self::$initialized = true;
		Media\AiGeneratedAdmin::init();
		Content\PatternAbilities::init();

		add_action( 'plugins_loaded', array( Mcp\McpAdapter::class, 'vk_ai_connector_core_load_mcp_adapter' ) );
		add_action( 'plugins_loaded', array( OAuth\OauthBootstrap::class, 'vk_ai_connector_core_boot_oauth' ), 11 );
		add_filter( 'wpmedia_mcp_oauth_trusted_publishers', array( OAuth\OauthBootstrap::class, 'vk_ai_connector_core_add_trusted_publishers' ) );
		add_filter( 'http_response', array( OAuth\OauthBootstrap::class, 'vk_ai_connector_core_accept_chatgpt_public_client' ), 10, 3 );
		add_action( 'template_redirect', array( OAuth\OauthBootstrap::class, 'vk_ai_connector_core_block_oauth_when_unavailable' ), 5 );
		add_filter( 'redirect_canonical', array( OAuth\OauthBootstrap::class, 'vk_ai_connector_core_skip_oauth_canonical_redirect' ), 10, 2 );
		add_filter( 'rest_request_after_callbacks', array( OAuth\OauthConnections::class, 'vk_ai_connector_core_record_connection_usage' ), 10, 3 );
		add_action( 'init', array( Permissions\AiPermissions::class, 'initialize' ), 11 );
		add_action( 'init', array( OAuth\OauthConsentText::class, 'vk_ai_connector_core_load_textdomain' ) );
		add_filter( 'gettext', array( OAuth\OauthConsentText::class, 'vk_ai_connector_core_filter_oauth_text' ), 10, 3 );
		add_action( 'init', array( OAuth\OauthDiscovery::class, 'vk_ai_connector_core_add_openid_configuration_rewrite_rule' ) );
		add_action( 'init', array( OAuth\OauthDiscovery::class, 'vk_ai_connector_core_maybe_flush_openid_rewrite_rules' ), 20 );
		add_action( 'wp_ajax_vk_ai_connector_core_save_note', array( OAuth\OauthConnectionsPage::class, 'save_note' ) );
		add_action( 'wp_delete_application_password', array( OAuth\OauthConnections::class, 'delete_note' ), 10, 2 );
		add_action( 'admin_menu', array( OAuth\OauthConnectionsPage::class, 'vk_ai_connector_core_register_connections_page' ) );
		// WordPress が未登録ページを拒否する直前に、旧 URL だけを転送する.
		add_action( 'wp_admin_page_not_found', array( OAuth\OauthConnectionsPage::class, 'vk_ai_connector_core_redirect_legacy_page' ) );
		add_action( 'admin_page_access_denied', array( OAuth\OauthConnectionsPage::class, 'vk_ai_connector_core_redirect_legacy_page' ) );
		add_action( 'show_user_profile', array( OAuth\OauthConnectionsPage::class, 'vk_ai_connector_core_render_profile_connections' ), 1 );
		add_action( 'edit_user_profile', array( OAuth\OauthConnectionsPage::class, 'vk_ai_connector_core_render_profile_connections' ), 1 );
		add_action( 'show_user_profile', array( Permissions\PermissionsProfile::class, 'render' ), 2 );
		add_action( 'edit_user_profile', array( Permissions\PermissionsProfile::class, 'render' ), 2 );
		add_action( 'personal_options_update', array( Permissions\PermissionsProfile::class, 'save' ) );
		add_action( 'edit_user_profile_update', array( Permissions\PermissionsProfile::class, 'save' ) );
		add_action( 'admin_enqueue_scripts', array( OAuth\OauthConnectionsPage::class, 'vk_ai_connector_core_enqueue_connections_assets' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( self::root_path() . 'vk-ai-connect.php' ), array( OAuth\OauthConnectionsPage::class, 'vk_ai_connector_core_add_plugin_action_link' ) );
		add_action( 'admin_post_vk_ai_connector_core_revoke_connection', array( OAuth\OauthConnectionsPage::class, 'vk_ai_connector_core_handle_revoke_connection' ) );
		add_action( 'admin_post_vk_ai_connector_core_revoke_own_connections', array( OAuth\OauthConnectionsPage::class, 'vk_ai_connector_core_handle_revoke_own_connections' ) );
		add_action( 'admin_notices', array( OAuth\ConnectNotice::class, 'render' ) );
		add_action( 'admin_enqueue_scripts', array( OAuth\ConnectNotice::class, 'enqueue_assets' ) );
		add_action( 'admin_post_vk_ai_connector_core_dismiss_connect_notice', array( OAuth\ConnectNotice::class, 'handle_dismiss' ) );
		add_action( 'wp_delete_application_password', array( OAuth\ConnectNotice::class, 'mark_dismissed_on_disconnect' ), 10, 2 );
		add_action( 'wp_abilities_api_categories_init', array( Mcp\AbilityCategory::class, 'vk_ai_connector_core_register_ability_category' ) );
		add_action( 'wp_abilities_api_init', array( Mcp\SiteInfoAbility::class, 'vk_ai_connector_core_register_site_info_ability' ) );
		add_action( 'wp_abilities_api_init', array( Content\PostTypes::class, 'vk_ai_connector_core_register_list_post_types_ability' ) );
		add_action( 'wp_abilities_api_init', array( Content\PostAbilities::class, 'vk_ai_connector_core_register_post_abilities' ) );
		add_action( 'wp_abilities_api_init', array( Content\TermAbilities::class, 'register' ) );
		add_action( 'wp_abilities_api_init', array( Content\PatternAbilities::class, 'register' ) );
		add_action( 'wp_abilities_api_init', array( Content\SiteEditorAbilities::class, 'register' ) );
		add_action( 'wp_abilities_api_init', array( Content\WidgetAbilities::class, 'register' ) );
		add_action( 'wp_abilities_api_init', array( Media\ImageUpload::class, 'vk_ai_connector_core_register_upload_media_ability' ) );
		add_action( 'wp_abilities_api_init', array( Media\UploadToken::class, 'vk_ai_connector_core_register_request_media_upload_ability' ) );
		add_action( 'rest_api_init', array( Media\UploadEndpoint::class, 'vk_ai_connector_core_register_upload_route' ) );
		add_action( 'wp_abilities_api_init', array( Media\ImageRequest::class, 'register' ) );
		add_action( 'wp_abilities_api_init', array( Media\MediaSearch::class, 'register' ) );
		add_action( 'rest_api_init', array( Media\ImageRequest::class, 'register_route' ) );
		add_action( 'template_redirect', array( Media\ImageRequestPage::class, 'maybe_render' ), 0 );
		add_action( 'rest_api_init', array( Diagnostics\DiagnosticsRest::class, 'vk_ai_connector_core_register_diagnostics_route' ) );
		add_action( 'admin_enqueue_scripts', array( Diagnostics\DiagnosticsSection::class, 'vk_ai_connector_core_enqueue_diagnostics_assets' ) );
	}

	/**
	 * Abilities API が使えるかを返す。必要な関数が全て定義されているかで判定する。
	 *
	 * @return bool 必要な関数が全て存在すれば true。一つでも無ければ false。
	 */
	private static function is_abilities_api_available() {
		foreach ( self::$required_functions as $function_name ) {
			if ( ! function_exists( $function_name ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * 今の利用者が接続画面を開けるかを返す。
	 *
	 * @api
	 * @return bool 接続画面を開ける場合は true。
	 */
	public static function can_access_connections_page(): bool {
		return null !== OAuth\ConnectionsPageAccess::get_capability();
	}

	/**
	 * 接続管理画面の URL を返す。後方互換性を守る公開入口。
	 *
	 * @api
	 * @return string 許可された利用者には接続画面、それ以外にはプロフィール欄の URL。
	 */
	public static function get_connections_url() {
		if ( self::can_access_connections_page() ) {
			$parent = OAuth\ConnectionsPageAccess::get_parent_slug();
			return admin_url( $parent . '?page=' . OAuth\OauthConnectionsPage::vk_ai_connector_core_get_connections_page_slug() );
		}
		return admin_url( 'profile.php#vk-ai-connector-core-connections' );
	}

	/**
	 * 同梱された Core のルートディレクトリを返す。
	 *
	 * @api
	 * @return string 絶対パス。
	 */
	public static function root_path() {
		return dirname( __DIR__ ) . '/';
	}

	/**
	 * 同梱されたアセットの URL を返す。
	 *
	 * @api
	 * @param string $path ルートからの相対パス.
	 * @return string URL。
	 */
	public static function asset_url( $path ) {
		return plugins_url( $path, self::root_path() . 'vk-ai-connect.php' );
	}
}
