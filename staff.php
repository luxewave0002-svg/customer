<?php
require_once __DIR__ . '/layout.php';
$me = require_login();

$errors = [];
$pdo = db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = $_POST['action'] ?? '';

    if ($action === 'add') {
        $u = trim($_POST['username'] ?? '');
        $p = (string)($_POST['password'] ?? '');
        $dn = trim($_POST['display_name'] ?? '');
        if ($u === '' || $p === '') {
            $errors[] = 'ユーザー名とパスワードは必須です。';
        } elseif (mb_strlen($p) < 6) {
            $errors[] = 'パスワードは6文字以上にしてください。';
        } else {
            try {
                $pdo->prepare('INSERT INTO staff (username,password_hash,display_name) VALUES (?,?,?)')
                    ->execute([$u, password_hash($p, PASSWORD_DEFAULT), $dn]);
                flash_set('スタッフ「' . $u . '」を追加しました。');
                redirect('staff.php');
            } catch (PDOException $e) {
                $errors[] = 'そのユーザー名は既に使われています。';
            }
        }
    }

    if ($action === 'passwd') {
        $sid = (int)($_POST['staff_id'] ?? 0);
        $p = (string)($_POST['password'] ?? '');
        if (mb_strlen($p) < 6) {
            $errors[] = 'パスワードは6文字以上にしてください。';
        } else {
            $pdo->prepare('UPDATE staff SET password_hash=? WHERE id=?')
                ->execute([password_hash($p, PASSWORD_DEFAULT), $sid]);
            flash_set('パスワードを変更しました。');
            redirect('staff.php');
        }
    }

    if ($action === 'delete') {
        $sid = (int)($_POST['staff_id'] ?? 0);
        $total = (int)$pdo->query('SELECT COUNT(*) FROM staff')->fetchColumn();
        if ($sid === (int)$me['id']) {
            $errors[] = 'ログイン中の自分自身は削除できません。';
        } elseif ($total <= 1) {
            $errors[] = '最後のスタッフは削除できません。';
        } else {
            $pdo->prepare('DELETE FROM staff WHERE id=?')->execute([$sid]);
            flash_set('スタッフを削除しました。');
            redirect('staff.php');
        }
    }
}

$staffList = $pdo->query('SELECT id,username,display_name,created_at FROM staff ORDER BY id')->fetchAll();

render_head('スタッフ管理');
if ($f = flash_get()) echo '<div class="flash">' . h($f) . '</div>';
if ($errors) echo '<div class="err">' . implode('<br>', array_map('h', $errors)) . '</div>';
?>
<h1>スタッフ管理</h1>
<p class="sub">この管理サイトにログインできるスタッフ（複数共有）</p>

<div class="panel">
  <h2 style="margin-top:0;border:none">登録スタッフ</h2>
  <table>
    <thead><tr><th>ユーザー名</th><th>表示名</th><th>登録日</th><th class="right">操作</th></tr></thead>
    <tbody>
    <?php foreach ($staffList as $s): ?>
      <tr>
        <td><strong><?= h($s['username']) ?></strong><?= (int)$s['id'] === (int)$me['id'] ? ' <span class="pill">自分</span>' : '' ?></td>
        <td><?= h($s['display_name']) ?: '<span class="muted">—</span>' ?></td>
        <td class="small muted"><?= h($s['created_at']) ?></td>
        <td class="right">
          <details style="display:inline-block;text-align:left">
            <summary class="btn sm" style="list-style:none">PW変更</summary>
            <form method="post" class="row" style="margin-top:8px">
              <?= csrf_field() ?>
              <input type="hidden" name="action" value="passwd">
              <input type="hidden" name="staff_id" value="<?= (int)$s['id'] ?>">
              <input type="password" name="password" placeholder="新パスワード(6文字以上)" style="width:200px" required>
              <button class="btn sm primary" type="submit">変更</button>
            </form>
          </details>
          <?php if ((int)$s['id'] !== (int)$me['id']): ?>
          <form method="post" style="display:inline" onsubmit="return confirm('このスタッフを削除しますか?');">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="delete">
            <input type="hidden" name="staff_id" value="<?= (int)$s['id'] ?>">
            <button class="btn sm danger" type="submit">削除</button>
          </form>
          <?php endif; ?>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</div>

<div class="panel">
  <h2 style="margin-top:0;border:none">スタッフを追加</h2>
  <form method="post">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="add">
    <div class="grid3">
      <div class="field"><label>ユーザー名</label><input type="text" name="username" required></div>
      <div class="field"><label>表示名</label><input type="text" name="display_name"></div>
      <div class="field"><label>パスワード(6文字以上)</label><input type="password" name="password" required></div>
    </div>
    <button class="btn primary" type="submit">追加する</button>
  </form>
</div>
<?php
render_foot();
