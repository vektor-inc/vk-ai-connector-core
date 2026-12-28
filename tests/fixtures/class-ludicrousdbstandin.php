<?php
/**
 * LudicrousDB の代わり。固定の方法は新しい名前を持ち、古い名前は非推奨。
 *
 * @package vk-ai-connector-core
 */

namespace VektorInc\AiConnectorCore\Tests;

/** 固定の呼び出しを記録する。 */
class LudicrousDbStandIn extends HyperDbStandIn {
	/**
	 * 非推奨の名前。呼ばれたら記録する。
	 *
	 * @return void
	 */
	public function send_reads_to_masters() {
		$this->calls[] = 'deprecated';
	}

	/**
	 * LudicrousDB の固定の方法。
	 *
	 * @return void
	 */
	public function send_reads_to_primaries() {
		$this->calls[] = 'send_reads_to_primaries';
	}
}
