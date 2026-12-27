const {test} = require('node:test');
const assert = require('node:assert/strict');
const vm = require('node:vm');
const fs = require('node:fs');

// 画面の要素の代わり。子要素と文字だけを持つ。
const element = (tag = 'div') => ({
	tag, className: '', hidden: false, value: '', style: {}, children: [], handlers: {}, text: '',
	get textContent() {return this.text + this.children.map(child => child.textContent).join('');},
	set textContent(value) {this.text = value; this.children = [];},
	appendChild(child) {this.children.push(child); return child;},
	addEventListener(event, fn) {this.handlers[event] = fn;},
	setAttribute() {},
	querySelector() {return null;},
});
const flush = async () => {for (let i = 0; i < 20; i++) {await new Promise(resolve => setImmediate(resolve));}};
const findByClass = (node, name) => node.className.split(' ').includes(name) ? node : node.children.map(child => findByClass(child, name)).find(Boolean);

// 画面を開いた状態を作る。authorization は自動の確認の判定用 REST API が返す値。
async function open({authorization = {status: 'ok'}, url = '/authorization', template = true, evaluateResult, failEvaluate = false, hold} = {}) {
	const ids = {};
	['run', 'summary', 'list', 'last', 'copy-row', 'copy'].forEach(name => {ids['vk-ai-connector-core-diagnose-' + name] = element();});
	const slot = element();
	const link = element('p');
	link.textContent = 'see the connection diagnosis';
	slot.querySelector = () => template ? {content: {cloneNode: () => link}} : null;
	ids['vk-ai-connector-core-authorization-warning'] = slot;
	const probes = ['endpoint_anonymous', 'endpoint_token', 'protected_resource', 'authorization_server'].map(id => ({id, url: 'https://example.com/' + id, method: 'GET', headers: {}, body: ''}));
	const posted = [];
	const errors = [];
	let probed = 0;
	vm.runInNewContext(fs.readFileSync('assets/js/diagnostics.js', 'utf8'), {
		document: {getElementById: id => ids[id] || null, createElement: element, createTextNode: text => {const node = element('#text'); node.textContent = text; return node;}},
		window: {
			vkAiConnectorCoreDiagnostics: {probes, items: [], last: null, evaluateUrl: '/evaluate', authorizationUrl: url, nonce: 'n', timeoutMs: 1000, i18n: {lastRun: '%s'}},
			location: {href: 'https://example.com/wp-admin/', origin: 'https://example.com'},
			URL, setTimeout, clearTimeout, addEventListener() {},
			fetch: async (target, options) => {
				// 確認先への送信。
				const path = new URL(target).pathname;
				if (path !== '/authorization' && path !== '/evaluate') {
					probed++;
					return {type: 'basic', status: 401, headers: {get: () => 'Bearer'}, text: async () => ''};
				}
				// 判定用の REST API への送信。
				posted.push({path, ids: Object.keys(JSON.parse(options.body).observations)});
				if (path === '/authorization') {
					if (hold) {await hold;}
					return {ok: !failEvaluate, json: async () => authorization};
				}
				return {ok: true, json: async () => evaluateResult};
			},
		},
		AbortController, console: {error: (...args) => errors.push(args), log: (...args) => errors.push(args)},
	});
	await flush();
	return {ids, slot, posted, errors, probed: () => probed};
}

const warning = {status: 'warning', message: '<b>not reaching</b>', action: 'Open {link}.', link: {label: 'Permalink Settings', url: '/options-permalink.php'}};
const diagnosis = status => ({summary: {status: 'ok', message: 'done', warning_ids: []}, items: [{id: 'authorization', title: 'Authorization', status}], copy_text: '', time_label: 'now'});

test('自動の確認は 2 つだけを送り、warning のときは文字として警告を出す', async () => {
	const page = await open({authorization: warning});
	assert.equal(page.probed(), 2);
	assert.deepEqual(page.posted, [{path: '/authorization', ids: ['endpoint_anonymous', 'endpoint_token']}]);
	const notice = findByClass(page.slot, 'notice-warning');
	// 段落の間を詰める CSS は、このクラスに当てている。
	assert.ok(notice.className.split(' ').includes('vk-ai-connector-core-authorization-notice'));
	assert.equal(notice.children[0].textContent, '<b>not reaching</b>');
	assert.equal(notice.children[1].textContent, 'Open Permalink Settings.');
	assert.ok(findByClass(page.slot, 'vk-ai-connector-core-warnings'));
	assert.ok(page.slot.textContent.includes('see the connection diagnosis'));

	// 画面に他の注意があるときは、囲みとリンクを作らない。
	const inside = await open({authorization: warning, template: false});
	assert.equal(inside.slot.children.length, 1);
	assert.ok(inside.slot.children[0].className.includes('notice-warning'));
});

test('ok・unknown・判定の失敗・送り先なしでは何も出さない', async () => {
	for (const options of [{authorization: {status: 'ok'}}, {authorization: {status: 'unknown'}}, {authorization: warning, failEvaluate: true}, {url: ''}]) {
		const page = await open(options);
		assert.equal(page.slot.children.length, 0);
		assert.equal(page.errors.length, 0);
		if (options.url === '') {assert.equal(page.probed(), 0);}
	}
});

test('「診断を実行」で ok になったら警告を消し、ok でなければ残す', async () => {
	for (const [status, remaining] of [['ok', 0], ['warning', 1], ['unknown', 1]]) {
		const page = await open({authorization: warning, evaluateResult: diagnosis(status)});
		page.ids['vk-ai-connector-core-diagnose-run'].handlers.click();
		await flush();
		assert.equal(page.slot.children.length, remaining, status);
	}
});

test('診断で ok になったあとに返ってきた自動の確認は、警告を出さない', async () => {
	let release;
	const page = await open({authorization: warning, evaluateResult: diagnosis('ok'), hold: new Promise(resolve => {release = resolve;})});
	page.ids['vk-ai-connector-core-diagnose-run'].handlers.click();
	await flush();
	release();
	await flush();
	assert.equal(page.slot.children.length, 0);
});
