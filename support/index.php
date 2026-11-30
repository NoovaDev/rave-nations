<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/auth.php';
$user = require_role(['support_agent', 'admin']);

$error = '';
$success = '';
$orders = [];

$allowedStatuses = [
    'completed' => 'Completed',
    'pending'   => 'Pending',
    'inquiry'   => 'Inquiry',
    'refunded'  => 'Refunded',
    'cancelled' => 'Cancelled',
    'failed'    => 'Failed',
];

$csrfToken = get_csrf_token();

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && ($_POST['action'] ?? '') === 'update_status') {
    verify_csrf();

    $targetOrderId = trim((string) ($_POST['order_id'] ?? ''));
    $newStatus     = strtolower(trim((string) ($_POST['new_status'] ?? '')));

    if ($targetOrderId === '' || !array_key_exists($newStatus, $allowedStatuses)) {
        $error = 'Invalid order reference or status.';
    } else {
        try {
            $stmt = $pdo->prepare('UPDATE orders SET status = :status WHERE order_id = :order_id LIMIT 1');
            $stmt->execute([
                ':status'   => $newStatus,
                ':order_id' => $targetOrderId,
            ]);
            if ($stmt->rowCount() > 0) {
                $success = 'Order ' . htmlspecialchars($targetOrderId, ENT_QUOTES, 'UTF-8') . ' updated to ' . strtoupper($newStatus) . '.';
            } else {
                $error = 'Order not found or status already set.';
            }
        } catch (PDOException $e) {
            $error = 'Database error: ' . $e->getMessage();
        }
    }
}

try {
    $stmt = $pdo->query("
        SELECT
            o.order_id,
            o.first_name,
            o.last_name,
            o.email,
            o.phone,
            COALESCE(p.package_name, CONCAT('Package #', o.package_id)) AS package_name,
            o.quantity,
            o.amount,
            o.status,
            o.created_at
        FROM orders o
        LEFT JOIN event_packages p ON o.package_id = p.id
        ORDER BY o.created_at DESC
        LIMIT 200
    ");
    $orders = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $error = 'Failed to load orders: ' . $e->getMessage();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Support Dashboard | Rave Nations</title>
    <link href="https://fonts.googleapis.com/css2?family=Titillium+Web:wght@400;600;700;900&display=swap" rel="stylesheet">
    <style>
        body { font-family: "Titillium Web", sans-serif; background: #f6f5fa; color: #141122; margin: 0; padding: 24px; }
        .wrap { max-width: 1180px; margin: 0 auto; }
        .top-bar { display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px; background: #0e0b18; color: #fff; padding: 18px 22px; border-radius: 14px; margin-bottom: 20px; }
        .top-bar h1 { margin: 0; font-size: 20px; }
        .top-bar p { margin: 2px 0 0; font-size: 13px; color: #d8b4fe; }
        .btn-logout { background: #7c2ae8; color: #fff; text-decoration: none; padding: 9px 16px; border-radius: 8px; font-weight: 700; font-size: 13px; }
        .alert-ok { background: #dcfce7; color: #166534; padding: 12px 16px; border-radius: 10px; margin-bottom: 16px; font-weight: 700; }
        .alert-err { background: #fee2e2; color: #991b1b; padding: 12px 16px; border-radius: 10px; margin-bottom: 16px; font-weight: 700; }
        .card { background: #fff; border: 1px solid #e2e8f0; border-radius: 14px; padding: 18px; }
        .search-box { width: 100%; max-width: 380px; padding: 10px 12px; border: 1px solid #cbd5e1; border-radius: 8px; font-family: inherit; margin-bottom: 14px; }
        table { width: 100%; border-collapse: collapse; font-size: 13px; }
        th, td { border: 1px solid #cbd5e1; padding: 10px 12px; text-align: left; }
        th { background: #f1f5f9; font-size: 11px; text-transform: uppercase; }
        select, button { padding: 6px 10px; border-radius: 6px; font-family: inherit; font-weight: 700; }
        button { background: #6d28d9; color: #fff; border: none; cursor: pointer; }
    </style>
</head>
<body>
<div class="wrap">
    <div class="top-bar">
        <div>
            <h1>Customer Support Dashboard</h1>
            <p>Signed in as <?= htmlspecialchars($user['full_name'] ?: $user['username'], ENT_QUOTES, 'UTF-8') ?> (<?= htmlspecialchars($user['role'], ENT_QUOTES, 'UTF-8') ?>)</p>
        </div>
        <a href="/rave/logout.php" class="btn-logout">Sign Out</a>
    </div>

    <?php if ($success !== ''): ?><div class="alert-ok"><?= $success ?></div><?php endif; ?>
    <?php if ($error !== ''): ?><div class="alert-err"><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></div><?php endif; ?>

    <div class="card">
        <input type="text" id="supportSearch" class="search-box" placeholder="Search order ID, name, email, phone...">
        <div style="overflow-x:auto;">
            <table id="supportTable">
                <thead>
                    <tr>
                        <th>Order ID</th>
                        <th>Guest</th>
                        <th>Contact</th>
                        <th>Package</th>
                        <th>Qty</th>
                        <th>Amount</th>
                        <th>Status</th>
                        <th>Update Status</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($orders as $o):
                        $st = strtolower((string) ($o['status'] ?? 'pending'));
                    ?>
                    <tr>
                        <td><strong><?= htmlspecialchars((string) $o['order_id'], ENT_QUOTES, 'UTF-8') ?></strong></td>
                        <td><?= htmlspecialchars(trim((string) $o['first_name'] . ' ' . (string) $o['last_name']), ENT_QUOTES, 'UTF-8') ?></td>
                        <td><?= htmlspecialchars((string) $o['email'], ENT_QUOTES, 'UTF-8') ?><br><small><?= htmlspecialchars((string) $o['phone'], ENT_QUOTES, 'UTF-8') ?></small></td>
                        <td><?= htmlspecialchars((string) $o['package_name'], ENT_QUOTES, 'UTF-8') ?></td>
                        <td><?= (int) $o['quantity'] ?></td>
                        <td>LKR <?= number_format((float) $o['amount'], 2) ?></td>
                        <td><strong><?= strtoupper(htmlspecialchars($st, ENT_QUOTES, 'UTF-8')) ?></strong></td>
                        <td>
                            <form method="POST" style="display:flex;gap:6px;align-items:center;">
                                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
                                <input type="hidden" name="action" value="update_status">
                                <input type="hidden" name="order_id" value="<?= htmlspecialchars((string) $o['order_id'], ENT_QUOTES, 'UTF-8') ?>">
                                <select name="new_status">
                                    <?php foreach ($allowedStatuses as $k => $label): ?>
                                        <option value="<?= $k ?>" <?= $st === $k ? 'selected' : '' ?>><?= $label ?></option>
                                    <?php endforeach; ?>
                                </select>
                                <button type="submit">Save</button>
                            </form>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>
<script>
document.getElementById('supportSearch')?.addEventListener('input', function () {
    const q = this.value.toLowerCase().trim();
    document.querySelectorAll('#supportTable tbody tr').forEach((tr) => {
        tr.style.display = tr.textContent.toLowerCase().includes(q) ? '' : 'none';
    });
});
</script>
</body>
</html>