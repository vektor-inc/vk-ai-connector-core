# 仕様: AI ができること（道具）と、許す操作の決め方

issue #7 で確定し、issue #27 で変更した仕様です。

issue #35 で分類項目の操作を追加しました。

## 結論

Core の道具は、つないだ WordPress ユーザーの権限と、そのユーザーの「AI に任せる操作」の両方で判定します。道具を呼ぶたびに設定を読み、設定変更はすぐ反映します。接続方式を問いません。Core の道具に適用し、他プラグインも公開 API で登録して権限コールバックから判定すれば適用できます。管理画面と標準 REST API には作用しません。

設定はプロフィールまたは管理者によるユーザー編集画面の「AI との接続」に置きます。本人も管理者も同じ値を保存でき、最後の保存が有効です。未保存のユーザーは「すべて任せる」です。

保存先はサイト ID を含むユーザーメタです。値は `version: 1`、`mode: all|select`、`allowed: [項目キー...]`。壊れた値は全項目を拒否します。「選ぶ」では未保存の新項目も拒否します。「すべて」では初期拒否でない新項目を自動で許可します。対応表にない Core の道具は拒否します。

### AI に任せる操作の選択表（issue #41）

プロフィール／ユーザー編集の「任せる操作を選ぶ」は、対象・任せる操作・補足の3列（最大幅860px）で表示する。対象ごとに項目をまとめ、補足のないセルは空にする。1080px以下では列見出しを画面から隠し、対象・操作・補足の順に縦に積む。操作名のラベルはセル全体を押せる高さ41px以上とし、対象と補足を読み上げ用に関連付ける。

表の直上に通常ボタン「すべて選択」「すべて解除」を置く。JavaScriptのイベント登録後に表示し、全項目のチェックだけを変更する。保存やラジオの切り替えは行わず、フォーカスはボタンに残す。同じ操作を続けても結果を読み上げる。JavaScriptなしでは個別チェックを使える。対象ごとの一括選択は設けず、保存形式と認可処理は変更しない。

## AI ができること（道具の一覧）

道具の名前は `vk-ai-connector-core/` で始まります。「必要な権限」は、つないだユーザーが持っている必要がある権限です。

- `list-post-types`: 作れる投稿タイプと、使える分類（カテゴリーなど）の項目の ID・名前・スラッグ・親 ID を返す。読み取り専用
  - 必要な権限: 投稿タイプごとに、記事を作る権限
- `get-post`: 記事を 1 件取得する。読み取り専用
  - 必要な権限: その記事を編集する権限（`edit_post`）
- `create-draft`: 下書きを作る。常に下書きで、公開はしない
  - 必要な権限: その投稿タイプの記事を作る権限（`create_posts`）
- `update-post`: 記事を書き換える。指定した項目だけを変え、記事の状態は変えない。公開中の記事も書き換えられ、すぐにサイトに反映される
  - 必要な権限: その記事を編集する権限（`edit_post`）
- `publish-post`: 下書き・レビュー待ちの記事を公開する。入力は記事の ID だけ
  - 必要な権限: その記事を編集する権限（`edit_post`）と、その投稿タイプの記事を公開する権限（投稿タイプの `cap->publish_posts`。投稿・固定ページでは `publish_posts`・`publish_pages`）。寄稿者は、この権限が無いため公開できない
  - 状態が下書き（`draft`）・レビュー待ち（`pending`）の記事だけ公開する。公開済み・予約・非公開・ゴミ箱の記事は、理由を添えて断る。日時が未来に設定された下書き・レビュー待ち（公開すると予約投稿になるもの）も、変更せずに断る
  - 公開は `wp_update_post` で状態を `publish` にするだけ。日付が未設定の下書きの公開日時は WordPress 本体に任せる
  - 返すもの: ID・投稿タイプ・状態・編集画面 URL・プレビュー URL・公開 URL（`permalink`）
  - 印（annotations）: `destructive: true`、`idempotent: true`
