<?php
declare(strict_types=1);

require_once __DIR__ . '/session.php';
require_once __DIR__ . '/../config/database.php';

/** Whitelisted role => table mapping (table names are never taken from user input). */
const ROLE_CONFIG = [
    'admin'    => ['table' => 'admins',    'id_column' => 'admin_id',    'dashboard' => 'admin/dashboard.php',    'label' => 'Admin'],
    'customer' => ['table' => 'customers', 'id_column' => 'customer_id', 'dashboard' => 'customer/dashboard.php', 'label' => 'Customer'],
    'runner'   => ['table' => 'runners',   'id_column' => 'runner_id',   'dashboard' => 'runner/dashboard.php',   'label' => 'Runner'],
];

const DB_ERROR_MESSAGE = 'Unable to connect to the database.';

function dashboard_path(string $role): string
{
    return ROLE_CONFIG[$role]['dashboard'] ?? 'auth/login.php';
}

function is_logged_in(): bool
{
    return !empty($_SESSION['user']['id']) && isset(ROLE_CONFIG[$_SESSION['user']['role'] ?? '']);
}

function current_user(): ?array
{
    return is_logged_in() ? $_SESSION['user'] : null;
}

/**
 * Verifies credentials against the table of the selected role.
 * Returns ['ok' => bool, 'error' => ?string, 'user' => ?array].
 */
function authenticate(string $role, string $email, string $password): array
{
    $fail = static fn (string $msg): array => ['ok' => false, 'error' => $msg, 'user' => null];

    if (!isset(ROLE_CONFIG[$role])) {
        return $fail('Please select a valid account role.');
    }
    $email = trim($email);
    if ($email === '') {
        return $fail('Please enter your email.');
    }
    if ($password === '') {
        return $fail('Please enter your password.');
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 150) {
        return $fail('Invalid email or password.');
    }

    $cfg = ROLE_CONFIG[$role];
    try {
        $stmt = db()->prepare(
            "SELECT {$cfg['id_column']} AS id, name, email, password_hash, account_status
             FROM {$cfg['table']} WHERE email = :email LIMIT 1"
        );
        $stmt->execute([':email' => $email]);
        $row = $stmt->fetch();
    } catch (PDOException $ex) {
        error_log('SettleJe login DB error: ' . $ex->getMessage());
        return $fail(DB_ERROR_MESSAGE);
    }

    // Always run one password hash operation so response time does not reveal whether the email exists.
    $hash  = $row ? (string) $row['password_hash'] : password_hash('settleje-dummy', PASSWORD_DEFAULT);
    $valid = password_verify($password, $hash) && $row !== false;

    if (!$valid) {
        return $fail('Invalid email or password.');
    }
    // A runner whose account is Inactive (new runner, unpaid or expired subscription) must still be able to log in to reach the
    // Subscription page; the server blocks only NEW orders (includes/runner_subscription.php). Customers and admins stay blocked.
    if ($row['account_status'] !== 'Active' && $role !== 'runner') {
        return $fail('Your account is inactive.');
    }

    return ['ok' => true, 'error' => null, 'user' => $row];
}

/**
 * Common login: finds the account by e-mail in the three EXISTING account tables (whitelisted in ROLE_CONFIG), verifies the
 * password with password_verify() and returns the role of the account that really matched. A role sent by the browser is never
 * used. Returns ['ok' => bool, 'error' => ?string, 'user' => ?array, 'role' => ?string].
 *
 * If the same e-mail exists in more than one table the login is refused (nothing is guessed or picked at random); this is only
 * said after the password was correct for one of them, so it cannot be used to find out which e-mails exist.
 */
function authenticate_any(string $email, string $password): array
{
    $fail = static fn (string $msg): array => ['ok' => false, 'error' => $msg, 'user' => null, 'role' => null];

    $email = trim($email);
    if ($email === '') {
        return $fail('Please enter your email.');
    }
    if ($password === '') {
        return $fail('Please enter your password.');
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 150) {
        return $fail('Invalid email or password.');
    }

    $found = [];   // role => row
    try {
        $pdo = db();
        foreach (ROLE_CONFIG as $role => $cfg) {
            $stmt = $pdo->prepare(
                "SELECT {$cfg['id_column']} AS id, name, email, password_hash, account_status
                 FROM {$cfg['table']} WHERE email = :email LIMIT 1"
            );
            $stmt->execute([':email' => $email]);
            $row = $stmt->fetch();
            if ($row !== false) {
                $found[$role] = $row;
            }
        }
    } catch (PDOException $ex) {
        error_log('SettleJe login DB error: ' . $ex->getMessage());
        return $fail(DB_ERROR_MESSAGE);
    }

    // Always run at least one password hash check so the response time does not reveal whether the e-mail exists.
    $matched = [];
    if (!$found) {
        password_verify($password, password_hash('settleje-dummy', PASSWORD_DEFAULT));
    }
    foreach ($found as $role => $row) {
        if (password_verify($password, (string) $row['password_hash'])) {
            $matched[] = $role;
        }
    }

    if (!$matched) {
        return $fail('Invalid email or password.');
    }
    if (count($found) > 1) {
        error_log('SettleJe login refused: e-mail exists in several account tables (' . implode(', ', array_keys($found)) . ')');
        return $fail('This email address is linked to more than one SettleJe account type, so you cannot be logged in automatically. Please contact the SettleJe administrator.');
    }

    $role = $matched[0];
    $row  = $found[$role];
    // A runner whose account is Inactive (new runner, unpaid or expired subscription) must still be able to log in to reach the
    // Subscription page; the server blocks only NEW orders (includes/runner_subscription.php). Customers and admins stay blocked.
    if ($row['account_status'] !== 'Active' && $role !== 'runner') {
        return $fail('Your account is inactive.');
    }

    return ['ok' => true, 'error' => null, 'user' => $row, 'role' => $role];
}

