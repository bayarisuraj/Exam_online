<?php
session_start();
require_once "../config/db.php";

define('ADMIN_SECRET', 'ADM@OES');

$step    = 'gate';   // gate | form
$success = $error = "";

// ── Step 1: verify secret code ───────────────────────────────
if (isset($_POST['unlock'])) {
    if (trim($_POST['secret']) === ADMIN_SECRET) {
        $_SESSION['admin_gate'] = true;
    } else {
        $error = "Invalid access code.";
    }
}

// ── Step 2: register ─────────────────────────────────────────
if (isset($_POST['register'])) {
    if (empty($_SESSION['admin_gate'])) {
        $error = "Unauthorized.";
    } else {
        $name     = trim($_POST['name']     ?? '');
        $email    = trim($_POST['email']    ?? '');
        $phone    = trim($_POST['phone']    ?? '');
        $admin_id = trim($_POST['admin_id'] ?? '');
        $password = trim($_POST['password'] ?? '');
        $password2= trim($_POST['password2']?? '');

        if (empty($name) || empty($email) || empty($phone) || empty($admin_id) || empty($password)) {
            $error = "All fields are required.";
        } elseif ($password !== $password2) {
            $error = "Passwords do not match.";
        } else {
            $hashed = password_hash($password, PASSWORD_DEFAULT);
            $stmt   = $conn->prepare("INSERT INTO admins (name,email,phone_number,password,admin_id) VALUES (?,?,?,?,?)");
            $stmt->bind_param("sssss", $name, $email, $phone, $hashed, $admin_id);

            if ($stmt->execute()) {
                unset($_SESSION['admin_gate']); // one-time use
                $success = "Admin account created. <a href='login.php'>Sign in →</a>";
            } else {
                $error = "Email or Admin ID already exists.";
            }
            $stmt->close();
        }
    }
}

// Show form if gate passed
if (!empty($_SESSION['admin_gate'])) $step = 'form';
if ($success)                        $step = 'done';

