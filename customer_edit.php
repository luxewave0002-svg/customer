<?php
require_once __DIR__ . '/layout.php';
require_login();

$id = (int)($_GET['id'] ?? 0);
$customer = $id ? find_customer($id) : null;
if ($id && !$customer) {
    http_response_code(404);
    exit('顧客が見つかりません。');
}
$errors = [];

// ---- 保存処理 ---------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'save_customer') {
    csrf_check();
    $name = trim($_POST['name'] ?? '');
    if ($name === '') {
        $errors[] = '氏名は必須です。';
    }
    $fields = [
        'name'           => $name,
        'kana'           => trim($_POST['kana'] ?? ''),
        'phone'          => trim($_POST['phone'] ?? ''),
        'email'          => trim($_POST['email'] ?? ''),
        'address'        => trim($_POST['address'] ?? ''),
        'start_datetime' => trim($_POST['start_datetime'] ?? ''),
        'memo'           => trim($_POST['memo'] ?? ''),
        'status'         => ($_POST['status'] ?? 'active') === 'inactive' ? 'inactive' : 'active',
    ];

    if (!$errors) {
        $pdo = db();
        if ($id) {
            $stmt = $pdo->prepare(
                "UPDATE customers SET name=:name,kana=:kana,phone=:phone,email=:email,
                 address=:address,start_datetime=:start_datetime,memo=:memo,status=:status,
                 updated_at=datetime('now','localtime') WHERE id=:id"
            );
            $stmt->execute($fields + [':id' => $id]);
        } else {
            $stmt = $pdo->prepare(
                "INSERT INTO customers (name,kana,phone,email,address,start_datetime,memo,status)
                 VALUES (:name,:kana,:phone,:email,:address,:start_datetime,:memo,:status)"
            );
            $stmt->execute($fields);
            $id = (int)$pdo->lastInsertId();
        }

        // サービス提供場所 (最大10件): 一旦削除して非空行を再登録
        $pdo->prepare('DELETE FROM locations WHERE customer_id=?')->execute([$id]);
        $labels = $_POST['loc_label'] ?? [];
        $addrs  = $_POST['loc_address'] ?? [];
        $notes  = $_POST['loc_note'] ?? [];
        $ins = $pdo->prepare(
            'INSERT INTO locations (customer_id,label,address,note,sort_order) VALUES (?,?,?,?,?)'
        );
        $order = 0;
        for ($i = 0; $i < CRM_MAX_LOCATIONS; $i++) {
            $l = trim($labels[$i] ?? '');
            $a = trim($addrs[$i] ?? '');
            $n = trim($notes[$i] ?? '');
            if ($l === '' && $a === '' && $n === '') {
                continue;
            }
            $ins->execute([$id, $l, $a, $n, $order++]);
        }

        flash_set($customer ? '顧客情報を更新しました。' : '顧客を登録しました。');
        redirect('customer_view.php?id=' . $id);
    }
}

// ---- 写真アップロード -------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'upload_photo' && $id) {
    csrf_check();
    $pdo = db();
    $have = (int)$pdo->query("SELECT COUNT(*) FROM photos WHERE customer_id=$id")->fetchColumn();
    $files = $_FILES['photos'] ?? null;
    $added = 0;
    if ($files && is_array($files['name'])) {
        $allowed = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'image/gif' => 'gif'];
        for ($i = 0; $i < count($files['name']); $i++) {
            if ($files['error'][$i] !== UPLOAD_ERR_OK) continue;
            if ($have + $added >= CRM_MAX_PHOTOS) { $errors[] = '写真は最大' . CRM_MAX_PHOTOS . '枚までです。'; break; }
            if ($files['size'][$i] > CRM_MAX_PHOTO_BYTES) { $errors[] = 'ファイルが大きすぎます（8MBまで）。'; continue; }
            $mime = mime_content_type($files['tmp_name'][$i]) ?: '';
            if (!isset($allowed[$mime])) { $errors[] = '画像ファイル(JPEG/PNG/WebP/GIF)のみ対応です。'; continue; }
            if (!is_dir(CRM_UPLOAD_DIR)) mkdir(CRM_UPLOAD_DIR, 0775, true);
            $fname = 'c' . $id . '_' . bin2hex(random_bytes(6)) . '.' . $allowed[$mime];
            if (move_uploaded_file($files['tmp_name'][$i], CRM_UPLOAD_DIR . '/' . $fname)) {
                $pdo->prepare('INSERT INTO photos (customer_id,filename,caption) VALUES (?,?,?)')
                    ->execute([$id, $fname, '']);
                $added++;
            }
        }
    }
    if ($added && !$errors) {
        flash_set($added . '枚の写真を追加しました。');
        redirect('customer_edit.php?id=' . $id . '#photos');
    }
}

// ---- 表示用データ -----------------------------------------------------
$customer = $id ? find_customer($id) : null;
$locs = [];
if ($id) {
    $st = db()->prepare('SELECT * FROM locations WHERE customer_id=? ORDER BY sort_order');
    $st->execute([$id]);
    $locs = $st->fetchAll();
}
$photos = [];
if ($id) {
    $st = db()->prepare('SELECT * FROM photos WHERE customer_id=? ORDER BY id');
    $st->execute([$id]);
    $photos = $st->fetchAll();
}
function loc_val(array $locs, int $i, string $k): string {
    return h($locs[$i][$k] ?? '');
}

