# Claude Code から WordPress につなぐ

Claude Code から WordPress につなぐ方法は 2 つあります。

- ログインして「許可」を押す方法（OAuth）: 一般のユーザー向けの形です。下の「ログインして許可する方法」を使います
- アプリケーションパスワード（WordPress 標準の、外部アプリ用のパスワード）で仮につなぐ方法: 検証用です。「仮のつなぎ方（アプリケーションパスワード）」を使います

MCP サーバー（AI がつなぐ入口。以下「窓口」）は、このプラグインが WordPress サイトの中に開きます。

## ログインして許可する方法

仕様は [specification-oauth.md](specification-oauth.md) を参照してください。

### 前提

- WordPress 6.9 以上。PHP 7.4 以上
- このリポジトリで `composer install` を済ませ、プラグインを有効化している
- パーマリンク設定が「基本」以外（「投稿名」など）になっている。「基本」のままだと、許可の手続きの URL が動かず、AI がつなげない。wp-env では自動で「投稿名」に設定される
- サイトが https で公開されている（手元の `localhost` は http でもよい）。https でないサイトでは、WordPress がアプリケーションパスワードを使えないため、AI をつなげない

### 手順

1. 管理者が管理画面の「設定 > VK AI Connector」を開き、「Claude Code・Codex など」にある「AI に貼るメッセージ」の「コピー」を押す。プラグイン一覧の「VK AI Connect」の行の「VK AI Connector」からも開ける。管理者以外は、管理者から接続方法を受け取る
2. Claude Code に、そのメッセージを貼って接続を頼む。手動で追加するときは、同じ画面の「Claude（ウェブ版・アプリ）」にある「AI に伝えるアドレス」をコピーし、次のコマンドに使う。

```bash
claude mcp add --transport http vk-ai-connector-core <コピーしたアドレス>
```

3. Claude Code の `/mcp` で `vk-ai-connector-core` を選び、認証する。ブラウザが開く
4. WordPress のログイン画面が出たら、ログインする
5. 許可画面で、許可を求めている AI の名前（Claude Code）と、できることを確かめて「許可する」を押す

つながると、Claude Code に窓口の道具が出ます。「サイト名と WordPress のバージョンを教えて」と頼んで、返れば成功です。Codex も、同じアドレスを MCP サーバーとして追加して、認証の操作でログインして許可します。

ChatGPT のアプリは、ChatGPT の「プラグイン > 追加 > カスタム MCP サーバーを追加」で、同じアドレスをサーバー URL に入れ、認証は「OAuth」のまま作成します。追加したプラグインの「接続」からログインして許可します。ChatGPT のアプリは OpenAI のサーバーからサイトへアクセスするため、手元の `localhost` にはつなげません。公開したサイトで使います。

### つないである AI を確かめる・切る

管理画面の「プロフィール」の「AI との接続」欄に、自分の接続が出ます。AI を 1 件もつないでいないときは、この欄と「AI に任せる操作」は出ません。単一サイトの管理者は「設定 > VK AI Connector」の「つないである AI」で全ユーザーの接続を確認できます。ほかの人の接続は、その人を編集できる場合にユーザー編集画面でも確認できます。「接続を切る」を押すと、その AI はすぐにサイトを使えなくなります。もう一度使うときは、AI の画面からつなぎ直します。

### つながらないとき（OAuth）

- 「設定 > VK AI Connector」画面の上に赤い注意が出ている: 書かれている理由（アプリケーションパスワードが使えない・パーマリンクが「基本」）を直します。接続の診断も同じ画面にあります
- ブラウザに「つなげませんでした」と出る: AI の画面から、つなぎ直します（許可の手続きの有効期限が切れています）
- 「確認できなかったため、つなげません」と出る: Claude Code・Claude のアプリ・Codex・ChatGPT のアプリ以外の AI は、今はつなげません
- サイトが `/.well-known/` の URL を WordPress に渡さないサーバーの場合は、AI が手続きの場所を見つけられません。確認する URL は `<サイトの URL>/.well-known/oauth-protected-resource` です（JSON が返れば届いています）

### 開発者向け: 通しの確認

`bin/oauth-smoke-test.sh` は、curl だけで、401 の応答から、許可・トークンの発行・道具の実行・接続を切ったあとの 401 までを確かめます。wp-env のポートが 8888 でないときは、サイトの URL を渡します。管理者のパスワードは、引数では渡さず、環境変数 `VK_AI_CONNECTOR_CORE_ADMIN_PASSWORD` に入れるか、聞かれたときに入力します。今回の接続だけを切り、ほかの接続は残ります。

