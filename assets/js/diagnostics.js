/**
 * 「設定 > VK AI Connector」画面: 接続の診断。
 * このブラウザからサイトの入口へ送って確かめ、結果を判定用の REST API へ送って、返ってきた結果を表示する。
 * 画面を開いたときは、ログイン情報（Authorization）だけを自動で確かめ、届いていなければ画面の上部に警告を出す。
 */
( function () {
	'use strict';

	var data = window.vkAiConnectorCoreDiagnostics;
	var runButton = document.getElementById( 'vk-ai-connector-core-diagnose-run' );
	var summary = document.getElementById( 'vk-ai-connector-core-diagnose-summary' );
	var list = document.getElementById( 'vk-ai-connector-core-diagnose-list' );
	var lastRun = document.getElementById( 'vk-ai-connector-core-diagnose-last' );
	var copyRow = document.getElementById( 'vk-ai-connector-core-diagnose-copy-row' );
	var copyField = document.getElementById( 'vk-ai-connector-core-diagnose-copy' );
	var authorizationSlot = document.getElementById( 'vk-ai-connector-core-authorization-warning' );
	// 「診断を実行」で届いていると分かったら true。あとから返ってきた自動の確認の警告を出さない。
	var authorizationDelivered = false;
	if ( ! data || ! runButton || ! summary || ! list ) {
		return;
	}

	var icons = {
		ok: 'dashicons-yes-alt',
		warning: 'dashicons-warning',
		unknown: 'dashicons-editor-help',
		checking: 'dashicons-update',
	};

	// 要素を作る。text は textContent に入れる（HTML として解釈しない）。
	function createElement( tag, className, text ) {
		var element = document.createElement( tag );
		if ( className ) {
			element.className = className;
		}
		if ( text ) {
			element.textContent = text;
		}
		return element;
	}

	// 「次にやること」の {link} の位置に、画面名のリンクを入れる。
	function appendAction( parent, action, link ) {
		var parts = ( action || '' ).split( '{link}' );
		parent.appendChild( document.createTextNode( parts[ 0 ] ) );
		if ( link && parts.length > 1 ) {
			var anchor = createElement( 'a', '', link.label );
			anchor.href = link.url;
			parent.appendChild( anchor );
			parent.appendChild( document.createTextNode( parts.slice( 1 ).join( '{link}' ) ) );
		}
	}

	// 状態（アイコンと文字）を作る。アイコンは読み上げない。
	function createState( status ) {
		var state = createElement( 'span', 'vk-ai-connector-core-diagnose-state' );
		var icon = createElement( 'span', 'dashicons ' + icons[ status ] );
		icon.setAttribute( 'aria-hidden', 'true' );
		state.appendChild( icon );
		state.appendChild( createElement( 'span', '', data.i18n[ status ] || data.i18n.checking ) );
		return state;
	}

	// 項目の一覧を作る。item が無い項目は「確認中」にする。
	function renderList( items ) {
		list.textContent = '';
		items.forEach( function ( item ) {
			var status = item.status || 'checking';
			var row = createElement( 'li', 'vk-ai-connector-core-diagnose-item is-' + status );
			row.id = 'vk-ai-connector-core-diagnose-item-' + item.id;
			var head = createElement( 'div', 'vk-ai-connector-core-diagnose-head' );
			head.appendChild( createState( status ) );
			head.appendChild( createElement( 'span', 'vk-ai-connector-core-diagnose-title', item.title ) );
			row.appendChild( head );

			// 要確認の行だけ、何が起きているか → 次にやること を出す。
			if ( 'warning' === status ) {
				row.appendChild( createElement( 'p', 'vk-ai-connector-core-diagnose-problem', item.problem ) );
				var action = createElement( 'p', 'vk-ai-connector-core-diagnose-action' );
				appendAction( action, item.action, item.link );
				row.appendChild( action );
			}
			list.appendChild( row );
		} );
		list.hidden = false;
	}

	// まとめ（WordPress 標準のお知らせ）を作る。要確認の項目へのリンクを添える。
	function renderSummary( result ) {
		summary.textContent = '';
		var notice = createElement( 'div', 'notice inline notice-' + ( 'ok' === result.summary.status ? 'success' : 'warning' ) );
		// まとめの文の {link} の位置に、画面名のリンクを入れる（要確認の行の「次にやること」と同じ仕組み）。
		var paragraph = createElement( 'p' );
		appendAction( paragraph, result.summary.message, result.summary.link );
		var titles = {};
		result.items.forEach( function ( item ) {
			titles[ item.id ] = item.title;
		} );
		if ( result.summary.warning_ids.length ) {
			paragraph.appendChild( document.createTextNode( ' ' + data.i18n.itemsLabel + ' ' ) );
			result.summary.warning_ids.forEach( function ( id, index ) {
				if ( index > 0 ) {
					paragraph.appendChild( document.createTextNode( ' / ' ) );
				}
				var anchor = createElement( 'a', '', titles[ id ] );
				anchor.href = '#vk-ai-connector-core-diagnose-item-' + id;
				paragraph.appendChild( anchor );
			} );
		}
		notice.appendChild( paragraph );
		summary.appendChild( notice );
	}

	// コピー欄の高さを、中身に合わせる。見える状態で呼ぶ。診断の中身には上限があるので、欄の高さに上限は付けず、全文を見せる。
	// field-sizing に頼らず高さを自分で決めるので、使えないブラウザでも見切れない。
	function fitCopyField() {
		copyField.style.height = 'auto';
		copyField.style.height = copyField.scrollHeight + copyField.offsetHeight - copyField.clientHeight + 'px';
	}

	// 結果（まとめ・一覧・コピー欄・前回の日時）を表示する。
	function renderResult( result ) {
		renderSummary( result );
		renderList( result.items );
		copyField.value = result.copy_text;
		copyRow.hidden = false;
		fitCopyField();
		lastRun.textContent = data.i18n.lastRun.replace( '%s', result.time_label );
		runButton.textContent = data.i18n.runAgain;
	}

	// 1 か所へ送って、状態コード・ヘッダー・本文の頭を集める。時間切れ・通信の失敗は failed にする。
	// 送り先がこの管理画面と別のアドレス（origin）だと、ブラウザが Authorization 付きの送信を止めて、実際の原因が見えなくなる。
	// その場合は送らず、cross_origin と管理画面のアドレスを返す。
	function probe( target ) {
		if ( new window.URL( target.url, window.location.href ).origin !== window.location.origin ) {
			return Promise.resolve( { cross_origin: true, origin: window.location.origin } );
		}
		var controller = new AbortController();
		var timer = window.setTimeout( function () {
			controller.abort();
		}, data.timeoutMs );
		var options = {
			method: target.method,
			headers: target.headers,
			credentials: 'omit',
			redirect: 'manual',
			cache: 'no-store',
			signal: controller.signal,
		};
		if ( 'POST' === target.method ) {
			options.body = target.body;
		}
		return window
			.fetch( target.url, options )
			.then( function ( response ) {
				// 転送は追わない（AI が追わないことがあるため）。転送されたこと自体を伝える。
				if ( 'opaqueredirect' === response.type ) {
					return { redirected: true, status: 0, www_authenticate: '', body: '' };
				}
				return response.text().then( function ( body ) {
					return {
						status: response.status,
						www_authenticate: response.headers.get( 'WWW-Authenticate' ) || '',
						body: body.slice( 0, 20000 ),
					};
				} );
			} )
			// 時間切れ・通信の失敗は、診断では「確認できませんでした」という結果の 1 つなので、例外にせず failed として判定へ送る。
			.catch( function () {
				return { failed: true };
			} )
			.then( function ( observation ) {
				window.clearTimeout( timer );
				return observation;
			} );
	}

	// 指定した確認先へ送り、確認の ID をキーにした観測結果を集める。
	function observe( targets ) {
		return Promise.all( targets.map( probe ) ).then( function ( results ) {
			var observations = {};
			targets.forEach( function ( target, index ) {
				observations[ target.id ] = results[ index ];
			} );
			return observations;
		} );
	}

	// 判定用の REST API へ集めた結果を送り、判定を受け取る。
	// 判定用の REST API は、サイトのアドレスではなく、この管理画面と同じアドレスに送る（アドレスが違うと、ログインの情報が付かず止められるため）。
	function evaluate( url, observations ) {
		var evaluateUrl = new window.URL( url, window.location.href );
		return window
			.fetch( window.location.origin + evaluateUrl.pathname + evaluateUrl.search, {
				method: 'POST',
				headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': data.nonce },
				credentials: 'same-origin',
				body: JSON.stringify( { observations: observations } ),
			} )
			.then( function ( response ) {
				if ( ! response.ok ) {
					throw new Error( 'evaluate failed' );
				}
				return response.json();
			} );
	}

	// 診断を実行する。実行中はボタンを押せなくして、各項目を「確認中」にする。
	function run() {
		runButton.disabled = true;
		runButton.textContent = data.i18n.running;
		summary.textContent = '';
		copyRow.hidden = true;
		renderList( data.items );

		observe( data.probes )
			.then( function ( observations ) {
				return evaluate( data.evaluateUrl, observations );
			} )
			.then( function ( result ) {
				renderResult( result );
				hideAuthorizationWarningIfDelivered( result );
			} )
			// 判定の取得に失敗したときは、画面にエラーを出して、もう一度押せる状態に戻す。
			.catch( function () {
				list.hidden = true;
				summary.textContent = '';
				var notice = createElement( 'div', 'notice inline notice-error' );
				notice.appendChild( createElement( 'p', '', data.i18n.failed ) );
				summary.appendChild( notice );
				runButton.textContent = data.i18n.run;
			} )
			.then( function () {
				runButton.disabled = false;
			} );
	}

	// 画面の上部に、ログイン情報が届いていない警告を出す。warning 以外の判定では何も出さない。
	function showAuthorizationWarning( result ) {
		if ( 'warning' !== result.status || authorizationDelivered ) {
			return;
		}
		var notice = createElement( 'div', 'notice inline notice-warning vk-ai-connector-core-authorization-notice' );
		notice.appendChild( createElement( 'p', '', result.message ) );
		var action = createElement( 'p' );
		appendAction( action, result.action, result.link );
		notice.appendChild( action );

		// 画面に他の注意が無いときは、注意の囲みと接続の診断へのリンクも一緒に作る。
		var template = authorizationSlot.querySelector( 'template' );
		if ( ! template ) {
			authorizationSlot.appendChild( notice );
			return;
		}
		var wrapper = createElement( 'div', 'vk-ai-connector-core-warnings' );
		wrapper.appendChild( notice );
		wrapper.appendChild( template.content.cloneNode( true ) );
		authorizationSlot.appendChild( wrapper );
	}

	// 「診断を実行」の結果でログイン情報が届いていたら、上部の自動の警告を消す。
	function hideAuthorizationWarningIfDelivered( result ) {
		var delivered = result.items.some( function ( item ) {
			return 'authorization' === item.id && 'ok' === item.status;
		} );
		if ( delivered && authorizationSlot ) {
			authorizationDelivered = true;
			authorizationSlot.textContent = '';
		}
	}

	// ログイン情報（Authorization）の判定に使う 2 つだけを送って確かめる。
	function autoCheckAuthorization() {
		var targets = data.probes.filter( function ( target ) {
			return 'endpoint_anonymous' === target.id || 'endpoint_token' === target.id;
		} );
		observe( targets )
			.then( function ( observations ) {
				return evaluate( data.authorizationUrl, observations );
			} )
			.then( showAuthorizationWarning )
			// 利用者が操作していない確認なので、失敗しても画面にもコンソールにも何も出さない（原因は「診断を実行」で確かめられる）。
			.catch( function () {} );
	}

	runButton.addEventListener( 'click', run );
	// 幅が変わると折り返しが変わるので、見えているときは高さを合わせ直す。
	window.addEventListener( 'resize', function () {
		if ( ! copyRow.hidden ) {
			fitCopyField();
		}
	} );

	// 前回の結果があれば、最初から表示する。
	if ( data.last ) {
		renderResult( data.last );
	}

	if ( authorizationSlot && data.authorizationUrl ) {
		autoCheckAuthorization();
	}
} )();
