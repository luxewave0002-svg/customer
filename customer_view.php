<?php
require_once __DIR__ . '/layout.php';
require_login();

$id = (int)($_GET['id'] ?? 0);
$customer = find_customer($id);
if (!$customer) {
    http_response_code(404);
    exit('顧客が見つかりません。');
}

$year = (int)($_GET['year'] ?? date('Y'));
if ($year < 2000 || $year > 2100) $year = (int)date('Y');

// 場所
$st = db()->prepare('SELECT * FROM locations WHERE customer_id=? ORDER BY sort_order');
$st->execute([$id]);
$locs = $st->fetchAll();

// 写真
$st = db()->prepare('SELECT * FROM photos WHERE customer_id=? ORDER BY id');
$st->execute([$id]);
$photos = $st->fetchAll();

// 契約履歴
$st = db()->prepare('SELECT * FROM contracts WHERE customer_id=? ORDER BY COALESCE(start_date,"") DESC, id DESC');
$st->execute([$id]);
$contracts = $st->fetchAll();

// 現在有効な契約(参考): 最新の契約の月額
$activeMonthly = 0;
foreach ($contracts as $c) {
    if ((int)$c['monthly_fee'] > 0) { $activeMonthly = (int)$c['monthly_fee']; break; }
}

// 入金(指定年)
$pay = payments_for_year($id, $year);
$yearPaid = 0; $yearExpected = 0;
foreach ($pay as $r) { $yearPaid += (int)$r['paid_amount']; $yearExpected += (int)$r['expected_amount']; }

render_head('顧客詳細: ' . $customer['name']);
if ($f = flash_get()) echo '<div class="flash">' . h($f) . '</div>';
?>
<div style="display:flex;justify-content:space-between;align-items:flex-start;flex-wrap:wrap;gap:10px">
  <div>
    <h1><?= h($customer['name']) ?>
      <?php if ($customer['status'] === 'inactive'): ?><span class="pill">停止中</span><?php endif; ?>
    </h1>
    <p class="sub">
      <?= $customer['kana'] ? h($customer['kana']) . ' ・ ' : '' ?>
      開始 <?= $customer['start_datetime'] ? h(str_replace('T', ' ', $customer['start_datetime'])) : '未設定' ?>
    </p>
  </div>
  <div class="actions">
    <a class="btn" href="customer_edit.php?id=<?= $id ?>">編集</a>
    <form method="post" action="customer_delete.php" onsubmit="return confirm('この顧客を関連データごと削除します。よろしいですか?');">
      <?= csrf_field() ?>
      <input type="hidden" name="id" value="<?= $id ?>">
      <button class="btn danger" type="submit">削除</button>
    </form>
  </div>
</div>

<!-- 顧客情報 -->
<div class="panel">
  <h2 style="margin-top:0;border:none">顧客情報</h2>
  <div class="grid3">
    <div><div class="small muted">電話</div><?= $customer['phone'] ? h($customer['phone']) : '<span class="muted">—</span>' ?></div>
    <div><div class="small muted">メール</div><?= $customer['email'] ? h($customer['email']) : '<span class="muted">—</span>' ?></div>
    <div><div class="small muted">住所</div><?= $customer['address'] ? h($customer['address']) : '<span class="muted">—</span>' ?></div>
  </div>
  <?php if ($customer['memo']): ?>
  <div style="margin-top:16px">
    <div class="small muted">メモ</div>
    <div style="white-space:pre-wrap"><?= h($customer['memo']) ?></div>
  </div>
  <?php endif; ?>
</div>

<!-- サービス提供場所 -->
<div class="panel">
  <h2 style="margin-top:0;border:none">サービス提供場所（<?= count($locs) ?>件）</h2>
  <?php if (!$locs): ?>
    <p class="muted">未登録</p>
  <?php else: ?>
    <table>
      <thead><tr><th style="width:32px">#</th><th>場所名</th><th>住所</th><th>備考</th></tr></thead>
      <tbody>
      <?php foreach ($locs as $i => $l): ?>
        <tr><td class="muted center"><?= $i + 1 ?></td>
          <td><?= h($l['label']) ?: '<span class="muted">—</span>' ?></td>
          <td><?= h($l['address']) ?: '<span class="muted">—</span>' ?></td>
          <td class="small"><?= h($l['note']) ?></td></tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  <?php endif; ?>
</div>

<!-- 写真 -->
<div class="panel">
  <h2 style="margin-top:0;border:none">写真（<?= count($photos) ?>枚）</h2>
  <?php if (!$photos): ?>
    <p class="muted">未登録 ・ <a href="customer_edit.php?id=<?= $id ?>#photos">写真を追加</a></p>
  <?php else: ?>
    <div class="photos">
      <?php foreach ($photos as $ph): ?>
        <div class="photo"><a href="uploads/<?= h($ph['filename']) ?>" target="_blank">
          <img src="uploads/<?= h($ph['filename']) ?>" alt=""></a></div>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</div>

