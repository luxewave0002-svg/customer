# Luxe Wave CRM — 電磁波変調サービス 顧客管理サイト

PHP + SQLite。既存 Luxe Wave と同じ構成で、`luxewave.jp/test/crm/` などに独立配置できます。

## ファイル構成
- db.php … DB接続・スキーマ自動生成・認証・共通関数（中核）
- layout.php … 共通ヘッダ/フッタ
- style.css … スタイル
- login.php / logout.php … スタッフログイン
- index.php … 顧客一覧（検索・当月入金状況）
- customer_edit.php … 顧客の新規登録/編集（基本情報・場所10件・写真10枚・開始日時・メモ）
- customer_view.php … 顧客詳細（情報・場所・写真・契約履歴・毎月の入金管理）
- contract_edit.php … 契約の追加/編集/削除（プラン・価格・割引・月額）
- payment_save.php … 入金の月次保存・月額一括セット
- photo_delete.php / customer_delete.php … 削除処理
- staff.php … スタッフ管理（追加・パスワード変更・削除）
- uploads/ … 写真保存先（.htaccess でPHP実行禁止）

## セットアップ
1. 上記の PHP ファイル一式と style.css、uploads/ フォルダをサーバへアップロード。
2. uploads/ に書き込み権限を付与（例 755 か 775）。
3. ブラウザで crm/login.php を開く。初回アクセス時に crm.sqlite が自動生成されます。

## 初期ログイン
- ユーザー名: admin
- パスワード: admin0000

ログイン後すぐ「スタッフ」画面でパスワードを変更し、必要なスタッフを追加してください。

## 運用上の注意（重要）
- crm.sqlite は本番の生データです。サーバへは PHP ファイルのみを再アップロードし、
  crm.sqlite は絶対に上書きしないでください。
- この配布物には crm.sqlite を含めていません（誤上書き防止のため）。

## データ構造
- customers（顧客・開始日時・メモ）
- locations（サービス提供場所 最大10件）
- contracts（契約プラン・価格・割引・月額。1顧客で複数=履歴）
- photos（写真 最大10枚）
- payments（毎月の入金。顧客×年月で1行、予定/入金額/入金日/状態）
