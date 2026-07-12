<?php
require_once __DIR__ . '/layout.php';
require_login();

$q = trim($_GET['q'] ?? '');
$thisYm = date('Y-m');

if ($q !== '') {
    $stmt = db()->prepare(
        "SELECT * FROM customers
         WHERE name LIKE :kw OR kana LIKE :kw OR phone LIKE :kw OR email LIKE :kw OR address LIKE :kw
         ORDER BY id DESC"
    );
    $stmt->execute([':kw' => '%' . $q . '%']);
} else {
    $stmt = db()->query('SELECT * FROM customers ORDER BY id DESC');
}
$customers = $stmt->fetchAll();

// 各顧客の当月入金ステータスをまとめて取得
$payMap = [];
if ($customers) {
    $ids = array_column($customers, 'id');
    $in = implode(',', array_fill(0, count($ids), '?'));
    $ps = db()->prepare("SELECT customer_id, status, paid_amount, expected_amount FROM payments WHERE ym = ? AND customer_id IN ($in)");
    $ps->execute(array_merge([$thisYm], $ids));
    foreach ($ps->fetchAll() as $r) {
        $payMap[$r['customer_id']] = $r;
    }
}

render_head('顧客一覧');
if ($f = flash_get()) echo '<div class="flash">' . h($f) . '</div>';
?>
<h1>顧客一覧</h1>
<p class="sub">登録 <?= count($customers) ?> 件<?= $q !== '' ? '（「' . h($q) . '」で検索）' : '' ?> ・ 当月 <?= h($thisYm) ?> の入金状況を表示</p>

<div class="panel">
  <form method="get" class="row">
    <div style="flex:1">
      <input type="text" name="q" value="<?= h($q) ?>" placeholder="氏名・フリガナ・電話・メール・住所で検索">
    </div>
    <button class="btn primary" type="submit">検索</button>
    <?php if ($q !== ''): ?><a class="btn ghost" href="index.php">クリア</a><?php endif; ?>
    <a class="btn" href="customer_edit.php">＋ 新規顧客</a>
  </form>
</div>

<div class="panel">
<?php if (!$customers): ?>
  <p class="muted">顧客がまだ登録されていません。「＋ 新規顧客」から登録してください。</p>
<?php else: ?>
  <table>
    <thead>
      <tr>
        <th>氏名</th>
        <th>連絡先</th>
        <th>開始日時</th>
        <th class="center">当月入金</th>
        <th class="right">操作</th>
      </tr>
    </thead>
    <tbody>
      <?php foreach ($customers as $c):
        $p = $payMap[$c['id']] ?? null;
        $st = $p['status'] ?? 'unpaid';
      ?>
      <tr>
        <td>
          <a href="customer_view.php?id=<?= (int)$c['id'] ?>"><strong><?= h($c['name']) ?></strong></a>
          <?php if ($c['kana']): ?><div class="small muted"><?= h($c['kana']) ?></div><?php endif; ?>
        </td>
        <td class="small">
          <?= $c['phone'] ? h($c['phone']) : '' ?>
          <?php if ($c['email']): ?><div class="muted"><?= h($c['email']) ?></div><?php endif; ?>
        </td>
        <td class="small"><?= $c['start_datetime'] ? h(str_replace('T', ' ', $c['start_datetime'])) : '<span class="muted">未設定</span>' ?></td>
        <td class="center">
          <span class="badge <?= h($st) ?>"><?= h(status_label($st)) ?></span>
          <?php if ($p && (int)$p['expected_amount'] > 0): ?>
            <div class="small muted"><?= yen($p['paid_amount']) ?> / <?= yen($p['expected_amount']) ?></div>
          <?php endif; ?>
        </td>
        <td class="right">
          <a class="btn sm" href="customer_view.php?id=<?= (int)$c['id'] ?>">詳細</a>
          <a class="btn sm" href="customer_edit.php?id=<?= (int)$c['id'] ?>">編集</a>
        </td>
      </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
<?php endif; ?>
</div>
<?php
render_foot();
