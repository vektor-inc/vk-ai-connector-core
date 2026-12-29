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
	 * これから HTML に差し替える説明文。content は内容、text は 1 段落の文.
	 *
	 * @var array|null
	 */
	private static $consent;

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
	 * 翻訳した書式のうち、指定した差し込み先と %% だけを残し、ほかの % は文字として扱う.
	 *
	 * 翻訳の書式が壊れていると、printf が例外を出して許可画面が途中で止まるため、書式として使う前に通す.
	 *
	 * @param string   $format       翻訳した書式.
	 * @param string[] $placeholders 残す差し込み先と、置き換え後の書き方の組.
	 * @return string printf に渡せる書式.
	 * @internal
	 */
	public static function vk_ai_connector_core_keep_placeholders( $format, $placeholders ) {
		// strtr は長い並びから一致させるため、単独の % は最後に扱われる.
		return strtr(
			$format,
			$placeholders + array(
				'%%' => '%%',
				'%'  => '%%',
			)
		);
	}

	/**
	 * 翻訳した文の差し込み先（%s と %1$s）を、値に置き換える.
	 *
	 * 翻訳の書式が壊れていると例外が出るため、sprintf は使わない。置き換えた値の中の % は解釈しない.
	 *
	 * @param string $format 翻訳した文.
	 * @param string $value  差し込む値.
	 * @return string 値を差し込んだ文.
	 * @internal
	 */
	public static function vk_ai_connector_core_fill_placeholder( $format, $value ) {
		return strtr(
			$format,
			array(
				'%%'   => '%',
				'%1$s' => $value,
				'%s'   => $value,
			)
		);
	}

	/**
	 * いま実行中の翻訳やエスケープが、ライブラリの許可画面からの esc_html__() のものかを調べる.
	 *
	 * 画面ファイルの場所は、実際に読み込まれたライブラリから求める（別のプラグインに同梱された版が使われることがあるため）.
	 *
	 * @param string $function_name esc_html__() の中で呼ばれる関数名（translate か esc_html）.
	 * @return bool 許可画面の画面ファイルが直接呼んだ esc_html__() の中なら true。判定できなければ false.
	 */
	private static function vk_ai_connector_core_is_called_from_consent_screen( $function_name ) {
		if ( ! class_exists( \WPMedia\MCP\OAuth\Views\Render::class ) ) {
			return false;
		}
		$library  = new \ReflectionClass( \WPMedia\MCP\OAuth\Views\Render::class );
		$template = wp_normalize_path( dirname( $library->getFileName() ) . '/templates/consent-screen.php' );

		// いちばん内側の $function_name の呼び出し元が、画面ファイルから呼ばれた esc_html__() かを確かめる.
		// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_debug_backtrace -- 呼び出し元の確認にだけ使う.
		$frames = debug_backtrace( DEBUG_BACKTRACE_IGNORE_ARGS, 10 );
		foreach ( $frames as $index => $frame ) {
			if ( $function_name !== $frame['function'] || isset( $frame['class'] ) ) {
				continue;
			}
			$caller = $frames[ $index + 1 ] ?? array();
			return 'esc_html__' === ( $caller['function'] ?? '' ) && wp_normalize_path( $caller['file'] ?? '' ) === $template;
		}
		return false;
	}

	/**
	 * 許可画面の説明文を 1 段落で返す.
	 *
	 * 許可を求めている AI の名前（%1$s）とサイトの名前（%2$s）を差し込む書式として返す.
	 * 見出しと箇条書きの画面（vk_ai_connector_core_filter_consent_html）を組み立てられないときも、この文が表示される.
	 *
	 * @return string 許可画面の説明文の書式.
	 * @internal
	 */
	public static function vk_ai_connector_core_get_consent_text() {
		return self::vk_ai_connector_core_format_paragraph( self::vk_ai_connector_core_get_consent_content() );
	}

	/**
	 * 許可画面に出す内容を、表示の形を決めずに組み立てる.
	 *
	 * 文と項目名はエスケープしていない。request と lead は、AI の名前などを差し込む書式.
	 *
	 * @return array 許可画面の内容.
	 * @internal
	 */
	public static function vk_ai_connector_core_get_consent_content() {
		$user_id  = get_current_user_id();
		$settings = \VektorInc\AiConnectorCore\Permissions\AiPermissions::get( $user_id );
		$items    = \VektorInc\AiConnectorCore\Permissions\AiPermissions::items();

		// 操作項目を、任せているものと任せていないものに分ける.
		$allowed = array();
		$denied  = array();
		foreach ( $items as $key => $item ) {
			$entry = array(
				'key'         => $key,
				'group'       => $item['group'],
				'group_label' => $item['group_label'],
				'label'       => $item['label'],
				'note'        => '',
				// 他のプラグインの項目のキーは、必ず「/」を含む.
				'external'    => false !== strpos( $key, '/' ),
			);
			// 許可画面では、分類の見出しがなくても対象が分かる文言にする.
			if ( 'term_write' === $key ) {
				$entry['label'] = __( 'Create or edit terms such as categories and tags', 'vk-ai-connector-core' );
			} elseif ( 'term_delete' === $key ) {
				$entry['label'] = __( 'Delete terms such as categories and tags', 'vk-ai-connector-core' );
			} elseif ( 'update_pattern' === $key ) {
				$entry['label'] = __( 'Rewrite patterns (reusable groups of blocks used on multiple pages)', 'vk-ai-connector-core' );
			}

			if ( ! \VektorInc\AiConnectorCore\Permissions\AiPermissions::allows( $user_id, $key ) ) {
				$entry['explicit'] = 'all' === $settings['mode'] && $item['default_denied'];
				$denied[]          = $entry;
				continue;
			}

			// 項目の下に出す補足を決める。同期パターンの注意は、公開中の記事の書き換えも任せているかで出し分ける.
			if ( $entry['external'] ) {
				$entry['note'] = $item['note'];
			} elseif ( 'update_pattern' === $key ) {
				if ( \VektorInc\AiConnectorCore\Permissions\AiPermissions::allows( $user_id, 'live' ) ) {
					$entry['note'] = __( 'Rewriting a synced pattern immediately changes every page that uses it.', 'vk-ai-connector-core' );
				} else {
					/* translators: %s: label of the permission to rewrite published posts. */
					$entry['note'] = self::vk_ai_connector_core_fill_placeholder( __( 'Published synced patterns cannot be rewritten until "%s" is also entrusted.', 'vk-ai-connector-core' ), $items['live']['label'] );
				}
			} elseif ( 'delete_widget' === $key ) {
				$entry['note'] = __( 'Widgets removed by the AI are kept in Inactive Widgets and can be restored.', 'vk-ai-connector-core' );
			}
			$allowed[] = $entry;
		}

		// 元に戻せない操作は、任せているものだけを並べる.
		$labels       = array_column( $allowed, 'label', 'key' );
		$irreversible = array();
		if ( isset( $labels['term_delete'] ) ) {
			$irreversible[] = array(
				'label'    => $labels['term_delete'],
				'note'     => '',
				'sentence' => __( 'Deleting terms such as categories and tags cannot be undone.', 'vk-ai-connector-core' ),
			);
		}
		$reset_labels = array_intersect_key(
			$labels,
			array(
				'reset_template'      => true,
				'reset_template_part' => true,
			)
		);
		if ( $reset_labels ) {
			$irreversible[] = array(
				'label'    => implode( __( ', ', 'vk-ai-connector-core' ), $reset_labels ),
				'note'     => __( 'Customizations and revision history are deleted and the theme file content is restored.', 'vk-ai-connector-core' ),
				'sentence' => __( 'Resetting templates or template parts permanently deletes customizations and revision history and cannot be undone.', 'vk-ai-connector-core' ),
			);
		}
		if ( isset( $labels['update_block_widget'] ) ) {
			$irreversible[] = array(
				'label'    => $labels['update_block_widget'],
				'note'     => __( 'There is no revision history, so the previous content is not kept.', 'vk-ai-connector-core' ),
				'sentence' => __( 'Rewriting block widgets cannot be undone.', 'vk-ai-connector-core' ),
			);
		}

		return array(
			'request'      => self::vk_ai_connector_core_keep_placeholders(
				/* translators: 1: AI name, 2: site name. */
				__( '%1$s is asking to connect to %2$s on your behalf.', 'vk-ai-connector-core' ),
				array(
					'%1$s' => '%1$s',
					'%2$s' => '%2$s',
				)
			),
			'deny_hint'    => __( 'If you do not recognize this request, choose "Deny".', 'vk-ai-connector-core' ),
			'lead'         => self::vk_ai_connector_core_keep_placeholders(
				/* translators: %1$s: AI name. */
				__( 'If you choose "Allow", %1$s can do the following, within the permissions of your user.', 'vk-ai-connector-core' ),
				array( '%1$s' => '%1$s' )
			),
			'read'         => __( 'Read posts and patterns (including drafts) and site information', 'vk-ai-connector-core' ),
			'allowed'      => $allowed,
			'future'       => 'all' === $settings['mode'] ? __( 'Future AI operations will also be allowed.', 'vk-ai-connector-core' ) : '',
			'denied'       => $denied,
			'cannot'       => __( 'It cannot permanently delete posts or images.', 'vk-ai-connector-core' ),
			'irreversible' => $irreversible,
			/* translators: %s: name of the "AI Connections" section of the profile screen. */
			'later'        => __( 'You can change the entrusted operations or disconnect at any time under %s.', 'vk-ai-connector-core' ),
			'profile'      => __( '"AI Connections" on your profile screen', 'vk-ai-connector-core' ),
		);
	}

	/**
	 * 許可画面の内容を、1 段落の書式にする.
	 *
	 * @param array $content vk_ai_connector_core_get_consent_content() の返り値.
	 * @return string 許可画面の説明文の書式.
	 */
	private static function vk_ai_connector_core_format_paragraph( $content ) {
		$separator = __( ', ', 'vk-ai-connector-core' );

		// できること.
		$allowed = array_merge( array( $content['read'] ), array_column( $content['allowed'], 'label' ) );
		/* translators: %s: localized list of allowed operations. */
		$sentences = array( self::vk_ai_connector_core_fill_placeholder( _x( '%s.', 'list of allowed operations', 'vk-ai-connector-core' ), implode( $separator, $allowed ) ) );
		if ( '' !== $content['future'] ) {
			$sentences[] = $content['future'];
		}
		// 他のプラグインの補足は、文の終わり方がそろわないため 1 段落には入れない.
		foreach ( $content['allowed'] as $item ) {
			if ( ! $item['external'] && '' !== $item['note'] ) {
				$sentences[] = $item['note'];
			}
		}

		// 任せていない操作.
		$denied   = array();
		$explicit = array();
		foreach ( $content['denied'] as $item ) {
			if ( $item['explicit'] ) {
				$explicit[] = $item['label'];
			} else {
				$denied[] = $item['label'];
			}
		}
		if ( $denied ) {
			/* translators: %s: localized list of operations not entrusted. */
			$sentences[] = self::vk_ai_connector_core_fill_placeholder( __( 'The following operations are not entrusted: %s.', 'vk-ai-connector-core' ), implode( $separator, $denied ) );
		}
		if ( $explicit ) {
			/* translators: %s: operations requiring explicit permission. */
			$sentences[] = self::vk_ai_connector_core_fill_placeholder( __( 'The following operations remain unavailable until enabled under AI Connections on your profile: %s.', 'vk-ai-connector-core' ), implode( $separator, $explicit ) );
		}

		// できないこと、元に戻せない操作、あとから変えるとき.
		$sentences[] = $content['cannot'];
		$sentences   = array_merge( $sentences, array_column( $content['irreversible'], 'sentence' ) );
		$sentences[] = self::vk_ai_connector_core_fill_placeholder( $content['later'], $content['profile'] );

		// 全体が書式として使われるため、差し込み先を持つ 2 文以外の % は文字として扱う.
		$escape = static function ( $sentence ) {
			return str_replace( '%', '%%', $sentence );
		};
		return self::vk_ai_connector_core_prevent_japanese_line_breaks(
			self::vk_ai_connector_core_join_sentences(
				array_merge(
					array( $content['request'], $escape( $content['deny_hint'] ), $content['lead'] ),
					array_map( $escape, $sentences )
				)
			)
		);
	}

	/**
	 * 許可画面の説明文がエスケープされる 1 回だけ、見出しと箇条書きのある HTML に差し替える.
	 *
	 * ライブラリの画面は説明文を esc_html__() で出力するため、その中の esc_html() のフィルターで差し替える.
	 * 対象は許可画面の説明文の出力だけで、このプラグインの説明文と完全に一致しない文字列には手を加えない.
	 *
	 * @param string $safe_text エスケープ済みの文字列.
	 * @param string $text      エスケープ前の文字列.
	 * @return string 許可画面の説明文なら HTML の書式。それ以外と、組み立てに失敗したときは $safe_text のまま.
	 * @internal
	 */
	public static function vk_ai_connector_core_filter_consent_html( $safe_text, $text ) {
		if ( null === self::$consent || ! self::vk_ai_connector_core_is_called_from_consent_screen( 'esc_html' ) ) {
			return $safe_text;
		}

		// 説明文の出力は 1 回なので、一致してもしなくても外す。組み立て中の esc_html() に影響しないように、先に外す.
		$consent       = self::$consent;
		self::$consent = null;
		remove_filter( 'esc_html', array( self::class, 'vk_ai_connector_core_filter_consent_html' ), 10 );
		if ( $text !== $consent['text'] ) {
			return $safe_text;
		}

		// ライブラリは返り値を printf の書式に使うため、壊れた書式で画面が止まらないように先に試す.
		try {
			$html = OauthConsentMarkup::vk_ai_connector_core_render( $consent['content'] );
			if ( false === sprintf( $html, '', '', '' ) ) {
				return $safe_text;
			}
		} catch ( \Throwable $error ) {
			// 許可・拒否の操作を残すことを優先し、1 段落の文を表示する.
			return $safe_text;
		}
		return $html;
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
				$content   = self::vk_ai_connector_core_get_consent_content();
				$paragraph = self::vk_ai_connector_core_format_paragraph( $content );

				// 許可画面はこの直後にこの文をエスケープするので、そのときに HTML へ差し替える.
				if ( self::vk_ai_connector_core_is_called_from_consent_screen( 'translate' ) ) {
					self::$consent = array(
						'content' => $content,
						'text'    => $paragraph,
					);
					add_filter( 'esc_html', array( self::class, 'vk_ai_connector_core_filter_consent_html' ), 10, 2 );
				}
				return $paragraph;
			case 'Authorize Access':
				return __( 'Authorize Access', 'vk-ai-connector-core' );
			case 'Authorize access to your site?':
				return __( 'Allow this AI to connect to your site?', 'vk-ai-connector-core' );
			case 'Verified publisher: %s':
				// 画面は printf の書式に使い、値は 1 つだけなので、番号付きの差し込み先にそろえる.
				return self::vk_ai_connector_core_keep_placeholders(
					/* translators: %s: publisher name */
					__( 'Verified publisher: %s', 'vk-ai-connector-core' ),
					array(
						'%s'   => '%1$s',
						'%1$s' => '%1$s',
					)
				);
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