```bash
VK_AI_CONNECTOR_CORE_ADMIN_PASSWORD=<管理者のパスワード> bin/oauth-smoke-test.sh http://localhost:9476
```

Codex の発行元でも確かめるときは、次のように環境変数を付けます。

```bash
VK_AI_CONNECTOR_CORE_ADMIN_PASSWORD=<管理者のパスワード> CLIENT_ID=https://chatgpt.com/oauth/codex/client.json CLIENT_NAME=Codex bin/oauth-smoke-test.sh http://localhost:9476
```

## 仮のつなぎ方（アプリケーションパスワード）

アプリケーションパスワードで、Claude Code から手元の WordPress につなぐ手順です。検証用の仮のつなぎ方です。

## 注意（先にお読みください）

- **権限の範囲**: アプリケーションパスワードは、このプラグインの道具だけに権限を絞るものではありません。標準の窓口には、ほかのプラグインが公開した道具（`meta.mcp.public` または `meta.public` が true のもの）も含まれます。つないだユーザーの権限で、記事の作成・書き換えや画像の検索と登録ができます。検証には、管理者ではなく**投稿者（Author）の専用ユーザー**を使ってください。役割ごとにできることは、下の「役割ごとにできること」を参照してください。
- **公開済みの記事も書き換わります**: `vk-ai-connector-core/update-post` は、公開済みの記事も状態を変えずに書き換えます。書き換えた内容は即座にサイトへ反映されます（公開前の確認はありません）。リビジョン（変更履歴）が有効な投稿では、変更前のタイトル・本文・抜粋を管理画面の履歴から戻せます。スラッグ・分類・アイキャッチはリビジョンの対象外で、履歴からは戻せません。公開済みの記事を書き換える権限を持たせたくないユーザーでは、つながないでください。
- **失効**: 検証が終わったら、発行したアプリケーションパスワードを失効させてください（管理画面の「アプリケーションパスワード」で「取り消す」）。
- **通信の暗号化**: HTTP（http://）の通信は暗号化されません。HTTP で使ってよいのは、同じパソコンの中の接続（`localhost` などのループバック接続）だけです。LAN や外部のサーバーにつなぐときは、検証環境でも HTTPS を使ってください。
- **シェルの履歴**: `claude mcp add` の `--header` に入れた値は、シェルの履歴に残ります。履歴に残したくない場合は、後述の一時ファイルで渡す方法を使ってください。

## 前提

- WordPress 6.9 以上（Abilities API が WordPress 本体に入っているため）。PHP 7.4 以上
- このリポジトリで `composer install` を済ませ、`vendor/autoload_packages.php` がある（無い場合、プラグインは窓口を開かず、何も起きない）
- プラグインを有効化している

窓口の URL は `<サイトの URL>/wp-json/mcp/mcp-adapter-default-server` です。

## 1. アプリケーションパスワードを発行する

管理画面の「ユーザー > プロフィール」の下のほうにある「アプリケーションパスワード」で、名前（例: `claude-code`）を入れて発行します。表示される値は一度しか出ないので控えます。

手で作ったアプリケーションパスワードは接続に数えません。OAuth の接続が 1 件も無いユーザーのプロフィールには「AI に任せる操作」の欄が出ないため、任せる操作は画面から変えられません。

WP-CLI でも発行できます。

```bash
wp user application-password create <ユーザー名> claude-code --porcelain
```

### http:// のサイトで「アプリケーションパスワード」が出ない場合

WordPress は、HTTPS でないサイトでは、アプリケーションパスワードを使えない（欄が出ない・認証が 401 になる）ことが標準の挙動です。ただし、環境の種類が `local` のサイトでは http:// でも使えます。

- wp-env は環境の種類が `local` なので、そのまま使えます（動作確認済み）
- Local などで使えない場合は、`wp-config.php` に `define( 'WP_ENVIRONMENT_TYPE', 'local' );` を足します
- `local` の指定は、通信を暗号化するものではありません。http:// で使ってよいのは、同じパソコンの中の接続（`localhost` など）だけです
- LAN や外部のサーバー上の検証環境では、HTTPS にしてください

## 2. Claude Code に窓口を追加する

認証の値は、ユーザー名とアプリケーションパスワードを `:` でつないで Base64 にしたものです。アプリケーションパスワードは空白区切りで表示されますが、空白はそのまま入れて構いません。

```bash
printf '%s' 'ユーザー名:アプリケーションパスワード' | base64
```

窓口を追加します。

