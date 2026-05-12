<?php
/**
 * auth/send_email_otp.php
 * AJAX endpoint — sends a verification OTP to an email address
 * during the registration form (before account is created).
 *
 * POST params: email, role
 * Returns JSON: { success: bool, message: string }
 */
session_start();
date_default_timezone_set('Africa/Accra');
header('Content-Type: application/json');

require_once "../config/db.php";
require_once "../includes/mailer.php";

// ── Only accept POST ──────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'message' => 'Invalid request.']);
    exit();
}

$email = strtolower(trim($_POST['email'] ?? ''));
$phone = trim($_POST['phone'] ?? '');
$role  = trim($_POST['role'] ?? 'student');

// ── Validate email format ─────────────────────────────────────────
if (!$email || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    echo json_encode(['success' => false, 'message' => 'Please enter a valid email address.']);
    exit();
}

if (!in_array($role, ['student', 'lecturer'])) {
    echo json_encode(['success' => false, 'message' => 'Invalid role.']);
    exit();
}

// ── Check email is not already registered ────────────────────────
$chk = $conn->prepare("
    SELECT 'student'  AS src FROM students  WHERE email = ?
    UNION
    SELECT 'lecturer'          FROM lecturers WHERE email = ?
    UNION
    SELECT 'user'              FROM users      WHERE email = ?
    LIMIT 1
");
$chk->bind_param("sss", $email, $email, $email);
$chk->execute();
if ($chk->get_result()->num_rows > 0) {
    echo json_encode(['success' => false, 'message' => 'This email is already registered. Please log in instead.']);
    $chk->close();
    exit();
}
$chk->close();

// ── Rate limit: max 3 OTPs per email per 5 minutes ───────────────
$rl = $conn->prepare("
    SELECT COUNT(*) AS cnt FROM login_otp
    WHERE email = ? AND role = 'email_verify'
    AND created_at > DATE_SUB(NOW(), INTERVAL 5 MINUTE)
");
$rl->bind_param("s", $email);
$rl->execute();
$count = (int)$rl->get_result()->fetch_assoc()['cnt'];
$rl->close();

if ($count >= 3) {
    echo json_encode(['success' => false, 'message' => 'Too many requests. Please wait a few minutes.']);
    exit();
}

// ── Delete any old pre-registration OTPs for this email ──────────
$del = $conn->prepare("DELETE FROM login_otp WHERE email = ? AND role = 'email_verify'");
$del->bind_param("s", $email);
$del->execute();
$del->close();

// ── Generate and store OTP ────────────────────────────────────────
$code    = (string)rand(100000, 999999);
$expires = date('Y-m-d H:i:s', strtotime('+10 minutes'));
$uid     = 0; // no user ID yet — account not created

$ins = $conn->prepare("
    INSERT INTO login_otp (user_id, email, role, code, expires_at)
    VALUES (?, ?, 'email_verify', ?, ?)
");
$ins->bind_param("isss", $uid, $email, $code, $expires);
$ins->execute();
$ins->close();

// ── Send the OTP email ────────────────────────────────────────────
$sent = sendOTPEmail($email, $code, 'register', $phone);

if ($sent) {
    // Store verified email token in session so register.php can trust it
    $_SESSION['email_otp_pending'] = $email;
    echo json_encode(['success' => true, 'message' => 'A 6-digit code has been sent to ' . $email . '. It expires in 10 minutes.']);
} else {
    echo json_encode(['success' => false, 'message' => 'Failed to send email. Please check the address and try again.']);
}