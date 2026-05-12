<?php
/**
 * auth/login_process.php
 * Handles login POST → verifies credentials → sends OTP → redirects to verify_otp.php
 */
session_start();
date_default_timezone_set('Africa/Accra');

// Block direct GET access
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header("Location: login.php");
    exit();
}

require_once "../config/db.php";
require_once "../includes/mailer.php";

$email    = trim($_POST['email']    ?? '');
$password = trim($_POST['password'] ?? '');

// ── Basic input guard ─────────────────────────────────────────────
if ($email === '' || $password === '') {
    header("Location: login.php?error=1");
    exit();
}

// ─────────────────────────────────────────────────────────────────
// Verify password — handles hashed AND legacy plain passwords
// ─────────────────────────────────────────────────────────────────
function verifyAndUpgrade(mysqli $conn, string $table, array $user, string $password): bool {
    if (password_verify($password, $user['password'])) {
        return true;
    }
    // Legacy plain-text password — auto-upgrade to hash
    if ($password === $user['password']) {
        $hash = password_hash($password, PASSWORD_DEFAULT);
        $upd  = $conn->prepare("UPDATE `{$table}` SET password = ? WHERE id = ?");
        $upd->bind_param("si", $hash, $user['id']);
        $upd->execute();
        $upd->close();
        return true;
    }
    return false;
}

// ─────────────────────────────────────────────────────────────────
// Finalize login (set full session) — bypasses OTP
// ─────────────────────────────────────────────────────────────────
function finalizeLogin(mysqli $conn, array $user, string $role, string $table): void {
    session_regenerate_id(true);

    // Ensure we have the latest user data (especially if coming from legacy table)
    // We need 'id', 'email', 'name'/'full_name', 'profile_image'
    
    $_SESSION['user_id']       = (int)$user['id'];
    $_SESSION['name']          = $user['name']          ?? $user['full_name'] ?? '';
    $_SESSION['username']      = $user['name']          ?? $user['full_name'] ?? '';
    $_SESSION['user_email']    = $user['email'];
    $_SESSION['role']          = $role;
    $_SESSION['profile_image'] = $user['profile_image'] ?? '';

    if ($role === 'student') {
        $_SESSION['student_number'] = $user['student_number'] ?? '';
        $_SESSION['program_id']     = $user['program_id']     ?? '';
    }
    if ($role === 'lecturer') {
        $_SESSION['lecturer_id'] = $user['lecturer_id'] ?? '';
    }

    $dest = match($role) {
        'admin'    => '../admin/dashboard.php',
        'lecturer' => '../lecturer/dashboard.php',
        default    => '../student/dashboard.php',
    };
    header("Location: {$dest}");
    exit();
}