<!-- 契約履歴 -->
<div class="panel">
  <div style="display:flex;justify-content:space-between;align-items:center">
    <h2 style="margin:0;border:none">契約プラン・価格・割引（履歴 <?= count($contracts) ?>件）</h2>
    <a class="btn sm" href="contract_edit.php?customer_id=<?= $id ?>">＋ 契約を追加</a>
  </div>
  <div class="spacer"></div>
  <?php if (!$contracts): ?>
    <p class="muted">契約が登録されていません。</p>
  <?php else: ?>
    <table>
      <thead><tr><th>プラン</th><th>期間</th><th class="right">価格</th><th class="right">割引</th><th class="right">実質</th><th class="right">月額</th><th class="right">操作</th></tr></thead>
      <tbody>
      <?php foreach ($contracts as $c): ?>
        <tr>
          <td><strong><?= h($c['plan_name']) ?: '<span class="muted">（無題）</span>' ?></strong>
            <?php if ($c['note']): ?><div class="small muted"><?= h($c['note']) ?></div><?php endif; ?></td>
          <td class="small"><?= h($c['start_date']) ?: '—' ?><?= $c['end_date'] ? ' 〜 ' . h($c['end_date']) : '' ?></td>
          <td class="right"><?= yen($c['price']) ?></td>
          <td class="right"><?= (int)$c['discount'] ? ($c['discount_type'] === 'percent' ? (int)$c['discount'] . '%' : yen($c['discount'])) : '—' ?></td>
          <td class="right"><strong><?= yen(effective_price($c)) ?></strong></td>
          <td class="right"><?= (int)$c['monthly_fee'] ? yen($c['monthly_fee']) : '—' ?></td>
          <td class="right">
            <a class="btn sm" href="contract_edit.php?id=<?= (int)$c['id'] ?>&customer_id=<?= $id ?>">編集</a>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  <?php endif; ?>
</div>

<!-- 入金管理(毎月) -->
<div class="panel" id="pay">
  <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:10px">
    <h2 style="margin:0;border:none">入金管理（<?= $year ?>年）</h2>
    <div class="row" style="align-items:center">
      <a class="btn sm ghost" href="?id=<?= $id ?>&year=<?= $year - 1 ?>#pay">◀ <?= $year - 1 ?></a>
      <a class="btn sm ghost" href="?id=<?= $id ?>&year=<?= $year + 1 ?>#pay"><?= $year + 1 ?> ▶</a>
    </div>
  </div>
  <p class="small muted">
    年間 入金 <?= yen($yearPaid) ?> / 予定 <?= yen($yearExpected) ?>
    <?php if ($activeMonthly): ?> ・ 参考月額 <?= yen($activeMonthly) ?><?php endif; ?>
  </p>

  <?php if ($activeMonthly): ?>
  <form method="post" action="payment_save.php" style="margin-bottom:12px">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="bulk_expected">
    <input type="hidden" name="customer_id" value="<?= $id ?>">
    <input type="hidden" name="year" value="<?= $year ?>">
    <input type="hidden" name="amount" value="<?= $activeMonthly ?>">
    <button class="btn sm" type="submit" onclick="return confirm('未入金の各月の予定金額を月額<?= $activeMonthly ?>円で一括セットします。よろしいですか?');">予定金額を月額で一括セット</button>
  </form>
  <?php endif; ?>

  <table>
    <thead><tr><th>月</th><th class="right">予定</th><th class="right">入金額</th><th>入金日</th><th class="center">状態</th><th>メモ</th><th></th></tr></thead>
    <tbody>
    <?php for ($m = 1; $m <= 12; $m++):
      $ym = sprintf('%04d-%02d', $year, $m);
      $r = $pay[$ym] ?? null;
      $st = $r['status'] ?? 'unpaid';
    ?>
      <tr>
        <form method="post" action="payment_save.php">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="save_month">
          <input type="hidden" name="customer_id" value="<?= $id ?>">
          <input type="hidden" name="year" value="<?= $year ?>">
          <input type="hidden" name="ym" value="<?= $ym ?>">
          <td><strong><?= $m ?>月</strong> <span class="badge <?= h($st) ?>" style="margin-left:4px"><?= h(status_label($st)) ?></span></td>
          <td class="right" style="width:110px"><input type="number" name="expected_amount" value="<?= (int)($r['expected_amount'] ?? 0) ?>" style="text-align:right"></td>
          <td class="right" style="width:110px"><input type="number" name="paid_amount" value="<?= (int)($r['paid_amount'] ?? 0) ?>" style="text-align:right"></td>
          <td style="width:150px"><input type="date" name="paid_date" value="<?= h($r['paid_date'] ?? '') ?>"></td>
          <td class="center" style="width:120px">
            <select name="status">
              <option value="unpaid" <?= $st === 'unpaid' ? 'selected' : '' ?>>未入金</option>
              <option value="partial" <?= $st === 'partial' ? 'selected' : '' ?>>一部入金</option>
              <option value="paid" <?= $st === 'paid' ? 'selected' : '' ?>>入金済み</option>
            </select>
          </td>
          <td><input type="text" name="note" value="<?= h($r['note'] ?? '') ?>" placeholder="—"></td>
          <td><button class="btn sm primary" type="submit">保存</button></td>
        </form>
      </tr>
    <?php endfor; ?>
    </tbody>
  </table>
  <p class="small muted">各月の行ごとに「保存」を押すと記録されます。状態は金額に応じて自動判定もされます（予定額以上=入金済み、1円以上=一部入金）。</p>
</div>

<p><a href="index.php">← 顧客一覧へ戻る</a></p>
<?php
render_foot();
