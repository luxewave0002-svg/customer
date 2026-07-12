<?php
require_once __DIR__ . '/db.php';
require_login();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('index.php');
}
csrf_check();

$customerId = (int)($_POST['customer_id'] ?? 0);
$year = (int)($_POST['year'] ?? date('Y'));
if (!find_customer($customerId)) {
    http_response_code(404);
    exit('顧客が見つかりません。');
}
$action = $_POST['action'] ?? '';
$pdo = db();

/** ステータス自動判定 */
function judge_status(int $expected, int $paid): string
{
    if ($paid <= 0) return 'unpaid';
    if ($expected > 0 && $paid >= $expected) return 'paid';
    return 'partial';
}

if ($action === 'save_month') {
    $ym = (string)($_POST['ym'] ?? '');
    if (!preg_match('/^\d{4}-\d{2}$/', $ym)) {
        exit('年月の形式が不正です。');
    }
    $expected = max(0, (int)($_POST['expected_amount'] ?? 0));
    $paid     = max(0, (int)($_POST['paid_amount'] ?? 0));
    $paidDate = trim($_POST['paid_date'] ?? '');
    $note     = trim($_POST['note'] ?? '');
    $status   = $_POST['status'] ?? 'unpaid';

    // 明示指定が未入金のときは金額から自動判定して補正
    if ($status === 'unpaid' && $paid > 0) {
        $status = judge_status($expected, $paid);
    }
    if (!in_array($status, ['unpaid', 'partial', 'paid'], true)) {
        $status = judge_status($expected, $paid);
    }

    // UPSERT
    $stmt = $pdo->prepare(
        'INSERT INTO payments (customer_id,ym,expected_amount,paid_amount,paid_date,status,note)
         VALUES (:cid,:ym,:exp,:paid,:pd,:st,:note)
         ON CONFLICT(customer_id,ym) DO UPDATE SET
           expected_amount=:exp, paid_amount=:paid, paid_date=:pd, status=:st, note=:note'
    );
    $stmt->execute([
        ':cid' => $customerId, ':ym' => $ym, ':exp' => $expected,
        ':paid' => $paid, ':pd' => $paidDate, ':st' => $status, ':note' => $note,
    ]);

    redirect('customer_view.php?id=' . $customerId . '&year=' . $year . '#pay');
}

if ($action === 'bulk_expected') {
    $amount = max(0, (int)($_POST['amount'] ?? 0));
    for ($m = 1; $m <= 12; $m++) {
        $ym = sprintf('%04d-%02d', $year, $m);
        // 既存行があり、かつ入金済みの月は上書きしない
        $cur = $pdo->prepare('SELECT status, expected_amount FROM payments WHERE customer_id=? AND ym=?');
        $cur->execute([$customerId, $ym]);
        $row = $cur->fetch();
        if ($row && $row['status'] === 'paid') {
            continue;
        }
        $stmt = $pdo->prepare(
            'INSERT INTO payments (customer_id,ym,expected_amount,status)
             VALUES (:cid,:ym,:amt,\'unpaid\')
             ON CONFLICT(customer_id,ym) DO UPDATE SET expected_amount=:amt'
        );
        $stmt->execute([':cid' => $customerId, ':ym' => $ym, ':amt' => $amount]);
    }
    redirect('customer_view.php?id=' . $customerId . '&year=' . $year . '#pay');
}

redirect('customer_view.php?id=' . $customerId);
