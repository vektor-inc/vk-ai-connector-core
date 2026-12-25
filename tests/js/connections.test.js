const {test} = require('node:test');
const assert = require('node:assert/strict');
const vm = require('node:vm');
const fs = require('node:fs');

test('メモの IME・Enter・キャンセル・保存後の確認文更新', async () => {
	const element = () => ({hidden: false, textContent: '', value: '', dataset: {}, handlers: {}, addEventListener(event, fn) {this.handlers[event] = fn;}, setAttribute(key, value) {this[key] = value;}, focus() {}, select() {this.selected = true;}});
	const edit = element(), editor = element(), input = element(), save = element(), cancel = element(), text = element(), status = element(), alert = element(), confirm = element(), revoke = element();
	editor.hidden = true;
	edit.dataset = {add: 'Add', edit: 'Edit', addLabel: 'Add note', editLabel: 'Edit note'};
	status.dataset = {saved: 'Saved', failed: 'Failed'};
	const nodes = {'.vk-ai-note-edit': edit, '.vk-ai-note-editor': editor, '.vk-ai-note-save': save, '.vk-ai-note-cancel': cancel, '.vk-ai-note-text': text, '.vk-ai-note-status': status, '.vk-ai-note-error': alert};
	editor.querySelector = () => input;
	const box = {dataset: {}, querySelector: selector => nodes[selector], closest: () => ({querySelector: selector => selector === '[data-confirm]' ? confirm : revoke})};
	let requests = 0;
	let failure = '';
	vm.runInNewContext(fs.readFileSync('assets/js/connections.js', 'utf8'), {
		document: {getElementById: () => null, querySelectorAll: selector => selector === '.vk-ai-note' ? [box] : []},
		window: {ajaxurl: '/ajax'}, URLSearchParams,
		fetch: async () => {requests++; if (failure === 'network') {throw new Error('Network error');} if (failure === 'json') {return {json: async () => {throw new SyntaxError('Unexpected token <');}};} if (failure) {return {json: async () => ({success: false, data: failure})};} return {json: async () => ({success: true, data: {note: '<仕事>', confirm: '確認 <仕事>', label: '切断 <仕事>'}})};}
	});
	edit.handlers.click();
	let prevented = false;
	input.handlers.keydown({key: 'Enter', isComposing: true, preventDefault() {prevented = true;}});
	assert.equal(prevented, true);
	assert.equal(requests, 0);
	input.handlers.keydown({key: 'Escape', preventDefault() {}});
	assert.equal(editor.hidden, true);
	edit.handlers.click();
	input.handlers.keydown({key: 'Enter', isComposing: false, preventDefault() {}});
	await new Promise(resolve => setImmediate(resolve));
	assert.equal(requests, 1);
	assert.equal(text.textContent, '<仕事>');
	assert.equal(confirm.dataset.confirm, '確認 <仕事>');
	assert.equal(revoke['aria-label'], '切断 <仕事>');
	assert.equal(status.textContent, 'Saved');
	assert.equal(editor.hidden, true);
	assert.equal(alert.textContent, '');
	assert.equal(input.selected, true);
	// 失敗した入力を保持し、閉じ方によらずエラーを消す。
	for (const mode of ['server error', 'json', 'network']) {
		failure = mode;
		edit.handlers.click();
		input.value = '未保存';
		save.handlers.click();
		await new Promise(resolve => setImmediate(resolve));
		assert.equal(input.value, '未保存');
		assert.equal(editor.hidden, false);
		assert.equal(alert.textContent, mode === 'server error' ? mode : 'Failed');
		assert.equal(status.textContent, '');
		if (mode === 'json') {
			input.handlers.keydown({key: 'Escape', preventDefault() {}});
		} else {
			cancel.handlers.click();
		}
		assert.equal(alert.textContent, '');
		assert.equal(status.textContent, '');
	}
});