- `trash-post`: 記事をゴミ箱に移す。入力は記事の ID だけ
  - 必要な権限: その記事を削除する権限（`delete_post`）
  - このプラグインが扱う投稿タイプ（`vk_ai_connector_core_get_allowed_post_types()`）の記事だけ。添付ファイル（画像など）は、許可リスト（フィルター `vk_ai_connector_core_allowed_post_types`）の設定にかかわらず対象外
  - すでにゴミ箱にある記事は断る
  - サイトの設定でゴミ箱が無効（`EMPTY_TRASH_DAYS` が 0）だと、WordPress の `wp_trash_post()` は記事を完全に削除してしまう。そのため、移さずに断る。判定は `vk_ai_connector_core_check_trash_enabled()`（テストでは日数を引数で渡せる）
  - 移したあとに状態を読み直し、実際にゴミ箱にあるときだけ成功を返す（フィルターなどで移されなかったときは失敗として返す）
  - 返すもの: ID・投稿タイプ・移す前の状態・移したあとの状態（`trash`）・元に戻す方法の案内（管理画面のゴミ箱から復元すると、下書きとして戻る）
  - 印（annotations）: `destructive: true`、`idempotent: false`
- `request-images` / `get-requested-images`: 人が画像を入れるページのリンクを発行し、入れられた画像を受け取る（リンクは既定で 1 時間有効。ログイン不要）
- `search-media`: 言葉や同じサイトの公開ページから既存画像を探す。読み取り専用（詳細は後述）
- `upload-media` / `request-media-upload`: 画像を登録する（小さい画像は直接、大きい画像は送り先の URL を発行して送る）
  - 必要な権限: ファイルを登録する権限（`upload_files`）
- `get-site-info`: サイト名と WordPress のバージョンを返す。読み取り専用

`publish-post` と `trash-post` も、ほかの道具と同じく MCP に公開する（`meta.mcp.public`）。

## 以前の判断と変更理由

issue #7 では簡素さを優先して権限だけで判定しました。issue #27 ではユーザーごとに AI に任せる操作を分ける需要を優先し、5 項目の設定を追加しました。issue #35 では「カテゴリー・タグ」グループに「項目の作成・編集」（`term_write`）と「項目の削除」（`term_delete`、補足「元に戻せません。」）を足し、合計 7 項目にしました。

## 採らなかった案

- 接続ごとの設定: 同じユーザーの AI 間で設定が分散し、確認が難しくなる。
- ユーザー × 操作の表: 利用者が増えるほど一覧が読みにくい。
- 管理者と本人の 2 層設定: どちらで拒否されたか分かりにくい。
- 設定を変える AI の道具: AI 自身が任された範囲を広げられるため採らない。

## 対応しないこと

- ほかのプラグインが AI 向けに出している道具は、このプラグインでは制限しない。つないだユーザーの権限の範囲で、そのまま使える
- 操作の記録（ログ）は残さない。記事の変更は WordPress のリビジョンに残る
- 予約公開・公開の取り消し（下書きに戻す）の道具は作らない。人が編集画面で行う
- ゴミ箱から戻す道具・記事・画像を完全に削除する道具は作らない。人が管理画面のゴミ箱で行う
- `update-post` は記事の状態に応じて設定項目を判定する。下書き・レビュー待ちは「下書きを作る・書き換える」、公開・予約・非公開と独自状態は「公開中の記事を書き換える」。記事の状態は変更しない

## 将来の予定

公開中の記事の変更を別の下書きとして作り、人が確認してから元の記事と差し替える操作は、別の issue で扱います。公開中の記事を直接書き換える `update-post` との関係は、そのときに決めます。

## 変更するときの注意

- 道具を足す・変えるときは、許可画面の説明文（`src/OAuth/OauthConsentText.php` の `vk_ai_connector_core_get_consent_text()`）と、`docs/specification-oauth.md` の「許可画面」の節も合わせて直す

## 分類項目の操作（issue #35）

`Content/TermAbilities` に項目の道具をまとめます。記事の操作とはライフサイクルと削除の保護条件が異なるため、`PostAbilities` には追加しません。登録は `AbilityCategory` を経由し、MCP 公開とユーザーの AI 操作許可を適用します。

対象は REST 公開（`show_in_rest`）かつ AI が扱える投稿タイプに属するタクソノミーです。`TermAbilities::allowed_taxonomies()` に判定を集約し、`list-post-types` も同じ判定を利用します。カスタムタクソノミーは設定なしで対象になります。対象外の指定には、使えるタクソノミー名を返します。

