<?php
/**
 * パターン（wp_block）を参照している箇所があるかを調べる.
 *
 * @package vk-ai-connector-core
 */

namespace VektorInc\AiConnectorCore\Content;

/**
 * 内部用の機能クラス。
 *
 * @internal
 */
class PatternReferences {
	/**
	 * 投稿本文を一度に読み込む件数.
	 */
	private const BATCH = 100;

	/**
	 * パターンを直接参照している wp:block ブロックがあるかを返す.
	 *
	 * ブロックウィジェット、リビジョン以外の投稿本文、テーマのテンプレートとテンプレートパーツを調べる。
	 * 調べられない場合は、参照があるものとして扱う.
	 *
	 * @param int $pattern_id パターンの ID.
	 * @return bool 参照がある、または確かめられないなら true.
	 */
	public static function exists( $pattern_id ) {
		$pattern_id = (int) $pattern_id;
		return self::in_widgets( $pattern_id ) || self::in_posts( $pattern_id ) || self::in_templates( $pattern_id );
	}

	/**
	 * ブロックウィジェットに参照があるかを返す.
	 *
	 * @param int $pattern_id パターンの ID.
	 * @return bool 参照がある、または保存値が想定外の形なら true.
	 */
	private static function in_widgets( $pattern_id ) {
		$widgets = get_option( 'widget_block', array() );
		if ( ! is_array( $widgets ) ) {
			return true;
		}
		foreach ( $widgets as $key => $widget ) {
			// ウィジェットの本体ではない、保存形式の目印.
			if ( '_multiwidget' === $key ) {
				continue;
			}
			if ( ! is_array( $widget ) || ( isset( $widget['content'] ) && ! is_string( $widget['content'] ) ) ) {
				return true;
			}
			if ( isset( $widget['content'] ) && self::content_references( $widget['content'], $pattern_id ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * リビジョン以外の投稿本文に参照があるかを返す。パターン自身の本文は除く.
	 *
	 * @param int $pattern_id パターンの ID.
	 * @return bool 参照がある、または読み取りに失敗したら true.
	 */
	private static function in_posts( $pattern_id ) {
		global $wpdb;
		$last_id = 0;
		do {
			// 本文にブロック名を含む投稿だけを、ID 順に少しずつ読む.
			$rows = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- 全投稿タイプの本文を最新の状態で調べる.
				$wpdb->prepare(
					"SELECT ID, post_content FROM {$wpdb->posts} WHERE post_type <> 'revision' AND ID > %d AND ID <> %d AND ( post_content LIKE %s OR post_content LIKE %s ) ORDER BY ID ASC LIMIT %d",
					$last_id,
					$pattern_id,
					'%' . $wpdb->esc_like( 'wp:block' ) . '%',
					'%' . $wpdb->esc_like( 'wp:core/block' ) . '%',
					self::BATCH
				)
			);
			if ( '' !== $wpdb->last_error ) {
				return true;
			}
			$fetched = count( $rows );
			foreach ( $rows as $row ) {
				if ( self::content_references( $row->post_content, $pattern_id ) ) {
					return true;
				}
				$last_id = (int) $row->ID;
			}
		} while ( self::BATCH === $fetched );
		return false;
	}

	/**
	 * テンプレートとテンプレートパーツ（テーマファイルのものを含む）に参照があるかを返す.
	 *
	 * @param int $pattern_id パターンの ID.
	 * @return bool 参照があれば true.
	 */
	private static function in_templates( $pattern_id ) {
		foreach ( array( 'wp_template', 'wp_template_part' ) as $type ) {
			foreach ( get_block_templates( array(), $type ) as $template ) {
				if ( self::content_references( (string) $template->content, $pattern_id ) ) {
					return true;
				}
			}
		}
		return false;
	}

	/**
	 * 本文の中に、指定したパターンを参照する wp:block ブロックがあるかを返す.
	 *
	 * 属性 ref の解釈は、本体の描画（render_block_core_block）と同じく get_post() に任せる.
	 *
	 * @param string $content    ブロックエディタの保存形式の本文.
	 * @param int    $pattern_id パターンの ID.
	 * @return bool 参照があれば true.
	 */
	public static function content_references( $content, $pattern_id ) {
		$blocks = parse_blocks( $content );
		while ( $blocks ) {
			$block = array_pop( $blocks );
			if ( 'core/block' === $block['blockName'] && ! empty( $block['attrs']['ref'] ) ) {
				$target = get_post( $block['attrs']['ref'] );
				if ( $target && (int) $target->ID === (int) $pattern_id ) {
					return true;
				}
			}
			foreach ( $block['innerBlocks'] as $inner_block ) {
				$blocks[] = $inner_block;
			}
		}
		return false;
	}
}