```bash
claude mcp add --transport http vk-ai-connector-core \
  http://localhost:8888/wp-json/mcp/mcp-adapter-default-server \
  --header "Authorization: Basic <上で作った値>"
```

利用者の設定を書き換えずに試すときは、次の内容の一時ファイルを作り、`claude -p --strict-mcp-config --mcp-config <ファイル>` で渡します。終わったらファイルを消します（パスワード相当の値が入っているため、コミットしないでください）。

```json
{
  "mcpServers": {
    "vk-ai-connector-core": {
      "type": "http",
      "url": "http://localhost:8888/wp-json/mcp/mcp-adapter-default-server",
      "headers": { "Authorization": "Basic <上で作った値>" }
    }
  }
}
```

## 3. つながったか確かめる

まず `claude mcp list` で、追加した窓口が `Connected`（接続できている状態）と表示されることを確かめます。

次に Claude Code で「サイト名と WordPress のバージョンを教えて」と頼みます。サイト名と WordPress のバージョンが返れば成功です。

窓口には、MCP Adapter の標準の 3 つの道具（`mcp-adapter-discover-abilities`・`mcp-adapter-get-ability-info`・`mcp-adapter-execute-ability`）が出ます。このプラグインの道具 `vk-ai-connector-core/get-site-info`（サイト名と WordPress のバージョンを返す読み取り専用の道具）は、`mcp-adapter-execute-ability` の `ability_name` に指定して呼ばれます。

### curl で確かめる

```bash
E=http://localhost:8888/wp-json/mcp/mcp-adapter-default-server
H=(-u 'ユーザー名:アプリケーションパスワード' -H 'Content-Type: application/json' -H 'Accept: application/json, text/event-stream')

# 接続の開始。応答ヘッダーの Mcp-Session-Id を控える
curl -si "${H[@]}" -d '{"jsonrpc":"2.0","id":1,"method":"initialize","params":{"protocolVersion":"2025-06-18","capabilities":{},"clientInfo":{"name":"curl","version":"1"}}}' $E

# 以降は -H "Mcp-Session-Id: <控えた値>" を付ける
curl -s "${H[@]}" -H "Mcp-Session-Id: <値>" -d '{"jsonrpc":"2.0","method":"notifications/initialized"}' $E
curl -s "${H[@]}" -H "Mcp-Session-Id: <値>" -d '{"jsonrpc":"2.0","id":2,"method":"tools/list"}' $E
curl -s "${H[@]}" -H "Mcp-Session-Id: <値>" -d '{"jsonrpc":"2.0","id":3,"method":"tools/call","params":{"name":"mcp-adapter-execute-ability","arguments":{"ability_name":"vk-ai-connector-core/get-site-info","parameters":{}}}}' $E
```

## 役割ごとにできること

つないだユーザーの権限で動きます。WordPress 標準の権限の判定に従うため、役割によってできることが変わります。

- 購読者（Subscriber）: サイト名の取得（`get-site-info`）だけ。一覧・記事の取得・作成・書き換え・画像の登録はすべて断られます。検証用には使えません
- 寄稿者（Contributor）: 自分の下書きの作成・取得・書き換えと、自分の下書きのゴミ箱への移動。公開、公開済みの記事の書き換え・ゴミ箱への移動、画像の登録はできません
- 投稿者（Author）: 自分の記事（公開済みを含む）の作成・取得・書き換え・公開・ゴミ箱への移動と、画像の登録。他人の記事と固定ページは扱えません。**検証にはこの役割の専用ユーザーを勧めます**
- 編集者（Editor）: 他人の記事と固定ページも含め、取得・書き換え・作成ができます
- 管理者（Administrator）: 編集者と同じことができ、HTML の制限も外れます

パターンは、投稿を編集できる役割なら一覧・読み取りができます。書き換えは、管理者・編集者が他人のものも含めて、投稿者が自分のもの、寄稿者が自分の未公開のものです。他人の非公開パターンは管理者でも扱えません。

公開とゴミ箱への移動は、`publish-post` と `trash-post` でできます。どちらも、つないだユーザーの権限の範囲だけです。

- 公開（`publish-post`）: その記事を編集でき、かつ公開する権限があるときだけ。寄稿者は公開できません。日時が未来に設定された記事は、予約投稿になってしまうため断ります
- ゴミ箱への移動（`trash-post`）: その記事を削除する権限があるときだけ。サイトでゴミ箱が無効なら断ります
- 記事と画像を完全に削除する道具と、公開の取り消し・予約公開の道具はありません（分類項目の削除は元に戻せません）

