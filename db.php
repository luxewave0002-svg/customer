<?php
/**
 * db.php  —  電磁波変調サービス 顧客管理サイト (Luxe Wave CRM)
 *
 * 全ページ共通の中核ファイル。
 *  - SQLite 接続 (crm.sqlite)
 *  - スキーマの自動マイグレーション (初回アクセス時にテーブル作成)
 *  - スタッフ認証 (複数スタッフ共有)
 *  - CSRF 対策・共通ヘルパー
 *
 * 運用ルール:
 *  crm.sqlite は本番の生データ。サーバへは PHP ファイルのみアップロードし、
 *  crm.sqlite は決して上書きしないこと。
 */

declare(strict_types=1);

date_default_timezone_set('Asia/Tokyo');

// ---- 定数 -------------------------------------------------------------
define('CRM_DB_PATH', __DIR__ . '/crm.sqlite');
define('CRM_UPLOAD_DIR', __DIR__ . '/uploads');
define('CRM_MAX_LOCATIONS', 10);   // サービス提供場所 最大10件
define('CRM_MAX_PHOTOS', 10);      // 写真 最大10枚
define('CRM_MAX_PHOTO_BYTES', 8 * 1024 * 1024); // 1枚あたり最大8MB

// ---- DB 接続 & 自動マイグレーション -----------------------------------
function db(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }
    $pdo = new PDO('sqlite:' . CRM_DB_PATH);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    $pdo->exec('PRAGMA foreign_keys = ON');
    migrate($pdo);
    return $pdo;
}

function migrate(PDO $pdo): void
{
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS staff (
            id            INTEGER PRIMARY KEY AUTOINCREMENT,
            username      TEXT UNIQUE NOT NULL,
            password_hash TEXT NOT NULL,
            display_name  TEXT,
            created_at    TEXT DEFAULT (datetime('now','localtime'))
        );

        CREATE TABLE IF NOT EXISTS customers (
            id             INTEGER PRIMARY KEY AUTOINCREMENT,
            name           TEXT NOT NULL,
            kana           TEXT,
            phone          TEXT,
            email          TEXT,
            address        TEXT,
            start_datetime TEXT,            -- 開始日時
            memo           TEXT,            -- メモ記入欄
            status         TEXT DEFAULT 'active',
            created_at     TEXT DEFAULT (datetime('now','localtime')),
            updated_at     TEXT
        );

        CREATE TABLE IF NOT EXISTS locations (   -- サービス提供場所 (最大10件)
            id          INTEGER PRIMARY KEY AUTOINCREMENT,
            customer_id INTEGER NOT NULL,
            label       TEXT,
            address     TEXT,
            note        TEXT,
            sort_order  INTEGER DEFAULT 0,
            FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE CASCADE
        );

        CREATE TABLE IF NOT EXISTS contracts (   -- 契約プラン/価格/割引 (履歴を複数保持)
            id            INTEGER PRIMARY KEY AUTOINCREMENT,
            customer_id   INTEGER NOT NULL,
            plan_name     TEXT,
            price         INTEGER DEFAULT 0,     -- 基本価格(円)
            discount      INTEGER DEFAULT 0,     -- 割引の数値
            discount_type TEXT DEFAULT 'amount', -- amount(円) / percent(%)
            monthly_fee   INTEGER DEFAULT 0,     -- 月額(定期入金の基準)
            start_date    TEXT,                  -- 契約開始日
            end_date      TEXT,                  -- 契約終了日(任意)
            note          TEXT,
            created_at    TEXT DEFAULT (datetime('now','localtime')),
            FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE CASCADE
        );

        CREATE TABLE IF NOT EXISTS photos (   -- 写真管理 (最大10枚)
            id          INTEGER PRIMARY KEY AUTOINCREMENT,
            customer_id INTEGER NOT NULL,
            filename    TEXT NOT NULL,
            caption     TEXT,
            uploaded_at TEXT DEFAULT (datetime('now','localtime')),
            FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE CASCADE
        );

        CREATE TABLE IF NOT EXISTS payments (  -- 入金管理 (毎月の定期入金)
            id              INTEGER PRIMARY KEY AUTOINCREMENT,
            customer_id     INTEGER NOT NULL,
            ym              TEXT NOT NULL,         -- '2026-07'
            expected_amount INTEGER DEFAULT 0,    -- 予定金額
            paid_amount     INTEGER DEFAULT 0,    -- 入金額
            paid_date       TEXT,                 -- 入金日
            status          TEXT DEFAULT 'unpaid',-- unpaid / partial / paid
            note            TEXT,
            UNIQUE(customer_id, ym),
            FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE CASCADE
        );
    ");

    // 初回のみ管理者アカウントを投入 (username: admin / password: admin0000)
    $count = (int)$pdo->query('SELECT COUNT(*) FROM staff')->fetchColumn();
    if ($count === 0) {
        $stmt = $pdo->prepare(
            'INSERT INTO staff (username, password_hash, display_name) VALUES (?,?,?)'
        );
        $stmt->execute([
            'admin',
            password_hash('admin0000', PASSWORD_DEFAULT),
            '管理者',
        ]);
    }
}

