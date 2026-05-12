<?php
/**
 * auth/verify_otp.php
 * OTP verification after login. Also handles registration verification
 * when $_SESSION['verify_user_id'] is set instead of otp_user_id.
 */
session_start();
date_default_timezone_set('Africa/Accra');

require_once "../config/db.php";
require_once "../includes/mailer.php";

// ── Guard: must have OTP session ──────────────────────────────────
$is_register = isset($_SESSION['verify_user_id']); // came from register
$is_login    = isset($_SESSION['otp_user_id']);     // came from login

if (!$is_register && !$is_login) {
    header("Location: login.php?error=expired");
    exit();
}

// Normalise — use same variable names regardless of flow
$user_id = $is_register ? (int)$_SESSION['verify_user_id'] : (int)$_SESSION['otp_user_id'];
$role    = $is_register ? ($_SESSION['verify_role']  ?? '') : ($_SESSION['otp_role']  ?? '');
$email   = $is_register ? ($_SESSION['verify_email'] ?? '') : ($_SESSION['otp_email'] ?? '');
$phone   = $is_register ? ($_SESSION['verify_phone'] ?? '') : ($_SESSION['otp_phone'] ?? '');

// Mask email for display: ba***@gmail.com
function maskEmail(string $email): string {
    $parts = explode('@', $email);
    if (count($parts) !== 2) return $email;
    [$local, $domain] = $parts;
    if (strlen($local) <= 2) return $local . '@' . $domain;
    return substr($local, 0, 2) . str_repeat('*', max(2, strlen($local) - 2)) . '@' . $domain;
}
$maskedEmail = maskEmail($email);

$error   = '';
$success = '';
$warn    = $_GET['warn'] ?? '';

// ─────────────────────────────────────────────────────────────────
// RESEND OTP
// ─────────────────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'resend') {

    // Rate limit: max 3 resends per 5 minutes
    $rc = $conn->prepare("SELECT COUNT(*) AS cnt FROM login_otp WHERE user_id = ? AND role = ? AND created_at > DATE_SUB(NOW(), INTERVAL 5 MINUTE)");
    $rc->bind_param("is", $user_id, $role);
    $rc->execute();
    $count = (int)$rc->get_result()->fetch_assoc()['cnt'];
    $rc->close();

    if ($count >= 3) {
        $error = "Too many requests. Please wait a few minutes before requesting a new code.";
    } else {
        $code    = (string)rand(100000, 999999);
        $expires = date('Y-m-d H:i:s', strtotime('+5 minutes'));

        $del = $conn->prepare("DELETE FROM login_otp WHERE user_id = ? AND role = ?");
        $del->bind_param("is", $user_id, $role);
        $del->execute();
        $del->close();

        $ins = $conn->prepare("INSERT INTO login_otp (user_id, email, role, table_name, code, expires_at) VALUES (?, ?, ?, ?, ?, ?)");
        $table_name = ($role === 'student') ? 'students' : (($role === 'lecturer') ? 'lecturers' : 'admins');
        $ins->bind_param("isssss", $user_id, $email, $role, $table_name, $code, $expires);
        $ins->execute();
        $ins->close();

        $context = $is_register ? 'register' : 'login';
        if (sendOTPEmail($email, $code, $context, $phone)) {
            $success = "A new code has been sent to {$maskedEmail}.";
        } else {
            $error = "Failed to send email. Please try again.";
        }
    }
}