| 道具 | 必須入力 | 任意入力 | WordPress の権限 |
|---|---|---|---|
| `create-term` | `taxonomy`, `name` | `slug`, `description`, `parent` | 階層あり: `edit_terms`、階層なし: `assign_terms` |
| `update-term` | `taxonomy`, `id` | `name`, `slug`, `description`, `parent` の少なくとも一つ | `edit_term`（ID） |
| `delete-term` | `taxonomy`, `id` | `confirmed`（既定 false） | `delete_term`（ID） |

権限は `WP_REST_Terms_Controller` の作成・編集・削除の判定に合わせます。作成・編集は `term_write`、削除は `term_delete` の AI 操作許可も必要です。全許可では自動で追加操作も許可し、選択モードではオンにするまで拒否します。

作成・編集の戻り値は `id`, `taxonomy`, `name`, `slug`, `description`, `parent`。作成は `created` も返します。同じ親の同名項目があれば、指定したスラッグにかかわらず既存 ID と `created: false` を返します。名前は保存時と同じサニタイズ後に照合し、アンパサンド・引用符・バックスラッシュを保持するためコア REST API 同様に `wp_slash` を使います。異なる親なら同名でも作成できます。

編集は指定した属性だけを変え、記事への割り当ては保ちます。親は同じ分類の実在する項目だけを指定でき、0 で親なしにします。非階層の分類では親指定を拒否します。自身・子孫を親にする編集は、コアが親なしに補正する前に変更を断ります。

既定の項目（`default_category`、カスタム分類の `default_term_{taxonomy}`）は確認済みでも削除できません。項目を直接使う記事数と、直接の子の数を調べ、どちらかが 1 以上なら `term_confirmation_required` で両方の件数（`post_count`, `child_count`）と子の移動先（`new_parent`）を返します。子に付いた記事は含めません。下書き・レビュー待ち・予約・非公開・独自状態・ゴミ箱を含め、自動下書きとリビジョンを除きます。SQL で関連テーブルを直接数えるため、取得フィルターで記事が隠されても確認を省きません。

人に確認したあと `confirmed: true` で再実行すると削除できます。記事は残り、直接の子は削除した項目の親へ移ります。削除成功時は `id`, `taxonomy`, `deleted: true`, `post_count`, `child_count`, `parent`（子の移動先）, `message` を返します。子がある場合は確認時・成功時とも一つ上へ移る旨を返します。項目にはゴミ箱がないため、削除は元に戻せません。

annotations は全て `readonly: false`。作成は `destructive: false, idempotent: true`、編集は `destructive: true, idempotent: true`、削除は `destructive: true, idempotent: false` です。

### 採らなかった案（項目操作）

- カテゴリー・タグごとに道具を分ける: カスタム分類の追加に追従できないため、分類名を受け取る共通の道具にします。
- REST 非公開の分類も自動検出する: プラグイン内部の管理データを変更しうるため対象外です。
- WordPress の項目件数や `WP_Query` だけで使用中か調べる: 下書き等や取得フィルターで隠された記事を見落とすため採りません。
- 同名でもスラッグが違えば作成する: 同じ階層に重複項目が増えるため、スラッグより既存名を優先します。
- 親の循環をコアの補正に任せる: 指示と異なる親なしへの変更になるため、事前に断ります。

## 他プラグインの AI 操作許可（issue #45）

公開 API は `VektorInc\AiConnectorCore\Permissions`（`@api`）。登録は `init` 優先度 11 に Core が発火する `vk_ai_connector_core_permissions_init` の中で行います。登録期間外、不正な定義、予約キー、重複は `_doing_it_wrong` と `WP_Error` で通知し、登録しません。

```php
add_action( 'vk_ai_connector_core_permissions_init', static function () {
    \VektorInc\AiConnectorCore\Permissions::register_item( 'my-plugin/publish-menu', array(
        'group'          => 'my-plugin-menu',
        'group_label'    => __( 'Menus', 'my-plugin' ),
        'label'          => __( 'Publish menus', 'my-plugin' ),
        'note'           => __( 'Menus appear on the site immediately.', 'my-plugin' ),
        'ability'        => 'my-plugin/publish-menu', // 任意。関連の記録用。
        'default_denied' => true, // 省略時 false。
    ) );
} );
```

