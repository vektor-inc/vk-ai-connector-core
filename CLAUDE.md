# VK AI Connect 開発ルール

Claude や Codex などの AI から WordPress サイトの記事を直接編集できるようにするプラグイン。目的の詳細は README.md を参照。

## ディレクトリ構成

- `vk-ai-connect.php`: 開発用の薄いプラグイン起動ファイル。Jetpack Autoloader を読み込み、`Core::init()` を呼ぶ
- `src/Core.php`: 公開の起動入口。フックは一度だけ登録する
- `src/<機能名>/`: PSR-4 クラスの本体（Mcp、OAuth、Content、Media、Diagnostics）
- `assets/`: 管理画面の CSS・JavaScript
- `languages/`: Core 自身が読み込む `vk-ai-connector-core-<locale>.mo`
- `tests/fixtures/plugins/`: 同時有効化の確認用プラグイン 2 つ
- `tests/`: PHPUnit テスト

## コマンド

- `composer install`: Jetpack Autoloader と依存を入れる
- `npm install`: wp-env などを入れる
- `npm run wp-env -- start`: wp-env を起動する
- `npm run phpunit`: PHPUnit をテスト用 `tests-cli` で実行する
- `composer lint`: PHPCS で検査する
- `composer format`: PHPCBF で整形する

## wp-env のポート

`.wp-env.json` にポート番号を書かない。変更は `.wp-env.override.json`（`.gitignore` 済み・コミットしない）で上書きする。

## 規約

- コーディング規約は WordPress Coding Standards に従う（`phpcs.xml.dist`）
- 関数・メソッドには PHPDoc を書き、新規作成・変更したら PHPUnit テストを書く
- changelog は `CHANGELOG.md` に書く。書き方は vk-agents の changelog ルールに従う