render_head($customer ? '顧客編集' : '新規顧客登録');
?>
<h1><?= $customer ? '顧客編集: ' . h($customer['name']) : '新規顧客登録' ?></h1>
<p class="sub"><?= $customer ? 'ID ' . (int)$id : '基本情報を入力して登録してください。写真は登録後に追加できます。' ?></p>

<?php if ($errors): ?>
  <div class="err"><?= implode('<br>', array_map('h', $errors)) ?></div>
<?php endif; ?>

<form method="post">
  <?= csrf_field() ?>
  <input type="hidden" name="action" value="save_customer">

  <div class="panel">
    <h2 style="margin-top:0;border:none">顧客情報</h2>
    <div class="grid2">
      <div class="field"><label>氏名 <span style="color:var(--danger)">*</span></label>
        <input type="text" name="name" value="<?= h($customer['name'] ?? '') ?>" required></div>
      <div class="field"><label>フリガナ</label>
        <input type="text" name="kana" value="<?= h($customer['kana'] ?? '') ?>"></div>
    </div>
    <div class="grid2">
      <div class="field"><label>電話番号</label>
        <input type="tel" name="phone" value="<?= h($customer['phone'] ?? '') ?>"></div>
      <div class="field"><label>メールアドレス</label>
        <input type="email" name="email" value="<?= h($customer['email'] ?? '') ?>"></div>
    </div>
    <div class="field"><label>住所</label>
      <input type="text" name="address" value="<?= h($customer['address'] ?? '') ?>"></div>
    <div class="grid2">
      <div class="field"><label>開始日時</label>
        <input type="datetime-local" name="start_datetime" value="<?= h($customer['start_datetime'] ?? '') ?>"></div>
      <div class="field"><label>状態</label>
        <select name="status">
          <option value="active" <?= ($customer['status'] ?? 'active') === 'active' ? 'selected' : '' ?>>稼働中</option>
          <option value="inactive" <?= ($customer['status'] ?? '') === 'inactive' ? 'selected' : '' ?>>停止</option>
        </select></div>
    </div>
  </div>

  <div class="panel">
    <h2 style="margin-top:0;border:none">サービス提供場所（最大<?= CRM_MAX_LOCATIONS ?>件）</h2>
    <p class="small muted">場所名・住所・備考。空欄の行は保存されません。</p>
    <table>
      <thead><tr><th style="width:32px">#</th><th>場所名</th><th>住所</th><th>備考</th></tr></thead>
      <tbody>
      <?php for ($i = 0; $i < CRM_MAX_LOCATIONS; $i++): ?>
        <tr>
          <td class="muted center"><?= $i + 1 ?></td>
          <td><input type="text" name="loc_label[]" value="<?= loc_val($locs,$i,'label') ?>"></td>
          <td><input type="text" name="loc_address[]" value="<?= loc_val($locs,$i,'address') ?>"></td>
          <td><input type="text" name="loc_note[]" value="<?= loc_val($locs,$i,'note') ?>"></td>
        </tr>
      <?php endfor; ?>
      </tbody>
    </table>
  </div>

  <div class="panel">
    <h2 style="margin-top:0;border:none">メモ記入欄</h2>
    <div class="field">
      <textarea name="memo" rows="5" placeholder="施術内容、体調、注意事項など"><?= h($customer['memo'] ?? '') ?></textarea>
    </div>
  </div>

  <div class="actions">
    <button class="btn primary" type="submit"><?= $customer ? '更新する' : '登録する' ?></button>
    <a class="btn ghost" href="<?= $id ? 'customer_view.php?id=' . $id : 'index.php' ?>">キャンセル</a>
  </div>
</form>

<?php if ($id): ?>
<div class="panel" id="photos" style="margin-top:24px">
  <h2 style="margin-top:0;border:none">写真管理（最大<?= CRM_MAX_PHOTOS ?>枚 / 現在 <?= count($photos) ?>枚）</h2>
  <?php if ($photos): ?>
  <div class="photos" style="margin-bottom:16px">
    <?php foreach ($photos as $ph): ?>
      <div class="photo">
        <img src="uploads/<?= h($ph['filename']) ?>" alt="">
        <form class="del" method="post" action="photo_delete.php" onsubmit="return confirm('この写真を削除しますか?');">
          <?= csrf_field() ?>
          <input type="hidden" name="photo_id" value="<?= (int)$ph['id'] ?>">
          <input type="hidden" name="customer_id" value="<?= (int)$id ?>">
          <button class="btn danger sm" type="submit">削除</button>
        </form>
      </div>
    <?php endforeach; ?>
  </div>
  <?php endif; ?>

  <?php if (count($photos) < CRM_MAX_PHOTOS): ?>
  <form method="post" enctype="multipart/form-data" class="row">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="upload_photo">
    <div style="flex:1"><input type="file" name="photos[]" accept="image/*" multiple required></div>
    <button class="btn" type="submit">写真を追加</button>
  </form>
  <p class="small muted">JPEG / PNG / WebP / GIF、1枚8MBまで。複数選択できます。</p>
  <?php else: ?>
  <p class="muted">写真は上限（<?= CRM_MAX_PHOTOS ?>枚）に達しています。</p>
  <?php endif; ?>
</div>
<?php endif; ?>
<?php
render_foot();
