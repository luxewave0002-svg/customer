<?php
require_once __DIR__ . '/layout.php';

if (current_staff()) {
    redirect('index.php');
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $u = trim($_POST['username'] ?? '');
    $p = (string)($_POST['password'] ?? '');
    if (login($u, $p)) {
        redirect('index.php');
    }
    $error = 'ユーザー名またはパスワードが違います。';
}

render_head('ログイン', false);
?>
<div class="login-box">
  <h1>Luxe Wave CRM</h1>
  <?php if ($error): ?><div class="err"><?= h($error) ?></div><?php endif; ?>
  <form method="post">
    <?= csrf_field() ?>
    <div class="field">
      <label>ユーザー名</label>
      <input type="text" name="username" autofocus required>
    </div>
    <div class="field">
      <label>パスワード</label>
      <input type="password" name="password" required>
    </div>
    <button class="btn primary" style="width:100%" type="submit">ログイン</button>
  </form>
</div>
<?php
render_foot();
