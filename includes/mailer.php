<?php
/**
 * includes/mailer.php
 * ─────────────────────────────────────────────────────────────
 * Single source of truth for all OES email sending.
 * Uses PHPMailer via Composer autoload.
 *
 * SETUP:
 *   1. cd to project root and run: composer require phpmailer/phpmailer
 *   2. Fill in YOUR_GMAIL and YOUR_APP_PASSWORD below.
 *      App password: https://myaccount.google.com/apppasswords
 *      (Requires 2FA enabled on your Google account)
 * ─────────────────────────────────────────────────────────────
 */

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\SMTP;
use PHPMailer\PHPMailer\Exception;

require_once __DIR__ . '/../vendor/autoload.php';

// ── SMTP CONFIG ───────────────────────────────────────────────────
define('MAIL_HOST',     'smtp.gmail.com');
define('MAIL_PORT',     587);
define('MAIL_SECURE',   'tls');
define('MAIL_USERNAME', 'surajbayari5@gmail.com');      // ← Change this
define('MAIL_PASSWORD', 'dhzg yqcw chpj ucjb'); // ← Change this
define('MAIL_FROM',     'surajbayari5@gmail.com');      // ← Change this
define('MAIL_FROM_NAME','USTED — OES');
define('MAIL_DEBUG',    0); // 0 = off | 2 = verbose (for testing)

// ── SMS CONFIG (ARKESEL GHANA EXAMPLE) ───────────────────────────
if (!defined('ARKESEL_API_KEY')) define('ARKESEL_API_KEY', '');
if (!defined('ARKESEL_SENDER_ID')) define('ARKESEL_SENDER_ID', 'OES_USTED');

// ─────────────────────────────────────────────────────────────────
// INTERNAL: Build a configured PHPMailer instance
// ─────────────────────────────────────────────────────────────────
function _oesMailer(): PHPMailer {
    $mail = new PHPMailer(true);
    $mail->SMTPDebug  = MAIL_DEBUG;
    $mail->isSMTP();
    $mail->Host       = MAIL_HOST;
    $mail->SMTPAuth   = true;
    $mail->Username   = MAIL_USERNAME;
    $mail->Password   = MAIL_PASSWORD;
    $mail->SMTPSecure = MAIL_SECURE;
    $mail->Port       = MAIL_PORT;
    $mail->setFrom(MAIL_FROM, MAIL_FROM_NAME);
    $mail->isHTML(true);
    $mail->CharSet = 'UTF-8';
    return $mail;
}

/**
 * SEND SMS VIA ARKESEL (GHANA)
 * Falls back to local logging if no API key
 */
function sendSMS(string $phone, string $message): bool {
    // Basic number normalization (for Ghana)
    $phone = preg_replace('/\D/', '', $phone);
    if (strlen($phone) === 10 && $phone[0] === '0') {
        $phone = '233' . substr($phone, 1);
    }

    if (!ARKESEL_API_KEY) {
        error_log("[OES SMS] No API key. SMS to {$phone} would be: {$message}");
        return false;
    }

    $url = "https://sms.arkesel.com/sms/api?action=send-sms&api_key=" . urlencode(ARKESEL_API_KEY) .
           "&to=" . urlencode($phone) . "&from=" . urlencode(ARKESEL_SENDER_ID) .
           "&sms=" . urlencode($message);

    try {
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 10);
        $response = curl_exec($ch);
        curl_close($ch);

        $res = json_decode($response, true);
        if ($res && (isset($res['code']) && $res['code'] == 'ok' || isset($res['status']) && $res['status'] == 'success')) {
            return true;
        }
        error_log("[OES SMS] API Error: " . $response);
        return false;
    } catch (\Exception $e) {
        error_log("[OES SMS] Curl failed: " . $e->getMessage());
        return false;
    }
}

