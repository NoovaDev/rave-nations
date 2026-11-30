<?php
declare(strict_types=1);

session_start();
require_once __DIR__ . '/config/database.php';

function rnEscape($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

$orderId = trim((string) ($_GET['order_id'] ?? $_SESSION['last_order_id'] ?? ''));

if ($orderId === '') {
    header('Location: index.php');
    exit;
}

/* Existing Rave Nations database query */
$stmt = $pdo->prepare("
    SELECT o.*, e.event_name, e.event_date, e.event_time, e.location,
           e.poster_path, ep.package_name, ep.benefits
    FROM orders o
    JOIN events e ON o.event_id = e.id
    JOIN event_packages ep ON o.package_id = ep.id
    WHERE o.order_id = ?
");
$stmt->execute([$orderId]);
$order = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$order) {
    http_response_code(404);
    exit('Order voucher not found. Please check your order ID.');
}

/* Partner add-ons */
$addonsList = [];

if (!empty($order['addons'])) {
    $addonIds = array_values(array_filter(
        array_map('intval', explode(',', (string) $order['addons']))
    ));

    if (!empty($addonIds)) {
        $inClause = implode(',', array_fill(0, count($addonIds), '?'));
        $addonStmt = $pdo->prepare(
            "SELECT * FROM partner_packages WHERE id IN ($inClause)"
        );
        $addonStmt->execute($addonIds);
        $addonsList = $addonStmt->fetchAll(PDO::FETCH_ASSOC);
    }
}

/* Event date and time */
$rawDate = trim((string) ($order['event_date'] ?? ''));
$rawTime = trim((string) ($order['event_time'] ?? '20:00:00'));

$eventTimestamp = strtotime($rawDate . ' ' . $rawTime);

if ($eventTimestamp === false) {
    $eventTimestamp = strtotime($rawDate) ?: time();
}

$formattedDate = date('d/m/Y', $eventTimestamp);
$formattedTime = date('H:i', $eventTimestamp);

/* Order details */
$statusText = strtoupper((string) ($order['status'] ?? 'PENDING'));

$isPaid = in_array(
    strtolower($statusText),
    ['paid', 'completed', 'confirmed', 'success'],
    true
);

$quantity = max(1, (int) ($order['quantity'] ?? 1));

$nationality = !empty($order['nationality'])
    ? (string) $order['nationality']
    : 'Sri Lanka';

$idLabel = ($nationality === 'Sri Lanka')
    ? 'NIC No'
    : 'Passport / ID No';

$holderName = trim(
    (string) ($order['first_name'] ?? '') . ' ' .
    (string) ($order['last_name'] ?? '')
);

$holderName = $holderName !== '' ? $holderName : 'Guest';

$amount = (float) ($order['amount'] ?? 0);

$addonNames = array_values(array_map(
    static function ($addon) {
        return (string) ($addon['package_name'] ?? '');
    },
    $addonsList
));

$ticketData = [
    'orderId' => (string) $order['order_id'],
    'status' => $statusText,
    'isPaid' => $isPaid,
    'eventName' => (string) $order['event_name'],
    'date' => $formattedDate,
    'time' => $formattedTime,
    'venue' => (string) $order['location'],
    'holderName' => $holderName,
    'ticketType' => (string) $order['package_name'] .
        ($quantity > 1 ? ' (x' . $quantity . ')' : ''),
    'amount' => number_format($amount, 2, '.', ','),
    'addons' => $addonNames
];
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="theme-color" content="#0e0b18">

    <title>Rave Nations Ticket | <?= rnEscape($order['order_id']) ?></title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>

    <link href="https://fonts.googleapis.com/css2?family=Titillium+Web:wght@400;500;600;700;800;900&display=swap" rel="stylesheet">

    <script src="https://cdnjs.cloudflare.com/ajax/libs/qrcode-generator/1.4.4/qrcode.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/jspdf/2.5.1/jspdf.umd.min.js"></script>

    <link rel="stylesheet" href="style/payment-success.css?v=20261126-ticket">
</head>

<body>

<div class="page">

    <div class="top-actions">
        <a class="btn" href="index.php">← Return to Home</a>
    </div>

    <main class="ticket" id="ticketCard">

        <header class="ticket-head">

            <div class="brand">RAVE NATIONS</div>

            <div class="code-area">
                <span class="label">Check-in code</span>

                <div class="order-code">
                    <?= rnEscape($order['order_id']) ?>
                </div>

                <span class="status <?= $isPaid ? 'paid' : 'pending' ?>">
                    <?= rnEscape($statusText) ?>
                </span>
            </div>

        </header>

        <section class="qr-area" aria-label="Ticket QR code">
            <div class="qr-frame">
                <div id="ticketQr"></div>
            </div>
        </section>

        <section class="event-info">

            <span class="label">Event name</span>

            <h1 class="event-name">
                <?= rnEscape($order['event_name']) ?>
            </h1>

            <span class="label">Date and time</span>

            <div class="event-datetime">
                <?= rnEscape($formattedDate) ?>
                &nbsp;
                <?= rnEscape($formattedTime) ?>
            </div>

        </section>

        <div class="perforation" aria-hidden="true"></div>

        <section class="details">

            <div class="detail">
                <span class="label">Customer name</span>
                <span class="detail-value">
                    <?= rnEscape($holderName) ?>
                </span>
            </div>

            <div class="detail right">
                <span class="label">Venue</span>
                <span class="detail-value">
                    <?= rnEscape($order['location']) ?>
                </span>
            </div>

            <div class="detail">
                <span class="label">Ticket type</span>
                <span class="detail-value">
                    <?= rnEscape($order['package_name']) ?>
                    <?= $quantity > 1 ? ' (x' . $quantity . ')' : '' ?>
                </span>
            </div>

            <div class="detail right">
                <span class="label">
                    <?= $isPaid ? 'Ticket price · Paid' : 'Order total' ?>
                </span>

                <span class="detail-value price">
                    LKR <?= number_format($amount, 2) ?>
                </span>
            </div>

        </section>

        <section class="extra-details">

            <div>
                <span class="label">
                    Guest ID · <?= rnEscape($idLabel) ?>
                </span>

                <span class="extra-value">
                    <?= rnEscape($order['nic_passport'] ?? '') ?>
                </span>
            </div>

            <div>
                <span class="label">Email</span>

                <span class="extra-value">
                    <?= rnEscape($order['email'] ?? '') ?>
                </span>
            </div>

            <div>
                <span class="label">Phone</span>

                <span class="extra-value">
                    <?= rnEscape($order['phone'] ?? '') ?>
                </span>
            </div>

            <div>
                <span class="label">Guest category</span>

                <span class="extra-value">
                    <?= rnEscape($nationality === 'Sri Lanka' ? 'Local Guest' : 'International Guest') ?>
                </span>
            </div>

        </section>

        <?php if (!empty($addonsList)): ?>

            <section class="addons">

                <span class="label">Included partner experiences</span>

                <div class="addon-list">
                    <?= rnEscape(implode(' · ', $addonNames)) ?>
                </div>

            </section>

        <?php endif; ?>

        <footer class="ticket-foot">
            Please present this ticket QR code and your matching ID at the venue entrance.<br>
            Rave Nations · Official Digital Ticket
        </footer>

    </main>

    <div class="bottom-actions">
        <div class="action-group">
            <button class="btn btn-primary" type="button" id="downloadPdf">
                Download PDF
            </button>
        </div>
    </div>

</div>

<script>
document.addEventListener('DOMContentLoaded', function () {

    const ticket = <?= json_encode(
        $ticketData,
        JSON_UNESCAPED_UNICODE |
        JSON_HEX_TAG |
        JSON_HEX_APOS |
        JSON_HEX_QUOT |
        JSON_HEX_AMP
    ) ?>;

    const qrContainer = document.getElementById('ticketQr');
    const downloadButton = document.getElementById('downloadPdf');

    // Generate QR code using the existing order ID.
    try {
        const qr = qrcode(0, 'H');

        qr.addData(ticket.orderId);
        qr.make();

        qrContainer.innerHTML = qr.createSvgTag({
            scalable: true,
            margin: 0
        });

    } catch (error) {
        qrContainer.textContent = ticket.orderId;
    }

    // Convert QR SVG into PNG for PDF.
    function getQrPng() {

        return new Promise(function (resolve) {

            const svg = qrContainer.querySelector('svg');

            if (!svg) {
                return resolve(null);
            }

            const svgText = new XMLSerializer().serializeToString(svg);

            const blobUrl = URL.createObjectURL(
                new Blob([svgText], {
                    type: 'image/svg+xml;charset=utf-8'
                })
            );

            const image = new Image();

            image.onload = function () {

                const canvas = document.createElement('canvas');

                canvas.width = 600;
                canvas.height = 600;

                const context = canvas.getContext('2d');

                context.fillStyle = '#ffffff';
                context.fillRect(0, 0, 600, 600);

                context.drawImage(image, 0, 0, 600, 600);

                URL.revokeObjectURL(blobUrl);

                resolve(canvas.toDataURL('image/png'));
            };

            image.onerror = function () {
                URL.revokeObjectURL(blobUrl);
                resolve(null);
            };

            image.src = blobUrl;
        });
    }

    // Download PDF ticket.
    downloadButton.addEventListener('click', async function () {

        if (!window.jspdf || !window.jspdf.jsPDF) {
            alert('PDF download is unavailable because the PDF library did not load. Please check your internet connection and try again.');
            return;
        }

        const oldText = downloadButton.textContent;

        downloadButton.disabled = true;
        downloadButton.textContent = 'Preparing PDF...';

        try {

            const { jsPDF } = window.jspdf;

            // Convert the generated QR SVG to PNG before adding it to the PDF.
            // This must be awaited; otherwise qrPng is undefined and PDF creation fails.
            const qrPng = await getQrPng();

            // A4 portrait PDF with a compact ticket card matching the supplied reference.
            // The card is intentionally smaller than the page, leaving generous white space.
            const doc = new jsPDF({
                orientation: 'portrait',
                unit: 'mm',
                format: 'a4',
                compress: true
            });

            const W = 210;
            const x = 30, y = 9, w = 150, h = 190;
            const purple = [105, 35, 205];
            const ink = [12, 12, 16];
            const muted = [130, 127, 139];
            const line = [224, 221, 232];
            const center = W / 2;
            const left = x + 6;
            const right = x + w - 6;
            const colW = 65;

            // Clean white A4 page and a slim, rounded ticket border.
            doc.setFillColor(255, 255, 255);
            doc.rect(0, 0, 210, 297, 'F');
            doc.setFillColor(255, 255, 255);
            doc.setDrawColor(...line);
            doc.setLineWidth(0.35);
            doc.roundedRect(x, y, w, h, 3.5, 3.5, 'FD');

            // Minimal header: brand on the left, check-in code and status on the right.
            doc.setFont('helvetica', 'bold');
            doc.setFontSize(10);
            doc.setTextColor(...ink);
            doc.text('RAVE NATIONS', left, y + 8);
            doc.setFontSize(5.5);
            doc.setTextColor(...muted);
            doc.text('CHECK-IN CODE', right, y + 5.5, { align: 'right' });
            doc.setFontSize(8);
            doc.setTextColor(...ink);
            doc.text(ticket.orderId, right, y + 11, { align: 'right' });

            const badgeFill = ticket.isPaid ? [232, 247, 237] : [255, 246, 225];
            const badgeText = ticket.isPaid ? [22, 101, 52] : [146, 91, 0];
            doc.setFillColor(...badgeFill);
            doc.roundedRect(right - 13, y + 14, 13, 5.5, 2, 2, 'F');
            doc.setFontSize(5.2);
            doc.setTextColor(...badgeText);
            doc.text(ticket.status, right - 6.5, y + 17.7, { align: 'center' });

            // Large, centred QR code with a light frame.
            const qrSize = 48;
            const qrX = center - qrSize / 2;
            const qrY = y + 23;
            doc.setFillColor(255, 255, 255);
            doc.setDrawColor(235, 233, 239);
            doc.setLineWidth(0.25);
            doc.rect(qrX - 2, qrY - 2, qrSize + 4, qrSize + 4, 'FD');
            if (qrPng) {
                doc.addImage(qrPng, 'PNG', qrX, qrY, qrSize, qrSize);
            } else {
                throw new Error('The ticket QR code could not be converted for the PDF.');
            }

            // Event name and schedule, centred under the QR code.
            doc.setFont('helvetica', 'bold');
            doc.setFontSize(5.8);
            doc.setTextColor(...muted);
            doc.text('EVENT NAME', center, y + 78, { align: 'center' });
            doc.setFontSize(16);
            doc.setTextColor(...ink);
            const eventLines = doc.splitTextToSize(ticket.eventName || 'Event', 125).slice(0, 2);
            doc.text(eventLines, center, y + 86, { align: 'center' });
            doc.setFontSize(5.8);
            doc.setTextColor(...muted);
            doc.text('DATE AND TIME', center, y + 98, { align: 'center' });
            doc.setFontSize(9);
            doc.setTextColor(...ink);
            doc.text((ticket.date || '') + '  ' + (ticket.time || ''), center, y + 105, { align: 'center' });

            // Perforated divider and ticket edge notches.
            const dividerY = y + 112;
            doc.setDrawColor(205, 201, 213);
            doc.setLineWidth(0.45);
            doc.setLineDashPattern([1.2, 1.4], 0);
            doc.line(x + 2, dividerY, x + w - 2, dividerY);
            doc.setLineDashPattern([], 0);
            doc.setFillColor(255, 255, 255);
            doc.circle(x, dividerY, 3, 'F');
            doc.circle(x + w, dividerY, 3, 'F');

            const field = (label, value, px, py, pw, align = 'left', valueSize = 8) => {
                doc.setFont('helvetica', 'bold');
                doc.setFontSize(5.6);
                doc.setTextColor(...muted);
                doc.text(String(label).toUpperCase(), px, py, { align });
                doc.setFontSize(valueSize);
                doc.setTextColor(...ink);
                const lines = doc.splitTextToSize(String(value || '-'), pw).slice(0, 2);
                doc.text(lines, px, py + 6, { align });
            };

            // Main ticket details in two balanced columns.
            const row1 = dividerY + 8;
            field('Customer name', ticket.holderName, left, row1, colW, 'left', 8);
            field('Venue', ticket.venue, right, row1, colW, 'right', 7.5);

            const row2 = row1 + 17;
            field('Ticket type', ticket.ticketType, left, row2, colW, 'left', 8);
            field(ticket.isPaid ? 'Ticket price · Paid' : 'Order total', 'LKR ' + ticket.amount,
                right, row2, colW, 'right', 12);

            // Fine separator before guest/contact information.
            const infoDivider = row2 + 12;
            doc.setDrawColor(...line);
            doc.setLineWidth(0.3);
            doc.line(left, infoDivider, right, infoDivider);

            const info1 = infoDivider + 7;
            field('Guest ID · ' + <?= json_encode($idLabel, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>,
                <?= json_encode((string) ($order['nic_passport'] ?? ''), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>,
                left, info1, colW, 'left', 7);
            field('Email', <?= json_encode((string) ($order['email'] ?? ''), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>,
                right, info1, colW, 'right', 7);

            const info2 = info1 + 12;
            field('Phone', <?= json_encode((string) ($order['phone'] ?? ''), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>,
                left, info2, colW, 'left', 7);
            field('Guest category', <?= json_encode($nationality === 'Sri Lanka' ? 'Local Guest' : 'International Guest', JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>,
                right, info2, colW, 'right', 7);

            // Optional partner add-ons are retained in the PDF in a compact line.
            if (ticket.addons && ticket.addons.length) {
                doc.setFont('helvetica', 'bold');
                doc.setFontSize(5.4);
                doc.setTextColor(...muted);
                doc.text('PARTNER EXPERIENCES', left, y + h - 13);
                doc.setFont('helvetica', 'normal');
                doc.setFontSize(6.2);
                doc.setTextColor(...ink);
                const addonLines = doc.splitTextToSize(ticket.addons.join(' · '), w - 12).slice(0, 1);
                doc.text(addonLines, left, y + h - 9);
            }

            // Subtle footer, positioned inside the ticket card.
            doc.setDrawColor(...line);
            doc.line(left, y + h - 4.5, right, y + h - 4.5);
            doc.setFont('helvetica', 'normal');
            doc.setFontSize(5.5);
            doc.setTextColor(...muted);
            doc.text('Rave Nations · Official Digital Ticket', center, y + h - 1.8, { align: 'center' });

            const safeId = ticket.orderId.replace(/[^A-Za-z0-9_-]/g, '');

            doc.save('RaveNations-Ticket-' + safeId + '.pdf');

        } catch (error) {

            console.error('PDF generation failed:', error);
            alert('The PDF could not be created. Please refresh the page and try again. If the problem continues, contact support.');

        } finally {

            downloadButton.disabled = false;
            downloadButton.textContent = oldText;

        }

    });

});
</script>

</body>
</html>
