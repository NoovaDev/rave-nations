<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/auth.php';
$user = require_role(['gate_keeper', 'admin']);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Gate QR Scanner | Rave Nations</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Titillium+Web:wght@400;600;700;900&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="/rave/style/style.css">
    <script src="https://unpkg.com/html5-qrcode" type="text/javascript"></script>
    <style>
        body {
            background: #0c0c10;
            color: #ffffff;
            font-family: "Titillium Web", sans-serif;
            margin: 0;
            padding: 20px;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            min-height: 100vh;
            box-sizing: border-box;
        }
        .scanner-container {
            width: 100%;
            max-width: 480px;
            background: #14141c;
            border: 1px solid #282838;
            border-radius: 18px;
            padding: 25px;
            box-shadow: 0 0 40px rgba(138, 43, 226, 0.2);
            text-align: center;
            box-sizing: border-box;
        }
        #reader {
            width: 100%;
            border-radius: 12px;
            overflow: hidden;
            border: 1px solid #383848;
            background: #000;
            margin-top: 15px;
        }
        #reader video {
            width: 100% !important;
            border-radius: 12px;
        }
        .camera-status {
            margin-top: 10px;
            font-size: 12px;
            color: #9ca3af;
            min-height: 18px;
        }
        .manual-section {
            margin-top: 22px;
            border-top: 1px solid rgba(255, 255, 255, 0.08);
            padding-top: 18px;
            text-align: left;
        }
        .manual-section label {
            display: block;
            font-size: 11px;
            font-weight: 700;
            color: #9ca3af;
            text-transform: uppercase;
            margin-bottom: 8px;
            letter-spacing: 0.5px;
        }
        .manual-input-group {
            display: flex;
            gap: 10px;
        }
        .manual-input {
            flex: 1;
            padding: 12px;
            background: #0c0c10;
            border: 1px solid #282838;
            border-radius: 10px;
            color: #fff;
            font-family: inherit;
            font-size: 14px;
            outline: none;
        }
        .manual-input:focus {
            border-color: #8a2be2;
        }
        .manual-btn {
            background: #8a2be2;
            color: #fff;
            border: none;
            padding: 0 18px;
            border-radius: 10px;
            font-weight: 700;
            font-family: inherit;
            cursor: pointer;
            transition: background 0.2s;
        }
        .manual-btn:hover {
            background: #9d4edd;
        }
        .gate-footer-links {
            margin-top: 20px;
            display: flex;
            justify-content: center;
            gap: 18px;
            flex-wrap: wrap;
        }
        .gate-footer-links a {
            color: #9ca3af;
            font-size: 13px;
            text-decoration: none;
            font-weight: 600;
        }
        .gate-footer-links a:hover {
            color: #ffffff;
        }
    </style>
</head>
<body>

    <div class="scanner-container">
        <span class="rn-section-label" style="color: #8a2be2; display: block; margin-bottom: 5px;">
            GATE CHECK-IN &middot; <?= htmlspecialchars($user['full_name'] ?: $user['username'], ENT_QUOTES, 'UTF-8') ?>
        </span>
        <h2 style="font-size: 22px; font-weight: 900; margin: 0;">SCAN TICKET QR</h2>
        <p style="color: #9ca3af; font-size: 13px; margin-top: 5px;">Point your camera at the attendee's ticket pass.</p>

        <div id="reader"></div>
        <div id="cameraStatus" class="camera-status">Initializing camera...</div>

        <div class="manual-section">
            <label for="manualOrderInput">Or Enter Order ID Manually</label>
            <form action="verify.php" method="get" class="manual-input-group">
                <input type="text" id="manualOrderInput" name="order_id" class="manual-input" placeholder="e.g. RN-TKT-..." required>
                <button type="submit" class="manual-btn">Verify</button>
            </form>
        </div>

        <div class="gate-footer-links">
            <a href="/rave/index.php">&larr; Return to Home</a>
            <a href="/rave/logout.php" style="color: #d8b4fe;">Sign Out</a>
        </div>
    </div>

    <script>
        let html5QrCode = null;
        let isHandlingScan = false;

        function extractOrderId(rawText) {
            const text = String(rawText || '').trim();
            try {
                if (text.startsWith('http://') || text.startsWith('https://')) {
                    const url = new URL(text);
                    const paramOrder = url.searchParams.get('order_id');
                    if (paramOrder) {
                        return paramOrder.trim();
                    }
                }
            } catch (e) {
                // Plain order ID or non-URL string
            }

            const match = text.match(/order_id=([^&\s]+)/i);
            if (match && match[1]) {
                return decodeURIComponent(match[1]).trim();
            }
            return text;
        }

        function onScanSuccess(decodedText) {
            if (isHandlingScan) return;
            isHandlingScan = true;

            const statusEl = document.getElementById('cameraStatus');
            if (statusEl) {
                statusEl.textContent = 'Ticket detected. Opening verification...';
            }

            const orderId = extractOrderId(decodedText);
            const targetUrl = `verify.php?order_id=${encodeURIComponent(orderId)}`;

            if (html5QrCode) {
                html5QrCode.stop().then(() => {
                    window.location.href = targetUrl;
                }).catch(() => {
                    window.location.href = targetUrl;
                });
            } else {
                window.location.href = targetUrl;
            }
        }

        function onScanFailure() {
            // Routine frame miss while actively scanning
        }

        document.addEventListener('DOMContentLoaded', () => {
            const statusEl = document.getElementById('cameraStatus');

            if (typeof Html5Qrcode === 'undefined') {
                if (statusEl) {
                    statusEl.textContent = 'QR camera module unavailable. Use manual Order ID entry below.';
                }
                return;
            }

            html5QrCode = new Html5Qrcode("reader");
            html5QrCode.start(
                { facingMode: "environment" },
                { fps: 10, qrbox: { width: 250, height: 250 } },
                onScanSuccess,
                onScanFailure
            ).then(() => {
                if (statusEl) {
                    statusEl.textContent = 'Camera active — hold QR code inside the frame.';
                }
            }).catch(() => {
                if (statusEl) {
                    statusEl.textContent = 'Camera unavailable or permission denied. Use manual Order ID entry below.';
                }
            });
        });
    </script>
</body>
</html>