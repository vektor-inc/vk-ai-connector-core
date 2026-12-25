const {test} = require('node:test');
const assert = require('node:assert/strict');
const vm = require('node:vm');
const fs = require('node:fs');

test('メモの IME・Enter・キャンセル・保存後の確認文更新', async () => {
	const element = () => ({hidden: false, textContent: '', value: '', dataset: {}, handlers: {}, addEventListener(event, fn) {this.handlers[event] = fn;}, setAttribute(key, value) {this[key] = value;}, focus() {}});
	const edit = element(), editor = element(), input = element(), save = element(), cancel = element(), text = element(), status = element(), confirm = element(), revoke = element();
	editor.hidden = true;
	edit.dataset = {add: 'Add', edit: 'Edit', addLabel: 'Add note', editLabel: 'Edit note'};
	status.dataset = {saved: 'Saved', failed: 'Failed'};
	const nodes = {'.vk-ai-note-edit': edit, '.vk-ai-note-editor': editor, '.vk-ai-note-save': save, '.vk-ai-note-cancel': cancel, '.vk-ai-note-text': text, '.vk-ai-note-status': status};
	editor.querySelector = () => input;
	const box = {dataset: {}, querySelector: selector => nodes[selector], closest: () => ({querySelector: selector => selector === '[data-confirm]' ? confirm : revoke})};
	let requests = 0;
	vm.runInNewContext(fs.readFileSync('assets/js/connections.js', 'utf8'), {
		document: {getElementById: () => null, querySelectorAll: selector => selector === '.vk-ai-note' ? [box] : []},
		window: {ajaxurl: '/ajax'}, URLSearchParams,
		fetch: async () => {requests++; return {json: async () => ({success: true, data: {note: '<仕事>', confirm: '確認 <仕事>', label: '切断 <仕事>'}})};}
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
});
