/* global wp, vkAiImageSource */
(function ($) {
	'use strict';
	var text = vkAiImageSource;
	// ライブラリのタイルだけを拡張し、画像選択モーダルには適用しない。
	var Tile = wp.media.view.Attachment.Library;
	wp.media.view.Attachment.Library = Tile.extend({
		getAriaLabel: function () {
			var label = Tile.prototype.getAriaLabel.apply(this, arguments);
			// 本体が画面にも使う名前を、読み上げ用の印を足す前に保存する。
			if (this.controller instanceof wp.media.view.MediaFrame.Manage && this.model.get('vkAiGenerated')) {
				if (this.$el) {
					this.$el.attr('data-vk-ai-source-name', label);
				}
				return label + ' ' + text.label;
			}
			if (this.$el) {
				this.$el.removeAttr('data-vk-ai-source-name');
			}
			return label;
		},
		render: function () {
			Tile.prototype.render.apply(this, arguments);
			// 初回の名前取得は要素作成前にも呼ばれるため、描画後に属性を同期する。
			if (Tile.prototype.getAriaLabel) {
				this.getAriaLabel();
			}
			if (this.controller instanceof wp.media.view.MediaFrame.Manage && this.model.get('vkAiGenerated')) {
				// 7.2 未満では本体が読み上げ名を更新しないため、毎回タイトルから作る。
				if (!Tile.prototype.getAriaLabel) {
					this.$el.attr('aria-label', (this.model.get('title') || wp.i18n.__('(no title)')) + ' ' + text.label);
				}
				this.$('.attachment-preview').append($('<span class="vk-ai-source-badge" aria-hidden="true">').text(text.label));
			}
			return this;
		}
	});
	var Details = wp.media.view.Attachment.Details.TwoColumn;
	wp.media.view.Attachment.Details.TwoColumn = Details.extend({
		render: function () {
			Details.prototype.render.apply(this, arguments);
			if (this.model.get('vkAiGenerated')) {
				this.$('.attachment-info .details').append($('<div class="vk-ai-source-description">').text(text.description));
			}
			return this;
		}
	});
	var SourceFilter = wp.media.view.AttachmentFilters.extend({
		id: 'vk-ai-source-grid',
		createFilters: function () {
			this.filters = {
				all: {text: text.all, props: {vk_ai_source: null}, priority: 10},
				ai: {text: text.label, props: {vk_ai_source: 'ai'}, priority: 20}
			};
		},
		render: function () {
			wp.media.view.AttachmentFilters.prototype.render.apply(this, arguments);
			this.$el.attr('aria-label', text.filter);
			return this;
		}
	});
	var Browser = wp.media.view.AttachmentsBrowser;
	wp.media.view.AttachmentsBrowser = Browser.extend({
		createToolbar: function () {
			Browser.prototype.createToolbar.apply(this, arguments);
			if (this.controller instanceof wp.media.view.MediaFrame.Manage) {
				this.toolbar.set('vk-ai-source-label', new wp.media.view.Label({className: 'screen-reader-text', value: text.filter, attributes: {'for': 'vk-ai-source-grid'}, priority: -73}).render());
				this.toolbar.set('vk-ai-source', new SourceFilter({controller: this.controller, model: this.collection.props, priority: -72}).render());
			}
		}
	});
})(jQuery);