// ─────────────────────────────────────────────────────────────────
// VERIFY OTP
// ─────────────────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'verify') {

    // Collect 6 digits from individual inputs
    if (isset($_POST['d1'])) {
        $code = trim(
            ($_POST['d1'] ?? '') . ($_POST['d2'] ?? '') . ($_POST['d3'] ?? '') .
            ($_POST['d4'] ?? '') . ($_POST['d5'] ?? '') . ($_POST['d6'] ?? '')
        );
    } else {
        $code = trim($_POST['code'] ?? '');
    }

    if ($code === '' || strlen($code) < 6) {
        $error = "Please enter the complete 6-digit code.";
    } elseif (!ctype_digit($code)) {
        $error = "OTP must be digits only.";
    } else {
        $stmt = $conn->prepare("
            SELECT id FROM login_otp
            WHERE user_id = ? AND role = ? AND code = ? AND expires_at > NOW()
            ORDER BY id DESC LIMIT 1
        ");
        $stmt->bind_param("iss", $user_id, $role, $code);
        $stmt->execute();
        $result = $stmt->get_result();

        if ($result && $result->num_rows > 0) {
            $stmt->close();

            // ── Clean up used OTPs ──
            $del = $conn->prepare("DELETE FROM login_otp WHERE user_id = ? AND role = ?");
            $del->bind_param("is", $user_id, $role);
            $del->execute();
            $del->close();

            // ── REGISTRATION FLOW: activate account ──
            if ($is_register) {
                $table = ($role === 'student') ? 'students' : 'lecturers';
                $act   = $conn->prepare("UPDATE `{$table}` SET status = 'active' WHERE id = ?");
                $act->bind_param("i", $user_id);
                $act->execute();
                $act->close();
                
                // We don't exit here anymore; we fall through to log them in
            }

            // ── LOGIN/SESSION FLOW: set full session ──
            session_regenerate_id(true);

            // ── Fetch user from the correct table ──
            // Try legacy role table first (students / lecturers / admins)
            $legacy_table = match($role) {
                'lecturer' => 'lecturers',
                'admin'    => 'admins',
                default    => 'students',
            };

            $user = null;

            $ur = $conn->prepare("SELECT * FROM `{$legacy_table}` WHERE id = ? LIMIT 1");
            $ur->bind_param("i", $user_id);
            $ur->execute();
            $user = $ur->get_result()->fetch_assoc();
            $ur->close();

            // If not in legacy table, fall back to unified users table
            if (!$user) {
                $ur2 = $conn->prepare("SELECT * FROM users WHERE id = ? LIMIT 1");
                $ur2->bind_param("i", $user_id);
                $ur2->execute();
                $user = $ur2->get_result()->fetch_assoc();
                $ur2->close();
            }

            if (!$user) {
                $error = "Account not found. Please contact admin.";
            } else {
                // ── Set session — handle both legacy and users table column names ──
                $_SESSION['user_id']       = (int)$user['id'];
                $_SESSION['name']          = $user['name']          ?? $user['full_name'] ?? '';
                $_SESSION['username']      = $user['name']          ?? $user['full_name'] ?? '';
                $_SESSION['user_email']    = $user['email'];
                $_SESSION['role']          = $role;
                $_SESSION['profile_image'] = $user['profile_image'] ?? '';

                // Extra session fields useful on dashboards
                if ($role === 'student') {
                    $_SESSION['student_number'] = $user['student_number'] ?? '';
                    $_SESSION['program_id']     = $user['program_id']     ?? '';
                }
                if ($role === 'lecturer') {
                    $_SESSION['lecturer_id'] = $user['lecturer_id'] ?? '';
                }

                // Clear OTP session vars
                unset(
                    $_SESSION['otp_user_id'],
                    $_SESSION['otp_role'],
                    $_SESSION['otp_email'],
                    $_SESSION['otp_name'],
                    $_SESSION['otp_source'],
                    $_SESSION['otp_profile_image'],
                    $_SESSION['verify_user_id'],
                    $_SESSION['verify_role'],
                    $_SESSION['verify_email'],
                    $_SESSION['verify_phone']
                );

                // Redirect by role
                $dest = match($role) {
                    'admin'    => '../admin/dashboard.php',
                    'lecturer' => '../lecturer/dashboard.php',
                    default    => '../student/dashboard.php',
                };
                header("Location: {$dest}");
                exit();
            }

        } else {
            $stmt->close();
            $error = "Invalid or expired code. Please check and try again.";
        }
    }
}

// ── OTP expiry check for countdown ───────────────────────────────
$expires_at = 300; // default 5 min
$exp = $conn->prepare("SELECT expires_at FROM login_otp WHERE user_id = ? AND role = ? ORDER BY id DESC LIMIT 1");
$exp->bind_param("is", $user_id, $role);
$exp->execute();
$expRow = $exp->get_result()->fetch_assoc();
$exp->close();
if ($expRow) {
    $expires_at = max(0, strtotime($expRow['expires_at']) - time());
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Verify OTP | OES — USTED</title>
<link rel="stylesheet" href="../assets/css/bootstrap.min.css">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css">
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600&family=Sora:wght@600;700&family=DM+Mono:wght@500&display=swap" rel="stylesheet">
<style>
:root {
    --teal:    #0d9488;
    --teal-dk: #0a7a71;
    --teal-dp: #1e5153;
    --navy:    #0f1f3d;
    --bg:      #f1f5f9;
    --white:   #ffffff;
    --muted:   #64748b;
    --border:  #e2e8f0;
    --danger:  #ef4444;
    --success: #10b981;
    --r:       10px;
}
*, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }
body {
    font-family: 'Inter', sans-serif;
    background: var(--bg);
    min-height: 100vh;
    display: flex; flex-direction: column;
}

