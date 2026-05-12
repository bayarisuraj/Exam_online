<?php
session_start();
date_default_timezone_set('Africa/Accra');
require_once "../config/db.php";

// ── Auth guard ────────────────────────────────────────────────────
if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
    header("Location: ../auth/login.php");
    exit();
}

$admin_id = (int)($_SESSION['user_id'] ?? 0);
$success  = $error = '';

// ── Ensure system_settings table and row exist ────────────────────
$conn->query("
    CREATE TABLE IF NOT EXISTS system_settings (
        id           INT PRIMARY KEY DEFAULT 1,
        site_name    VARCHAR(200)  DEFAULT 'Online Examination System',
        site_email   VARCHAR(200)  DEFAULT '',
        max_attempts INT           DEFAULT 1,
        pass_mark    INT           DEFAULT 50,
        allow_review TINYINT(1)    DEFAULT 1,
        maintenance  TINYINT(1)    DEFAULT 0,
        updated_at   TIMESTAMP     DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
    )
");
$conn->query("INSERT IGNORE INTO system_settings (id) VALUES (1)");

// ── Handle settings update ────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_settings'])) {
    $site_name    = trim($_POST['site_name']    ?? '');
    $site_email   = trim($_POST['site_email']   ?? '');
    $max_attempts = (int)($_POST['max_attempts'] ?? 1);
    $pass_mark    = (int)($_POST['pass_mark']    ?? 50);
    $allow_review = isset($_POST['allow_review']) ? 1 : 0;
    $maintenance  = isset($_POST['maintenance'])  ? 1 : 0;

    if (!$site_name) {
        $error = "Site name is required.";
    } elseif ($site_email && !filter_var($site_email, FILTER_VALIDATE_EMAIL)) {
        $error = "Invalid contact email address.";
    } elseif ($pass_mark < 1 || $pass_mark > 100) {
        $error = "Pass mark must be between 1 and 100.";
    } elseif ($max_attempts < 1) {
        $error = "Max attempts must be at least 1.";
    } else {
        $stmt = $conn->prepare("
            UPDATE system_settings
            SET site_name=?, site_email=?, max_attempts=?, pass_mark=?,
                allow_review=?, maintenance=?
            WHERE id=1
        ");
        $stmt->bind_param("ssiiii",
            $site_name, $site_email,
            $max_attempts, $pass_mark,
            $allow_review, $maintenance
        );
        if ($stmt->execute()) {
            $success = "Settings saved successfully!";
        } else {
            error_log("settings save failed: " . $conn->error);
            $error = "Failed to save settings.";
        }
        $stmt->close();
    }
}

// ── Handle admin password change from settings ────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['change_admin_password'])) {
    $current = $_POST['current_password'] ?? '';
    $new_pw  = $_POST['new_password']     ?? '';
    $confirm = $_POST['confirm_password'] ?? '';

    if (!$current || !$new_pw || !$confirm) {
        $error = "All password fields are required.";
    } elseif ($new_pw !== $confirm) {
        $error = "New passwords do not match.";
    } elseif (strlen($new_pw) < 6) {
        $error = "Password must be at least 6 characters.";
    } else {
        $stmt = $conn->prepare("SELECT password FROM users WHERE id = ? LIMIT 1");
        $stmt->bind_param("i", $admin_id);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$row || !password_verify($current, $row['password'])) {
            $error = "Current password is incorrect.";
        } else {
            $hash = password_hash($new_pw, PASSWORD_DEFAULT);
            $stmt = $conn->prepare("UPDATE users SET password=? WHERE id=?");
            $stmt->bind_param("si", $hash, $admin_id);
            $success = $stmt->execute() ? "Admin password changed successfully!" : "Failed to update password.";
            $stmt->close();
        }
    }
}

// ── Fetch current settings ────────────────────────────────────────
$settings = $conn->query("SELECT * FROM system_settings WHERE id=1 LIMIT 1")->fetch_assoc();

// ── System info ───────────────────────────────────────────────────
$sys = [
    'php'       => phpversion(),
    'mysql'     => $conn->server_info,
    'users'     => (int)$conn->query("SELECT COUNT(*) AS t FROM users")->fetch_assoc()['t'],
    'courses'   => (int)$conn->query("SELECT COUNT(*) AS t FROM courses")->fetch_assoc()['t'],
    'exams'     => (int)$conn->query("SELECT COUNT(*) AS t FROM exams")->fetch_assoc()['t'],
    'attempts'  => (int)$conn->query("SELECT COUNT(*) AS t FROM exam_attempts WHERE status='completed'")->fetch_assoc()['t'],
];