$old = [
    'name'     => htmlspecialchars($_POST['name']     ?? ''),
    'email'    => htmlspecialchars($_POST['email']    ?? ''),
    'phone'    => htmlspecialchars($_POST['phone']    ?? ''),
    'admin_id' => htmlspecialchars($_POST['admin_id'] ?? ''),
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Admin Setup | OES</title>
<link rel="stylesheet" href="../assets/css/bootstrap.min.css">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css">
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600&family=Sora:wght@600;700&display=swap" rel="stylesheet">

<style>

:root {
    --navy:    #0f1f3d;
    --teal:    #0d9488;
    --teal-dk: #0a7a71;
    --amber:   #d97706;
    --amber-lt:#fef3c7;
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
background: #2d6e70;
    min-height: 100vh;
        font-family: 'Open Sans', 'Segoe UI', sans-serif;
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    padding: 2rem 1rem;
}


.card {
    width: 100%;
    max-width: 440px;
    background: var(--white);
    border-radius: 16px;
    box-shadow: 0 4px 28px rgba(0,0,0,.09);
    overflow: hidden;
    animation: up .35s cubic-bezier(.22,.68,0,1.2) both;
}
@keyframes up {
    from { opacity:0; transform:translateY(20px); }
    to   { opacity:1; transform:translateY(0); }
}

/* TOP */
.card-top {
    background: var(--navy);
    padding: 1.5rem 2rem;
    display: flex;
    align-items: center;
    gap: 12px;
}
.top-icon {
    width: 42px; height: 42px;
    background: rgba(217,119,6,.2);
    border: 1px solid rgba(217,119,6,.4);
    border-radius: 10px;
    display: grid;
    place-items: center;
    font-size: 1.15rem;
    color: #fbbf24;
    flex-shrink: 0;
}
.card-top h1 {
    font-family: 'Sora', sans-serif;
    font-size: 1.05rem;
    color: #fff;
    margin-bottom: 2px;
}
.card-top p { font-size: .78rem; color: rgba(255,255,255,.5); }

/* BODY */
.card-body { padding: 1.8rem 2rem 2rem; }

/* ALERT */
.alert {
    padding: .65rem .9rem;
    border-radius: var(--r);
    font-size: .84rem;
    font-weight: 500;
    margin-bottom: 1.3rem;
    display: flex;
    align-items: center;
    gap: 8px;
}
.alert-danger  { background:#fef2f2; color:var(--danger);  border:1px solid #fecaca; }
.alert-success { background:#ecfdf5; color:var(--success); border:1px solid #a7f3d0; }
.alert a { color: inherit; }

/* GATE notice */
.gate-notice {
    background: var(--amber-lt);
    border: 1px solid #fcd34d;
    border-radius: var(--r);
    padding: .8rem 1rem;
    font-size: .82rem;
    color: #92400e;
    margin-bottom: 1.4rem;
    display: flex;
    gap: 8px;
    align-items: flex-start;
}
.gate-notice i { margin-top: 2px; flex-shrink: 0; }

/* FIELDS */
.field { margin-bottom: 1rem; }
.field label {
    display: block;
    font-size: .74rem;
    font-weight: 600;
    color: var(--navy);
    text-transform: uppercase;
    letter-spacing: .4px;
    margin-bottom: 5px;
}
.inp { position: relative; }
.inp i.ic {
    position: absolute;
    left: 11px; top: 50%;
    transform: translateY(-50%);
    color: var(--muted);
    font-size: .85rem;
    pointer-events: none;
}
.inp input {
    width: 100%;
    padding: .6rem .8rem .6rem 2.2rem;
    border: 1.5px solid var(--border);
    border-radius: var(--r);
    font-family: 'Inter', sans-serif;
    font-size: .875rem;
    color: var(--navy);
    background: var(--bg);
    outline: none;
    transition: .2s;
}
.inp input:focus {
    border-color: var(--teal);
    background: var(--white);
    box-shadow: 0 0 0 3px rgba(13,148,136,.1);
}
.eye {
    position: absolute;
    right: 10px; top: 50%;
    transform: translateY(-50%);
    cursor: pointer;
    color: var(--muted);
    font-size: .85rem;
}

.row-2 { display: grid; grid-template-columns: 1fr 1fr; gap: 12px; }

.sec {
    font-size: .7rem;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: .7px;
    color: var(--teal);
    margin: 1rem 0 .8rem;
    display: flex;
    align-items: center;
    gap: 8px;
}
.sec::after { content:''; flex:1; height:1px; background:var(--border); }

/* BUTTONS */
.btn {
    width: 100%;
    padding: .72rem;
    border: none;
    border-radius: var(--r);
    font-family: 'Inter', sans-serif;
    font-size: .88rem;
    font-weight: 600;
    cursor: pointer;
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    transition: .2s;
    margin-top: .3rem;
}
.btn-unlock {
    background: var(--amber);
    color: #fff;
}
.btn-unlock:hover { background: #b45309; }
.btn-register {
    background: var(--teal);
    color: #fff;
}
.btn-register:hover { background: var(--teal-dk); }

.back-link {
    text-align: center;
    margin-top: .9rem;
    font-size: .8rem;
    color: var(--muted);
}
.back-link a { color: var(--teal); font-weight: 600; text-decoration: none; }

footer {
    margin-top: 1.5rem;
    font-size: .74rem;
    color: var(--muted);
}

@media (max-width: 480px) {
    .card-body { padding: 1.4rem 1.2rem; }
    .row-2 { grid-template-columns: 1fr; gap: 0; }
}
/* Topbar */
.topbar {
    width: 100%;
    max-width: 440px;
    background: var(--navy);
    border-radius: 16px 16px 0 0;
    display: flex;
    align-items: center;
    justify-content: space-between;
    padding: 1rem 1.5rem;
    box-shadow: 0 4px 16px rgba(0,0,0,.08);
    margin-bottom: 1rem;
}

.topbar a {
    text-decoration: none;
    color: #fff;
    display: flex;
    align-items: center;
    gap: 10px;
}

.topbar-brand-icon {
    width: 40px; height: 40px;
    background: rgba(217,119,6,.3);
    border-radius: 10px;
    display: grid;
    place-items: center;
    font-size: 1.25rem;
    color: #fbbf24;
}

.topbar-brand-text .uni {
    font-family: 'Sora', sans-serif;
    font-size: 1rem;
    font-weight: 600;
}

.topbar-brand-text .sys {
    font-size: .72rem;
    color: rgba(255,255,255,.7);
    margin-top: 2px;
}

.topbar-links a {
    font-size: .8rem;
    font-weight: 500;
    color: #fff;
    display: flex;
    align-items: center;
    gap: 4px;
    padding: .4rem .6rem;
    border-radius: var(--r);
    background: rgba(255,255,255,.05);
    transition: .2s;
}

.topbar-links a:hover {
    background: rgba(255,255,255,.15);
}
</style>
</head>
<!-- Topbar -->
<header class="topbar">
    <a class="topbar-brand" href="#">
        <div class="topbar-brand-icon"><i class="bi bi-mortarboard-fill"></i></div>
        <div class="topbar-brand-text">
            <div class="uni">USTED — Online Exam System</div>
            <div class="sys">Admin Portal</div>
        </div>
    </a>
    <div class="topbar-spacer"></div>
    <div class="topbar-links">
        <a href="../auth/login.php"><i class="bi bi-box-arrow-in-right"></i> Login</a>
    </div>
</header>
<body>

<div class="card">

    <div class="card-top">
        <div class="top-icon"><i class="bi bi-shield-lock-fill"></i></div>
        <div>
            <h1>Admin Setup</h1>
            <p><?= $step === 'gate' ? 'Enter access code to continue' : 'Create administrator account' ?></p>
        </div>
    </div>

    <div class="card-body">

        <?php if ($error): ?>
            <div class="alert alert-danger"><i class="bi bi-exclamation-circle-fill"></i> <?= $error ?></div>
        <?php endif; ?>

        <?php if ($success): ?>
            <div class="alert alert-success"><i class="bi bi-check-circle-fill"></i> <?= $success ?></div>
            <p class="back-link"><a href="login.php">← Go to Login</a></p>

        <?php elseif ($step === 'gate'): ?>
            <!-- ── Gate form ── -->
            <div class="gate-notice">
                <i class="bi bi-info-circle-fill"></i>
                This page is restricted. Enter the admin access code provided by the system administrator.
            </div>
            
            <form method="POST">
                <div class="field">
                    <label>Access Code</label>
                    <div class="inp">
                        <i class="bi bi-key-fill ic"></i>
                        <input type="password" name="secret" required placeholder="Enter access code" autocomplete="off">
                        <span class="eye" onclick="tp(this)"><i class="bi bi-eye"></i></span>
                    </div>
                </div>
                <button type="submit" name="unlock" class="btn btn-unlock">
                    <i class="bi bi-unlock-fill"></i> Unlock
                </button>
            </form>
            <p class="back-link"><a href="login.php">← Back to Login</a></p>

        <?php else: ?>
            <!-- ── Register form ── -->
            <form method="POST">

                <div class="sec">Personal Info</div>
                <div class="row-2">
                    <div class="field">
                        <label>Full Name</label>
                        <div class="inp">
                            <i class="bi bi-person ic"></i>
                            <input type="text" name="name" required placeholder="Admin Name" value="<?= $old['name'] ?>">
                        </div>
                    </div>
                    <div class="field">
                        <label>Email</label>
                        <div class="inp">
                            <i class="bi bi-envelope ic"></i>
                            <input type="email" name="email" required placeholder="admin@oes.com" value="<?= $old['email'] ?>">
                        </div>
                    </div>
                </div>

                <div class="field">
                    <label>Phone Number (for SMS backup)</label>
                    <div class="inp">
                        <i class="bi bi-phone ic"></i>
                        <input type="tel" name="phone" required placeholder="024XXXXXXX" value="<?= $old['phone'] ?>">
                    </div>
                </div>

                <div class="sec">Admin Details</div>
                <div class="field">
                    <label>Admin ID</label>
                    <div class="inp">
                        <i class="bi bi-hash ic"></i>
                        <input type="text" name="admin_id" required placeholder="A001" value="<?= $old['admin_id'] ?>">
                    </div>
                </div>

                <div class="sec">Security</div>
                <div class="row-2">
                    <div class="field">
                        <label>Password</label>
                        <div class="inp">
                            <i class="bi bi-lock ic"></i>
                            <input type="password" name="password" id="p1" required placeholder="••••••••">
                            <span class="eye" onclick="tp2('p1',this)"><i class="bi bi-eye"></i></span>
                        </div>
                    </div>
                    <div class="field">
                        <label>Confirm</label>
                        <div class="inp">
                            <i class="bi bi-lock-fill ic"></i>
                            <input type="password" name="password2" id="p2" required placeholder="••••••••">
                            <span class="eye" onclick="tp2('p2',this)"><i class="bi bi-eye"></i></span>
                        </div>
                    </div>
                </div>

                <button type="submit" name="register" class="btn btn-register">
                    <i class="bi bi-shield-check"></i> Create Admin Account
                </button>
            </form>

            <div class="card-foot">
            Forgot your password? Contact the
            <!-- <a href="mailto:ict@usted.edu.gh">ICT Support Desk</a> -->
            <a href="forgot_paword.php">ICT Support Desk</a>

        </div>
        <?php endif; ?>

    </div>
</div>

<footer>&copy; <?= date('Y') ?> Online Exam System &mdash; Restricted Access</footer>

<script>
// Gate password toggle (no id needed)
function tp(el) {
    const inp = el.closest('.inp').querySelector('input');
    inp.type = inp.type === 'text' ? 'password' : 'text';
    el.querySelector('i').className = inp.type === 'text' ? 'bi bi-eye-slash' : 'bi bi-eye';
}
// Form password toggle
function tp2(id, el) {
    const inp = document.getElementById(id);
    inp.type = inp.type === 'text' ? 'password' : 'text';
    el.querySelector('i').className = inp.type === 'text' ? 'bi bi-eye-slash' : 'bi bi-eye';
}
</script>
</body>
</html>