登録しただけでは道具を止めません。自分のアビリティの `permission_callback` で WordPress の権限を先に確かめ、その最後で `Permissions::check( get_current_user_id(), 'my-plugin/publish-menu' )` を返してください。戻り値は `true|WP_Error`。真偽値だけ必要なら `Permissions::allows( $user_id, $key )` を使います。Core は他プラグインのアビリティを自動では包みません。未登録キーは常に拒否し、プロフィールで有効にする案内も出しません。

キーは `<plugin>/<operation>`。プラグイン識別子と操作名は英小文字・数字の並びをハイフンで区切れます（先頭・末尾・連続区切り不可）。正規表現は `^[a-z0-9]+(?:-[a-z0-9]+)*/[a-z0-9]+(?:-[a-z0-9]+)*$`。`draft`, `live`, `publish`, `trash`, `term_write`, `term_delete`, `image`, `search_media` と `vk-ai-connector-core/` は予約です。グループ識別子は英小文字・数字をハイフンまたはアンダースコアで区切ります。Core のグループには追加できません。同じグループ識別子は同じ表示名を使い、他プラグインの項目は Core の後ろに登録順で並びます。

表示文字列は登録側で翻訳して渡します。グループ名は対象の名詞、項目名は「メニューを公開する」のように目的語と動詞で書きます。補足は利用者が許すかを決めるのに必要な結果だけを 1〜2 文で書きます。キーの意味と `default_denied` の既定値は後から変えないでください。

保存形式は version 1（`{version, mode: all|select, allowed: []}`）。`default_denied: true` は「すべて任せる」でも明示的に `allowed` に入るまで拒否します。「選ぶ」では全項目を `allowed` で判定します。無効化中のプラグインの形式が有効なキーは保存時にも保持し、非表示・拒否にします。再有効化すると以前の設定に戻ります。

プロフィールでは「すべて任せる」の直下に、初期拒否の項目だけを小さな表で表示します。選択表には目印を付けず、一括選択で初期拒否の項目も選びます。重複するチェックは JS で同期し、サーバーは all なら `vk_ai_permissions_explicit[]`、select なら `vk_ai_permissions_allowed[]` だけを採用するため、JS 無効でも矛盾しません。画面にない未登録キーは保存済みの値を保持します。

OAuth 許可画面は登録済み全項目を列挙し、all の初期拒否項目はプロフィールでオンにする案内に分けます。記事と画像の完全削除は Core に道具がないため常に不可と表示し、分類の削除が許可される場合は取り消せない旨も表示します。他プラグイン独自の削除操作の可否は各項目を確認してください。接続一覧は登録済み項目だけを数え、all の例外がある場合は「すべて（n 件を除く）」と表示します。

確認用プラグインは `tests/fixtures/plugins/vk-ai-connector-core-permissions/`。テストではファイルを直接読み、登録一覧を各テストで作り直して他のテストへの影響を防ぎます。日本語翻訳は `.po` を編集し、gettext の `msgfmt` で `.mo` を生成します。


## サイトエディターの操作（issue #51）

すべて `vk-ai-connector-core/` 名前空間。接続ユーザーの `edit_theme_options` と「AI に任せる操作」の個別許可の両方が必要です。読み取り操作も個別に止められ、編集者には一覧も返しません。新規作成・削除は公開しません。

- `list-templates` / `get-template` / `update-template` / `reset-template`
- `list-template-parts` / `get-template-part` / `update-template-part` / `reset-template-part`
- `list-navigation` / `get-navigation` / `update-navigation`

一覧は `items` と `total` を返します。テンプレートは現在のテーマの全件、ナビゲーションは `page`（既定 1）・`per_page`（既定 100、最大 100）でページを指定できます。1 件取得・更新・リセットは本体 REST API の編集コンテキストのオブジェクト（`id`、`content.raw`、テンプレートでは `source`・`wp_id`・パーツでは `area` など）を返します。

取得・更新・リセットには一覧で返された `id` が必要です。テンプレート ID は現在のテーマの `theme//slug`、ナビゲーション ID は正の整数です。他テーマ、不正形式、存在しない対象を拒否します。テンプレート操作はブロックテーマ限定です。クラシックテーマでは `vk_ai_connector_core_block_theme_required` を返しますが、ナビゲーション操作は利用できます。

