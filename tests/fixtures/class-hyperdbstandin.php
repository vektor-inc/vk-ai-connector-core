<?php
/**
 * HyperDB のように読み取りを振り分ける DB の代わり。
 *
 * @package vk-ai-connector-core
 */

namespace VektorInc\AiConnectorCore\Tests;

/** 今の接続を引き継ぎ、書き込み先への固定の呼び出しを記録する。 */
class HyperDbStandIn extends \wpdb {
	/**
	 * 呼び出しの記録。
	 *
	 * @var string[]
	 */
	public $calls = array();

	/**
	 * 指定の wpdb の接続と状態を引き継いだものを返す。
	 *
	 * @param \wpdb $source 引き継ぐ元.
	 * @return static 代わりの DB.
	 */
	public static function from( $source ) {
		$copy = ( new \ReflectionClass( static::class ) )->newInstanceWithoutConstructor();
		foreach ( ( new \ReflectionObject( $source ) )->getProperties() as $property ) {
			$property->setAccessible( true );
			// 取得結果は共有すると、片方の解放でもう片方が壊れる.
			$property->setValue( $copy, 'result' === $property->getName() ? null : $property->getValue( $source ) );
		}
		return $copy;
	}

	/**
	 * HyperDB の固定の方法。
	 *
	 * @return void
	 */
	public function send_reads_to_masters() {
		$this->calls[] = 'send_reads_to_masters';
	}
}
