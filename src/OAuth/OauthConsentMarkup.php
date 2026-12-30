<?php
/**
 * 許可画面の内容を、見出しと箇条書きのある HTML にする.
 *
 * @package vk-ai-connector-core
 */

namespace VektorInc\AiConnectorCore\OAuth;

use VektorInc\AiConnectorCore\Core;

/**
 * 内部用の機能クラス。
 *
 * @internal
 */
class OauthConsentMarkup {
	/**
	 * 許可画面の説明文の場所に出す HTML を、printf の書式として返す.
	 *
	 * ライブラリの画面の <p> の中に出力されるため、先頭でその段落を閉じ、末尾でもう一度段落を開く.
	 * %1$s（AI の名前）と %2$s（サイトの名前）以外の % は %% にする.
	 *
	 * @param array $content OauthConsentText::vk_ai_connector_core_get_consent_content() の返り値.
	 * @return string HTML の書式.
	 * @internal
	 */
	public static function vk_ai_connector_core_render( $content ) {
		// 依頼の確認.
		$html = OauthConsentText::vk_ai_connector_core_join_sentences(
			array( esc_html( $content['request'] ), self::escape( $content['deny_hint'] ) )
		) . '</p>' . self::style();

		// できること。読み取りを最初の分類にする.
		$groups = self::group_items( $content['allowed'] );
		array_unshift(
			$groups,
			array(
				'label' => __( 'Reading', 'vk-ai-connector-core' ),
				'items' => array(
					array(
						'label' => $content['read'],
						'note'  => '',
					),
				),
			)
		);
		$body = '<p>' . esc_html( $content['lead'] ) . '</p>' . self::render_groups( $groups );
		if ( '' !== $content['future'] ) {
			$body .= '<p class="after-groups">' . self::escape( $content['future'] ) . '</p>';
		}
		$html .= self::section( __( 'What it can do', 'vk-ai-connector-core' ), $body );

		// 任せていない操作。「すべて任せる」では、オンにするまで任せないことも伝える.
		if ( $content['denied'] ) {
			$body = '';
			if ( '' !== $content['future'] ) {
				$body .= '<p>' . self::escape( __( 'The following operations remain unavailable until you enable them.', 'vk-ai-connector-core' ) ) . '</p>';
			}
			$body .= self::render_groups( self::group_items( $content['denied'] ) );
			$html .= self::section( __( 'Operations not entrusted', 'vk-ai-connector-core' ), $body );
		}

		// できないこと.
		$html .= self::section( __( 'What it cannot do', 'vk-ai-connector-core' ), '<p>' . self::escape( $content['cannot'] ) . '</p>' );

		// 元に戻せない操作。他のプラグインの操作は判別できないため、補足がある場合は参照先を案内する.
		if ( $content['irreversible'] ) {
			$body = self::render_list( $content['irreversible'] );
			foreach ( $content['allowed'] as $item ) {
				if ( $item['external'] && '' !== $item['note'] ) {
					$body .= '<p>' . self::escape( __( 'Notes on operations added by other plugins are shown under each operation in "What it can do".', 'vk-ai-connector-core' ) ) . '</p>';
					break;
				}
			}
			$html .= self::section( __( 'Operations that cannot be undone', 'vk-ai-connector-core' ), $body, ' consent-warning' );
		}

		// あとから変えるとき.
		$body  = '<p>' . str_replace( '{profile}', self::profile_reference( $content['profile'] ), self::escape( OauthConsentText::vk_ai_connector_core_fill_placeholder( $content['later'], '{profile}' ) ) ) . '</p>';
		$html .= self::section( __( 'To change this later', 'vk-ai-connector-core' ), $body );

		return $html . '<p class="consent-end">';
	}

