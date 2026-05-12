<?php
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

require_once __DIR__ . '/../vendor/autoload.php';

/**
 * MAIN FUNCTION: SEND OTP EMAIL
 */
function sendOTPEmail($to, $code) {

    $mail = new PHPMailer(true);

    try {
        // ─────────────────────────────
        // SMTP SETTINGS (GMAIL)
        // ─────────────────────────────
        $mail->isSMTP();
        $mail->Host = 'smtp.gmail.com';
        $mail->SMTPAuth = true;

        // ⚠️ CHANGE THIS
        $mail->Username = 'yourgmail@gmail.com';
        $mail->Password = 'your_app_password'; // Gmail App Password ONLY
        $mail->SMTPSecure = 'tls';
        $mail->Port = 587;

        // ─────────────────────────────
        // EMAIL INFO
        // ─────────────────────────────
        $mail->setFrom('yourgmail@gmail.com', 'OES Login System');
        $mail->addAddress($to);

        $mail->isHTML(true);
        $mail->Subject = "Your Login OTP Code";

        // ─────────────────────────────
        // EMAIL TEMPLATE
        // ─────────────────────────────
        $mail->Body = "
            <div style='font-family:Arial; padding:20px; text-align:center;'>
                <h2>Login Verification Code</h2>

                <p>Use this code to complete your login:</p>

                <div style='font-size:32px;
                            letter-spacing:8px;
                            font-weight:bold;
                            margin:20px 0;
                            color:#1a73e8;'>
                    $code
                </div>

                <p>This code expires in <b>5 minutes</b>.</p>

                <hr>
                <small>If this wasn't you, ignore this message.</small>
            </div>
        ";

        $mail->send();
        return true;

    } catch (Exception $e) {
        return false;
    }
}


/**
 * OPTIONAL BUT IMPORTANT: GENERATE OTP
 */
function generateOTP() {
    return rand(100000, 999999);
}