`create-draft` は常に下書きを作り、`update-post` は記事の状態を変えません。詳しくは `docs/specification-tools.md` を参照してください。

本文は、HTML を自由に書ける権限（`unfiltered_html`）を持たないユーザー（投稿者・寄稿者）では、保存時に WordPress が `<script>` などの危険なタグを取り除きます。

## 4. 記事の作成と書き換えを頼む

このプラグインの道具（`vk-ai-connector-core/` で始まるもの）で、記事の取得・下書きの作成・書き換え・公開・ゴミ箱への移動、パターンの読み取りと書き換え、画像の検索と登録ができます。

- `list-post-types`: 作れる投稿タイプと、使える分類（カテゴリーなど）の項目の ID を返す
- `get-post`: 記事を 1 件取得する
- `create-draft`: 下書きを作る
- `create-term` / `update-term` / `delete-term`: カテゴリー・タグ・カスタム分類の項目を作成・編集・削除する（削除は元に戻せません）
- `update-post`: 記事を書き換える（指定した項目だけを変え、状態は変えない）
- `publish-post`: 下書き・レビュー待ちの記事を公開する（予約公開・公開の取り消しはできない）
- `trash-post`: 記事をゴミ箱に移す（完全には削除しない。ゴミ箱が無効なサイトでは断る）
- `list-patterns` / `get-pattern`: パターンの一覧と中身を読む（テーマやプラグインに同梱されたパターンは対象外）
- `update-pattern`: パターンの本文を書き換える。同期パターンは、使っているすべてのページにすぐ反映されます。プロフィールの「AI に任せる操作」で「パターンを書き換える」が必要で、公開中の同期パターンには「公開中の記事を書き換える」も必要です
- `request-images`: 利用者が画像をドロップ・貼り付けできるページのリンクを発行する
- `get-requested-images`: そのページで入れられた画像を受け取る
- `search-media`: 言葉や同じサイトの公開ページから既存画像の ID と情報を探す（読み取り専用。画像データは返さない）
- `upload-media`: 小さな画像を登録する
- `request-media-upload`: 写真など大きな画像を、`curl` で送るための送り先 URL を発行する

Claude Code への頼み方の例です。

- 「この内容で、カテゴリー『お知らせ』の下書きを作って」
- 「記事 ID 123 を取得して、冒頭の挨拶文を書き直して」（書き換えの前に、現在の内容を取得させます）
- 「記事 ID 123 の抜粋だけを、次の文に変えて」（指定していない項目は変わりません）
- 「この画像を代替テキスト付きで登録して、記事 ID 123 のアイキャッチにして」

書き換えのあとは、管理画面の編集画面で内容を確認してください。思っていた内容と違うときは、リビジョンが有効な投稿なら、編集画面の「リビジョン」からタイトル・本文・抜粋を前の版に戻せます。スラッグ・分類・アイキャッチは対象外なので、手で戻してください。

### 画像の送り方（2 つ）

- 小さい画像（ロゴ・アイコンなど。既定で 100 KB まで）: `upload-media` に、画像を base64 にした文字列を渡して登録します。AI が長い文字列を書き出す必要があるため、写真には向きません
- 写真などの大きい画像（既定で 20 MB まで。サーバーのアップロード上限を超える大きさは不可）: `request-media-upload` で、1 回だけ・10 分だけ使える送り先 URL を発行します。Claude Code が手元で `curl` を実行して、そこへファイルを送ります。`curl` を実行できない環境（Claude のアプリなど）では使えません

どちらも JPEG・PNG・GIF・WebP だけを受け付けます。SVG と、中身が画像でないファイルは断られます。代替テキストは、画像を登録する道具の `alt_text` で渡します（`curl` で送る方法では、先に `request-media-upload` で渡します）。

送り先 URL は、URL を知っている人なら誰でも 1 回だけ使えます（URL 自体が合言葉です）。発行したユーザーの権限で登録され、使うか期限が切れると使えなくなります。URL を他人に見せないでください。

## つながらないとき

- 401: アプリケーションパスワードが使えない状態です。上の「http:// のサイトで…」を確認します。ユーザー名とパスワードの組み合わせ違いも確認します
- 404: プラグインが有効でない、または `vendor/autoload_packages.php` が無く窓口が開いていません。`composer install` を実行します
- 道具が見つからない: ログインしているユーザーに `read` 権限があるか確認します
- 「権限がない」と断られる: 上の「役割ごとにできること」を確認します。断られたときのメッセージに、実際の値と次にすることが書かれています
