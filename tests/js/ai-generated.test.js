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
			tile.$el = {attr: (key, value) => {if (key === 'aria-label') label = value;}, removeAttr() {}};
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

// issue #68 R1: 画面用の名前は読み上げ用の印と分け、再描画のたびに更新する。
test('新版だけ元の名前を保持し、タイトル保存・アップロード終了・再描画でも重複しない', () => {
	for (const modern of [false, true]) {
		const extend = function (methods) {function View() {} View.prototype = methods; View.extend = extend; return View;};
		const Base = extend({render() {return this;}});
		const Tile = extend({render() {if (modern) this.$el.attr('aria-label', this.getAriaLabel()); return this;}});
		if (modern) Tile.prototype.getAriaLabel = function () {return this.model.get('title') || (this.model.get('uploading') ? 'uploading…' : '(no title)');};
		function Manage() {}
		const view = {Attachment: {Library: Tile, Details: {TwoColumn: Base}}, AttachmentFilters: Base, AttachmentsBrowser: Base, MediaFrame: {Manage}};
		vm.runInNewContext(fs.readFileSync('assets/js/ai-generated.js', 'utf8'), {wp: {media: {view}, i18n: {__: value => value}}, vkAiImageSource: {label: 'AI 生成'}, jQuery: () => ({text() {return this;}})});
		const tile = new view.Attachment.Library();
		const attrs = {};
		let state;
		tile.model = {get: key => state[key]};
		tile.controller = new Manage();
		state = {title: '初期名', vkAiGenerated: true};
		if (modern) assert.equal(tile.getAriaLabel(), '初期名 AI 生成');
		tile.$el = {attr: (key, value) => {attrs[key] = value;}, removeAttr: key => {delete attrs[key];}};
		tile.$ = () => ({append() {}});
		for (state of [
			{title: '', uploading: true, vkAiGenerated: true},
			{title: '', uploading: false, vkAiGenerated: true},
			{title: '長い画像の名前 & "引用" <画像>', vkAiGenerated: true},
			{title: '保存後の名前', vkAiGenerated: true}
		]) {
			const original = state.title || (modern && state.uploading ? 'uploading…' : '(no title)');
			for (let redraw = 0; redraw < 3; redraw++) {
				tile.render();
				assert.equal(attrs['data-vk-ai-source-name'], modern ? original : undefined);
				assert.equal(attrs['aria-label'], original + ' AI 生成');
				// 選択状態の更新で本体が名前を取り直しても重複しない。
				if (modern) assert.equal(tile.getAriaLabel(), original + ' AI 生成');
			}
		}
		if (modern) {
			state.vkAiGenerated = false;
			tile.render();
			assert.equal(attrs['data-vk-ai-source-name'], undefined);
			assert.equal(attrs['aria-label'], state.title);
		}
	}
});