function login_user(array $user, string $role): void
{
    session_regenerate_id(true);
    unset($_SESSION['csrf_token']);
    $_SESSION['user'] = [
        'id'    => (int) $user['id'],
        'name'  => (string) $user['name'],
        'email' => (string) $user['email'],
        'role'  => $role,
    ];
}

function logout_user(): void
{
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', [
            'expires'  => time() - 42000,
            'path'     => $p['path'],
            'domain'   => $p['domain'],
            'secure'   => $p['secure'],
            'httponly' => $p['httponly'],
            'samesite' => 'Lax',
        ]);
    }
    session_destroy();
    session_start();               // fresh, empty session (used for the "logged out" flash message)
    session_regenerate_id(true);
}

/**
 * Inserts a new customer or runner using the existing columns only.
 * Customers: account_status / availability / created_at are left to the database defaults. Runners are always created Inactive
 * (set explicitly) with an initial Pending / Unpaid subscription record.
 * Returns ['ok' => bool, 'errors' => array, 'general' => ?string].
 */
function register_account(string $role, array $d): array
{
    if (!in_array($role, ['customer', 'runner'], true)) {
        return ['ok' => false, 'errors' => [], 'general' => 'Invalid registration type.'];
    }
    $table = ROLE_CONFIG[$role]['table'];

    try {
        $pdo  = db();
        $stmt = $pdo->prepare("SELECT email, student_id FROM {$table} WHERE email = :email OR student_id = :sid");
        $stmt->execute([':email' => $d['email'], ':sid' => $d['student_id']]);

        $errors = [];
        // The login page finds the role from the e-mail, so an e-mail must belong to ONE account type only (customers, runners, admins).
        foreach (ROLE_CONFIG as $cfg) {
            if ($cfg['table'] === $table) {
                continue;
            }
            $other = $pdo->prepare("SELECT 1 FROM {$cfg['table']} WHERE email = :email LIMIT 1");
            $other->execute([':email' => $d['email']]);
            if ($other->fetchColumn() !== false) {
                $errors['email'] = 'This email is already registered.';
            }
        }
        foreach ($stmt->fetchAll() as $row) {
            if (strcasecmp($row['email'], $d['email']) === 0) {
                $errors['email'] = 'This email is already registered.';
            }
            if (strcasecmp($row['student_id'], $d['student_id']) === 0) {
                $errors['student_id'] = 'This student ID is already registered.';
            }
        }
        if ($errors) {
            return ['ok' => false, 'errors' => $errors, 'general' => null];
        }

        $hash   = password_hash($d['password'], PASSWORD_DEFAULT);
        $params = [
            ':name'  => $d['name'],
            ':sid'   => $d['student_id'],
            ':email' => $d['email'],
            ':phone' => $d['phone'],
            ':hash'  => $hash,
            ':gender' => $d['gender'],                    // validated Male / Female (validate_registration)
        ];
        if ($role === 'customer') {
            $sql = 'INSERT INTO customers (name, student_id, email, phone_number, password_hash, gender)
                    VALUES (:name, :sid, :email, :phone, :hash, :gender)';
        } else {
            $sql = "INSERT INTO runners (name, student_id, email, phone_number, password_hash, gender, account_status)
                    VALUES (:name, :sid, :email, :phone, :hash, :gender, 'Inactive')";
        }
        if ($role === 'runner') {
            // New runner: account Inactive + initial subscription record (Pending / Unpaid, no dates) in ONE transaction.
            require_once __DIR__ . '/runner_subscription.php';
            $pdo->beginTransaction();
            try {
                $pdo->prepare($sql)->execute($params);
                rs_insert_pending($pdo, (int) $pdo->lastInsertId());
                $pdo->commit();
            } catch (PDOException $inner) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                throw $inner;
            }
        } else {
            $pdo->prepare($sql)->execute($params);
        }

        return ['ok' => true, 'errors' => [], 'general' => null];
    } catch (PDOException $ex) {
        error_log('SettleJe registration DB error: ' . $ex->getMessage());
        if ($ex->getCode() === '23000') {   // unique violation from a simultaneous registration
            return ['ok' => false, 'errors' => [], 'general' => 'An account with this email or student ID already exists.'];
        }
        $connectionCodes = [2002, 2006, 1044, 1045, 1049];
        $general = in_array((int) $ex->getCode(), $connectionCodes, true)
            ? DB_ERROR_MESSAGE
            : 'Something went wrong while creating your account. Please try again.';
        return ['ok' => false, 'errors' => [], 'general' => $general];
    }
}