	/**
	 * プロフィール画面の「AI との接続」を指す部分を、printf の書式として返す.
	 *
	 * ログイン中のユーザーに接続が無いと、リンク先の欄が出ないため、文字だけにする.
	 *
	 * @param string $label 欄の呼び名.
	 * @return string 接続があればリンク、無ければ文字だけ.
	 */
	private static function profile_reference( $label ) {
		if ( ! OauthConnections::vk_ai_connector_core_has_connections( get_current_user_id() ) ) {
			return self::escape( $label );
		}
		$link  = '<a class="link" href="' . str_replace( '%', '%%', esc_url( admin_url( 'profile.php#vk-ai-connector-core-connections' ) ) ) . '" target="_blank" rel="noopener">';
		$link .= OauthConsentText::vk_ai_connector_core_join_sentences(
			array( self::escape( $label ), self::escape( __( '(opens in a new tab)', 'vk-ai-connector-core' ) ) )
		);
		return $link . '</a>';
	}

	/**
	 * 画面に出す文字列をエスケープし、printf の書式の中で文字のまま出るようにする.
	 *
	 * @param string $text 文字列.
	 * @return string エスケープした文字列.
	 */
	private static function escape( $text ) {
		return str_replace( '%', '%%', esc_html( $text ) );
	}

	/**
	 * 許可画面に追加する CSS を style 要素にする.
	 *
	 * ライブラリの画面には CSS を読み込むフックが無いため、本文の中に埋め込む.
	 *
	 * @return string style 要素。ファイルを読めなければ空文字.
	 */
	private static function style() {
		$file = Core::root_path() . 'assets/css/consent-screen.css';
		if ( ! is_readable( $file ) ) {
			return '';
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- プラグインに同梱したファイルを読むだけで、外部への通信はしない.
		return '<style>' . str_replace( '%', '%%', file_get_contents( $file ) ) . '</style>';
	}

	/**
	 * 操作項目を分類ごとにまとめる。分類のまとめ方はプロフィール画面（PermissionsProfile）とそろえる.
	 *
	 * @param array[] $items 操作項目.
	 * @return array[] 分類名（label）と項目（items）の組.
	 */
	private static function group_items( $items ) {
		$groups = array();
		foreach ( $items as $item ) {
			if ( ! isset( $groups[ $item['group'] ] ) ) {
				$groups[ $item['group'] ] = array(
					'label' => $item['group_label'],
					'items' => array(),
				);
			}
			$groups[ $item['group'] ]['items'][] = $item;
		}
		return array_values( $groups );
	}

	/**
	 * 分類の見出しと項目の一覧を並べる.
	 *
	 * @param array[] $groups 分類名（label）と項目（items）の組.
	 * @return string HTML.
	 */
	private static function render_groups( $groups ) {
		$html = '';
		foreach ( $groups as $group ) {
			$html .= '<div class="group"><h3>' . self::escape( $group['label'] ) . '</h3>' . self::render_list( $group['items'] ) . '</div>';
		}
		return '<div class="groups">' . $html . '</div>';
	}

	/**
	 * 項目名と、あればその下の補足を箇条書きにする.
	 *
	 * @param array[] $items label と note を持つ項目.
	 * @return string HTML.
	 */
	private static function render_list( $items ) {
		$html = '';
		foreach ( $items as $item ) {
			$note  = '' !== $item['note'] ? '<span class="item-note">' . self::escape( $item['note'] ) . '</span>' : '';
			$html .= '<li>' . self::escape( $item['label'] ) . $note . '</li>';
		}
		return '<ul>' . $html . '</ul>';
	}

	/**
	 * 見出しを持つ節にする.
	 *
	 * @param string $heading   見出し（エスケープ前）.
	 * @param string $body      本文の HTML.
	 * @param string $css_class 追加するクラス（先頭に半角スペースを含める）.
	 * @return string HTML.
	 */
	private static function section( $heading, $body, $css_class = '' ) {
		return '<section class="consent-section' . $css_class . '"><h2>' . self::escape( $heading ) . '</h2>' . $body . '</section>';
	}
}
