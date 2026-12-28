<?php
/**
 * 許可画面（同梱ライブラリ wp-media/mcp-oauth の既定の画面）の文言を差し替える.
 *
 * 画面そのものは作り替えず、ライブラリが使う文言（テキストドメイン mcp-oauth）を翻訳のフィルターで
 * このプラグインの文言（テキストドメイン vk-ai-connector-core）に置き換える。日本語の訳は languages/ に置く.
 *
 * @package vk-ai-connector-core
 */

namespace VektorInc\AiConnectorCore\OAuth;

/**
 * 内部用の機能クラス。
 *
 * @internal
 */
class OauthConsentText {
	/**
	 * このプラグインの翻訳ファイルを読み込む.
	 *
	 * @return bool 翻訳ファイルを読み込めたら true。英語のままなら false.
	 * @internal
	 */
	public static function vk_ai_connector_core_load_textdomain() {
		return load_textdomain( 'vk-ai-connector-core', \VektorInc\AiConnectorCore\Core::root_path() . 'languages/vk-ai-connector-core-' . determine_locale() . '.mo' );
	}

	/**
	 * 文を、その言語に合った区切りでつなげて 1 つの文章にする.
	 *
	 * 翻訳関数に入れる文章は 1 文ずつに分けているため、画面に出すときにつなげる.
	 *
	 * @param string[] $sentences 1 文ずつに分けた文の配列.
	 * @return string つなげた文章.
	 * @internal
	 */
	public static function vk_ai_connector_core_join_sentences( $sentences ) {
		// 日本語は文の間を空けず、それ以外の言語は半角スペースで区切る.
		$separator = 0 === strpos( determine_locale(), 'ja' ) ? '' : ' ';
		return implode( $separator, $sentences );
	}

	/**
	 * 日本語の行頭禁則文字の直前で改行しないようにする.
	 *
	 * @param string $text 許可画面に表示する文章.
	 * @return string 日本語の場合のみ改行を抑制した文章.
	 * @internal
	 */
	public static function vk_ai_connector_core_prevent_japanese_line_breaks( $text ) {
		if ( 0 !== strpos( determine_locale(), 'ja' ) ) {
			return $text;
		}

		// ライブラリの許可画面には CSS を追加できないため、不可視文字で長音・小書き文字の行頭への折り返しを防ぐ.
		return preg_replace( '/([ーぁぃぅぇぉっゃゅょゎゕゖァィゥェォッャュョヮヵヶㇰ-ㇿ])/u', "\u{2060}$1", $text );
	}

