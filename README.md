# VK AI Connect

Claude や Codex などの AI から WordPress サイトの記事を編集できるようにする、プラグイン同梱用のライブラリです。リポジトリ直下の `vk-ai-connect.php` は開発・検証用の薄い起動ファイルです。

このライブラリを使うサイトに、別のプラグインから AI 向けの道具を追加したい場合は [自分の道具を追加する](#自分の道具を追加する他プラグインの開発者向け) を参照してください。

## 何を解決したいか

今、AI から WordPress の記事を書き換えるには、開発者向けの準備が要ります。たとえば社内で使っている Vektor Inc Post Updater（vektor-inc.co.jp に記事を投稿するためのプラグイン）では、次の作業が必要です。

- 管理画面でシークレットトークン（合言葉になる長い文字列）を発行する
- トークンを、手元のパソコンの決まった場所に保存する
- 専用のスクリプトを手元に置く

一般のユーザーには敷居が高いので、次の 3 手順だけで済むようにします。

1. WordPress に VK AI Connect を入れる
2. Claude（または Codex）に、自分のサイトの URL を教える
3. WordPress のログイン画面が出るので、ログインして「許可」を押す

トークンの受け渡しは AI とサイトが裏で行い、ユーザーはトークンを見ません。

## 登場するもの

| 名前 | 役割 |
|---|---|
| AI（Claude Code・Claude のアプリ・Codex・ChatGPT のアプリ） | ユーザーの指示を受けて、サイトの道具を使う側。ユーザー自身の契約（サブスクリプション）で動く |
| VK AI Connect（このプラグイン） | サイトの中に、AI 向けの窓口を開く。道具の登録と、ログインして「許可」の手続きを受け持つ |
| MCP | AI に外部の道具をつなぐための共通規格。パソコンの USB 端子にあたる |
| MCP サーバー | AI に道具を貸し出す窓口。このプラグインを入れたサイト自身が MCP サーバーになる |
| Abilities API | プラグインが「できること」を登録する WordPress 本体の仕組み（WordPress 6.9 から） |
| MCP Adapter | Abilities API に登録した「できること」を、MCP の道具として外に出す WordPress 公式のライブラリ（`wordpress/mcp-adapter`） |
| OAuth | 「ログインして許可ボタンを押す」方式の入館手続き。Google アカウントで他のサービスにログインするときと同じ仕組み |

```
ユーザーの AI（Claude / Codex）
        │  MCP（HTTP）
        ▼
ユーザーの WordPress サイト
  └─ VK AI Connect
       ├─ 窓口（MCP Adapter）
       ├─ ログインして「許可」（OAuth）
       └─ 道具（下書きの作成・書き換え・公開・ゴミ箱への移動・パターンの読み取り・書き換え・画像の検索・登録 など）
```

通信は、ユーザーの AI とユーザーのサイトの間だけで行います。ベクトルのサーバーは間に入りません。中継サーバーの運用も、ユーザーのデータを預かることも不要です。

## このプラグインが受け持つこと

1. **つなぐ部分**: AI からの接続を受け付ける窓口と、ログインして「許可」の手続き
2. **基本の道具**: 下書きの作成、記事の書き換え、記事の公開、ゴミ箱への移動、画像の検索（`search-media`）と登録（詳しくは `docs/specification-tools.md`）

`search-media` は、言葉や同じサイトの公開ページから既存画像を探す読み取り専用の道具です。返された ID はアイキャッチ（`featured_media`）や本文に使えます。画像データは返しません。プロフィールの「画像 > サイト内の画像を探す」で許可を変更できます。

ブロックを崩さずに組む、ブロックパターンでページを作る、といった「つないだ後の価値」は、このリポジトリでは扱いません。Abilities API は道具の登録をプラグインごとに分けられるので、VK Site Builder などが自分の道具を別に登録できます。

## 材料

- **窓口**: WordPress 公式の MCP Adapter（`wordpress/mcp-adapter`、2026-11 時点で 0.7.2）に乗る
- **ログインして「許可」**: 既存のライブラリ `wp-media/mcp-oauth`（MCP Adapter 向けの OAuth 層、GPL-2.0+）を同梱して使う（組み込み済み。仕様は [docs/specification-oauth.md](docs/specification-oauth.md)）
- **基本の道具**: Vektor Inc Post Updater の処理（下書きの作成・画像の登録・公開）を移して使う

## 使用しているライブラリ

このプラグインは、次の 5 つのライブラリを同梱して使っています。

| ライブラリ | 何をするものか | 作者 | ライセンス |
|---|---|---|---|
| [wordpress/mcp-adapter](https://github.com/WordPress/mcp-adapter) | WordPress の Abilities API に登録された道具を、MCP の道具・リソース・プロンプトとして AI に公開する窓口 | WordPress AI Team | GPL-2.0-or-later |
| [wp-media/mcp-oauth](https://github.com/wp-media/mcp-oauth) | MCP Adapter にログインして「許可」の手続き（OAuth）を足す層 | WP Media | GPL-2.0+ |
| [automattic/jetpack-autoloader](https://github.com/Automattic/jetpack-autoloader) | 複数のプラグインが同じライブラリを同梱していても、最新版だけを読み込むオートローダー | Automattic | GPL-2.0-or-later |
| [wordpress/php-mcp-schema](https://github.com/WordPress/php-mcp-schema) | MCP の仕様どおりのデータの型を PHP で扱うライブラリ（MCP Adapter が必要とする） | WordPress | GPL-2.0-or-later |
| [wp-media/apply-filters-typed](https://github.com/wp-media/apply-filters-typed) | WordPress のフィルターの値を、型を保ったまま安全に受け取るライブラリ（mcp-oauth が必要とする） | WP Media | GPL-3.0-or-later |

## 関連

- Claude Code からのつなぎ方: [docs/connect-claude-code.md](docs/connect-claude-code.md)
- 構想メモ: `vk-ai-editmate` リポジトリの `docs/local-agent-concept.md`（「方式 C: プラグイン内蔵 Remote MCP」がこのプラグインにあたる）
- 流用元: `vektor-inc-post-updater` リポジトリ

## ライブラリの構成と同時有効化の確認

`vektor-inc/vk-ai-connector-core` は Composer の `library` パッケージです。`VektorInc\AiConnectorCore\Core::init()` が唯一の起動入口で、フックを一度だけ登録します。`src/` の PSR-4 クラスと MCP Adapter・OAuth の依存は Jetpack Autoloader が読み込みます。Core の翻訳は `languages/vk-ai-connector-core-<locale>.mo` から読み込みます。

`composer install` と `npm install` の後、`.wp-env.override.json` に `{"port": 9596, "testsPort": 9597}` を書いて `npx wp-env start` を実行してください。`.wp-env.json` は本体と `tests/fixtures/plugins/` の確認用プラグイン A・B を有効化します。`npx wp-env run cli wp plugin list` で3つが active であることを確認します。`npx wp-env run cli wp eval 'print_r( array_keys( rest_get_server()->get_routes() ) );'` で `vk-ai-connector-core/v1` の画像アップロード・診断ルートが1本ずつあることを確認できます。管理画面の「設定 > VK AI Connector」も1件です。

PHPUnit は `npx wp-env run tests-cli --env-cwd="wp-content/plugins/$(basename "$PWD")" vendor/bin/phpunit -c phpunit.xml.dist` で実行します。終了後は `npx wp-env stop` を実行します。MCP の窓口 URL は `/mcp/mcp-oauth-server` のままです。

カテゴリー・タグ・REST 公開されたカスタム分類の項目は `create-term`・`update-term`・`delete-term` で操作できます。`list-post-types` で分類名と項目 ID・親 ID を確認し、記事に付ける項目がなければ `create-term` で作成してください。項目の削除は元に戻せません。既定の項目は保護され、使用中または子を持つ項目は人に確認してから `confirmed: true` で削除します。プロフィールの「AI に任せる操作」で作成・編集と削除を個別に許可できます。詳細は [道具の仕様](docs/specification-tools.md) を参照してください。

パターンは `list-patterns`・`get-pattern` で読み、`update-pattern` で本文を書き換えられます。書き換えにはプロフィールの「パターンを書き換える」が必要で、公開中の同期パターンと、公開中などで参照されている同期していないパターンには「公開中の記事を書き換える」も必要です。詳細は [道具の仕様](docs/specification-tools.md#パターンの操作issue-76) を参照してください。

ウィジェットエリアは `list-widget-areas`・`get-widget-area` で確認し、`add-widget-blocks`・`update-block-widget`・`delete-widget` で編集できます。外観を編集できる権限と、プロフィールの「AI に任せる操作」の許可が必要です。ブロックウィジェットの書き換えは元に戻せません。削除したウィジェットは「使用停止中のウィジェット」へ移ります。詳細は [道具の仕様](docs/specification-tools.md#ウィジェットの操作issue-78) を参照してください。

## 自分の道具を追加する（他プラグインの開発者向け）

VK AI Connector など、この Core を同梱したプラグインが有効なサイトでは、別のプラグインから AI 向けの道具を追加できます。接続（MCP・OAuth）を作る必要はありません。追加した操作は、プロフィールの「AI に任せる操作」（AI をつないでいるユーザーに表示）と OAuth 許可画面に表示できます。WordPress 6.9 以上が必要です。

道具は、WordPress の Abilities API（プラグインが「できること」を登録する仕組み）のアビリティとして作ります。

### 守ること

| すること | しないとどうなるか |
|---|---|
| アビリティに `meta.mcp.public`（または `meta.public`）を `true` で付ける | AI の道具一覧に出ません |
| `vk_ai_connector_core_permissions_init` の中で `Permissions::register_item()` を呼ぶ | 設定画面に項目が出ず、`Permissions::check()` が常に拒否します |
| `permission_callback` で WordPress の権限を確認したあと、`Permissions::check()` を返す | 設定画面でチェックを外しても、AI が実行できます |
| 扱う対象（投稿タイプ・カスタムフィールドのキーなど）を限定する | 他のプラグインの内部データや個人情報まで読み書きできてしまいます |
| `Permissions` クラスが無いときはアビリティを登録しない | Core を同梱したプラグインを無効にした状態で道具を呼ぶと Fatal Error になります（クラスが無ければ確認を飛ばす書き方にすると、利用者の許可設定を通さない道具が残ります） |

### サンプル

投稿のカスタムフィールド `event_price`（価格）を、AI が読み書きできるようにするプラグインです。次の内容を `wp-content/plugins/my-event-price/my-event-price.php` に保存して有効化します。

```php
<?php
/**
 * Plugin Name: My Event Price
 * Description: AI が投稿の価格（event_price）を読み書きする道具を追加します。
 * Version: 0.1.0
 * Requires at least: 6.9
 */

defined( 'ABSPATH' ) || exit;

// 「AI に任せる操作」に表示する項目を登録する。
add_action(
	'vk_ai_connector_core_permissions_init',
	function () {
		$common = array(
			'group'       => 'my-event-price',
			'group_label' => '価格',
		);
		\VektorInc\AiConnectorCore\Permissions::register_item(
			'my-event-price/get-price',
			$common + array(
				'label' => '価格を読み取る',
				'note'  => '',
			)
		);
		\VektorInc\AiConnectorCore\Permissions::register_item(
			'my-event-price/update-price',
			$common + array(
				'label'          => '価格を書き換える',
				'note'           => '公開中の投稿では、すぐサイトに反映されます。',
				// 「すべて任せる」の利用者も、自分でオンにするまで使えない。
				'default_denied' => true,
			)
		);
	}
);

// アビリティをまとめるカテゴリーを登録する。
add_action(
	'wp_abilities_api_categories_init',
	function () {
		wp_register_ability_category(
			'my-event-price',
			array(
				'label'       => '価格',
				'description' => '投稿の価格を扱います。',
			)
		);
	}
);

// AI が呼ぶ道具を登録する。
add_action(
	'wp_abilities_api_init',
	function () {
		// Core が無いと利用者の許可を確認できないため、登録しない。
		if ( ! class_exists( '\VektorInc\AiConnectorCore\Permissions' ) ) {
			return;
		}

		// 対象の投稿を編集できる権限を確認してから、利用者の許可を確認する。
		$permission = function ( $key ) {
			return function ( $input ) use ( $key ) {
				$post_id = isset( $input['post_id'] ) ? (int) $input['post_id'] : 0;
				if ( 'post' !== get_post_type( $post_id ) || ! current_user_can( 'edit_post', $post_id ) ) {
					return false;
				}
				return \VektorInc\AiConnectorCore\Permissions::check( get_current_user_id(), $key );
			};
		};

		$post_id = array(
			'type'        => 'integer',
			'description' => '投稿の ID',
		);
		$price   = array(
			'type'        => 'integer',
			'minimum'     => 0,
			'description' => '価格（円）',
		);

		wp_register_ability(
			'my-event-price/get-price',
			array(
				'label'               => '価格を読み取る',
				'description'         => '投稿の価格（カスタムフィールド event_price）を返します。未設定は空文字です。',
				'category'            => 'my-event-price',
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array( 'post_id' => $post_id ),
					'required'   => array( 'post_id' ),
				),
				'permission_callback' => $permission( 'my-event-price/get-price' ),
				'execute_callback'    => function ( $input ) {
					return array( 'price' => (string) get_post_meta( (int) $input['post_id'], 'event_price', true ) );
				},
				'meta'                => array(
					'mcp'         => array( 'public' => true ),
					'annotations' => array( 'readonly' => true ),
				),
			)
		);

		wp_register_ability(
			'my-event-price/update-price',
			array(
				'label'               => '価格を書き換える',
				'description'         => '投稿の価格（カスタムフィールド event_price）を書き換えます。',
				'category'            => 'my-event-price',
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array(
						'post_id' => $post_id,
						'price'   => $price,
					),
					'required'   => array( 'post_id', 'price' ),
				),
				'permission_callback' => $permission( 'my-event-price/update-price' ),
				'execute_callback'    => function ( $input ) {
					$id = (int) $input['post_id'];
					update_post_meta( $id, 'event_price', absint( $input['price'] ) );
					return array( 'price' => (string) get_post_meta( $id, 'event_price', true ) );
				},
				'meta'                => array(
					'mcp'         => array( 'public' => true ),
					'annotations' => array( 'readonly' => false ),
				),
			)
		);
	}
);
```

追加した道具の名前は、MCP の道具一覧（`tools/list`）には直接出ません。AI は `discover-abilities`（道具を探す道具）で見つけて、`execute-ability`（見つけた道具を実行する道具）で呼びます。

### AI に作ってもらう場合

次のように依頼します。`◯◯◯` は扱いたい内容に置き換えます。

```
MCP で ◯◯◯ のカスタムフィールドを読み書きできる WordPress プラグインを作ってください。
https://github.com/vektor-inc/vk-ai-connector は有効化してあるので、接続部分は作らないでください。
https://github.com/vektor-inc/vk-ai-connector-core の README「自分の道具を追加する」に従ってください。
対象の投稿タイプ: ◯◯◯
対象のフィールド（キー名・内容・型）: ◯◯◯
```

### 操作許可の約束

`register_item()` の引数は `group`、`group_label`、`label`、`note`、任意の `ability` と `default_denied`（省略時 false）です。`default_denied` が true の項目は、「すべて任せる」でもオンにするまで拒否します。無効化中のプラグインの設定は保持され、再有効化すると戻ります。

`note` は、任せる操作の設定画面と、OAuth 許可画面の項目の下に表示されます。許可画面の「元に戻せない操作」の一覧には、追加した操作は載りません。元に戻せない操作は、その旨を `note` に書いてください（例: `削除したデータは元に戻せません。`）。

キーの形式、予約語、文言と既定値の約束は [操作許可 API の仕様](docs/specification-tools.md#他プラグインの-ai-操作許可issue-45) を参照してください。確認用プラグインは `tests/fixtures/plugins/vk-ai-connector-core-permissions/` にあります。

### 接続画面を開ける能力を追加する

同梱するプラグインから、独自能力を持つ利用者にも接続画面を公開できます。メニュー生成より前に登録し、REST リクエストでも読み込まれる場所（プラグインの起動処理など）に置いてください。

```php
add_filter( 'vk_ai_connector_core_connections_page_capabilities', function ( $capabilities ) {
    $capabilities[] = 'manage_store_connections';
    return $capabilities;
} );
```

能力自体は同梱先でロールなどに付与してください。管理者は引き続き設定メニューから、追加能力の利用者はプロフィールメニューから開きます。アクセス可否は `Core::can_access_connections_page()`、入口 URL は `Core::get_connections_url()` で取得できます。この追加は、他人の接続操作・AI の操作・接続の診断の権限を付与しません。 `list_users` を持つ管理者以外の利用者では「ユーザー」メニューの下に出ます。
