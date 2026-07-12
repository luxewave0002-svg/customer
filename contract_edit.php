<?php
require_once __DIR__ . '/layout.php';
require_login();

$customerId = (int)($_GET['customer_id'] ?? $_POST['customer_id'] ?? 0);
$customer = find_customer($customerId);
if (!$customer) { http_response_code(404); exit('顧客が見つかりません。'); }

$id = (int)($_GET['id'] ?? $_POST['id'] ?? 0);
$contract = null;
if ($id) {
    $st = db()->prepare('SELECT * FROM contracts WHERE id=? AND customer_id=?');
    $st->execute([$id, $customerId]);
    $contract = $st->fetch() ?: null;
}
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = $_POST['action'] ?? '';

    if ($action === 'delete' && $contract) {
        db()->prepare('DELETE FROM contracts WHERE id=?')->execute([$id]);
        flash_set('契約を削除しました。');
        redirect('customer_view.php?id=' . $customerId);
    }

    if ($action === 'save') {
        $f = [
            'plan_name'     => trim($_POST['plan_name'] ?? ''),
            'price'         => (int)($_POST['price'] ?? 0),
            'discount'      => (int)($_POST['discount'] ?? 0),
            'discount_type' => ($_POST['discount_type'] ?? 'amount') === 'percent' ? 'percent' : 'amount',
            'monthly_fee'   => (int)($_POST['monthly_fee'] ?? 0),
            'start_date'    => trim($_POST['start_date'] ?? ''),
            'end_date'      => trim($_POST['end_date'] ?? ''),
            'note'          => trim($_POST['note'] ?? ''),
        ];
        if ($f['plan_name'] === '' && $f['price'] === 0 && $f['monthly_fee'] === 0) {
            $errors[] = 'プラン名か価格、月額のいずれかは入力してください。';
        }
        if (!$errors) {
            if ($contract) {
                $st = db()->prepare(
                    'UPDATE contracts SET plan_name=:plan_name,price=:price,discount=:discount,
                     discount_type=:discount_type,monthly_fee=:monthly_fee,start_date=:start_date,
                     end_date=:end_date,note=:note WHERE id=:id'
                );
                $st->execute($f + [':id' => $id]);
                flash_set('契約を更新しました。');
            } else {
                $st = db()->prepare(
                    'INSERT INTO contracts (customer_id,plan_name,price,discount,discount_type,monthly_fee,start_date,end_date,note)
                     VALUES (:customer_id,:plan_name,:price,:discount,:discount_type,:monthly_fee,:start_date,:end_date,:note)'
                );
                $st->execute($f + [':customer_id' => $customerId]);
                flash_set('契約を追加しました。');
            }
            redirect('customer_view.php?id=' . $customerId);
        }
    }
}

render_head($contract ? '契約編集' : '契約追加');
?>
<h1><?= $contract ? '契約編集' : '契約追加' ?></h1>
<p class="sub">顧客: <a href="customer_view.php?id=<?= $customerId ?>"><?= h($customer['name']) ?></a></p>

<?php if ($errors): ?><div class="err"><?= implode('<br>', array_map('h', $errors)) ?></div><?php endif; ?>

<form method="post" class="panel">
  <?= csrf_field() ?>
  <input type="hidden" name="action" value="save">
  <input type="hidden" name="customer_id" value="<?= $customerId ?>">
  <?php if ($contract): ?><input type="hidden" name="id" value="<?= $id ?>"><?php endif; ?>

  <div class="field"><label>契約プラン名</label>
    <input type="text" name="plan_name" value="<?= h($contract['plan_name'] ?? '') ?>" placeholder="例: 電磁波変調 スタンダード"></div>

  <div class="grid3">
    <div class="field"><label>基本価格（円）</label>
      <input type="number" name="price" value="<?= (int)($contract['price'] ?? 0) ?>"></div>
    <div class="field"><label>割引</label>
      <input type="number" name="discount" value="<?= (int)($contract['discount'] ?? 0) ?>"></div>
    <div class="field"><label>割引種別</label>
      <select name="discount_type">
        <option value="amount" <?= ($contract['discount_type'] ?? 'amount') === 'amount' ? 'selected' : '' ?>>円引き</option>
        <option value="percent" <?= ($contract['discount_type'] ?? '') === 'percent' ? 'selected' : '' ?>>％引き</option>
      </select></div>
  </div>

  <div class="grid3">
    <div class="field"><label>月額（定期入金の基準・円）</label>
      <input type="number" name="monthly_fee" value="<?= (int)($contract['monthly_fee'] ?? 0) ?>"></div>
    <div class="field"><label>契約開始日</label>
      <input type="date" name="start_date" value="<?= h($contract['start_date'] ?? '') ?>"></div>
    <div class="field"><label>契約終了日（任意）</label>
      <input type="date" name="end_date" value="<?= h($contract['end_date'] ?? '') ?>"></div>
  </div>

  <div class="field"><label>備考</label>
    <textarea name="note" rows="3"><?= h($contract['note'] ?? '') ?></textarea></div>

  <div class="actions">
    <button class="btn primary" type="submit"><?= $contract ? '更新する' : '追加する' ?></button>
    <a class="btn ghost" href="customer_view.php?id=<?= $customerId ?>">キャンセル</a>
  </div>
</form>

<?php if ($contract): ?>
<form method="post" onsubmit="return confirm('この契約を削除しますか?');">
  <?= csrf_field() ?>
  <input type="hidden" name="action" value="delete">
  <input type="hidden" name="customer_id" value="<?= $customerId ?>">
  <input type="hidden" name="id" value="<?= $id ?>">
  <button class="btn danger" type="submit">この契約を削除</button>
</form>
<?php endif; ?>
<?php
render_foot();