nav {
    background: var(--navy); padding: .8rem 1.5rem;
    display: flex; align-items: center; justify-content: space-between;
    position: sticky; top: 0; z-index: 50;
}
.nav-brand {
    font-family: 'Sora', sans-serif; font-size: 1rem; color: #fff;
    display: flex; align-items: center; gap: 8px; text-decoration: none;
}
.nav-brand .dot {
    width: 28px; height: 28px; background: var(--teal);
    border-radius: 7px; display: grid; place-items: center;
    font-size: .85rem; color: #fff; flex-shrink: 0;
}

.wrap {
    flex: 1; display: flex;
    align-items: center; justify-content: center;
    padding: 2.5rem 1rem;
}

.card {
    width: 100%; max-width: 440px;
    background: var(--white);
    border-radius: 18px;
    box-shadow: 0 8px 40px rgba(0,0,0,.1);
    overflow: hidden;
}

.card-top {
    background: linear-gradient(135deg, var(--navy), var(--teal-dp));
    padding: 1.75rem 2rem;
    text-align: center;
    position: relative; overflow: hidden;
}
.card-top::before {
    content: ''; position: absolute; top: -40px; right: -40px;
    width: 130px; height: 130px;
    background: rgba(255,255,255,.05); border-radius: 50%;
}
.shield-wrap {
    width: 60px; height: 60px;
    background: rgba(255,255,255,.12);
    border: 1.5px solid rgba(255,255,255,.25);
    border-radius: 16px;
    display: grid; place-items: center;
    font-size: 1.6rem; color: #fff;
    margin: 0 auto 1rem;
    position: relative; z-index: 1;
}
.card-top h1 { font-family: 'Sora', sans-serif; font-size: 1.2rem; font-weight: 700; color: #fff; margin-bottom: .3rem; position: relative; z-index: 1; }
.card-top p  { font-size: .82rem; color: rgba(255,255,255,.6); position: relative; z-index: 1; }
.card-top .email-pill {
    display: inline-block; margin-top: .5rem;
    background: rgba(255,255,255,.12); border: 1px solid rgba(255,255,255,.2);
    border-radius: 20px; padding: .25rem .75rem;
    font-size: .82rem; font-weight: 600; color: #fff;
    font-family: 'DM Mono', monospace;
    position: relative; z-index: 1;
}

.card-body { padding: 1.8rem 2rem 2rem; }

.alert {
    padding: .7rem 1rem; border-radius: var(--r);
    font-size: .84rem; font-weight: 500;
    margin-bottom: 1.2rem;
    display: flex; align-items: center; gap: 8px;
}
.alert-danger  { background: #fef2f2; color: var(--danger);  border: 1px solid #fecaca; }
.alert-success { background: #ecfdf5; color: var(--success); border: 1px solid #a7f3d0; }
.alert-warning { background: #fffbeb; color: #b45309;        border: 1px solid #fde68a; }

.otp-row {
    display: flex; gap: .5rem; justify-content: center;
    margin: 1.4rem 0;
}
.otp-digit {
    width: 52px; height: 60px;
    border: 2px solid var(--border);
    border-radius: 12px;
    font-family: 'DM Mono', monospace;
    font-size: 1.5rem; font-weight: 700;
    text-align: center;
    color: var(--navy);
    background: var(--bg);
    outline: none;
    transition: border-color .18s, box-shadow .18s, background .18s;
    caret-color: var(--teal);
}
@media (max-width: 400px) {
    .otp-digit { width: 42px; height: 50px; font-size: 1.3rem; }
    .otp-row { gap: .3rem; }
}
.otp-digit:focus {
    border-color: var(--teal);
    background: #fff;
    box-shadow: 0 0 0 3px rgba(13,148,136,.12);
}
.otp-digit.filled  { border-color: var(--teal); background: #f0fdf9; }
.otp-digit.error   { border-color: var(--danger); background: #fef2f2; animation: shake .3s ease; }
@keyframes shake {
    0%,100% { transform: translateX(0); }
    20%,60%  { transform: translateX(-4px); }
    40%,80%  { transform: translateX(4px); }
}

.timer-row {
    display: flex; align-items: center; justify-content: center;
    gap: .4rem; margin-bottom: 1.2rem;
    font-size: .82rem; color: var(--muted);
}
.timer-val { font-family: 'DM Mono', monospace; font-size: .9rem; font-weight: 700; color: var(--teal); }
.timer-val.urgent { color: var(--danger); animation: pulse .6s infinite alternate; }
@keyframes pulse { to { opacity: .5; } }

.btn-verify {
    width: 100%; padding: .78rem;
    background: var(--teal); color: #fff;
    border: none; border-radius: var(--r);
    font-family: 'Inter', sans-serif; font-size: .9rem; font-weight: 600;
    cursor: pointer; transition: .2s;
    display: flex; align-items: center; justify-content: center; gap: 8px;
}
.btn-verify:hover { background: var(--teal-dk); }
.btn-verify:disabled { background: #94a3b8; cursor: not-allowed; }

.resend-row { text-align: center; margin-top: 1rem; font-size: .82rem; color: var(--muted); }
.resend-btn {
    background: none; border: none; padding: 0;
    color: var(--teal); font-weight: 600; font-size: .82rem;
    cursor: pointer; font-family: 'Inter', sans-serif; text-decoration: underline;
}
.resend-btn:disabled { color: var(--muted); cursor: not-allowed; text-decoration: none; }
.back-link { display: block; text-align: center; margin-top: .75rem; font-size: .8rem; color: var(--muted); text-decoration: none; }
.back-link:hover { color: var(--teal); }

footer { text-align: center; padding: 1rem; font-size: .75rem; color: var(--muted); }
</style>
</head>
<body>

<nav>
    <a class="nav-brand" href="login.php">
        <span class="dot"><i class="bi bi-mortarboard-fill"></i></span>
        Online Exam System
    </a>
</nav>

<div class="wrap">
<div class="card">

    <div class="card-top">
        <div class="shield-wrap"><i class="bi bi-shield-lock-fill"></i></div>
        <h1><?= $is_register ? 'Verify Your Email' : 'Two-Factor Verification' ?></h1>
        <p>
            <?php if ($warn === 'pending'): ?>
                Your account is not yet verified. Enter the code sent to your email.
            <?php elseif ($is_register): ?>
                Enter the code sent to activate your account
            <?php else: ?>
                Enter the 6-digit code to complete login
            <?php endif; ?>
        </p>
        <?php if ($email): ?>
            <div class="email-pill"><i class="bi bi-envelope me-1"></i><?= htmlspecialchars($maskedEmail) ?></div>
        <?php endif; ?>
    </div>

    <div class="card-body">

        <?php if (!empty($error)): ?>
            <div class="alert alert-danger"><i class="bi bi-exclamation-circle-fill"></i> <?= htmlspecialchars($error) ?></div>
        <?php endif; ?>
        <?php if (!empty($success)): ?>
            <div class="alert alert-success"><i class="bi bi-check-circle-fill"></i> <?= htmlspecialchars($success) ?></div>
        <?php endif; ?>
        <?php if ($warn === 'pending' && empty($error) && empty($success)): ?>
            <div class="alert alert-warning"><i class="bi bi-exclamation-triangle-fill"></i> Your account is not verified yet. A new code has been sent to your email.</div>
        <?php elseif ($warn === 'mail' && empty($error) && empty($success)): ?>
            <div class="alert alert-warning"><i class="bi bi-exclamation-triangle-fill"></i> Email delivery failed. Use the resend button below or contact admin.</div>
        <?php endif; ?>

        <form method="POST" id="otpForm">
            <input type="hidden" name="action" value="verify">

            <!-- Individual Digits -->
            <div class="otp-row" id="otpRow">
                <?php for ($i = 1; $i <= 6; $i++): ?>
                <input type="text" name="d<?= $i ?>" id="d<?= $i ?>"
                       class="otp-digit" maxlength="1"
                       inputmode="numeric" pattern="[0-9]"
                       autocomplete="one-time-code"
                       required>
                <?php endfor; ?>
            </div>

            <!-- Fallback Single Input (Hidden by default) -->
            <div id="fallbackRow" style="display:none; margin: 1.4rem 0;">
                <input type="text" name="code" id="singleCode"
                       class="form-control text-center fw-bold fs-4"
                       placeholder="Enter 6-digit code"
                       maxlength="6" inputmode="numeric" pattern="[0-9]{6}">
            </div>

            <div class="text-center mb-3">
                <button type="button" class="btn btn-link btn-sm text-muted" id="toggleInputBtn" style="font-size:.75rem; text-decoration:none;">
                    Can't type in the boxes? Use single field
                </button>
            </div>

            <div class="timer-row" id="timerRow">
                <i class="bi bi-clock"></i>
                Code expires in <span class="timer-val" id="timerVal">--:--</span>
            </div>

            <button type="submit" class="btn-verify" id="verifyBtn">
                <i class="bi bi-shield-check"></i> Verify Code
            </button>
        </form>

        <div class="resend-row">
            Didn't receive it?&nbsp;
            <form method="POST" style="display:inline">
                <input type="hidden" name="action" value="resend">
                <button type="submit" class="resend-btn" id="resendBtn">Resend Code</button>
            </form>
        </div>

        <a class="back-link" href="login.php"><i class="bi bi-arrow-left me-1"></i>Back to Login</a>
    </div>

</div>
</div>

<footer>&copy; <?= date('Y') ?> USTED — Online Examination System</footer>

<script>
const digits = document.querySelectorAll('.otp-digit');

digits.forEach((input, idx) => {
    input.addEventListener('input', e => {
        const val = e.target.value.replace(/\D/g, '');
        e.target.value = val.slice(-1);
        if (val && idx < digits.length - 1) digits[idx + 1].focus();
        updateFilled();
    });

    input.addEventListener('keydown', e => {
        if (e.key === 'Backspace' && !input.value && idx > 0) {
            digits[idx - 1].focus();
            digits[idx - 1].value = '';
            updateFilled();
        }
        if (e.key === 'ArrowLeft'  && idx > 0)                 digits[idx - 1].focus();
        if (e.key === 'ArrowRight' && idx < digits.length - 1) digits[idx + 1].focus();
    });

    input.addEventListener('paste', e => {
        e.preventDefault();
        const text = (e.clipboardData || window.clipboardData).getData('text').replace(/\D/g, '');
        if (!text) return;
        [...text.slice(0, 6)].forEach((ch, i) => { if (digits[i]) digits[i].value = ch; });
        digits[Math.min(text.length, 5)].focus();
        updateFilled();
    });
});

function updateFilled() {
    digits.forEach(d => d.classList.toggle('filled', d.value !== ''));
}

digits[0].focus();

// ── Toggle Input Mode ──
const toggleBtn   = document.getElementById('toggleInputBtn');
const otpRow      = document.getElementById('otpRow');
const fallbackRow = document.getElementById('fallbackRow');
const singleCode  = document.getElementById('singleCode');

toggleBtn.addEventListener('click', () => {
    const isIndividual = otpRow.style.display !== 'none';
    if (isIndividual) {
        otpRow.style.display = 'none';
        fallbackRow.style.display = 'block';
        toggleBtn.textContent = 'Use individual boxes';
        singleCode.focus();
        // Clear digits to avoid confusion
        digits.forEach(d => { d.required = false; });
        singleCode.required = true;
    } else {
        otpRow.style.display = 'flex';
        fallbackRow.style.display = 'none';
        toggleBtn.textContent = 'Can\'t type in the boxes? Use single field';
        digits[0].focus();
        digits.forEach(d => { d.required = true; });
        singleCode.required = false;
    }
});

// ── Countdown ──
let seconds = <?= (int)$expires_at ?>;
const timerVal  = document.getElementById('timerVal');
const verifyBtn = document.getElementById('verifyBtn');

function updateTimer() {
    if (seconds <= 0) {
        timerVal.textContent = 'Expired';
        timerVal.classList.add('urgent');
        verifyBtn.disabled = true;
        verifyBtn.innerHTML = '<i class="bi bi-x-circle"></i> Code Expired — Resend';
        return;
    }
    const m = String(Math.floor(seconds / 60)).padStart(2, '0');
    const s = String(seconds % 60).padStart(2, '0');
    timerVal.textContent = m + ':' + s;
    timerVal.classList.toggle('urgent', seconds <= 30);
    seconds--;
    setTimeout(updateTimer, 1000);
}
updateTimer();

// Shake on invalid OTP
<?php if (!empty($error) && strpos($error, 'Invalid') !== false): ?>
digits.forEach(d => { d.classList.add('error'); setTimeout(() => d.classList.remove('error'), 600); });
<?php endif; ?>
</script>
</body>
</html>