更新は必須の `content` にブロックマークアップ全体を渡します。メニュー項目の追加・順序変更もブロック全体の更新で行います。公開中の内容は直ちに表示へ反映されます。タイトル・状態・テーマ・パーツ領域などの変更は受け付けません。

保存には `rest_do_request()` で本体の `/wp/v2/templates`・`/wp/v2/template-parts`・`/wp/v2/navigation` を使います。投稿を直接作る方式に比べ、テーマファイルから DB への初回保存、`wp_theme` と `wp_template_part_area`、サニタイズ、保存フックを本体に追従させられるためです。本体 REST API のエラーはそのまま返します。

リセットはテーマファイルの存在を `get_block_file_template()` で確認し、本体 REST API に `source: theme` を渡します。DB のカスタマイズとその履歴を削除し、テーマファイルへ戻します。すでに元の状態なら取得だけ行います。ファイルに元がない利用者作成テンプレートは `vk_ai_connector_core_no_theme_template` で拒否し、削除しません。

リビジョンは本体の履歴機構を使います。DB 保存済みの内容は更新直前にも `wp_save_post_revision()` で保存し、最初の DB 内容も次の更新時に失われないようにします。更新後の履歴は本体の保存フックが作ります。内容が変わらない更新では本体と同じく重複する履歴を作りません。履歴無効化や保持数の設定は本体に従います。

テーマファイルからの初回 DB 保存は本体と同じ挙動に揃えます。本体の `WP_REST_Templates_Controller::update_item()` は新規 DB 保存を更新として扱わず、初回の履歴は作成されません。更新前のテーマファイルはリビジョンには入りませんが、リセットで戻せます。以後の更新では前の内容を履歴から戻せます。この違いと `wp_restore_post_revision()` による復元を PHPUnit で確認します。

サイトエディターの GET は編集コンテキストとページ条件をクエリーパラメーターで渡します。更新3操作の許可項目と操作説明には即時反映を明記し、リセット2操作にはカスタマイズと編集履歴の削除が取り消せないことを明記します。接続の同意画面でも、いずれかのリセットを許可している場合に同じ注意を表示します。リセットの既定の許可状態は変更しません。


## サイト内の画像を探す（issue #67）

`vk-ai-connector-core/search-media` は画像の情報だけを返し、画像データは返しません。返された ID は `featured_media` や本文に使用できます。共通登録処理を通し、annotations は `readonly: true`、`destructive: false`、`idempotent: true` です。

### 入力と照合

- `query`: 100 文字以内。空白（全角を含む）だけなら未指定。`query`、`post_id`、`post_url` のいずれかが必須です。
- `post_id`: 正の整数。`post_url`: 同じサイト（ホストとポートが一致）の HTTP(S) URL。両方を指定したら同じ公開ページであることが必要です。
- `limit`: 1〜20、既定 8。`cursor`: 同条件の前回の `next_cursor`。未知の入力は拒否します。