// ─────────────────────────────────────────────────────────────────
// Generate + store OTP + send email
// ─────────────────────────────────────────────────────────────────
function dispatchOTP(mysqli $conn, array $user, string $email, string $role, string $tableName): bool {
    $code    = (string)rand(100000, 999999);
    $expires = date('Y-m-d H:i:s', strtotime('+5 minutes'));

    // Delete any previous unused OTP for this user
    $del = $conn->prepare("DELETE FROM login_otp WHERE user_id = ? AND role = ?");
    $del->bind_param("is", $user['id'], $role);
    $del->execute();
    $del->close();

    // Insert fresh OTP
    $ins = $conn->prepare("
        INSERT INTO login_otp (user_id, email, role, table_name, code, expires_at)
        VALUES (?, ?, ?, ?, ?, ?)
    ");
    $ins->bind_param("isssss", $user['id'], $email, $role, $tableName, $code, $expires);
    $ins->execute();
    $ins->close();

    // Send email
    return sendOTPEmail($email, $code, 'login', $user['phone_number'] ?? '');
}

// ─────────────────────────────────────────────────────────────────
// Store session data BEFORE OTP step (partial session)
// ─────────────────────────────────────────────────────────────────
function storePreOTPSession(array $user, string $role, string $source): void {
    $_SESSION['otp_user_id']       = (int)$user['id'];
    $_SESSION['otp_role']          = $role;
    $_SESSION['otp_email']         = $user['email'];
    $_SESSION['otp_name']          = $user['name'];
    $_SESSION['otp_phone']         = $user['phone_number'] ?? '';
    $_SESSION['otp_source']        = $source;
    $_SESSION['otp_profile_image'] = $user['profile_image'] ?? '';
}

// ─────────────────────────────────────────────────────────────────
// LOOKUP ORDER: admins → lecturers → students → users (fallback)
// ─────────────────────────────────────────────────────────────────
$tables = [
    'admins'    => 'admin',
    'lecturers' => 'lecturer',
    'students'  => 'student',
];

foreach ($tables as $table => $role) {

    $stmt = $conn->prepare("SELECT * FROM `{$table}` WHERE email = ? LIMIT 1");
    $stmt->bind_param("s", $email);
    $stmt->execute();
    $result = $stmt->get_result();

    if ($result && $result->num_rows > 0) {
        $user = $result->fetch_assoc();
        $stmt->close();

        // ── Wrong password ──
        if (!verifyAndUpgrade($conn, $table, $user, $password)) {
            header("Location: login.php?error=1");
            exit();
        }

        // ── Account not yet verified (still pending) ──
        if (isset($user['status']) && $user['status'] === 'pending') {
            // Re-send a fresh OTP so they can verify now
            $code    = (string)rand(100000, 999999);
            $expires = date('Y-m-d H:i:s', strtotime('+10 minutes'));

            $del = $conn->prepare("DELETE FROM login_otp WHERE user_id = ? AND role = ?");
            $del->bind_param("is", $user['id'], $role);
            $del->execute();
            $del->close();

            $ins = $conn->prepare("INSERT INTO login_otp (user_id, email, role, table_name, code, expires_at) VALUES (?, ?, ?, ?, ?, ?)");
            $ins->bind_param("isssss", $user['id'], $email, $role, $table, $code, $expires);
            $ins->execute();
            $ins->close();

            sendOTPEmail($email, $code, 'register', $user['phone_number'] ?? '');

            // Send them to verify_otp as a registration flow
            $_SESSION['verify_user_id'] = (int)$user['id'];
            $_SESSION['verify_role']    = $role;
            $_SESSION['verify_email']   = $email;

            header("Location: verify_otp.php?warn=pending");
            exit();
        }

        // ── Banned account ──
        if (isset($user['status']) && $user['status'] === 'banned') {
            header("Location: login.php?error=banned");
            exit();
        }

        // ── Check if we can skip OTP (logged out < 3 days ago) ──
        $skip_otp = false;
        $l_stmt = $conn->prepare("SELECT last_logout FROM users WHERE id = ?");
        $l_stmt->bind_param("i", $user['id']);
        $l_stmt->execute();
        $l_res = $l_stmt->get_result()->fetch_assoc();
        $l_stmt->close();

        if ($l_res && $l_res['last_logout']) {
            $diff = time() - strtotime($l_res['last_logout']);
            if ($diff < 3 * 24 * 60 * 60) {
                $skip_otp = true;
            }
        }

        if ($skip_otp) {
            finalizeLogin($conn, $user, $role, $table);
        } else {
            // ── All good — send login OTP ──
            storePreOTPSession($user, $role, $table);
            $sent = dispatchOTP($conn, $user, $email, $role, $table);

            header($sent ? "Location: verify_otp.php" : "Location: verify_otp.php?warn=mail");
            exit();
        }
    }

    $stmt->close();
}

// ── Fallback: unified users table ────────────────────────────────
$stmt = $conn->prepare("SELECT * FROM users WHERE email = ? LIMIT 1");
$stmt->bind_param("s", $email);
$stmt->execute();
$result = $stmt->get_result();

if ($result && $result->num_rows > 0) {
    $user = $result->fetch_assoc();
    $stmt->close();

    $role = $user['role'] ?? '';
    if (!in_array($role, ['student', 'lecturer', 'admin'])) {
        header("Location: login.php?error=1");
        exit();
    }

    if (!verifyAndUpgrade($conn, 'users', $user, $password)) {
        header("Location: login.php?error=1");
        exit();
    }

    // ── Check if we can skip OTP (logged out < 3 days ago) ──
    $skip_otp = false;
    if (isset($user['last_logout']) && $user['last_logout']) {
        $diff = time() - strtotime($user['last_logout']);
        if ($diff < 3 * 24 * 60 * 60) {
            $skip_otp = true;
        }
    }

    if ($skip_otp) {
        finalizeLogin($conn, $user, $role, 'users');
    } else {
        storePreOTPSession($user, $role, 'users');
        $sent = dispatchOTP($conn, $user, $email, $role, 'users');

        header($sent ? "Location: verify_otp.php" : "Location: verify_otp.php?warn=mail");
        exit();
    }
}

$stmt->close();

// ── No user found ─────────────────────────────────────────────────
header("Location: login.php?error=1");
exit();