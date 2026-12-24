<?php
/**
 * AI 生成画像の印。
 *
 * @package vk-ai-connector-core
 */

namespace VektorInc\AiConnectorCore\Media;

/** 画像の由来の判定。 */
class AiGenerated {
	const META_KEY = '_vk_ai_connector_core_ai_generated';

	/**
	 * 印の有無を返す。
	 *
	 * @param int $id 添付 ID.
	 * @return bool 印の有無。
	 */
	public static function is_marked( $id ) {
		return wp_attachment_is_image( $id ) && '1' === get_post_meta( $id, self::META_KEY, true );
	}
}