	/**
	 * 許可画面の説明文を返す.
	 *
	 * 許可を求めている AI の名前（%1$s）とサイトの名前（%2$s）を差し込む書式として返す。
	 * 専門用語を使わず、できることと、公開中の記事にも及ぶことを伝える.
	 *
	 * @return string 許可画面の説明文の書式.
	 * @internal
	 */
	public static function vk_ai_connector_core_get_consent_text() {
		$allowed  = array( __( 'Read posts and patterns (including drafts) and site information', 'vk-ai-connector-core' ) );
		$denied   = array();
		$explicit = array();
		$settings = \VektorInc\AiConnectorCore\Permissions\AiPermissions::get( get_current_user_id() );
		foreach ( \VektorInc\AiConnectorCore\Permissions\AiPermissions::items() as $key => $item ) {
			// 許可画面では、分類の見出しがなくても対象が分かる文言にする.
			$label = $item['label'];
			if ( 'term_write' === $key ) {
				$label = __( 'Create or edit terms such as categories and tags', 'vk-ai-connector-core' );
			} elseif ( 'term_delete' === $key ) {
				$label = __( 'Delete terms such as categories and tags', 'vk-ai-connector-core' );
			} elseif ( 'update_pattern' === $key ) {
				$label = __( 'Rewrite patterns (reusable groups of blocks used on multiple pages)', 'vk-ai-connector-core' );
			}
			if ( \VektorInc\AiConnectorCore\Permissions\AiPermissions::allows( get_current_user_id(), $key ) ) {
				$allowed[] = $label;
			} elseif ( 'all' === $settings['mode'] && $item['default_denied'] ) {
				$explicit[] = $label;
			} else {
				$denied[] = $label;
			}
		}
		$sentences = array(
			/* translators: 1: AI name, 2: site name. */
			__( '%1$s is asking to connect to %2$s on your behalf.', 'vk-ai-connector-core' ),
			/* translators: %1$s: AI name. */
			__( 'If you choose "Allow", %1$s can do the following, within the permissions of your user.', 'vk-ai-connector-core' ),
			/* translators: %s: localized list of allowed operations. */
			str_replace( '%', '%%', sprintf( __( 'The following operations are allowed: %s.', 'vk-ai-connector-core' ), implode( __( ', ', 'vk-ai-connector-core' ), $allowed ) ) ),
		);
		if ( $denied ) {
			/* translators: %s: localized list of unavailable operations. */
			$sentences[] = str_replace( '%', '%%', sprintf( __( 'This site does not allow the following operations: %s.', 'vk-ai-connector-core' ), implode( __( ', ', 'vk-ai-connector-core' ), $denied ) ) );
		}
		if ( $explicit ) {
			/* translators: %s: operations requiring explicit permission. */
			$sentences[] = str_replace( '%', '%%', sprintf( __( 'The following operations remain unavailable until enabled under AI Connections on your profile: %s.', 'vk-ai-connector-core' ), implode( __( ', ', 'vk-ai-connector-core' ), $explicit ) ) );
		}
		// 同期パターンの注意は、公開中の記事の書き換えも任せているかで出し分ける.
		if ( \VektorInc\AiConnectorCore\Permissions\AiPermissions::allows( get_current_user_id(), 'update_pattern' ) ) {
			if ( \VektorInc\AiConnectorCore\Permissions\AiPermissions::allows( get_current_user_id(), 'live' ) ) {
				$sentences[] = __( 'Rewriting a synced pattern immediately changes every page that uses it.', 'vk-ai-connector-core' );
			} else {
				$live_label = \VektorInc\AiConnectorCore\Permissions\AiPermissions::items()['live']['label'];
				/* translators: %s: label of the permission to rewrite published posts. */
				$sentences[] = str_replace( '%', '%%', sprintf( __( 'Published synced patterns cannot be rewritten until "%s" is also entrusted.', 'vk-ai-connector-core' ), $live_label ) );
			}
		}
		if ( \VektorInc\AiConnectorCore\Permissions\AiPermissions::allows( get_current_user_id(), 'term_delete' ) ) {
			$sentences[] = __( 'Deleting terms such as categories and tags cannot be undone.', 'vk-ai-connector-core' );
		}
		if ( \VektorInc\AiConnectorCore\Permissions\AiPermissions::allows( get_current_user_id(), 'reset_template' ) || \VektorInc\AiConnectorCore\Permissions\AiPermissions::allows( get_current_user_id(), 'reset_template_part' ) ) {
			$sentences[] = __( 'Resetting templates or template parts permanently deletes customizations and revision history and cannot be undone.', 'vk-ai-connector-core' );
		}
		if ( \VektorInc\AiConnectorCore\Permissions\AiPermissions::allows( get_current_user_id(), 'update_block_widget' ) ) {
			$sentences[] = __( 'Rewriting block widgets cannot be undone.', 'vk-ai-connector-core' );
		}
		if ( \VektorInc\AiConnectorCore\Permissions\AiPermissions::allows( get_current_user_id(), 'delete_widget' ) ) {
			$sentences[] = __( 'Widgets removed by the AI are kept in Inactive Widgets and can be restored.', 'vk-ai-connector-core' );
		}
		$sentences[] = __( 'It cannot permanently delete posts or images.', 'vk-ai-connector-core' );
		$sentences[] = __( 'You can disconnect it at any time from "AI Connections" on your profile screen.', 'vk-ai-connector-core' );
		$sentences[] = __( 'You can review allowed operations under "AI Connections" on your profile screen.', 'vk-ai-connector-core' );
		$sentences[] = __( 'If you do not recognize this request, choose "Deny".', 'vk-ai-connector-core' );
		return self::vk_ai_connector_core_prevent_japanese_line_breaks( self::vk_ai_connector_core_join_sentences( $sentences ) );
	}
	/**
	 * ライブラリの文言を、このプラグインの文言に差し替える.
	 *
	 * テキストドメイン mcp-oauth の文言のうち、許可画面とその前後の案内で人の目に触れるものだけを置き換える.
	 *
	 * @param string $translation 翻訳済みの文言.
	 * @param string $text        翻訳前の文言（原文）.
	 * @param string $domain      テキストドメイン.
	 * @return string 差し替えた文言。対象外ならそのまま返す.
	 * @internal
	 */
	public static function vk_ai_connector_core_filter_oauth_text( $translation, $text, $domain ) {
		// ライブラリ以外の文言には触らない.
		if ( 'mcp-oauth' !== $domain ) {
			return $translation;
		}

		switch ( $text ) {
			case '%1$s is requesting access to the MCP tools of %2$s on your behalf. If you approve this request, an application password (%3$s) will be created for your user and securely shared with %1$s. %1$s will then inherit your user\'s permissions on this website. You can revoke this access at any time by revoking the application password.':
				return self::vk_ai_connector_core_get_consent_text();
			case 'Authorize Access':
				return __( 'Authorize Access', 'vk-ai-connector-core' );
			case 'Authorize access to your site?':
				return __( 'Allow this AI to connect to your site?', 'vk-ai-connector-core' );
			case 'Verified publisher: %s':
				/* translators: %s: publisher name */
				return __( 'Verified publisher: %s', 'vk-ai-connector-core' );
			case 'Allow':
				return __( 'Allow', 'vk-ai-connector-core' );
			case 'Deny':
				return __( 'Deny', 'vk-ai-connector-core' );
			case 'OAuth Error':
				return __( 'Connection error', 'vk-ai-connector-core' );
			case 'You must be logged in to authorise an MCP session.':
				return __( 'You must be logged in to connect an AI.', 'vk-ai-connector-core' );
			case 'Your session has expired. Please restart the authorization flow.':
			case 'Invalid or expired state. Please restart the authorization flow.':
				return __( 'This request has expired. Please start connecting again from the AI.', 'vk-ai-connector-core' );
			case 'Unknown OAuth client.':
			case 'This OAuth client is not a verified publisher.':
				return __( 'This AI cannot be connected because it could not be verified.', 'vk-ai-connector-core' );
		}

		return $translation;
	}
}