// ─────────────────────────────────────────────────────────────────
// SHARED: HTML email wrapper
// ─────────────────────────────────────────────────────────────────
function _oesEmailWrap(string $title, string $body): string {
    return "
>
<!DOCTYPE html>
<html>
<head>
<meta charset='UTF-8'>
<meta name='viewport' content='width=device-width,initial-scale=1'>
</head>
<body style='margin:0;padding:0;background:#f1f5f9;font-family:Arial,sans-serif;'>
<table width='100%' cellpadding='0' cellspacing='0' style='background:#f1f5f9;padding:30px 0'>
  <tr><td align='center'>
    <table width='520' cellpadding='0' cellspacing='0' style='background:#ffffff;border-radius:14px;overflow:hidden;box-shadow:0 4px 20px rgba(0,0,0,.08);max-width:520px;width:100%'>

      <!-- Header -->
      <tr>
        <td style='background:linear-gradient(135deg,#1e5153,#3d8b8d);padding:28px 32px;text-align:center'>
          <div style='display:inline-block;background:rgba(255,255,255,.15);border:1px solid rgba(255,255,255,.25);border-radius:10px;width:44px;height:44px;line-height:44px;text-align:center;margin-bottom:10px;font-size:20px;'>&#127979;</div>
          <div style='color:#fff;font-size:11px;font-weight:700;letter-spacing:.1em;text-transform:uppercase;opacity:.7;margin-bottom:4px'>USTED — Online Examination System</div>
          <h1 style='color:#fff;font-size:18px;font-weight:700;margin:0'>{$title}</h1>
        </td>
      </tr>

      <!-- Body -->
      <tr>
        <td style='padding:32px;color:#1a2e35;font-size:15px;line-height:1.6'>
          {$body}
        </td>
      </tr>

      <!-- Footer -->
      <tr>
        <td style='background:#f7fafa;border-top:1px solid #e2ecec;padding:18px 32px;text-align:center'>
          <p style='margin:0;font-size:11px;color:#7a9a9c'>This is an automated message from USTED OES. Do not reply to this email.</p>
          <p style='margin:6px 0 0;font-size:11px;color:#7a9a9c'>&copy; " . date('Y') . " University of Science, Technology, Environment and Development</p>
        </td>
      </tr>

    </table>
  </td></tr>
</table>
</body>
</html>";
}

// ─────────────────────────────────────────────────────────────────
// 1. SEND LOGIN OTP
// ─────────────────────────────────────────────────────────────────
function sendOTPEmail(string $to, string $code, string $context = 'login', string $phone = ''): bool {

    $label   = $context === 'register' ? 'Registration Verification' : 'Login Verification';
    $expires = $context === 'register' ? '10 minutes' : '5 minutes';

    $digits = '';
    foreach (str_split($code) as $d) {
        $digits .= "<span style='display:inline-block;width:42px;height:52px;line-height:52px;text-align:center;
                    background:#eaf5f5;border:2px solid #c0dfe0;border-radius:8px;
                    font-size:26px;font-weight:700;color:#2d6e70;margin:0 3px;
                    letter-spacing:0;font-family:monospace'>{$d}</span>";
    }

    $body = "
        <p style='margin:0 0 20px'>Hello,</p>
        <p style='margin:0 0 24px'>Use the verification code below to complete your <strong>{$label}</strong>.</p>

        <div style='text-align:center;margin:28px 0'>
            {$digits}
        </div>

        <div style='background:#fff8e1;border:1px solid #ffe082;border-radius:8px;padding:12px 16px;margin:24px 0;display:flex;align-items:center;gap:10px'>
            <span style='font-size:18px'>&#9200;</span>
            <span style='font-size:13px;color:#c97c10'><strong>This code expires in {$expires}.</strong> Do not share it with anyone.</span>
        </div>

        <p style='margin:24px 0 0;font-size:13px;color:#7a9a9c'>If you did not request this code, you can safely ignore this email. Your account remains secure.</p>
    ";

    $emailSent = false;
    try {
        $mail = _oesMailer();
        $mail->addAddress($to);
        $mail->Subject = "Your OES Verification Code: {$code}";
        $mail->Body    = _oesEmailWrap($label, $body);
        $mail->AltBody = "Your OES verification code is: {$code}. It expires in {$expires}.";
        $mail->send();
        $emailSent = true;
    } catch (Exception $e) {
        error_log('[OES Mailer] sendOTPEmail failed for ' . $to . ': ' . $e->getMessage());
    }

    // Fallback to SMS if email failed OR if phone is provided and email is slow/offline
    if (!$emailSent && $phone) {
        $smsMsg = "Your USTED OES verification code is: {$code}. Expires in {$expires}.";
        return sendSMS($phone, $smsMsg);
    }

    return $emailSent;
}

