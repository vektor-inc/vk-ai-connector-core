/* Node.js の標準テストで、本体の版・タイトル・印の組み合わせを検証する。 */
const {test} = require('node:test');
const assert = require('node:assert/strict');
const vm = require('node:vm');
const fs = require('node:fs');

test('画像の由来の解除と、旧版・新版の読み上げ名', () => {
	for (const modern of [false, true]) {
		const extend = function (methods) {function View() {} View.prototype = methods; View.extend = extend; return View;};
		const Base = extend({render() {return this;}});
		const Tile = extend({render() {if (modern) this.$el.attr('aria-label', this.getAriaLabel()); return this;}});
		if (modern) Tile.prototype.getAriaLabel = function () {return this.model.get('title') || '(no title)';};
		function Manage() {}
		const view = {Attachment: {Library: Tile, Details: {TwoColumn: Base}}, AttachmentFilters: Base, AttachmentsBrowser: Base, MediaFrame: {Manage}};
		const context = {wp: {media: {view}, i18n: {__: value => value}}, vkAiImageSource: {label: 'AI 生成'}, jQuery: () => ({text() {return this;}})};
		vm.runInNewContext(fs.readFileSync('assets/js/ai-generated.js', 'utf8'), context);
		for (const title of ['画像', '']) for (const marked of [false, true]) for (const manage of [false, true]) {
			const tile = new view.Attachment.Library();
			let label = title || '(no title)';
			tile.model = {get: key => ({title, vkAiGenerated: marked})[key]};
			tile.controller = manage ? new Manage() : {};
			tile.$el = {attr: (key, value) => {label = value;}};
			tile.$ = () => ({append() {}});
			tile.render(); tile.render();
			assert.equal(label, (title || '(no title)') + (marked && manage ? ' AI 生成' : ''));
		}
		// ツールバーに渡すフィルターの解除値は null でなければならない。
		let filter;
		Base.extend = methods => {filter = methods; return function () {};};
		vm.runInNewContext(fs.readFileSync('assets/js/ai-generated.js', 'utf8'), context);
		filter.createFilters();
		assert.equal(filter.filters.all.props.vk_ai_source, null);
		assert.equal(filter.filters.ai.props.vk_ai_source, 'ai');
	}
});