include "../includes/header.php";
?>

<style>
.page-header {
    display:flex; align-items:flex-start; justify-content:space-between;
    flex-wrap:wrap; gap:1rem; margin-bottom:1.75rem;
}
.page-header h1 { font-size:1.5rem; font-weight:700; color:#e6edf3; margin-bottom:.2rem; }
.page-header .sub { font-size:.83rem; color:#8b949e; }

.flash {
    display:flex; align-items:center; gap:.6rem;
    padding:.75rem 1rem; border-radius:9px; font-size:.85rem;
    margin-bottom:1.25rem; border:1px solid transparent;
}
.flash-success { background:#0d2818; border-color:#238636; color:#3fb950; }
.flash-error   { background:#1e1212; border-color:#6e2020; color:#f85149; }

/* Two col */
.settings-grid {
    display:grid; grid-template-columns:1fr 340px;
    gap:1.5rem; align-items:start;
}
@media (max-width:900px) { .settings-grid { grid-template-columns:1fr; } }

/* Panels */
.panel {
    background:#161b22; border:1px solid #30363d;
    border-radius:12px; overflow:hidden; margin-bottom:1.25rem;
}
.panel-head {
    padding:.85rem 1.25rem; border-bottom:1px solid #30363d;
    background:#1c2330; font-size:.92rem; font-weight:700;
    color:#e6edf3; display:flex; align-items:center; gap:.45rem;
}
.panel-head i { color:#58a6ff; }
.panel-body { padding:1.25rem; }

/* Form fields */
.f-group { margin-bottom:1rem; }
.f-label {
    display:block; font-size:.74rem; font-weight:700;
    text-transform:uppercase; letter-spacing:.06em;
    color:#8b949e; margin-bottom:.38rem;
}
.f-input, .f-select {
    width:100%; background:#1c2330; border:1px solid #30363d;
    border-radius:8px; padding:.55rem .85rem; color:#e6edf3;
    font-size:.87rem; font-family:inherit; outline:none;
    transition:border-color .2s;
}
.f-input::placeholder { color:#484f58; }
.f-input:focus, .f-select:focus { border-color:#58a6ff; }
.f-select option { background:#1c2330; }

/* Toggle switch */
.toggle-row {
    display:flex; align-items:center;
    justify-content:space-between;
    padding:.65rem 0; border-bottom:1px solid #30363d;
}
.toggle-row:last-child { border-bottom:none; }
.toggle-label { font-size:.87rem; color:#e6edf3; }
.toggle-sub   { font-size:.75rem; color:#8b949e; margin-top:.1rem; }

/* Custom toggle */
.switch { position:relative; display:inline-block; width:44px; height:24px; }
.switch input { opacity:0; width:0; height:0; }
.slider {
    position:absolute; cursor:pointer; inset:0;
    background:#30363d; border-radius:34px;
    transition:.3s;
}
.slider:before {
    position:absolute; content:'';
    height:18px; width:18px; left:3px; bottom:3px;
    background:#8b949e; border-radius:50%; transition:.3s;
}
input:checked + .slider { background:#3fb950; }
input:checked + .slider:before { transform:translateX(20px); background:#fff; }

/* Maintenance warning */
.maintenance-warn {
    background:#1a1500; border:1px solid #6e5500;
    border-radius:9px; padding:.65rem 1rem;
    font-size:.8rem; color:#d29922;
    display:flex; align-items:center; gap:.5rem;
    margin-top:.75rem;
}

/* Save button */
.btn-save {
    width:100%; padding:.62rem; border-radius:9px; border:none;
    background:#58a6ff; color:#0d1117; font-size:.9rem;
    font-weight:700; cursor:pointer; font-family:inherit;
    display:flex; align-items:center; justify-content:center; gap:.45rem;
    transition:filter .18s; margin-top:.5rem;
}
.btn-save:hover { filter:brightness(1.1); }
.btn-save.green { background:#3fb950; }

/* System info */
.sys-row {
    display:flex; align-items:center; justify-content:space-between;
    padding:.6rem 0; border-bottom:1px solid #30363d;
    font-size:.84rem;
}
.sys-row:last-child { border-bottom:none; }
.sys-label { color:#8b949e; display:flex; align-items:center; gap:.4rem; }
.sys-val   { font-family:'DM Mono',monospace; color:#e6edf3; font-weight:600; }

/* Danger zone */
.danger-zone {
    background:#161b22; border:1px solid #6e2020;
    border-radius:12px; overflow:hidden; margin-bottom:1.25rem;
}
.danger-zone .panel-head { border-bottom-color:#6e2020; }
.danger-zone .panel-head i { color:#f85149; }

/* Number input */
input[type=number] { -moz-appearance:textfield; }
input[type=number]::-webkit-inner-spin-button,
input[type=number]::-webkit-outer-spin-button { -webkit-appearance:none; }
</style>

<!-- Header -->
<div class="page-header">
    <div>
        <h1 style="color:#484f58;"><i class="bi bi-gear-fill" style="color:#43a654;margin-right:.4rem"></i>System Settings</h1>
        <div class="sub">Configure the Online Examination System</div>
    </div>
</div>

<!-- Flash -->
<?php if ($success): ?>
<div class="flash flash-success"><i class="bi bi-check-circle-fill"></i> <?= $success ?></div>
<?php endif; ?>
<?php if ($error): ?>
<div class="flash flash-error"><i class="bi bi-exclamation-triangle-fill"></i> <?= htmlspecialchars($error) ?></div>
<?php endif; ?>

<div class="settings-grid">

    <!-- ── LEFT: settings forms ── -->
    <div>

        <!-- General settings -->
        <div class="panel">
            <div class="panel-head"><i class="bi bi-sliders"></i> General Settings</div>
            <div class="panel-body">
                <form method="POST" action="settings.php">
                    <div class="f-group">
                        <label class="f-label">Site Name</label>
                        <input type="text" name="site_name" class="f-input"
                               value="<?= htmlspecialchars($settings['site_name'] ?? '') ?>" required>
                    </div>
                    <div class="f-group">
                        <label class="f-label">Contact Email</label>
                        <input type="email" name="site_email" class="f-input"
                               placeholder="admin@example.com"
                               value="<?= htmlspecialchars($settings['site_email'] ?? '') ?>">
                    </div>

                    <!-- Exam settings -->
                    <div style="display:grid;grid-template-columns:1fr 1fr;gap:.75rem">
                        <div class="f-group">
                            <label class="f-label">Max Attempts per Exam</label>
                            <input type="number" name="max_attempts" class="f-input" min="1" max="10"
                                   value="<?= (int)($settings['max_attempts'] ?? 1) ?>">
                        </div>
                        <div class="f-group">
                            <label class="f-label">Pass Mark (%)</label>
                            <input type="number" name="pass_mark" class="f-input" min="1" max="100"
                                   value="<?= (int)($settings['pass_mark'] ?? 50) ?>">
                        </div>
                    </div>

                    <!-- Toggles -->
                    <div style="margin-top:.25rem;margin-bottom:1rem">
                        <div class="toggle-row">
                            <div>
                                <div class="toggle-label">Allow Result Review</div>
                                <div class="toggle-sub">Students can view their answer breakdown after submission</div>
                            </div>
                            <label class="switch">
                                <input type="checkbox" name="allow_review" value="1"
                                       <?= !empty($settings['allow_review']) ? 'checked' : '' ?>>
                                <span class="slider"></span>
                            </label>
                        </div>
                        <div class="toggle-row">
                            <div>
                                <div class="toggle-label">Maintenance Mode</div>
                                <div class="toggle-sub">Blocks student and lecturer login — admin only</div>
                            </div>
                            <label class="switch">
                                <input type="checkbox" name="maintenance" value="1" id="maintenanceToggle"
                                       <?= !empty($settings['maintenance']) ? 'checked' : '' ?>>
                                <span class="slider" style="background:<?= !empty($settings['maintenance']) ? '#f85149' : '' ?>"></span>
                            </label>
                        </div>
                    </div>

                    <div class="maintenance-warn" id="maintenanceWarn"
                         style="display:<?= !empty($settings['maintenance']) ? 'flex' : 'none' ?>">
                        <i class="bi bi-exclamation-triangle-fill"></i>
                        Maintenance mode is ON — only admins can log in.
                    </div>

                    <button type="submit" name="save_settings" class="btn-save">
                        <i class="bi bi-save2"></i> Save Settings
                    </button>
                </form>
            </div>
        </div>

        <!-- Change admin password -->
        <div class="danger-zone">
            <div class="panel-head"><i class="bi bi-shield-lock-fill"></i> Change Admin Password</div>
            <div class="panel-body">
                <form method="POST" action="settings.php">
                    <div class="f-group">
                        <label class="f-label">Current Password</label>
                        <input type="password" name="current_password" class="f-input"
                               placeholder="Enter current password" required>
                    </div>
                    <div class="f-group">
                        <label class="f-label">New Password</label>
                        <input type="password" name="new_password" class="f-input"
                               placeholder="Min 6 characters" required>
                    </div>
                    <div class="f-group">
                        <label class="f-label">Confirm New Password</label>
                        <input type="password" name="confirm_password" class="f-input"
                               placeholder="Re-enter new password" required>
                    </div>
                    <button type="submit" name="change_admin_password" class="btn-save"
                            style="background:#f85149">
                        <i class="bi bi-lock-fill"></i> Update Password
                    </button>
                </form>
            </div>
        </div>

    </div>

    <!-- ── RIGHT: system info ── -->
    <div>
        <div class="panel">
            <div class="panel-head"><i class="bi bi-cpu"></i> System Information</div>
            <div class="panel-body">
                <div class="sys-row">
                    <span class="sys-label"><i class="bi bi-filetype-php"></i> PHP Version</span>
                    <span class="sys-val"><?= $sys['php'] ?></span>
                </div>
                <div class="sys-row">
                    <span class="sys-label"><i class="bi bi-database"></i> MySQL Version</span>
                    <span class="sys-val"><?= $sys['mysql'] ?></span>
                </div>
                <div class="sys-row">
                    <span class="sys-label"><i class="bi bi-people"></i> Total Users</span>
                    <span class="sys-val" style="color:#58a6ff"><?= $sys['users'] ?></span>
                </div>
                <div class="sys-row">
                    <span class="sys-label"><i class="bi bi-journal-bookmark"></i> Courses</span>
                    <span class="sys-val" style="color:#d29922"><?= $sys['courses'] ?></span>
                </div>
                <div class="sys-row">
                    <span class="sys-label"><i class="bi bi-pencil-square"></i> Exams</span>
                    <span class="sys-val" style="color:#bc8cff"><?= $sys['exams'] ?></span>
                </div>
                <div class="sys-row">
                    <span class="sys-label"><i class="bi bi-check-circle"></i> Completed Attempts</span>
                    <span class="sys-val" style="color:#3fb950"><?= $sys['attempts'] ?></span>
                </div>
                <div class="sys-row">
                    <span class="sys-label"><i class="bi bi-clock"></i> Server Time</span>
                    <span class="sys-val" style="font-size:.78rem"><?= date('d M Y, H:i') ?></span>
                </div>
            </div>
        </div>

        <!-- Current settings summary -->
        <div class="panel">
            <div class="panel-head"><i class="bi bi-info-circle"></i> Current Config</div>
            <div class="panel-body">
                <div class="sys-row">
                    <span class="sys-label">Pass Mark</span>
                    <span class="sys-val" style="color:#3fb950"><?= (int)($settings['pass_mark'] ?? 50) ?>%</span>
                </div>
                <div class="sys-row">
                    <span class="sys-label">Max Attempts</span>
                    <span class="sys-val"><?= (int)($settings['max_attempts'] ?? 1) ?></span>
                </div>
                <div class="sys-row">
                    <span class="sys-label">Result Review</span>
                    <span class="sys-val" style="color:<?= !empty($settings['allow_review']) ? '#3fb950' : '#f85149' ?>">
                        <?= !empty($settings['allow_review']) ? 'Enabled' : 'Disabled' ?>
                    </span>
                </div>
                <div class="sys-row">
                    <span class="sys-label">Maintenance Mode</span>
                    <span class="sys-val" style="color:<?= !empty($settings['maintenance']) ? '#f85149' : '#3fb950' ?>">
                        <?= !empty($settings['maintenance']) ? 'ON' : 'OFF' ?>
                    </span>
                </div>
                <?php if (!empty($settings['updated_at'])): ?>
                <div class="sys-row">
                    <span class="sys-label">Last Updated</span>
                    <span class="sys-val" style="font-size:.76rem;color:#8b949e">
                        <?= date('d M Y, H:i', strtotime($settings['updated_at'])) ?>
                    </span>
                </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

</div>

<script>
// Show maintenance warning when toggle is turned on
document.getElementById('maintenanceToggle').addEventListener('change', function() {
    document.getElementById('maintenanceWarn').style.display = this.checked ? 'flex' : 'none';
});
</script>

<?php include "../includes/footer.php"; ?>