// ---- セッション & 認証 -------------------------------------------------
function start_session(): void
{
    if (session_status() === PHP_SESSION_NONE) {
        session_set_cookie_params(['httponly' => true, 'samesite' => 'Lax']);
        session_start();
    }
}

function current_staff(): ?array
{
    start_session();
    if (empty($_SESSION['staff_id'])) {
        return null;
    }
    static $cache = null;
    if ($cache !== null) {
        return $cache;
    }
    $stmt = db()->prepare('SELECT * FROM staff WHERE id = ?');
    $stmt->execute([$_SESSION['staff_id']]);
    $row = $stmt->fetch();
    $cache = $row ?: null;
    return $cache;
}

function require_login(): array
{
    $staff = current_staff();
    if (!$staff) {
        header('Location: login.php');
        exit;
    }
    return $staff;
}

function login(string $username, string $password): bool
{
    $stmt = db()->prepare('SELECT * FROM staff WHERE username = ?');
    $stmt->execute([$username]);
    $row = $stmt->fetch();
    if ($row && password_verify($password, $row['password_hash'])) {
        start_session();
        session_regenerate_id(true);
        $_SESSION['staff_id'] = (int)$row['id'];
        return true;
    }
    return false;
}

function logout(): void
{
    start_session();
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
    }
    session_destroy();
}

// ---- CSRF -------------------------------------------------------------
function csrf_token(): string
{
    start_session();
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf" value="' . h(csrf_token()) . '">';
}

function csrf_check(): void
{
    start_session();
    $token = $_POST['csrf'] ?? '';
    if (!is_string($token) || !hash_equals($_SESSION['csrf'] ?? '', $token)) {
        http_response_code(400);
        exit('不正なリクエストです (CSRF)。ページを再読み込みしてください。');
    }
}

// ---- 共通ヘルパー -----------------------------------------------------
function h($v): string
{
    return htmlspecialchars((string)($v ?? ''), ENT_QUOTES, 'UTF-8');
}

function redirect(string $url): void
{
    header('Location: ' . $url);
    exit;
}

function yen($n): string
{
    return '¥' . number_format((int)$n);
}

/** 契約の実質価格(割引適用後)を計算 */
function effective_price(array $c): int
{
    $price = (int)($c['price'] ?? 0);
    $d = (int)($c['discount'] ?? 0);
    if (($c['discount_type'] ?? 'amount') === 'percent') {
        $price = (int)round($price * (100 - $d) / 100);
    } else {
        $price -= $d;
    }
    return max(0, $price);
}

/** 顧客1件を取得 */
function find_customer(int $id): ?array
{
    $stmt = db()->prepare('SELECT * FROM customers WHERE id = ?');
    $stmt->execute([$id]);
    $row = $stmt->fetch();
    return $row ?: null;
}

/** 指定顧客・指定年の入金12ヶ月を配列で返す (ym => row) */
function payments_for_year(int $customerId, int $year): array
{
    $stmt = db()->prepare(
        'SELECT * FROM payments WHERE customer_id = ? AND ym LIKE ?'
    );
    $stmt->execute([$customerId, sprintf('%04d-%%', $year)]);
    $map = [];
    foreach ($stmt->fetchAll() as $r) {
        $map[$r['ym']] = $r;
    }
    return $map;
}

function status_label(string $s): string
{
    return match ($s) {
        'paid'    => '入金済み',
        'partial' => '一部入金',
        default   => '未入金',
    };
}
