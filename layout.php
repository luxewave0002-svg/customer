<?php
require_once __DIR__ . '/db.php';

function render_head(string $title, bool $showNav = true): void
{
    $staff = current_staff();
    ?><!DOCTYPE html>
<html lang="ja">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= h($title) ?> | Luxe Wave CRM</title>
<link rel="stylesheet" href="style.css">
</head>
<body>
<?php if ($showNav && $staff): ?>
<header class="topbar">
  <a class="brand" href="index.php">Luxe Wave <span>顧客管理</span></a>
  <nav>
    <a href="index.php">顧客一覧</a>
    <a href="customer_edit.php">新規登録</a>
    <a href="staff.php">スタッフ</a>
  </nav>
  <div class="me">
    <span><?= h($staff['display_name'] ?: $staff['username']) ?></span>
    <a class="logout" href="logout.php">ログアウト</a>
  </div>
</header>
<?php endif; ?>
<main class="wrap">
<?php
}

function render_foot(): void
{
    ?>
</main>
<footer class="foot">電磁波変調サービス 顧客管理システム</footer>
</body>
</html>
<?php
}

function flash_set(string $msg): void
{
    start_session();
    $_SESSION['flash'] = $msg;
}

function flash_get(): ?string
{
    start_session();
    if (!empty($_SESSION['flash'])) {
        $m = $_SESSION['flash'];
        unset($_SESSION['flash']);
        return $m;
    }
    return null;
}