タイトル、代替テキスト（`_wp_attachment_image_alt`）、ファイル名（`_wp_attached_file` の末尾部分だけ）、添付先の投稿タイトルを照合します。空白区切りの全語が、いずれかの欄に一致する必要があります。大文字小文字等は DB の照合順序に従います。`%`、`_`、`\` は文字として照合し、SQL は `prepare` と `esc_like` を使います。

ページ指定と query は和集合です。アイキャッチ、本文中の画像、言葉の一致（ID 昇順）の順で返します。同じ画像は統合し、理由をすべて付けます。本文は表示処理、ショートコード、動的ブロックを実行せず、画像・カバー・メディアとテキスト・ギャラリーの属性と入れ子、`wp-image-ID`、ID のない img の src を読みます。URL 解決はアップロード先の URL（http/https の違いは同一扱い）だけを対象に、重複を除いて先頭 50 件です。外部 URL はこの枠を消費しません。各 URL は元の URL、サイズ接尾辞を除いた URL、その拡張子の前に `-scaled` を加えた URL の最大 3 回で解決します。

### 公開条件

利用者に `upload_files` が必要です。すべての候補は共通の判定を通します。

- JPEG・PNG・GIF・WebP の添付ファイルで、画像自身の状態が inherit または publish、パスワードなし、利用者が `read_post` 可能。
- 添付先が存在するときは、添付先が `is_post_status_viewable` を満たし、パスワードなし、利用者が `read_post` 可能。非公開、下書き、レビュー待ち、予約、自動下書き、ゴミ箱は管理者や作者でも不可。
- 添付先の投稿タイプの公開判定（`is_post_type_viewable`）も行います。
- 添付先が 0 または既に消えているときは、本人のアップロードまたは利用者に `edit_others_posts` が必要。
- 指定ページも同じ公開条件です。存在しないページと非公開条件のページは同じ `media_page_unavailable` エラー・文言を返します。

### 出力と続き

`images` 配列の各要素は `id`、`title`、`alt_text`、`filename`、`width`、`height`、`aspect_ratio`（幅÷高さ）、`mime_type`、`thumbnail_url`、`reasons`、`matched_fields`、`parent` です。寸法・比率・サムネイルが取得できなければ null。parent は `{id,title}`、添付先がなければ null。

reasons は `featured_image`、`content_image`、`query_match`。matched_fields は `title`、`alt_text`、`filename`、`parent_title`。query の全語が一致しないページ候補には query_match と一致欄を付けません。

総件数は返しません。可視画像だけで limit まで埋め、さらに可視画像が存在するときだけ `next_cursor` を返します。続き値はランダムな参照値で、有効期限 1 時間のサーバー側状態にサイト・利用者・正規化条件（limit 含む）と最後に返した可視画像 ID、既出の可視ページ画像 ID だけを保存します。返せない画像の ID・件数・位置は値に含めません。改変、別条件、別利用者、期限切れは `invalid_media_cursor`。可視性は毎回再検査します。検索 SQL で画像と添付先の公開条件、添付先がない場合の投稿者条件を事前に絞ります。画像は 100 件ずつ走査し、画像と添付先をまとめてオブジェクトキャッシュへ読み込みます。全メディアを一度に PHP に保持しません。ID によるページ送りで追加・削除によるずれを抑えます。本文や検索語に一致する内容そのものが途中で変わる場合は再検索を推奨します。

### 許可と採らなかった案

画像グループの image の直後に `search_media`（サイト内の画像を探す）を置き、初期拒否にはしません。すべて任せるでは許可、選択保存済みでは新項目として未保存なら拒否。移行処理は入れず、image の意味と初期値は変えません。許可を外すと共通の拒否エラーを返します。OAuth 許可画面は登録項目から生成されるため、新しいラベルが許可／拒否の一覧に自動反映されます。

採らなかった案は、query とページの積集合（代替テキストが空の画像を拾えない）、標準検索だけ（代替テキストとファイル名を検索できない）、本文の表示処理（副作用）、無制限の URL 解決（DB 負荷）、OFFSET と総件数（追加削除によるずれと非可視情報の混入）、画像データの返却（今回の対象外）です。


## AI 生成画像の印

`upload-media` と `request-media-upload` は任意の boolean `ai_generated` を受け付ける。AI が自分で生成した画像だけに JSON の `true` を指定する。利用者が用意した画像や由来が不明な画像では省略する。`false`・省略では印を付けない。大きい画像は URL 発行時にトークン記録へ値を保存し、POST 登録時に使用する。POST の入力では上書きできず、古い記録は指定なしになる。

印は添付メタ `_vk_ai_connector_core_ai_generated` の文字列 `'1'`。REST には登録せず、カスタムフィールド欄にも出さない。タイトル・キャプション・代替テキストには印を入れない。印の保存に失敗しても画像を残して成功を返す。自動削除はしない。

`upload-media`、大きい画像の POST、`search-media`、`get-requested-images` の画像情報は boolean `ai_generated` を返す。`false` は印が無いことを表す。

メディア画面はリストの画像タイトル直下、グリッドの左上に「AI 生成」を表示し、ファイル情報末尾に「AI が生成した画像です。」を表示する。日付の右の独立した由来選択欄で AI 生成だけに絞れる。既存の条件とは AND で合わせ、0 件は標準表示。投稿編集中の画像選択を妨げないため、画像選択モーダルには印と絞り込みを出さない。Core の初期化ガードにより複数製品でも一重登録となる。
