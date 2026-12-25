/**
 * 「設定 > VK AI Connector」画面: メッセージ・アドレスのコピーと、接続を切る前の確認。
 */
( function () {
	'use strict';

	// ユーザーが選んだ許可方式に合わせて、操作の選択肢を表示する。
	var permissionChoices = document.getElementById( 'vk-ai-permissions-choices' );
	if ( permissionChoices ) {
		var explicitChoices = document.getElementById( 'vk-ai-permissions-explicit' );
		var permissionRadios = document.querySelectorAll( 'input[name="vk_ai_permissions_mode"]' );
		var syncPermissionChoices = function () {
			var selectedMode = document.querySelector( 'input[name="vk_ai_permissions_mode"]:checked' );
			if ( explicitChoices ) {
				explicitChoices.hidden = ! selectedMode || 'all' !== selectedMode.value;
			}
			permissionChoices.hidden = ! selectedMode || 'select' !== selectedMode.value;
		};
		permissionRadios.forEach( function ( radio ) {
			radio.addEventListener( 'change', syncPermissionChoices );
		} );
		syncPermissionChoices();
		// 同じ操作のチェックを両モードで共有する。送信時の採用先は PHP が決める。
		var syncCheckbox = function ( source ) {
			document.querySelectorAll( 'input[name="vk_ai_permissions_allowed[]"], input[name="vk_ai_permissions_explicit[]"]' ).forEach( function ( other ) {
				if ( other.value === source.value ) {
					other.checked = source.checked;
				}
			} );
		};
		document.querySelectorAll( 'input[name="vk_ai_permissions_allowed[]"], input[name="vk_ai_permissions_explicit[]"]' ).forEach( function ( checkbox ) {
			checkbox.addEventListener( 'change', function () { syncCheckbox( checkbox ); } );
		} );

		// 保存やモード変更は行わず、チェック状態だけをまとめて変更する。
		var bulk = permissionChoices.querySelector( '.vk-ai-permissions-bulk' );
		var status = permissionChoices.querySelector( '.vk-ai-permissions-status' );
		var announcementTimer;
		bulk.querySelectorAll( 'button' ).forEach( function ( button ) {
			button.addEventListener( 'click', function () {
				permissionChoices.querySelectorAll( 'input[name="vk_ai_permissions_allowed[]"]' ).forEach( function ( checkbox ) {
					checkbox.checked = 'true' === button.dataset.selected;
					syncCheckbox( checkbox );
				} );
				// 同じ結果を続けて通知するため、いったん読み上げ領域を空にする。
				window.clearTimeout( announcementTimer );
				status.textContent = '';
				announcementTimer = window.setTimeout( function () {
					status.textContent = button.dataset.message;
				}, 100 );
			} );
		} );
		bulk.hidden = false;
	}

	// コピー。ボタンの data-target に書いた id の入力欄（input / textarea）を、コピーする。結果は読み上げ領域に出す。
	// 最後に押されたコピーの番号。先に押したコピーが遅れて終わっても、古い結果を表示しないために使う。
	var latestCopyId = 0;
	document.querySelectorAll( '.vk-ai-connector-core-copy' ).forEach( function ( copyButton ) {
		copyButton.addEventListener( 'click', function () {
			var source = document.getElementById( copyButton.dataset.target );
			var copyId = ++latestCopyId;
			var status = copyButton.parentNode.querySelector( '.vk-ai-connector-core-copy-status' );
			var show = function ( message ) {
				if ( copyId !== latestCopyId ) {
					return;
				}
				if ( status ) {
					status.textContent = message;
				}
			};
			// もう一方のボタンの結果が残らないよう、ほかの読み上げ領域を空にする。
			document.querySelectorAll( '.vk-ai-connector-core-copy-status' ).forEach( function ( other ) {
				if ( other !== status ) {
					other.textContent = '';
				}
			} );
			if ( ! source ) {
				show( copyButton.dataset.failed );
				return;
			}
			source.focus();
			source.select();

			if ( navigator.clipboard && navigator.clipboard.writeText ) {
				navigator.clipboard.writeText( source.value ).then(
					function () {
						show( copyButton.dataset.copied );
					},
					function () {
						show( copyButton.dataset.failed );
					}
				);
				// 選択は残したまま、フォーカスはボタンに戻す。
				copyButton.focus();
				return;
			}

			// clipboard API が使えない環境（http のサイトなど）の代わり。
			// 選択した状態でコピーを実行してから、成否にかかわらずフォーカスをボタンに戻す。
			try {
				show( document.execCommand( 'copy' ) ? copyButton.dataset.copied : copyButton.dataset.failed );
			} catch ( e ) {
				show( copyButton.dataset.failed );
			}
			copyButton.focus();
		} );
	} );

	// メッセージの欄の高さを、内容に合わせる。field-sizing: content が使えるブラウザは CSS に任せ、使えないブラウザだけここで決める。
	var message = document.getElementById( 'vk-ai-connector-core-message' );
	if ( message && ! ( window.CSS && CSS.supports && CSS.supports( 'field-sizing', 'content' ) ) ) {
		var fit = function () {
			message.style.height = 'auto';
			message.style.height = message.scrollHeight + message.offsetHeight - message.clientHeight + 'px';
		};
		fit();
		window.addEventListener( 'resize', fit );
		window.addEventListener( 'load', fit );
	}

	// 同時編集を一行に絞り、入力値を HTML として解釈しない。
	var activeNote = null;
	document.querySelectorAll( '.vk-ai-note' ).forEach( function ( box ) {
		var edit = box.querySelector( '.vk-ai-note-edit' );
		var editor = box.querySelector( '.vk-ai-note-editor' );
		var input = editor.querySelector( 'input' );
		var save = box.querySelector( '.vk-ai-note-save' );
		var cancel = box.querySelector( '.vk-ai-note-cancel' );
		var text = box.querySelector( '.vk-ai-note-text' );
		var status = box.querySelector( '.vk-ai-note-status' );
		var alert = box.querySelector( '.vk-ai-note-error' );
		var busy = false;
		var sync = function () {
			edit.textContent = text.textContent ? edit.dataset.edit : edit.dataset.add;
			edit.setAttribute( 'aria-label', text.textContent ? edit.dataset.editLabel : edit.dataset.addLabel );
		};
		var close = function () {
			if ( busy ) { return; }
			status.textContent = '';
			alert.textContent = '';
			editor.hidden = true;
			edit.hidden = false;
			text.hidden = false;
			activeNote = null;
			edit.focus();
		};
		edit.addEventListener( 'click', function () {
			if ( activeNote ) {
				if ( activeNote.busy() ) { return; }
				activeNote.close();
			}
			activeNote = { close: close, busy: function () { return busy; } };
			input.value = text.textContent;
			status.textContent = '';
			edit.hidden = true;
			text.hidden = true;
			editor.hidden = false;
			input.focus();
			input.select();
		} );
		cancel.addEventListener( 'click', close );
		var submit = function () {
			if ( busy ) { return; }
			busy = true;
			alert.textContent = '';
			save.disabled = cancel.disabled = input.disabled = true;
			var body = new URLSearchParams( { action: 'vk_ai_connector_core_save_note', nonce: box.dataset.nonce, user_id: box.dataset.user, uuid: box.dataset.uuid, note: input.value } );
			fetch( window.ajaxurl, { method: 'POST', body: body } ).then( function ( response ) { return response.json(); } ).catch( function () { throw new Error( status.dataset.failed ); } ).then( function ( result ) {
				if ( ! result.success ) { throw new Error( typeof result.data === 'string' ? result.data : status.dataset.failed ); }
				text.textContent = result.data.note;
				var row = box.closest( 'tr' );
				row.querySelector( '[data-confirm]' ).dataset.confirm = result.data.confirm;
				row.querySelector( '.vk-ai-connector-core-revoke' ).setAttribute( 'aria-label', result.data.label );
				sync();
				busy = false;
				close();
				status.textContent = status.dataset.saved;
			} ).catch( function ( error ) {
				alert.textContent = error.message || status.dataset.failed;
			} ).finally( function () {
				busy = false;
				save.disabled = cancel.disabled = input.disabled = false;
				if ( ! editor.hidden ) { input.focus(); }
			} );
		};
		save.addEventListener( 'click', submit );
		input.addEventListener( 'keydown', function ( event ) {
			if ( event.key === 'Enter' ) {
				event.preventDefault();
				if ( ! event.isComposing && event.keyCode !== 229 ) { submit(); }
			} else if ( event.key === 'Escape' && ! event.isComposing ) {
				event.preventDefault();
				close();
			}
		} );
		sync();
		edit.hidden = false;
	} );

	// 接続を切る前の確認。キャンセルしたら送信しない。
	document.querySelectorAll( 'form[data-confirm], a[data-confirm]' ).forEach( function ( form ) {
		form.addEventListener( 'A' === form.tagName ? 'click' : 'submit', function ( event ) {
			if ( ! window.confirm( form.dataset.confirm ) ) {
				event.preventDefault();
			}
		} );
	} );
} )();
