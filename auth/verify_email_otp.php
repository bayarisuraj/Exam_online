<?php
/**
 * auth/verify_email_otp.php
 * AJAX endpoint — verifies the OTP entered during registration form.
 *
 * POST params: email, code
 * Returns JSON: { success: bool, message: string, token: string }
 */
session_start();
date_default_timezone_set('Africa/Accra');
header('Content-Type: application/json');

require_once "../config/db.php";

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'message' => 'Invalid request.']);
    exit();
}

$email = strtolower(trim($_POST['email'] ?? ''));
$code  = trim($_POST['code'] ?? '');

if (!$email || !$code) {
    echo json_encode(['success' => false, 'message' => 'Missing email or code.']);
    exit();
}

if (!ctype_digit($code) || strlen($code) !== 6) {
    echo json_encode(['success' => false, 'message' => 'Invalid code format.']);
    exit();
}

// ── Check OTP ────────────────────────────────────────────────────
$stmt = $conn->prepare("
    SELECT id FROM login_otp
    WHERE email = ? AND role = 'email_verify' AND code = ? AND expires_at > NOW()
    ORDER BY id DESC LIMIT 1
");
$stmt->bind_param("ss", $email, $code);
$stmt->execute();
$row = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$row) {
    echo json_encode(['success' => false, 'message' => 'Invalid or expired code. Please try again.']);
    exit();
}

// ── Delete used OTP ───────────────────────────────────────────────
$del = $conn->prepare("DELETE FROM login_otp WHERE email = ? AND role = 'email_verify'");
$del->bind_param("s", $email);
$del->execute();
$del->close();

// ── Store verified email in session + generate a signed token ─────
// The token is a hash of email + secret so register.php can verify
// the email was truly OTP-confirmed (not just session-spoofed).
$secret = 'OES_EMAIL_VERIFY_SECRET_2025'; // change this to any long random string
$token  = hash('sha256', $email . $secret);

$_SESSION['email_verified']       = $email;
$_SESSION['email_verified_token'] = $token;

echo json_encode([
    'success' => true,
    'message' => 'Email verified successfully!',
    'token'   => $token
]);