<?php
declare(strict_types=1);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/database.php';

function require_admin(PDO $pdo): array
{
    if (empty($_SESSION['admin_id'])) {
        header('Location: /rave/admin/login.php');
        exit;
    }

    $stmt = $pdo->prepare(
        'SELECT id, name, email
         FROM admins
         WHERE id = ? AND is_active = 1
         LIMIT 1'
    );

    $stmt->execute([(int) $_SESSION['admin_id']]);
    $admin = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$admin) {
        $_SESSION = [];
        session_regenerate_id(true);
        header('Location: /rave/admin/login.php');
        exit;
    }

    return $admin;
}

/**
 * Role-Based Access Control Guard for Admin, Support Agent, and Gate Keeper.
 *
 * @param string[] $allowedRoles
 */
function require_role(array $allowedRoles, string $loginPath = '/rave/login.php'): array
{
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }

    if (empty($_SESSION['user_id']) || empty($_SESSION['role'])) {
        header('Location: ' . $loginPath);
        exit;
    }

    $currentRole = strtolower(trim((string) $_SESSION['role']));
    $normalizedAllowed = array_map(static fn(string $r): string => strtolower(trim($r)), $allowedRoles);

    if (!in_array($currentRole, $normalizedAllowed, true)) {
        $target = match ($currentRole) {
            'admin'         => '/rave/admin/index.php',
            'support_agent' => '/rave/support/index.php',
            'gate_keeper'   => '/rave/gate/index.php',
            default         => '/rave/login.php',
        };
        header('Location: ' . $target);
        exit;
    }

    return [
        'id'        => (int) $_SESSION['user_id'],
        'username'  => (string) ($_SESSION['username'] ?? ''),
        'full_name' => (string) ($_SESSION['full_name'] ?? ''),
        'role'      => $currentRole,
    ];
}

function get_csrf_token(): string
{
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }
    if (empty($_SESSION['rn_csrf_token']) || !is_string($_SESSION['rn_csrf_token'])) {
        $_SESSION['rn_csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['rn_csrf_token'];
}

function valid_csrf(string $token): bool
{
    $sessionToken = $_SESSION['rn_csrf_token'] ?? '';
    return is_string($sessionToken) && $sessionToken !== '' && hash_equals($sessionToken, $token);
}

/**
 * Verify CSRF token for POST requests.
 */
function verify_csrf(): void
{
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }

    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
        http_response_code(405);
        exit('Method not allowed.');
    }

    $submittedToken = $_POST['csrf_token'] ?? '';

    if (!is_string($submittedToken) || !valid_csrf($submittedToken)) {
        http_response_code(403);
        exit('Invalid security token. Please refresh the page and try again.');
    }
}

/**
 * Redirect to an admin page.
 */
function go(string $page): never
{
    $allowedPages = [
        'dashboard.php',
        'events.php',
        'event_form.php',
        'analytics.php',
        'staff.php',
    ];

    if (!in_array($page, $allowedPages, true)) {
        http_response_code(400);
        exit('Invalid redirect.');
    }

    header('Location: /rave/admin/' . $page, true, 303);
    exit;
}