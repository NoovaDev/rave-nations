<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/auth.php';
$user = require_role(['gate_keeper', 'admin']);

$orderId = trim((string) ($_GET['order_id'] ?? $_POST['order_id'] ?? ''));
$order = null;
$addons = [];
$error = '';
$notice = '';
$csrfToken = get_csrf_token();

// Check optional gate check-in columns on orders
$hasGateScannedCol = false;
$hasGateScannedAtCol = false;
$hasGateScannedByCol = false;

try {
    $colStmt = $pdo->query("SHOW COLUMNS FROM orders");
    $cols = $colStmt->fetchAll(PDO::FETCH_COLUMN);
    $hasGateScannedCol   = in_array('gate_scanned', $cols, true);
    $hasGateScannedAtCol = in_array('gate_scanned_at', $cols, true);
    $hasGateScannedByCol = in_array('gate_scanned_by', $cols, true);
} catch (PDOException $e) {
    // Proceed safely if column inspection is unavailable
}

if ($orderId === '') {
    $error = 'No Order ID provided. Scan a ticket QR code or enter an Order ID.';
} else {
    if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && ($_POST['action'] ?? '') === 'check_in') {
        verify_csrf();

        try {
            $checkSql = "SELECT id, order_id, status" . ($hasGateScannedCol ? ", gate_scanned" : "") . " FROM orders WHERE order_id = :order_id LIMIT 1";
            $checkStmt = $pdo->prepare($checkSql);
            $checkStmt->execute([':order_id' => $orderId]);
            $target = $checkStmt->fetch(PDO::FETCH_ASSOC);

            if (!$target) {
                $error = 'Order "' . htmlspecialchars($orderId, ENT_QUOTES, 'UTF-8') . '" was not found.';
            } else {
                $st = strtolower(trim((string) ($target['status'] ?? '')));
                $alreadyScanned = $hasGateScannedCol && (int) ($target['gate_scanned'] ?? 0) === 1;

                if (!in_array($st, ['completed', 'paid', 'confirmed', 'success'], true)) {
                    $error = 'Ticket cannot be checked in because order status is "' . strtoupper(htmlspecialchars($st, ENT_QUOTES, 'UTF-8')) . '".';
                } elseif ($alreadyScanned) {
                    $notice = 'This ticket has already been checked in at the gate.';
                } elseif ($hasGateScannedCol) {
                    $setParts = ['gate_scanned = 1'];
                    $params = [':order_id' => $orderId];

                    if ($hasGateScannedAtCol) {
                        $setParts[] = 'gate_scanned_at = NOW()';
                    }
                    if ($hasGateScannedByCol) {
                        $setParts[] = 'gate_scanned_by = :scanned_by';
                        $params[':scanned_by'] = (string) ($user['username'] ?: $user['id']);
                    }

                    $upd = $pdo->prepare("UPDATE orders SET " . implode(', ', $setParts) . " WHERE order_id = :order_id LIMIT 1");
                    $upd->execute($params);
                    $notice = 'Guest checked in successfully at the gate.';
                } else {
                    $notice = 'Order is valid (' . strtoupper(htmlspecialchars($st, ENT_QUOTES, 'UTF-8')) . '). Run the optional SQL column migration if you want check-in saved in the database.';
                }
            }
        } catch (PDOException $e) {
            $error = 'Check-in failed: ' . $e->getMessage();
        }
    }

    try {
        $extraSelect = '';
        if ($hasGateScannedCol)   $extraSelect .= ', o.gate_scanned';
        if ($hasGateScannedAtCol) $extraSelect .= ', o.gate_scanned_at';
        if ($hasGateScannedByCol) $extraSelect .= ', o.gate_scanned_by';

        $stmt = $pdo->prepare("
            SELECT
                o.id AS order_row_id,
                o.order_id,
                o.first_name,
                o.last_name,
                o.email,
                o.phone,
                o.quantity,
                o.amount,
                o.nic_passport,
                o.nationality,
                o.status,
                o.created_at,
                COALESCE(e.event_name, CONCAT('Event #', o.event_id)) AS event_name,
                e.location,
                COALESCE(p.package_name, CONCAT('Package #', o.package_id)) AS package_name
                {$extraSelect}
            FROM orders o
            LEFT JOIN events e ON o.event_id = e.id
            LEFT JOIN event_packages p ON o.package_id = p.id
            WHERE o.order_id = :order_id
            LIMIT 1
        ");
        $stmt->execute([':order_id' => $orderId]);
        $order = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;

        if ($order) {
            try {
                $addonStmt = $pdo->prepare("
                    SELECT pp.package_name
                    FROM order_addons oa
                    JOIN partner_packages pp ON oa.addon_id = pp.id
                    WHERE oa.order_id = :oid
                ");
                $addonStmt->execute([':oid' => (int) $order['order_row_id']]);
                $addons = $addonStmt->fetchAll(PDO::FETCH_COLUMN);
            } catch (PDOException $e) {
                $addons = [];
            }
        } elseif ($error === '') {
            $error = 'No ticket order found matching "' . htmlspecialchars($orderId, ENT_QUOTES, 'UTF-8') . '".';
        }
    } catch (PDOException $e) {
        $error = 'Database error: ' . $e->getMessage();
    }
}

$isPaidOrder = false;
$isAlreadyScanned = false;
if ($order) {
    $ordStatusLower = strtolower(trim((string) ($order['status'] ?? '')));
    $isPaidOrder = in_array($ordStatusLower, ['completed', 'paid', 'confirmed', 'success'], true);
    $isAlreadyScanned = $hasGateScannedCol && (int) ($order['gate_scanned'] ?? 0) === 1;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Gate Ticket Verification | Rave Nations</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Titillium+Web:wght@400;600;700;900&display=swap" rel="stylesheet">
    <style>
        body {
            background: #0c0c10;
            color: #ffffff;
            font-family: "Titillium Web", sans-serif;
            margin: 0;
            padding: 20px;
            display: flex;
            justify-content: center;
            align-items: center;
            min-height: 100vh;
            box-sizing: border-box;
        }
        .verify-card {
            width: 100%;
            max-width: 540px;
            background: #14141c;
            border: 1px solid #282838;
            border-radius: 18px;
            padding: 26px;
            box-shadow: 0 0 40px rgba(138, 43, 226, 0.2);
            box-sizing: border-box;
        }
        .badge {
            display: inline-block;
            padding: 4px 12px;
            border-radius: 999px;
            font-size: 11px;
            font-weight: 800;
            text-transform: uppercase;
            letter-spacing: 0.6px;
        }
        .badge-ok {
            background: rgba(16, 185, 129, 0.18);
            color: #6ee7b7;
            border: 1px solid rgba(16, 185, 129, 0.4);
        }
        .badge-warn {
            background: rgba(245, 158, 11, 0.18);
            color: #fcd34d;
            border: 1px solid rgba(245, 158, 11, 0.4);
        }
        .badge-bad {
            background: rgba(239, 68, 68, 0.18);
            color: #fca5a5;
            border: 1px solid rgba(239, 68, 68, 0.4);
        }
        .alert-err {
            background: rgba(239, 68, 68, 0.15);
            border: 1px solid rgba(239, 68, 68, 0.4);
            color: #fca5a5;
            padding: 12px 14px;
            border-radius: 10px;
            margin: 14px 0;
            font-weight: 700;
            font-size: 13px;
        }
        .alert-ok {
            background: rgba(16, 185, 129, 0.15);
            border: 1px solid rgba(16, 185, 129, 0.4);
            color: #6ee7b7;
            padding: 12px 14px;
            border-radius: 10px;
            margin: 14px 0;
            font-weight: 700;
            font-size: 13px;
        }
        .info-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 10px;
            margin: 16px 0;
        }
        .info-box {
            background: #0c0c10;
            border: 1px solid #282838;
            border-radius: 10px;
            padding: 10px 12px;
        }
        .info-label {
            font-size: 10px;
            text-transform: uppercase;
            color: #9ca3af;
            font-weight: 700;
        }
        .info-val {
            font-size: 14px;
            font-weight: 800;
            color: #ffffff;
            margin-top: 2px;
            word-break: break-word;
        }
        .addons-box {
            background: #0c0c10;
            border: 1px solid #282838;
            border-radius: 10px;
            padding: 10px 12px;
            margin-bottom: 16px;
            font-size: 13px;
        }
        .btn-checkin {
            width: 100%;
            padding: 13px;
            border: none;
            border-radius: 10px;
            background: #10b981;
            color: #06281e;
            font-family: inherit;
            font-weight: 900;
            font-size: 14px;
            cursor: pointer;
        }
        .btn-checkin:hover {
            background: #34d399;
        }
        .actions {
            margin-top: 18px;
            display: flex;
            justify-content: space-between;
            gap: 10px;
            flex-wrap: wrap;
        }
        .btn-link {
            color: #d8b4fe;
            text-decoration: none;
            font-size: 13px;
            font-weight: 700;
        }
        .btn-link:hover {
            color: #ffffff;
        }
        @media (max-width: 520px) {
            .info-grid {
                grid-template-columns: 1fr;
            }
        }
    </style>
</head>
<body>
<div class="verify-card">
    <div style="display:flex; justify-content:space-between; align-items:center; gap:10px; flex-wrap:wrap;">
        <span style="font-size:11px; font-weight:800; color:#a855f7; letter-spacing:1px;">GATE VERIFICATION</span>
        <?php if ($order): ?>
            <?php if ($isAlreadyScanned): ?>
                <span class="badge badge-warn">Already Checked In</span>
            <?php elseif ($isPaidOrder): ?>
                <span class="badge badge-ok">Valid &middot; <?= htmlspecialchars(strtoupper((string) $order['status']), ENT_QUOTES, 'UTF-8') ?></span>
            <?php else: ?>
                <span class="badge badge-bad"><?= htmlspecialchars(strtoupper((string) $order['status']), ENT_QUOTES, 'UTF-8') ?></span>
            <?php endif; ?>
        <?php endif; ?>
    </div>

    <h2 style="margin:6px 0 2px; font-size:22px; font-weight:900;">
        <?= htmlspecialchars($orderId !== '' ? $orderId : 'Ticket Check', ENT_QUOTES, 'UTF-8') ?>
    </h2>
    <small style="color:#9ca3af;">Gate Staff: <?= htmlspecialchars($user['full_name'] ?: $user['username'], ENT_QUOTES, 'UTF-8') ?></small>

    <?php if ($error !== ''): ?>
        <div class="alert-err"><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></div>
    <?php endif; ?>

    <?php if ($notice !== ''): ?>
        <div class="alert-ok"><?= htmlspecialchars($notice, ENT_QUOTES, 'UTF-8') ?></div>
    <?php endif; ?>

    <?php if ($order): ?>
        <div class="info-grid">
            <div class="info-box">
                <div class="info-label">Guest Name</div>
                <div class="info-val"><?= htmlspecialchars(trim((string) ($order['first_name'] ?? '') . ' ' . (string) ($order['last_name'] ?? '')), ENT_QUOTES, 'UTF-8') ?></div>
            </div>
            <div class="info-box">
                <div class="info-label">NIC / Passport</div>
                <div class="info-val"><?= htmlspecialchars((string) (($order['nic_passport'] ?? '') ?: '-'), ENT_QUOTES, 'UTF-8') ?></div>
            </div>
            <div class="info-box">
                <div class="info-label">Event &amp; Venue</div>
                <div class="info-val">
                    <?= htmlspecialchars((string) ($order['event_name'] ?? ''), ENT_QUOTES, 'UTF-8') ?>
                    <?php if (!empty($order['location'])): ?>
                        <div style="font-size:11px; color:#9ca3af; font-weight:600; margin-top:2px;"><?= htmlspecialchars((string) $order['location'], ENT_QUOTES, 'UTF-8') ?></div>
                    <?php endif; ?>
                </div>
            </div>
            <div class="info-box">
                <div class="info-label">Package &amp; Qty</div>
                <div class="info-val"><?= htmlspecialchars((string) ($order['package_name'] ?? ''), ENT_QUOTES, 'UTF-8') ?> (&times;<?= (int) ($order['quantity'] ?? 1) ?>)</div>
            </div>
            <div class="info-box">
                <div class="info-label">Nationality</div>
                <div class="info-val"><?= htmlspecialchars((string) (($order['nationality'] ?? '') ?: '-'), ENT_QUOTES, 'UTF-8') ?></div>
            </div>
            <div class="info-box">
                <div class="info-label">Total Amount</div>
                <div class="info-val">LKR <?= number_format((float) ($order['amount'] ?? 0), 2) ?></div>
            </div>
        </div>

        <?php if (!empty($addons)): ?>
            <div class="addons-box">
                <div class="info-label" style="margin-bottom:4px;">Included Partner Add-ons</div>
                <div style="font-weight:700; color:#e9d5ff;"><?= htmlspecialchars(implode(', ', $addons), ENT_QUOTES, 'UTF-8') ?></div>
            </div>
        <?php endif; ?>

        <?php if ($hasGateScannedAtCol && !empty($order['gate_scanned_at'])): ?>
            <div class="addons-box">
                <div class="info-label" style="margin-bottom:4px;">Check-In Record</div>
                <div style="font-weight:700; color:#fcd34d;">
                    Scanned at <?= htmlspecialchars((string) $order['gate_scanned_at'], ENT_QUOTES, 'UTF-8') ?>
                    <?php if ($hasGateScannedByCol && !empty($order['gate_scanned_by'])): ?>
                        by <?= htmlspecialchars((string) $order['gate_scanned_by'], ENT_QUOTES, 'UTF-8') ?>
                    <?php endif; ?>
                </div>
            </div>
        <?php endif; ?>

        <?php if ($isPaidOrder && !$isAlreadyScanned): ?>
            <form method="POST">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
                <input type="hidden" name="action" value="check_in">
                <input type="hidden" name="order_id" value="<?= htmlspecialchars((string) $order['order_id'], ENT_QUOTES, 'UTF-8') ?>">
                <button type="submit" class="btn-checkin">Confirm Gate Check-In</button>
            </form>
        <?php endif; ?>
    <?php endif; ?>

    <div class="actions">
        <a href="index.php" class="btn-link">&larr; Back to Scanner</a>
        <a href="/rave/logout.php" class="btn-link" style="color:#9ca3af;">Sign Out</a>
    </div>
</div>
</body>
</html>