(function ($) {
	'use strict';
	$(function () {
		// 標準のファイル情報を描画した後で、由来を所定の位置へ置く。
		$('.vk-ai-source-list').each(function () {
			$(this).insertBefore($(this).closest('td, th').find('.filename').first());
		});
		$('.vk-ai-source-edit').appendTo('#misc-publishing-actions');
	});
})(jQuery);