// ─────────────────────────────────────────────────────────────────
// 2. SEND WELCOME EMAIL (after account approved)
// ─────────────────────────────────────────────────────────────────
function sendWelcomeEmail(string $to, string $name, string $role, string $phone = ''): bool {

    $roleLabel = ucfirst($role);
    $loginUrl  = (isset($_SERVER['HTTP_HOST']) ? 'http://' . $_SERVER['HTTP_HOST'] : '') . '/Exam_online/auth/login.php';

    $body = "
        <p style='margin:0 0 16px'>Dear <strong>" . htmlspecialchars($name) . "</strong>,</p>
        <p style='margin:0 0 20px'>Welcome to the <strong>USTED Online Examination System</strong>! Your {$roleLabel} account has been <span style='color:#267a52;font-weight:700'>approved and activated</span>.</p>

        <div style='background:#eaf5f5;border-left:4px solid #3d8b8d;border-radius:6px;padding:14px 18px;margin:20px 0'>
            <p style='margin:0;font-size:13px;color:#2d6e70'><strong>Your Role:</strong> {$roleLabel}</p>
            <p style='margin:6px 0 0;font-size:13px;color:#2d6e70'><strong>Login:</strong> <a href='{$loginUrl}' style='color:#3d8b8d'>{$loginUrl}</a></p>
        </div>

        <p style='margin:20px 0 0;font-size:13px;color:#7a9a9c'>If you have any issues accessing your account, please contact the system administrator.</p>
    ";

    $emailSent = false;
    try {
        $mail = _oesMailer();
        $mail->addAddress($to, $name);
        $mail->Subject = "Welcome to USTED OES — Account Activated";
        $mail->Body    = _oesEmailWrap('Welcome to OES', $body);
        $mail->AltBody = "Welcome {$name}! Your {$roleLabel} account on USTED OES is now active. Login at: {$loginUrl}";
        $mail->send();
        $emailSent = true;
    } catch (Exception $e) {
        error_log('[OES Mailer] sendWelcomeEmail failed for ' . $to . ': ' . $e->getMessage());
    }

    if (!$emailSent && $phone) {
        $smsMsg = "Welcome to USTED OES! Your {$roleLabel} account is approved. Login: {$loginUrl}";
        return sendSMS($phone, $smsMsg);
    }

    return $emailSent;
}

// ─────────────────────────────────────────────────────────────────
// 3. SEND PASSWORD RESET OTP
// ─────────────────────────────────────────────────────────────────
function sendPasswordResetEmail(string $to, string $code, string $phone = ''): bool {

    $digits = '';
    foreach (str_split($code) as $d) {
        $digits .= "<span style='display:inline-block;width:42px;height:52px;line-height:52px;text-align:center;
                    background:#fdecea;border:2px solid #ffcdd2;border-radius:8px;
                    font-size:26px;font-weight:700;color:#b83232;margin:0 3px;
                    font-family:monospace'>{$d}</span>";
    }

    $body = "
        <p style='margin:0 0 20px'>A password reset was requested for your OES account. Use the code below:</p>

        <div style='text-align:center;margin:28px 0'>
            {$digits}
        </div>

        <div style='background:#fdecea;border:1px solid #ffcdd2;border-radius:8px;padding:12px 16px;margin:24px 0'>
            <span style='font-size:13px;color:#b83232'><strong>&#9888; This code expires in 15 minutes.</strong> If you did not request a reset, please change your password immediately.</span>
        </div>
    ";

    $emailSent = false;
    try {
        $mail = _oesMailer();
        $mail->addAddress($to);
        $mail->Subject = "OES Password Reset Code: {$code}";
        $mail->Body    = _oesEmailWrap('Password Reset Request', $body);
        $mail->AltBody = "Your OES password reset code is: {$code}. It expires in 15 minutes.";
        $mail->send();
        $emailSent = true;
    } catch (Exception $e) {
        error_log('[OES Mailer] sendPasswordResetEmail failed for ' . $to . ': ' . $e->getMessage());
    }

    if (!$emailSent && $phone) {
        $smsMsg = "Your OES password reset code is: {$code}. Expires in 15 minutes.";
        return sendSMS($phone, $smsMsg);
    }

    return $emailSent;
}