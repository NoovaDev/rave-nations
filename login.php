<?php
declare(strict_types=1);

session_start();
require_once __DIR__ . '/config/database.php';

$errors = [];

function rnDashboardUrlForRole(string $role): string
{
    return match (strtolower(trim($role))) {
        'admin'         => 'admin/index.php',
        'support_agent' => 'support/index.php',
        'gate_keeper'   => 'gate/index.php',
        default         => 'index.php',
    };
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $identifier = trim((string) ($_POST['identifier'] ?? ''));
    $passwordInput = (string) ($_POST['password'] ?? '');

    if ($identifier === '' || $passwordInput === '') {
        $errors[] = 'Please enter both your username/email and password.';
    } else {
        try {
            $stmt = $pdo->prepare("
                SELECT id, username, email, password_hash, role, full_name, status
                FROM user_registration
                WHERE username = :username OR email = :email
                LIMIT 1
            ");
            $stmt->execute([
                'username' => $identifier,
                'email'    => $identifier,
            ]);
            $user = $stmt->fetch(PDO::FETCH_ASSOC);

            if ($user && password_verify($passwordInput, (string) $user['password_hash'])) {
                $status = strtolower(trim((string) ($user['status'] ?? '')));
                if ($status !== 'active') {
                    $errors[] = 'Your account is suspended or inactive.';
                } else {
                    session_regenerate_id(true);

                    $role = strtolower(trim((string) ($user['role'] ?? '')));
                    $_SESSION['user_id']   = (int) $user['id'];
                    $_SESSION['username']  = (string) ($user['username'] ?? '');
                    $_SESSION['full_name'] = (string) ($user['full_name'] ?? '');
                    $_SESSION['role']      = $role;

                    header('Location: ' . rnDashboardUrlForRole($role));
                    exit;
                }
            } else {
                $errors[] = 'Invalid username/email or password.';
            }
        } catch (PDOException $e) {
            error_log('Login error: ' . $e->getMessage());
            $errors[] = 'A database error occurred. Please try again.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Sign In | Rave Nations Portal</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Titillium+Web:wght@400;600;700;900&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="style/login.css?v=1.0">
</head>
<body class="login-body">

    <div class="rn-login-container">
        <div class="rn-login-card">

            <div class="rn-login-header">
                <h2>RAVE<span>NATIONS</span></h2>
                <p>Staff &amp; Management Portal</p>
            </div>

            <?php if (!empty($errors)): ?>
                <div class="alert alert-danger">
                    <?php foreach ($errors as $error): ?>
                        <div>&bull; <?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>

            <form action="login.php" method="POST" class="rn-login-form">

                <div class="form-group">
                    <label for="identifier">Username or Email</label>
                    <input type="text" id="identifier" name="identifier" placeholder="e.g. sadev_admin, pramudi_cs, sadev_gate" required>
                </div>

                <div class="form-group">
                    <label for="password">Password</label>
                    <input type="password" id="password" name="password" placeholder="••••••••" required>
                </div>

                <button type="submit" class="rn-login-btn">
                    Sign In to Dashboard
                </button>

            </form>

            <div class="rn-login-footer-link">
                Don't have an account? <a href="register.php">Register Staff</a>
            </div>

        </div>
    </div>

</body>
</html>