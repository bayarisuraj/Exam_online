<?php
session_start();
date_default_timezone_set('Africa/Accra');

require_once "../config/db.php";
require_once "../includes/mailer.php";

$success = $error = '';

// ─────────────────────────────────────────────────────────────────
// HANDLE REGISTRATION POST
// ─────────────────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['register'])) {

    $role      = $_POST['role']      ?? '';
    $name      = trim($_POST['name'] ?? '');
    $email     = strtolower(trim($_POST['email']     ?? ''));
    $phone     = trim($_POST['phone']     ?? '');
    $password  = $_POST['password']  ?? '';
    $password2 = $_POST['password2'] ?? '';

    // ── Validation ──
    if (!in_array($role, ['student', 'lecturer'])) {
        $error = "Please select a valid role.";
    } elseif (!$name || !$email || !$phone || !$password) {
        $error = "All required fields must be filled in.";
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = "Please enter a valid email address.";
    } elseif (strlen($phone) < 10) {
        $error = "Please enter a valid phone number.";
    } elseif (strlen($password) < 6) {
        $error = "Password must be at least 6 characters.";
    } elseif ($password !== $password2) {
        $error = "Passwords do not match.";
    }

    // ── Duplicate email check (both tables) ──
    if (!$error) {
        $chk = $conn->prepare("
            SELECT 'student' AS src FROM students  WHERE email = ?
            UNION
            SELECT 'lecturer'        FROM lecturers WHERE email = ?
            UNION
            SELECT 'user'            FROM users      WHERE email = ?
            LIMIT 1
        ");
        $chk->bind_param("sss", $email, $email, $email);
        $chk->execute();
        if ($chk->get_result()->num_rows > 0) {
            $error = "An account with this email already exists.";
        }
        $chk->close();
    }

    // ── Role-specific validation ──
    $student_number = '';
    $program_id     = 0;
    $program_name   = '';
    $lecturer_id_no = '';

    if (!$error) {
        if ($role === 'student') {
            $student_number = trim($_POST['student_number'] ?? '');
            $program_id     = (int)($_POST['program_id'] ?? 0);

            if (!$student_number) {
                $error = "Index Number is required.";
            } elseif (!$program_id) {
                $error = "Please select your program.";
            } else {
                // Duplicate student number
                $sc = $conn->prepare("SELECT id FROM students WHERE student_number = ? LIMIT 1");
                $sc->bind_param("s", $student_number);
                $sc->execute();
                if ($sc->get_result()->num_rows > 0) {
                    $error = "That Index Number is already registered.";
                }
                $sc->close();

                // Fetch program name
                if (!$error) {
                    $pg = $conn->prepare("SELECT name FROM programs WHERE id = ? LIMIT 1");
                    $pg->bind_param("i", $program_id);
                    $pg->execute();
                    $pg_row = $pg->get_result()->fetch_assoc();
                    $pg->close();
                    $program_name = $pg_row['name'] ?? '';
                    if (!$program_name) $error = "Invalid program selected.";
                }
            }

        } elseif ($role === 'lecturer') {
            $lecturer_id_no = trim($_POST['lecturer_id'] ?? '');
            if (!$lecturer_id_no) {
                $error = "Lecturer ID is required.";
            }
        }
    }

    // ── Insert account ──
    if (!$error) {
        $hashed = password_hash($password, PASSWORD_DEFAULT);
        $new_id = 0;

        if ($role === 'student') {
            $ins = $conn->prepare("
                INSERT INTO students (name, email, phone_number, password, student_number, program_id, program, status, created_at)
                VALUES (?, ?, ?, ?, ?, ?, ?, 'pending', NOW())
            ");
            $ins->bind_param("sssssis", $name, $email, $phone, $hashed, $student_number, $program_id, $program_name);
        } else {
            $ins = $conn->prepare("
                INSERT INTO lecturers (name, email, phone_number, password, lecturer_id, status, created_at)
                VALUES (?, ?, ?, ?, ?, 'pending', NOW())
            ");
            $ins->bind_param("sssss", $name, $email, $phone, $hashed, $lecturer_id_no);
        }

        if ($ins->execute()) {
            $new_id = (int)$conn->insert_id;
            $ins->close();
        } else {
            $error = "Registration failed. Please try again.";
            $ins->close();
        }

        if (!$error && $new_id) {
            $table_name = ($role === 'student') ? 'students' : 'lecturers';
            $code       = (string)rand(100000, 999999);
            $expires    = date('Y-m-d H:i:s', strtotime('+10 minutes'));

            // Remove any old OTPs for this email
            $del = $conn->prepare("DELETE FROM login_otp WHERE email = ? AND role = ?");
            $del->bind_param("ss", $email, $role);
            $del->execute();
            $del->close();

            // Insert OTP
            $otp = $conn->prepare("
                INSERT INTO login_otp (user_id, email, role, table_name, code, expires_at)
                VALUES (?, ?, ?, ?, ?, ?)
            ");
            $otp->bind_param("isssss", $new_id, $email, $role, $table_name, $code, $expires);
            $otp->execute();
            $otp->close();

            // Send OTP email
            $sent = sendOTPEmail($email, $code, 'register');

            // Store session for verify_otp.php
            $_SESSION['verify_user_id'] = $new_id;
            $_SESSION['verify_role']    = $role;
            $_SESSION['verify_email']   = $email;
            $_SESSION['verify_phone']   = $phone;

            if ($sent) {
                header("Location: verify_otp.php");
            } else {
                error_log("[OES Register] OTP email failed for: {$email}");
                header("Location: verify_otp.php?warn=mail");
            }
            exit();
        }
    }
}

// ── Load programs ─────────────────────────────────────────────────
$programs = [];
$pg = $conn->query("SELECT id, name FROM programs ORDER BY name ASC");
if ($pg) $programs = $pg->fetch_all(MYSQLI_ASSOC);

// ── Old input repopulation ────────────────────────────────────────
$old = [
    'role'           => htmlspecialchars($_POST['role']           ?? 'student'),
    'name'           => htmlspecialchars($_POST['name']           ?? ''),
    'email'          => htmlspecialchars($_POST['email']          ?? ''),
    'phone'          => htmlspecialchars($_POST['phone']          ?? ''),
    'student_number' => htmlspecialchars($_POST['student_number'] ?? ''),
    'lecturer_id'    => htmlspecialchars($_POST['lecturer_id']    ?? ''),
    'program_id'     => (int)($_POST['program_id'] ?? 0),
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Register | OES — USTED</title>
<link rel="stylesheet" href="../assets/css/bootstrap.min.css">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css">
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600&family=Sora:wght@600;700&display=swap" rel="stylesheet">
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
body { font-family: 'Inter', sans-serif; background: var(--bg); min-height: 100vh; display: flex; flex-direction: column; }

nav {
    background: var(--navy); padding: .8rem 1.5rem;
    display: flex; align-items: center; justify-content: space-between;
    position: sticky; top: 0; z-index: 50;
}
.nav-brand { font-family:'Sora',sans-serif; font-size:1rem; color:#fff; display:flex; align-items:center; gap:8px; text-decoration:none; }
.nav-brand .dot { width:28px; height:28px; background:var(--teal); border-radius:7px; display:grid; place-items:center; font-size:.85rem; color:#fff; flex-shrink:0; }
.nav-links { display:flex; gap:4px; }
.nav-links a { color:rgba(255,255,255,.7); font-size:.82rem; font-weight:500; padding:.35rem .75rem; border-radius:6px; text-decoration:none; transition:.15s; }
.nav-links a:hover, .nav-links a.active { color:#fff; background:rgba(255,255,255,.1); }

.wrap { flex:1; display:flex; align-items:flex-start; justify-content:center; padding:2.5rem 1rem 3rem; }

.card { width:100%; max-width:520px; background:var(--white); border-radius:18px; box-shadow:0 8px 40px rgba(0,0,0,.1); overflow:hidden; }

.card-top {
    background: linear-gradient(135deg, var(--navy), var(--teal-dp));
    padding:1.5rem 2rem; display:flex; align-items:center; gap:12px;
    position:relative; overflow:hidden;
}
.card-top::after { content:''; position:absolute; top:-40px; right:-40px; width:120px; height:120px; background:rgba(255,255,255,.04); border-radius:50%; }
.card-top-icon { width:44px; height:44px; background:rgba(13,148,136,.25); border:1px solid rgba(13,148,136,.4); border-radius:11px; display:grid; place-items:center; font-size:1.15rem; color:#2dd4bf; flex-shrink:0; position:relative; z-index:1; }
.card-top h1 { font-family:'Sora',sans-serif; font-size:1.1rem; color:#fff; margin-bottom:2px; position:relative; z-index:1; }
.card-top p  { font-size:.79rem; color:rgba(255,255,255,.5); position:relative; z-index:1; }
.card-body   { padding:1.8rem 2rem 2rem; }

.alert { padding:.7rem 1rem; border-radius:var(--r); font-size:.85rem; font-weight:500; margin-bottom:1.4rem; display:flex; align-items:center; gap:8px; }
.alert-success { background:#ecfdf5; color:var(--success); border:1px solid #a7f3d0; }
.alert-danger  { background:#fef2f2; color:var(--danger);  border:1px solid #fecaca; }

.role-tabs { display:grid; grid-template-columns:1fr 1fr; background:var(--bg); border:1.5px solid var(--border); border-radius:var(--r); padding:4px; gap:4px; margin-bottom:1.5rem; }
.role-tab { padding:.55rem; border-radius:7px; border:none; background:transparent; font-family:'Inter',sans-serif; font-size:.85rem; font-weight:500; color:var(--muted); cursor:pointer; display:flex; align-items:center; justify-content:center; gap:7px; transition:.2s; }
.role-tab:hover { color:var(--navy); }
.role-tab.active { background:var(--white); color:var(--teal); font-weight:600; box-shadow:0 1px 6px rgba(0,0,0,.08); }

.row-2 { display:grid; grid-template-columns:1fr 1fr; gap:12px; }
.field { margin-bottom:1rem; }
.field label { display:block; font-size:.73rem; font-weight:700; color:var(--navy); text-transform:uppercase; letter-spacing:.4px; margin-bottom:5px; }
.inp { position:relative; }
.inp i.ic { position:absolute; left:11px; top:50%; transform:translateY(-50%); color:var(--muted); font-size:.85rem; pointer-events:none; z-index:1; }
.inp input, .inp select {
    width:100%; padding:.6rem .8rem .6rem 2.2rem;
    border:1.5px solid var(--border); border-radius:var(--r);
    font-family:'Inter',sans-serif; font-size:.875rem;
    color:var(--navy); background:var(--bg); outline:none; transition:.2s;
    appearance:none;
}
.inp input:focus, .inp select:focus { border-color:var(--teal); background:var(--white); box-shadow:0 0 0 3px rgba(13,148,136,.1); }
.eye { position:absolute; right:10px; top:50%; transform:translateY(-50%); cursor:pointer; color:var(--muted); font-size:.85rem; z-index:2; }

.sec { font-size:.7rem; font-weight:700; text-transform:uppercase; letter-spacing:.7px; color:var(--teal); margin:1.1rem 0 .8rem; display:flex; align-items:center; gap:8px; }
.sec::after { content:''; flex:1; height:1px; background:var(--border); }

.rf { display:none; }
.rf.show { display:block; animation:slideUp .25s ease; }
@keyframes slideUp { from { opacity:0; transform:translateY(6px); } to { opacity:1; transform:none; } }

.btn-sub { width:100%; padding:.75rem; background:var(--teal); color:#fff; border:none; border-radius:var(--r); font-family:'Inter',sans-serif; font-size:.9rem; font-weight:600; cursor:pointer; transition:.2s; display:flex; align-items:center; justify-content:center; gap:8px; margin-top:.4rem; }
.btn-sub:hover { background:var(--teal-dk); }
.btn-sub:active { transform:scale(.99); }

.signin { text-align:center; margin-top:.9rem; font-size:.82rem; color:var(--muted); }
.signin a { color:var(--teal); font-weight:600; text-decoration:none; }
.admin-link { text-align:center; margin-top:.35rem; font-size:.74rem; }
.admin-link a { color:#94a3b8; text-decoration:none; border-bottom:1px dashed #cbd5e1; transition:color .15s; }
.admin-link a:hover { color:var(--muted); }

/* Password strength */
.pwd-strength { margin-top:.35rem; display:flex; gap:.3rem; }
.pwd-bar { height:3px; flex:1; border-radius:3px; background:var(--border); transition:background .3s; }

footer { text-align:center; padding:1rem; font-size:.75rem; color:var(--muted); }
@media(max-width:480px) { .card-body{padding:1.4rem 1.2rem;} .row-2{grid-template-columns:1fr;gap:0;} }
</style>
</head>
<body>

<nav>
    <a class="nav-brand" href="#">
        <span class="dot"><i class="bi bi-mortarboard-fill"></i></span>
        Online Exam System
    </a>
    <div class="nav-links">
        <a href="register.php" class="active">Register</a>
        <a href="login.php">Login</a>
    </div>
</nav>

<div class="wrap">
<div class="card">

    <div class="card-top">
        <div class="card-top-icon"><i class="bi bi-person-plus-fill"></i></div>
        <div>
            <h1>Create Account</h1>
            <p>A verification code will be sent to your email</p>
        </div>
    </div>

    <div class="card-body">

        <?php if ($success): ?><div class="alert alert-success"><i class="bi bi-check-circle-fill"></i> <?= $success ?></div><?php endif; ?>
        <?php if ($error):   ?><div class="alert alert-danger"><i class="bi bi-exclamation-circle-fill"></i> <?= htmlspecialchars($error) ?></div><?php endif; ?>

        <form method="POST" id="regForm">

            <!-- Role selector -->
            <div class="role-tabs">
                <button type="button" class="role-tab <?= $old['role'] !== 'lecturer' ? 'active' : '' ?>" id="tabStudent"  onclick="setRole('student')">
                    <i class="bi bi-person-workspace"></i> Student
                </button>
                <button type="button" class="role-tab <?= $old['role'] === 'lecturer' ? 'active' : '' ?>" id="tabLecturer" onclick="setRole('lecturer')">
                    <i class="bi bi-person-badge"></i> Lecturer
                </button>
            </div>
            <input type="hidden" name="role" id="roleInput" value="<?= $old['role'] ?: 'student' ?>">

            <!-- Personal info -->
            <div class="sec">Personal Information</div>
            <div class="row-2">
                <div class="field">
                    <label>Full Name</label>
                    <div class="inp">
                        <i class="bi bi-person ic"></i>
                        <input type="text" name="name" required placeholder="John Mensah" value="<?= $old['name'] ?>">
                    </div>
                </div>
                <div class="field">
                    <label>Email Address</label>
                    <div class="inp">
                        <i class="bi bi-envelope ic"></i>
                        <input type="email" name="email" required placeholder="you@email.com" value="<?= $old['email'] ?>">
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

            <!-- Student fields -->
            <div id="sfStudent" class="rf <?= $old['role'] !== 'lecturer' ? 'show' : '' ?>">
                <div class="sec">Student Details</div>
                <div class="row-2">
                    <div class="field">
                        <label>Index Number</label>
                        <div class="inp">
                            <i class="bi bi-123 ic"></i>
                            <input type="text" name="student_number" placeholder="20260001" value="<?= $old['student_number'] ?>">
                        </div>
                    </div>
                    <div class="field">
                        <label>Program</label>
                        <div class="inp">
                            <i class="bi bi-mortarboard ic"></i>
                            <select name="program_id">
                                <option value="">— Select Program —</option>
                                <?php foreach ($programs as $prog): ?>
                                <option value="<?= $prog['id'] ?>" <?= $old['program_id'] == $prog['id'] ? 'selected' : '' ?>>
                                    <?= htmlspecialchars($prog['name']) ?>
                                </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Lecturer fields -->
            <div id="sfLecturer" class="rf <?= $old['role'] === 'lecturer' ? 'show' : '' ?>">
                <div class="sec">Lecturer Details</div>
                <div class="field">
                    <label>Lecturer ID</label>
                    <div class="inp">
                        <i class="bi bi-hash ic"></i>
                        <input type="text" name="lecturer_id" placeholder="LEC-001" value="<?= $old['lecturer_id'] ?>">
                    </div>
                </div>
            </div>

            <!-- Password -->
            <div class="sec">Security</div>
            <div class="row-2">
                <div class="field">
                    <label>Password</label>
                    <div class="inp">
                        <i class="bi bi-lock ic"></i>
                        <input type="password" name="password" id="p1" required placeholder="••••••••" oninput="checkStrength(this.value)">
                        <span class="eye" onclick="tp('p1',this)"><i class="bi bi-eye"></i></span>
                    </div>
                    <div class="pwd-strength">
                        <div class="pwd-bar" id="pb1"></div>
                        <div class="pwd-bar" id="pb2"></div>
                        <div class="pwd-bar" id="pb3"></div>
                        <div class="pwd-bar" id="pb4"></div>
                    </div>
                </div>
                <div class="field">
                    <label>Confirm Password</label>
                    <div class="inp">
                        <i class="bi bi-lock-fill ic"></i>
                        <input type="password" name="password2" id="p2" required placeholder="••••••••">
                        <span class="eye" onclick="tp('p2',this)"><i class="bi bi-eye"></i></span>
                    </div>
                </div>
            </div>

            <button type="submit" name="register" class="btn-sub">
                <i class="bi bi-envelope-check-fill"></i> Create Account & Send Code
            </button>

            <p class="signin">Already have an account? <a href="login.php">Sign in</a></p>
            <p class="admin-link"><a href="../admin/admin_register.php">Administrator? Register here</a></p>
        </form>
    </div>

</div>
</div>

<footer>&copy; <?= date('Y') ?> USTED — Online Examination System</footer>

<script>
function setRole(r) {
    document.getElementById('roleInput').value = r;
    document.getElementById('tabStudent').classList.toggle('active',  r === 'student');
    document.getElementById('tabLecturer').classList.toggle('active', r === 'lecturer');
    document.getElementById('sfStudent').classList.toggle('show',  r === 'student');
    document.getElementById('sfLecturer').classList.toggle('show', r === 'lecturer');
}

function tp(id, el) {
    const inp = document.getElementById(id);
    inp.type = inp.type === 'text' ? 'password' : 'text';
    el.querySelector('i').className = inp.type === 'text' ? 'bi bi-eye-slash' : 'bi bi-eye';
}

function checkStrength(val) {
    let score = 0;
    if (val.length >= 6)  score++;
    if (val.length >= 10) score++;
    if (/[A-Z]/.test(val) || /[0-9]/.test(val)) score++;
    if (/[^A-Za-z0-9]/.test(val)) score++;

    const colors = ['','#ef4444','#f59e0b','#10b981','#0d9488'];
    for (let i = 1; i <= 4; i++) {
        document.getElementById('pb' + i).style.background = i <= score ? colors[score] : '#e2e8f0';
    }
}

document.addEventListener('DOMContentLoaded', () => {
    setRole(document.getElementById('roleInput').value || 'student');
});
</script>
</body>
</html>